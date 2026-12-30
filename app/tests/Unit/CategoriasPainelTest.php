<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Contrato HTML do painel de categorias (Views/categorias/partials/painel.php)
 * que o App.js depende: ícone de editar, checkbox "Ordenar" por escopo,
 * ↑/↓ ocultos por padrão e os atributos data-* de escopo. Sem banco.
 */
final class CategoriasPainelTest extends TestCase
{
    /** @return array<string, mixed> */
    private function arvoreFixture(): array
    {
        return [
            [
                'id' => 11, 'nome' => 'Mercado', 'codigo' => '01', 'ordem' => 1,
                'nivel' => 1, 'parent_id' => null,
                'filhos' => [
                    ['id' => 12, 'nome' => 'Alimentos Básicos', 'codigo' => '01.01', 'ordem' => 1, 'nivel' => 2, 'parent_id' => 11],
                    ['id' => 13, 'nome' => 'Produtos de Limpeza', 'codigo' => '01.02', 'ordem' => 2, 'nivel' => 2, 'parent_id' => 11],
                ],
            ],
        ];
    }

    private function renderPainel(): string
    {
        ob_start();
        View::partial('categorias', 'painel', [
            'arvore' => $this->arvoreFixture(),
            'errors' => [],
            'old' => [],
            'formulario' => null,
            'viaAjax' => true,
        ]);
        return (string) ob_get_clean();
    }

    public function testEditarEhIconeFontAwesomeComAriaLabel(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('fa-solid fa-pen-to-square', $html);
        $this->assertStringContainsString('aria-label="Editar Alimentos Básicos"', $html);
        $this->assertStringNotContainsString('>Editar</button>', $html);
    }

    public function testCheckboxOrdenarExisteNosDoisEscopos(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('data-ordenar-escopo="raiz"', $html);
        $this->assertStringContainsString('data-ordenar-escopo="filhos" data-parent-id="11"', $html);
        $this->assertStringContainsString('class="categorias-topo"', $html);
    }

    public function testMoverComecaOcultoEEscoposMarcados(): void
    {
        $html = $this->renderPainel();
        $this->assertSame(6, preg_match_all('/data-action="mover-categoria" hidden/', $html));
        $this->assertStringContainsString('data-acoes-escopo="raiz"', $html);
        $this->assertStringContainsString('data-acoes-escopo="filhos" data-parent-id="11"', $html);
        // Sublistas começam recolhidas (acordeão: só uma nível 1 por vez).
        $this->assertStringContainsString('data-subcategorias-for="11" hidden', $html);
    }
}
