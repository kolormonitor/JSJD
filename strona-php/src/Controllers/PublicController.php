<?php
declare(strict_types=1);

namespace Jsjd\Controllers;

use Jsjd\Config;
use Jsjd\Content;
use Jsjd\Db;
use Jsjd\Events;
use Jsjd\Env;
use Jsjd\Forms;
use Jsjd\I18n;
use Jsjd\Mail;
use Jsjd\Media;
use Jsjd\RateLimit;
use Jsjd\Settings;
use Jsjd\Tpay;
use Jsjd\Util;

/** Strona publiczna: strona główna, aktualności, wydarzenia, ludzie, filmy, galeria, formularze. */
final class PublicController extends Controller
{
    private const PER_PAGE = 12;
    private const FORM_PATHS = ['chor' => '/dolacz/chor', 'orkiestra' => '/dolacz/orkiestra', 'wolontariusz' => '/dolacz/wolontariusz', 'akredytacja' => '/akredytacje', 'kontakt' => '/kontakt'];

    protected function routes(): array
    {
        return [
            ['GET', '/', 'home'],
            ['GET', '/aktualnosci', 'news'],
            ['GET', '/aktualnosci/{slug}', 'newsItem'],
            ['GET', '/wydarzenia', 'events'],
            ['GET', '/wydarzenia.ics', 'eventsIcs'],
            ['GET', '/wydarzenia/{id}', 'eventPage'],
            ['POST', '/wydarzenia/{id}', 'eventRegister'],
            ['GET', '/ludzie', 'people'],
            ['GET', '/ludzie/{id}', 'person'],
            ['GET', '/utwory', 'songs'],
            ['GET', '/reportaze', 'reports'],
            ['GET', '/filmy', 'filmsRedirect'],
            ['GET', '/transmisja', 'live'],
            ['GET', '/plyty', 'albums'],
            ['GET', '/galeria', 'galleries'],
            ['GET', '/galeria/{slug}', 'gallery'],
            ['GET', '/dolacz', 'join'],
            ['GET', '/dolacz/{form}', 'formPage'],
            ['POST', '/dolacz/{form}', 'formSubmit'],
            ['GET', '/akredytacje', 'accreditation'],
            ['POST', '/akredytacje', 'accreditationSubmit'],
            ['GET', '/kontakt', 'contact'],
            ['POST', '/kontakt', 'contactSubmit'],
            ['POST', '/newsletter', 'newsletter'],
            ['GET', '/wesprzyj', 'support'],
            ['GET', '/darczyncy', 'donorsPage'],
            ['POST', '/wesprzyj', 'donate'],
            ['GET', '/{slug}', 'page'],
        ];
    }

    private function seo(?array $page, string $fallback): array
    {
        $lang = $this->req->lang;
        return [
            'title' => I18n::pick($page['seo_title'] ?? null, $lang) ?: (I18n::pick($page['title'] ?? null, $lang) ?: $fallback),
            'description' => I18n::pick($page['seo_desc'] ?? null, $lang) ?: mb_substr(Util::stripHtml((string) Content::field($page, 'lead', $lang)), 0, 160),
        ];
    }

    private function listPage(string $slug, string $template, array $vars, string $fallback): bool
    {
        $page = Content::page($slug);
        return $this->render($template, ['page' => $page, ...$this->seo($page, $fallback), ...$vars]);
    }

    public function notFound(): bool
    {
        return $this->render('site/404.twig', ['title' => $this->t('notFound.title')], 404);
    }

    // --- Strona główna ---
    /** Tytuły płyt z koncertów (sklep ma tylko nazwy w stylu „Koncert … 2026 [CD]”). */
    public const ALBUM_TITLES = [2026 => 'Jak zdrój czystej wody', 2025 => 'Mądrość stół zastawiła obficie'];

    /** „CD 45 zł · DVD 59 zł · Pendrive 79 zł” z cen w sklepie dla danego roku. */
    public static function priceLine(int $year): string
    {
        $names = ['cd' => 'CD', 'dvd' => 'DVD', 'pendrive' => 'Pendrive', 'usb' => 'Pendrive'];
        $out = [];
        foreach (Db::all("SELECT format, MIN(price) p FROM products WHERE active = 1 AND year = ? AND category <> 'budziaszek' GROUP BY format", [$year]) as $r) {
            if (isset($names[$r['format']])) {
                $out[$r['format']] = $names[$r['format']] . ' ' . rtrim(rtrim(number_format($r['p'] / 100, 2, ',', ' '), '0'), ',') . ' zł';
            }
        }
        $sorted = [];
        foreach (['cd', 'dvd', 'pendrive', 'usb'] as $k) {
            if (isset($out[$k])) {
                $sorted[] = $out[$k];
            }
        }
        return implode(' · ', $sorted);
    }

    /** Darczyńcy z logo (panel: Darczyńcy). $random: losowa kolejność i najwyżej tyle pozycji. */
    public static function donors(int $random = 0): array
    {
        $rows = Media::attach(Db::all("SELECT * FROM donors WHERE status = 'published' AND (media_id IS NOT NULL OR logo_url LIKE 'http%') ORDER BY sort, name"));
        foreach ($rows as &$r) {
            $r['logo'] = $r['media'] ? Media::url($r['media'], 'sm') : (string) $r['logo_url'];
        }
        unset($r);
        $rows = array_values(array_filter($rows, fn ($r) => $r['logo'] !== ''));
        if ($random) {
            shuffle($rows);
            $rows = array_slice($rows, 0, $random);
        }
        return $rows;
    }

    /** Darczyńcy w kolejności rodzajów (Grzegorz, 29.12.2026); stare rodzaje Partner/Sponsor/Patron po nowych, nieprzypisani na końcu. */
    public static function donorGroups(array $donors): array
    {
        $defs = [['organizator', 'organizator', 'Organizator'], ['partner-strategiczny', 'partner-strategiczny', 'Partner strategiczny'], ['wspolorganizator', 'wspolorganizator', 'Współorganizator'], ['patronat-honorowy', 'patronat-honorowy', 'Patronat honorowy'], ['wspolpraca', 'wspolpraca', 'Współpraca'], ['wsparcie', 'wsparcie-koncertu', 'Wsparcie koncertu'], ['patron', 'patronat-medialny', 'Patronat medialny'], ['sponsor', 'sponsorzy', 'Sponsorzy']];
        $groups = [];
        foreach ($defs as [$kind, $id, $label]) {
            $items = array_values(array_filter($donors, fn ($d) => ($d['kind'] ?? '') === $kind));
            if ($items) {
                $groups[] = ['id' => $id, 'label' => $label, 'items' => $items, 'top' => in_array($kind, ['organizator', 'partner-strategiczny', 'wspolorganizator'], true), 'wide' => $kind === 'patronat-honorowy'];
            }
        }
        $rest = array_values(array_filter($donors, fn ($d) => !in_array($d['kind'] ?? '', array_column($defs, 0), true)));
        if ($rest) {
            $groups[] = ['id' => 'darczyncy-lista', 'label' => $groups ? 'Pozostali darczyńcy' : 'Darczyńcy', 'items' => $rest];
        }
        return $groups;
    }

