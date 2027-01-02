<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\CategoriaRepository;
use App\Repositories\ContaRepository;
use App\Repositories\ImportacaoExtratoRepository;
use App\Repositories\LancamentoRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use Throwable;

/**
 * Importação de extratos: decodifica o arquivo, lança os movimentos em
 * `lancamentos` (sem duplicar sobrepostos; a reimportação também remove
 * cópias pré-existentes excedentes, mantendo as primeiras por chave
 * canônica), registra o controle em
 * `importacoes_extrato` e reconcilia gaps de saldo entre âncoras
 * (saldo anterior manual + importações) com lançamentos de ajuste.
 *
 * Âncoras são ordenadas pelo início do período e não pela ordem de
 * upload: importar fora de sequência funciona, e preencher um gap
 * recalcula a cadeia — o ajuste do gap preenchido é excluído.
 */
final class ImportacaoExtratoService
{
    public const TAMANHO_MAXIMO_BYTES = 10 * 1024 * 1024; // 10 MB
    private const EXTENSOES = ['csv', 'txt', 'ofx', 'xlsx', 'pdf'];

    private ContaRepository $contas;
    private LancamentoRepository $lancamentos;
    private ImportacaoExtratoRepository $importacoes;
    private CategoriaRepository $categorias;
    private PDO $pdo;
    private GeminiExtratoService $gemini;

    public function __construct(?GeminiExtratoService $gemini = null)
    {
        $this->contas = new ContaRepository();
        $this->lancamentos = new LancamentoRepository();
        $this->importacoes = new ImportacaoExtratoRepository();
        $this->categorias = new CategoriaRepository();
        $this->pdo = Database::connection();
        $this->gemini = $gemini ?? new GeminiExtratoService();
    }

    /**
     * Status de importação de uma conta: se já foi importado algum
     * extrato, a data do último registro importado (MAX(data_final)) e
     * os períodos faltantes entre âncoras (base manual + importações).
     * A lacuna é o intervalo entre o fim coberto e o início da
     * próxima âncora — dias sem movimento dentro de um período
     * importado não geram lacuna. Intervalo de datas entre âncoras
     * só é lacuna quando o saldo_inicial da próxima âncora difere do
     * saldo_final da anterior: saldo igual prova continuidade (o
     * saldo_inicial é o saldo após o último movimento anterior,
     * mesmo que o primeiro movimento do arquivo seja dias depois).
     * Sem saldo registrado, vale só a comparação de datas.
     *
     * @param array<string,mixed>|null $conta conta (data_inicio e saldo_anterior_centavos)
     * @param array<int,array<string,mixed>> $importacoes linhas de importacoes_extrato
     * @return array{tem_importacoes:bool, ultima_data:?string, lacunas:list<array{inicio:string,fim:string}>}
     */
    public static function resumirImportacoes(?array $conta, array $importacoes): array
    {
        $datadas = array_values(array_filter(
            $importacoes,
            static fn (array $i): bool => !empty($i['data_inicial']) && !empty($i['data_final']),
        ));
        usort(
            $datadas,
            static fn (array $a, array $b): int => [$a['data_inicial'], $a['data_final']] <=> [$b['data_inicial'], $b['data_final']],
        );

        $fimCoberto = null;
        $saldoFinalAnterior = null;
        if ($conta !== null && !empty($conta['data_inicio']) && isset($conta['saldo_anterior_centavos'])) {
            $fimCoberto = (new DateTimeImmutable((string) $conta['data_inicio']))
                ->modify('-1 day')->format('Y-m-d');
            $saldoFinalAnterior = (int) $conta['saldo_anterior_centavos'];
        }

        $lacunas = [];
        foreach ($datadas as $importacao) {
            $saldoContinua = $saldoFinalAnterior !== null
                && isset($importacao['saldo_inicial_centavos'])
                && $importacao['saldo_inicial_centavos'] !== null
                && (int) $importacao['saldo_inicial_centavos'] === $saldoFinalAnterior;
            if (!$saldoContinua && $fimCoberto !== null
                && $importacao['data_inicial'] > (new DateTimeImmutable($fimCoberto))->modify('+1 day')->format('Y-m-d')) {
                $lacunas[] = [
                    'inicio' => (new DateTimeImmutable($fimCoberto))->modify('+1 day')->format('Y-m-d'),
                    'fim' => (new DateTimeImmutable((string) $importacao['data_inicial']))->modify('-1 day')->format('Y-m-d'),
                ];
            }
            if ($fimCoberto === null || $importacao['data_final'] > $fimCoberto) {
                $fimCoberto = (string) $importacao['data_final'];
                $saldoFinalAnterior = isset($importacao['saldo_final_centavos'])
                    && $importacao['saldo_final_centavos'] !== null
                    ? (int) $importacao['saldo_final_centavos']
                    : null;
            }
        }

        return [
            'tem_importacoes' => $datadas !== [],
            'ultima_data' => $datadas === [] ? null : (string) $datadas[array_key_last($datadas)]['data_final'],
            'lacunas' => $lacunas,
        ];
    }

