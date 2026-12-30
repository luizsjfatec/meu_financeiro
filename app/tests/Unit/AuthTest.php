<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Auth;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $_POST = [];
    }

    public function testCsrfTokenEhEstavelDentroDaSessao(): void
    {
        $this->assertSame(Auth::csrfToken(), Auth::csrfToken());
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', Auth::csrfToken());
    }

    public function testRequireCsrfAceitaTokenValido(): void
    {
        $_POST['_csrf'] = Auth::csrfToken();
        Auth::requireCsrf();
        $this->addToAssertionCount(1);
    }

    public function testRequireCsrfRecusaTokenAusenteOuErrado(): void
    {
        // requireCsrf renderiza a view 403 antes de lançar; captura o HTML.
        ob_start();
        try {
            Auth::requireCsrf();
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
            return;
        } finally {
            ob_end_clean();
        }
        $this->fail('requireCsrf deveria lançar RuntimeException');
    }

    public function testUserIdSoAceitaInteiro(): void
    {
        $_SESSION['user_id'] = 7;
        $this->assertSame(7, Auth::userId());
        $_SESSION['user_id'] = '7';
        $this->assertNull(Auth::userId());
        $this->assertFalse(Auth::isLoggedIn());
    }
}
