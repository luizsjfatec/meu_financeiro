<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;

/**
 * Google OAuth 2.0 — PREPARADO, não implementado nesta fase.
 *
 * Por que só preparado: o usuário ainda vai estudar a implementação e
 * não há credenciais no ambiente (GOOGLE_OAUTH_* são placeholders).
 * O que já está fixado (docs/PLANEJAMENTO.md item 2.1):
 *  - callback: /auth/google/callback (derivada de APP_URL, nunca hardcoded);
 *  - escopos mínimos: openid, email, profile;
 *  - credenciais só via variáveis de ambiente;
 *  - vínculo de conta (decidido 29/12/2026): fusão em qualquer direção —
 *    e-mail já cadastrado por senha + Google do mesmo endereço vira uma
 *    só conta (`AuthService::handleGoogleIdentity` /
 *    `linkGoogleAccount`); a troca de e-mail em "Meus dados" desvincula
 *    o Google.
 *
 * Falta implementar (estudo pendente): troca do `code` por token em
 * oauth2.googleapis.com/token e leitura do `id_token`/userinfo. A regra
 * de negócio de fusão já está em AuthService, pronta para o callback.
 */
final class GoogleAuthService
{
    public const CALLBACK_PATH = '/auth/google/callback';
    public const SCOPES = 'openid email profile';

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
     * URL de autorização do Google. Só deve ser chamada com credenciais
     * configuradas; a troca de código/token ainda não foi implementada.
     */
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
}
