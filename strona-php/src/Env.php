<?php
declare(strict_types=1);

namespace Jsjd;

/** Ustawienia z pliku .env (KLUCZ=wartość). Zmienne środowiska serwera mają pierwszeństwo. */
final class Env
{
    private static array $vars = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode('=', $line, 2));
            if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) {
                $v = substr($v, 1, -1);
            } elseif (($p = strpos($v, ' #')) !== false) {
                $v = rtrim(substr($v, 0, $p));
            }
            self::$vars[$k] = $v;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        $v = self::$vars[$key] ?? null;
        return ($v === null || $v === '') ? $default : $v;
    }

    public static function set(string $key, ?string $value): void
    {
        self::$vars[$key] = $value;
        putenv($value === null ? $key : "$key=$value");
    }

    public static function isProd(): bool
    {
        return self::get('APP_ENV', 'production') === 'production';
    }

    public static function siteUrl(): string
    {
        return rtrim((string) self::get('SITE_URL', ''), '/');
    }
}