    /** Partnerzy i sponsorzy (panel: Wsparcie), jeden w linii. */
    public static function partners(bool $fallback = false): array
    {
        $raw = (string) (Settings::get('partners') ?? '');
        if (trim($raw) === '' && $fallback) {
            $raw = (string) @file_get_contents(APP_ROOT . '/config/partners-default.txt');
        }
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $raw) ?: [])));
    }

    /** Koncert w Boże Ciało jest zawsze na liście wydarzeń, nawet gdy nikt go nie dodał w panelu. */
    /** Slajd z transmisją wydarzenia na stronie głównej, gdy trwa okres ustawiony w panelu. */
    public static function homeLive(): ?array
    {
        $s = Settings::all();
        $now = Util::now();
        if (empty($s['home_live_on']) || (empty($s['home_live_youtube']) && empty($s['home_live_facebook']))) {
            return null;
        }
        if ((!empty($s['home_live_from']) && $now < $s['home_live_from']) || (!empty($s['home_live_to']) && $now > $s['home_live_to'])) {
            return null;
        }
        $start = (string) ($s['home_live_start'] ?? '');
        $link = (string) ($s['home_live_link'] ?? '');
        $e = Db::one("SELECT * FROM events WHERE status = 'published' AND DATE(starts_at) = DATE(?) ORDER BY starts_at LIMIT 1", [$start ?: $now]);
        if ($link === '' && $e) {
            $link = Events::path($e);
        }
        // Odliczanie do najbliższej godziny wydarzenia (np. 15:00, a po niej do 18:30).
        $starts = [];
        if ($e) {
            $day = substr((string) $e['starts_at'], 0, 10);
            foreach (Events::times($e['times'] ?? '') as $t) {
                if (preg_match('/^(\d{1,2}):(\d{2})/', $t['time'], $m)) {
                    $starts[] = sprintf('%s %02d:%s:00', $day, $m[1], $m[2]);
                }
            }
            $starts[] = (string) $e['starts_at'];
        }
        if ($start !== '') {
            $starts[] = $start;
        }
        sort($starts);
        $countdown = null;
        foreach ($starts as $t) {
            if ($t > $now) {
                $countdown = $t;
                break;
            }
        }
        return [
            'title' => (string) $s['home_live_title'], 'youtube' => (string) $s['home_live_youtube'], 'facebook' => (string) $s['home_live_facebook'],
            'start' => $start, 'link' => $link, 'live' => $start !== '' && $now >= $start, 'countdown' => $countdown,
        ];
    }

    public static function withMainConcert(array $events, int $limit = 0): array
    {
        $date = (string) Settings::get('concert_date');
        $ts = Util::ts($date);
        if (!$ts || $ts < time()) {
            return $events;
        }
        foreach ($events as &$e) {
            if (substr((string) $e['starts_at'], 0, 10) === date('Y-m-d', $ts)) {
                $e['main'] = true;
                $e['note'] ??= 'Boże Ciało';
                return $events;
            }
        }
        unset($e);
        $place = (string) Settings::get('concert_place');
        $parts = array_map('trim', explode('·', $place));
        $events[] = [
            'id' => 0, 'title' => ['pl' => ((string) Settings::get('concert_edition') ?: '') . '. Koncert JSJD', 'en' => ((string) Settings::get('concert_edition')) . 'th JSJD Concert', 'de' => ((string) Settings::get('concert_edition')) . '. JSJD-Konzert', 'es' => ((string) Settings::get('concert_edition')) . '.º Concierto JSJD'],
            'starts_at' => date('Y-m-d H:i:s', $ts), 'place' => $parts[0] ?? $place, 'city' => $parts[1] ?? 'Rzeszów',
            'admission' => 'free', 'link' => '', 'note' => 'Boże Ciało', 'main' => true, 'media' => null,
        ];
        usort($events, fn ($a, $b) => strcmp((string) $a['starts_at'], (string) $b['starts_at']));
        return $limit ? array_slice($events, 0, $limit) : $events;
    }

    protected function home(): bool
    {
        $page = Content::page('home');
        $now = Util::now();
        $posts = self::cards(Db::all("SELECT * FROM posts WHERE status = 'published' ORDER BY published_at DESC LIMIT 3"));
        $events = Media::attach(Db::all("SELECT * FROM events WHERE status = 'published' AND starts_at >= ? ORDER BY starts_at ASC LIMIT 4", [$now]));
        $albums = Media::attach(Db::all("SELECT * FROM products WHERE active = 1 AND category = 'muzyka' AND format = 'cd' ORDER BY year DESC LIMIT 2"));
        $songs = Db::all("SELECT * FROM videos WHERE status = 'published' AND kind = 'utwor' ORDER BY year DESC, sort ASC LIMIT 7");
        $slides = $page['m']['slider'] ?? [];
        shuffle($slides);
        $events = self::withMainConcert($events, 4);
        foreach ($albums as &$a) {
            $a['albumTitle'] = self::ALBUM_TITLES[(int) $a['year']] ?? '';
            $a['priceLine'] = self::priceLine((int) $a['year']);
        }
        unset($a);
        return $this->render('site/home.twig', [
            'page' => $page, 'slides' => $slides, 'homeLive' => self::homeLive(), 'posts' => $posts, 'events' => $events, 'albums' => $albums, 'songs' => $songs, 'partners' => self::partners(), 'donors' => self::donors(40),
            ...$this->seo($page, 'Jednego Serca Jednego Ducha'), 'isHome' => true,
        ]);
    }

    // --- Aktualności ---
    protected function news(): bool
    {
        $p = $this->pageNo();
        $cat = $this->req->q('kategoria');
        $q = mb_substr(trim($this->req->q('q')), 0, 80);
        $where = "status = 'published'";
        $args = [];
        if ($cat !== '') {
            $where .= ' AND category = ?';
            $args[] = $cat;
        }
        if ($q !== '') {
            $where .= ' AND (title LIKE ? OR lead LIKE ? OR body LIKE ?)';
            array_push($args, "%$q%", "%$q%", "%$q%");
        }
        // Na pierwszej stronie bez filtrów najnowszy wpis jest „wyróżniony” (duża karta u góry).
        $featured = null;
        if ($p === 1 && $cat === '' && $q === '') {
            $featured = self::cards(Db::all("SELECT * FROM posts WHERE $where ORDER BY published_at DESC LIMIT 1", $args))[0] ?? null;
        }
        $skip = $featured ? 1 : 0;
        $total = max(0, (int) Db::val("SELECT COUNT(*) FROM posts WHERE $where", $args) - $skip);
        $posts = self::cards(Db::all("SELECT * FROM posts WHERE $where ORDER BY published_at DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($p - 1) * self::PER_PAGE + $skip), $args));
        return $this->listPage('aktualnosci', 'site/news-list.twig', ['posts' => $posts, 'featured' => $featured, 'p' => $p, 'pages' => (int) ceil($total / self::PER_PAGE), 'cat' => $cat, 'q' => $q, 'cats' => Config::list('POST_CATEGORIES')], 'Aktualności');
    }

    protected function newsItem(string $slug): bool
    {
        $post = Db::one("SELECT * FROM posts WHERE status = 'published' AND slug = ?", [$slug]);
        if (!$post) {
            return false;
        }
        if (!empty($post['link'])) {
            return $this->redirect(str_starts_with((string) $post['link'], '/') ? $this->url((string) $post['link']) : (string) $post['link'], 302);
        }
        [$post] = Media::attach([$post]);
        $more = self::cards(Db::all("SELECT * FROM posts WHERE status = 'published' AND id <> ? ORDER BY published_at DESC LIMIT 3", [$post['id']]));
        return $this->render('site/news-item.twig', ['post' => $post, 'more' => $more, 'title' => I18n::pick($post['title'], $this->req->lang), 'description' => mb_substr(Util::stripHtml(I18n::pick($post['lead'], $this->req->lang)), 0, 160)]);
    }

    // --- Wydarzenia ---
    protected function events(): bool
    {
        $now = Util::now();
        $upcoming = Media::attach(Db::all("SELECT * FROM events WHERE status = 'published' AND starts_at >= ? ORDER BY starts_at ASC", [$now]));
        $past = Db::all("SELECT * FROM events WHERE status = 'published' AND starts_at < ? ORDER BY starts_at DESC LIMIT 200", [$now]);
        $byYear = [];
        foreach ($past as $e) {
            $byYear[date('Y', (int) Util::ts($e['starts_at']))][] = $e;
        }
        krsort($byYear);
        $pairs = [];
        foreach ($byYear as $y => $list) {
            $pairs[] = [(string) $y, $list];
        }
        $tab = in_array($this->req->q('typ'), ['past'], true) ? $this->req->q('typ') : 'all';
        $withMain = self::withMainConcert($upcoming);
        $main = null;
        foreach ($withMain as $e) {
            if (!empty($e['main']) || substr((string) $e['starts_at'], 0, 10) === substr((string) Settings::get('concert_date'), 0, 10)) {
                $main = $e;
                break;
            }
        }
        $list = match ($tab) {
            'past' => array_slice($past, 0, 60),
            default => $withMain,
        };
        return $this->listPage('wydarzenia', 'site/events.twig', ['upcoming' => $upcoming, 'byYear' => $pairs, 'list' => $list, 'tab' => $tab, 'main' => $main], 'Wydarzenia');
    }

    /** Kafelki aktualności: miniatura zamiast zdjęcia głównego albo całe zdjęcie bez przycinania. */
    private static function cards(array $posts): array
    {
        $posts = Media::attach(Media::attach($posts), 'thumb_id', 'thumb');
        foreach ($posts as &$p) {
            if (($p['tile'] ?? 'thumb') === 'poster') {
                $p['img_fit'] = 'contain';
            } elseif (!empty($p['thumb'])) {
                $p['media'] = $p['thumb'];
                $p['img_fit'] = null;
            }
        }
        return $posts;
    }

    /** Najnowsze płyty ze sklepu, po jednej na rok (wersja z okładką, cena „od”). */
    public static function latestAlbums(int $n): array
    {
        $by = [];
        foreach (Media::attach(Db::all("SELECT * FROM products WHERE active = 1 AND category = 'muzyka' AND year IS NOT NULL ORDER BY year DESC, FIELD(format, 'cd', 'dvd', 'pendrive'), sort ASC LIMIT 60")) as $p) {
            $y = (int) $p['year'];
            if (!isset($by[$y])) {
                if (count($by) >= $n) {
                    break;
                }
                $by[$y] = ['year' => $y, 'title' => self::ALBUM_TITLES[$y] ?? '', 'product' => $p, 'from' => (int) $p['price']];
            }
            $by[$y]['from'] = min($by[$y]['from'], (int) $p['price']);
            if (!$by[$y]['product']['media'] && !$by[$y]['product']['image_url'] && ($p['media'] || $p['image_url'])) {
                $by[$y]['product'] = [...$p, 'slug' => $by[$y]['product']['slug']];
            }
        }
        return array_values($by);
    }

    private function findEvent(string $id): ?array
    {
        $e = null;
        if (preg_match('/^(\d+)/', $id, $m)) {
            $e = Db::one("SELECT * FROM events WHERE status = 'published' AND id = ?", [(int) $m[1]]);
        } elseif (preg_match('/^[a-z0-9-]+$/', $id)) {
            // Adres bez numeru, np. /wydarzenia/wieczor-koled-z-rodzina-jsjd-2027 (link z aktualności).
            foreach (Db::all("SELECT * FROM events WHERE status = 'published' ORDER BY starts_at DESC LIMIT 300") as $row) {
                if (Util::slugify(I18n::pick($row['title'], 'pl'), 60) === $id) {
                    $e = $row;
                    break;
                }
            }
        }
        return $e ? Media::attach([$e])[0] : null;
    }

    private function eventVars(array $e): array
    {
        $open = !empty($e['registration']) && (string) $e['starts_at'] >= Util::now();
        return [
            'e' => $e, 'slots' => Events::slots($e), 'regOpen' => $open, 'tpay' => Tpay::enabled(), 'maxPer' => Events::maxPerOrder($e),
            'past' => (string) $e['starts_at'] < Util::now(), 'values' => [], 'errors' => [], 'startedAt' => (int) (microtime(true) * 1000),
            'title' => I18n::pick($e['title'], $this->req->lang), 'description' => mb_substr(Util::stripHtml(I18n::pick($e['description'] ?? null, $this->req->lang)), 0, 160),
            'shopAlbums' => self::latestAlbums(3),
        ];
    }

    protected function eventPage(string $id): bool
    {
        $e = $this->findEvent($id);
        if (!$e) {
            return false;
        }
        $vars = $this->eventVars($e);
        $sub = $this->req->q('bilet') ? Events::byCode((string) $this->req->q('bilet')) : null;
        if ($sub) {
            $d = json_decode((string) $sub['data'], true) ?: [];
            if ((int) ($d['event_id'] ?? 0) === (int) $e['id']) {
                $vars['ticket'] = ['code' => $d['code'], 'when' => $d['slot'], 'lines' => $d['tickets'], 'total' => (int) ($d['total'] ?? 0), 'paid' => $sub['status'] === 'accepted', 'cancelled' => $sub['status'] === 'rejected', 'failed' => $this->req->q('platnosc') === 'blad' && $sub['status'] !== 'accepted', 'transfer' => ($d['payment'] ?? '') === 'przelew'];
            }
        }
        return $this->render('site/event.twig', $vars);
    }

    /** Zapis albo rezerwacja biletów. Płatność: przelew (operator płatności online jeszcze niewybrany). */
    protected function eventRegister(string $id): bool
    {
        $e = $this->findEvent($id);
        if (!$e) {
            return false;
        }
        $vars = $this->eventVars($e);
        if (!$vars['regOpen']) {
            return $this->redirect($this->url(Events::path($e)));
        }
        if (!RateLimit::hit('form', 20, 600)) {
            http_response_code(429);
            echo 'Za dużo zgłoszeń z tego adresu. Spróbuj za kilka minut.';
            return true;
        }
        $b = $this->req->body;
        $started = (int) ($b['started_at'] ?? 0);
        if (!empty($b['website']) || ($started && (microtime(true) * 1000) - $started < 2500)) {
            return $this->render('site/event.twig', [...$vars, 'sent' => ['code' => '', 'total' => 0, 'lines' => []]]);
        }
        $v = fn ($k) => trim((string) ($b[$k] ?? ''));
        $errors = [];
        foreach (['first_name', 'last_name', 'phone'] as $k) {
            if ($v($k) === '') {
                $errors[$k] = 'Uzupełnij to pole.';
            }
        }
        if (!Util::isEmail($v('email'))) {
            $errors['email'] = 'Wpisz poprawny adres e-mail.';
        }
        if (empty($b['consent'])) {
            $errors['consent'] = 'Zaznacz zgodę, żeby wysłać zgłoszenie.';
        }
        $slot = null;
        foreach ($vars['slots'] as $sl) {
            if ($sl['key'] === $v('slot') || count($vars['slots']) === 1) {
                $slot = $sl;
            }
        }
        $people = 0;
        $qty = [];
        $lines = [];
        $total = 0;
        if (!$slot) {
            $errors['slot'] = 'Wybierz godzinę.';
        } elseif ($slot['tickets']) {
            foreach ($slot['tickets'] as $t) {
                $q = max(0, (int) ($b['qty'][$t['key']] ?? 0));
                if ($q === 0) {
                    continue;
                }
                if ($t['free'] !== null && $q > $t['free']) {
                    $errors['slot'] = $t['free'] ? "Zostało tylko {$t['free']} biletów: {$t['label']}." : "Brak wolnych biletów: {$t['label']}.";
                }
                $qty[$t['key']] = $q;
                $people += $q;
                $total += $q * $t['price'];
                $lines[] = "{$t['label']} × $q" . ($t['price'] ? ' = ' . Util::money($q * $t['price']) : '');
            }
            if (!$people) {
                $errors['slot'] ??= 'Wybierz liczbę biletów.';
            }
        } else {
            $people = max(1, (int) $v('people'));
            if ($slot['free'] !== null && $people > $slot['free']) {
                $errors['slot'] = $slot['free'] ? "Na tę godzinę zostało tylko {$slot['free']} miejsc." : 'Na tę godzinę nie ma już wolnych miejsc.';
            }
            $lines[] = "Liczba osób: $people";
        }
        if ($people > $vars['maxPer']) {
            $errors['slot'] = "W jednym zgłoszeniu można zarezerwować najwyżej {$vars['maxPer']} miejsc.";
        }
        if ($errors) {
            return $this->render('site/event.twig', [...$vars, 'values' => $b, 'errors' => $errors, 'startedAt' => $started], 422);
        }
        $code = strtoupper(substr(str_replace(['0', 'O', '1', 'I', 'L'], '', base_convert(bin2hex(random_bytes(8)), 16, 36)), 0, 8));
        $code = substr($code, 0, 4) . '-' . substr($code, 4);
        $title = I18n::pick($e['title'], 'pl');
        $when = Util::fmtDate($e['starts_at'], 'pl') . ', ' . $slot['text'];
        $data = [
            'event_id' => (int) $e['id'], 'event' => $title, 'slot_key' => $slot['key'], 'slot' => $when,
            'ticket_qty' => $qty, 'tickets' => implode('; ', $lines), 'people' => $people, 'total' => $total,
            'phone' => $v('phone'), 'code' => $code, 'first_name' => $v('first_name'), 'last_name' => $v('last_name'), 'email' => $v('email'),
        ];
        $online = $total > 0 && Tpay::enabled();
        $sid = Db::insert('submissions', [
            'form' => Events::FORM, 'first_name' => $v('first_name'), 'last_name' => $v('last_name'), 'email' => $v('email'),
            'data' => json_encode($data + ['payment' => $total ? ($online ? 'tpay' : 'przelew') : 'bez opłaty'], JSON_UNESCAPED_UNICODE), 'status' => $total ? 'new' : 'accepted', 'lang' => $this->req->lang,
        ]);
        $who = $v('first_name') . ' ' . $v('last_name');
        Db::insert('activity', ['what' => mb_substr("Nowe zgłoszenie na wydarzenie: $who ($title)", 0, 250), 'section' => 'Bilety', 'who' => 'formularz']);
        if (!$total) {
            Events::sendTicket(Db::one('SELECT * FROM submissions WHERE id = ?', [$sid]));
        } elseif ($online) {
            try {
                $tr = Tpay::create($total, "Bilety: $title", "S$sid", $v('email'), $who, Env::siteUrl() . $this->url(Events::path($e)) . '?bilet=' . $code, $this->req->lang);
                $data['tpay_title'] = (string) ($tr['title'] ?? '');
                Db::update('submissions', ['data' => json_encode($data + ['payment' => 'tpay'], JSON_UNESCAPED_UNICODE)], 'id = ?', [$sid]);
                return $this->redirect((string) $tr['transactionPaymentUrl']);
            } catch (\Throwable $ex) {
                error_log((string) $ex);
                Db::update('submissions', ['status' => 'rejected'], 'id = ?', [$sid]);
                return $this->render('site/event.twig', [...$vars, 'values' => $b, 'errors' => ['slot' => 'Płatność online jest chwilowo niedostępna. Spróbuj ponownie za kilka minut.'], 'startedAt' => $started], 503);
            }
        } else {
            $s = Settings::all();
            $summary = "$title\n$when\n" . ($e['place'] ? "{$e['place']}, {$e['city']}\n" : '') . "\n" . implode("\n", $lines) . "\nRazem: " . Util::money($total) . "\n\nKod zgłoszenia: $code";
            $pay = "\n\nBilet będzie ważny po zaksięgowaniu wpłaty. Dane do przelewu:\n{$s['bank_account']}\nTytuł przelewu: Bilet $code\nKwota: " . Util::money($total);
            Mail::send($v('email'), "[JSJD] $title: rezerwacja biletów", "Dzień dobry " . $v('first_name') . ",\n\ndziękujemy za rezerwację.\n\n$summary$pay\n\n{$s['foundation_name']}\n" . Env::siteUrl());
            Mail::send((string) $s['notify_email'], "[JSJD] $title: $who (czeka na przelew)", "$summary\nTelefon: {$data['phone']}\nE-mail: {$data['email']}\n\nPanel: " . Env::siteUrl() . "/panel/bilety?wydarzenie={$e['id']}", $v('email'));
        }
        return $this->render('site/event.twig', [...$this->eventVars($e), 'sent' => ['code' => $code, 'total' => $total, 'lines' => $lines, 'when' => $when]]);
    }

    /** Kalendarz do subskrypcji w telefonie (Google, Apple, Outlook). */
    protected function eventsIcs(): bool
    {
        $rows = self::withMainConcert(Db::all("SELECT * FROM events WHERE status = 'published' AND starts_at >= ? ORDER BY starts_at ASC", [Util::now(-90 * 86400)]));
        $esc = fn ($s) => addcslashes(str_replace(["\r", "\n"], ' ', (string) $s), ',;\\');
        $host = parse_url(Env::siteUrl(), PHP_URL_HOST) ?: 'jednegoserca.pl';
        $out = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//JSJD//Wydarzenia//PL", "CALSCALE:GREGORIAN", "X-WR-CALNAME:Jednego Serca Jednego Ducha", "X-WR-TIMEZONE:Europe/Warsaw"];
        foreach ($rows as $e) {
            $s = Util::ts($e['starts_at']);
            if (!$s) {
                continue;
            }
            $end = Util::ts($e['ends_at'] ?? null) ?: $s + 2 * 3600;
            $out[] = 'BEGIN:VEVENT';
            $out[] = 'UID:jsjd-' . ($e['id'] ?: 'koncert-' . date('Y', $s)) . '@' . $host;
            $out[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
            $out[] = 'DTSTART:' . gmdate('Ymd\THis\Z', $s);
            $out[] = 'DTEND:' . gmdate('Ymd\THis\Z', $end);
            $out[] = 'SUMMARY:' . $esc(I18n::pick($e['title'], $this->req->lang));
            $loc = trim(($e['place'] ?? '') . ', ' . ($e['city'] ?? ''), ', ');
            if ($loc !== '') {
                $out[] = 'LOCATION:' . $esc($loc);
            }
            $out[] = 'END:VEVENT';
        }
        $out[] = 'END:VCALENDAR';
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="jsjd.ics"');
        echo implode("\r\n", $out) . "\r\n";
        return true;
    }

    // --- Ludzie ---
    protected function people(): bool
    {
        $people = Media::attach(Db::all("SELECT * FROM people WHERE status = 'published' ORDER BY sort ASC, name ASC"));
        $last = 0;
        foreach ($people as &$x) {
            $x['yearList'] = array_map('intval', array_filter(explode(',', (string) ($x['years'] ?? '')), 'is_numeric'));
            $x['yearsLabel'] = Util::yearsLabel($x['years'] ?? '');
            $last = max($last, ...($x['yearList'] ?: [0]));
        }
        unset($x);
        $by = [];
        foreach ($people as $x) {
            // Osoba trafia tylko do sekcji zaznaczonych w panelu (może być w kilku).
            foreach (array_filter(explode(',', (string) $x['section'])) as $sec) {
                $by[$sec][] = $x;
            }
        }
        // Soliści: najpierw ci z ostatniej edycji i grający od początku (2003), potem według liczby lat.
        // Gdy nikt nie ma zaznaczonych lat, kolejność zostaje z panelu.
        if ($last && !empty($by['muzycy'])) {
            $rank = function (array $x) use ($last): array {
                $inLast = in_array($last, $x['yearList'], true);
                $first = in_array(2003, $x['yearList'], true);
                return [($inLast && $first) ? 0 : (($inLast || $first) ? 1 : 2), -count($x['yearList'])];
            };
            $idx = array_flip(array_keys($by['muzycy']));
            $list = $by['muzycy'];
            uksort($list, fn ($a, $b) => [$rank($list[$a]), $idx[$a]] <=> [$rank($list[$b]), $idx[$b]]);
            $by['muzycy'] = array_values($list);
        }
        return $this->listPage('ludzie', 'site/people.twig', ['people' => $by, 'creators' => self::creators($people)], 'Ludzie koncertu');
    }

    /**
     * Wielkie nazwiska w pasie „Twórcy”: najpierw osoby oznaczone „Zawsze pokazuj”, potem automatycznie
     * osoby z największą liczbą lat udziału + zaznaczonych sekcji (do 8 razem). Dopóki nikt nie ma lat,
     * pokazujemy pomysłodawców, kompozytorów, dyrygenta i koordynatorkę chóru w kolejności z panelu.
     */
    public static function creators(array $people): array
    {
        $people = array_values(array_filter($people, fn ($x) => ($x['creators'] ?? '') !== 'nigdy'));
        $always = array_values(array_filter($people, fn ($x) => ($x['creators'] ?? '') === 'zawsze'));
        $sections = fn ($x) => count(array_diff(array_filter(explode(',', (string) $x['section'])), ['dawni', 'tworcy']));
        $withYears = array_values(array_filter($people, fn ($x) => ($x['creators'] ?? '') !== 'zawsze' && count($x['yearList'] ?? []) > 0));
        if ($withYears) {
            usort($withYears, fn ($a, $b) => [count($b['yearList']) + $sections($b), count($b['yearList'])] <=> [count($a['yearList']) + $sections($a), count($a['yearList'])]);
            $auto = $withYears;
        } else {
            $key = ['pomyslodawcy', 'kompozytorzy', 'orkiestra', 'chor'];
            $auto = array_values(array_filter($people, fn ($x) => ($x['creators'] ?? '') !== 'zawsze' && array_intersect($key, explode(',', (string) $x['section']))));
            usort($auto, fn ($a, $b) => $sections($b) <=> $sections($a));
        }
        return array_slice([...$always, ...$auto], 0, 8);
    }

    /** Podstrona osoby z pełnym biogramem. */
    protected function person(string $id): bool
    {
        $p = Db::one("SELECT * FROM people WHERE id = ? AND status = 'published'", [(int) $id]);
        if (!$p || (trim(strip_tags((string) I18n::pick($p['bio'], 'pl'))) === '' && trim((string) ($p['years'] ?? '')) === '')) {
            return $this->notFound();
        }
        $p = Media::attach([$p])[0];
        $p['yearsLabel'] = Util::yearsLabel($p['years'] ?? '');
        $name = (string) $p['name'];
        $bio = mb_substr(Util::stripHtml((string) I18n::pick($p['bio'], $this->req->lang)), 0, 160);
        return $this->render('site/person.twig', ['page' => Content::page('ludzie'), 'title' => $name, 'description' => $bio, 'person' => $p]);
    }

    // --- Filmy ---
    private function videos(string $slug, string $kind): bool
    {
        $videos = Db::all("SELECT * FROM videos WHERE status = 'published' AND kind = ? ORDER BY year IS NULL, year DESC, sort ASC", [$kind]);
        return $this->listPage($slug, $kind === 'reportaz' ? 'site/reports.twig' : 'site/songs.twig', ['videos' => $videos], $slug);
    }

    protected function songs(): bool
    {
        return $this->videos('utwory', 'utwor');
    }

    protected function reports(): bool
    {
        return $this->videos('reportaze', 'reportaz');
    }

    protected function filmsRedirect(): bool
    {
        return $this->redirect($this->url('/utwory'), 301);
    }

    protected function live(): bool
    {
        $archive = Db::all("SELECT * FROM videos WHERE status = 'published' AND kind = 'transmisja' ORDER BY year DESC");
        return $this->listPage('transmisja', 'site/live.twig', ['archive' => $archive], 'Transmisja');
    }

    // --- Płyty ---
    protected function albums(): bool
    {
        $products = Media::attach(Db::all("SELECT * FROM products WHERE active = 1 AND category IN ('muzyka', 'film') AND year IS NOT NULL ORDER BY year DESC, FIELD(format, 'cd', 'dvd', 'pendrive'), sort ASC"));
        $labels = ['cd' => ['Płyta CD', 'audio'], 'dvd' => ['Płyta DVD', 'wideo'], 'pendrive' => ['Pendrive', 'MP3 + wideo']];
        $by = [];
        foreach ($products as $p) {
            $y = (int) $p['year'];
            $by[$y] ??= ['year' => $y, 'title' => self::ALBUM_TITLES[$y] ?? '', 'cover' => null, 'opts' => []];
            if (!$by[$y]['cover'] && ($p['media'] || $p['image_url'])) {
                $by[$y]['cover'] = $p;
            }
            [$label, $sub] = $labels[$p['format']] ?? [I18n::pick($p['name'], 'pl'), ''];
            $by[$y]['opts'][] = ['id' => $p['id'], 'slug' => $p['slug'], 'label' => $label, 'sub' => $sub, 'price' => (int) $p['price'], 'soldOut' => $p['stock'] !== null && (int) $p['stock'] <= 0];
        }
        $albums = array_values($by);
        return $this->listPage('plyty', 'site/albums.twig', ['featured' => array_slice($albums, 0, 2), 'earlier' => array_slice($albums, 2)], 'Płyty');
    }

    // --- Galeria ---
    protected function galleries(): bool
    {
        return $this->galleryPage(null);
    }

    protected function gallery(string $slug): bool
    {
        return $this->galleryPage($slug);
    }

    /** Galeria jak w makiecie: albumy u góry, zdjęcia wybranego albumu pod spodem. */
    private function galleryPage(?string $slug): bool
    {
        $galleries = Db::all("SELECT g.*, (SELECT media_id FROM gallery_items gi WHERE gi.gallery_id = g.id ORDER BY gi.sort LIMIT 1) AS cover_media_id,
            (SELECT COUNT(*) FROM gallery_items gi WHERE gi.gallery_id = g.id) AS count
            FROM galleries g WHERE g.status = 'published' ORDER BY g.year DESC, g.id DESC");
        $galleries = Media::attach($galleries, 'cover_media_id', 'cover');
        $cur = $galleries[0] ?? null;
        if ($slug !== null) {
            $cur = null;
            foreach ($galleries as $g) {
                if ($g['slug'] === $slug) {
                    $cur = $g;
                }
            }
            if (!$cur) {
                return false;
            }
        }
        $items = $cur ? array_values(array_filter(Media::attach(Db::all('SELECT * FROM gallery_items WHERE gallery_id = ? ORDER BY sort', [$cur['id']])), fn ($i) => $i['media'])) : [];
        $extra = ['galleries' => $galleries, 'cur' => $cur, 'items' => $items];
        if ($slug !== null) {
            return $this->render('site/galleries.twig', [...$extra, 'page' => Content::page('galeria') ?: null, 'title' => I18n::pick($cur['title'], $this->req->lang)]);
        }
        return $this->listPage('galeria', 'site/galleries.twig', $extra, 'Galeria');
    }

    // --- Dołącz i formularze ---
    public static function openRecruitments(string $form): array
    {
        $today = date('Y-m-d');
        $out = [];
        foreach (Db::all('SELECT * FROM recruitments WHERE form = ? AND open = 1 ORDER BY until ASC', [$form]) as $r) {
            if ($r['until'] && substr((string) $r['until'], 0, 10) < $today) {
                continue;
            }
            if ($r['limit'] && (int) Db::val('SELECT COUNT(*) FROM submissions WHERE recruitment_id = ?', [$r['id']]) >= (int) $r['limit']) {
                continue;
            }
            $out[] = $r;
        }
        return $out;
    }

    protected function join(): bool
    {
        $open = [];
        foreach (['chor', 'orkiestra', 'wolontariusz'] as $k) {
            $open[$k] = (bool) self::openRecruitments($k);
        }
        return $this->listPage('dolacz', 'site/join.twig', ['open' => $open], 'Dołącz');
    }

    private function renderForm(string $formKey, array $extra = [], int $status = 200): bool
    {
        $form = Forms::get($formKey);
        $lang = $this->req->lang;
        return $this->render($formKey === 'kontakt' ? 'site/contact.twig' : 'site/form.twig', [
            'formKey' => $formKey, 'form' => $form, 'values' => [], 'errors' => [],
            'title' => $form['title'][$lang] ?? $form['title']['pl'], 'startedAt' => (int) (microtime(true) * 1000),
            'action' => $this->url(self::FORM_PATHS[$formKey]), ...$extra,
        ], $status);
    }

    protected function formPage(string $formKey): bool
    {
        if (!Forms::get($formKey) || in_array($formKey, ['kontakt', 'akredytacja'], true)) {
            return false;
        }
        return $this->renderForm($formKey, ['recruitments' => self::openRecruitments($formKey)]);
    }

    protected function formSubmit(string $formKey): bool
    {
        if (!Forms::get($formKey) || in_array($formKey, ['kontakt', 'akredytacja'], true)) {
            return false;
        }
        return $this->handleForm($formKey);
    }

    protected function accreditation(): bool
    {
        return $this->renderForm('akredytacja', ['recruitments' => self::openRecruitments('akredytacja')]);
    }

    protected function accreditationSubmit(): bool
    {
        return $this->handleForm('akredytacja');
    }

    protected function contact(): bool
    {
        $page = Content::page('kontakt');
        return $this->renderForm('kontakt', ['page' => $page, ...$this->seo($page, 'Kontakt')]);
    }

    protected function contactSubmit(): bool
    {
        return $this->handleForm('kontakt');
    }

    private function handleForm(string $formKey): bool
    {
        $lang = $this->req->lang;
        $form = Forms::get($formKey);
        $body = $this->req->body;
        $recruitments = !empty($form['recruit']) ? self::openRecruitments($formKey) : [];
        $page = $formKey === 'kontakt' ? Content::page('kontakt') : null;
        $extra = ['recruitments' => $recruitments, 'page' => $page];
        if (!RateLimit::hit('form', 20, 600)) {
            http_response_code(429);
            echo 'Za dużo zgłoszeń z tego adresu. Spróbuj za kilka minut.';
            return true;
        }
        // Pułapka na boty: ukryte pole i zbyt szybkie wysłanie.
        $started = (int) ($body['started_at'] ?? 0);
        if (!empty($body['website']) || ($started && (microtime(true) * 1000) - $started < 2500)) {
            return $this->renderForm($formKey, [...$extra, 'sent' => true]);
        }
        [$data, $errors] = Forms::validate($formKey, $body, $lang);
        $recruitment = null;
        if (!empty($form['recruit'])) {
            foreach ($recruitments as $r) {
                if ((string) $r['id'] === (string) ($body['recruitment_id'] ?? '')) {
                    $recruitment = $r;
                }
            }
            if (!$recruitment && count($recruitments) === 1) {
                $recruitment = $recruitments[0];
            }
            if (!$recruitment) {
                $errors['recruitment_id'] = $recruitments ? $this->t('form.pickEvent') : $this->t('form.closed');
            }
        }
        if ($errors) {
            return $this->renderForm($formKey, [...$extra, 'values' => $body, 'errors' => $errors, 'startedAt' => $started], 422);
        }
        $id = Db::insert('submissions', [
            'form' => $formKey, 'recruitment_id' => $recruitment['id'] ?? null,
            'first_name' => ($data['first_name'] ?? '') ?: null, 'last_name' => ($data['last_name'] ?? '') ?: null, 'email' => ($data['email'] ?? '') ?: null,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'status' => 'new', 'lang' => $lang,
        ]);
        $who = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        Db::insert('activity', ['what' => mb_substr(trim("Nowe zgłoszenie: $who ({$form['title']['pl']})"), 0, 250), 'section' => 'Zgłoszenia', 'who' => 'formularz']);

        $lines = Forms::describe($formKey, $data);
        $text = $form['title']['pl'] . ($recruitment ? ' · ' . $recruitment['name'] : '') . "\n\n" . implode("\n", array_map(fn ($l) => "$l[0]: $l[1]", $lines));
        $s = Settings::all();
        $to = ($recruitment['notify_email'] ?? '') ?: ($formKey === 'kontakt' ? $s['contact_email'] : $s['notify_email']);
        Mail::send((string) $to, trim("[JSJD] {$form['title']['pl']}: $who"), "$text\n\nPanel: " . Env::siteUrl() . "/panel/zgloszenia/$id", ($data['email'] ?? null) ?: null);
        if (!empty($data['email'])) {
            Mail::send($data['email'], $this->t('form.mailSubject'), $this->t('form.mailHello', ['name' => $data['first_name'] ?? '']) . "\n\n" . $this->t('form.mailBody') . "\n\n$text\n\n{$s['foundation_name']}\n" . Env::siteUrl());
        }
        return $this->renderForm($formKey, [...$extra, 'sent' => true]);
    }

    protected function newsletter(): bool
    {
        $email = $this->req->str('email', 190);
        if (RateLimit::hit('form', 20, 600) && Util::isEmail($email) && !empty($this->req->body['zgoda'])) {
            if (!Db::val("SELECT id FROM submissions WHERE form = 'newsletter' AND email = ?", [$email])) {
                Db::insert('submissions', ['form' => 'newsletter', 'email' => $email, 'data' => json_encode(['email' => $email]), 'status' => 'new', 'lang' => $this->req->lang]);
            }
            $this->flash($this->t('newsletter.ok'));
        } else {
            $this->flash($this->t('newsletter.bad'));
        }
        return $this->redirect($this->url('/') . '#newsletter');
    }

    // --- Wesprzyj ---
    protected function donorsPage(): bool
    {
        $donors = self::donors();
        $raw = (string) I18n::pick(Content::page('darczyncy')['c']['individuals'] ?? '', 'pl');
        return $this->listPage('darczyncy', 'site/donors.twig', ['partners' => self::partners(true), 'donors' => $donors, 'donorGroups' => self::donorGroups($donors), 'individuals' => self::individuals($raw)], 'Darczyńcy');
    }

    protected function support(array $extra = []): bool
    {
        $s = Settings::all();
        $goal = (int) ($s['donation_goal'] ?? 0);
        $progress = $goal ? min(100, (int) round(((int) ($s['donation_collected'] ?? 0)) / $goal * 100)) : 0;
        $amounts = array_values(array_filter(array_map('trim', explode(',', (string) ($s['donation_amounts'] ?? '')))));
        return $this->listPage('wesprzyj', 'site/support.twig', [
            'progress' => $progress, 'amounts' => $amounts ?: ['10', '30', '50', '100', '300', '500', '1000', '3000'],
            'tpay' => Tpay::enabled(), 'donated' => $this->req->q('darowizna') ? ($this->req->q('platnosc') === 'blad' ? 'blad' : 'ok') : null, ...$extra,
        ], 'Wesprzyj');
    }

    /** Darowizna online przez Tpay. */
    protected function donate(): bool
    {
        $b = $this->req->body;
        $amount = Util::parseMoney((string) ($b['amount'] ?? '')) ?? 0;
        $email = trim((string) ($b['email'] ?? ''));
        $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
        if (!Tpay::enabled()) {
            return $this->redirect($this->url('/wesprzyj') . '#przelew');
        }
        if (!RateLimit::hit('donate', 20, 600)) {
            http_response_code(429);
            echo 'Za dużo prób. Spróbuj za kilka minut.';
            return true;
        }
        $error = $amount < 500 ? 'Najmniejsza darowizna online to 5 zł.' : ($amount > 5000000 ? 'Tak dużą darowiznę prosimy przekazać przelewem.' : (!Util::isEmail($email) ? 'Wpisz adres e-mail, na który wyślemy potwierdzenie.' : null));
        if ($error) {
            return $this->support(['donateError' => $error]);
        }
        $id = Db::insert('donations', ['amount' => $amount, 'name' => $name ?: null, 'email' => $email, 'status' => 'new', 'lang' => $this->req->lang]);
        try {
            $tr = Tpay::create($amount, (string) (Settings::get('blik_title') ?: 'Darowizna na cele statutowe'), "D$id", $email, $name ?: $email, Env::siteUrl() . $this->url('/wesprzyj') . '?darowizna=1#darowizna', $this->req->lang);
            return $this->redirect((string) $tr['transactionPaymentUrl']);
        } catch (\Throwable $ex) {
            error_log((string) $ex);
            return $this->support(['donateError' => 'Płatność online jest chwilowo niedostępna. Spróbuj za kilka minut albo wpłać przelewem.']);
        }
    }

    // --- Zwykłe strony (np. /koncert, /teksty, /nuty i strony dodane w panelu) ---
    protected function page(string $slug = ''): bool
    {
        if ($slug === '' || $slug === 'home') {
            return false;
        }
        $preview = !empty($this->req->query['podglad']) && !empty($_SESSION['user']);
        $page = Content::page($slug, $preview);
        if (!$page || empty($page['id'])) {
            return false;
        }
        $special = APP_ROOT . '/views/site/pages/' . basename($slug) . '.twig';
        if (preg_match('/^[a-z0-9-]+$/', $slug) && is_file($special)) {
            return $this->render('site/pages/' . $slug . '.twig', ['page' => $page, ...$this->seo($page, $slug), ...$this->pageData($slug)]);
        }
        return $this->render('site/page.twig', ['page' => $page, ...$this->seo($page, $slug)]);
    }

    /** Dane dla stron z własnym układem z makiety (views/site/pages/*.twig). */
    /** „Pieśń | Rok | Rodzaj | link” z panelu (strona Nuty). */
    /** Darczyńcy indywidualni: wiersz z samym rokiem zaczyna grupę, pozostałe wiersze to osoby. */
    public static function individuals(string $raw): array
    {
        $groups = [];
        $cur = null;
        foreach (preg_split('/\R/u', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(19|20)\d\d$/', $line)) {
                $groups[$line] = $groups[$line] ?? [];
                $cur = $line;
                continue;
            }
            $groups[$cur ?? ''][] = $line;
        }
        $out = [];
        foreach ($groups as $year => $names) {
            if ($names) {
                $out[] = ['year' => (string) $year, 'names' => $names];
            }
        }
        return $out;
    }

    public static function materials(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
            $c = array_map('trim', explode('|', $line));
            if (count($c) >= 4 && preg_match('#^(https?://|/)#i', $c[3])) {
                $out[] = ['title' => $c[0], 'year' => $c[1], 'kind' => $c[2], 'url' => $c[3], 'ext' => strtoupper(pathinfo(parse_url($c[3], PHP_URL_PATH) ?: '', PATHINFO_EXTENSION))];
            }
        }
        return $out;
    }

    /** Nazwa bez „ks.”, „zespół” i różnic w apostrofach, do łączenia kart z Historii z osobami z panelu. */
    private static function personKey(string $name): string
    {
        $n = mb_strtolower(trim(str_replace(['’', '‘', '`'], "'", $name)));
        $n = preg_replace('/^(ks\.?|ksiądz|zespół|zespol)\s+/u', '', $n);
        return preg_replace('/\s+/u', ' ', (string) $n);
    }

    /** Pomysłodawcy na stronie Historia: zdjęcie i osoba z panelu (jeśli jest), żeby karta prowadziła do jej opisu. */
    public static function founderData(array $names): array
    {
        $byKey = [];
        foreach (Media::attach(Db::all("SELECT * FROM people WHERE status = 'published'")) as $p) {
            $byKey[self::personKey((string) $p['name'])] ??= $p;
        }
        $founders = $people = [];
        foreach ($names as $n) {
            $p = $byKey[self::personKey($n)] ?? null;
            if (!$p) {
                continue;
            }
            if (!empty($p['media'])) {
                $founders[$n] = $p['media'];
            }
            $more = trim(strip_tags((string) I18n::pick($p['bio'], 'pl'))) !== '' || trim((string) ($p['years'] ?? '')) !== '';
            $people[$n] = ['person' => $p, 'more' => $more];
        }
        return ['founders' => $founders, 'founderPeople' => $people];
    }

    private function pageData(string $slug): array
    {
        $byName = function (array $names): array {
            $out = [];
            if (!$names) {
                return $out;
            }
            foreach (Media::attach(Db::all('SELECT * FROM people WHERE name IN (' . Db::in($names) . ") AND status = 'published'", $names)) as $p) {
                if (!empty($p['media'])) {
                    $out[$p['name']] = $p['media'];
                }
            }
            return $out;
        };
        return match ($slug) {
            'koncert' => self::founderData(['Jan Budziaszek', 'ks. Mariusz Mik', 'ks. Andrzej Cypryś', 'Zespół New Life’M']),
            'nuty' => ['materials' => self::materials((string) I18n::pick(Content::page('nuty')['c']['materials'] ?? '', 'pl'))],
            'teksty' => ['lyrics' => json_decode((string) @file_get_contents(APP_ROOT . '/config/lyrics.json'), true) ?: []],
            default => [],
        };
    }
}
