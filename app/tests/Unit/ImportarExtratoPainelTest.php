<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Contrato HTML do painel de importar extrato
 * (Views/extratos/partials/painel.php): estado vazio sem formulário,
 * listbox só com id + apelido, e preservação da conta selecionada em
 * caso de erro. Sem banco.
 */
final class ImportarExtratoPainelTest extends TestCase
{
    /** @param list<array<string,mixed>> $contas */
    private function renderPainel(array $contas = [], array $old = [], array $errors = [], bool $viaAjax = true, ?string $aviso = null): string
    {
        ob_start();
        View::partial('extratos', 'painel', [
            'contas' => $contas,
            'errors' => $errors,
            'old' => $old,
            'aviso' => $aviso,
            'viaAjax' => $viaAjax,
        ]);
        return (string) ob_get_clean();
    }

    public function testSemContasMostraMensagemEbotaoParaContasSemFormulario(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('Nenhuma conta cadastrada', $html);
        $this->assertStringContainsString('data-url="/contas"', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function testSemContasEmAcessoDiretoUsaLinkParaContas(): void
    {
        $html = $this->renderPainel([], [], [], false);
        $this->assertStringContainsString('href="/contas"', $html);
        $this->assertStringNotContainsString('data-action="abrir-area" data-url="/contas"', $html);
    }

    public function testComContasRenderizaListboxComApenasApelidoEUpload(): void
    {
        $html = $this->renderPainel([
            ['id' => 21, 'apelido' => 'Corrente', 'descricao' => 'Principal', 'tipo' => 'ContaCorrente', 'saldo_atual_centavos' => 1000, 'data_inicio' => '2026-01-01'],
            ['id' => 22, 'apelido' => 'Reserva', 'descricao' => null, 'tipo' => 'Investimento', 'saldo_atual_centavos' => 0, 'data_inicio' => null],
        ]);
        $this->assertStringContainsString('name="conta_id"', $html);
        $this->assertStringContainsString('<option value="21"', $html);
        $this->assertStringContainsString('>Corrente<', $html);
        $this->assertStringContainsString('name="arquivo"', $html);
        $this->assertStringContainsString('accept=".csv,.txt,.xlsx,.ofx,.pdf"', $html);
        $this->assertStringContainsString('data-form="importar-extrato"', $html);
        $this->assertStringContainsString('action="/importar-extrato"', $html);
        // Sem dados completos da conta.
        $this->assertStringNotContainsString('Principal', $html);
        $this->assertStringNotContainsString('ContaCorrente', $html);
        $this->assertStringNotContainsString('10,00', $html);
    }

    public function testPrimeiraContaPreSelecionadaSemOld(): void
    {
        $html = $this->renderPainel([
            ['id' => 21, 'apelido' => 'Corrente'],
            ['id' => 22, 'apelido' => 'Reserva'],
        ]);
        $this->assertStringContainsString('<option value="21" selected', $html);
        $this->assertStringNotContainsString('<option value="22" selected', $html);
        $this->assertStringNotContainsString('<option value="" selected', $html);
    }

    public function testMantemContaSelecionadaAposSucesso(): void
    {
        $html = $this->renderPainel(
            [['id' => 21, 'apelido' => 'Corrente'], ['id' => 22, 'apelido' => 'Reserva']],
            ['conta_id' => 22],
            [],
            true,
            'Extrato importado: 2 lançamento(s) lançado(s).'
        );
        $this->assertStringContainsString('<option value="22" selected', $html);
        $this->assertStringNotContainsString('<option value="21" selected', $html);
        $this->assertStringContainsString('Extrato importado: 2 lançamento(s) lançado(s).', $html);
    }

    public function testSemSelecaoQuandoOldNaoTemContaValida(): void
    {
        $html = $this->renderPainel(
            [['id' => 21, 'apelido' => 'Corrente'], ['id' => 22, 'apelido' => 'Reserva']],
            ['conta_id' => 0],
            ['conta_id' => 'Selecione uma conta.']
        );
        $this->assertStringNotContainsString(' selected', $html);
        $this->assertStringContainsString('Selecione uma conta.', $html);
    }

    public function testPreservaContaSelecionadaEmCasoDeErro(): void
    {
        $html = $this->renderPainel(
            [['id' => 21, 'apelido' => 'Corrente'], ['id' => 22, 'apelido' => 'Reserva']],
            ['conta_id' => 22],
            ['arquivo' => 'Escolha um arquivo de extrato.']
        );
        $this->assertStringContainsString('<option value="22" selected', $html);
        $this->assertStringContainsString('Escolha um arquivo de extrato.', $html);
    }
}
