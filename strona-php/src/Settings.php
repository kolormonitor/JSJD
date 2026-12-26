<?php
declare(strict_types=1);

namespace Jsjd;

/** Ustawienia strony edytowane w panelu (Ustawienia, Wsparcie, Sklep → Wysyłka). */
final class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $out = Config::get('settings');
            foreach (Db::all('SELECT `key`, value FROM settings') as $r) {
                $v = json_decode((string) $r['value'], true);
                $out[$r['key']] = (json_last_error() === JSON_ERROR_NONE) ? $v : $r['value'];
            }
            self::$cache = $out;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Db::run('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, json_encode($value, JSON_UNESCAPED_UNICODE)]);
        }
        self::$cache = null;
    }

    public static function reset(): void
    {
        self::$cache = null;
    }
}
