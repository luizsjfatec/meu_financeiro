<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\CartaoService;
use App\Services\ContaService;
use Tests\Support\TestCaseBase;

final class CartaoServiceTest extends TestCaseBase
{
    private CartaoService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CartaoService();
    }

    private function criarConta(int $usuarioId, string $apelido = 'Corrente'): int
    {
        $resultado = (new ContaService())->criar($usuarioId, [
            'apelido' => $apelido, 'tipo' => 'ContaCorrente',
        ]);
        $this->assertTrue($resultado['success'], json_encode($resultado));
        return (int) (new ContaService())->listar($usuarioId)[0]['id'];
    }

    public function testCriarComCamposValidos(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);

        $resultado = $this->service->criar($userId, [
            'descricao' => 'Principal', 'dia_fechamento' => '10',
            'dia_pagto' => '20', 'conta_id' => (string) $contaId,
        ]);

        $this->assertTrue($resultado['success'], json_encode($resultado));
        $cartoes = $this->service->listar($userId);
        $this->assertCount(1, $cartoes);
        $this->assertSame('Principal', $cartoes[0]['descricao']);
        $this->assertSame(10, (int) $cartoes[0]['dia_fechamento']);
        $this->assertSame(20, (int) $cartoes[0]['dia_pagto']);
        $this->assertSame($contaId, (int) $cartoes[0]['conta_id']);
        $this->assertSame('Corrente', $cartoes[0]['conta_apelido']);
    }

    public function testDescricaoLimite20EUnicaPorUsuario(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $outro = $this->criarUsuario('b@teste.local');
        $contaId = $this->criarConta($userId);
        $contaOutro = $this->criarConta($outro);

        $this->assertTrue($this->service->criar($userId, [
            'descricao' => 'Principal', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaId,
        ])['success']);

        $longo = $this->service->criar($userId, [
            'descricao' => str_repeat('x', 21), 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaId,
        ]);
        $this->assertFalse($longo['success']);
        $this->assertArrayHasKey('descricao', $longo['errors']);

        $duplicado = $this->service->criar($userId, [
            'descricao' => 'principal', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaId,
        ]);
        $this->assertFalse($duplicado['success']);

        $outroUsuario = $this->service->criar($outro, [
            'descricao' => 'Principal', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaOutro,
        ]);
        $this->assertTrue($outroUsuario['success']);
    }

    public function testDiasForaDe1A31SaoRejeitados(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);

        foreach (['0', '32', '', 'abc'] as $dia) {
            $resultado = $this->service->criar($userId, [
                'descricao' => 'Cartao', 'dia_fechamento' => $dia, 'dia_pagto' => '20',
                'conta_id' => (string) $contaId,
            ]);
            $this->assertFalse($resultado['success'], "dia_fechamento={$dia}");
            $this->assertArrayHasKey('dia_fechamento', $resultado['errors']);
        }

        $pagtoRuim = $this->service->criar($userId, [
            'descricao' => 'Cartao', 'dia_fechamento' => '10', 'dia_pagto' => '32',
            'conta_id' => (string) $contaId,
        ]);
        $this->assertFalse($pagtoRuim['success']);
        $this->assertArrayHasKey('dia_pagto', $pagtoRuim['errors']);
    }

    public function testContaDeOutroUsuarioOuInexistenteEhRejeitada(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $outro = $this->criarUsuario('b@teste.local');
        $contaDoOutro = $this->criarConta($outro);

        $semConta = $this->service->criar($userId, [
            'descricao' => 'Cartao', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => '',
        ]);
        $this->assertFalse($semConta['success']);
        $this->assertArrayHasKey('conta_id', $semConta['errors']);

        $contaAlheia = $this->service->criar($userId, [
            'descricao' => 'Cartao', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaDoOutro,
        ]);
        $this->assertFalse($contaAlheia['success']);
        $this->assertArrayHasKey('conta_id', $contaAlheia['errors']);

        $inexistente = $this->service->criar($userId, [
            'descricao' => 'Cartao', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => '999999',
        ]);
        $this->assertFalse($inexistente['success']);
        $this->assertArrayHasKey('conta_id', $inexistente['errors']);
    }

    public function testEditarAtualizaCampos(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);
        $this->criarConta($userId, 'Reserva');
        $contaReserva = (int) array_values(array_filter(
            (new ContaService())->listar($userId),
            fn (array $c): bool => $c['apelido'] === 'Reserva'
        ))[0]['id'];
        $this->assertTrue($this->service->criar($userId, [
            'descricao' => 'Principal', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaId,
        ])['success']);
        $cartaoId = (int) $this->service->listar($userId)[0]['id'];

        $resultado = $this->service->editar($userId, [
            'id' => (string) $cartaoId, 'descricao' => 'Principal 2',
            'dia_fechamento' => '15', 'dia_pagto' => '25',
            'conta_id' => (string) $contaReserva,
        ]);
        $this->assertTrue($resultado['success'], json_encode($resultado));

        $cartao = $this->service->listar($userId)[0];
        $this->assertSame('Principal 2', $cartao['descricao']);
        $this->assertSame(15, (int) $cartao['dia_fechamento']);
        $this->assertSame(25, (int) $cartao['dia_pagto']);
        $this->assertSame($contaReserva, (int) $cartao['conta_id']);
        $this->assertSame('Reserva', $cartao['conta_apelido']);
    }

    public function testEditarMantemDescricaoPropriaMasRejeitaDuplicada(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $contaId = $this->criarConta($userId);
        $this->assertTrue($this->service->criar($userId, [
            'descricao' => 'Principal', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaId,
        ])['success']);
        $this->assertTrue($this->service->criar($userId, [
            'descricao' => 'Reserva', 'dia_fechamento' => '5', 'dia_pagto' => '15',
            'conta_id' => (string) $contaId,
        ])['success']);
        $cartoes = $this->service->listar($userId);

        // Mesma descrição (case-insensitive) do próprio cartão: ok.
        $mesma = $this->service->editar($userId, [
            'id' => (string) $cartoes[0]['id'], 'descricao' => 'principal',
            'dia_fechamento' => '11', 'dia_pagto' => '20',
            'conta_id' => (string) $contaId,
        ]);
        $this->assertTrue($mesma['success'], json_encode($mesma));

        // Descrição de outro cartão do mesmo usuário: rejeitada.
        $duplicada = $this->service->editar($userId, [
            'id' => (string) $cartoes[1]['id'], 'descricao' => 'PRINCIPAL',
            'dia_fechamento' => '5', 'dia_pagto' => '15',
            'conta_id' => (string) $contaId,
        ]);
        $this->assertFalse($duplicada['success']);
        $this->assertArrayHasKey('descricao', $duplicada['errors']);
    }

    public function testEditarCartaoInexistenteOuDeOutroUsuarioEhRejeitado(): void
    {
        $userId = $this->criarUsuario('a@teste.local');
        $outro = $this->criarUsuario('b@teste.local');
        $contaId = $this->criarConta($userId);
        $contaOutro = $this->criarConta($outro);
        $this->assertTrue($this->service->criar($outro, [
            'descricao' => 'Do outro', 'dia_fechamento' => '10', 'dia_pagto' => '20',
            'conta_id' => (string) $contaOutro,
        ])['success']);
        $cartaoDoOutro = (int) $this->service->listar($outro)[0]['id'];

        foreach (['999999', (string) $cartaoDoOutro, '0', ''] as $id) {
            $resultado = $this->service->editar($userId, [
                'id' => $id, 'descricao' => 'Novo', 'dia_fechamento' => '10',
                'dia_pagto' => '20', 'conta_id' => (string) $contaId,
            ]);
            $this->assertFalse($resultado['success'], "id={$id}");
            $this->assertArrayHasKey('id', $resultado['errors']);
        }
    }
}
