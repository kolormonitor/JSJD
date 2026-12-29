<?php

declare(strict_types=1);

namespace Jsjd;

/**
 * Płatności Tpay (Open API, https://docs-api.tpay.com).
 * Dane w .env: TPAY_CLIENT_ID, TPAY_CLIENT_SECRET, TPAY_SECURITY_CODE, TPAY_SANDBOX=1 (tryb testowy).
 * Bez TPAY_CLIENT_ID strona przyjmuje rezerwacje z płatnością przelewem.
 */
final class Tpay
{
    public const NOTIFY_PATH = '/tpay/powiadomienie';

    public static function enabled(): bool
    {
        return (string) Env::get('TPAY_CLIENT_ID') !== '' && (string) Env::get('TPAY_CLIENT_SECRET') !== '';
    }

    public static function sandbox(): bool
    {
        return in_array(strtolower((string) Env::get('TPAY_SANDBOX')), ['1', 'true', 'tak', 'yes'], true);
    }

    private static function api(): string
    {
        return self::sandbox() ? 'https://openapi.sandbox.tpay.com' : 'https://api.tpay.com';
    }

    private static function secure(): string
    {
        return self::sandbox() ? 'https://secure.sandbox.tpay.com' : 'https://secure.tpay.com';
    }

    /** @return array{0: int, 1: array} */
    private static function http(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, is_string($raw) ? (json_decode($raw, true) ?: ['raw' => $raw]) : []];
    }

    private static function token(): string
    {
        $file = APP_ROOT . '/storage/cache/tpay-token-' . md5((string) Env::get('TPAY_CLIENT_ID') . self::api()) . '.json';
        $c = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!empty($c['token']) && ($c['until'] ?? 0) > time() + 60) {
            return $c['token'];
        }
        [$code, $r] = self::http('POST', self::api() . '/oauth/auth', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'client_id' => Env::get('TPAY_CLIENT_ID'), 'client_secret' => Env::get('TPAY_CLIENT_SECRET'),
        ]));
        if ($code !== 200 || empty($r['access_token'])) {
            throw new \RuntimeException('Tpay: nie udało się zalogować do API (HTTP ' . $code . '). Sprawdź TPAY_CLIENT_ID, TPAY_CLIENT_SECRET i TPAY_SANDBOX.');
        }
        @file_put_contents($file, json_encode(['token' => $r['access_token'], 'until' => time() + (int) ($r['expires_in'] ?? 3600)]));
        return $r['access_token'];
    }

    /**
     * Zakłada transakcję i zwraca adres płatności, na który przekierowujemy kupującego.
     * $crc wraca w powiadomieniu jako tr_crc.
     */
    public static function create(int $grosze, string $description, string $crc, string $email, string $name, string $returnUrl, string $lang = 'pl'): array
    {
        [$base, $frag] = array_pad(explode('#', $returnUrl, 2), 2, '');
        $ret = fn (string $st) => $base . (str_contains($base, '?') ? '&' : '?') . 'platnosc=' . $st . ($frag !== '' ? '#' . $frag : '');
        $body = [
            'amount' => round($grosze / 100, 2), 'description' => mb_substr($description, 0, 128), 'hiddenDescription' => $crc,
            'lang' => in_array($lang, ['pl', 'en', 'de', 'es'], true) ? ($lang === 'es' ? 'en' : $lang) : 'pl',
            'payer' => ['email' => $email, 'name' => mb_substr($name, 0, 255)],
            'callbacks' => [
                'payerUrls' => ['success' => $ret('ok'), 'error' => $ret('blad')],
                'notification' => ['url' => Env::siteUrl() . self::NOTIFY_PATH],
            ],
        ];
        [$code, $r] = self::http('POST', self::api() . '/transactions', ['Authorization: Bearer ' . self::token(), 'Content-Type: application/json', 'Accept: application/json'], json_encode($body, JSON_UNESCAPED_UNICODE));
        if ($code >= 300 || empty($r['transactionPaymentUrl'])) {
            throw new \RuntimeException('Tpay: nie udało się utworzyć płatności (HTTP ' . $code . '): ' . mb_substr(json_encode($r, JSON_UNESCAPED_UNICODE), 0, 400));
        }
        return $r;
    }

    /** Sprawdza podpis JWS powiadomienia (nagłówek X-JWS-Signature). */
    public static function verifyJws(string $rawBody, string $jws): bool
    {
        $parts = explode('.', $jws);
        if (count($parts) !== 3) {
            return false;
        }
        $header = json_decode((string) self::b64d($parts[0]), true) ?: [];
        $x5u = (string) ($header['x5u'] ?? '');
        if (!str_starts_with($x5u, self::secure() . '/')) {
            return false;
        }
        $cert = self::cert($x5u);
        $root = self::cert(self::secure() . '/x509/tpay-jws-root.pem');
        if (!$cert || !$root || openssl_x509_verify($cert, $root) !== 1) {
            return false;
        }
        $payload = rtrim(strtr(base64_encode($rawBody), '+/', '-_'), '=');
        return openssl_verify($parts[0] . '.' . $payload, (string) self::b64d($parts[2]), $cert, OPENSSL_ALGO_SHA256) === 1;
    }

    public static function verifyMd5(array $p): bool
    {
        $sum = md5(($p['id'] ?? '') . ($p['tr_id'] ?? '') . ($p['tr_amount'] ?? '') . ($p['tr_crc'] ?? '') . (string) Env::get('TPAY_SECURITY_CODE'));
        return hash_equals($sum, (string) ($p['md5sum'] ?? ''));
    }

    private static function b64d(string $s): string|false
    {
        return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
    }

    private static function cert(string $url): ?string
    {
        $file = APP_ROOT . '/storage/cache/tpay-' . md5($url) . '.pem';
        if (is_file($file) && filemtime($file) > time() - 86400) {
            return (string) file_get_contents($file);
        }
        [$code, $r] = self::http('GET', $url);
        $pem = (string) ($r['raw'] ?? '');
        if ($code !== 200 || !str_contains($pem, 'BEGIN CERTIFICATE')) {
            return is_file($file) ? (string) file_get_contents($file) : null;
        }
        @file_put_contents($file, $pem);
        return $pem;
    }
}
