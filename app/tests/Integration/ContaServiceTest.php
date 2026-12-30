<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\ContaService;
use Tests\Support\TestCaseBase;

final class ContaServiceTest extends TestCaseBase
{
    private ContaService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ContaService();
    }

    public function testCriarComCamposValidos(): void
    {
        $userId = $this->criarUsuario('a@teste.local');

        $resultado = $this->service->criar($userId, [
            'ordem' => 1, 'apelido' => 'Corrente', 'descricao' => 'Conta principal',
            'tipo' => 'ContaCorrente',
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $contas = $this->service->listar($userId);
        $this->assertCount(1, $contas);
        $this->assertSame('Corrente', $contas[0]['apelido']);
        $this->assertSame('ContaCorrente', $contas[0]['tipo']);
        $this->assertNull($contas[0]['data_inicio']);
        $this->assertSame(0, (int) $contas[0]['saldo_atual_centavos']);
    }

    public function testApelidoLimite20EUnicoPorUsuario(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $outro = $this->criarUsuario('b@teste.local');
        $this->service->criar($userId, ['ordem' => 1, 'apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);

        $longo = $this->service->criar($userId, ['ordem' => 2, 'apelido' => str_repeat('x', 21), 'tipo' => 'ContaCorrente']);
        $this->assertFalse($longo['success']);
        $this->assertArrayHasKey('apelido', $longo['errors']);

        $duplicado = $this->service->criar($userId, ['ordem' => 2, 'apelido' => 'corrente', 'tipo' => 'Investimento']);
        $this->assertFalse($duplicado['success']);

        $outroUsuario = $this->service->criar($outro, ['ordem' => 1, 'apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $this->assertTrue($outroUsuario['success']);
    }

    public function testTipoInvalidoEOrdemDuplicadaSaoRejeitados(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['ordem' => 1, 'apelido' => 'A', 'tipo' => 'ContaCorrente']);

        $tipoRuim = $this->service->criar($userId, ['ordem' => 2, 'apelido' => 'B', 'tipo' => 'Poupanca']);
        $this->assertFalse($tipoRuim['success']);
        $this->assertArrayHasKey('tipo', $tipoRuim['errors']);

        $ordemDup = $this->service->criar($userId, ['ordem' => 1, 'apelido' => 'B', 'tipo' => 'Investimento']);
        $this->assertFalse($ordemDup['success']);
        $this->assertArrayHasKey('ordem', $ordemDup['errors']);
    }

    public function testEditarDefineBaseDeSaldo(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['ordem' => 1, 'apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $conta = $this->service->listar($userId)[0];

        $resultado = $this->service->editar($userId, [
            'id' => $conta['id'], 'ordem' => 1, 'apelido' => 'Corrente',
            'tipo' => 'ContaCorrente', 'data_inicio' => '2026-01-01',
            'saldo_anterior' => '1.234,56',
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $atual = $this->service->buscar($userId, (int) $conta['id']);
        $this->assertSame('2026-01-01', $atual['data_inicio']);
        $this->assertSame(123456, (int) $atual['saldo_anterior_centavos']);
        $this->assertSame(123456, (int) $atual['saldo_atual_centavos']);
    }

    public function testEditarExigeDataESaldoJuntos(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['ordem' => 1, 'apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $conta = $this->service->listar($userId)[0];

        $resultado = $this->service->editar($userId, [
            'id' => $conta['id'], 'ordem' => 1, 'apelido' => 'Corrente',
            'tipo' => 'ContaCorrente', 'data_inicio' => '2026-01-01',
        ]);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('saldo_anterior', $resultado['errors']);
    }

    public function testEditarContaDeOutroUsuarioNaoEncontra(): void
    {
        $dono = $this->criarUsuario('dono@teste.local');
        $outro = $this->criarUsuario('outro@teste.local');
        $this->service->criar($dono, ['ordem' => 1, 'apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $conta = $this->service->listar($dono)[0];

        $resultado = $this->service->editar($outro, [
            'id' => $conta['id'], 'ordem' => 1, 'apelido' => 'Roubada',
            'tipo' => 'ContaCorrente',
        ]);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('id', $resultado['errors']);
    }
}
