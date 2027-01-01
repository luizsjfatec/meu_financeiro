<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Contrato HTML do painel de cartões (Views/cartoes/partials/painel.php):
 * labels exatos, descrição limitada a 20 e listbox de contas com a
 * primeira pré-selecionada. Sem banco.
 */
final class CartoesPainelTest extends TestCase
{
    private function renderPainel(array $old = [], ?array $contas = null, ?array $cartoes = null, mixed $formulario = ['acao' => 'criar', 'old' => []]): string
    {
        ob_start();
        View::partial('cartoes', 'painel', [
            'cartoes' => $cartoes ?? [],
            'contas' => $contas ?? [
                ['id' => 21, 'apelido' => 'Corrente'],
                ['id' => 22, 'apelido' => 'Reserva'],
            ],
            'errors' => [],
            'old' => $old,
            'formulario' => $formulario,
            'aviso' => null,
            'viaAjax' => true,
        ]);
        return (string) ob_get_clean();
    }

    public function testLabelsECampos(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('>dia de fechamento<', $html);
        $this->assertStringContainsString('>dia de pagto<', $html);
        $this->assertStringContainsString('>conta para débito de fatura<', $html);
        $this->assertStringContainsString('name="descricao"', $html);
        $this->assertStringContainsString('maxlength="20"', $html);
        $this->assertStringContainsString('data-form="cartao-criar"', $html);
    }

    public function testPrimeiraContaPreSelecionadaSemOld(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString(
            '<option value="21" selected>Corrente</option>', $html
        );
        $this->assertStringContainsString(
            '<option value="22">Reserva</option>', $html
        );
    }

    public function testOldPreservaContaEnviada(): void
    {
        $html = $this->renderPainel([], null, null, ['acao' => 'criar', 'old' => [
            'conta_id' => '22', 'descricao' => 'Viagem',
        ]]);
        $this->assertStringContainsString(
            '<option value="22" selected>Reserva</option>', $html
        );
        $this->assertStringContainsString('value="Viagem"', $html);
    }

    public function testEstadoInicialSemFormularioTemBotaoIncluirELista(): void
    {
        $html = $this->renderPainel([], null, [[
            'id' => 7, 'descricao' => 'Principal', 'dia_fechamento' => 10,
            'dia_pagto' => 20, 'conta_apelido' => 'Corrente',
        ]], null);
        $this->assertStringContainsString('data-action="incluir-cartao"', $html);
        $this->assertStringContainsString('>incluir Cartão</button>', $html);
        $this->assertStringNotContainsString('data-form="cartao-criar"', $html);
        $this->assertStringNotContainsString('data-form="cartao-editar"', $html);
        $this->assertStringContainsString('>Principal</button>', $html);
    }

    public function testModoCriacaoTemCadastrarECancelar(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('action="/cartoes"', $html);
        $this->assertStringContainsString('>Cadastrar cartão</button>', $html);
        $this->assertStringContainsString('data-action="cancelar-formulario-cartao"', $html);
        $this->assertStringContainsString('>Cancelar</button>', $html);
        $this->assertStringNotContainsString('data-action="incluir-cartao"', $html);
    }

    public function testSemContasExibeAvisoComLinkParaContas(): void
    {
        $html = $this->renderPainel([], []);
        $this->assertStringContainsString('Cadastre uma conta bancária', $html);
        $this->assertStringNotContainsString('data-form="cartao-criar"', $html);
    }

    public function testModoEdicaoPreencheFormularioComSalvarECancelar(): void
    {
        $html = $this->renderPainel([], null, null, ['acao' => 'editar', 'old' => [
            'id' => 7, 'descricao' => 'Principal', 'dia_fechamento' => '10',
            'dia_pagto' => '20', 'conta_id' => '22',
        ]]);
        $this->assertStringContainsString('action="/cartoes/editar"', $html);
        $this->assertStringContainsString('data-form="cartao-editar"', $html);
        $this->assertStringContainsString('<input type="hidden" name="id" value="7">', $html);
        $this->assertStringContainsString('value="Principal"', $html);
        $this->assertStringContainsString('value="10"', $html);
        $this->assertStringContainsString('value="20"', $html);
        $this->assertStringContainsString('<option value="22" selected>Reserva</option>', $html);
        $this->assertStringContainsString('>Salvar</button>', $html);
        $this->assertStringContainsString('data-action="cancelar-formulario-cartao"', $html);
        $this->assertStringContainsString('>Cancelar</button>', $html);
        $this->assertStringNotContainsString('Cadastrar cartão', $html);
    }

    public function testDescricaoDaListaTemAparenciaDeLink(): void
    {
        $html = $this->renderPainel([], null, [[
            'id' => 7, 'descricao' => 'Principal', 'dia_fechamento' => 10,
            'dia_pagto' => 20, 'conta_apelido' => 'Corrente',
        ]]);
        $this->assertStringContainsString(
            'class="link-button" data-action="editar-cartao"',
            $html
        );
        $this->assertStringContainsString('data-id="7"', $html);
        $this->assertStringContainsString('>Principal</button>', $html);
    }
}
