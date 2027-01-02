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

    /** @return array<string,mixed> entrada de $_FILES apontando para um arquivo temporário */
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

    /** @return array<string,mixed> entrada de $_FILES para TXT/OFX temporários */
    private function uploadArquivo(string $conteudo, string $nome): array
    {
        return $this->uploadCsv($conteudo, $nome);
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

    public function testImportacaoForaDeOrdemComTxtCsvEOfx(): void
    {
        $userId = $this->criarUsuario('ordem@teste.local');
        $contaId = $this->criarConta($userId);

        // Cadeia contígua: TXT 05/01 (saldo anterior 1000,00 → final 3900,00),
        // CSV 06/01 (inicial 3900,00 → final 400,00),
        // OFX 07/01 (inicial 400,00 → final 0,00). Importados fora de ordem:
        // OFX (mais recente) primeiro, depois TXT (mais antigo), depois CSV.
        $ofx = "OFXHEADER:100\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS>"
            . "<LEDGERBAL><BALAMT>0.00</BALAMT></LEDGERBAL>"
            . "<BANKTRANLIST>"
            . "<STMTTRN><DTPOSTED>20260107000000[-03:EST]<TRNAMT>-400.00<MEMO>Pix Enviado<FITID>ordem-1</STMTTRN>"
            . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
        $this->assertTrue($this->importacao->importar($userId, $contaId, $this->uploadArquivo($ofx, 'extrato.ofx'))['success']);

        $linhaTxt = static fn (string $data, string $historico, string $docto, string $credito, string $debito, string $saldo): string =>
            str_pad($data, 24) . str_pad($historico, 30) . str_pad($docto, 20)
            . str_pad($credito, 20, ' ', STR_PAD_LEFT) . str_pad($debito, 20, ' ', STR_PAD_LEFT)
            . str_pad($saldo, 15, ' ', STR_PAD_LEFT);
        $txt = "Data                    Histórico                Docto.                  Crédito (R$)             Débito (R$)             Saldo (R$)\n"
            . $linhaTxt('31/12/25', 'SALDO ANTERIOR', '', '', '', '1.000,00') . "\n"
            . $linhaTxt('05/01/26', 'Pix Recebido', '0655218', '2.900,00', '', '3.900,00') . "\n";
        $this->assertTrue($this->importacao->importar($userId, $contaId, $this->uploadArquivo($txt, 'extrato.txt'))['success']);

        $csv = "Data;Histórico;Docto.;Crédito (R$);Débito (R$);Saldo (R$)\n"
            . "06/01/26;Pix Enviado;1734115;;\"-3.500,00\";\"400,00\";\n";
        $this->assertTrue($this->importacao->importar($userId, $contaId, $this->uploadCsv($csv))['success']);

        $this->assertSame(3, $this->totalLancamentos($userId, $contaId));
        $this->assertSame([], $this->ajustesDe($userId, $contaId));
        $conta = $this->contas->buscar($userId, $contaId);
        $this->assertSame('2026-01-05', $conta['data_inicio']);
        $this->assertSame(100000, (int) $conta['saldo_anterior_centavos']);
    }

    public function testArquivoSemMovimentosRetornaErro(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);

        $resultado = $this->importacao->importar($userId, $contaId, $this->uploadCsv("sem dados\n"));

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('arquivo', $resultado['errors']);
    }

    public function testOfxSobreCsvComMesmosMovimentosNaoDuplica(): void
    {
        $userId = $this->criarUsuario('csv-ofx@teste.local');
        $contaId = $this->criarConta($userId);

        // CSV mar/abr com SALDO ANTERIOR: inicial -4.494,64, final 471,49.
        // Descrições com acento e separador " - ".
        $csv = "Data;Descrição;Valor;Saldo\n"
            . "27/02/2026;SALDO ANTERIOR;;-4.494,64\n"
            . "03/03/2026;Salário;5.000,00;505,36\n"
            . "04/03/2026;Conta Luz - Cpfl;-33,87;471,49\n";
        $r1 = $this->importacao->importar($userId, $contaId, $this->uploadCsv($csv));
        $this->assertTrue($r1['success'], json_encode($r1));

        // OFX do mesmo período (FITIDs novos, descrições sem acento nem
        // separador), saldo final igual ao do CSV.
        $ofx = "OFXHEADER:100\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS>"
            . "<LEDGERBAL><BALAMT>471.49</BALAMT></LEDGERBAL>"
            . "<BANKTRANLIST>"
            . "<STMTTRN><DTPOSTED>20260303<TRNAMT>5000.00<NAME>Salario<FITID>ofx-1</STMTTRN>"
            . "<STMTTRN><DTPOSTED>20260304<TRNAMT>-33.87<NAME>Conta Luz Cpfl<FITID>ofx-2</STMTTRN>"
            . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
        $r2 = $this->importacao->importar($userId, $contaId, $this->uploadArquivo($ofx, 'extrato.ofx'));
        $this->assertTrue($r2['success'], json_encode($r2));
        $this->assertStringContainsString('2 duplicado(s) ignorado(s)', $r2['aviso'] ?? '');
        $this->assertSame(2, $this->totalLancamentos($userId, $contaId));
    }

    public function testImportacaoComSaldosDivergentesNaoGravaNada(): void
    {
        $userId = $this->criarUsuario('divergente@teste.local');
        $contaId = $this->criarConta($userId);

        $csv = "Data;Descrição;Valor;Saldo\n"
            . "31/12/25;SALDO ANTERIOR;;1.000,00\n"
            . "01/01/2026;Salário;5.000,00;999,00\n";

        $resultado = $this->importacao->importar($userId, $contaId, $this->uploadCsv($csv));

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('arquivo', $resultado['errors']);
        $this->assertSame(0, $this->totalLancamentos($userId, $contaId));
    }

    public function testReimportacaoRemoveDuplicataPreExistenteMantendoPrimeira(): void
    {
        $userId = $this->criarUsuario('limpeza@teste.local');
        $contaId = $this->criarConta($userId);

        $csv = "Data;Descrição;Valor;Saldo\n"
            . "27/02/2026;SALDO ANTERIOR;;-4.494,64\n"
            . "03/03/2026;Salário;5.000,00;505,36\n"
            . "04/03/2026;Conta Luz - Cpfl;-33,87;471,49\n";
        $this->assertTrue($this->importacao->importar($userId, $contaId, $this->uploadCsv($csv))['success']);
        $this->assertSame(2, $this->totalLancamentos($userId, $contaId));

        // Simula duplicata gravada por importação legada (chave fitid:,
        // descrição sem acento) sobre o mesmo movimento do CSV.
        $this->pdo()->prepare(
            "INSERT INTO lancamentos (usuario_id, conta_id, categoria_id, data, descricao, valor_centavos, origem, importacao_id, chave_dedup)
             VALUES (?, ?, NULL, '2026-03-03', 'Salario', 500000, 'extrato', NULL, 'fitid:legado-salario')"
        )->execute([$userId, $contaId]);
        $this->assertSame(3, $this->totalLancamentos($userId, $contaId));

        $ofx = "OFXHEADER:100\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS>"
            . "<LEDGERBAL><BALAMT>471.49</BALAMT></LEDGERBAL>"
            . "<BANKTRANLIST>"
            . "<STMTTRN><DTPOSTED>20260303<TRNAMT>5000.00<NAME>Salario<FITID>ofx-1</STMTTRN>"
            . "<STMTTRN><DTPOSTED>20260304<TRNAMT>-33.87<NAME>Conta Luz Cpfl<FITID>ofx-2</STMTTRN>"
            . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
        $resultado = $this->importacao->importar($userId, $contaId, $this->uploadArquivo($ofx, 'extrato.ofx'));
        $this->assertTrue($resultado['success'], json_encode($resultado));
        $this->assertStringContainsString('2 duplicado(s) ignorado(s)', $resultado['aviso'] ?? '');
        $this->assertStringContainsString('1 duplicata(s) pré-existente(s) removida(s)', $resultado['aviso'] ?? '');
        $this->assertSame(2, $this->totalLancamentos($userId, $contaId));

        // A cópia mantida é a mais antiga (a do CSV, com acento).
        $stmt = $this->pdo()->prepare(
            "SELECT descricao FROM lancamentos WHERE usuario_id = ? AND conta_id = ? AND data = '2026-03-03'"
        );
        $stmt->execute([$userId, $contaId]);
        $this->assertSame('Salário', $stmt->fetchColumn());
    }

    public function testMovimentosIdenticosNoArquivoNaoSaoColapsadosNaReimportacao(): void
    {
        $userId = $this->criarUsuario('identicos@teste.local');
        $contaId = $this->criarConta($userId);

        $csv = "Data;Descrição;Valor;Saldo\n"
            . "01/01/2026;Salário;5.000,00;5.000,00\n"
            . "02/01/2026;Rendimento;0,04;5.000,04\n"
            . "02/01/2026;Rendimento;0,04;5.000,08\n";
        $this->assertTrue($this->importacao->importar($userId, $contaId, $this->uploadCsv($csv))['success']);
        $this->assertSame(3, $this->totalLancamentos($userId, $contaId));

        $this->assertTrue($this->importacao->importar($userId, $contaId, $this->uploadCsv($csv))['success']);
        $this->assertSame(3, $this->totalLancamentos($userId, $contaId));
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
