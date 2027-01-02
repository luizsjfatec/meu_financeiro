<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Cliente genérico do Gemini no Vertex AI (generateContent),
 * autenticado por conta de serviço (OAuth2 JWT bearer).
 *
 * Camada de transporte, sem domínio: qualquer serviço que precise
 * chamar o modelo (extratos, faturas, análise de orçamento, ...)
 * monta as `parts` e escolhe gerarJson() ou gerarTexto().
 * Partes são passadas verbatim: ['text' => ...] ou
 * ['inlineData' => ['mimeType' => ..., 'data' => base64]].
 *
 * Configuração (ambiente): GOOGLE_APPLICATION_CREDENTIALS apontando
 * para o JSON da conta de serviço (nunca versionar) e GEMINI_MODEL
 * (default gemini-3.5-flash-lite). Sem credencial configurada,
 * isConfigured() é falso.
 *
 * A resposta do modelo é entrada não confiável: quem chama valida
 * o conteúdo. Esta camada só garante transporte, HTTP 2xx,
 * candidate presente e finishReason STOP (ou ausente).
 */
final class GeminiCliente
{
    private const MODELO_PADRAO = 'gemini-3.5-flash-lite';
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';
    private const GRANT_TYPE = 'urn:ietf:params:oauth:grant-type:jwt-bearer';

    /** @var callable(string, string, string): array{status:int, body:string} */
    private $gerar;

    /** @var callable(string, string): array{status:int, body:string} */
    private $obterToken;

    private ?string $token = null;
    private int $tokenValidoAte = 0;

    /**
     * @param null|callable(string $url, string $jsonBody, string $token): array{status:int, body:string} $gerar
     *        transporte de generateContent (default: curl com Bearer)
     * @param null|callable(string $tokenUrl, string $assertion): array{status:int, body:string} $obterToken
     *        transporte do token endpoint (default: curl form-encoded)
     */
    public function __construct(?callable $gerar = null, ?callable $obterToken = null)
    {
        $this->gerar = $gerar ?? self::gerarViaCurl(...);
        $this->obterToken = $obterToken ?? self::tokenViaCurl(...);
    }

    public static function isConfigured(): bool
    {
        $caminho = getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: '';
        return $caminho !== '' && is_file($caminho);
    }

    public function modelo(): string
    {
        $modelo = getenv('GEMINI_MODEL') ?: '';
        return $modelo !== '' ? $modelo : self::MODELO_PADRAO;
    }

    /**
     * Gera resposta JSON do modelo (responseMimeType application/json).
     *
     * @param list<array<string,mixed>> $partes
     * @param array<string,mixed> $generationConfig
     * @return array<string,mixed>
     */
    public function gerarJson(array $partes, array $generationConfig = []): array
    {
        $texto = $this->gerarTextoBruto(
            $partes,
            array_merge(['responseMimeType' => 'application/json'], $generationConfig)
        );
        $decodificado = json_decode($texto, true);
        if (!is_array($decodificado)) {
            throw new RuntimeException('JSON do modelo inválido');
        }
        return $decodificado;
    }

    /**
     * Gera resposta em texto livre.
     *
     * @param list<array<string,mixed>> $partes
     * @param array<string,mixed> $generationConfig
     */
    public function gerarTexto(array $partes, array $generationConfig = []): string
    {
        return $this->gerarTextoBruto($partes, $generationConfig);
    }

