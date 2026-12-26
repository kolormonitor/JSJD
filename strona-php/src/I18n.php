<?php
declare(strict_types=1);

namespace Jsjd;

/** Wersje językowe: PL bez przedrostka, EN/DE/ES pod /en, /de, /es. */
final class I18n
{
    public const LANGS = ['pl', 'en', 'de', 'es'];
    public const DEFAULT = 'pl';
    public const NAMES = ['pl' => 'Polski', 'en' => 'English', 'de' => 'Deutsch', 'es' => 'Español'];

    private static array $dict = [];

    private static function dict(string $lang): array
    {
        if (!isset(self::$dict[$lang])) {
            $file = APP_ROOT . "/locales/$lang.json";
            self::$dict[$lang] = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }
        return self::$dict[$lang];
    }

    /** Wartość tłumaczona z bazy (JSON lub tekst) jako tablica [pl => …, en => …]. */
    public static function parse(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_array($value)) {
            return $value;
        }
        $v = json_decode((string) $value, true);
        if (is_array($v) && !array_is_list($v)) {
            return $v;
        }
        return ['pl' => (string) $value];
    }

    /** Tekst w danym języku, a gdy go brak, po polsku. */
    public static function pick(mixed $value, ?string $lang = null): string
    {
        $v = self::parse($value);
        $lang = $lang ?: self::DEFAULT;
        $s = $v[$lang] ?? '';
        if (is_string($s) && trim($s) !== '') {
            return $s;
        }
        return is_string($v[self::DEFAULT] ?? null) ? $v[self::DEFAULT] : '';
    }

    /** Języki, w których wartość ma wpisany tekst. */
    public static function filled(mixed $value): array
    {
        $v = self::parse($value);
        return array_values(array_filter(self::LANGS, fn ($l) => isset($v[$l]) && trim((string) $v[$l]) !== ''));
    }

    /** Tekst interfejsu z locales/*.json, z zapasem po polsku. */
    public static function t(string $lang, string $key, array $vars = []): string
    {
        $s = self::dict($lang)[$key] ?? self::dict(self::DEFAULT)[$key] ?? $key;
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }
        return $s;
    }

    public static function url(string $lang, string $path = '/'): string
    {
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        if ($lang === self::DEFAULT) {
            return $path;
        }
        return $path === '/' ? "/$lang" : "/$lang$path";
    }

    /** @return array{0: string, 1: string} [język, reszta ścieżki] */
    public static function split(string $path): array
    {
        if (preg_match('#^/(en|de|es)(/.*)?$#', $path, $m)) {
            return [$m[1], ($m[2] ?? '') !== '' ? $m[2] : '/'];
        }
        return [self::DEFAULT, $path];
    }
}