    /**
     * Status de importação da conta do usuário, buscando as
     * importações registradas.
     *
     * @return array{tem_importacoes:bool, ultima_data:?string, lacunas:list<array{inicio:string,fim:string}>}
     */
    public function statusDaConta(int $usuarioId, int $contaId): array
    {
        $conta = $this->contas->findByIdForUser($contaId, $usuarioId);
        if ($conta === null) {
            return ['tem_importacoes' => false, 'ultima_data' => null, 'lacunas' => []];
        }
        return self::resumirImportacoes($conta, $this->importacoes->listarPorConta($contaId));
    }

    /**
     * Importa um upload ($_FILES['arquivo']) para a conta do usuário.
     * Se a importação for a mais antiga (ou a primeira), a data de início
     * e o saldo anterior da conta são captados do extrato.
     *
     * @param array<string,mixed> $arquivo entrada de $_FILES
     * @return array{success:bool, errors:array<string,string>, old:array<string,mixed>, aviso:?string}
     */
    public function importar(int $usuarioId, int $contaId, array $arquivo): array
    {
        $conta = $this->contas->findByIdForUser($contaId, $usuarioId);
        if ($conta === null) {
            return $this->falha(['conta_id' => 'Conta não encontrada.'], $contaId);
        }
        $conteudo = $this->lerUpload($arquivo);
        if (is_array($conteudo)) {
            return $this->falha($conteudo, $contaId);
        }

        $fonte = 'parser';
        $modelo = null;
        try {
            if (str_starts_with($conteudo, '%PDF') && GeminiExtratoService::isConfigured()) {
                // PDF via Gemini: o arquivo é enviado a um serviço
                // externo (Vertex AI); a conferência de saldos e a
                // deduplicação abaixo valem igual ao parser local.
                $decodificado = $this->gemini->converter($conteudo, 'application/pdf');
                $fonte = 'gemini';
                $modelo = $this->gemini->modelo();
            } else {
                $decodificado = ExtratoParser::parse($conteudo, (string) ($arquivo['name'] ?? 'extrato'));
            }
        } catch (InvalidArgumentException $e) {
            return $this->falha(['arquivo' => $e->getMessage()], $contaId);
        } catch (Throwable $e) {
            error_log('Falha ao decodificar extrato: ' . $e->getMessage());
            return $this->falha(['arquivo' => 'Não foi possível ler este arquivo. Tente outro formato.'], $contaId);
        }

        $dadosJson = json_encode([
            'formato' => $decodificado['formato'],
            'fonte' => $fonte,
            'modelo' => $modelo,
            'data_inicial' => $decodificado['data_inicial'],
            'data_final' => $decodificado['data_final'],
            'saldo_inicial_centavos' => $decodificado['saldo_inicial_centavos'],
            'saldo_final_centavos' => $decodificado['saldo_final_centavos'],
            'lancamentos' => $decodificado['lancamentos'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->pdo->beginTransaction();
        try {
            $importacaoId = $this->importacoes->inserir(
                $usuarioId,
                $contaId,
                $decodificado['data_inicial'],
                $decodificado['data_final'],
                $decodificado['saldo_inicial_centavos'],
                $decodificado['saldo_final_centavos'],
                $decodificado['formato'],
                (string) ($arquivo['name'] ?? 'extrato'),
                (int) ($arquivo['size'] ?? strlen($conteudo)),
                hash('sha256', $conteudo),
                $conteudo,
                $dadosJson === false ? '{}' : $dadosJson,
                'ok',
                0,
                0
            );

            $inseridos = 0;
            $duplicados = 0;
            $removidos = 0;
            $ocorrencias = [];
            $equivalentesNoBanco = [];
            $inseridosNestaImportacao = [];
            // Quantas vezes cada chave canônica aparece NESTE arquivo:
            // é o teto legítimo de ocorrências. Se o banco já tem mais
            // cópias equivalentes do que o arquivo (duplicata gravada por
            // importação anterior, ex.: OFX sobre CSV), a reimportação
            // mantém as primeiras e remove o excesso — a limpeza vale
            // para qualquer formato, pois usa a mesma equivalência.
            $totalPorChave = [];
            foreach ($decodificado['lancamentos'] as $movimento) {
                $chaveContagem = 'mov:' . $movimento['data'] . ':' . $movimento['valor_centavos'] . ':'
                    . self::normalizarDescricaoParaDedup($movimento['descricao']);
                $totalPorChave[$chaveContagem] = ($totalPorChave[$chaveContagem] ?? 0) + 1;
            }
            foreach ($decodificado['lancamentos'] as $movimento) {
                // Chave canônica independente do formato: data + valor +
                // descrição normalizada (minúsculas, sem acento/pontuação,
                // espaços colapsados). FITID do OFX não serve como chave:
                // o mesmo movimento num CSV/TXT não tem FITID, e a chave
                // `fitid:` nunca colidia com a chave `mov:` — o OFX
                // reimportado sobre o CSV duplicava tudo.
                $baseChave = 'mov:' . $movimento['data'] . ':' . $movimento['valor_centavos'] . ':'
                    . self::normalizarDescricaoParaDedup($movimento['descricao']);
                // Movimentos idênticos no mesmo arquivo (ex.: dois juros
                // de 0,04 no mesmo dia) são lançamentos distintos: a
                // ocorrência dentro do lote distingue a chave, e a
                // reimportação do mesmo arquivo gera as mesmas chaves.
                $ocorrencia = ($ocorrencias[$baseChave] ?? 0) + 1;
                $ocorrencias[$baseChave] = $ocorrencia;
                if (!array_key_exists($baseChave, $equivalentesNoBanco)) {
                    $equivalentes = [];
                    foreach ($this->lancamentos->buscarEquivalentesExistentes(
                        $usuarioId, $contaId, $movimento['data'], $movimento['valor_centavos']
                    ) as $existente) {
                        if (self::normalizarDescricaoParaDedup($existente['descricao']) === self::normalizarDescricaoParaDedup($movimento['descricao'])) {
                            $equivalentes[] = $existente;
                        }
                    }
                    // Excesso pré-existente: mais cópias no banco do que
                    // ocorrências neste arquivo. Mantém as primeiras (por
                    // id) e remove o resto, ainda dentro da transação —
                    // se a conferência final falhar, o rollback restaura.
                    // Movimentos idênticos legítimos dentro do arquivo
                    // (totalPorChave > 1) não são removidos.
                    if (count($equivalentes) > ($totalPorChave[$baseChave] ?? 1)) {
                        $excesso = array_slice($equivalentes, $totalPorChave[$baseChave] ?? 1);
                        $removidos += $this->lancamentos->deletarPorIds(
                            $usuarioId, $contaId, array_column($excesso, 'id')
                        );
                        $equivalentesNoBanco[$baseChave] = $totalPorChave[$baseChave] ?? 1;
                    } else {
                        $equivalentesNoBanco[$baseChave] = count($equivalentes);
                    }
                }
                // Equivalentes já existentes (incluindo lançamentos legados
                // com chave fitid:/mov:) ocupam as primeiras ocorrências:
                // a ocorrência N só é nova se exceder o total já presente.
                $jaPresentes = $equivalentesNoBanco[$baseChave] + ($inseridosNestaImportacao[$baseChave] ?? 0);
                if ($ocorrencia <= $jaPresentes) {
                    $duplicados++;
                    continue;
                }
                $chave = $ocorrencia > 1 ? $baseChave . '#' . $ocorrencia : $baseChave;
                if ($this->lancamentos->inserir(
                    $usuarioId,
                    $contaId,
                    null,
                    $movimento['data'],
                    $movimento['descricao'],
                    $movimento['valor_centavos'],
                    'extrato',
                    $importacaoId,
                    $chave
                )) {
                    $inseridos++;
                    $inseridosNestaImportacao[$baseChave] = ($inseridosNestaImportacao[$baseChave] ?? 0) + 1;
                } else {
                    $duplicados++;
                }
            }

            // Conferência final, dentro da transação: todo movimento do
            // arquivo foi inserido ou reconhecido como duplicado, e — se o
            // arquivo informou os dois saldos — saldo inicial + soma dos
            // movimentos do arquivo bate com o saldo final informado.
            // Falha aqui desfaz tudo (rollback), incluindo a linha de
            // importacoes_extrato criada acima.
            $somaArquivo = array_sum(array_column($decodificado['lancamentos'], 'valor_centavos'));
            if (
                $inseridos + $duplicados !== count($decodificado['lancamentos'])
                || (!empty($decodificado['saldo_inicial_informado']) && !empty($decodificado['saldo_final_informado'])
                    && $decodificado['saldo_inicial_centavos'] !== null && $decodificado['saldo_final_centavos'] !== null
                    && $decodificado['saldo_inicial_centavos'] + $somaArquivo !== $decodificado['saldo_final_centavos'])
            ) {
                $this->pdo->rollBack();
                return $this->falha([
                    'arquivo' => 'Os saldos do arquivo não conferem com os lançamentos importados. Importação cancelada; nenhum lançamento foi gravado.',
                ], $contaId);
            }

            // Captura de base do extrato mais antigo: vale quando a conta
            // ainda não tem base ou quando este extrato é anterior à base
            // atual (importação fora de ordem). Extrato posterior não
            // sobrescreve a base já definida.
            $contaAtual = $this->contas->findByIdForUser($contaId, $usuarioId);
            if (
                $contaAtual !== null
                && ($contaAtual['data_inicio'] === null
                    || ($decodificado['data_inicial'] !== null
                        && strcmp($decodificado['data_inicial'], (string) $contaAtual['data_inicio']) < 0))
                && $decodificado['data_inicial'] !== null
                && $decodificado['saldo_inicial_centavos'] !== null
            ) {
                $this->contas->updateBase(
                    $contaId,
                    $usuarioId,
                    $decodificado['data_inicial'],
                    $decodificado['saldo_inicial_centavos']
                );
            }

            $this->importacoes->atualizarContadores($importacaoId, $inseridos, $duplicados);
            $ajustesParaEsta = $this->recalcularAjustes($usuarioId, $contaId, $importacaoId);
            $this->importacoes->atualizarStatus(
                $importacaoId,
                $ajustesParaEsta > 0 ? 'com_ajuste' : 'ok'
            );
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            error_log('Falha ao importar extrato: ' . $e->getMessage());
            return $this->falha(['arquivo' => 'Não foi possível importar agora. Tente de novo.'], $contaId);
        }

        $aviso = 'Extrato importado: ' . $inseridos . ' lançamento(s) lançado(s)'
            . ($duplicados > 0 ? ', ' . $duplicados . ' duplicado(s) ignorado(s)' : '')
            . ($removidos > 0 ? ', ' . $removidos . ' duplicata(s) pré-existente(s) removida(s)' : '') . '.';
        return ['success' => true, 'errors' => [], 'old' => [], 'aviso' => $aviso];
    }

    /**
     * Recalcula TODOS os ajustes da conta a partir das âncoras ordenadas
     * (saldo anterior manual + importações com saldos). Apaga os ajustes
     * de sistema anteriores e insere só os gaps que ainda existem — por
     * isso importar um extrato que preenche o gap exclui o ajuste.
     * Devolve quantos ajustes foram criados reconciliando contra a
     * importação `$importacaoId` (âncora seguinte).
     */
    private function recalcularAjustes(int $usuarioId, int $contaId, int $importacaoId): int
    {
        $conta = $this->contas->findByIdForUser($contaId, $usuarioId);
        $ancoras = [];
        if ($conta !== null && $conta['data_inicio'] !== null && $conta['saldo_anterior_centavos'] !== null) {
            $ancoras[] = [
                'chave' => 'base',
                'importacao_id' => null,
                'data_inicial' => $conta['data_inicio'],
                'data_final' => (new DateTimeImmutable($conta['data_inicio']))->modify('-1 day')->format('Y-m-d'),
                'saldo_inicial' => null,
                'saldo_final' => (int) $conta['saldo_anterior_centavos'],
            ];
        }
        foreach ($this->importacoes->listarPorConta($contaId) as $imp) {
            if ($imp['data_inicial'] !== null && $imp['data_final'] !== null
                && $imp['saldo_inicial_centavos'] !== null && $imp['saldo_final_centavos'] !== null) {
                $ancoras[] = [
                    'chave' => 'imp:' . $imp['id'],
                    'importacao_id' => (int) $imp['id'],
                    'data_inicial' => $imp['data_inicial'],
                    'data_final' => $imp['data_final'],
                    'saldo_inicial' => (int) $imp['saldo_inicial_centavos'],
                    'saldo_final' => (int) $imp['saldo_final_centavos'],
                ];
            }
        }
        usort($ancoras, static fn ($a, $b) => [$a['data_inicial'], $a['data_final']] <=> [$b['data_inicial'], $b['data_final']]);

        $this->lancamentos->deletarAjustesDaConta($contaId);

        $criadosParaImportacao = 0;
        $categoriaAjusteId = null;
        for ($i = 1; $i < count($ancoras); $i++) {
            $anterior = $ancoras[$i - 1];
            $seguinte = $ancoras[$i];
            if ($seguinte['data_inicial'] <= $anterior['data_final']) {
                continue; // períodos sobrepostos: dedup já cuidou dos movimentos
            }
            $diferenca = $seguinte['saldo_inicial'] - $anterior['saldo_final'];
            if ($diferenca === 0) {
                continue;
            }
            $dataAjuste = $seguinte['data_inicial'] === (new DateTimeImmutable($anterior['data_final']))->modify('+1 day')->format('Y-m-d')
                ? $seguinte['data_inicial']
                : (new DateTimeImmutable($seguinte['data_inicial']))->modify('-1 day')->format('Y-m-d');

            if ($categoriaAjusteId === null) {
                $categoriaAjusteId = $this->garantirCategoriaAjuste($usuarioId);
            }
            $this->lancamentos->inserir(
                $usuarioId,
                $contaId,
                $categoriaAjusteId,
                $dataAjuste,
                'Ajuste de extrato: diferença entre saldos importados',
                $diferenca,
                'ajuste',
                $seguinte['importacao_id'] ?? $anterior['importacao_id'],
                'ajuste:' . $seguinte['chave'] . ':' . $dataAjuste . ':' . $diferenca
            );
            if ($seguinte['importacao_id'] === $importacaoId || $anterior['importacao_id'] === $importacaoId) {
                $criadosParaImportacao++;
            }
        }
        return $criadosParaImportacao;
    }

    /** Cria (se não houver) Ajustes / Ajuste de extrato e devolve o id da subcategoria. */
    private function garantirCategoriaAjuste(int $usuarioId): int
    {
        $pai = $this->categorias->buscarPorNome($usuarioId, null, 'Ajustes');
        if ($pai === null) {
            $paiId = $this->categorias->create($usuarioId, null, 'Ajustes', $this->categorias->proximaOrdem($usuarioId, null));
        } else {
            $paiId = (int) $pai['id'];
        }
        $filho = $this->categorias->buscarPorNome($usuarioId, $paiId, 'Ajuste de extrato');
        if ($filho !== null) {
            return (int) $filho['id'];
        }
        return $this->categorias->create($usuarioId, $paiId, 'Ajuste de extrato', $this->categorias->proximaOrdem($usuarioId, $paiId));
    }

    /**
     * Normalização para equivalência entre formatos: minúsculas, sem
     * acentos, pontuação vira espaço e sequências de espaço colapsam —
     * "Conta Luz - Cpfl" (CSV) e "Conta Luz Cpfl" (OFX), "Salário" e
     * "Salario" caem na mesma chave.
     */
    private static function normalizarDescricaoParaDedup(string $descricao): string
    {
        $s = mb_strtolower($descricao);
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '';
        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }

    /** @return string|array<string,string> conteúdo do arquivo ou mapa de erros */
    private function lerUpload(array $arquivo): string|array
    {
        $erro = (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($erro === UPLOAD_ERR_NO_FILE) {
            return ['arquivo' => 'Escolha um arquivo de extrato.'];
        }
        if ($erro !== UPLOAD_ERR_OK) {
            return ['arquivo' => 'Falha no upload do arquivo. Tente de novo.'];
        }
        $tamanho = (int) ($arquivo['size'] ?? 0);
        if ($tamanho <= 0 || $tamanho > self::TAMANHO_MAXIMO_BYTES) {
            return ['arquivo' => 'Arquivo inválido ou maior que 10 MB.'];
        }
        $extensao = strtolower(pathinfo((string) ($arquivo['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($extensao, self::EXTENSOES, true)) {
            return ['arquivo' => 'Formato não aceito. Use CSV, TXT, XLSX, OFX ou PDF.'];
        }
        $tmp = (string) ($arquivo['tmp_name'] ?? '');
        // Sob o CLI (testes), is_uploaded_file() é sempre falso; aceita arquivo
        // local apenas nesse SAPI — sob o Apache só vale upload real.
        if (!is_uploaded_file($tmp) && !(PHP_SAPI === 'cli' && is_file($tmp))) {
            return ['arquivo' => 'Upload inválido.'];
        }
        $conteudo = file_get_contents($tmp);
        if ($conteudo === false || $conteudo === '') {
            return ['arquivo' => 'Arquivo vazio ou ilegível.'];
        }
        return $conteudo;
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>, aviso:?string} */
    private function falha(array $errors, int $contaId): array
    {
        return ['success' => false, 'errors' => $errors, 'old' => ['id' => $contaId], 'aviso' => null];
    }
}
