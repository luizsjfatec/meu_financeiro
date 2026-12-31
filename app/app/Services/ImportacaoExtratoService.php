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
 * `lancamentos` (sem duplicar sobrepostos), registra o controle em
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

    public function __construct()
    {
        $this->contas = new ContaRepository();
        $this->lancamentos = new LancamentoRepository();
        $this->importacoes = new ImportacaoExtratoRepository();
        $this->categorias = new CategoriaRepository();
        $this->pdo = Database::connection();
    }

    /**
     * Status de importação de uma conta: se já foi importado algum
     * extrato, a data do último registro importado (MAX(data_final)) e
     * os períodos faltantes entre âncoras (base manual + importações).
     * A lacuna é o intervalo entre o fim coberto e o início da
     * próxima âncora — dias sem movimento dentro de um período
     * importado não geram lacuna.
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
        if ($conta !== null && !empty($conta['data_inicio']) && isset($conta['saldo_anterior_centavos'])) {
            $fimCoberto = (new DateTimeImmutable((string) $conta['data_inicio']))
                ->modify('-1 day')->format('Y-m-d');
        }

        $lacunas = [];
        foreach ($datadas as $importacao) {
            if ($fimCoberto !== null && $importacao['data_inicial'] > (new DateTimeImmutable($fimCoberto))->modify('+1 day')->format('Y-m-d')) {
                $lacunas[] = [
                    'inicio' => (new DateTimeImmutable($fimCoberto))->modify('+1 day')->format('Y-m-d'),
                    'fim' => (new DateTimeImmutable((string) $importacao['data_inicial']))->modify('-1 day')->format('Y-m-d'),
                ];
            }
            if ($fimCoberto === null || $importacao['data_final'] > $fimCoberto) {
                $fimCoberto = (string) $importacao['data_final'];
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

        try {
            $decodificado = ExtratoParser::parse($conteudo, (string) ($arquivo['name'] ?? 'extrato'));
        } catch (InvalidArgumentException $e) {
            return $this->falha(['arquivo' => $e->getMessage()], $contaId);
        } catch (Throwable $e) {
            error_log('Falha ao decodificar extrato: ' . $e->getMessage());
            return $this->falha(['arquivo' => 'Não foi possível ler este arquivo. Tente outro formato.'], $contaId);
        }

        $dadosJson = json_encode([
            'formato' => $decodificado['formato'],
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
            $ocorrencias = [];
            foreach ($decodificado['lancamentos'] as $movimento) {
                $baseChave = $movimento['fitid'] !== null && $movimento['fitid'] !== ''
                    ? 'fitid:' . $movimento['fitid']
                    : 'mov:' . $movimento['data'] . ':' . $movimento['valor_centavos'] . ':'
                        . mb_strtolower(preg_replace('/\s+/', ' ', trim($movimento['descricao'])) ?? '');
                // Movimentos idênticos no mesmo arquivo (ex.: dois juros
                // de 0,04 no mesmo dia) são lançamentos distintos: a
                // ocorrência dentro do lote distingue a chave, e a
                // reimportação do mesmo arquivo gera as mesmas chaves.
                $ocorrencia = ($ocorrencias[$baseChave] ?? 0) + 1;
                $ocorrencias[$baseChave] = $ocorrencia;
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
                } else {
                    $duplicados++;
                }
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
            . ($duplicados > 0 ? ', ' . $duplicados . ' duplicado(s) ignorado(s)' : '') . '.';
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
