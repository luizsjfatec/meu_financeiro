<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Moeda;
use PHPUnit\Framework\TestCase;

final class MoedaTest extends TestCase
{
    public function testParseAceitaValorVisualFormatadoPelaMascaraDoLancamento(): void
    {
        $this->assertSame(1, Moeda::parse('0,01'));
        $this->assertSame(12, Moeda::parse('0,12'));
        $this->assertSame(123, Moeda::parse('1,23'));
        $this->assertSame(123456, Moeda::parse('1.234,56'));
    }

    public function testFormatNumeroUsaSeparadoresBrasileirosSemSimboloMonetario(): void
    {
        $this->assertSame('1.234,56', Moeda::formatNumero(123456));
        $this->assertSame('-12,34', Moeda::formatNumero(-1234));
    }
}
