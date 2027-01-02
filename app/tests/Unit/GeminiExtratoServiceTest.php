<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\GeminiCliente;
use App\Services\GeminiExtratoService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * GeminiExtratoService com transporte fake: nenhum acesso à rede.
 * A credencial é um JSON temporário com chave RSA gerada no teste —
 * nunca uma credencial real.
 */
final class GeminiExtratoServiceTest extends TestCase
{
    private string $credencialPath = '';
    private ?string $credencialAnterior = null;
    private ?string $modeloAnterior = null;

    protected function setUp(): void
    {
        $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($chave);
        $exportada = '';
        $this->assertTrue(openssl_pkey_export($chave, $exportada));
        $this->credencialPath = tempnam(sys_get_temp_dir(), 'gemini_cred_') . '.json';
        file_put_contents($this->credencialPath, json_encode([
            'type' => 'service_account',
            'project_id' => 'projeto-teste',
            'private_key_id' => 'fake',
            'private_key' => $exportada,
            'client_email' => 'teste@projeto-teste.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        $this->credencialAnterior = getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: null;
        $this->modeloAnterior = getenv('GEMINI_MODEL') ?: null;
        putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $this->credencialPath);
    }

    protected function tearDown(): void
    {
        if ($this->credencialAnterior === null) {
            putenv('GOOGLE_APPLICATION_CREDENTIALS');
        } else {
            putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $this->credencialAnterior);
        }
        if ($this->modeloAnterior === null) {
            putenv('GEMINI_MODEL');
        } else {
            putenv('GEMINI_MODEL=' . $this->modeloAnterior);
        }
        if ($this->credencialPath !== '' && is_file($this->credencialPath)) {
            unlink($this->credencialPath);
        }
    }

    /** @param array<string,mixed> $jsonDoModelo */
    private function servicoComResposta(array $jsonDoModelo, ?string &$urlChamada = null): GeminiExtratoService
    {
        $corpo = json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => json_encode($jsonDoModelo)]]],
            ]],
        ]);
        return new GeminiExtratoService(new GeminiCliente(
            gerar: static function (string $url, string $jsonBody, string $token) use ($corpo, &$urlChamada): array {
                $urlChamada = $url;
                return ['status' => 200, 'body' => $corpo];
            },
            obterToken: static fn(string $tokenUrl, string $assertion): array => [
                'status' => 200,
                'body' => json_encode(['access_token' => 'token-fake', 'expires_in' => 3600]),
            ],
        ));
    }

    public function testConverterNormalizaDatasValoresESaldos(): void
    {
        $servico = $this->servicoComResposta([
            'saldo_inicial_centavos' => 100000,
            'saldo_final_centavos' => null,
            'lancamentos' => [
                ['data' => '02/01/26', 'descricao' => 'PIX RECEBIDO', 'valor_centavos' => 50000],
                ['data' => '03/01/2026', 'descricao' => 'PADARIA', 'valor_centavos' => -2500],
            ],
        ]);
        $resultado = $servico->converter('%PDF-1.4 fake', 'application/pdf');

        $this->assertSame('pdf', $resultado['formato']);
        $this->assertSame('2026-01-02', $resultado['data_inicial']);
        $this->assertSame('2026-01-03', $resultado['data_final']);
        $this->assertSame(100000, $resultado['saldo_inicial_centavos']);
        $this->assertSame(147500, $resultado['saldo_final_centavos']); // derivado
        $this->assertTrue($resultado['saldo_inicial_informado']);
        $this->assertFalse($resultado['saldo_final_informado']);
        $this->assertSame('2026-01-02', $resultado['lancamentos'][0]['data']);
        $this->assertSame(50000, $resultado['lancamentos'][0]['valor_centavos']);
        $this->assertSame(-2500, $resultado['lancamentos'][1]['valor_centavos']);
        $this->assertNull($resultado['lancamentos'][0]['fitid']);
    }

    public function testUsaEndpointGlobalComModeloDoEnv(): void
    {
        putenv('GEMINI_MODEL=gemini-3.5-flash-lite');
        $url = null;
        $servico = $this->servicoComResposta([
            'saldo_inicial_centavos' => null,
            'saldo_final_centavos' => null,
            'lancamentos' => [
                ['data' => '01/01/2026', 'descricao' => 'A', 'valor_centavos' => 100],
            ],
        ], $url);
        $servico->converter('%PDF-1.4 fake', 'application/pdf');
        $this->assertSame(
            'https://aiplatform.googleapis.com/v1/projects/projeto-teste/locations/global/publishers/google/models/gemini-3.5-flash-lite:generateContent',
            $url
        );
    }

    public function testHttpErroViraInvalidArgumentException(): void
    {
        $servico = new GeminiExtratoService(new GeminiCliente(
            gerar: static fn(string $url, string $body, string $token): array => ['status' => 400, 'body' => '{}'],
            obterToken: static fn(string $tokenUrl, string $assertion): array => [
                'status' => 200, 'body' => json_encode(['access_token' => 't', 'expires_in' => 3600]),
            ],
        ));
        $this->expectException(InvalidArgumentException::class);
        $servico->converter('%PDF-1.4 fake', 'application/pdf');
    }

    public function testJsonQuebradoViraInvalidArgumentException(): void
    {
        $servico = new GeminiExtratoService(new GeminiCliente(
            gerar: static fn(string $url, string $body, string $token): array => [
                'status' => 200,
                'body' => json_encode(['candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => 'isto não é JSON']]],
                ]]]),
            ],
            obterToken: static fn(string $tokenUrl, string $assertion): array => [
                'status' => 200, 'body' => json_encode(['access_token' => 't', 'expires_in' => 3600]),
            ],
        ));
        $this->expectException(InvalidArgumentException::class);
        $servico->converter('%PDF-1.4 fake', 'application/pdf');
    }

    public function testListaVaziaViraInvalidArgumentException(): void
    {
        $servico = $this->servicoComResposta([
            'saldo_inicial_centavos' => null,
            'saldo_final_centavos' => null,
            'lancamentos' => [],
        ]);
        $this->expectException(InvalidArgumentException::class);
        $servico->converter('%PDF-1.4 fake', 'application/pdf');
    }

    public function testRecusaMimeNaoPdf(): void
    {
        $servico = $this->servicoComResposta([]);
        $this->expectException(InvalidArgumentException::class);
        $servico->converter("\xD0\xCF\x11\xE0 fake", 'application/vnd.ms-excel');
    }

    public function testIsConfiguredSemArquivo(): void
    {
        putenv('GOOGLE_APPLICATION_CREDENTIALS=');
        $this->assertFalse(GeminiExtratoService::isConfigured());
    }
}
