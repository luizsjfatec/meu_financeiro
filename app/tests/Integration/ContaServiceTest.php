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
            'apelido' => 'Corrente', 'descricao' => 'Conta principal',
            'tipo' => 'ContaCorrente',
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $contas = $this->service->listar($userId);
        $this->assertCount(1, $contas);
        $this->assertSame('Corrente', $contas[0]['apelido']);
        $this->assertSame('ContaCorrente', $contas[0]['tipo']);
        $this->assertSame(1, (int) $contas[0]['ordem']);
        $this->assertNull($contas[0]['data_inicio']);
        $this->assertSame(0, (int) $contas[0]['saldo_atual_centavos']);
    }

    public function testOrdemEhAutomaticaUltimaMaisUmEIgnoraInput(): void
    {
        $userId = $this->criarUsuario('a@teste.local');

        $this->assertTrue($this->service->criar($userId, ['apelido' => 'A', 'tipo' => 'ContaCorrente'])['success']);
        // Ordem enviada pelo cliente é ignorada: vale a próxima livre.
        $this->assertTrue($this->service->criar($userId, ['ordem' => 99, 'apelido' => 'B', 'tipo' => 'Investimento'])['success']);
        $this->assertTrue($this->service->criar($userId, ['apelido' => 'C', 'tipo' => 'ContaCorrente'])['success']);

        $contas = $this->service->listar($userId);
        $this->assertSame(['A', 'B', 'C'], array_column($contas, 'apelido'));
        $this->assertSame([1, 2, 3], array_map(static fn (array $c): int => (int) $c['ordem'], $contas));
    }

    public function testApelidoLimite20EUnicoPorUsuario(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $outro = $this->criarUsuario('b@teste.local');
        $this->service->criar($userId, ['apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);

        $longo = $this->service->criar($userId, ['apelido' => str_repeat('x', 21), 'tipo' => 'ContaCorrente']);
        $this->assertFalse($longo['success']);
        $this->assertArrayHasKey('apelido', $longo['errors']);

        $duplicado = $this->service->criar($userId, ['apelido' => 'corrente', 'tipo' => 'Investimento']);
        $this->assertFalse($duplicado['success']);

        $outroUsuario = $this->service->criar($outro, ['apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $this->assertTrue($outroUsuario['success']);
    }

    public function testTipoInvalidoEhRejeitado(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['apelido' => 'A', 'tipo' => 'ContaCorrente']);

        $tipoRuim = $this->service->criar($userId, ['apelido' => 'B', 'tipo' => 'Poupanca']);
        $this->assertFalse($tipoRuim['success']);
        $this->assertArrayHasKey('tipo', $tipoRuim['errors']);
    }

    public function testEditarPreservaOrdemMesmoComOrdemNoInput(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['apelido' => 'A', 'tipo' => 'ContaCorrente']);
        $this->service->criar($userId, ['apelido' => 'B', 'tipo' => 'Investimento']);
        $contaB = $this->service->listar($userId)[1];

        $resultado = $this->service->editar($userId, [
            'id' => $contaB['id'], 'ordem' => 1, 'apelido' => 'B',
            'tipo' => 'Investimento',
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $this->assertSame(2, (int) $this->service->buscar($userId, (int) $contaB['id'])['ordem']);
    }

    public function testMoverParaBaixoTrocaPosicaoEParaCimaVolta(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['apelido' => 'A', 'tipo' => 'ContaCorrente']);
        $this->service->criar($userId, ['apelido' => 'B', 'tipo' => 'Investimento']);
        $this->service->criar($userId, ['apelido' => 'C', 'tipo' => 'ContaCorrente']);
        $idA = (int) $this->service->listar($userId)[0]['id'];

        $this->assertTrue($this->service->mover($userId, ['id' => $idA, 'direcao' => 'baixo'])['success']);

        $contas = $this->service->listar($userId);
        $this->assertSame(['B', 'A', 'C'], array_column($contas, 'apelido'));
        $this->assertSame([1, 2, 3], array_map(static fn (array $c): int => (int) $c['ordem'], $contas));
        // id não muda com a reorganização.
        $this->assertSame($idA, (int) $contas[1]['id']);

        $this->assertTrue($this->service->mover($userId, ['id' => $idA, 'direcao' => 'cima'])['success']);
        $this->assertSame(['A', 'B', 'C'], array_column($this->service->listar($userId), 'apelido'));
    }

    public function testMoverNosLimitesEDirecaoInvalidaEhRecusado(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['apelido' => 'A', 'tipo' => 'ContaCorrente']);
        $this->service->criar($userId, ['apelido' => 'B', 'tipo' => 'Investimento']);
        $contas = $this->service->listar($userId);

        $this->assertArrayHasKey('id', $this->service->mover($userId, ['id' => (int) $contas[0]['id'], 'direcao' => 'cima'])['errors']);
        $this->assertArrayHasKey('id', $this->service->mover($userId, ['id' => (int) $contas[1]['id'], 'direcao' => 'baixo'])['errors']);
        $this->assertArrayHasKey('id', $this->service->mover($userId, ['id' => (int) $contas[0]['id'], 'direcao' => 'lado'])['errors']);
        $this->assertSame(['A', 'B'], array_column($this->service->listar($userId), 'apelido'));
    }

    public function testMoverContaDeOutroUsuarioNaoEncontra(): void
    {
        $dono = $this->criarUsuario('dono@teste.local');
        $outro = $this->criarUsuario('outro@teste.local');
        $this->service->criar($dono, ['apelido' => 'A', 'tipo' => 'ContaCorrente']);
        $this->service->criar($dono, ['apelido' => 'B', 'tipo' => 'Investimento']);
        $idA = (int) $this->service->listar($dono)[0]['id'];

        $this->assertArrayHasKey('id', $this->service->mover($outro, ['id' => $idA, 'direcao' => 'baixo'])['errors']);
        $this->assertSame(['A', 'B'], array_column($this->service->listar($dono), 'apelido'));
    }

    public function testEditarDefineBaseDeSaldo(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $this->service->criar($userId, ['apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $conta = $this->service->listar($userId)[0];

        $resultado = $this->service->editar($userId, [
            'id' => $conta['id'], 'apelido' => 'Corrente',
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
        $this->service->criar($userId, ['apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $conta = $this->service->listar($userId)[0];

        $resultado = $this->service->editar($userId, [
            'id' => $conta['id'], 'apelido' => 'Corrente',
            'tipo' => 'ContaCorrente', 'data_inicio' => '2026-01-01',
        ]);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('saldo_anterior', $resultado['errors']);
    }

    public function testEditarContaDeOutroUsuarioNaoEncontra(): void
    {
        $dono = $this->criarUsuario('dono@teste.local');
        $outro = $this->criarUsuario('outro@teste.local');
        $this->service->criar($dono, ['apelido' => 'Corrente', 'tipo' => 'ContaCorrente']);
        $conta = $this->service->listar($dono)[0];

        $resultado = $this->service->editar($outro, [
            'id' => $conta['id'], 'apelido' => 'Roubada',
            'tipo' => 'ContaCorrente',
        ]);

        $this->assertFalse($resultado['success']);
        $this->assertArrayHasKey('id', $resultado['errors']);
    }
}
