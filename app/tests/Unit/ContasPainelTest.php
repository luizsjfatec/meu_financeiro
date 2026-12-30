<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Contrato HTML do painel de contas (Views/contas/partials/painel.php)
 * que o App.js depende: sem campo de ordem no formulário, checkbox
 * "Ordenar" e ↑/↓ ocultos por padrão. Sem banco.
 */
final class ContasPainelTest extends TestCase
{
    /** @return list<array<string,mixed>> */
    private function contasFixture(): array
    {
        return [
            [
                'id' => 21, 'apelido' => 'Corrente', 'descricao' => 'Principal',
                'tipo' => 'ContaCorrente', 'ordem' => 1, 'data_inicio' => null,
                'saldo_atual_centavos' => 1000,
            ],
            [
                'id' => 22, 'apelido' => 'Reserva', 'descricao' => null,
                'tipo' => 'Investimento', 'ordem' => 2, 'data_inicio' => '2026-01-01',
                'saldo_atual_centavos' => 0,
            ],
        ];
    }

    private function renderPainel(array $formulario = []): string
    {
        ob_start();
        View::partial('contas', 'painel', [
            'contas' => $this->contasFixture(),
            'errors' => [],
            'old' => [],
            'formulario' => $formulario ?: null,
            'importacoes' => [],
            'aviso' => null,
            'viaAjax' => true,
        ]);
        return (string) ob_get_clean();
    }

    public function testCheckboxOrdenarExiste(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('data-ordenar-escopo="contas"', $html);
        $this->assertStringContainsString('class="contas-topo"', $html);
    }

    public function testMoverComecaOcultoEEscopoMarcado(): void
    {
        $html = $this->renderPainel();
        $this->assertSame(4, preg_match_all('/data-action="mover-conta" hidden/', $html));
        $this->assertStringContainsString('data-acoes-escopo="contas"', $html);
        // Primeira não sobe, última não desce: exatamente dois disabled.
        $this->assertSame(2, preg_match_all('/ disabled/', $html));
    }

    public function testFormulariosDeCriarEEditarNaoExibemOrdem(): void
    {
        foreach ([['acao' => 'criar', 'old' => []], ['acao' => 'editar', 'old' => ['id' => 21]]] as $formulario) {
            $html = $this->renderPainel($formulario);
            $this->assertStringNotContainsString('name="ordem"', $html);
            $this->assertStringNotContainsString('>Ordem<', $html);
            $this->assertStringNotContainsString('data-ordem=', $html);
        }
    }
}
