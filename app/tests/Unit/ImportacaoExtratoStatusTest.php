<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ImportacaoExtratoService;
use PHPUnit\Framework\TestCase;

/**
 * Cálculo de status de importação (último registro + lacunas de período)
 * a partir das importações já registradas. Puro, sem banco: as lacunas
 * são intervalos entre períodos importados contíguos — dias sem
 * movimento dentro de um período importado não geram lacuna.
 */
final class ImportacaoExtratoStatusTest extends TestCase
{
    /** @return array{data_inicial:?string, data_final:?string, saldo_inicial_centavos:?int, saldo_final_centavos:?int} */
    private function imp(?string $inicial, ?string $final, ?int $saldoInicial = null, ?int $saldoFinal = null): array
    {
        return [
            'data_inicial' => $inicial,
            'data_final' => $final,
            'saldo_inicial_centavos' => $saldoInicial,
            'saldo_final_centavos' => $saldoFinal,
        ];
    }

    public function testSemImportacoes(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, []);
        $this->assertFalse($r['tem_importacoes']);
        $this->assertNull($r['ultima_data']);
        $this->assertSame([], $r['lacunas']);
    }

    public function testUmaImportacaoUltimaDataSemLacuna(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [$this->imp('2026-01-01', '2026-01-10')]);
        $this->assertTrue($r['tem_importacoes']);
        $this->assertSame('2026-01-10', $r['ultima_data']);
        $this->assertSame([], $r['lacunas']);
    }

    public function testPeriodosContiguosSemLacuna(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [
            $this->imp('2026-01-01', '2026-01-10'),
            $this->imp('2026-01-11', '2026-01-20'),
        ]);
        $this->assertSame([], $r['lacunas']);
        $this->assertSame('2026-01-20', $r['ultima_data']);
    }

    public function testGapEntreImportacoesGeraLacunaExata(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [
            $this->imp('2026-01-01', '2026-01-10'),
            $this->imp('2026-01-15', '2026-01-20'),
        ]);
        $this->assertSame([['inicio' => '2026-01-11', 'fim' => '2026-01-14']], $r['lacunas']);
        $this->assertSame('2026-01-20', $r['ultima_data']);
    }

    public function testImportacoesSobrepostasSemLacuna(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [
            $this->imp('2026-01-01', '2026-01-15'),
            $this->imp('2026-01-10', '2026-01-20'),
        ]);
        $this->assertSame([], $r['lacunas']);
        $this->assertSame('2026-01-20', $r['ultima_data']);
    }

    public function testImportacoesForaDeOrdemSaoOrdenadas(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [
            $this->imp('2026-01-15', '2026-01-20'),
            $this->imp('2026-01-01', '2026-01-10'),
        ]);
        $this->assertSame([['inicio' => '2026-01-11', 'fim' => '2026-01-14']], $r['lacunas']);
    }

    public function testAncoraBaseGeraLacunaDoInicioAtePrimeiraImportacao(): void
    {
        $conta = ['data_inicio' => '2026-01-01', 'saldo_anterior_centavos' => 10000];
        $r = ImportacaoExtratoService::resumirImportacoes($conta, [$this->imp('2026-01-10', '2026-01-20')]);
        $this->assertSame([['inicio' => '2026-01-01', 'fim' => '2026-01-09']], $r['lacunas']);
    }

    public function testAncoraBaseContiguaSemLacuna(): void
    {
        $conta = ['data_inicio' => '2026-01-01', 'saldo_anterior_centavos' => 10000];
        $r = ImportacaoExtratoService::resumirImportacoes($conta, [$this->imp('2026-01-01', '2026-01-20')]);
        $this->assertSame([], $r['lacunas']);
    }

    public function testSemSaldoAnteriorNaoHaAncora(): void
    {
        $conta = ['data_inicio' => '2026-01-01', 'saldo_anterior_centavos' => null];
        $r = ImportacaoExtratoService::resumirImportacoes($conta, [$this->imp('2026-01-10', '2026-01-20')]);
        $this->assertSame([], $r['lacunas']);
    }

    public function testGapDeDatasComSaldoInicialIgualAoSaldoFinalAnteriorNaoGeraLacuna(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [
            $this->imp('2026-02-01', '2026-02-27', 100000, -449464),
            $this->imp('2026-03-03', '2026-04-29', -449464, -245718),
        ]);
        $this->assertSame([], $r['lacunas']);
        $this->assertSame('2026-04-29', $r['ultima_data']);
    }

    public function testGapDeDatasComSaldoInicialDiferenteGeraLacuna(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [
            $this->imp('2026-02-01', '2026-02-27', 100000, -449464),
            $this->imp('2026-03-03', '2026-04-29', -449000, -245718),
        ]);
        $this->assertSame([['inicio' => '2026-02-28', 'fim' => '2026-03-02']], $r['lacunas']);
    }

    public function testAncoraBaseComSaldoInicialIgualNaoGeraLacuna(): void
    {
        $conta = ['data_inicio' => '2026-01-01', 'saldo_anterior_centavos' => 10000];
        $r = ImportacaoExtratoService::resumirImportacoes($conta, [
            $this->imp('2026-01-10', '2026-01-20', 10000, 20000),
        ]);
        $this->assertSame([], $r['lacunas']);
    }

    public function testAncoraBaseComSaldoInicialDiferenteGeraLacuna(): void
    {
        $conta = ['data_inicio' => '2026-01-01', 'saldo_anterior_centavos' => 10000];
        $r = ImportacaoExtratoService::resumirImportacoes($conta, [
            $this->imp('2026-01-10', '2026-01-20', 9999, 20000),
        ]);
        $this->assertSame([['inicio' => '2026-01-01', 'fim' => '2026-01-09']], $r['lacunas']);
    }

    public function testImportacoesSemDatasSaoIgnoradas(): void
    {
        $r = ImportacaoExtratoService::resumirImportacoes(null, [$this->imp(null, null)]);
        $this->assertFalse($r['tem_importacoes']);
        $this->assertNull($r['ultima_data']);
        $this->assertSame([], $r['lacunas']);
    }
}
