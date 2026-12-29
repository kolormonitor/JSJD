<?php
declare(strict_types=1);

namespace Jsjd;

/** Drobne funkcje: daty, kwoty, adresy, tekst. */
final class Util
{
    private const MONTHS = [
        'pl' => ['stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
        'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
    ];
    private const MONTHS_SHORT = [
        'pl' => ['sty', 'lut', 'mar', 'kwi', 'maj', 'cze', 'lip', 'sie', 'wrz', 'paź', 'lis', 'gru'],
        'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        'de' => ['Jan', 'Feb', 'März', 'Apr', 'Mai', 'Juni', 'Juli', 'Aug', 'Sept', 'Okt', 'Nov', 'Dez'],
        'es' => ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'],
    ];

    public static function slugify(?string $s, int $max = 120): string
    {
        $s = (string) $s;
        $s = preg_replace('/\.[a-z0-9]{2,4}$/i', '', $s) ?? $s;
        $map = ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            'Ą' => 'a', 'Ć' => 'c', 'Ę' => 'e', 'Ł' => 'l', 'Ń' => 'n', 'Ó' => 'o', 'Ś' => 's', 'Ź' => 'z', 'Ż' => 'z',
            'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a', 'í' => 'i', 'ú' => 'u', 'ñ' => 'n'];
        $s = strtr($s, $map);
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false) {
                $s = $t;
            }
        }
        $s = strtolower($s);
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        return substr($s, 0, $max);
    }

    /** Data z bazy ('YYYY-MM-DD HH:MM:SS') jako znacznik czasu albo null. */
    public static function ts(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->getTimestamp();
        }
        $t = strtotime(str_replace('T', ' ', (string) $v));
        return $t === false ? null : $t;
    }

    /** Lata zapisane po przecinku jako krótki opis: „2003–2010, 2015, 2026”. */
    public static function yearsLabel(?string $csv): string
    {
        $ys = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $csv), 'is_numeric'))));
        sort($ys);
        $parts = [];
        for ($i = 0, $n = count($ys); $i < $n; $i++) {
            $start = $ys[$i];
            while ($i + 1 < $n && $ys[$i + 1] === $ys[$i] + 1) {
                $i++;
            }
            $parts[] = $start === $ys[$i] ? (string) $start : ($ys[$i] - $start === 1 ? $start . ", " . $ys[$i] : $start . "–" . $ys[$i]);
        }
        return implode(', ', $parts);
    }

    public static function fmtDate(mixed $v, string $lang = 'pl', array $opts = []): string
    {
        $t = self::ts($v);
        if ($t === null) {
            return '';
        }
        if (!empty($opts['short'])) {
            return $lang === 'en' ? date('d/m/Y', $t) : date('d.m.Y', $t);
        }
        $m = (self::MONTHS[$lang] ?? self::MONTHS['pl'])[(int) date('n', $t) - 1];
        $d = (int) date('j', $t);
        $y = date('Y', $t);
        return match ($lang) {
            'en' => "$d $m $y",
            'de' => "$d. $m $y",
            'es' => "$d de $m de $y",
            default => "$d $m $y",
        };
    }

    public static function fmtTime(mixed $v): string
    {
        $t = self::ts($v);
        return $t === null ? '' : date('H:i', $t);
    }

    public static function monthShort(mixed $v, string $lang = 'pl'): string
    {
        $t = self::ts($v);
        return $t === null ? '' : (self::MONTHS_SHORT[$lang] ?? self::MONTHS_SHORT['pl'])[(int) date('n', $t) - 1];
    }

    /** Kwoty są w groszach. */
    public static function money(mixed $grosze): string
    {
        $n = ((int) $grosze) / 100;
        $dec = fmod($n, 1.0) != 0.0 ? 2 : 0;
        return str_replace(' ', "\u{00A0}", number_format($n, $dec, ',', ' ')) . ' zł';
    }

    public static function parseMoney(mixed $s): ?int
    {
        if ($s === null || $s === '') {
            return null;
        }
        $t = str_replace([' ', "\u{00A0}", 'zł', ','], ['', '', '', '.'], (string) $s);
        return is_numeric($t) ? (int) round(((float) $t) * 100) : null;
    }

    /** Wartość do <input type="datetime-local"> lub type="date". */
    public static function inputDate(mixed $v, bool $withTime = true): string
    {
        $t = self::ts($v);
        if ($t === null) {
            return '';
        }
        return $withTime ? date('Y-m-d\TH:i', $t) : date('Y-m-d', $t);
    }

    /** Daty w bazie: 'YYYY-MM-DD HH:MM:SS' albo 'YYYY-MM-DD'. */
    public static function dbDate(mixed $v): ?string
    {
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return $s;
        }
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})(:\d{2})?/', $s, $m)) {
            return null;
        }
        if ((int) $m[2] > 23) {
            return "$m[1] 23:59:00"; // np. „24:00” ze starej strony
        }
        return "$m[1] $m[2]:$m[3]" . (($m[4] ?? '') !== '' ? $m[4] : ':00');
    }

    public static function now(int $plusSeconds = 0): string
    {
        return date('Y-m-d H:i:s', time() + $plusSeconds);
    }

    public static function stripHtml(?string $html): string
    {
        $s = preg_replace('#<br\s*/?>|</(p|li|h[1-6]|div|blockquote)>#i', ' ', (string) $html) ?? '';
        $s = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $s) ?? '';
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    public static function youtubeId(?string $v): ?string
    {
        $s = trim((string) $v);
        if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})#', $s, $m)) {
            return $m[1];
        }
        return preg_match('/^[\w-]{11}$/', $s) ? $s : null;
    }

    public static function e(mixed $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function truncateWords(?string $s, int $n = 30): string
    {
        $w = preg_split('/\s+/u', trim((string) $s)) ?: [];
        return count($w) > $n ? implode(' ', array_slice($w, 0, $n)) . '…' : implode(' ', $w);
    }

    public static function isEmail(?string $s): bool
    {
        return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', (string) $s);
    }

    public static function randomToken(int $bytes = 24): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}
