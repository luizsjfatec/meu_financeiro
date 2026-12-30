<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\GoogleAuthService;
use PHPUnit\Framework\TestCase;

/**
 * Partes puras de GoogleAuthService: state de uso único e predicados.
 * verifyIdToken com rede/JWKS fica fora — só os rejeitos estruturais
 * (sem assinatura válida) são testados aqui, sem tocar na rede.
 */
final class GoogleAuthServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    public function testIsGmailEmailSoAceitaGmail(): void
    {
        $this->assertTrue(GoogleAuthService::isGmailEmail('user@gmail.com'));
        $this->assertTrue(GoogleAuthService::isGmailEmail('USER@GMAIL.COM'));
        $this->assertFalse(GoogleAuthService::isGmailEmail('user@empresa.com'));
        $this->assertFalse(GoogleAuthService::isGmailEmail('user@googlemail.com'));
        $this->assertFalse(GoogleAuthService::isGmailEmail(''));
    }

    public function testStartFlowGeraStateEConsumeStateEhUsoUnico(): void
    {
        $url = GoogleAuthService::startFlow('login');
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $url);
        $state = (string) ($_SESSION['google_oauth']['state'] ?? '');

        $this->assertNotSame('', $state);
        $this->assertSame('login', GoogleAuthService::consumeState($state));
        // Segunda tentativa com o mesmo state: já consumido.
        $this->assertNull(GoogleAuthService::consumeState($state));
    }

    public function testConsumeStateRecusaStateErradoOuExpirado(): void
    {
        GoogleAuthService::startFlow('vincular');
        $this->assertNull(GoogleAuthService::consumeState('state-errado'));
        $this->assertArrayNotHasKey('google_oauth', $_SESSION);

        GoogleAuthService::startFlow('login');
        $_SESSION['google_oauth']['created_at'] = time() - 601;
        $state = (string) $_SESSION['google_oauth']['state'];
        $this->assertNull(GoogleAuthService::consumeState($state));
    }

    public function testVerifyIdTokenRecusaEstruturaInvalidaSemRede(): void
    {
        $this->assertNull(GoogleAuthService::verifyIdToken('sem-pontos'));
        $this->assertNull(GoogleAuthService::verifyIdToken('a.b'));
        $this->assertNull(GoogleAuthService::verifyIdToken('a.b.c.d'));

        $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'none', 'kid' => 'x'])), '+/', '-_'), '=');
        $payload = rtrim(strtr(base64_encode(json_encode(['sub' => '1', 'email' => 'a@gmail.com'])), '+/', '-_'), '=');
        $this->assertNull(GoogleAuthService::verifyIdToken("{$header}.{$payload}.assinatura"));
    }
}
