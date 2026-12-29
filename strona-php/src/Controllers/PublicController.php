<?php
declare(strict_types=1);

namespace Jsjd\Controllers;

use Jsjd\Config;
use Jsjd\Content;
use Jsjd\Db;
use Jsjd\Env;
use Jsjd\Forms;
use Jsjd\I18n;
use Jsjd\Mail;
use Jsjd\Media;
use Jsjd\RateLimit;
use Jsjd\Settings;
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
            ['GET', '/ludzie', 'people'],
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
    public static function withMainConcert(array $events, int $limit = 0): array
    {
        $date = (string) Settings::get('concert_date');
        $ts = Util::ts($date);
        if (!$ts || $ts < time()) {
            return $events;
        }
        foreach ($events as $e) {
            if (substr((string) $e['starts_at'], 0, 10) === date('Y-m-d', $ts)) {
                return $events;
            }
        }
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
        $posts = Media::attach(Db::all("SELECT * FROM posts WHERE status = 'published' ORDER BY published_at DESC LIMIT 3"));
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
            'page' => $page, 'slides' => $slides, 'posts' => $posts, 'events' => $events, 'albums' => $albums, 'songs' => $songs, 'partners' => self::partners(),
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
            $featured = Media::attach(Db::all("SELECT * FROM posts WHERE $where ORDER BY published_at DESC LIMIT 1", $args))[0] ?? null;
        }
        $skip = $featured ? 1 : 0;
        $total = max(0, (int) Db::val("SELECT COUNT(*) FROM posts WHERE $where", $args) - $skip);
        $posts = Media::attach(Db::all("SELECT * FROM posts WHERE $where ORDER BY published_at DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($p - 1) * self::PER_PAGE + $skip), $args));
        return $this->listPage('aktualnosci', 'site/news-list.twig', ['posts' => $posts, 'featured' => $featured, 'p' => $p, 'pages' => (int) ceil($total / self::PER_PAGE), 'cat' => $cat, 'q' => $q, 'cats' => Config::list('POST_CATEGORIES')], 'Aktualności');
    }

    protected function newsItem(string $slug): bool
    {
        $post = Db::one("SELECT * FROM posts WHERE status = 'published' AND slug = ?", [$slug]);
        if (!$post) {
            return false;
        }
        [$post] = Media::attach([$post]);
        $more = Media::attach(Db::all("SELECT * FROM posts WHERE status = 'published' AND id <> ? ORDER BY published_at DESC LIMIT 3", [$post['id']]));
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
        $tab = in_array($this->req->q('typ'), ['own', 'guest', 'past'], true) ? $this->req->q('typ') : 'all';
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
            'own' => array_values(array_filter($withMain, fn ($e) => ($e['kind'] ?? 'own') === 'own')),
            'guest' => array_values(array_filter($withMain, fn ($e) => ($e['kind'] ?? 'own') === 'guest')),
            default => $withMain,
        };
        return $this->listPage('wydarzenia', 'site/events.twig', ['upcoming' => $upcoming, 'byYear' => $pairs, 'list' => $list, 'tab' => $tab, 'main' => $main], 'Wydarzenia');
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
        $by = [];
        foreach ($people as $x) {
            $by[$x['section'] ?: 'muzycy'][] = $x;
        }
        return $this->listPage('ludzie', 'site/people.twig', ['people' => $by], 'Ludzie koncertu');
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
    protected function support(): bool
    {
        $s = Settings::all();
        $goal = (int) ($s['donation_goal'] ?? 0);
        $progress = $goal ? min(100, (int) round(((int) ($s['donation_collected'] ?? 0)) / $goal * 100)) : 0;
        $amounts = array_values(array_filter(array_map('trim', explode(',', (string) ($s['donation_amounts'] ?? '')))));
        return $this->listPage('wesprzyj', 'site/support.twig', [
            'progress' => $progress, 'amounts' => $amounts ?: ['10', '30', '50', '100', '300', '500', '1000', '3000'],
            'partners' => self::partners(true),
        ], 'Wesprzyj');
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
            'koncert' => ['founders' => $byName(['Jan Budziaszek', 'ks. Mariusz Mik', 'ks. Andrzej Cypryś'])],
            'nuty' => ['materials' => self::materials((string) I18n::pick(Content::page('nuty')['c']['materials'] ?? '', 'pl'))],
            'teksty' => ['lyrics' => json_decode((string) @file_get_contents(APP_ROOT . '/config/lyrics.json'), true) ?: []],
            default => [],
        };
    }
}
