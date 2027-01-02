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

    public function testCsvComAnoDeDoisDigitosSaldoAnteriorContinuacaoETotal(): void
    {
        $csv = "Data;Histórico;Docto.;Crédito (R$);Débito (R$);Saldo (R$)\n"
            . "31/12/25;SALDO ANTERIOR;;;;\"1.000,00\";\n"
            . "05/01/26;Pix Recebido;0655218;\"2.900,00\";;\"3.900,00\";\n"
            . ";Rem: Fulano de Tal 04/01;;\n"
            . "06/01/26;Pix Enviado;1734115;;\"-3.500,00\";\"400,00\";\n"
            . ";Total;;\"2.900,00\";\"-3.500,00\";\"400,00\"\n";

        $resultado = ExtratoParser::parse($csv, 'extrato.csv');

        $this->assertSame('csv', $resultado['formato']);
        $this->assertSame('2026-01-05', $resultado['data_inicial']);
        $this->assertSame('2026-01-06', $resultado['data_final']);
        $this->assertSame(100000, $resultado['saldo_inicial_centavos']);
        $this->assertSame(40000, $resultado['saldo_final_centavos']);
        $this->assertCount(2, $resultado['lancamentos']);
        $this->assertSame(290000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame('Pix Recebido - Rem: Fulano de Tal 04/01', $resultado['lancamentos'][0]['descricao']);
        $this->assertSame(-350000, $resultado['lancamentos'][1]['valor_centavos']);
        $this->assertSame('Pix Enviado', $resultado['lancamentos'][1]['descricao']);
    }

    public function testTxtColunasFixasComAnoDeDoisDigitos(): void
    {
        $linha = static fn (string $data, string $historico, string $docto, string $credito, string $debito, string $saldo): string =>
            str_pad($data, 24) . str_pad($historico, 30) . str_pad($docto, 20)
            . str_pad($credito, 20, ' ', STR_PAD_LEFT) . str_pad($debito, 20, ' ', STR_PAD_LEFT)
            . str_pad($saldo, 15, ' ', STR_PAD_LEFT);
        $txt = "Bradesco Internet Banking\n"
            . "Data                    Histórico                Docto.                  Crédito (R$)             Débito (R$)             Saldo (R$)\n"
            . $linha('31/12/25', 'SALDO ANTERIOR', '', '', '', '1.000,00') . "\n"
            . $linha('05/01/26', 'Pix Recebido', '0655218', '2.900,00', '', '3.900,00') . "\n"
            . "                          Rem: Fulano de Tal 04/01\n"
            . $linha('06/01/26', 'Pix Enviado', '1734115', '', '-3.500,00', '400,00') . "\n"
            . $linha('', 'Total', '', '2.900,00', '-3.500,00', '400,00') . "\n";

        $resultado = ExtratoParser::parse($txt, 'extrato.txt');

        $this->assertSame('txt', $resultado['formato']);
        $this->assertSame('2026-01-05', $resultado['data_inicial']);
        $this->assertSame(100000, $resultado['saldo_inicial_centavos']);
        $this->assertSame(40000, $resultado['saldo_final_centavos']);
        $this->assertCount(2, $resultado['lancamentos']);
        $this->assertSame(290000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame('Pix Recebido - Rem: Fulano de Tal 04/01', $resultado['lancamentos'][0]['descricao']);
        $this->assertSame(-350000, $resultado['lancamentos'][1]['valor_centavos']);
    }

    public function testOfxComDataHoraFusoEMemoSemNome(): void
    {
        $ofx = "OFXHEADER:100\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS>"
            . "<LEDGERBAL><BALAMT>400.00</BALAMT></LEDGERBAL>"
            . "<BANKTRANLIST>"
            . "<STMTTRN><DTPOSTED>20260106<MEMO>Pix Enviado<FITID>xyz-1</STMTTRN>"
            . "<STMTTRN><DTPOSTED>20260107000000[-03:EST]<TRNAMT>-400.00<MEMO>Pix Enviado<FITID>xyz-2</STMTTRN>"
            . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";

        $resultado = ExtratoParser::parse($ofx, 'extrato.ofx');

        // Primeiro STMTTRN sem TRNAMT é ignorado.
        $this->assertCount(1, $resultado['lancamentos']);
        $this->assertSame('2026-01-07', $resultado['data_inicial']);
        $this->assertSame('Pix Enviado', $resultado['lancamentos'][0]['descricao']);
        $this->assertSame(-40000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame('xyz-2', $resultado['lancamentos'][0]['fitid']);
        $this->assertSame(40000, $resultado['saldo_final_centavos']);
        $this->assertSame(80000, $resultado['saldo_inicial_centavos']);
        // OFX informa só o final: inicial é derivado, não informado.
        $this->assertFalse($resultado['saldo_inicial_informado']);
        $this->assertTrue($resultado['saldo_final_informado']);
    }

    public function testCsvComSaldosInformadosDivergentesLancaExcecao(): void
    {
        // SALDO ANTERIOR 1.000,00 + 2.900,00 - 3.500,00 = 400,00, mas a
        // coluna de saldo termina em 999,00: leitura não confere com o arquivo.
        $csv = "Data;Histórico;Docto.;Crédito (R$);Débito (R$);Saldo (R$)\n"
            . "31/12/25;SALDO ANTERIOR;;;;\"1.000,00\";\n"
            . "05/01/26;Pix Recebido;0655218;\"2.900,00\";;\"3.900,00\";\n"
            . "06/01/26;Pix Enviado;1734115;;\"-3.500,00\";\"999,00\";\n";

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/não conferem/');
        ExtratoParser::parse($csv, 'extrato.csv');
    }

    public function testCsvComSaldosInformadosConferentesPassa(): void
    {
        $csv = "Data;Descrição;Valor;Saldo\n"
            . "31/12/25;SALDO ANTERIOR;;1.000,00\n"
            . "01/01/2026;Salário;5.000,00;6.000,00\n";

        $resultado = ExtratoParser::parse($csv, 'extrato.csv');

        $this->assertTrue($resultado['saldo_inicial_informado']);
        $this->assertTrue($resultado['saldo_final_informado']);
        $this->assertSame(100000, $resultado['saldo_inicial_centavos']);
        $this->assertSame(600000, $resultado['saldo_final_centavos']);
    }
}
