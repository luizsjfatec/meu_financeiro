<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

final class LancamentoPainelTest extends TestCase
{
    public function testFiltrosHistoricosMantemListboxesDeContaECartaoDisponiveis(): void
    {
        ob_start();
        View::partial('lancamentos', 'painel', [
            'contas' => [['id' => 4, 'apelido' => 'Corrente']],
            'cartoes' => [['id' => 8, 'descricao' => 'Principal']],
            'categorias' => [], 'filtros' => ['tipo' => 'conta'], 'historico' => [],
            'errors' => [], 'old' => [],
        ]);
        $html=(string)ob_get_clean();
        $this->assertStringContainsString('name="fonte_conta_id"', $html);
        $this->assertStringContainsString('name="fonte_cartao_id"', $html);
        $this->assertStringContainsString('>Principal</option>', $html);
        $this->assertStringContainsString('data-form="lancamento-historico-filtros"', $html);
        $this->assertStringContainsString('data-action="toggle-lancamento-form"', $html);
        $this->assertStringContainsString('Resumo mensal</label>', $html);
        $this->assertStringContainsString('Resumo por subcategoria</label>', $html);
        $this->assertLessThan(strpos($html, '<table'), strpos($html, 'data-lancamento-form hidden'));
        $this->assertStringContainsString('<th class="alinhado-direita">Receita</th>', $html);
    }

    public function testCategoriasOrdenadasComPrimeiraPrincipalESubcategoriaSelecionadas(): void
    {
        ob_start();
        View::partial('lancamentos', 'painel', [
            'contas' => [['id' => 4, 'apelido' => 'Corrente']],
            'cartoes' => [],
            'categorias' => [
                ['id' => 10, 'nome' => 'Casa', 'filhos' => [['id' => 11, 'nome' => 'Mercado', 'parent_id' => 10]]],
                ['id' => 20, 'nome' => 'Trabalho', 'filhos' => [['id' => 21, 'nome' => 'Transporte', 'parent_id' => 20]]],
            ],
            'errors' => [], 'old' => [],
        ]);
        $html = (string)ob_get_clean();
        $this->assertStringContainsString('<option value="10" selected', $html);
        $this->assertStringContainsString('<option value="11" data-parent-id="10" selected', $html);
        $this->assertMatchesRegularExpression('/<option value="21" data-parent-id="20"[^>]*hidden/', $html);
        $this->assertStringContainsString('value="conta" checked', $html);
        $this->assertMatchesRegularExpression('/value="cartao"[^>]*disabled/', $html);
        $this->assertStringContainsString('name="sem_categoria" value="1" data-action="toggle-sem-categoria"', $html);
        $this->assertStringNotContainsString('name="sem_categoria" value="1" data-action="toggle-sem-categoria" checked', $html);
    }

    public function testFormLimpoPreservaDataDoLancamentoRecemSalvo(): void
    {
        ob_start();
        View::partial('lancamentos', 'painel', [
            'contas' => [['id' => 4, 'apelido' => 'Corrente']],
            'cartoes' => [], 'categorias' => [], 'errors' => [],
            'old' => ['data' => '2026-12-15'], 'aviso' => 'Lançamento registrado.',
        ]);
        $html = (string)ob_get_clean();
        $this->assertStringContainsString('name="data" type="date"', $html);
        $this->assertStringContainsString('value="2026-12-15"', $html);
        $this->assertStringContainsString('Lançamento registrado.', $html);
    }

    public function testFormMostraDataDeHojeTiposLadoALadoEPrimeirasOpcoesSelecionadas(): void
    {
        ob_start();
        View::partial('lancamentos', 'painel', [
            'contas' => [['id' => 4, 'apelido' => 'Corrente']],
            'cartoes' => [['id' => 8, 'descricao' => 'Principal']],
            'errors' => [], 'old' => [],
        ]);
        $html = (string)ob_get_clean();
        $hoje = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $this->assertStringContainsString('name="data" type="date" max="' . $hoje . '" value="' . $hoje . '"', $html);
        $this->assertStringContainsString('class="tipo-lancamento lancamento-registrar"', $html);
        $this->assertStringContainsString('class="lancamento-referencia"', $html);
        $this->assertStringContainsString('class="lancamento-parcelas"', $html);
        $this->assertStringContainsString('>Parcelas</label>', $html);
        $this->assertStringContainsString('name="tipo" value="conta" checked', $html);
        $this->assertStringNotContainsString('name="tipo" value="cartao" checked', $html);
        $this->assertLessThan(strpos($html, 'name="tipo_historico" value="cartao"'), strpos($html, 'name="tipo_historico" value="conta"'));
        $this->assertStringContainsString('<label for="lancamento-valor">Valor</label>', $html);
        $this->assertStringContainsString('data-action="toggle-valor-info"', $html);
        $this->assertStringContainsString('role="tooltip" hidden', $html);
        $this->assertStringNotContainsString('Valor <small>', $html);
        $this->assertStringContainsString('data-mask="dinheiro-centavos"', $html);
        $this->assertStringContainsString('inputmode="numeric"', $html);
        $this->assertStringContainsString('name="natureza" value="despesa" checked', $html);
        $this->assertStringContainsString('name="natureza" value="receita"', $html);
        $this->assertStringContainsString('value="cartao"', $html);
        $this->assertStringContainsString('<option value="4" selected', $html);
        $this->assertStringContainsString('<option value="8" selected', $html);
        $this->assertStringContainsString('name="parcelas" type="number" min="1" max="120" step="1" value="1"', $html);
    }
}
