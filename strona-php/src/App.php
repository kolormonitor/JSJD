<?php
declare(strict_types=1);

namespace Jsjd;

use Jsjd\Controllers\PanelController;
use Jsjd\Controllers\PublicController;
use Jsjd\Controllers\ShopController;
use Jsjd\Http\DbSessionHandler;
use Jsjd\Http\Request;

/** Obsługa jednego żądania: sesja, ochrona formularzy, wersje językowe, wybór kontrolera. */
final class App
{
    public const SESSION_DAYS = 14;
    public static ?DbSessionHandler $sessions = null;
    public static array $locals = [];

    public static function run(): void
    {
        $req = Request::fromGlobals();
        try {
            self::handle($req);
        } catch (\Throwable $e) {
            error_log((string) $e);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            if (!Env::isProd()) {
                echo '<pre>' . Util::e((string) $e) . '</pre>';
                return;
            }
            // Zalogowany administrator widzi krótki opis błędu (bez szczegółów dla zwykłych gości).
            $admin = ($_SESSION['user']['role'] ?? '') === 'admin';
            echo '<!doctype html><meta charset="utf-8"><div style="font:16px sans-serif;padding:2rem"><p>Wystąpił błąd. Spróbuj ponownie za chwilę.</p>'
                . ($admin ? '<p style="color:#555;font-size:14px">Dla administratora: ' . Util::e(get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')') . '</p>' : '')
                . '</div>';
        }
    }

    public static function handle(Request $req): void
    {
        self::securityHeaders();
        if ($req->fullPath === '/health') {
            header('Content-Type: application/json');
            echo '{"ok":true}';
            return;
        }
        if ($req->fullPath === '/favicon.ico') {
            header('Location: /static/img/logo-kolo.jpg', true, 301);
            return;
        }
        Migrator::ensure();
        if (str_starts_with($req->fullPath, '/uploads/media/')) {
            // Zdjęcie przeniesione do podkatalogu: stary adres prowadzi do nowego.
            $to = Media::movedUrl($req->fullPath);
            if ($to) {
                header('Location: ' . $to, true, 301);
                header('Cache-Control: public, max-age=2592000');
            } else {
                http_response_code(404);
            }
            return;
        }
        if ($req->method === 'POST' && $req->fullPath === Tpay::NOTIFY_PATH) {
            Events::tpayNotification();
            return;
        }
        self::startSession($req);

        // Ochrona formularzy (CSRF) dla wszystkich POST.
        if ($req->method === 'POST' && !self::checkCsrf($req)) {
            if ($req->wantsJson()) {
                self::json(['error' => 'Sesja wygasła, odśwież stronę.'], 403);
            } else {
                http_response_code(403);
                header('Content-Type: text/html; charset=utf-8');
                echo '<!doctype html><meta charset="utf-8"><p style="font:16px sans-serif;padding:2rem">Sesja wygasła. Wróć, odśwież stronę i spróbuj ponownie.</p>';
            }
            return;
        }

        $settings = Settings::all();
        View::addGlobal('settings', $settings);
        View::addGlobal('currentPath', $req->fullPath);
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        View::addGlobal('flash', $flash);

        // Wersja testowa: SITE_PASSWORD w .env zamyka całą stronę hasłem i ukrywa ją przed Google.
        if (Env::get('SITE_PASSWORD') && !self::sitePasswordOk($req)) {
            return;
        }

        if ($req->fullPath === '/panel' || str_starts_with($req->fullPath, '/panel/')) {
            $req->path = substr($req->fullPath, 6) ?: '/';
            View::addGlobal('lang', 'pl');
            (new PanelController($req))->dispatch();
            return;
        }

        [$lang, $rest] = I18n::split($req->fullPath);
        $req->lang = $lang;
        $req->path = $rest;
        $langUrls = [];
        foreach (I18n::LANGS as $l) {
            $langUrls[$l] = I18n::url($l, $rest);
        }
        $cart = $_SESSION['cart'] ?? [];
        View::addGlobal('lang', $lang);
        View::addGlobal('langUrls', $langUrls);
        View::addGlobal('cartCount', array_sum(array_column(is_array($cart) ? $cart : [], 'qty')));
        View::$vars['lang'] = $lang;

        foreach ([new ShopController($req), new PublicController($req)] as $c) {
            if ($c->dispatch()) {
                return;
            }
        }
        (new PublicController($req))->notFound();
    }

    private static function securityHeaders(): void
    {
        $csp = [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com data:",
            "img-src 'self' data: blob: https://i.ytimg.com https://jednegoserca.pl https://www.jednegoserca.pl",
            'frame-src https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://www.google.com https://open.spotify.com https://www.facebook.com',
            "connect-src 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ];
        header('Content-Security-Policy: ' . implode('; ', $csp));
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header_remove('X-Powered-By');
        if (Env::get('SITE_PASSWORD')) {
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    private static function startSession(Request $req): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        self::$sessions = new DbSessionHandler(self::SESSION_DAYS * 86400);
        session_set_save_handler(self::$sessions, true);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
        session_name('jsjd_sid');
        session_set_cookie_params([
            'lifetime' => self::SESSION_DAYS * 86400,
            'path' => '/',
            'secure' => $req->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        // Dłuższa sesja dla „zapamiętaj mnie” w panelu.
        if (!empty($_SESSION['lifetime'])) {
            self::$sessions->setLifetime((int) $_SESSION['lifetime']);
        }
    }

    /** Ustawia czas życia sesji i ciasteczka (logowanie do panelu). */
    public static function setSessionLifetime(int $seconds, Request $req): void
    {
        $_SESSION['lifetime'] = $seconds;
        self::$sessions?->setLifetime($seconds);
        setcookie(session_name(), (string) session_id(), [
            'expires' => time() + $seconds, 'path' => '/', 'secure' => $req->isHttps(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = Util::randomToken();
        }
        return $_SESSION['csrf'];
    }

    private static function checkCsrf(Request $req): bool
    {
        $sent = (string) ($req->body['_csrf'] ?? $req->header('X-CSRF-Token'));
        $want = (string) ($_SESSION['csrf'] ?? '');
        return $want !== '' && $sent !== '' && hash_equals($want, $sent);
    }

    private static function sitePasswordOk(Request $req): bool
    {
        $pass = (string) Env::get('SITE_PASSWORD');
        $sig = hash_hmac('sha256', 'jsjd-test', $pass);
        if (hash_equals($sig, (string) ($_COOKIE['jsjd_test'] ?? ''))) {
            return true;
        }
        $error = false;
        if ($req->method === 'POST' && isset($req->body['site_password'])) {
            if (RateLimit::hit('site-pass', 20, 900) && hash_equals($pass, (string) $req->body['site_password'])) {
                setcookie('jsjd_test', $sig, ['expires' => time() + 30 * 86400, 'path' => '/', 'secure' => $req->isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
                header('Location: ' . ($req->uri() ?: '/'), true, 303);
                return false;
            }
            $error = true;
        }
        http_response_code(401);
        echo View::render('site/test-gate.twig', ['error' => $error, 'lang' => 'pl']);
        return false;
    }

    public static function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
