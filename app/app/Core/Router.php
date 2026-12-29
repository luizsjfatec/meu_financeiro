<?php

declare(strict_types=1);

namespace App\Core;

/** Roteador por método + caminho exato (sem parâmetros de rota). */
final class Router
{
    /** @var array<string, array<string, array{0: class-string, 1: string}>> */
    private array $routes = [];

    /** @param array{0: class-string, 1: string} $handler */
    public function get(string $path, array $handler): void
    {
        $this->routes['GET'][$path] = $handler;
    }

    /** @param array{0: class-string, 1: string} $handler */
    public function post(string $path, array $handler): void
    {
        $this->routes['POST'][$path] = $handler;
    }

    public function dispatch(string $method, string $path): void
    {
        $handler = $this->routes[$method][$path] ?? null;

        if ($handler === null) {
            // Caminho existe em outro método -> 405; senão 404.
            foreach ($this->routes as $otherMethod => $paths) {
                if ($otherMethod !== $method && isset($paths[$path])) {
                    http_response_code(405);
                    View::render('errors/405', ['title' => 'Método não permitido']);
                    return;
                }
            }
            http_response_code(404);
            View::render('errors/404', ['title' => 'Página não encontrada']);
            return;
        }

        if ($method === 'POST') {
            Auth::requireCsrf();
        }

        [$controllerClass, $action] = $handler;
        $controller = new $controllerClass();
        $controller->$action();
    }
}
