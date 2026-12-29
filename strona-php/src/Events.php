<?php

declare(strict_types=1);

namespace Jsjd;

/**
 * Godziny w jednym wydarzeniu i zapisy na nie.
 * Pole „Godziny” w panelu: każda godzina w osobnej linii, np.
 *   15:00–17:00 | Kolędowanie I | 300
 * Nazwa i limit miejsc są opcjonalne. Bilety (rodzaj, cena, pula) są w osobnym polu.
 */
final class Events
{
    public const FORM = 'wydarzenie';

    /** @return list<array{key: string, time: string, label: string, limit: ?int, text: string}> */
    public static function times(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/u', (string) $raw) as $line) {
            $parts = array_values(array_filter(array_map('trim', explode('|', $line)), fn ($p) => $p !== ''));
            if (!$parts) {
                continue;
            }
            $time = '';
            $limit = null;
            $label = [];
            foreach ($parts as $p) {
                if ($time === '' && preg_match('/^\d{1,2}[:.]\d{2}/', $p)) {
                    $time = preg_replace('/\s*[-–—]\s*/u', '–', str_replace('.', ':', $p));
                } elseif ($limit === null && preg_match('/^\d+$/', $p)) {
                    $limit = (int) $p;
                } else {
                    $label[] = $p;
                }
            }
            $label = implode(' ', $label);
            $out[] = ['key' => (string) count($out), 'time' => $time, 'label' => $label, 'limit' => $limit ?: null, 'text' => trim($time . ($label !== '' ? ' ' . $label : ''))];
        }
        return $out;
    }

    /**
     * Bilety: każdy w osobnej linii „godzina | rodzaj | cena | pula”, np. „15:00 | Bilet zwykły | 69,99 | 250”.
     * @return list<array{key: string, time: string, label: string, price: int, pool: ?int}>
     */
    public static function tickets(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/u', (string) $raw) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 2 || $parts[1] === '') {
                continue;
            }
            $price = Util::parseMoney($parts[2] ?? '0') ?? 0;
            $pool = isset($parts[3]) && preg_match('/^\d+$/', $parts[3]) ? (int) $parts[3] : null;
            $out[] = ['key' => 't' . count($out), 'time' => str_replace('.', ':', $parts[0]), 'label' => $parts[1], 'price' => $price, 'pool' => $pool];
        }
        return $out;
    }

    /** Ile miejsc zajęto: na godzinę (klucz godziny) i na rodzaj biletu (klucz biletu). Bez zgłoszeń odrzuconych. */
    public static function taken(int $eventId): array
    {
        $sum = [];
        foreach (Db::all("SELECT data FROM submissions WHERE form = ? AND status <> 'rejected'", [self::FORM]) as $r) {
            $d = json_decode((string) $r['data'], true) ?: [];
            if ((int) ($d['event_id'] ?? 0) !== $eventId) {
                continue;
            }
            $k = (string) ($d['slot_key'] ?? '0');
            $sum[$k] = ($sum[$k] ?? 0) + max(1, (int) ($d['people'] ?? 1));
            foreach ((array) ($d['ticket_qty'] ?? []) as $tk => $q) {
                $sum[$tk] = ($sum[$tk] ?? 0) + (int) $q;
            }
        }
        return $sum;
    }

    /** Godziny z wolnymi miejscami i biletami (free = null oznacza brak limitu). */
    public static function slots(array $event): array
    {
        $times = self::times($event['times'] ?? '');
        if (!$times) {
            $t = Util::fmtTime($event['starts_at'] ?? null);
            $times = [['key' => '0', 'time' => $t, 'label' => '', 'limit' => null, 'text' => $t]];
        }
        $taken = self::taken((int) ($event['id'] ?? 0));
        $limit = (int) ($event['reg_limit'] ?? 0);
        $tickets = self::tickets($event['tickets'] ?? '');
        foreach ($times as &$t) {
            $t['limit'] ??= $limit ?: null;
            $t['taken'] = $taken[$t['key']] ?? 0;
            $t['free'] = $t['limit'] === null ? null : max(0, $t['limit'] - $t['taken']);
            $t['tickets'] = [];
            $start = substr($t['time'], 0, 5);
            foreach ($tickets as $tk) {
                if (count($times) === 1 || ($start !== '' && str_starts_with(str_pad($tk['time'], 5, '0', STR_PAD_LEFT), $start))) {
                    $tk['taken'] = $taken[$tk['key']] ?? 0;
                    $tk['free'] = $tk['pool'] === null ? null : max(0, $tk['pool'] - $tk['taken']);
                    $t['tickets'][] = $tk;
                }
            }
            if ($t['tickets']) {
                $free = array_column($t['tickets'], 'free');
                $t['free'] = in_array(null, $free, true) ? $t['free'] : array_sum($free);
            }
        }
        return $times;
    }

    public static function maxPerOrder(array $event): int
    {
        return max(1, (int) ($event['reg_max'] ?? 0) ?: 5);
    }

    public static function byCode(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{2,6}$/', $code)) {
            return null;
        }
        foreach (Db::all('SELECT * FROM submissions WHERE form = ? AND data LIKE ?', [self::FORM, '%"code":"' . $code . '"%']) as $r) {
            return $r;
        }
        return null;
    }

    /** E-mail z biletem (po opłaceniu albo od razu przy bezpłatnym zapisie) i powiadomienie dla organizatorów. */
    public static function sendTicket(array $sub): void
    {
        $d = json_decode((string) $sub['data'], true) ?: [];
        $s = Settings::all();
        $e = Db::one('SELECT * FROM events WHERE id = ?', [(int) ($d['event_id'] ?? 0)]);
        $where = $e && $e['place'] ? "{$e['place']}, {$e['city']}\n" : '';
        $text = "{$d['event']}\n{$d['slot']}\n$where\n{$d['tickets']}" . (!empty($d['total']) ? "\nZapłacono: " . Util::money($d['total']) : '')
            . "\n\nKOD BILETU: {$d['code']}\nPokaż ten kod (w telefonie albo wydrukowany) przy wejściu.";
        Mail::send((string) $sub['email'], "[JSJD] Twój bilet: {$d['event']}", "Dzień dobry {$sub['first_name']},\n\ndziękujemy! To Twój bilet.\n\n$text\n\n{$s['foundation_name']}\n" . Env::siteUrl());
        Mail::send((string) $s['notify_email'], "[JSJD] {$d['event']}: {$sub['first_name']} {$sub['last_name']}" . (!empty($d['total']) ? ' (opłacone)' : ''), "$text\nTelefon: " . ($d['phone'] ?? '') . "\nE-mail: {$sub['email']}\n\nPanel: " . Env::siteUrl() . "/panel/bilety?wydarzenie=" . (int) ($d['event_id'] ?? 0), (string) $sub['email']);
    }

    /** Powiadomienie Tpay o płatności: bilety (S…), sklep (O…), darowizny (D…). POST bez sesji i CSRF. Odpowiedź „TRUE” kończy ponawianie. */
    public static function tpayNotification(): void
    {
        $raw = (string) file_get_contents('php://input');
        parse_str($raw, $p);
        header('Content-Type: text/plain; charset=utf-8');
        if (!Tpay::verifyJws($raw, (string) ($_SERVER['HTTP_X_JWS_SIGNATURE'] ?? '')) || !Tpay::verifyMd5($p)) {
            error_log('Tpay: odrzucone powiadomienie (zły podpis) ' . mb_substr($raw, 0, 300));
            http_response_code(400);
            echo 'FALSE';
            return;
        }
        $crc = (string) ($p['tr_crc'] ?? '');
        $status = strtolower((string) ($p['tr_status'] ?? ''));
        $paid = (int) round((float) ($p['tr_paid'] ?? $p['tr_amount'] ?? 0) * 100);
        if (preg_match('/^O(\d+)$/', $crc, $m)) {
            $o = Db::one('SELECT * FROM orders WHERE id = ?', [(int) $m[1]]);
            if ($o && $status === 'true' && $o['status'] === 'new') {
                $ok = $paid >= (int) $o['total'];
                Db::update('orders', ['status' => $ok ? 'paid' : 'new', 'notes' => trim($o['notes'] . "\nTpay {$p['tr_id']}: wpłata " . Util::money($paid)), 'updated_at' => Util::now()], 'id = ?', [$o['id']]);
                Db::insert('activity', ['what' => "Opłacono zamówienie #{$o['number']} (Tpay)", 'section' => 'Sklep', 'who' => 'Tpay']);
                $s = Settings::all();
                Mail::send((string) (($s['shop_notify_email'] ?? '') ?: $s['notify_email']), "[JSJD sklep] Opłacone: zamówienie #{$o['number']} · " . Util::money($paid), "Tpay potwierdził wpłatę za zamówienie #{$o['number']}.\n\nPanel: " . Env::siteUrl() . "/panel/zamowienia/{$o['id']}");
                Mail::send((string) $o['email'], "[JSJD] Zamówienie #{$o['number']} opłacone", "Dziękujemy! Otrzymaliśmy wpłatę za zamówienie #{$o['number']}. Damy znać, gdy paczka zostanie wysłana.\n\n{$s['foundation_name']}\n" . Env::siteUrl());
            }
            echo 'TRUE';
            return;
        }
        if (preg_match('/^D(\d+)$/', $crc, $m)) {
            $dn = Db::one('SELECT * FROM donations WHERE id = ?', [(int) $m[1]]);
            if ($dn && $status === 'true' && $dn['status'] !== 'paid') {
                Db::update('donations', ['status' => 'paid', 'amount' => $paid ?: $dn['amount'], 'tpay_id' => (string) ($p['tr_id'] ?? ''), 'updated_at' => Util::now()], 'id = ?', [$dn['id']]);
                Db::insert('activity', ['what' => 'Darowizna online ' . Util::money($paid) . ($dn['name'] ? " · {$dn['name']}" : ''), 'section' => 'Wsparcie', 'who' => 'Tpay']);
                $s = Settings::all();
                Mail::send((string) $dn['email'], '[JSJD] Dziękujemy za darowiznę', 'Dziękujemy za wsparcie! Otrzymaliśmy darowiznę ' . Util::money($paid) . " na cele statutowe Fundacji.\n\n{$s['foundation_name']}\n" . Env::siteUrl());
            } elseif ($dn && $status === 'chargeback') {
                Db::update('donations', ['status' => 'refunded', 'updated_at' => Util::now()], 'id = ?', [$dn['id']]);
            }
            echo 'TRUE';
            return;
        }
        $sub = preg_match('/^S(\d+)$/', (string) ($p['tr_crc'] ?? ''), $m) ? Db::one('SELECT * FROM submissions WHERE id = ? AND form = ?', [(int) $m[1], self::FORM]) : null;
        if (!$sub) {
            echo 'TRUE';
            return;
        }
        $d = json_decode((string) $sub['data'], true) ?: [];
        if ($status === 'true' && empty($d['paid_at'])) {
            $d['paid_at'] = Util::now();
            $d['tpay_id'] = (string) ($p['tr_id'] ?? '');
            $d['paid'] = $paid;
            $ok = $paid >= (int) ($d['total'] ?? 0);
            if (!$ok) {
                $d['payment_note'] = 'Wpłacono mniej niż cena biletów';
            }
            Db::update('submissions', ['data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'status' => $ok ? 'accepted' : 'new', 'updated_at' => Util::now()], 'id = ?', [$sub['id']]);
            Db::insert('activity', ['what' => mb_substr("Opłacono bilety: {$sub['first_name']} {$sub['last_name']} ({$d['event']})", 0, 250), 'section' => 'Bilety', 'who' => 'Tpay']);
            if ($ok) {
                self::sendTicket(Db::one('SELECT * FROM submissions WHERE id = ?', [$sub['id']]));
            }
        } elseif ($status === 'chargeback') {
            $d['refunded_at'] = Util::now();
            Db::update('submissions', ['data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'status' => 'rejected', 'updated_at' => Util::now()], 'id = ?', [$sub['id']]);
        }
        echo 'TRUE';
    }

    /**
     * Po zapisie w panelu: godziny wydarzenia z pól „Początek” i „Godzina drugiego koncertu”.
     * Nazwy, godziny końca i limity zapisane wcześniej przy tych samych godzinach zostają.
     */
    public static function normalizeTimes(int $eventId): void
    {
        $e = Db::one('SELECT * FROM events WHERE id = ?', [$eventId]);
        if (!$e) {
            return;
        }
        $t2 = '';
        if (preg_match('/^(\d{1,2})[:.]?(\d{2})$/', trim((string) ($e['time2'] ?? '')), $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
            $t2 = sprintf('%02d:%s', $m[1], $m[2]);
        }
        $start = Util::fmtTime($e['starts_at']);
        $old = [];
        foreach (preg_split('/\R/u', (string) ($e['times'] ?? '')) as $line) {
            foreach (self::times($line) as $t) {
                $old[str_pad(substr($t['time'], 0, 5), 5, '0', STR_PAD_LEFT)] = trim($line);
            }
        }
        $times = null;
        if ($t2 !== '' && $t2 !== $start) {
            $lines = [];
            foreach ([$start, $t2] as $h) {
                $lines[] = $old[$h] ?? $h;
            }
            $times = implode("\n", $lines);
        }
        Db::update('events', ['times' => $times, 'time2' => $t2 ?: null], 'id = ?', [$eventId]);
    }

    /** Kafelek wydarzenia w Aktualnościach: wpis tworzony, aktualizowany albo usuwany razem z wydarzeniem. */
    public static function syncNews(int $eventId): void
    {
        $e = Db::one('SELECT * FROM events WHERE id = ?', [$eventId]);
        $post = Db::one('SELECT * FROM posts WHERE event_id = ?', [$eventId]);
        if (!$e || empty($e['in_news'])) {
            if ($post) {
                Db::delete('posts', 'id = ?', [$post['id']]);
            }
            return;
        }
        $thumb = ($e['tile'] ?? 'thumb') !== 'poster' && !empty($e['thumb_id']);
        $desc = json_decode((string) ($e['description'] ?? ''), true) ?: [];
        $lead = [];
        foreach ((array) $desc as $l => $html) {
            $lead[$l] = Util::truncateWords(Util::stripHtml((string) $html), 30);
        }
        $data = [
            'title' => $e['title'], 'lead' => $lead ? json_encode($lead, JSON_UNESCAPED_UNICODE) : null, 'body' => null,
            'media_id' => $thumb ? $e['thumb_id'] : $e['media_id'], 'image_url' => $thumb ? null : ($e['image_url'] ?? null), 'link' => self::path($e),
            'img_fit' => ($e['tile'] ?? '') === 'poster' ? 'contain' : null,
            'category' => 'wydarzenia', 'status' => $e['status'], 'updated_at' => Util::now(),
        ];
        if ($post) {
            unset($data['body']);
            Db::update('posts', $data, 'id = ?', [$post['id']]);
            return;
        }
        $slug = Util::slugify(I18n::pick($e['title'], 'pl'), 100) ?: 'wydarzenie-' . $eventId;
        if (Db::one('SELECT id FROM posts WHERE slug = ?', [$slug])) {
            $slug .= '-' . $eventId;
        }
        Db::insert('posts', [...$data, 'slug' => $slug, 'event_id' => $eventId, 'published_at' => Util::now()]);
    }

    public static function path(array $e): string
    {
        $title = I18n::pick($e['title'] ?? null, 'pl');
        return '/wydarzenia/' . (int) $e['id'] . '-' . Util::slugify($title, 60);
    }
}
