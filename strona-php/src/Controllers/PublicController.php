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
        return $this->render('site/home.twig', [
            'page' => $page, 'slides' => $slides, 'posts' => $posts, 'events' => $events, 'albums' => $albums, 'songs' => $songs,
            ...$this->seo($page, 'Jednego Serca Jednego Ducha'), 'isHome' => true,
        ]);
    }

    // --- Aktualności ---
    protected function news(): bool
    {
        $p = $this->pageNo();
        $cat = $this->req->q('kategoria');
        $where = "status = 'published'" . ($cat !== '' ? ' AND category = ?' : '');
        $args = $cat !== '' ? [$cat] : [];
        $total = (int) Db::val("SELECT COUNT(*) FROM posts WHERE $where", $args);
        $posts = Media::attach(Db::all("SELECT * FROM posts WHERE $where ORDER BY published_at DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($p - 1) * self::PER_PAGE), $args));
        return $this->listPage('aktualnosci', 'site/news-list.twig', ['posts' => $posts, 'p' => $p, 'pages' => (int) ceil($total / self::PER_PAGE), 'cat' => $cat], 'Aktualności');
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
        return $this->listPage('wydarzenia', 'site/events.twig', ['upcoming' => $upcoming, 'byYear' => $pairs], 'Wydarzenia');
    }

    // --- Ludzie ---
    protected function people(): bool
    {
        $people = Media::attach(Db::all("SELECT * FROM people WHERE status = 'published' ORDER BY sort ASC, name ASC"));
        $sections = [];
        foreach (Config::list('PEOPLE_SECTIONS') as [$key, $name]) {
            $list = array_values(array_filter($people, fn ($x) => $x['section'] === $key));
            if ($list) {
                $sections[] = ['key' => $key, 'name' => $name, 'people' => $list];
            }
        }
        return $this->listPage('ludzie', 'site/people.twig', ['sections' => $sections], 'Ludzie koncertu');
    }

    // --- Filmy ---
    private function videos(string $slug, string $kind): bool
    {
        $videos = Db::all("SELECT * FROM videos WHERE status = 'published' AND kind = ? ORDER BY year DESC, sort ASC", [$kind]);
        return $this->listPage($slug, 'site/videos.twig', ['videos' => $videos], $slug);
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
        $products = Media::attach(Db::all("SELECT * FROM products WHERE active = 1 AND category IN ('muzyka', 'film') ORDER BY year DESC"));
        $years = [];
        foreach ($products as $p) {
            if ($p['year']) {
                $years[(int) $p['year']][] = $p;
            }
        }
        krsort($years);
        $pairs = [];
        foreach ($years as $y => $list) {
            $pairs[] = [(string) $y, $list];
        }
        return $this->listPage('plyty', 'site/albums.twig', ['years' => $pairs], 'Płyty');
    }

    // --- Galeria ---
    protected function galleries(): bool
    {
        $galleries = Db::all("SELECT g.*, (SELECT media_id FROM gallery_items gi WHERE gi.gallery_id = g.id ORDER BY gi.sort LIMIT 1) AS cover_media_id,
            (SELECT COUNT(*) FROM gallery_items gi WHERE gi.gallery_id = g.id) AS count
            FROM galleries g WHERE g.status = 'published' ORDER BY g.year DESC, g.id DESC");
        $galleries = Media::attach($galleries, 'cover_media_id', 'cover');
        return $this->listPage('galeria', 'site/galleries.twig', ['galleries' => $galleries], 'Galeria');
    }

    protected function gallery(string $slug): bool
    {
        $g = Db::one("SELECT * FROM galleries WHERE status = 'published' AND slug = ?", [$slug]);
        if (!$g) {
            return false;
        }
        $items = array_values(array_filter(Media::attach(Db::all('SELECT * FROM gallery_items WHERE gallery_id = ? ORDER BY sort', [$g['id']])), fn ($i) => $i['media']));
        return $this->render('site/gallery.twig', ['g' => $g, 'items' => $items, 'title' => I18n::pick($g['title'], $this->req->lang)]);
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
        return $this->render('site/form.twig', [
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
        return $this->listPage('wesprzyj', 'site/support.twig', ['progress' => $progress, 'amounts' => $amounts], 'Wesprzyj');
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
        return $this->render('site/page.twig', ['page' => $page, ...$this->seo($page, $slug)]);
    }
}
