<?php
declare(strict_types=1);

namespace Jsjd\Http;

/** Bieżące żądanie: metoda, ścieżka (bez przedrostka języka), parametry, pliki. */
final class Request
{
    public string $lang = 'pl';
    /** Ścieżka bez /en, /de, /es */
    public string $path;
    public array $params = [];

    public function __construct(
        public string $method,
        public string $fullPath,
        public array $query,
        public array $body,
        public array $files,
        private array $server,
    ) {
        $this->path = $fullPath;
    }

    public static function fromGlobals(): self
    {
        $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }
        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path, $_GET, $_POST, $_FILES, $_SERVER);
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (strtolower($name) === 'content-type') {
            $key = 'CONTENT_TYPE';
        }
        return (string) ($this->server[$key] ?? '');
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('Accept'), 'application/json');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    /** Tekst z formularza (przycięty). */
    public function str(string $key, int $max = 1000): string
    {
        $v = $this->body[$key] ?? '';
        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    public function q(string $key, string $default = ''): string
    {
        $v = $this->query[$key] ?? $default;
        return is_scalar($v) ? (string) $v : $default;
    }

    /** Lista wgranych plików z pola (files[] albo files). @return array<int, array{name:string,tmp_name:string,error:int,size:int,type:string}> */
    public function uploaded(string $field): array
    {
        $f = $this->files[$field] ?? null;
        if (!$f) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [$f];
        }
        $out = [];
        foreach ($f['name'] as $i => $name) {
            $out[] = ['name' => $name, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i], 'type' => $f['type'][$i]];
        }
        return $out;
    }

    public function isHttps(): bool
    {
        return ($this->server['HTTPS'] ?? '') === 'on' || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || (int) ($this->server['SERVER_PORT'] ?? 0) === 443;
    }

    /** Adres z zapytaniem, np. do powrotu po zalogowaniu. */
    public function uri(): string
    {
        return (string) ($this->server['REQUEST_URI'] ?? $this->fullPath);
    }
}
