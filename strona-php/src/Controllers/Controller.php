<?php
declare(strict_types=1);

namespace Jsjd\Controllers;

use Jsjd\Http\Request;
use Jsjd\I18n;
use Jsjd\View;

/**
 * Wspólna część kontrolerów: lista adresów i pomocnicze odpowiedzi.
 * Akcja zwraca false, gdy nie obsłużyła adresu (np. brak wpisu) — wtedy szukamy dalej, a na końcu jest 404.
 */
abstract class Controller
{
    public function __construct(protected Request $req)
    {
    }

    /** @return array<int, array{0:string, 1:string, 2:string}> [metoda, wzór, akcja] */
    abstract protected function routes(): array;

    public function dispatch(): bool
    {
        foreach ($this->routes() as [$methods, $pattern, $action]) {
            if (!in_array($this->req->method, explode('|', $methods), true) && !($this->req->method === 'HEAD' && str_contains($methods, 'GET'))) {
                continue;
            }
            $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#u';
            if (!preg_match($re, $this->req->path, $m)) {
                continue;
            }
            $this->req->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            if ($this->$action(...array_values($this->req->params)) !== false) {
                return true;
            }
        }
        return false;
    }

    protected function render(string $template, array $vars = [], int $status = 200): bool
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo View::render($template, $vars);
        return true;
    }

    protected function redirect(string $to, int $status = 303): bool
    {
        header('Location: ' . $to, true, $status);
        return true;
    }

    protected function json(mixed $data, int $status = 200): bool
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        return true;
    }

    protected function t(string $key, array $vars = []): string
    {
        return I18n::t($this->req->lang, $key, $vars);
    }

    protected function url(string $path): string
    {
        return I18n::url($this->req->lang, $path);
    }

    protected function flash(string $msg): void
    {
        $_SESSION['flash'] = $msg;
    }

    protected function pageNo(): int
    {
        return max(1, (int) ($this->req->query['strona'] ?? 1));
    }
}
