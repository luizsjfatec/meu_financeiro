<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\GeminiCliente;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * GeminiCliente com transporte fake: nenhum acesso à rede.
 * A credencial é um JSON temporário com chave RSA gerada no teste —
 * nunca uma credencial real.
 */
final class GeminiClienteTest extends TestCase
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

    /** @param array<string,mixed> $respostaDoModelo */
    private function clienteComTexto(
        string $texto,
        ?string &$urlChamada = null,
        ?string &$corpoChamado = null,
        ?int &$chamadasToken = null,
    ): GeminiCliente {
        $corpo = json_encode([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => $texto]]],
            ]],
        ]);
        return new GeminiCliente(
            gerar: static function (string $url, string $jsonBody, string $token) use ($corpo, &$urlChamada, &$corpoChamado): array {
                $urlChamada = $url;
                $corpoChamado = $jsonBody;
                return ['status' => 200, 'body' => $corpo];
            },
            obterToken: static function (string $tokenUrl, string $assertion) use (&$chamadasToken): array {
                $chamadasToken = ($chamadasToken ?? 0) + 1;
                return ['status' => 200, 'body' => json_encode(['access_token' => 'token-fake', 'expires_in' => 3600])];
            },
        );
    }

    public function testGerarJsonDecodificaEPassaPartesVerbatim(): void
    {
        putenv('GEMINI_MODEL=gemini-3.5-flash-lite');
        $url = null;
        $corpo = null;
        $cliente = $this->clienteComTexto('{"total": 42}', $url, $corpo);

        $resultado = $cliente->gerarJson([
            ['text' => 'resuma isto'],
            ['inlineData' => ['mimeType' => 'application/pdf', 'data' => 'QUJD']],
        ], ['temperature' => 0]);

        $this->assertSame(['total' => 42], $resultado);
        $this->assertSame(
            'https://aiplatform.googleapis.com/v1/projects/projeto-teste/locations/global/publishers/google/models/gemini-3.5-flash-lite:generateContent',
            $url
        );
        $payload = json_decode((string) $corpo, true);
        $this->assertSame('user', $payload['contents'][0]['role']);
        $this->assertSame('resuma isto', $payload['contents'][0]['parts'][0]['text']);
        $this->assertSame('QUJD', $payload['contents'][0]['parts'][1]['inlineData']['data']);
        $this->assertSame('application/json', $payload['generationConfig']['responseMimeType']);
        $this->assertSame(0, $payload['generationConfig']['temperature']);
    }

    public function testGerarTextoRetornaTextoCru(): void
    {
        $cliente = $this->clienteComTexto('resposta em texto puro');
        $this->assertSame('resposta em texto puro', $cliente->gerarTexto([['text' => 'oi']]));
    }

    public function testHttpErroLancaRuntimeException(): void
    {
        $cliente = new GeminiCliente(
            gerar: static fn(string $url, string $body, string $token): array => ['status' => 400, 'body' => '{}'],
            obterToken: static fn(string $tokenUrl, string $assertion): array => [
                'status' => 200, 'body' => json_encode(['access_token' => 't', 'expires_in' => 3600]),
            ],
        );
        $this->expectException(RuntimeException::class);
        $cliente->gerarTexto([['text' => 'oi']]);
    }

    public function testTokenEhCacheadoEntreChamadas(): void
    {
        $chamadasToken = 0;
        $url = null;
        $corpo = null;
        $cliente = $this->clienteComTexto('ok', $url, $corpo, $chamadasToken);
        $cliente->gerarTexto([['text' => 'um']]);
        $cliente->gerarTexto([['text' => 'dois']]);
        $this->assertSame(1, $chamadasToken);
    }

    public function testIsConfiguredSemArquivo(): void
    {
        putenv('GOOGLE_APPLICATION_CREDENTIALS=');
        $this->assertFalse(GeminiCliente::isConfigured());
    }

    public function testModeloPadraoSemEnv(): void
    {
        putenv('GEMINI_MODEL');
        $this->assertSame('gemini-3.5-flash-lite', (new GeminiCliente())->modelo());
    }
}
