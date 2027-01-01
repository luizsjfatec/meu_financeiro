<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Renderização de páginas, componentes e partials. */
final class View
{
    private static string $viewsDir = '';

    private static string $publicDir = '';

    /** @var array<string, string> URL já calculada por caminho relativo, por request. */
    private static array $assetUrls = [];

    public static function setViewsDir(string $dir): void
    {
        self::$viewsDir = rtrim($dir, '/');
    }

    public static function setPublicDir(string $dir): void
    {
        self::$publicDir = rtrim($dir, '/');
        self::$assetUrls = [];
    }

    /**
     * URL de asset estático versionada pelo MD5 do arquivo (?v=<md5>).
     * A cada alteração do conteúdo a URL muda, então o navegador trata
     * como recurso novo e um F5 simples baixa a versão nova — sem
     * Ctrl+Shift+R. Sem publicDir configurado ou arquivo ausente,
     * devolve o caminho sem versão (a página não quebra).
     */
    public static function assetUrl(string $relativePath): string
    {
        $url = '/' . ltrim($relativePath, '/');
        if (self::$publicDir === '' || isset(self::$assetUrls[$relativePath])) {
            return self::$assetUrls[$relativePath] ?? $url;
        }
        $hash = is_file(self::$publicDir . '/' . ltrim($relativePath, '/'))
            ? md5_file(self::$publicDir . '/' . ltrim($relativePath, '/'))
            : false;
        return self::$assetUrls[$relativePath] = $hash !== false ? $url . '?v=' . $hash : $url;
    }

    public static function escape(string|int|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Página completa: faz extract() e require (eco). */
    public static function render(string $view, array $data = []): void
    {
        $file = self::$viewsDir . '/' . $view . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("View não encontrada: {$view}");
        }
        extract($data, EXTR_SKIP);
        require $file;
    }

    /** Componente: retorna a string renderizada (buffer de saída).
     *  Parâmetro chamado $component (não $name): com extract(EXTR_SKIP),
     *  um parâmetro $name impediria a prop 'name' do componente. */
    public static function component(string $component, array $data = []): string
    {
        $file = self::$viewsDir . '/components/' . $component . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("Componente não encontrado: {$component}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    /** Fragmento em Views/<modulo>/partials/: inclui (eco). */
    public static function partial(string $module, string $partialName, array $data = []): void
    {
        $file = self::$viewsDir . '/' . $module . '/partials/' . $partialName . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("Partial não encontrado: {$module}/{$partialName}");
        }
        extract($data, EXTR_SKIP);
        require $file;
    }
}
