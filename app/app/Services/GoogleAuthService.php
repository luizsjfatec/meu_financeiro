<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;

/**
 * Google OAuth 2.0 (login e vínculo manual).
 *
 * Fluxo: startFlow() gera `state` na sessão e devolve a URL de
 * autorização; o callback troca o `code` por `id_token`
 * (exchangeCode) e verifica a assinatura/claims localmente contra o
 * JWKS do Google (verifyIdToken) — nada de confiar no payload sem
 * validar. A fusão de conta fica em AuthService::handleGoogleIdentity
 * / linkGoogleAccount.
 *
 * Credenciais só via GOOGLE_OAUTH_CLIENT_ID / GOOGLE_OAUTH_CLIENT_SECRET.
 */
final class GoogleAuthService
{
    public const CALLBACK_PATH = '/auth/google/callback';
    public const SCOPES = 'openid email profile';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public static function isConfigured(): bool
    {
        $id = getenv('GOOGLE_OAUTH_CLIENT_ID');
        $secret = getenv('GOOGLE_OAUTH_CLIENT_SECRET');
        return $id && $secret && !str_starts_with($id, 'troque-') && !str_starts_with($secret, 'troque-');
    }

    public static function callbackUrl(): string
    {
        return Auth::absoluteUrl(self::CALLBACK_PATH);
    }

    /** Vínculo manual em "Meus dados" só para contas @gmail.com. */
    public static function isGmailEmail(string $email): bool
    {
        return str_ends_with(strtolower(trim($email)), '@gmail.com');
    }

    /**
     * Inicia um fluxo: guarda state + intenção na sessão e devolve a
     * URL de autorização. Intenções: 'login' | 'vincular'.
     */
    public static function startFlow(string $intent): string
    {
        $state = bin2hex(random_bytes(32));
        $_SESSION['google_oauth'] = ['state' => $state, 'intent' => $intent, 'created_at' => time()];
        return self::authorizationUrl($state);
    }

    /** Consome o state da sessão (uso único). Devolve a intenção se válido. */
    public static function consumeState(string $state): ?string
    {
        $stored = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);
        if (!is_array($stored) || !isset($stored['state'], $stored['intent'])
            || !hash_equals((string) $stored['state'], $state)
            || time() - (int) ($stored['created_at'] ?? 0) > 600) {
            return null;
        }
        return (string) $stored['intent'];
    }

    public static function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => getenv('GOOGLE_OAUTH_CLIENT_ID'),
            'redirect_uri' => self::callbackUrl(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);
    }

    /** Troca o `code` por `id_token`. Devolve o id_token ou null (log sem segredo). */
    public static function exchangeCode(string $code): ?string
    {
        $response = self::httpPost(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => getenv('GOOGLE_OAUTH_CLIENT_ID'),
            'client_secret' => getenv('GOOGLE_OAUTH_CLIENT_SECRET'),
            'redirect_uri' => self::callbackUrl(),
            'grant_type' => 'authorization_code',
        ]);
        $data = $response ? json_decode($response, true) : null;
        $idToken = is_array($data) ? ($data['id_token'] ?? null) : null;
        return is_string($idToken) && $idToken !== '' ? $idToken : null;
    }

    /**
     * Verifica assinatura (RS256 via JWKS), iss, aud e exp do id_token.
     * Devolve os claims ou null se qualquer checagem falhar.
     *
     * @return array{sub:string, email:string, email_verificado:bool, nome?:string}|null
     */
    public static function verifyIdToken(string $idToken): ?array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            return null;
        }
        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $header = json_decode(self::base64UrlDecode($headerB64) ?? '', true);
        $claims = json_decode(self::base64UrlDecode($payloadB64) ?? '', true);
        if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? '') !== 'RS256'
            || !isset($header['kid']) || !isset($claims['sub'], $claims['email'])) {
            return null;
        }
        if (!in_array($claims['iss'] ?? '', self::ISSUERS, true)
            || ($claims['aud'] ?? '') !== getenv('GOOGLE_OAUTH_CLIENT_ID')
            || !isset($claims['exp']) || (int) $claims['exp'] <= time()) {
            return null;
        }
        $signature = self::base64UrlDecode($signatureB64);
        $publicKey = $signature !== null ? self::jwksPublicKey((string) $header['kid']) : null;
        if ($publicKey === null || $signature === null
            || openssl_verify($headerB64 . '.' . $payloadB64, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        $verified = $claims['email_verified'] ?? false;
        return [
            'sub' => (string) $claims['sub'],
            'email' => strtolower((string) $claims['email']),
            'email_verificado' => $verified === true || $verified === 'true',
            'nome' => isset($claims['name']) ? (string) $claims['name'] : null,
        ];
    }

    /** Busca a chave pública do JWKS e monta o PEM (SubjectPublicKeyInfo). */
    private static function jwksPublicKey(string $kid): ?string
    {
        $body = self::httpGet(self::JWKS_URL);
        $jwks = $body ? json_decode($body, true) : null;
        foreach ($jwks['keys'] ?? [] as $key) {
            if (($key['kid'] ?? null) === $kid && ($key['kty'] ?? null) === 'RSA'
                && isset($key['n'], $key['e'])) {
                $n = self::base64UrlDecode((string) $key['n']);
                $e = self::base64UrlDecode((string) $key['e']);
                if ($n !== null && $e !== null) {
                    return self::rsaPem($n, $e);
                }
            }
        }
        return null;
    }

    private static function rsaPem(string $modulus, string $exponent): string
    {
        $rsaPublicKey = self::derSequence(self::derInteger($modulus) . self::derInteger($exponent));
        $algorithm = self::derSequence("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01" . "\x05\x00");
        $bitString = "\x03" . self::derLength(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $der = self::derSequence($algorithm . $bitString);
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function derSequence(string $content): string
    {
        return "\x30" . self::derLength(strlen($content)) . $content;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xff) . $bytes;
            $length >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if (ord($bytes[0]) & 0x80) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . self::derLength(strlen($bytes)) . $bytes;
    }

    private static function base64UrlDecode(string $input): ?string
    {
        $decoded = base64_decode(strtr($input, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }

    private static function httpPost(string $url, array $fields): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $status < 200 || $status >= 300) {
            error_log("Falha no POST {$url} (HTTP {$status})" . ($error ? ": {$error}" : ''));
            return null;
        }
        return (string) $response;
    }

    private static function httpGet(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $status < 200 || $status >= 300) {
            error_log("Falha no GET {$url} (HTTP {$status})" . ($error ? ": {$error}" : ''));
            return null;
        }
        return (string) $response;
    }
}
