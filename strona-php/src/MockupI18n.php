<?php
declare(strict_types=1);

namespace Jsjd;

/**
 * Teksty stałe z makiety: szablony są pisane po polsku, a wersje EN/DE/ES
 * podstawia słownik locales/mk.json (zbudowany z angielskiej, niemieckiej
 * i hiszpańskiej wersji makiety). Tłumaczone są całe węzły tekstowe
 * oraz atrybuty alt, aria-label, placeholder i title.
 */
final class MockupI18n
{
    private static ?array $dict = null;
    private static array $num = [];
    private const NUM = '/\d+(?:[ .,]\d+)*/u';

    /** Gdy nie ma dokładnego tekstu, próbuje wzorca z liczbami (np. „JSJD 2027 · nowość”). */
    private static function byPattern(string $k, string $lang): ?string
    {
        if (!preg_match_all(self::NUM, $k, $m)) {
            return null;
        }
        if (!isset(self::$num[$lang])) {
            self::$num[$lang] = [];
            foreach (self::dict($lang) as $src => $dst) {
                $a = preg_match_all(self::NUM, (string) $src);
                if ($a && $a === preg_match_all(self::NUM, (string) $dst)) {
                    self::$num[$lang][preg_replace(self::NUM, '#', (string) $src)] = preg_replace(self::NUM, '#', (string) $dst);
                }
            }
        }
        $pat = preg_replace(self::NUM, '#', $k);
        if (!isset(self::$num[$lang][$pat])) {
            return null;
        }
        $nums = $m[0];
        $i = 0;
        return preg_replace_callback('/#/', static function () use (&$i, $nums) { return $nums[$i++] ?? ''; }, self::$num[$lang][$pat]);
    }

    public static function dict(string $lang): array
    {
        if (self::$dict === null) {
            $file = APP_ROOT . '/locales/mk.json';
            self::$dict = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }
        return self::$dict[$lang] ?? [];
    }

    public static function tr(string $text, string $lang): string
    {
        if ($lang === 'pl') {
            return $text;
        }
        $d = self::dict($lang);
        $k = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        return $d[$k] ?? self::byPattern($k, $lang) ?? $text;
    }

    public static function html(string $html, string $lang): string
    {
        if ($lang === 'pl' || $html === '') {
            return $html;
        }
        $d = self::dict($lang);
        if (!$d) {
            return $html;
        }
        $look = static function (string $raw) use ($d, $lang): ?string {
            $plain = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $k = trim(preg_replace('/\s+/u', ' ', $plain) ?? $plain);
            if ($k === '' || !preg_match('/\pL/u', $k)) {
                return null;
            }
            return $d[$k] ?? self::byPattern($k, $lang);
        };
        // Pomijamy zawartość <script> i <style>.
        $parts = preg_split('#(<script\b.*?</script>|<style\b.*?</style>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }
            $part = preg_replace_callback('/>([^<>]+)</u', static function ($m) use ($look) {
                $t = $look($m[1]);
                if ($t === null) {
                    return $m[0];
                }
                preg_match('/^\s*/u', $m[1], $a);
                preg_match('/\s*$/u', $m[1], $b);
                return '>' . $a[0] . htmlspecialchars($t, ENT_NOQUOTES, 'UTF-8') . $b[0] . '<';
            }, $part) ?? $part;
            $part = preg_replace_callback('/\b(alt|aria-label|placeholder|title)="([^"]*)"/u', static function ($m) use ($look) {
                $t = $look($m[2]);
                return $t === null ? $m[0] : $m[1] . '="' . htmlspecialchars($t, ENT_QUOTES, 'UTF-8') . '"';
            }, $part) ?? $part;
            $parts[$i] = $part;
        }
        return implode('', $parts);
    }
}
