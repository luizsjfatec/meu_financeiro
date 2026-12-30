<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DOMDocument;
use InvalidArgumentException;
use ZipArchive;

/**
 * Decodifica extratos bancários (CSV, TXT, OFX, XLS/XLSX, PDF) em
 * movimentos normalizados, sem dependências externas.
 *
 * Retorno: formato detectado, período (primeira/última data dos
 * movimentos) e saldos inicial/final (quando o arquivo traz saldo —
 * por coluna, por cabeçalho ou derivável do outro saldo + soma dos
 * movimentos; sem saldo em nenhuma forma, os dois ficam null).
 *
 * Limitações assumidas (documentadas em ARQUITETURA.md):
 * - XLS binário legado (BIFF) não é suportado: XLS exportado como
 *   tabela HTML e XLSX (zip+XML) são. Erro específico orienta a
 *   exportar como CSV/XLSX.
 * - PDF só com texto extraível (Tj/TJ em streams FlateDecode);
 *   PDF escaneado (imagem) não tem OCR aqui e é recusado.
 */
final class ExtratoParser
{
    /**
     * @return array{formato:string, data_inicial:?string, data_final:?string,
     *               saldo_inicial_centavos:?int, saldo_final_centavos:?int,
     *               lancamentos:list<array{data:string, descricao:string, valor_centavos:int, fitid:?string, saldo_centavos:?int}>}
     */
    public static function parse(string $conteudo, string $nomeArquivo): array
    {
        $extensao = strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION));
        $formato = self::detectarFormato($conteudo, $extensao);

        return match ($formato) {
            'ofx' => self::parseOfx($conteudo),
            'xlsx' => self::parseXlsx($conteudo),
            'xls' => self::parseXls($conteudo),
            'pdf' => self::parsePdf($conteudo),
            default => self::parseTexto($conteudo, $formato), // csv | txt
        };
    }

    /** Detecta pelo conteúdo primeiro (assinaturas), depois pela extensão. */
    public static function detectarFormato(string $conteudo, string $extensao): string
    {
        if (str_starts_with($conteudo, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($conteudo, "PK\x03\x04")) {
            return 'xlsx';
        }
        if (str_contains($conteudo, 'OFXHEADER') || preg_match('/<OFX[\s>]/i', $conteudo) === 1) {
            return 'ofx';
        }
        if (str_starts_with($conteudo, "\xD0\xCF\x11\xE0")) {
            throw new InvalidArgumentException(
                'Este arquivo é XLS binário legado, que ainda não é suportado. '
                . 'Exporte o extrato como CSV, XLSX, OFX ou TXT.'
            );
        }
        return match ($extensao) {
            'ofx' => 'ofx',
            'pdf' => 'pdf',
            'xlsx' => 'xlsx',
            'xls' => 'xls',
            'txt' => 'txt',
            default => 'csv',
        };
    }

    /* ---------------- CSV / TXT ---------------- */

    private static function parseTexto(string $conteudo, string $formato): array
    {
        $texto = self::normalizarCodificacao($conteudo);
        $linhas = preg_split('/\R/', $texto) ?: [];
        $grade = [];
        foreach ($linhas as $linha) {
            if (trim($linha) === '') {
                continue;
            }
            $grade[] = self::dividirLinha($linha);
        }
        $resultado = self::parseGrade($grade);
        $resultado['formato'] = $formato;
        // Saldos de cabeçalho ("Saldo inicial/anterior", "Saldo final") têm
        // prioridade sobre a derivação por coluna de saldo.
        $cabecalho = self::buscarSaldosNoTexto($texto);
        if ($cabecalho['inicial'] !== null) {
            $resultado['saldo_inicial_centavos'] = $cabecalho['inicial'];
        }
        if ($cabecalho['final'] !== null) {
            $resultado['saldo_final_centavos'] = $cabecalho['final'];
        }
        return self::finalizar($resultado);
    }

    /** @param list<string> $linha @return list<string> */
    private static function dividirLinha(string $linha): array
    {
        $delimitadores = ["\t", ';', ',', '|'];
        $melhor = ',';
        $melhorContagem = -1;
        foreach ($delimitadores as $delim) {
            $contagem = substr_count($linha, $delim);
            if ($contagem > $melhorContagem) {
                $melhorContagem = $contagem;
                $melhor = $delim;
            }
        }
        // Linha de texto corrido (sem delimitador): mantém como um campo só;
        // parseGrade tenta extrair data/valor por expressão regular.
        // Uma única vírgula entre dígitos é decimal (10,00), não separador.
        if ($melhorContagem <= 0 || ($melhor === ',' && $melhorContagem === 1 && preg_match('/\d,\d/', $linha) === 1)) {
            return [$linha];
        }
        $campos = str_getcsv($linha, $melhor, '"', '\\');
        return array_map(static fn ($c) => trim((string) $c), $campos);
    }

    private static function normalizarCodificacao(string $conteudo): string
    {
        if (mb_check_encoding($conteudo, 'UTF-8')) {
            return $conteudo;
        }
        return mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Grade (linhas × campos) de CSV/TXT/XLS/XLSX → movimentos.
     * Procura uma linha de cabeçalho com nomes conhecidos; sem cabeçalho,
     * cada linha é tentada como movimento livre (data + descrição + valor).
     *
     * @param list<list<string|float|int>> $grade
     */
    private static function parseGrade(array $grade): array
    {
        $lancamentos = [];
        $indiceCabecalho = null;
        $colunas = [];
        foreach ($grade as $i => $linha) {
            $colunas = self::mapearColunas($linha);
            if ($colunas !== []) {
                $indiceCabecalho = $i;
                break;
            }
        }

        $inicio = $indiceCabecalho ?? 0;
        for ($i = $inicio; $i < count($grade); $i++) {
            $linha = $grade[$i];
            if ($indiceCabecalho !== null && $i === $indiceCabecalho) {
                continue;
            }
            $movimento = $colunas !== []
                ? self::linhaComColunas($linha, $colunas)
                : self::linhaLivre($linha);
            if ($movimento !== null) {
                $lancamentos[] = $movimento;
            }
        }

        if ($lancamentos === []) {
            throw new InvalidArgumentException(
                'Não foi possível identificar movimentos (data, descrição e valor) neste arquivo. '
                . 'Verifique se é um extrato com essas informações.'
            );
        }

        $saldoInicial = null;
        $saldoFinal = null;
        if ($colunas !== [] && ($colunas['saldo'] ?? null) !== null) {
            $comSaldo = array_values(array_filter(
                $lancamentos,
                static fn ($m) => $m['saldo_centavos'] !== null
            ));
            if ($comSaldo !== []) {
                $primeiro = $comSaldo[0];
                $saldoInicial = $primeiro['saldo_centavos'] - $primeiro['valor_centavos'];
                $saldoFinal = $comSaldo[count($comSaldo) - 1]['saldo_centavos'];
            }
        }

        return [
            'formato' => 'csv',
            'data_inicial' => $lancamentos[0]['data'],
            'data_final' => $lancamentos[count($lancamentos) - 1]['data'],
            'saldo_inicial_centavos' => $saldoInicial,
            'saldo_final_centavos' => $saldoFinal,
            'lancamentos' => $lancamentos,
        ];
    }

    /** @param list<string|float|int> $linha @return array<string, ?int> */
    private static function mapearColunas(array $linha): array
    {
        $mapa = ['data' => null, 'descricao' => null, 'valor' => null, 'debito' => null, 'credito' => null, 'saldo' => null];
        foreach ($linha as $idx => $celula) {
            $nome = self::normalizarTexto((string) $celula);
            if ($nome === '') {
                continue;
            }
            if (preg_match('/^(data|dt|date|lancamento|lançamento)/', $nome) && $mapa['data'] === null) {
                $mapa['data'] = $idx;
            } elseif (preg_match('/^(descricao|descrição|historico|histórico|titulo|título|detalhe|memo)/', $nome) && $mapa['descricao'] === null) {
                $mapa['descricao'] = $idx;
            } elseif (preg_match('/^(valor|amount|montante|vlr)/', $nome) && $mapa['valor'] === null) {
                $mapa['valor'] = $idx;
            } elseif (preg_match('/^(debito|débito|saida|saída|withdrawal|debit)/', $nome) && $mapa['debito'] === null) {
                $mapa['debito'] = $idx;
            } elseif (preg_match('/^(credito|crédito|entrada|deposit|credit)/', $nome) && $mapa['credito'] === null) {
                $mapa['credito'] = $idx;
            } elseif (preg_match('/^(saldo|balance)/', $nome) && $mapa['saldo'] === null) {
                $mapa['saldo'] = $idx;
            }
        }
        // Cabeçalho só vale se tiver data e (descrição ou valor/débito/crédito).
        if ($mapa['data'] !== null && ($mapa['descricao'] !== null || $mapa['valor'] !== null || $mapa['debito'] !== null || $mapa['credito'] !== null)) {
            return $mapa;
        }
        return [];
    }

    /** @param list<string|float|int> $linha @param array<string, ?int> $colunas */
    private static function linhaComColunas(array $linha, array $colunas): ?array
    {
        $data = $colunas['data'] !== null ? self::parseData((string) ($linha[$colunas['data']] ?? '')) : null;
        $valor = null;
        if ($colunas['valor'] !== null) {
            $valor = self::parseValorCelula($linha[$colunas['valor']] ?? null);
        } elseif ($colunas['debito'] !== null || $colunas['credito'] !== null) {
            $debito = $colunas['debito'] !== null ? self::parseValorCelula($linha[$colunas['debito']] ?? null) : null;
            $credito = $colunas['credito'] !== null ? self::parseValorCelula($linha[$colunas['credito']] ?? null) : null;
            if ($debito !== null && $debito !== 0) {
                $valor = -abs($debito);
            } elseif ($credito !== null) {
                $valor = abs($credito);
            }
        }
        if ($data === null || $valor === null || $valor === 0) {
            return null;
        }
        $descricao = $colunas['descricao'] !== null
            ? trim((string) ($linha[$colunas['descricao']] ?? ''))
            : '';
        $saldo = $colunas['saldo'] !== null ? self::parseValorCelula($linha[$colunas['saldo']] ?? null) : null;
        return [
            'data' => $data,
            'descricao' => $descricao !== '' ? $descricao : 'Lançamento importado',
            'valor_centavos' => $valor,
            'fitid' => null,
            'saldo_centavos' => $saldo,
        ];
    }

    /** Linha sem cabeçalho: procura data, valor monetário e usa o restante como descrição. */
    private static function linhaLivre(array $linha): ?array
    {
        $texto = implode(' ', array_map(static fn ($c) => trim((string) $c), $linha));
        if (!preg_match('/(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{8})/', $texto, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $data = self::parseData($m[1][0]);
        if ($data === null) {
            return null;
        }
        // Último token monetário da linha é o valor.
        if (!preg_match('/-?\(?R?\$?\s*-?\d[\d\.,]*\)?$/', trim($texto), $mv)) {
            return null;
        }
        $valor = Moeda::parse($mv[0]);
        if ($valor === null || $valor === 0) {
            return null;
        }
        $descricao = trim(preg_replace('/^\S+\s*/', '', $texto) ?? '');
        $descricao = trim(preg_replace('/-?\(?R?\$?\s*-?\d[\d\.,]*\)?$/', '', $descricao) ?? '');
        return [
            'data' => $data,
            'descricao' => $descricao !== '' ? $descricao : 'Lançamento importado',
            'valor_centavos' => $valor,
            'fitid' => null,
            'saldo_centavos' => null,
        ];
    }

    private static function parseValorCelula(string|float|int|null $celula): ?int
    {
        if (is_int($celula) || is_float($celula)) {
            // Valor numérico puro (ex.: XLSX): assume reais com 2 casas.
            return (int) round($celula * 100);
        }
        return Moeda::parse(trim((string) $celula));
    }

    /** Datas: dd/mm/aaaa, dd-mm-aaaa, aaaa-mm-dd, aaaaMMdd. */
    public static function parseData(string $bruto): ?string
    {
        $s = trim($bruto);
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $s, $m)) {
            $d = new DateTimeImmutable(sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]));
            return $d->format('Y-m-d');
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            return (new DateTimeImmutable(sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3])))->format('Y-m-d');
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) {
            return (new DateTimeImmutable(sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3])))->format('Y-m-d');
        }
        return null;
    }

    /** @return array{inicial:?int, final:?int} */
    private static function buscarSaldosNoTexto(string $texto): array
    {
        $inicial = null;
        $final = null;
        if (preg_match('/saldo\s*(?:inicial|anterior|de\s*abertura|abertura)[^\d\-R$]*(-?\(?R?\$?\s*-?\d[\d\.,]*\)?)/i', $texto, $m)) {
            $inicial = Moeda::parse($m[1]);
        }
        if (preg_match('/saldo\s*(?:final|de\s*fechamento|fechamento)[^\d\-R$]*(-?\(?R?\$?\s*-?\d[\d\.,]*\)?)/i', $texto, $m)) {
            $final = Moeda::parse($m[1]);
        }
        return ['inicial' => $inicial, 'final' => $final];
    }

    /* ---------------- OFX ---------------- */

    private static function parseOfx(string $conteudo): array
    {
        $lancamentos = [];
        if (preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/s', $conteudo, $blocos)) {
            foreach ($blocos[1] as $bloco) {
                $data = self::tag($bloco, 'DTPOSTED');
                $valor = self::tag($bloco, 'TRNAMT');
                if ($data === null || $valor === null) {
                    continue;
                }
                $dataNorm = self::parseData($data);
                $valorCentavos = Moeda::parse($valor);
                if ($dataNorm === null || $valorCentavos === null || $valorCentavos === 0) {
                    continue;
                }
                $descricao = trim((string) (self::tag($bloco, 'NAME') ?? self::tag($bloco, 'MEMO') ?? 'Lançamento importado'));
                $lancamentos[] = [
                    'data' => $dataNorm,
                    'descricao' => $descricao !== '' ? $descricao : 'Lançamento importado',
                    'valor_centavos' => $valorCentavos,
                    'fitid' => self::tag($bloco, 'FITID'),
                    'saldo_centavos' => null,
                ];
            }
        }
        if ($lancamentos === []) {
            throw new InvalidArgumentException('Este OFX não contém transações (STMTTRN) reconhecíveis.');
        }
        // Saldo final: LEDGERBAL (preferido) ou AVAILBAL.
        $saldoFinal = null;
        if (preg_match('/<LEDGERBAL>.*?<BALAMT>(-?[\d\.,]+)/s', $conteudo, $m)) {
            $saldoFinal = Moeda::parse($m[1]);
        } elseif (preg_match('/<AVAILBAL>.*?<BALAMT>(-?[\d\.,]+)/s', $conteudo, $m)) {
            $saldoFinal = Moeda::parse($m[1]);
        }
        return self::finalizar([
            'formato' => 'ofx',
            'data_inicial' => $lancamentos[0]['data'],
            'data_final' => $lancamentos[count($lancamentos) - 1]['data'],
            'saldo_inicial_centavos' => null,
            'saldo_final_centavos' => $saldoFinal,
            'lancamentos' => $lancamentos,
        ]);
    }

    private static function tag(string $bloco, string $tag): ?string
    {
        return preg_match('/<' . $tag . '>([^<\r\n]*)/i', $bloco, $m) ? trim($m[1]) : null;
    }

    /* ---------------- XLS / XLSX ---------------- */

    private static function parseXls(string $conteudo): array
    {
        if (!str_contains($conteudo, '<table') && !str_contains($conteudo, '<TABLE')) {
            // Texto corrido salvo com extensão .xls: trata como grade.
            $texto = self::normalizarCodificacao($conteudo);
            $grade = [];
            foreach (preg_split('/\R/', $texto) ?: [] as $linha) {
                if (trim($linha) !== '') {
                    $grade[] = self::dividirLinha($linha);
                }
            }
            $resultado = self::parseGrade($grade);
            $resultado['formato'] = 'xls';
            return self::finalizar($resultado);
        }

        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML(self::normalizarCodificacao($conteudo));
        libxml_clear_errors();
        $grade = [];
        foreach ($doc->getElementsByTagName('tr') as $tr) {
            $linha = [];
            foreach ($tr->childNodes as $celula) {
                if ($celula->nodeName === 'td' || $celula->nodeName === 'th') {
                    $linha[] = trim($celula->textContent ?? '');
                }
            }
            if ($linha !== []) {
                $grade[] = $linha;
            }
        }
        if ($grade === []) {
            throw new InvalidArgumentException('Não foi possível ler a tabela deste arquivo XLS.');
        }
        $resultado = self::parseGrade($grade);
        $resultado['formato'] = 'xls';
        return self::finalizar($resultado);
    }

    private static function parseXlsx(string $conteudo): array
    {
        $caminho = self::temporario($conteudo);
        $zip = new ZipArchive();
        if ($zip->open($caminho) !== true) {
            @unlink($caminho);
            throw new InvalidArgumentException('Arquivo XLSX inválido (não é um zip legível).');
        }
        try {
            $xmlPlanilha = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($xmlPlanilha === false) {
                // Primeira planilha listada no workbook.
                $workbook = $zip->getFromName('xl/workbook.xml');
                if ($workbook !== false && preg_match('/<sheet[^>]*r:id="([^"]+)"/', $workbook, $m)) {
                    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
                    if ($rels !== false && preg_match('/Id="' . preg_quote($m[1], '/') . '"[^>]*Target="([^"]+)"/', $rels, $t)) {
                        $xmlPlanilha = $zip->getFromName('xl/' . ltrim($t[1], '/'));
                    }
                }
            }
            if ($xmlPlanilha === false) {
                throw new InvalidArgumentException('Arquivo XLSX sem planilha legível.');
            }
            $compartilhadas = [];
            $ss = $zip->getFromName('xl/sharedStrings.xml');
            if ($ss !== false) {
                $dom = new DOMDocument();
                $dom->loadXML($ss);
                foreach ($dom->getElementsByTagName('si') as $si) {
                    $compartilhadas[] = $si->textContent ?? '';
                }
            }
            $dom = new DOMDocument();
            $dom->loadXML($xmlPlanilha);
            $grade = [];
            foreach ($dom->getElementsByTagName('row') as $row) {
                $linha = [];
                foreach ($row->childNodes as $c) {
                    if ($c->nodeName !== 'c') {
                        continue;
                    }
                    $tipo = $c->getAttribute('t');
                    $valorEl = null;
                    foreach ($c->childNodes as $filho) {
                        if ($filho->nodeName === 'v') {
                            $valorEl = $filho->textContent;
                        } elseif ($filho->nodeName === 'is') {
                            $valorEl = $filho->textContent;
                        }
                    }
                    if ($valorEl === null) {
                        $linha[] = '';
                    } elseif ($tipo === 's' && isset($compartilhadas[(int) $valorEl])) {
                        $linha[] = $compartilhadas[(int) $valorEl];
                    } elseif (is_numeric($valorEl)) {
                        $linha[] = (float) $valorEl;
                    } else {
                        $linha[] = $valorEl;
                    }
                }
                if ($linha !== []) {
                    $grade[] = $linha;
                }
            }
        } finally {
            $zip->close();
            @unlink($caminho);
        }
        if ($grade === []) {
            throw new InvalidArgumentException('Planilha vazia ou sem linhas legíveis.');
        }
        // Datas em serial Excel (1899-12-30) viram data quando a célula
        // está numa coluna de data; parseGrade/parseData não aceitam
        // serial, então convertemos aqui linhas já mapeadas por cabeçalho.
        $resultado = self::parseGradeXlsx($grade);
        $resultado['formato'] = 'xlsx';
        return self::finalizar($resultado);
    }

    /** @param list<list<string|float|int>> $grade */
    private static function parseGradeXlsx(array $grade): array
    {
        // Encontra o cabeçalho e converte seriais da coluna de data.
        $indice = null;
        $colunas = [];
        foreach ($grade as $i => $linha) {
            $colunas = self::mapearColunas($linha);
            if ($colunas !== []) {
                $indice = $i;
                break;
            }
        }
        if ($indice !== null && $colunas['data'] !== null) {
            for ($i = $indice + 1; $i < count($grade); $i++) {
                $celula = $grade[$i][$colunas['data']] ?? null;
                if (is_numeric($celula) && $celula >= 20000 && $celula <= 60000) {
                    $grade[$i][$colunas['data']] = (new DateTimeImmutable('1899-12-30'))
                        ->modify('+' . (int) $celula . ' days')
                        ->format('Y-m-d');
                }
            }
        }
        return self::parseGrade($grade);
    }

    private static function temporario(string $conteudo): string
    {
        $caminho = tempnam(sys_get_temp_dir(), 'extrato_');
        if ($caminho === false) {
            throw new InvalidArgumentException('Não foi possível processar o arquivo.');
        }
        file_put_contents($caminho, $conteudo);
        return $caminho;
    }

    /* ---------------- PDF ---------------- */

    private static function parsePdf(string $conteudo): array
    {
        $texto = self::extrairTextoPdf($conteudo);
        if (trim($texto) === '') {
            throw new InvalidArgumentException(
                'Este PDF não tem texto extraível (provavelmente é um documento escaneado). '
                . 'Exporte o extrato em CSV, OFX, XLSX ou TXT.'
            );
        }
        $lancamentos = [];
        // Cada movimento: data seguida de descrição e valor no mesmo trecho.
        if (preg_match_all(
            '/(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4})\s+([^-\d\(R$\n]{2,}?)\s+(-?\(?R?\$?\s*-?\d[\d\.,]*\)?)/',
            $texto,
            $achados,
            PREG_SET_ORDER
        )) {
            foreach ($achados as $a) {
                $data = self::parseData($a[1]);
                $valor = Moeda::parse($a[3]);
                if ($data !== null && $valor !== null && $valor !== 0) {
                    $lancamentos[] = [
                        'data' => $data,
                        'descricao' => trim($a[2]),
                        'valor_centavos' => $valor,
                        'fitid' => null,
                        'saldo_centavos' => null,
                    ];
                }
            }
        }
        if ($lancamentos === []) {
            throw new InvalidArgumentException(
                'Não foi possível identificar movimentos (data, descrição e valor) neste PDF. '
                . 'Exporte o extrato em CSV, OFX, XLSX ou TXT.'
            );
        }
        $saldos = self::buscarSaldosNoTexto($texto);
        return self::finalizar([
            'formato' => 'pdf',
            'data_inicial' => $lancamentos[0]['data'],
            'data_final' => $lancamentos[count($lancamentos) - 1]['data'],
            'saldo_inicial_centavos' => $saldos['inicial'],
            'saldo_final_centavos' => $saldos['final'],
            'lancamentos' => $lancamentos,
        ]);
    }

    /** Extrai strings de texto (Tj/TJ) de streams descompactados. Sem OCR. */
    private static function extrairTextoPdf(string $conteudo): string
    {
        $trechos = [];
        if (preg_match_all('/stream\r?\n(.*?)endstream/s', $conteudo, $streams)) {
            foreach ($streams[1] as $bruto) {
                $descompactado = @gzuncompress($bruto) ?: @gzinflate($bruto);
                if ($descompactado === false) {
                    continue;
                }
                if (preg_match_all('/\((?:[^()\\\\]|\\\\.)*\)\s*Tj|\[(?:[^\[\]\\\\]|\\\\.)*\]\s*TJ/s', $descompactado, $ops)) {
                    foreach ($ops[0] as $op) {
                        preg_match_all('/\((?:[^()\\\\]|\\\\.)*\)/', $op, $strings);
                        foreach ($strings[0] as $s) {
                            $trechos[] = self::desescaparPdf(substr($s, 1, -1));
                        }
                    }
                }
            }
        }
        return implode("\n", $trechos);
    }

    private static function desescaparPdf(string $s): string
    {
        $s = preg_replace_callback('/\\\\([0-7]{1,3})/', static fn ($m) => chr(octdec($m[1])), $s) ?? $s;
        return str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", ''], $s);
    }

    /* ---------------- Finalização ---------------- */

    /**
     * Deriva o saldo que falta a partir do outro + soma dos movimentos,
     * quando um dos dois é conhecido. Ordena período pela primeira/última
     * data real (arquivos podem vir fora de ordem dentro do extrato).
     */
    private static function finalizar(array $resultado): array
    {
        $lancamentos = $resultado['lancamentos'];
        $datas = array_column($lancamentos, 'data');
        $resultado['data_inicial'] = min($datas);
        $resultado['data_final'] = max($datas);
        $soma = array_sum(array_column($lancamentos, 'valor_centavos'));
        if ($resultado['saldo_inicial_centavos'] === null && $resultado['saldo_final_centavos'] !== null) {
            $resultado['saldo_inicial_centavos'] = $resultado['saldo_final_centavos'] - $soma;
        } elseif ($resultado['saldo_final_centavos'] === null && $resultado['saldo_inicial_centavos'] !== null) {
            $resultado['saldo_final_centavos'] = $resultado['saldo_inicial_centavos'] + $soma;
        }
        return $resultado;
    }

    private static function normalizarTexto(string $s): string
    {
        $s = mb_strtolower($s);
        return strtr($s, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e',
            'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]);
    }
}
