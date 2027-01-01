<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testEscapeNeutralizaHtmlEAtributos(): void
    {
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', View::escape('<script>alert(1)</script>'));
        $this->assertSame('&quot; onmouseover=&quot;x', View::escape('" onmouseover="x'));
        $this->assertSame('&#039;', View::escape("'"));
    }

    public function testEscapeAceitaInteiroENulo(): void
    {
        $this->assertSame('42', View::escape(42));
        $this->assertSame('', View::escape(null));
    }

    public function testComponentRenderizaString(): void
    {
        $html = View::component('google_button', ['href' => 'https://example.test/auth', 'label' => 'Entrar com Google']);
        $this->assertStringContainsString('https://example.test/auth', $html);
    }

    public function testAssetUrlVersionaComMd5DoArquivo(): void
    {
        View::setPublicDir(__DIR__ . '/../../public');

        $esperado = '/js/App.js?v=' . md5_file(__DIR__ . '/../../public/js/App.js');
        $this->assertSame($esperado, View::assetUrl('js/App.js'));
        // Segunda chamada no mesmo request devolve a mesma URL (cache por request).
        $this->assertSame($esperado, View::assetUrl('js/App.js'));
    }

    public function testAssetUrlVersionaCssComMd5DoArquivo(): void
    {
        View::setPublicDir(__DIR__ . '/../../public');

        $esperado = '/css/app.css?v=' . md5_file(__DIR__ . '/../../public/css/app.css');
        $this->assertSame($esperado, View::assetUrl('css/app.css'));
        ob_start();
        View::partial('layout', 'head', ['title' => 'Teste']);
        $html = (string)ob_get_clean();
        $this->assertStringContainsString('href="' . $esperado . '"', $html);
    }

    public function testAssetUrlArquivoInexistenteDevolveSemVersao(): void
    {
        View::setPublicDir(__DIR__ . '/../../public');

        $this->assertSame('/js/nao-existe.js', View::assetUrl('js/nao-existe.js'));
    }

    public function testComponentInexistenteLancaExcecao(): void
    {
        $this->expectException(\RuntimeException::class);
        View::component('nao_existe');
    }
}
