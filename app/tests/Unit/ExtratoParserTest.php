<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ExtratoParser;
use PHPUnit\Framework\TestCase;

final class ExtratoParserTest extends TestCase
{
    public function testCsvComColunasDetectaDataValorSaldo(): void
    {
        $csv = "Data;Descrição;Valor;Saldo\n"
            . "01/01/2026;Salário;5.000,00;5.000,00\n"
            . "02/01/2026;Mercado;-250,00;4.750,00\n";

        $resultado = ExtratoParser::parse($csv, 'extrato.csv');

        $this->assertSame('csv', $resultado['formato']);
        $this->assertSame('2026-01-01', $resultado['data_inicial']);
        $this->assertSame('2026-01-02', $resultado['data_final']);
        $this->assertSame(0, $resultado['saldo_inicial_centavos']);
        $this->assertSame(475000, $resultado['saldo_final_centavos']);
        $this->assertCount(2, $resultado['lancamentos']);
        $this->assertSame(500000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame(-25000, $resultado['lancamentos'][1]['valor_centavos']);
        $this->assertSame('Mercado', $resultado['lancamentos'][1]['descricao']);
    }

    public function testCsvComColunasCreditoDebito(): void
    {
        $csv = "Data;Descricao;Credito;Debito\n01/01/2026;Salario;100,00;\n02/01/2026;Compra;;30,00\n";

        $resultado = ExtratoParser::parse($csv, 'extrato.csv');

        $this->assertSame(10000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame(-3000, $resultado['lancamentos'][1]['valor_centavos']);
        $this->assertNull($resultado['saldo_final_centavos']);
    }

    public function testTxtLivreExtraiDataDescricaoEValor(): void
    {
        $txt = "02/01/2026 Pagamento 10,00\n03/01/2026 Saque -20,00\n";

        $resultado = ExtratoParser::parse($txt, 'extrato.txt');

        $this->assertCount(2, $resultado['lancamentos']);
        $this->assertSame(1000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame(-2000, $resultado['lancamentos'][1]['valor_centavos']);
    }

    public function testOfxUsaFitidESaldoFinal(): void
    {
        $ofx = "OFXHEADER:100\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS>"
            . "<LEDGERBAL><BALAMT>4750.00</BALAMT></LEDGERBAL>"
            . "<BANKTRANLIST>"
            . "<STMTTRN><DTPOSTED>20260101<TRNAMT>5000.00<NAME>Salário<FITID>abc-1</STMTTRN>"
            . "<STMTTRN><DTPOSTED>20260102<TRNAMT>-250.00<NAME>Mercado<FITID>abc-2</STMTTRN>"
            . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";

        $resultado = ExtratoParser::parse($ofx, 'extrato.ofx');

        $this->assertSame('ofx', $resultado['formato']);
        $this->assertSame(475000, $resultado['saldo_final_centavos']);
        $this->assertSame(0, $resultado['saldo_inicial_centavos']);
        $this->assertSame('abc-1', $resultado['lancamentos'][0]['fitid']);
        $this->assertSame(-25000, $resultado['lancamentos'][1]['valor_centavos']);
    }

    public function testFormatoDesconhecidoLancaExcecao(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtratoParser::parse('conteudo qualquer', 'extrato.docx');
    }

    public function testXlsBinarioRecusadoComOrientacao(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/XLSX|CSV/');
        ExtratoParser::parse("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1conteudo", 'extrato.xls');
    }

    public function testPdfSemTextoExtraivelRecusado(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtratoParser::parse("%PDF-1.4\n1 0 obj <<>> endobj\n", 'extrato.pdf');
    }
}
