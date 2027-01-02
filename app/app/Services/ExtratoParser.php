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
 * - XLS está fora da lista de permitidos: o binário legado (BIFF) não é
 *   suportado e o upload de .xls é recusado antes do parse; exportar
 *   como CSV/XLSX. (parseXls permanece só para tabela HTML em chamadas
 *   diretas ao parser.)
 * - PDF só com texto extraível (Tj/TJ em streams FlateDecode);
 *   PDF escaneado (imagem) não tem OCR aqui e é recusado. Com conta de
 *   serviço configurada, PDF desvia para GeminiExtratoService (Vertex AI);
 *   a validação de saldos é compartilhada via concluir() (usado por
 *   finalizar() e pelo serviço Gemini).
 */
final class ExtratoParser
{
    /**
     * @return array{formato:string, data_inicial:?string, data_final:?string,
     *               saldo_inicial_centavos:?int, saldo_final_centavos:?int,
     *               saldo_inicial_informado:bool, saldo_final_informado:bool,
     *               lancamentos:list<array{data:string, descricao:string, valor_centavos:int, fitid:?string, saldo_centavos:?int}>}
     * Os flags `_informado` distinguem saldo lido do arquivo (SALDO ANTERIOR,
     * cabeçalho, último saldo da coluna, LEDGERBAL) de saldo derivado em
     * finalizar() por outro saldo + soma dos movimentos.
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
        $grade = $formato === 'txt' ? (self::gradeFixaPorPosicao($linhas) ?? []) : [];
        if ($grade === []) {
            foreach ($linhas as $linha) {
                if (trim($linha) === '') {
                    continue;
                }
                $grade[] = self::dividirLinha($linha);
            }
        }
        $resultado = self::parseGrade($grade);
        $resultado['formato'] = $formato;
        // Saldos de cabeçalho ("Saldo inicial/anterior", "Saldo final") têm
        // prioridade sobre a derivação por coluna de saldo.
        $cabecalho = self::buscarSaldosNoTexto($texto);
        if ($cabecalho['inicial'] !== null) {
            $resultado['saldo_inicial_centavos'] = $cabecalho['inicial'];
            $resultado['saldo_inicial_informado'] = true;
        }
        if ($cabecalho['final'] !== null) {
            $resultado['saldo_final_centavos'] = $cabecalho['final'];
            $resultado['saldo_final_informado'] = true;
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

    /**
     * TXT de colunas fixas (ex.: Bradesco): cabeçulo sem delimitador,
     * valores numéricos right-aligned. Reconstrói a grade por regex:
     * data, descrição, docto. de 7 dígitos e tokens monetários (o último
     * é o saldo; o anterior, crédito/débito conforme o sinal impresso).
     * Linhas sem data viram continuação do lançamento anterior.
     *
     * @param list<string> $linhas
     * @return list<list<string>>|null
     */
    private static function gradeFixaPorPosicao(array $linhas): ?array
    {
        $indiceCabecalho = null;
        foreach ($linhas as $i => $linha) {
            if (preg_match('/^\s*Data\b.*(Hist[óo]rico|Descricao|Descri[çc][aã]o).*Saldo/ui', $linha)) {
                $indiceCabecalho = $i;
                break;
            }
        }
        if ($indiceCabecalho === null) {
            return null;
        }
        $grade = [['Data', 'Histórico', 'Docto.', 'Crédito (R$)', 'Débito (R$)', 'Saldo (R$)']];
        for ($i = $indiceCabecalho + 1; $i < count($linhas); $i++) {
            $linha = trim($linhas[$i]);
            if ($linha === '') {
                continue;
            }
            if (str_starts_with($linha, 'Total') && preg_match('/-?\d[\d\.]*,\d{2}/', $linha)) {
                break; // rodapé de totais: fim da grade
            }
            if (preg_match('/^(\d{2}\/\d{2}\/\d{2})\s+(.*)$/', $linha, $m)) {
                $restante = $m[2];
                $docto = '';
                if (preg_match('/^(.*?)\s+(\d{7})\s*(.*)$/', $restante, $d)) {
                    $descricao = trim($d[1]);
                    $docto = $d[2];
                    $restante = $d[3];
                } else {
                    $descricao = trim($restante);
                }
                // Saldo começa na coluna ~122 (valor right-aligned);
                // token a partir de 115 é saldo, antes é crédito/débito.
                preg_match_all('/-?\d[\d\.]*,\d{2}/', $linhas[$i], $tokens, PREG_OFFSET_CAPTURE);
                $credito = $debito = $saldo = '';
                foreach ($tokens[0] ?? [] as $tok) {
                    if ($tok[1] >= 115) {
                        $saldo = $tok[0];
                    } elseif (str_starts_with($tok[0], '-')) {
                        $debito = $tok[0];
                    } else {
                        $credito = $tok[0];
                    }
                }
                // SALDO ANTERIOR: sem docto nem valor, só saldo.
                if ($descricao === 'SALDO ANTERIOR') {
                    $credito = $debito = '';
                }
                $grade[] = [$m[1], $descricao, $docto, $credito, $debito, $saldo];
            } else {
                $grade[] = ['', $linha, '', '', '', ''];
            }
        }
        return $grade;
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
        $saldoAnteriorLinha = null;
        for ($i = $inicio; $i < count($grade); $i++) {
            $linha = $grade[$i];
            if ($indiceCabecalho !== null && $i === $indiceCabecalho) {
                continue;
            }
            if ($colunas !== [] && ($colunas['descricao'] ?? null) !== null && ($colunas['saldo'] ?? null) !== null) {
                $descBruta = self::normalizarTexto(trim((string) ($linha[$colunas['descricao']] ?? '')));
                if (str_contains($descBruta, 'saldo anterior') || str_contains($descBruta, 'saldo inicial')) {
                    $saldo = self::parseValorCelula($linha[$colunas['saldo']] ?? null);
                    if ($saldo !== null) {
                        $saldoAnteriorLinha = $saldo;
                    }
                    continue;
                }
            }
            $movimento = $colunas !== []
                ? self::linhaComColunas($linha, $colunas)
                : self::linhaLivre($linha);
            if ($movimento !== null) {
                $lancamentos[] = $movimento;
                continue;
            }
            // Linha de continuação (sem data/valor): detalhe do lançamento
            // anterior, ex.: ";Cpfl ...;;" no CSV ou linha indentada no TXT.
            if ($colunas !== [] && ($colunas['descricao'] ?? null) !== null && $lancamentos !== []) {
                $continuidade = trim((string) ($linha[$colunas['descricao']] ?? ''));
                $semData = trim((string) ($linha[$colunas['data']] ?? '')) === '';
                if ($continuidade !== '' && $semData && !preg_match('/^Total$/i', $continuidade)) {
                    $ultimo = count($lancamentos) - 1;
                    $lancamentos[$ultimo]['descricao'] .= ' - ' . $continuidade;
                }
            }
        }

        if ($lancamentos === []) {
            throw new InvalidArgumentException(
                'Não foi possível identificar movimentos (data, descrição e valor) neste arquivo. '
                . 'Verifique se é um extrato com essas informações.'
            );
        }

        $saldoInicial = $saldoAnteriorLinha;
        $saldoFinal = null;
        $saldoFinalInformado = false;
        if ($colunas !== [] && ($colunas['saldo'] ?? null) !== null) {
            $comSaldo = array_values(array_filter(
                $lancamentos,
                static fn ($m) => $m['saldo_centavos'] !== null
            ));
            if ($comSaldo !== []) {
                // Sem linha SALDO ANTERIOR, o inicial derivado do primeiro
                // saldo - valor não é saldo informado do arquivo.
                if ($saldoInicial === null) {
                    $primeiro = $comSaldo[0];
                    $saldoInicial = $primeiro['saldo_centavos'] - $primeiro['valor_centavos'];
                }
                $saldoFinal = $comSaldo[count($comSaldo) - 1]['saldo_centavos'];
                $saldoFinalInformado = true;
            }
        }

        return [
            'formato' => 'csv',
            'data_inicial' => $lancamentos[0]['data'],
            'data_final' => $lancamentos[count($lancamentos) - 1]['data'],
            'saldo_inicial_centavos' => $saldoInicial,
            'saldo_final_centavos' => $saldoFinal,
            'saldo_inicial_informado' => $saldoAnteriorLinha !== null,
            'saldo_final_informado' => $saldoFinalInformado,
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

    /**
     * Datas: dd/mm/aaaa ou dd/mm/aa (00-69 => 2000s, 70-99 => 1900s),
     * dd-mm-aaaa, aaaa-mm-dd e aaaaMMdd (com sufixo de hora/fuso, como no
     * OFX: 20260701000000[-03:EST]). Data inválida retorna null.
     */
    public static function parseData(string $bruto): ?string
    {
        $s = trim($bruto);
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $s, $m)) {
            $ano = (int) $m[3];
            if (strlen($m[3]) === 2) {
                $ano += $ano <= 69 ? 2000 : 1900;
            }
            return checkdate((int) $m[2], (int) $m[1], $ano)
                ? sprintf('%04d-%02d-%02d', $ano, (int) $m[2], (int) $m[1]) : null;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]) : null;
        }
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]) : null;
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
            // OFX traz só o saldo final (LEDGERBAL/AVAILBAL): o inicial é
            // sempre derivado em finalizar(), nunca informado.
            'saldo_inicial_informado' => false,
            'saldo_final_informado' => $saldoFinal !== null,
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
        $linhas = self::linhasPdfPorPosicao($conteudo);
        if ($linhas === []) {
            throw new InvalidArgumentException(
                'Este PDF não tem texto extraível (provavelmente é um documento escaneado). '
                . 'Exporte o extrato em CSV, OFX, XLSX ou TXT.'
            );
        }
        // Linhas datadas são movimentos; linhas só com texto na coluna de
        // histórico (x < 150, sem valor) são continuação da data mais
        // próxima (dentro de 12pt), acima ou abaixo.
        $datadas = [];
        $orfao = [];
        foreach ($linhas as $linha) {
            $primeiro = $linha['itens'][0] ?? null;
            if ($primeiro !== null && preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}$/', $primeiro['texto'])) {
                $datadas[] = $linha;
            } elseif (count($linha['itens']) > 0 && max(array_column($linha['itens'], 'x')) < 150
                && !preg_match('/^\d+$/', $linha['itens'][0]['texto'])) {
                $orfao[] = $linha;
            }
        }
        $lancamentos = [];
        $saldoInicial = null;
        $saldoInicialInformado = false;
        foreach ($datadas as $idx => $linha) {
            $data = self::parseData($linha['itens'][0]['texto']);
            if ($data === null) {
                continue;
            }
            $descricaoPartes = [];
            foreach ($linha['itens'] as $item) {
                if ($item['x'] < 150 && $item['texto'] !== $linha['itens'][0]['texto']) {
                    $descricaoPartes[] = $item['texto'];
                }
            }
            foreach ($orfao as $o) {
                if (($o['pagina'] ?? -1) === ($linha['pagina'] ?? -2) && abs($o['y'] - $linha['y']) <= 12) {
                    foreach ($o['itens'] as $item) {
                        $descricaoPartes[] = $item['texto'];
                    }
                }
            }
            $credito = $debito = $saldo = null;
            foreach ($linha['itens'] as $item) {
                if ($item['x'] < 300) {
                    continue;
                }
                $valor = Moeda::parse($item['texto']);
                if ($valor === null) {
                    continue;
                }
                if ($item['x'] < 400) {
                    $credito = $valor;
                } elseif ($item['x'] < 500) {
                    $debito = $valor;
                } else {
                    $saldo = $valor;
                }
            }
            $descricao = trim(implode(' ', $descricaoPartes));
            if (self::normalizarTexto($descricao) === 'saldo anterior' || self::normalizarTexto($descricao) === 'saldo inicial') {
                if ($saldo !== null) {
                    $saldoInicial = $saldo;
                    $saldoInicialInformado = true;
                }
                continue;
            }
            $valor = $debito !== null && $debito !== 0 ? -abs($debito) : ($credito !== null ? abs($credito) : null);
            if ($valor === null || $valor === 0) {
                continue;
            }
            $lancamentos[] = [
                'data' => $data,
                'descricao' => $descricao !== '' ? $descricao : 'Lançamento importado',
                'valor_centavos' => $valor,
                'fitid' => null,
                'saldo_centavos' => $saldo,
            ];
        }
        if ($lancamentos === []) {
            throw new InvalidArgumentException(
                'Não foi possível identificar movimentos (data, descrição e valor) neste PDF. '
                . 'Exporte o extrato em CSV, OFX, XLSX ou TXT.'
            );
        }
        $saldoFinal = null;
        $comSaldo = array_values(array_filter($lancamentos, static fn ($m) => $m['saldo_centavos'] !== null));
        if ($comSaldo !== []) {
            // Sem linha SALDO ANTERIOR, o inicial derivado do primeiro
            // saldo - valor não é saldo informado do arquivo.
            if ($saldoInicial === null) {
                $saldoInicial = $comSaldo[0]['saldo_centavos'] - $comSaldo[0]['valor_centavos'];
            }
            $saldoFinal = $comSaldo[count($comSaldo) - 1]['saldo_centavos'];
        }
        return self::finalizar([
            'formato' => 'pdf',
            'data_inicial' => $lancamentos[0]['data'],
            'data_final' => $lancamentos[count($lancamentos) - 1]['data'],
            'saldo_inicial_centavos' => $saldoInicial,
            'saldo_final_centavos' => $saldoFinal,
            'saldo_inicial_informado' => $saldoInicialInformado,
            'saldo_final_informado' => $comSaldo !== [],
            'lancamentos' => $lancamentos,
        ]);
    }

    /**
     * Agrupa strings de texto (Tj/TJ) por posição (Tm) em linhas visuais:
     * por stream (página), ordenadas por y decrescente e x crescente,
     * agrupando y dentro de 3pt.
     *
     * @return list<array{y:float, itens:list<array{x:float, texto:string}>}>
     */
    private static function linhasPdfPorPosicao(string $conteudo): array
    {
        $todas = [];
        $paginaIdx = 0;
        if (!preg_match_all('/stream\r?\n(.*?)endstream/s', $conteudo, $streams)) {
            return [];
        }
        foreach ($streams[1] as $bruto) {
            $descompactado = @gzuncompress($bruto) ?: @gzinflate($bruto);
            if ($descompactado === false) {
                continue;
            }
            $itens = [];
            $x = $y = null;
            if (preg_match_all('/1 0 0 1 ([\d.]+) ([\d.]+) Tm|(\((?:[^()\\\\]|\\\\.)*\))Tj/', $descompactado, $achados, PREG_SET_ORDER)) {
                foreach ($achados as $a) {
                    if (isset($a[1]) && $a[1] !== '') {
                        $x = (float) $a[1];
                        $y = (float) $a[2];
                    } elseif (isset($a[3]) && $x !== null && $y !== null) {
                        $itens[] = ['y' => $y, 'x' => $x, 'texto' => self::desescaparPdf(substr($a[3], 1, -1))];
                    }
                }
            }
            if ($itens === []) {
                continue;
            }
            usort($itens, static fn ($p, $q) => $q['y'] <=> $p['y'] ?: $p['x'] <=> $q['x']);
            $pagina = [];
            foreach ($itens as $item) {
                $ultima = end($pagina);
                if ($ultima !== false && abs($ultima['y'] - $item['y']) <= 3) {
                    $pagina[count($pagina) - 1]['itens'][] = ['x' => $item['x'], 'texto' => $item['texto']];
                } else {
                    $pagina[] = ['y' => $item['y'], 'itens' => [['x' => $item['x'], 'texto' => $item['texto']]]];
                }
            }
            foreach ($pagina as &$linha) {
                usort($linha['itens'], static fn ($p, $q) => $p['x'] <=> $q['x']);
                $linha['pagina'] = $paginaIdx;
            }
            $paginaIdx++;
            unset($linha);
            $todas = array_merge($todas, $pagina);
        }
        return $todas;
    }

    private static function desescaparPdf(string $s): string
    {
        $s = preg_replace_callback('/\\\\([0-7]{1,3})/', static fn ($m) => chr(octdec($m[1])), $s) ?? $s;
        return str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", ''], $s);
    }

    /* ---------------- Finalização ---------------- */

    private static function finalizar(array $resultado): array
    {
        return self::concluir($resultado);
    }

    /**
     * Deriva o saldo que falta a partir do outro + soma dos movimentos,
     * quando um dos dois é conhecido. Ordena período pela primeira/última
     * data real (arquivos podem vir fora de ordem dentro do extrato).
     * Reutilizável por conversores externos (ex.: GeminiExtratoService):
     * o array de entrada segue o formato de parse().
     */
    public static function concluir(array $resultado): array
    {
        $lancamentos = $resultado['lancamentos'];
        $datas = array_column($lancamentos, 'data');
        $resultado['data_inicial'] = min($datas);
        $resultado['data_final'] = max($datas);
        $resultado['saldo_inicial_informado'] = (bool) ($resultado['saldo_inicial_informado'] ?? false);
        $resultado['saldo_final_informado'] = (bool) ($resultado['saldo_final_informado'] ?? false);
        $soma = array_sum(array_column($lancamentos, 'valor_centavos'));
        if ($resultado['saldo_inicial_centavos'] === null && $resultado['saldo_final_centavos'] !== null) {
            $resultado['saldo_inicial_centavos'] = $resultado['saldo_final_centavos'] - $soma;
        } elseif ($resultado['saldo_final_centavos'] === null && $resultado['saldo_inicial_centavos'] !== null) {
            $resultado['saldo_final_centavos'] = $resultado['saldo_inicial_centavos'] + $soma;
        }
        // Conferência de saldos informados: quando o arquivo traz inicial
        // E final, saldo_inicial + soma dos movimentos tem de bater com o
        // saldo final. Divergência significa que a leitura não representa
        // o arquivo — recusar aqui impede gravar movimentos e âncoras
        // errados (a importação é abortada antes de qualquer escrita).
        if (
            $resultado['saldo_inicial_informado'] && $resultado['saldo_final_informado']
            && $resultado['saldo_inicial_centavos'] !== null && $resultado['saldo_final_centavos'] !== null
            && $resultado['saldo_inicial_centavos'] + $soma !== $resultado['saldo_final_centavos']
        ) {
            throw new InvalidArgumentException(
                'Os saldos do arquivo não conferem com os movimentos lidos: saldo inicial '
                . Moeda::format($resultado['saldo_inicial_centavos'])
                . ' + soma dos movimentos ' . Moeda::format((int) $soma)
                . ' = ' . Moeda::format($resultado['saldo_inicial_centavos'] + (int) $soma)
                . ', mas o saldo final do arquivo é ' . Moeda::format($resultado['saldo_final_centavos'])
                . '. Importação cancelada; nenhum lançamento foi gravado.'
            );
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
