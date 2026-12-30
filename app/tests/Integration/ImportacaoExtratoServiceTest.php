<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\ContaService;
use App\Services\ImportacaoExtratoService;
use Tests\Support\TestCaseBase;

/**
 * Importação de extrato: lançamento dos movimentos, deduplicação,
 * ajuste de gap entre saldos e exclusão do ajuste quando o gap é preenchido.
 */
final class ImportacaoExtratoServiceTest extends TestCaseBase
{
    private ImportacaoExtratoService $importacao;
    private ContaService $contas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importacao = new ImportacaoExtratoService();
        $this->contas = new ContaService();
    }

    private function criarConta(int $userId, array $base = []): int
    {
        $resultado = $this->contas->criar($userId, array_merge([
            'ordem' => 1, 'apelido' => 'Corrente', 'tipo' => 'ContaCorrente',
        ], $base));
        $this->assertTrue($resultado['success'], json_encode($resultado));
        return (int) $this->contas->listar($userId)[0]['id'];
    }

    /** @return array<string,mixed> entrada de $_FILES apontando para um CSV temporário */
    private function uploadCsv(string $conteudo, string $nome = 'extrato.csv'): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'extrato_');
        file_put_contents($tmp, $conteudo);
        return [
            'name' => $nome,
            'tmp_name' => $tmp,
            'size' => strlen($conteudo),
            'error' => UPLOAD_ERR_OK,
            'type' => 'text/csv',
        ];
    }

    private function ajustesDe(int $userId, int $contaId): array
    {
        $stmt = $this->pdo()->prepare(
            "SELECT * FROM lancamentos WHERE usuario_id = ? AND conta_id = ? AND origem = 'ajuste' ORDER BY data"
        );
        $stmt->execute([$userId, $contaId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function totalLancamentos(int $userId, int $contaId): int
    {
        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM lancamentos WHERE usuario_id = ? AND conta_id = ?');
        $stmt->execute([$userId, $contaId]);
        return (int) $stmt->fetchColumn();
    }

    public function testImportaMovimentosECaptaBaseDoExtratoMaisAntigo(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);

        $resultado = $this->importacao->importar($userId, $contaId, $this->uploadCsv(
            "Data;Descrição;Valor;Saldo\n01/01/2026;Salário;5.000,00;5.000,00\n02/01/2026;Mercado;-250,00;4.750,00\n"
        ));

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $this->assertSame(2, $this->totalLancamentos($userId, $contaId));
        $conta = $this->contas->buscar($userId, $contaId);
        $this->assertSame('2026-01-01', $conta['data_inicio']);
        $this->assertSame(0, (int) $conta['saldo_anterior_centavos']);
        $this->assertSame(475000, (int) $conta['saldo_atual_centavos']);
        $this->assertSame([], $this->ajustesDe($userId, $contaId));
    }

    public function testGapEntreExtratosGeraAjusteEPreencherGapRemoveAjuste(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);

        // Extrato 1: jan 1–2, saldo final 4750,00.
        $this->importacao->importar($userId, $contaId, $this->uploadCsv(
            "Data;Descrição;Valor;Saldo\n01/01/2026;Salário;5.000,00;5.000,00\n02/01/2026;Mercado;-250,00;4.750,00\n"
        ));
        // Extrato 3 (fora de ordem): mar 1–2, saldo inicial 1000,00 (gap de -3750,00).
        $this->importacao->importar($userId, $contaId, $this->uploadCsv(
            "Data;Descrição;Valor;Saldo\n01/03/2026;Venda;200,00;1.200,00\n02/03/2026;Taxa;-20,00;1.180,00\n"
        ));

        $ajustes = $this->ajustesDe($userId, $contaId);
        $this->assertCount(1, $ajustes);
        $this->assertSame(-375000, (int) $ajustes[0]['valor_centavos']);
        $this->assertSame('2026-02-28', $ajustes[0]['data']);
        $this->assertNotEmpty($ajustes[0]['categoria_id']);
        $this->assertSame(5, $this->totalLancamentos($userId, $contaId)); // 2 + 2 + ajuste

        // Extrato 2 preenche o gap: jan 3 – fev 28, final 1000,00.
        $this->importacao->importar($userId, $contaId, $this->uploadCsv(
            "Data;Descrição;Valor;Saldo\n03/01/2026;Investimento;-3.750,00;1.000,00\n"
        ));

        $this->assertSame([], $this->ajustesDe($userId, $contaId));
        $this->assertSame(5, $this->totalLancamentos($userId, $contaId));
    }

    public function testReimportarMesmoArquivoNaoDuplicaLancamentos(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);
        $csv = "Data;Descrição;Valor;Saldo\n01/01/2026;Salário;5.000,00;5.000,00\n";

        $this->importacao->importar($userId, $contaId, $this->uploadCsv($csv));
        $this->importacao->importar($userId, $contaId, $this->uploadCsv($csv));

        $this->assertSame(1, $this->totalLancamentos($userId, $contaId));
    }

    public function testArquivoSemMovimentosRetornaErro(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);

        $resultado = $this->importacao->importar($userId, $contaId, $this->uploadCsv("sem dados\n"));

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('arquivo', $resultado['errors']);
    }

    public function testContaDeOutroUsuarioNaoImporta(): void
    {
        $dono = $this->criarUsuario('dono@teste.local');
        $outro = $this->criarUsuario('outro@teste.local');
        $contaId = $this->criarConta($dono);

        $resultado = $this->importacao->importar($outro, $contaId, $this->uploadCsv(
            "Data;Descrição;Valor;Saldo\n01/01/2026;Salário;5.000,00;5.000,00\n"
        ));

        $this->assertFalse($resultado['success']);
        $this->assertSame(0, $this->totalLancamentos($outro, $contaId));
    }
}