    /**
     * @param list<array<string,mixed>> $partes
     * @param array<string,mixed> $generationConfig
     */
    private function gerarTextoBruto(array $partes, array $generationConfig): string
    {
        $payload = ['contents' => [['role' => 'user', 'parts' => $partes]]];
        if ($generationConfig !== []) {
            $payload['generationConfig'] = $generationConfig;
        }
        $credencial = $this->lerCredencial();
        $url = 'https://aiplatform.googleapis.com/v1/projects/' . rawurlencode((string) $credencial['project_id'])
            . '/locations/global/publishers/google/models/' . rawurlencode($this->modelo()) . ':generateContent';
        $resposta = ($this->gerar)($url, (string) json_encode($payload), $this->accessToken($credencial));
        if ($resposta['status'] < 200 || $resposta['status'] >= 300) {
            throw new RuntimeException('generateContent HTTP ' . $resposta['status']);
        }
        $json = json_decode($resposta['body'], true);
        if (!is_array($json) || !isset($json['candidates'][0]) || !is_array($json['candidates'][0])) {
            throw new RuntimeException('resposta sem candidates');
        }
        $finish = (string) ($json['candidates'][0]['finishReason'] ?? '');
        if ($finish !== '' && $finish !== 'STOP') {
            throw new RuntimeException('finishReason=' . $finish);
        }
        $texto = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($texto) || trim($texto) === '') {
            throw new RuntimeException('resposta sem texto');
        }
        return $texto;
    }

    /** @return array<string,mixed> */
    private function lerCredencial(): array
    {
        $caminho = getenv('GOOGLE_APPLICATION_CREDENTIALS') ?: '';
        $json = $caminho !== '' ? file_get_contents($caminho) : false;
        $dados = $json === false ? null : json_decode($json, true);
        if (!is_array($dados)
            || ($dados['type'] ?? '') !== 'service_account'
            || !isset($dados['project_id'], $dados['client_email'], $dados['private_key'], $dados['token_uri'])
        ) {
            throw new RuntimeException('credencial de conta de serviço inválida');
        }
        return $dados;
    }

    /** @param array<string,mixed> $credencial */
    private function accessToken(array $credencial): string
    {
        if ($this->token !== null && time() < $this->tokenValidoAte) {
            return $this->token;
        }
        $agora = time();
        $jwt = $this->criarJwt($credencial, $agora, $agora + 3600);
        $resposta = ($this->obterToken)((string) $credencial['token_uri'], $jwt);
        if ($resposta['status'] < 200 || $resposta['status'] >= 300) {
            throw new RuntimeException('token endpoint HTTP ' . $resposta['status']);
        }
        $json = json_decode($resposta['body'], true);
        if (!is_array($json) || !isset($json['access_token']) || !is_string($json['access_token'])) {
            throw new RuntimeException('token endpoint sem access_token');
        }
        $this->token = $json['access_token'];
        $expiraEm = isset($json['expires_in']) && is_numeric($json['expires_in']) ? (int) $json['expires_in'] : 3600;
        $this->tokenValidoAte = $agora + max(0, $expiraEm - 60);
        return $this->token;
    }

    /** @param array<string,mixed> $credencial */
    private function criarJwt(array $credencial, int $iat, int $exp): string
    {
        $header = self::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '{}');
        $claims = self::b64url(json_encode([
            'iss' => (string) $credencial['client_email'],
            'sub' => (string) $credencial['client_email'],
            'scope' => self::SCOPE,
            'aud' => (string) $credencial['token_uri'],
            'iat' => $iat,
            'exp' => $exp,
        ]) ?: '{}');
        $assinatura = '';
        if (!openssl_sign($header . '.' . $claims, $assinatura, (string) $credencial['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('falha ao assinar JWT');
        }
        return $header . '.' . $claims . '.' . self::b64url($assinatura);
    }

    private static function b64url(string $dados): string
    {
        return rtrim(strtr(base64_encode($dados), '+/', '-_'), '=');
    }

    /** @return array{status:int, body:string} */
    private static function gerarViaCurl(string $url, string $jsonBody, string $token): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonBody,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        ]);
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => $resp === false ? '' : $resp];
    }

    /** @return array{status:int, body:string} */
    private static function tokenViaCurl(string $tokenUrl, string $assertion): array
    {
        $ch = curl_init($tokenUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => self::GRANT_TYPE,
                'assertion' => $assertion,
            ]),
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => $resp === false ? '' : $resp];
    }
}
