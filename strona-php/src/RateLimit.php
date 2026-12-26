<?php
declare(strict_types=1);

namespace Jsjd;

/** Proste ograniczenie liczby prób z jednego adresu IP (tabela rate_limits). */
final class RateLimit
{
    /** Zwraca true, gdy limit nie został przekroczony (i liczy tę próbę). */
    public static function hit(string $bucket, int $limit, int $windowSeconds): bool
    {
        if (Env::get('RATE_LIMIT', 'on') === 'off') {
            return true;
        }
        $key = $bucket . ':' . hash('sha256', Util::clientIp());
        $now = time();
        $row = Db::one('SELECT hits, reset_at FROM rate_limits WHERE `key` = ?', [$key]);
        if (!$row || (int) $row['reset_at'] <= $now) {
            Db::run('REPLACE INTO rate_limits (`key`, hits, reset_at) VALUES (?, 1, ?)', [$key, $now + $windowSeconds]);
            if (random_int(1, 50) === 1) {
                Db::run('DELETE FROM rate_limits WHERE reset_at < ?', [$now]);
            }
            return true;
        }
        Db::run('UPDATE rate_limits SET hits = hits + 1 WHERE `key` = ?', [$key]);
        return (int) $row['hits'] < $limit;
    }
}
