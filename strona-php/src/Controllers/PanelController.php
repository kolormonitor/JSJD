<?php
declare(strict_types=1);

namespace Jsjd\Controllers;

use Jsjd\App;
use Jsjd\Config;
use Jsjd\Db;
use Jsjd\Tpay;
use Jsjd\Events;
use Jsjd\Env;
use Jsjd\Forms;
use Jsjd\Html;
use Jsjd\I18n;
use Jsjd\Importer;
use Jsjd\Mail;
use Jsjd\Media;
use Jsjd\RateLimit;
use Jsjd\Settings;
use Jsjd\Util;
use Jsjd\View;

/** Panel /panel: logowanie, role, treści, zdjęcia, zgłoszenia, sklep, ustawienia. */
final class PanelController extends Controller
{
    public const ROLES = ['admin' => 'Administrator', 'editor' => 'Edytor', 'forms' => 'Koordynator zgłoszeń', 'shop' => 'Sklep'];
    private const ROLE_DESC = [
        'admin' => 'Wszystkie działy, użytkownicy i ustawienia.',
        'editor' => 'Strony, aktualności, wydarzenia, ludzie, filmy, galerie i zdjęcia.',
        'forms' => 'Zgłoszenia i nabory. Widzi dane osobowe zgłoszonych.',
        'shop' => 'Produkty, zamówienia i wysyłka.',
    ];
    private const ORDER_STATUS = [['new', 'Nowe'], ['paid', 'Opłacone'], ['shipped', 'Wysłane'], ['done', 'Zakończone'], ['cancelled', 'Anulowane']];
    private const SUB_STATUS = [['new', 'Nowe'], ['accepted', 'Zaakceptowane'], ['reserve', 'Lista rezerwowa'], ['rejected', 'Odrzucone']];
    // Adres w panelu -> dział w config/resources.php
    private const ROUTE_RES = ['aktualnosci' => 'posts', 'wydarzenia' => 'events', 'ludzie' => 'people', 'filmy' => 'videos', 'galerie' => 'galleries', 'produkty' => 'products', 'nabory' => 'recruitments', 'darczyncy' => 'donors'];
    private const NAV = [
        ['key' => 'pulpit', 'label' => 'Pulpit', 'roles' => ['admin', 'editor', 'forms', 'shop']],
        ['head' => 'Treści'],
        ['key' => 'strony', 'label' => 'Strony', 'roles' => ['admin', 'editor']],
        ['key' => 'aktualnosci', 'label' => 'Aktualności', 'roles' => ['admin', 'editor']],
        ['key' => 'wydarzenia', 'label' => 'Wydarzenia', 'roles' => ['admin', 'editor']],
        ['key' => 'ludzie', 'label' => 'Ludzie koncertu', 'roles' => ['admin', 'editor']],
        ['key' => 'filmy', 'label' => 'Filmy', 'roles' => ['admin', 'editor']],
        ['key' => 'galerie', 'label' => 'Galerie zdjęć', 'roles' => ['admin', 'editor']],
        ['key' => 'media', 'label' => 'Biblioteka zdjęć', 'roles' => ['admin', 'editor']],
        ['head' => 'Zgłoszenia i wsparcie'],
        ['key' => 'zgloszenia', 'label' => 'Zgłoszenia', 'roles' => ['admin', 'forms'], 'badge' => 'submissions'],
        ['key' => 'bilety', 'label' => 'Bilety i zapisy', 'roles' => ['admin', 'forms', 'shop']],
        ['key' => 'nabory', 'label' => 'Nabory', 'roles' => ['admin', 'forms']],
        ['key' => 'wsparcie', 'label' => 'Wsparcie', 'roles' => ['admin']],
        ['key' => 'darczyncy', 'label' => 'Darczyńcy', 'roles' => ['admin', 'editor']],
        ['key' => 'darczyncy-indywidualni', 'label' => 'Darczyńcy indywidualni', 'roles' => ['admin', 'editor']],
        ['head' => 'Sklep'],
        ['key' => 'zamowienia', 'label' => 'Zamówienia', 'roles' => ['admin', 'shop'], 'badge' => 'orders'],
        ['key' => 'produkty', 'label' => 'Produkty', 'roles' => ['admin', 'shop']],
        ['key' => 'wysylka', 'label' => 'Wysyłka', 'roles' => ['admin', 'shop']],
        ['head' => 'Administracja'],
        ['key' => 'uzytkownicy', 'label' => 'Użytkownicy i role', 'roles' => ['admin']],
        ['key' => 'ustawienia', 'label' => 'Ustawienia strony', 'roles' => ['admin']],
        ['key' => 'import', 'label' => 'Treści startowe', 'roles' => ['admin']],
    ];
    private const SETTINGS_FIELDS = [
        ['group' => 'Koncert'],
        ['name' => 'concert_edition', 'label' => 'Numer edycji (np. 25)'],
        ['name' => 'concert_date', 'label' => 'Data i godzina koncertu (odliczanie na stronie głównej)', 'type' => 'datetime'],
        ['name' => 'concert_place', 'label' => 'Miejsce'],
        ['name' => 'live_on', 'label' => 'Trwa transmisja na żywo (czerwony pasek na stronie)', 'type' => 'bool'],
        ['name' => 'live_youtube', 'label' => 'Transmisja: link do YouTube', 'type' => 'youtube'],
        ['group' => 'Transmisja wydarzenia na stronie głównej (pierwszy slajd)'],
        ['name' => 'home_live_on', 'label' => 'Pokazuj slajd z transmisją w podanych dniach', 'type' => 'bool'],
        ['name' => 'home_live_title', 'label' => 'Nazwa wydarzenia'],
        ['name' => 'home_live_start', 'label' => 'Początek transmisji', 'type' => 'datetime'],
        ['name' => 'home_live_youtube', 'label' => 'Link do transmisji na YouTube', 'type' => 'youtube'],
        ['name' => 'home_live_facebook', 'label' => 'Link do transmisji na Facebooku'],
        ['name' => 'home_live_link', 'label' => 'Link „Szczegóły” (np. strona wydarzenia, puste = bez przycisku)'],
        ['name' => 'home_live_from', 'label' => 'Pokazuj od', 'type' => 'datetime'],
        ['name' => 'home_live_to', 'label' => 'Pokazuj do (potem wraca zwykły slider)', 'type' => 'datetime'],
        ['group' => 'Kontakt'],
        ['name' => 'foundation_name', 'label' => 'Nazwa fundacji'],
        ['name' => 'contact_email', 'label' => 'E-mail kontaktowy (formularz Kontakt)'],
        ['name' => 'choir_email', 'label' => 'E-mail chóru i orkiestry'],
        ['name' => 'notify_email', 'label' => 'E-mail do powiadomień o zgłoszeniach'],
        ['name' => 'contact_phone', 'label' => 'Telefon'],
        ['name' => 'address', 'label' => 'Adres', 'type' => 'textarea'],
        ['name' => 'nip', 'label' => 'NIP'],
        ['name' => 'organizers', 'label' => 'Organizatorzy w stopce (każda osoba w nowej linii)', 'type' => 'textarea'],
        ['name' => 'publisher', 'label' => 'Wydawca (stopka)'],
        ['group' => 'Media społecznościowe'],
        ['name' => 'social_facebook', 'label' => 'Facebook'],
        ['name' => 'social_instagram', 'label' => 'Instagram'],
        ['name' => 'social_youtube', 'label' => 'YouTube'],
        ['name' => 'social_spotify', 'label' => 'Spotify'],
    ];
    private const RESERVED_SLUGS = ['panel', 'static', 'uploads', 'vendor', 'en', 'de', 'es', 'koszyk', 'zamowienie', 'newsletter', 'akredytacje', 'health', 'sklep', 'aktualnosci', 'galeria', 'dolacz'];
    private const PER_PAGE = 30;
    private const MEDIA_PER_PAGE = 48;

    private ?array $user = null;

    protected function routes(): array
    {
        return [
            ['GET', '/instalacja', 'install'],
            ['POST', '/instalacja', 'installSave'],
            ['GET', '/logowanie', 'login'],
            ['POST', '/logowanie', 'loginPost'],
            ['POST', '/wyloguj', 'logout'],
            ['GET', '/haslo', 'resetAsk'],
            ['POST', '/haslo', 'resetSend'],
            ['GET', '/haslo/{token}', 'resetForm'],
            ['POST', '/haslo/{token}', 'resetSave'],
            // poniżej tylko po zalogowaniu (sprawdza dispatch)
            ['GET', '/', 'dashboard'],
            ['GET', '/strony', 'pages'],
            ['GET', '/strony/nowa', 'pageNew'],
            ['POST', '/strony/nowa', 'pageSave'],
            ['GET', '/strony/{id}', 'pageEdit'],
            ['POST', '/strony/{id}', 'pageSave'],
            ['POST', '/strony/{id}/usun', 'pageDelete'],
            ['GET', '/media', 'media'],
            ['GET', '/media.json', 'mediaJson'],
            ['POST', '/media/upload', 'mediaUpload'],
            ['GET', '/media/{id}', 'mediaEdit'],
            ['POST', '/media/{id}', 'mediaSave'],
            ['POST', '/media/{id}/podmien', 'mediaReplace'],
            ['POST', '/media/{id}/usun', 'mediaDelete'],
            ['POST', '/galerie/{id}/zdjecia', 'galleryUpload'],
            ['POST', '/galerie/{id}/kolejnosc', 'galleryOrder'],
            ['GET', '/zgloszenia', 'submissions'],
            ['GET', '/zgloszenia/eksport.xlsx', 'exportXlsx'],
            ['GET', '/zgloszenia/eksport.csv', 'exportCsv'],
            ['GET', '/zgloszenia/lista', 'attendance'],
            ['GET', '/zgloszenia/{id}', 'submission'],
            ['POST', '/zgloszenia/{id}', 'submissionStatus'],
            ['POST', '/zgloszenia-zbiorczo', 'submissionsBulk'],
            ['GET', '/bilety', 'tickets'],
            ['POST', '/bilety', 'ticketAction'],
            ['GET', '/zamowienia', 'orders'],
            ['GET', '/zamowienia/{id}', 'orderView'],
            ['POST', '/zamowienia/{id}', 'orderStatus'],
            ['GET', '/wysylka', 'shipping'],
            ['POST', '/wysylka', 'shippingSave'],
            ['GET', '/darczyncy-indywidualni', 'individuals'],
            ['POST', '/darczyncy-indywidualni', 'individualsSave'],
            ['GET', '/wsparcie', 'support'],
            ['POST', '/wsparcie', 'supportSave'],
            ['GET', '/ustawienia', 'settings'],
            ['POST', '/ustawienia', 'settingsSave'],
            ['GET', '/import', 'import'],
            ['POST', '/import', 'importRun'],
            ['GET', '/uzytkownicy', 'users'],
            ['GET', '/uzytkownicy/nowy', 'userNew'],
            ['POST', '/uzytkownicy/nowy', 'userSave'],
            ['GET', '/uzytkownicy/{id}', 'userEdit'],
            ['POST', '/uzytkownicy/{id}', 'userSave'],
            ['GET', '/konto', 'account'],
            ['POST', '/konto', 'accountSave'],
            ['GET', '/{res}', 'resList'],
            ['GET', '/{res}/nowy', 'resNew'],
            ['POST', '/{res}/nowy', 'resSave'],
            ['GET', '/{res}/{id}', 'resEdit'],
            ['POST', '/{res}/zbiorczo', 'resBulk'],
            ['POST', '/{res}/{id}', 'resSave'],
            ['POST', '/{res}/{id}/usun', 'resDelete'],
        ];
    }

    private const PUBLIC_ACTIONS = ['install', 'installSave', 'login', 'loginPost', 'logout', 'resetAsk', 'resetSend', 'resetForm', 'resetSave'];

    public function dispatch(): bool
    {
        View::addGlobal('panel', true);
        View::addGlobal('ROLES', self::ROLES);
        $this->user = $_SESSION['user'] ?? null;
        View::addGlobal('user', $this->user);
        $publicPaths = ['/instalacja', '/logowanie', '/wyloguj', '/haslo'];
        $isPublic = false;
        foreach ($publicPaths as $p) {
            if ($this->req->path === $p || str_starts_with($this->req->path, $p . '/')) {
                $isPublic = true;
            }
        }
        if (!$isPublic) {
            if (!$this->user) {
                if ($this->req->method === 'GET') {
                    $_SESSION['returnTo'] = $this->req->uri();
                }
                // Pierwsze uruchomienie: brak kont → zakładanie administratora.
                if (!(int) Db::val('SELECT COUNT(*) FROM users')) {
                    return $this->redirect('/panel/instalacja');
                }
                return $this->redirect('/panel/logowanie');
            }
            // Konto mogło zostać wyłączone albo zmieniona rola.
            $fresh = Db::one('SELECT id, name, email, role, active FROM users WHERE id = ?', [$this->user['id']]);
            if (!$fresh || !$fresh['active']) {
                unset($_SESSION['user']);
                return $this->redirect('/panel/logowanie');
            }
            $this->user = $_SESSION['user'] = ['id' => (int) $fresh['id'], 'name' => $fresh['name'], 'email' => $fresh['email'], 'role' => $fresh['role']];
            $this->panelGlobals();
        }
        if (parent::dispatch()) {
            return true;
        }
        return $this->render('panel/error.twig', ['title' => 'Nie znaleziono', 'message' => 'Nie ma takiej strony w panelu.'], 404);
    }

    private function panelGlobals(): void
    {
        $u = $this->user;
        $counts = [
            'submissions' => $this->can('zgloszenia') ? (int) Db::val("SELECT COUNT(*) FROM submissions WHERE status = 'new' AND form <> 'newsletter'") : 0,
            'orders' => $this->can('zamowienia') ? (int) Db::val("SELECT COUNT(*) FROM orders WHERE status = 'new'") : 0,
        ];
        $nav = [];
        foreach (self::NAV as $n) {
            if (isset($n['head']) || in_array($u['role'], $n['roles'], true)) {
                $n['count'] = isset($n['badge']) ? $counts[$n['badge']] : 0;
                $nav[] = $n;
            }
        }
        $nav = array_values(array_filter($nav, fn ($n, $i) => !isset($n['head']) || (isset($nav[$i + 1]) && !isset($nav[$i + 1]['head'])), ARRAY_FILTER_USE_BOTH));
        View::addGlobal('nav', $nav);
        View::addGlobal('section', explode('/', trim($this->req->path, '/'))[0] ?: 'pulpit');
        $flash = $_SESSION['panelFlash'] ?? null;
        unset($_SESSION['panelFlash']);
        View::addGlobal('pflash', $flash);
    }

    private function can(string $key): bool
    {
        foreach (self::NAV as $n) {
            if (($n['key'] ?? null) === $key) {
                return $this->user && in_array($this->user['role'], $n['roles'], true);
            }
        }
        return false;
    }

    /** Zwraca true, gdy wolno; inaczej pokazuje stronę „Brak dostępu”. */
    private function allow(string $key): bool
    {
        if ($this->can($key)) {
            return true;
        }
        $this->render('panel/error.twig', ['title' => 'Brak dostępu', 'message' => 'Twoja rola nie ma dostępu do tego działu.'], 403);
        return false;
    }

    private function pflash(string $msg): void
    {
        $_SESSION['panelFlash'] = $msg;
    }

    private function log(string $what, string $section): void
    {
        Db::insert('activity', ['what' => mb_substr($what, 0, 250), 'section' => $section, 'who' => $this->user['name'] ?? '']);
    }

    private static function hash(string $pw): string
    {
        return password_hash($pw, PASSWORD_DEFAULT);
    }

    // ------------------------------------------------------------- pierwsze uruchomienie
    protected function install(): bool
    {
        if ((int) Db::val('SELECT COUNT(*) FROM users')) {
            return $this->redirect('/panel/logowanie');
        }
        return $this->render('panel/install.twig', ['title' => 'Pierwsze uruchomienie', 'errors' => [], 'v' => []]);
    }

    protected function installSave(): bool
    {
        if ((int) Db::val('SELECT COUNT(*) FROM users')) {
            return $this->redirect('/panel/logowanie');
        }
        $v = ['name' => $this->req->str('name', 120), 'email' => strtolower($this->req->str('email', 190))];
        $pw = (string) ($this->req->body['password'] ?? '');
        $errors = [];
        if ($v['name'] === '') {
            $errors['name'] = 'Pole wymagane.';
        }
        if (!Util::isEmail($v['email'])) {
            $errors['email'] = 'Nieprawidłowy e-mail.';
        }
        if (mb_strlen($pw) < 10) {
            $errors['password'] = 'Hasło musi mieć co najmniej 10 znaków.';
        }
        if ($errors) {
            return $this->render('panel/install.twig', ['title' => 'Pierwsze uruchomienie', 'errors' => $errors, 'v' => $v], 422);
        }
        Db::insert('users', [...$v, 'password_hash' => self::hash($pw), 'role' => 'admin', 'active' => 1]);
        return $this->redirect('/panel/logowanie?konto=ok');
    }

    // ------------------------------------------------------------------- logowanie
    protected function login(): bool
    {
        if ($this->user) {
            return $this->redirect('/panel');
        }
        if (!(int) Db::val('SELECT COUNT(*) FROM users')) {
            return $this->redirect('/panel/instalacja');
        }
        return $this->render('panel/login.twig', ['title' => 'Logowanie', 'query' => $this->req->query]);
    }

    protected function loginPost(): bool
    {
        $email = strtolower($this->req->str('email', 190));
        $password = (string) ($this->req->body['password'] ?? '');
        $fail = fn (string $msg) => $this->render('panel/login.twig', ['title' => 'Logowanie', 'error' => $msg, 'email' => $email, 'query' => []], 401);
        if (!RateLimit::hit('login', 30, 900)) {
            return $fail('Za dużo prób logowania. Spróbuj za 15 minut.');
        }
        $user = Db::one('SELECT * FROM users WHERE LOWER(email) = ?', [$email]);
        if (!$user || !$user['active']) {
            return $fail('Nieprawidłowy e-mail lub hasło.');
        }
        if ($user['locked_until'] && Util::ts($user['locked_until']) > time()) {
            return $fail('Konto jest zablokowane na 15 minut po 5 błędnych próbach.');
        }
        if (!password_verify($password, $user['password_hash'])) {
            $attempts = (int) $user['failed_attempts'] + 1;
            $upd = ['failed_attempts' => $attempts];
            if ($attempts >= 5) {
                $upd = ['failed_attempts' => 0, 'locked_until' => Util::now(15 * 60)];
            }
            Db::update('users', $upd, 'id = ?', [$user['id']]);
            return $fail('Nieprawidłowy e-mail lub hasło.');
        }
        $upd = ['failed_attempts' => 0, 'locked_until' => null, 'last_login' => Util::now()];
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $upd['password_hash'] = self::hash($password);
        }
        Db::update('users', $upd, 'id = ?', [$user['id']]);
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
        App::setSessionLifetime(!empty($this->req->body['remember']) ? 30 * 86400 : 12 * 3600, $this->req);
        $to = $_SESSION['returnTo'] ?? '/panel';
        unset($_SESSION['returnTo']);
        return $this->redirect(str_starts_with((string) $to, '/panel') ? $to : '/panel');
    }

    protected function logout(): bool
    {
        $_SESSION = [];
        session_destroy();
        return $this->redirect('/panel/logowanie');
    }

    protected function resetAsk(): bool
    {
        return $this->render('panel/reset.twig', ['title' => 'Nie pamiętam hasła', 'step' => 'ask']);
    }

    protected function resetSend(): bool
    {
        $email = strtolower($this->req->str('email', 190));
        if (RateLimit::hit('reset', 10, 900)) {
            $user = Db::one('SELECT * FROM users WHERE LOWER(email) = ? AND active = 1', [$email]);
            if ($user) {
                $token = Util::randomToken();
                Db::update('users', ['reset_token' => hash('sha256', $token), 'reset_expires' => Util::now(3600)], 'id = ?', [$user['id']]);
                Mail::send($user['email'], 'JSJD: ustawienie nowego hasła', "Aby ustawić nowe hasło do panelu, otwórz ten link w ciągu godziny:\n" . Env::siteUrl() . "/panel/haslo/$token\n\nJeśli to nie Ty, zignoruj tę wiadomość.");
            }
        }
        return $this->render('panel/reset.twig', ['title' => 'Nie pamiętam hasła', 'step' => 'sent']);
    }

    private function resetUser(string $token): ?array
    {
        $u = Db::one('SELECT * FROM users WHERE reset_token = ?', [hash('sha256', $token)]);
        return ($u && Util::ts($u['reset_expires']) > time()) ? $u : null;
    }

    protected function resetForm(string $token): bool
    {
        return $this->render('panel/reset.twig', ['title' => 'Nowe hasło', 'step' => $this->resetUser($token) ? 'new' : 'invalid', 'token' => $token]);
    }

    protected function resetSave(string $token): bool
    {
        $user = $this->resetUser($token);
        if (!$user || !RateLimit::hit('reset', 10, 900)) {
            return $this->render('panel/reset.twig', ['title' => 'Nowe hasło', 'step' => 'invalid']);
        }
        $pw = (string) ($this->req->body['password'] ?? '');
        if (mb_strlen($pw) < 10) {
            return $this->render('panel/reset.twig', ['title' => 'Nowe hasło', 'step' => 'new', 'token' => $token, 'error' => 'Hasło musi mieć co najmniej 10 znaków.']);
        }
        Db::update('users', ['password_hash' => self::hash($pw), 'reset_token' => null, 'reset_expires' => null, 'failed_attempts' => 0, 'locked_until' => null], 'id = ?', [$user['id']]);
        return $this->redirect('/panel/logowanie?haslo=ok');
    }

    // ----------------------------------------------------------------------- pulpit
    protected function dashboard(): bool
    {
        $stats = [
            ['l' => 'Aktualności', 'v' => Db::val('SELECT COUNT(*) FROM posts'), 's' => 'wpisów na stronie'],
            ['l' => 'Wydarzenia', 'v' => Db::val('SELECT COUNT(*) FROM events WHERE starts_at >= ?', [Util::now()]), 's' => 'nadchodzących'],
            ['l' => 'Zgłoszenia', 'v' => Db::val("SELECT COUNT(*) FROM submissions WHERE form <> 'newsletter'"), 's' => 'wszystkich'],
            ['l' => 'Zamówienia', 'v' => Db::val("SELECT COUNT(*) FROM orders WHERE status IN ('new', 'paid')"), 's' => 'do obsłużenia'],
            ['l' => 'Zdjęcia', 'v' => Db::val('SELECT COUNT(*) FROM media'), 's' => 'w bibliotece'],
        ];
        $activity = Db::all('SELECT * FROM activity ORDER BY id DESC LIMIT 10');
        $empty = !(int) Db::val('SELECT COUNT(*) FROM posts') && $this->user['role'] === 'admin';
        return $this->render('panel/dashboard.twig', ['title' => 'Pulpit', 'stats' => $stats, 'activity' => $activity, 'suggestImport' => $empty]);
    }

    // ------------------------------------------------------ wspólne: pola formularzy
    private function readField(array $f, array $body, array &$errors): mixed
    {
        $name = $f['name'];
        $raw = $body[$name] ?? null;
        if (!empty($f['i18n'])) {
            $out = [];
            foreach (I18n::LANGS as $l) {
                $v = trim((string) ($body[$name . '__' . $l] ?? ''));
                if (($f['type'] ?? '') === 'richtext') {
                    $v = Html::clean($v);
                    if (Util::stripHtml($v) === '' && !preg_match('/<(img|iframe)/', $v)) {
                        $v = '';
                    }
                }
                if ($v !== '') {
                    $out[$l] = $v;
                }
            }
            if (!empty($f['required']) && empty($out['pl'])) {
                $errors[$name] = 'Uzupełnij wersję polską.';
            }
            return $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : null;
        }
        if (($f['type'] ?? '') === 'checks') {
            $ok = array_column($f['options'], 0);
            $vals = array_values(array_intersect($ok, array_map('strval', (array) ($raw ?? []))));
            if (!empty($f['required']) && !$vals) {
                $errors[$name] = 'Zaznacz co najmniej jedną grupę.';
            }
            return $vals ? implode(',', $vals) : null;
        }
        if (($f['type'] ?? '') === 'focus') {
            $a = is_array($raw) ? $raw : [];
            $x = max(0, min(100, (int) ($a['x'] ?? 50)));
            return $x === 50 ? null : (string) $x;
        }
        $s = is_scalar($raw) ? trim((string) $raw) : '';
        $req = !empty($f['required']);
        switch ($f['type'] ?? 'text') {
            case 'number':
                if ($s === '') {
                    if ($req) {
                        $errors[$name] = 'Pole wymagane.';
                    }
                    return null;
                }
                $n = str_replace(',', '.', $s);
                if (!is_numeric($n)) {
                    $errors[$name] = 'Wpisz liczbę.';
                    return null;
                }
                return (int) round((float) $n);
            case 'money':
                $n = Util::parseMoney($s);
                if ($n === null && ($req || $s !== '')) {
                    $errors[$name] = 'Wpisz kwotę, np. 45 albo 45,50.';
                }
                return $n;
            case 'date':
                $d = Util::dbDate($s);
                if (!$d && $req) {
                    $errors[$name] = 'Pole wymagane.';
                }
                return $d ? substr($d, 0, 10) : null;
            case 'datetime':
                $d = Util::dbDate($s);
                if (!$d && $req) {
                    $errors[$name] = 'Pole wymagane.';
                }
                return $d;
            case 'bool':
                return in_array($raw, ['on', '1', 'true'], true) ? 1 : 0;
            case 'select':
                if ($s === '') {
                    if (isset($f['default'])) {
                        return $f['default'];
                    }
                    if ($req) {
                        $errors[$name] = 'Wybierz wartość.';
                    }
                    return null;
                }
                if (!in_array($s, array_column($f['options'], 0), true)) {
                    $errors[$name] = 'Nieprawidłowa wartość.';
                    return null;
                }
                return $s;
            case 'youtube':
                $id = Util::youtubeId($s);
                if (!$id) {
                    $errors[$name] = 'Wklej link do filmu z YouTube.';
                }
                return $id;
            case 'image':
                return preg_match('/^\d+$/', $s) ? (int) $s : null;
            case 'images':
                return array_values(array_filter(array_map('intval', explode(',', $s)), fn ($x) => $x > 0));
            case 'richtext':
                return Html::clean($s);
            case 'email':
                if ($s !== '' && !Util::isEmail($s)) {
                    $errors[$name] = 'Nieprawidłowy adres e-mail.';
                }
                return $s !== '' ? $s : null;
            case 'url':
                if ($s !== '' && !preg_match('#^(https?://|/)#i', $s)) {
                    $errors[$name] = 'Adres musi zaczynać się od https:// lub /.';
                }
                return $s !== '' ? $s : null;
            default:
                if ($s === '' && $req) {
                    $errors[$name] = 'Pole wymagane.';
                }
                // Pole wielowierszowe (listy, opisy) może być długie; jednowierszowe ucinamy na 500 znakach.
                return $s !== '' ? mb_substr($s, 0, ($f['type'] ?? 'text') === 'textarea' ? 60000 : 500) : null;
        }
    }

    private function uniqueSlug(string $table, string $base, ?int $id = null): string
    {
        $root = Util::slugify($base) ?: 'wpis';
        $slug = $root;
        $n = 1;
        while (Db::val('SELECT id FROM ' . Db::q($table) . ' WHERE slug = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$slug, $id] : [$slug])) {
            $n++;
            $slug = "$root-$n";
        }
        return $slug;
    }

    /** Podglądy zdjęć w formularzu: [id => {id, url, name}]. */
    private function imagePreviews(array $fields, array $values): array
    {
        $ids = [];
        foreach ($fields as $f) {
            $v = $values[$f['name'] ?? ''] ?? null;
            if (($f['type'] ?? '') === 'image' && $v) {
                $ids[] = $v;
            }
            if (($f['type'] ?? '') === 'images' && is_array($v)) {
                array_push($ids, ...$v);
            }
        }
        $out = [];
        foreach (Media::map($ids) as $id => $m) {
            $out[$id] = ['id' => $id, 'url' => Media::url($m, 'sm'), 'name' => $m['original_name'] ?: $m['file'], 'small' => (int) $m['width'] > 0 && (int) $m['width'] < 2400];
        }
        return $out;
    }

    // ----------------------------------------------------------------------- strony
    protected function pages(): bool
    {
        if (!$this->allow('strony')) {
            return true;
        }
        $tpls = Config::templates();
        $pages = Db::all('SELECT * FROM pages ORDER BY sort ASC, id ASC');
        foreach ($pages as &$p) {
            $p['system'] = Config::isSystemPage($p['slug']);
            $p['langs'] = I18n::filled($p['title']);
            $p['templateLabel'] = ($tpls[$p['template']] ?? $tpls['content'])['label'];
        }
        return $this->render('panel/pages.twig', ['title' => 'Strony', 'pages' => $pages]);
    }

    protected function pageNew(): bool
    {
        if (!$this->allow('strony')) {
            return true;
        }
        return $this->render('panel/page-edit.twig', ['title' => 'Nowa strona', 'page' => ['template' => 'content', 'status' => 'draft'], 'values' => [], 'fields' => Config::pageFields('content'), 'previews' => [], 'errors' => [], 'isNew' => true]);
    }

    private function pageForm(array $page): array
    {
        $content = json_decode((string) ($page['content'] ?: '{}'), true) ?: [];
        $fields = Config::pageFields($page['template'], (string) $page['slug']);
        $values = [...$content, 'title' => I18n::parse($page['title']), 'seo_title' => I18n::parse($page['seo_title']), 'seo_desc' => I18n::parse($page['seo_desc'])];
        foreach ($fields as $f) {
            if (!empty($f['i18n'])) {
                $values[$f['name']] = I18n::parse($content[$f['name']] ?? null);
            }
        }
        return ['fields' => $fields, 'values' => $values, 'previews' => $this->imagePreviews($fields, $values)];
    }

    protected function pageEdit(string $id): bool
    {
        if (!ctype_digit($id)) {
            return false;
        }
        if (!$this->allow('strony')) {
            return true;
        }
        $page = Db::find('pages', $id);
        if (!$page) {
            return false;
        }
        $page['system'] = Config::isSystemPage($page['slug']);
        return $this->render('panel/page-edit.twig', ['title' => I18n::pick($page['title'], 'pl') ?: $page['slug'], 'page' => $page, ...$this->pageForm($page), 'errors' => []]);
    }

    protected function pageSave(?string $id = null): bool
    {
        if ($id !== null && !ctype_digit($id)) {
            return false;
        }
        if (!$this->allow('strony')) {
            return true;
        }
        $isNew = $id === null;
        $page = $isNew ? ['template' => 'content', 'content' => '{}', 'slug' => '', 'id' => null] : Db::find('pages', $id);
        if (!$page) {
            return false;
        }
        $b = $this->req->body;
        $errors = [];
        $title = $this->readField(['name' => 'title', 'i18n' => true, 'required' => true], $b, $errors);
        $seoTitle = $this->readField(['name' => 'seo_title', 'i18n' => true], $b, $errors);
        $seoDesc = $this->readField(['name' => 'seo_desc', 'i18n' => true], $b, $errors);
        $fields = Config::pageFields($page['template'], (string) $page['slug']);
        $content = json_decode((string) ($page['content'] ?: '{}'), true) ?: [];
        foreach ($fields as $f) {
            if (empty($f['name'])) {
                continue;
            }
            $v = $this->readField($f, $b, $errors);
            $content[$f['name']] = !empty($f['i18n']) ? ($v ? json_decode($v, true) : new \stdClass()) : $v;
        }
        $status = in_array($b['status'] ?? '', array_column(Config::list('STATUS'), 0), true) ? $b['status'] : 'published';
        $slug = $page['slug'];
        if ($isNew || !Config::isSystemPage($page['slug'])) {
            $wanted = trim((string) ($b['slug'] ?? '')) ?: ($title ? (json_decode($title, true)['pl'] ?? '') : '');
            $slug = $this->uniqueSlug('pages', in_array(Util::slugify($wanted), self::RESERVED_SLUGS, true) ? "$wanted-strona" : $wanted, $page['id'] ? (int) $page['id'] : null);
        }
        if ($errors) {
            $values = [...$content, 'title' => I18n::parse($title), 'seo_title' => I18n::parse($seoTitle), 'seo_desc' => I18n::parse($seoDesc)];
            foreach ($fields as $f) {
                if (!empty($f['i18n'])) {
                    $values[$f['name']] = (array) ($content[$f['name']] ?? []);
                }
            }
            return $this->render('panel/page-edit.twig', ['title' => 'Popraw błędy', 'page' => [...$page, 'slug' => $slug, 'status' => $status], 'fields' => $fields, 'values' => $values, 'previews' => $this->imagePreviews($fields, $values), 'errors' => $errors, 'isNew' => $isNew], 422);
        }
        $row = ['title' => $title, 'seo_title' => $seoTitle, 'seo_desc' => $seoDesc, 'content' => json_encode($content, JSON_UNESCAPED_UNICODE), 'status' => $status, 'slug' => $slug, 'updated_by' => $this->user['name'], 'updated_at' => Util::now()];
        if ($isNew) {
            $id = (string) Db::insert('pages', [...$row, 'template' => 'content', 'sort' => 100]);
        } else {
            Db::update('pages', $row, 'id = ?', [$id]);
        }
        $this->log('Strona „' . (json_decode((string) $title, true)['pl'] ?? '') . '”', 'Strony');
        $this->pflash('Zapisano stronę.');
        return $this->redirect("/panel/strony/$id");
    }

    protected function pageDelete(string $id): bool
    {
        if (!$this->allow('strony')) {
            return true;
        }
        $page = Db::find('pages', $id);
        if ($page && !Config::isSystemPage($page['slug'])) {
            Db::delete('pages', 'id = ?', [$page['id']]);
            $this->log('Usunięto stronę „' . I18n::pick($page['title'], 'pl') . '”', 'Strony');
            $this->pflash('Usunięto stronę.');
        }
        return $this->redirect('/panel/strony');
    }

    // ---------------------------------------------------------------- biblioteka zdjęć
    private function mediaList(): array
    {
        $p = $this->pageNo();
        $q = $this->req->q('q');
        $where = '1=1';
        $args = [];
        if ($q !== '') {
            $where = '(original_name LIKE ? OR alt LIKE ? OR author LIKE ?)';
            $args = ["%$q%", "%$q%", "%$q%"];
        }
        $total = (int) Db::val("SELECT COUNT(*) FROM media WHERE $where", $args);
        $rows = Db::all("SELECT * FROM media WHERE $where ORDER BY id DESC LIMIT " . self::MEDIA_PER_PAGE . ' OFFSET ' . (($p - 1) * self::MEDIA_PER_PAGE), $args);
        return [$rows, $p, max(1, (int) ceil($total / self::MEDIA_PER_PAGE)), $total];
    }

    protected function media(): bool
    {
        if (!$this->allow('media')) {
            return true;
        }
        [$rows, $p, $pages, $total] = $this->mediaList();
        $items = array_map(fn ($m) => [...$m, 'url' => Media::url($m, 'sm')], $rows);
        return $this->render('panel/media.twig', ['title' => 'Biblioteka zdjęć', 'items' => $items, 'p' => $p, 'pages' => $pages, 'total' => $total, 'q' => $this->req->q('q'), 'maxUpload' => self::maxUploadMb()]);
    }

    protected function mediaJson(): bool
    {
        if (!$this->can('media')) {
            return $this->json(['error' => 'Brak dostępu'], 403);
        }
        [$rows, $p, $pages] = $this->mediaList();
        return $this->json(['p' => $p, 'pages' => $pages, 'items' => array_map(fn ($m) => ['id' => (int) $m['id'], 'url' => Media::url($m, 'sm'), 'name' => $m['original_name'] ?: $m['file'], 'width' => $m['width'], 'height' => $m['height']], $rows)]);
    }

    public static function maxUploadMb(): int
    {
        $toMb = function (string $v): int {
            $n = (int) $v;
            return match (strtoupper(substr(trim($v), -1))) {
                'G' => $n * 1024, 'K' => (int) ceil($n / 1024), 'M' => $n, default => (int) ceil($n / 1048576),
            };
        };
        return min($toMb((string) ini_get('upload_max_filesize')), $toMb((string) ini_get('post_max_size')));
    }

    private function saveUploads(array $files, array $extra = []): array
    {
        $saved = [];
        $failed = [];
        foreach ($files as $file) {
            $name = mb_substr((string) $file['name'], 0, 250);
            if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                $failed[] = $name . (in_array((int) $file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (za duży plik, limit serwera ' . self::maxUploadMb() . ' MB)' : '');
                continue;
            }
            try {
                $out = Media::process($file['tmp_name'], $name, (string) ($extra['dir'] ?? ''));
                $id = Db::insert('media', [...$out, 'original_name' => $name, 'author' => ($extra['author'] ?? '') ?: null, 'folder' => $extra['folder'] ?? null]);
                $saved[] = ['id' => $id, 'url' => '/uploads/media/' . $out['file'] . '-sm.webp', 'name' => $name];
            } catch (\Throwable $e) {
                error_log('[zdjęcia] ' . $name . ': ' . $e->getMessage());
                $failed[] = $name;
            }
        }
        if ($saved) {
            $this->log('Wgrano ' . count($saved) . ' zdj.', 'Biblioteka zdjęć');
        }
        return [$saved, $failed];
    }

    private function uploadTooBig(): bool
    {
        // Gdy plik przekroczy post_max_size, PHP gubi całe żądanie (puste $_POST i $_FILES).
        return $this->req->method === 'POST' && !$this->req->body && !$this->req->files && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    protected function mediaUpload(): bool
    {
        if (!$this->can('media')) {
            return $this->json(['error' => 'Brak dostępu'], 403);
        }
        $dir = Media::dirFor($this->req->str('section', 40), $this->req->str('date', 40), $this->req->str('slug', 60));
        [$saved, $failed] = $this->saveUploads($this->req->uploaded('files'), ['author' => $this->req->str('author', 120), 'dir' => $dir]);
        if ($this->req->wantsJson()) {
            return $this->json(['saved' => $saved, 'failed' => $failed]);
        }
        $this->pflash('Wgrano ' . count($saved) . ' zdjęć.' . ($failed ? ' Nie udało się: ' . implode(', ', $failed) . '.' : ''));
        return $this->redirect('/panel/media');
    }

    protected function mediaEdit(string $id): bool
    {
        if (!ctype_digit($id)) {
            return false;
        }
        if (!$this->allow('media')) {
            return true;
        }
        $m = Db::find('media', $id);
        if (!$m) {
            return false;
        }
        $used = [];
        foreach ([['posts', 'Aktualności', 'title'], ['events', 'Wydarzenia', 'title'], ['people', 'Ludzie', 'name'], ['products', 'Sklep', 'name']] as [$table, $label, $col]) {
            foreach (Db::all("SELECT id, `$col` AS n FROM `$table` WHERE media_id = ? LIMIT 10", [$m['id']]) as $r) {
                $used[] = "$label: " . (I18n::pick($r['n'], 'pl') ?: $r['n']);
            }
        }
        foreach (Db::all('SELECT slug, title, content FROM pages') as $p) {
            if (preg_match('/(:|\[|,)' . (int) $m['id'] . '(,|\]|})/', (string) $p['content'])) {
                $used[] = 'Strona: ' . I18n::pick($p['title'], 'pl');
            }
        }
        foreach (Db::all('SELECT g.title FROM gallery_items gi JOIN galleries g ON g.id = gi.gallery_id WHERE gi.media_id = ?', [$m['id']]) as $g) {
            $used[] = 'Galeria: ' . I18n::pick($g['title'], 'pl');
        }
        return $this->render('panel/media-edit.twig', [
            'title' => $m['original_name'] ?: $m['file'], 'm' => $m, 'alt' => I18n::parse($m['alt']), 'url' => Media::url($m, 'md'),
            'urls' => ['lg' => Media::url($m, 'lg'), 'md' => Media::url($m, 'md'), 'sm' => Media::url($m, 'sm')], 'used' => $used,
            'back' => $this->backUrl($this->req->q('wroc')),
        ]);
    }

    /** Adres powrotu z edycji zdjęcia (tylko strony panelu). */
    private function backUrl(?string $u): string
    {
        $u = (string) $u;
        return preg_match('#^/panel/[a-z0-9/_-]*$#i', $u) && !str_starts_with($u, '/panel/media') ? $u : '';
    }

    protected function mediaSave(string $id): bool
    {
        if (!$this->allow('media')) {
            return true;
        }
        $errors = [];
        $alt = $this->readField(['name' => 'alt', 'i18n' => true], $this->req->body, $errors);
        $fy = $this->req->body['focus_y'] ?? '';
        $fy = is_numeric($fy) ? max(0, min(100, (int) $fy)) : null;
        Db::update('media', ['alt' => $alt, 'author' => $this->req->str('author', 120) ?: null, 'focus_y' => $fy === 50 ? null : $fy, 'updated_at' => Util::now()], 'id = ?', [$id]);
        $this->pflash('Zapisano zdjęcie.');
        $back = $this->backUrl($this->req->str('wroc', 200));
        return $this->redirect("/panel/media/$id" . ($back ? '?wroc=' . rawurlencode($back) : ''));
    }

    protected function mediaReplace(string $id): bool
    {
        if (!$this->allow('media')) {
            return true;
        }
        $m = Db::find('media', $id);
        if (!$m) {
            return false;
        }
        $file = $this->req->uploaded('file')[0] ?? null;
        if (!$file || (int) $file['error'] !== UPLOAD_ERR_OK) {
            $this->pflash('Wybierz plik ze zdjęciem' . ($file ? ' (limit serwera ' . self::maxUploadMb() . ' MB).' : '.'));
            return $this->redirect("/panel/media/{$m['id']}");
        }
        try {
            $out = Media::process($file['tmp_name'], (string) $file['name'], str_contains((string) $m['file'], '/') ? dirname((string) $m['file']) : Media::dirFor('biblioteka'));
        } catch (\Throwable $e) {
            $this->pflash('Nie udało się wgrać zdjęcia: ' . $e->getMessage());
            return $this->redirect("/panel/media/{$m['id']}");
        }
        Db::update('media', [...$out, 'original_name' => mb_substr((string) $file['name'], 0, 250), 'version' => ((int) $m['version'] ?: 1) + 1, 'updated_at' => Util::now()], 'id = ?', [$m['id']]);
        Media::removeFiles($m['file']);
        $this->log('Podmieniono zdjęcie ' . ($m['original_name'] ?: $m['file']), 'Biblioteka zdjęć');
        $this->pflash('Podmieniono zdjęcie wszędzie, gdzie było użyte.');
        return $this->redirect("/panel/media/{$m['id']}");
    }

    protected function mediaDelete(string $id): bool
    {
        if (!$this->allow('media')) {
            return true;
        }
        $m = Db::find('media', $id);
        if ($m) {
            foreach (['posts', 'events', 'people', 'products'] as $t) {
                Db::run("UPDATE `$t` SET media_id = NULL WHERE media_id = ?", [$m['id']]);
            }
            Db::delete('gallery_items', 'media_id = ?', [$m['id']]);
            Db::delete('media', 'id = ?', [$m['id']]);
            Media::removeFiles($m['file']);
            $this->log('Usunięto zdjęcie ' . ($m['original_name'] ?: $m['file']), 'Biblioteka zdjęć');
            $this->pflash('Usunięto zdjęcie.');
        }
        return $this->redirect('/panel/media');
    }

    // ------------------------------------------------------------- galerie: zdjęcia
    protected function galleryUpload(string $id): bool
    {
        if (!$this->can('galerie')) {
            return $this->json(['error' => 'Brak dostępu'], 403);
        }
        $g = Db::find('galleries', $id);
        if (!$g) {
            return false;
        }
        [$saved, $failed] = $this->saveUploads($this->req->uploaded('files'), ['author' => $g['author'], 'folder' => 'galeria-' . $g['id'], 'dir' => Media::dirFor('galeria', '', (string) ($g['slug'] ?: 'galeria-' . $g['id']))]);
        $i = (int) Db::val('SELECT COALESCE(MAX(sort), 0) FROM gallery_items WHERE gallery_id = ?', [$g['id']]);
        foreach ($saved as $s) {
            Db::insert('gallery_items', ['gallery_id' => $g['id'], 'media_id' => $s['id'], 'sort' => ++$i]);
        }
        if ($this->req->wantsJson()) {
            return $this->json(['saved' => $saved, 'failed' => $failed]);
        }
        $this->pflash('Dodano ' . count($saved) . ' zdjęć do galerii.');
        return $this->redirect("/panel/galerie/{$g['id']}");
    }

    protected function galleryOrder(string $id): bool
    {
        if (!$this->allow('galerie')) {
            return true;
        }
        $ids = array_values(array_filter(array_map('intval', explode(',', $this->req->str('order', 100000)))));
        foreach (Db::all('SELECT id FROM gallery_items WHERE gallery_id = ?', [$id]) as $it) {
            $pos = array_search((int) $it['id'], $ids, true);
            if ($pos === false) {
                Db::delete('gallery_items', 'id = ?', [$it['id']]);
            } else {
                Db::update('gallery_items', ['sort' => $pos], 'id = ?', [$it['id']]);
            }
        }
        $s = count($ids);
        foreach (array_filter(array_map('intval', explode(',', $this->req->str('add', 100000)))) as $mid) {
            if (Db::find('media', $mid)) {
                Db::insert('gallery_items', ['gallery_id' => $id, 'media_id' => $mid, 'sort' => ++$s]);
            }
        }
        $this->pflash('Zapisano galerię.');
        return $this->redirect("/panel/galerie/$id");
    }

    // -------------------------------------------------------------------- zgłoszenia
    /** @return array{0:string, 1:array} [SQL, parametry] */
    private function submissionsQuery(): array
    {
        $q = $this->req->query;
        $where = [];
        $args = [];
        if (!empty($q['form'])) {
            $where[] = 's.form = ?';
            $args[] = (string) $q['form'];
        } else {
            $where[] = "s.form <> 'newsletter'";
        }
        if (!empty($q['nabor'])) {
            $where[] = 's.recruitment_id = ?';
            $args[] = (int) $q['nabor'];
        }
        if (!empty($q['status'])) {
            $where[] = 's.status = ?';
            $args[] = (string) $q['status'];
        }
        if (!empty($q['q'])) {
            $where[] = '(s.last_name LIKE ? OR s.first_name LIKE ? OR s.email LIKE ? OR s.data LIKE ?)';
            $t = '%' . $q['q'] . '%';
            array_push($args, $t, $t, $t, $t);
        }
        $sorts = ['data' => 's.created_at', 'nazwisko' => 's.last_name', 'imie' => 's.first_name', 'status' => 's.status', 'rola' => 's.form'];
        $col = $sorts[$q['sort'] ?? ''] ?? 's.created_at';
        $dir = ($q['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        return ['SELECT s.*, r.name AS recruitment_name FROM submissions s LEFT JOIN recruitments r ON r.id = s.recruitment_id WHERE ' . implode(' AND ', $where) . " ORDER BY $col $dir, s.id DESC", $args];
    }

    private function subRow(array $s): array
    {
        $data = json_decode((string) ($s['data'] ?: '{}'), true) ?: [];
        $form = Forms::get($s['form']);
        if ($form) {
            $detail = implode(' · ', array_filter(array_map(fn ($k) => is_array($data[$k] ?? null) ? implode(', ', $data[$k]) : ($data[$k] ?? ''), $form['summary'] ?? [])));
        } elseif ($s['form'] === Events::FORM) {
            $detail = trim(($data['slot'] ?? '') . ' · ' . ($data['tickets'] ?? '') . ' · kod ' . ($data['code'] ?? ''), ' ·');
        } else {
            $detail = $data['email'] ?? '';
        }
        $age = !empty($data['birth_year']) ? (int) date('Y') - (int) $data['birth_year'] : null;
        return [...$s, 'data' => $data, 'formLabel' => $form ? $form['title']['pl'] : ($s['form'] === 'newsletter' ? 'Zapis na wiadomości' : ($s['form'] === Events::FORM ? 'Bilety / zapis na wydarzenie' : $s['form'])), 'detail' => $detail, 'age' => $age, 'minor' => !empty($data['minor']), 'parentOk' => !empty($data['parent_consent'])];
    }

    private function qsWithout(array $drop): string
    {
        return http_build_query(array_diff_key($this->req->query, array_flip($drop)));
    }

    protected function submissions(): bool
    {
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        $p = $this->pageNo();
        [$sql, $args] = $this->submissionsQuery();
        $all = Db::all($sql, $args);
        $rows = array_map(fn ($r) => $this->subRow($r), array_slice($all, ($p - 1) * 50, 50));
        return $this->render('panel/submissions.twig', [
            'title' => 'Zgłoszenia', 'rows' => $rows, 'total' => count($all), 'newCount' => count(array_filter($all, fn ($r) => $r['status'] === 'new')),
            'p' => $p, 'pages' => max(1, (int) ceil(count($all) / 50)), 'recruitments' => Db::all('SELECT * FROM recruitments ORDER BY until DESC'),
            'forms' => [...Config::list('FORMS'), ['kontakt', 'Kontakt'], ['newsletter', 'Zapisy na wiadomości'], [Events::FORM, 'Bilety i zapisy na wydarzenia']], 'statuses' => self::SUB_STATUS, 'query' => $this->req->query,
            'qs' => $this->qsWithout(['strona', 'sort', 'dir']), 'qsAll' => $this->qsWithout(['strona']), 'back' => $this->req->uri(),
        ]);
    }

    /** @return array{0: array, 1: array} [nagłówek, wiersze] */
    private function exportRows(array $rows): array
    {
        $keys = [];
        foreach ($rows as $r) {
            foreach (array_keys($r['data']) as $k) {
                $keys[$k] = true;
            }
        }
        $labels = [];
        foreach (Config::forms() as $f) {
            foreach ($f['fields'] as $fl) {
                if (!empty($fl['name']) && !isset($labels[$fl['name']])) {
                    $labels[$fl['name']] = $fl['label']['pl'];
                }
            }
        }
        $labels['minor'] = 'Osoba niepełnoletnia';
        $cols = array_values(array_filter(array_keys($keys), fn ($k) => !in_array($k, ['first_name', 'last_name', 'email'], true)));
        $header = ['Data zgłoszenia', 'Formularz', 'Nabór', 'Status', 'Nazwisko', 'Imię', 'E-mail', ...array_map(fn ($k) => $labels[$k] ?? $k, $cols)];
        $statuses = array_column(self::SUB_STATUS, 1, 0);
        $body = [];
        foreach ($rows as $r) {
            $line = [Util::fmtDate($r['created_at'], 'pl', ['short' => true]), $r['formLabel'], $r['recruitment_name'] ?? '', $statuses[$r['status']] ?? $r['status'], $r['last_name'] ?? '', $r['first_name'] ?? '', $r['email'] ?? ''];
            foreach ($cols as $k) {
                $v = $r['data'][$k] ?? '';
                $line[] = is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? 'tak' : 'nie') : (string) $v);
            }
            $body[] = $line;
        }
        return [$header, $body];
    }

    private function exportData(): array
    {
        [$sql, $args] = $this->submissionsQuery();
        return $this->exportRows(array_map(fn ($r) => $this->subRow($r), Db::all($sql, $args)));
    }

    protected function exportXlsx(): bool
    {
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        [$header, $body] = $this->exportData();
        $bold = array_map(fn ($h) => '<b>' . htmlspecialchars((string) $h, ENT_XML1) . '</b>', $header);
        // Tekst zaczynający się od „=” nie może zostać formułą.
        $body = array_map(fn ($r) => array_map(fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "\0" . $v : $v, $r), $body);
        $xlsx = \Shuchkin\SimpleXLSXGen::fromArray([$bold, ...$body], 'Zgłoszenia');
        $xlsx->freezePanes('A2');
        $xlsx->downloadAs('zgloszenia-' . date('Y-m-d') . '.xlsx');
        return true;
    }

    protected function exportCsv(): bool
    {
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        [$header, $body] = $this->exportData();
        $esc = fn ($v) => '"' . str_replace('"', '""', preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : (string) $v) . '"';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="zgloszenia-' . date('Y-m-d') . '.csv"');
        echo "\u{FEFF}" . implode("\r\n", array_map(fn ($r) => implode(';', array_map($esc, $r)), [$header, ...$body]));
        return true;
    }

    protected function attendance(): bool
    {
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        [$sql, $args] = $this->submissionsQuery();
        $rows = array_map(fn ($r) => $this->subRow($r), Db::all($sql, $args));
        $coll = class_exists(\Collator::class) ? new \Collator('pl_PL') : null;
        $cmp = fn ($a, $b) => $coll ? $coll->compare((string) $a, (string) $b) : strcmp((string) $a, (string) $b);
        usort($rows, fn ($a, $b) => $cmp($a['last_name'], $b['last_name']));
        $groups = [];
        foreach ($rows as $r) {
            $key = ($r['data']['voice'] ?? null) ?: (($r['data']['instrument'] ?? null) ?: ((is_array($r['data']['areas'] ?? null) ? ($r['data']['areas'][0] ?? null) : null) ?: $r['formLabel']));
            $groups[$key][] = $r;
        }
        uksort($groups, $cmp);
        $pairs = [];
        foreach ($groups as $k => $list) {
            $pairs[] = [(string) $k, $list];
        }
        $recruitment = !empty($this->req->query['nabor']) ? Db::find('recruitments', (int) $this->req->query['nabor']) : null;
        return $this->render('panel/attendance.twig', ['title' => 'Lista obecności', 'groups' => $pairs, 'recruitment' => $recruitment]);
    }

    protected function submission(string $id): bool
    {
        if (!ctype_digit($id)) {
            return false;
        }
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        $s = Db::one('SELECT s.*, r.name AS recruitment_name FROM submissions s LEFT JOIN recruitments r ON r.id = s.recruitment_id WHERE s.id = ?', [$id]);
        if (!$s) {
            return false;
        }
        $row = $this->subRow($s);
        $lines = Forms::get($s['form']) ? Forms::describe($s['form'], $row['data']) : array_map(fn ($k, $v) => [$k, is_array($v) ? implode(', ', $v) : (string) $v], array_keys($row['data']), $row['data']);
        return $this->render('panel/submission.twig', ['title' => trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')) ?: 'Zgłoszenie', 's' => $row, 'lines' => $lines, 'statuses' => self::SUB_STATUS]);
    }

    private function safeBack(string $default): string
    {
        $b = (string) ($this->req->body['back'] ?? '');
        return str_starts_with($b, '/panel') ? $b : $default;
    }

    protected function submissionStatus(string $id): bool
    {
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        if (in_array($this->req->body['status'] ?? '', array_column(self::SUB_STATUS, 0), true)) {
            Db::update('submissions', ['status' => $this->req->body['status'], 'updated_at' => Util::now()], 'id = ?', [$id]);
            $this->pflash('Zmieniono status.');
        }
        return $this->redirect($this->safeBack("/panel/zgloszenia/$id"));
    }

    protected function submissionsBulk(): bool
    {
        if (!$this->allow('zgloszenia')) {
            return true;
        }
        $ids = array_values(array_filter(array_map('intval', (array) ($this->req->body['ids'] ?? []))));
        $action = (string) ($this->req->body['action'] ?? '');
        if ($ids && $action === 'usun' && $this->user['role'] === 'admin') {
            Db::run('DELETE FROM submissions WHERE id IN (' . Db::in($ids) . ')', $ids);
            $this->pflash('Usunięto ' . count($ids) . ' zgłoszeń.');
        } elseif ($ids && in_array($action, array_column(self::SUB_STATUS, 0), true)) {
            Db::run('UPDATE submissions SET status = ?, updated_at = ? WHERE id IN (' . Db::in($ids) . ')', [$action, Util::now(), ...$ids]);
            $this->pflash('Zmieniono status ' . count($ids) . ' zgłoszeń.');
        }
        return $this->redirect($this->safeBack('/panel/zgloszenia'));
    }

    // -------------------------------------------------------------------- zamówienia
    /** Bilety i zapisy na wydarzenia: sprzedaż na każdą godzinę, lista kupujących, sprawdzanie kodu przy wejściu. */
    protected function tickets(): bool
    {
        if (!$this->allow('bilety')) {
            return true;
        }
        $events = Db::all("SELECT * FROM events WHERE registration = 1 OR (tickets IS NOT NULL AND tickets <> '') ORDER BY starts_at DESC LIMIT 100");
        $eid = (int) $this->req->q('wydarzenie') ?: (int) ($events[0]['id'] ?? 0);
        $event = $eid ? Db::one('SELECT * FROM events WHERE id = ?', [$eid]) : null;
        $q = trim((string) $this->req->q('q'));
        $found = null;
        if ($q !== '' && ($sub = Events::byCode($q))) {
            $found = $this->ticketRow($sub);
            if (!$this->req->q('wydarzenie')) {
                $event = Db::one('SELECT * FROM events WHERE id = ?', [(int) $found['d']['event_id']]);
            }
        }
        $rows = [];
        if ($event) {
            foreach (Db::all("SELECT * FROM submissions WHERE form = ? AND data LIKE ? ORDER BY id DESC", [Events::FORM, '%"event_id":' . (int) $event['id'] . ',%']) as $r) {
                $row = $this->ticketRow($r);
                if ($q === '' || $found || stripos($r['last_name'] . ' ' . $r['first_name'] . ' ' . $r['email'], $q) !== false) {
                    $rows[] = $row;
                }
            }
        }
        return $this->render('panel/tickets.twig', [
            'title' => 'Bilety i zapisy', 'events' => $events, 'event' => $event, 'slots' => $event ? Events::slots($event) : [],
            'rows' => $rows, 'found' => $found, 'query' => $this->req->query, 'tpay' => Tpay::enabled(), 'sandbox' => Tpay::sandbox(),
            'paidSum' => array_sum(array_map(fn ($r) => $r['status'] === 'accepted' ? (int) ($r['d']['total'] ?? 0) : 0, $rows)),
        ]);
    }

    private function ticketRow(array $r): array
    {
        $d = json_decode((string) $r['data'], true) ?: [];
        $label = match (true) {
            $r['status'] === 'rejected' => 'Anulowane',
            $r['status'] === 'accepted' => !empty($d['total']) ? 'Opłacone' : 'Potwierdzone',
            default => ($d['payment'] ?? '') === 'tpay' ? 'Czeka na Tpay' : 'Czeka na przelew',
        };
        return [...$r, 'd' => $d, 'label' => $label];
    }

    protected function ticketAction(): bool
    {
        if (!$this->allow('bilety')) {
            return true;
        }
        $id = (int) ($this->req->body['id'] ?? 0);
        $sub = Db::one('SELECT * FROM submissions WHERE id = ? AND form = ?', [$id, Events::FORM]);
        $back = $this->safeBack('/panel/bilety');
        if (!$sub) {
            return $this->redirect($back);
        }
        $d = json_decode((string) $sub['data'], true) ?: [];
        $who = $this->user['name'] ?? 'panel';
        switch ($this->req->body['do'] ?? '') {
            case 'paid':
                $d['paid_at'] ??= Util::now();
                $d['paid_by'] = $who;
                Db::update('submissions', ['status' => 'accepted', 'data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'updated_at' => Util::now()], 'id = ?', [$id]);
                Events::sendTicket(Db::one('SELECT * FROM submissions WHERE id = ?', [$id]));
                $this->pflash('Oznaczono jako opłacone i wysłano bilet e-mailem.');
                break;
            case 'enter':
                $d['entered_at'] = Util::now();
                Db::update('submissions', ['data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'updated_at' => Util::now()], 'id = ?', [$id]);
                $this->pflash("Wpuszczono: {$sub['first_name']} {$sub['last_name']} ({$d['people']} os.).");
                break;
            case 'unenter':
                unset($d['entered_at']);
                Db::update('submissions', ['data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'updated_at' => Util::now()], 'id = ?', [$id]);
                $this->pflash('Cofnięto wejście.');
                break;
            case 'cancel':
                Db::update('submissions', ['status' => 'rejected', 'updated_at' => Util::now()], 'id = ?', [$id]);
                $this->pflash('Anulowano. Miejsca wróciły do puli.');
                break;
            case 'resend':
                if ($sub['status'] === 'accepted') {
                    Events::sendTicket($sub);
                    $this->pflash('Wysłano bilet ponownie.');
                }
                break;
        }
        return $this->redirect($back);
    }

    protected function orders(): bool
    {
        if (!$this->allow('zamowienia')) {
            return true;
        }
        $where = [];
        $args = [];
        if ($this->req->q('status') !== '') {
            $where[] = 'status = ?';
            $args[] = $this->req->q('status');
        }
        if ($this->req->q('q') !== '') {
            $where[] = '(number LIKE ? OR name LIKE ? OR email LIKE ?)';
            $t = '%' . $this->req->q('q') . '%';
            array_push($args, $t, $t, $t);
        }
        $orders = Db::all('SELECT * FROM orders' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 300', $args);
        $ids = array_column($orders, 'id');
        $items = $ids ? Db::all('SELECT * FROM order_items WHERE order_id IN (' . Db::in($ids) . ')', $ids) : [];
        foreach ($orders as &$o) {
            $o['items'] = implode(', ', array_map(fn ($i) => $i['name'] . ($i['qty'] > 1 ? " ×{$i['qty']}" : ''), array_filter($items, fn ($i) => $i['order_id'] === $o['id'])));
        }
        return $this->render('panel/orders.twig', ['title' => 'Zamówienia', 'orders' => $orders, 'statuses' => self::ORDER_STATUS, 'query' => $this->req->query]);
    }

    protected function orderView(string $id): bool
    {
        if (!$this->allow('zamowienia')) {
            return true;
        }
        $order = Db::find('orders', $id);
        if (!$order) {
            return false;
        }
        return $this->render('panel/order.twig', ['title' => "Zamówienie #{$order['number']}", 'order' => $order, 'items' => Db::all('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]), 'statuses' => self::ORDER_STATUS]);
    }

    protected function orderStatus(string $id): bool
    {
        if (!$this->allow('zamowienia')) {
            return true;
        }
        $order = Db::find('orders', $id);
        if (!$order) {
            return false;
        }
        $status = (string) ($this->req->body['status'] ?? '');
        $labels = array_column(self::ORDER_STATUS, 1, 0);
        if (isset($labels[$status]) && $status !== $order['status']) {
            Db::update('orders', ['status' => $status, 'updated_at' => Util::now()], 'id = ?', [$order['id']]);
            if ($status === 'cancelled') {
                foreach (Db::all('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]) as $i) {
                    if ($i['product_id']) {
                        Db::run('UPDATE products SET stock = stock + ? WHERE id = ? AND stock IS NOT NULL', [$i['qty'], $i['product_id']]);
                    }
                }
            } elseif ($order['status'] === 'cancelled') {
                foreach (Db::all('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]) as $i) {
                    if ($i['product_id']) {
                        Db::run('UPDATE products SET stock = stock - ? WHERE id = ? AND stock IS NOT NULL', [$i['qty'], $i['product_id']]);
                    }
                }
            }
            if (!empty($this->req->body['notify']) && $order['email']) {
                Mail::send($order['email'], "Zamówienie #{$order['number']}: {$labels[$status]}", "Dzień dobry,\n\nstatus Twojego zamówienia #{$order['number']} w sklepie JSJD zmienił się na: {$labels[$status]}.\n\nDziękujemy!\n" . Settings::get('foundation_name'));
            }
            $this->log("Zamówienie #{$order['number']}: {$labels[$status]}", 'Sklep');
            $this->pflash('Zmieniono status zamówienia.');
        }
        return $this->redirect("/panel/zamowienia/{$order['id']}");
    }

    // ---------------------------------------------------- wysyłka, wsparcie, ustawienia
    protected function shipping(): bool
    {
        if (!$this->allow('wysylka')) {
            return true;
        }
        return $this->render('panel/shipping.twig', ['title' => 'Wysyłka', 's' => Settings::all()]);
    }

    protected function shippingSave(): bool
    {
        if (!$this->allow('wysylka')) {
            return true;
        }
        $b = $this->req->body;
        $names = (array) ($b['ship_name'] ?? []);
        $costs = (array) ($b['ship_cost'] ?? []);
        $ids = (array) ($b['ship_id'] ?? []);
        $shipping = [];
        foreach ($names as $i => $n) {
            $n = trim((string) $n);
            if ($n !== '') {
                $shipping[] = ['id' => trim((string) ($ids[$i] ?? '')) ?: Util::slugify($n), 'name' => $n, 'cost' => Util::parseMoney($costs[$i] ?? '') ?? 0];
            }
        }
        Settings::set([
            'shipping' => $shipping,
            'free_shipping_from' => Util::parseMoney($b['free_shipping_from'] ?? '') ?? 0,
            'shop_notify_email' => $this->req->str('shop_notify_email', 190),
            'shop_open' => ($b['shop_open'] ?? '') === 'on',
        ]);
        $this->pflash('Zapisano ustawienia wysyłki.');
        return $this->redirect('/panel/wysylka');
    }

    protected function support(): bool
    {
        if (!$this->allow('wsparcie')) {
            return true;
        }
        return $this->render('panel/support.twig', ['title' => 'Wsparcie', 's' => Settings::all(), 'tpay' => Tpay::enabled(), 'sandbox' => Tpay::sandbox(),
            'donations' => Db::all('SELECT * FROM donations ORDER BY id DESC LIMIT 100'), 'donationsSum' => (int) Db::one("SELECT COALESCE(SUM(amount), 0) AS s FROM donations WHERE status = 'paid'")['s'], 'defaultPartners' => count(\Jsjd\Controllers\PublicController::partners(true))]);
    }

    protected function individuals(): bool
    {
        if (!$this->allow('darczyncy-indywidualni')) {
            return true;
        }
        $page = Db::one("SELECT content FROM pages WHERE slug = 'darczyncy'");
        $c = json_decode((string) ($page['content'] ?? '{}'), true) ?: [];
        $raw = (string) I18n::pick($c['individuals'] ?? '', 'pl');
        $groups = \Jsjd\Controllers\PublicController::individuals($raw);
        return $this->render('panel/individuals.twig', ['title' => 'Darczyńcy indywidualni', 'raw' => $raw, 'groups' => $groups, 'count' => array_sum(array_map(fn ($g) => count($g['names']), $groups))]);
    }

    protected function individualsSave(): bool
    {
        if (!$this->allow('darczyncy-indywidualni')) {
            return true;
        }
        $page = Db::one("SELECT id, content FROM pages WHERE slug = 'darczyncy'");
        if (!$page) {
            $this->pflash('Brak strony Darczyńcy.');
            return $this->redirect('/panel/darczyncy-indywidualni');
        }
        $c = json_decode((string) $page['content'], true) ?: [];
        $c['individuals'] = mb_substr(str_replace("\r\n", "\n", trim((string) ($this->req->body['individuals'] ?? ''))), 0, 200000);
        Db::run('UPDATE pages SET content = ?, updated_by = ?, updated_at = ? WHERE id = ?', [json_encode($c, JSON_UNESCAPED_UNICODE), $this->user['name'], Util::now(), $page['id']]);
        $this->pflash('Zapisano listę darczyńców indywidualnych.');
        return $this->redirect('/panel/darczyncy-indywidualni');
    }

    protected function supportSave(): bool
    {
        if (!$this->allow('wsparcie')) {
            return true;
        }
        $b = $this->req->body;
        $num = fn ($k) => (int) preg_replace('/\D/', '', (string) ($b[$k] ?? '0'));
        Settings::set([
            'bank_account' => $this->req->str('bank_account', 300),
            'transfer_title' => $this->req->str('transfer_title', 300),
            'krs' => $this->req->str('krs', 40),
            'donation_amounts' => $this->req->str('donation_amounts', 200),
            'donation_goal' => $num('donation_goal'),
            'donation_collected' => $num('donation_collected'),
            'donation_show_progress' => ($b['donation_show_progress'] ?? '') === 'on',
            'zrzutka_url' => preg_match('#^https?://#i', $this->req->str('zrzutka_url', 300)) ? $this->req->str('zrzutka_url', 300) : '',
            'donation_online_note' => $this->req->str('donation_online_note', 300),
            'blik_phone' => $this->req->str('blik_phone', 40),
            'blik_title' => $this->req->str('blik_title', 200),
            'partners' => mb_substr(trim((string) ($b['partners'] ?? '')), 0, 20000),
        ]);
        $this->pflash('Zapisano ustawienia wsparcia.');
        return $this->redirect('/panel/wsparcie');
    }

    protected function settings(): bool
    {
        if (!$this->allow('ustawienia')) {
            return true;
        }
        return $this->render('panel/settings.twig', ['title' => 'Ustawienia strony', 's' => Settings::all(), 'fields' => self::SETTINGS_FIELDS]);
    }

    protected function settingsSave(): bool
    {
        if (!$this->allow('ustawienia')) {
            return true;
        }
        $out = [];
        foreach (self::SETTINGS_FIELDS as $f) {
            if (empty($f['name'])) {
                continue;
            }
            $v = $this->req->body[$f['name']] ?? '';
            $out[$f['name']] = match ($f['type'] ?? 'text') {
                'bool' => $v === 'on',
                'datetime' => Util::dbDate((string) $v) ?? '',
                'youtube' => Util::youtubeId((string) $v) ?? '',
                default => mb_substr(trim((string) $v), 0, 2000),
            };
        }
        Settings::set($out);
        $this->log('Ustawienia strony', 'Ustawienia');
        $this->pflash('Zapisano ustawienia.');
        return $this->redirect('/panel/ustawienia');
    }

    // ------------------------------------------------------------- treści startowe
    protected function import(): bool
    {
        if (!$this->allow('import')) {
            return true;
        }
        return $this->render('panel/import.twig', ['title' => 'Treści startowe', 'status' => Importer::status(), 'result' => $_SESSION['importResult'] ?? null]);
    }

    protected function importRun(): bool
    {
        if (!$this->allow('import')) {
            return true;
        }
        @set_time_limit(600);
        $what = (string) ($this->req->body['what'] ?? '');
        $lines = match ($what) {
            'tresci' => Importer::content(),
            'zdjecia' => Importer::startPhotos(),
            'zdjecia-wpisow' => Importer::downloadImages((int) ($this->req->body['limit'] ?? 20)),
            'porzadek' => Importer::tidyMedia(300),
            'xl' => Importer::makeXl(20),
            'oryginaly' => ['Usunięto ' . Media::deleteOriginals() . ' oryginałów. Zdjęcia na stronie zostały bez zmian.'],
            default => [],
        };
        $_SESSION['importResult'] = $lines;
        if ($lines) {
            $this->log('Treści startowe: ' . $what, 'Import');
        }
        return $this->redirect('/panel/import');
    }

    // --------------------------------------------------------------------- użytkownicy
    protected function users(): bool
    {
        if (!$this->allow('uzytkownicy')) {
            return true;
        }
        return $this->render('panel/users.twig', ['title' => 'Użytkownicy i role', 'users' => Db::all('SELECT * FROM users ORDER BY name'), 'roleDesc' => self::ROLE_DESC]);
    }

    protected function userNew(): bool
    {
        if (!$this->allow('uzytkownicy')) {
            return true;
        }
        return $this->render('panel/user-edit.twig', ['title' => 'Nowy użytkownik', 'u' => ['role' => 'editor', 'active' => true], 'isNew' => true, 'errors' => []]);
    }

    protected function userEdit(string $id): bool
    {
        if (!ctype_digit($id)) {
            return false;
        }
        if (!$this->allow('uzytkownicy')) {
            return true;
        }
        $u = Db::find('users', $id);
        if (!$u) {
            return false;
        }
        return $this->render('panel/user-edit.twig', ['title' => $u['name'], 'u' => $u, 'errors' => []]);
    }

    protected function userSave(?string $id = null): bool
    {
        if ($id !== null && !ctype_digit($id)) {
            return false;
        }
        if (!$this->allow('uzytkownicy')) {
            return true;
        }
        $isNew = $id === null;
        $b = $this->req->body;
        $u = ['name' => $this->req->str('name', 120), 'email' => strtolower($this->req->str('email', 190)), 'role' => isset(self::ROLES[$b['role'] ?? '']) ? $b['role'] : 'editor', 'active' => ($b['active'] ?? '') === 'on' ? 1 : 0];
        $errors = [];
        if ($u['name'] === '') {
            $errors['name'] = 'Pole wymagane.';
        }
        if (!Util::isEmail($u['email'])) {
            $errors['email'] = 'Nieprawidłowy e-mail.';
        }
        if (Db::val('SELECT id FROM users WHERE LOWER(email) = ?' . ($isNew ? '' : ' AND id <> ?'), $isNew ? [$u['email']] : [$u['email'], $id])) {
            $errors['email'] = 'Taki e-mail już jest w panelu.';
        }
        $pw = (string) ($b['password'] ?? '');
        if (($isNew || $pw !== '') && mb_strlen($pw) < 10) {
            $errors['password'] = 'Hasło musi mieć co najmniej 10 znaków.';
        }
        if (!$isNew && (int) $id === (int) $this->user['id'] && ($u['role'] !== 'admin' || !$u['active'])) {
            $errors['role'] = 'Nie możesz odebrać sobie roli administratora ani wyłączyć swojego konta.';
        }
        if ($errors) {
            return $this->render('panel/user-edit.twig', ['title' => 'Popraw błędy', 'u' => [...$u, 'id' => $id], 'isNew' => $isNew, 'errors' => $errors], 422);
        }
        if ($pw !== '') {
            $u['password_hash'] = self::hash($pw);
        }
        if ($isNew) {
            Db::insert('users', $u);
        } else {
            Db::update('users', [...$u, 'updated_at' => Util::now()], 'id = ?', [$id]);
        }
        $this->log('Konto: ' . $u['name'], 'Użytkownicy');
        $this->pflash('Zapisano konto.');
        return $this->redirect('/panel/uzytkownicy');
    }

    protected function account(): bool
    {
        return $this->render('panel/account.twig', ['title' => 'Moje konto']);
    }

    protected function accountSave(): bool
    {
        $user = Db::find('users', $this->user['id']);
        $pw = (string) ($this->req->body['password'] ?? '');
        if (!password_verify((string) ($this->req->body['current'] ?? ''), $user['password_hash'])) {
            return $this->render('panel/account.twig', ['title' => 'Moje konto', 'error' => 'Obecne hasło jest nieprawidłowe.'], 422);
        }
        if (mb_strlen($pw) < 10) {
            return $this->render('panel/account.twig', ['title' => 'Moje konto', 'error' => 'Nowe hasło musi mieć co najmniej 10 znaków.'], 422);
        }
        Db::update('users', ['password_hash' => self::hash($pw)], 'id = ?', [$user['id']]);
        $this->pflash('Zmieniono hasło.');
        return $this->redirect('/panel/konto');
    }

    // -------------------------------------------- działy z listą i formularzem (wspólne)
    private function resource(string $route): ?array
    {
        $key = self::ROUTE_RES[$route] ?? null;
        return $key ? ['key' => $key, 'route' => $route, ...Config::resources()[$key]] : null;
    }

    private function displayValue(array $r, array $row, string $col): string
    {
        $f = [];
        foreach ($r['fields'] as $x) {
            if ($x['name'] === $col) {
                $f = $x;
            }
        }
        $v = $row[$col] ?? null;
        if (!empty($f['i18n'])) {
            return I18n::pick($v, 'pl');
        }
        $type = $f['type'] ?? '';
        if ($type === 'select') {
            return array_column($f['options'], 1, 0)[$v] ?? ($v ?: '—');
        }
        if ($type === 'checks' && !empty($f['compact'])) {
            return Util::yearsLabel((string) $v) ?: '—';
        }
        if ($type === 'checks') {
            $labels = array_column($f['options'], 1, 0);
            return implode(', ', array_map(fn ($k) => $labels[$k] ?? $k, array_filter(explode(',', (string) $v)))) ?: '—';
        }
        if ($type === 'money') {
            return Util::money($v);
        }
        if ($type === 'bool') {
            return $v ? 'Tak' : 'Nie';
        }
        if ($type === 'datetime') {
            $t = Util::fmtTime($v);
            return Util::fmtDate($v, 'pl', ['short' => true]) . ($t && $t !== '00:00' ? ", $t" : '');
        }
        if ($type === 'date') {
            return Util::fmtDate($v, 'pl', ['short' => true]);
        }
        if ($col === 'stock' && $v === null) {
            return 'bez limitu';
        }
        return ($v === null || $v === '') ? '—' : (string) $v;
    }

    private function denyRes(array $r): bool
    {
        if ($this->can($r['route'])) {
            return false;
        }
        $this->allow($r['route']);
        return true;
    }

    protected function resList(string $res): bool
    {
        $r = $this->resource($res);
        if (!$r) {
            return false;
        }
        if ($this->denyRes($r)) {
            return true;
        }
        $p = $this->pageNo();
        $where = [];
        $args = [];
        $q = $this->req->q('q');
        if ($q !== '' && !empty($r['search'])) {
            $where[] = '(' . implode(' OR ', array_map(fn ($c) => Db::q($c) . ' LIKE ?', $r['search'])) . ')';
            foreach ($r['search'] as $_) {
                $args[] = "%$q%";
            }
        }
        foreach ($r['filters'] ?? [] as $f) {
            if ($this->req->q($f['name']) === '-') {
                $where[] = '(' . Db::q($f['name']) . " IS NULL OR " . Db::q($f['name']) . " = '')";
            } elseif ($this->req->q($f['name']) !== '' && !empty($f['multi'])) {
                $where[] = 'FIND_IN_SET(?, ' . Db::q($f['name']) . ')';
                $args[] = $this->req->q($f['name']);
            } elseif ($this->req->q($f['name']) !== '') {
                $where[] = Db::q($f['name']) . ' = ?';
                $args[] = $this->req->q($f['name']);
            }
        }
        $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Db::val('SELECT COUNT(*) FROM ' . Db::q($r['table']) . $w, $args);
        $order = [];
        $sort = $this->req->q('sort');
        if (in_array($sort, array_column($r['list'], 0), true)) {
            $order[] = Db::q($sort) . ($this->req->q('dir') === 'asc' ? ' ASC' : ' DESC');
        }
        foreach ($r['order'] as [$c, $d]) {
            $order[] = Db::q($c) . ' ' . (strtolower($d) === 'asc' ? 'ASC' : 'DESC');
        }
        $rows = Db::all('SELECT * FROM ' . Db::q($r['table']) . $w . ' ORDER BY ' . implode(', ', $order) . ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($p - 1) * self::PER_PAGE), $args);
        $hasMedia = in_array('media_id', array_column($r['fields'], 'name'), true);
        if ($hasMedia) {
            $rows = Media::attach($rows);
        }
        $out = [];
        foreach ($rows as $row) {
            $thumb = !empty($row['media']) ? Media::url($row['media'], 'sm') : (($row['image_url'] ?? '') ?: ($row['logo_url'] ?? '') ?: (!empty($row['youtube_id']) ? "https://i.ytimg.com/vi/{$row['youtube_id']}/default.jpg" : ''));
            $out[] = ['id' => $row['id'], 'thumb' => $thumb, 'langs' => I18n::filled($row[$r['list'][0][0]] ?? null), 'cells' => array_map(fn ($c) => $this->displayValue($r, $row, $c[0]), $r['list']), 'status' => $row['status'] ?? null];
        }
        return $this->render('panel/list.twig', [
            'title' => $r['title'], 'r' => $r, 'p' => $p, 'pages' => max(1, (int) ceil($total / self::PER_PAGE)), 'total' => $total, 'query' => $this->req->query,
            'rows' => $out, 'qs' => $this->qsWithout(['strona', 'sort', 'dir']), 'qsAll' => $this->qsWithout(['strona']),
            'hasThumbs' => (bool) array_filter($r['fields'], fn ($f) => in_array($f['type'], ['image', 'youtube'], true)),
            'unassigned' => !empty($r['bulk']) ? (int) Db::val('SELECT COUNT(*) FROM ' . Db::q($r['table']) . ' WHERE ' . Db::q($r['bulk']['field']) . " IS NULL OR " . Db::q($r['bulk']['field']) . " = ''") : 0,
        ]);
    }

    /** Zbiorcza zmiana jednego pola (np. rodzaj darczyńcy) dla zaznaczonych wierszy listy. */
    protected function resBulk(string $res): bool
    {
        $r = $this->resource($res);
        if (!$r || empty($r['bulk'])) {
            return false;
        }
        if ($this->denyRes($r)) {
            return true;
        }
        $value = (string) ($this->req->body['value'] ?? '');
        $field = $r['bulk']['field'];
        $allowed = array_column($r['bulk']['options'], 0);
        $status = (string) ($this->req->body['status'] ?? '');
        if (!empty($r['bulk']['hide']) && in_array($status, ['published', 'hidden'], true)) {
            [$field, $value, $allowed] = ['status', $status, [$status]];
        }
        $ids = array_values(array_filter(array_map('intval', (array) ($this->req->body['ids'] ?? []))));
        if ($ids && ($value === '' || in_array($value, $allowed, true))) {
            Db::pdo()->prepare('UPDATE ' . Db::q($r['table']) . ' SET ' . Db::q($field) . ' = ? WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
                ->execute([$value === '' ? null : $value, ...$ids]);
            $this->log('Zmieniono ' . count($ids) . ' poz.', $r['title']);
            $this->pflash('Zmieniono ' . count($ids) . ' poz.');
        }
        $back = (string) ($this->req->body['back'] ?? '');
        return $this->redirect('/panel/' . $r['route'] . (str_starts_with($back, '?') ? $back : ''));
    }

    private function rowValues(array $r, array $row): array
    {
        $values = [];
        foreach ($r['fields'] as $f) {
            $values[$f['name']] = !empty($f['i18n']) ? I18n::parse($row[$f['name']] ?? null) : ($row[$f['name']] ?? null);
        }
        return $values;
    }

    private function galleryItems(int $id): array
    {
        $items = Media::attach(Db::all('SELECT * FROM gallery_items WHERE gallery_id = ? ORDER BY sort', [$id]));
        return array_values(array_map(fn ($i) => ['id' => $i['id'], 'url' => Media::url($i['media'], 'sm'), 'name' => $i['media']['original_name']], array_filter($items, fn ($i) => $i['media'])));
    }

    private function newTitle(array $r): string
    {
        $t = 'Nowy ' . $r['single'];
        return str_replace(['Nowy osobę', 'Nowy galerię'], ['Nowa osoba', 'Nowa galeria'], $t);
    }

    protected function resNew(string $res): bool
    {
        $r = $this->resource($res);
        if (!$r) {
            return false;
        }
        if ($this->denyRes($r)) {
            return true;
        }
        $defaults = [];
        foreach ($r['fields'] as $f) {
            if ($f['name'] === 'status') {
                $defaults['status'] = 'published';
            }
            if ($f['type'] === 'bool' && in_array($f['name'], ['active', 'open'], true)) {
                $defaults[$f['name']] = true;
            }
            if (!empty($f['i18n'])) {
                $defaults[$f['name']] = [];
            }
        }
        if ($r['key'] === 'posts') {
            $defaults['published_at'] = Util::now();
        }
        return $this->render('panel/form.twig', ['title' => $this->newTitle($r), 'r' => $r, 'row' => [], 'values' => $defaults, 'previews' => [], 'errors' => [], 'isNew' => true]);
    }

    protected function resEdit(string $res, string $id): bool
    {
        $r = $this->resource($res);
        if (!$r || !ctype_digit($id)) {
            return false;
        }
        if ($this->denyRes($r)) {
            return true;
        }
        $row = Db::find($r['table'], $id);
        if (!$row) {
            return false;
        }
        $values = $this->rowValues($r, $row);
        $first = $r['fields'][0]['name'];
        return $this->render('panel/form.twig', [
            'title' => I18n::pick($row[$first], 'pl') ?: ($row[$first] ?: $r['title']), 'r' => $r, 'row' => $row, 'values' => $values,
            'previews' => $this->imagePreviews($r['fields'], $values), 'errors' => [], 'gallery' => !empty($r['gallery']) ? $this->galleryItems((int) $row['id']) : null,
        ]);
    }

    protected function resSave(string $res, ?string $id = null): bool
    {
        $r = $this->resource($res);
        if (!$r || ($id !== null && !ctype_digit($id))) {
            return false;
        }
        if ($this->denyRes($r)) {
            return true;
        }
        $isNew = $id === null;
        $existing = $isNew ? null : Db::find($r['table'], $id);
        if (!$isNew && !$existing) {
            return false;
        }
        $errors = [];
        $data = [];
        foreach ($r['fields'] as $f) {
            if ($f['type'] !== 'slug') {
                $data[$f['name']] = $this->readField($f, $this->req->body, $errors);
            }
            if ($f['name'] === 'sort' && $data['sort'] === null) {
                $data['sort'] = 0; // kolejność: puste pole = 0
            }
        }
        foreach ($r['fields'] as $f) {
            if ($f['type'] !== 'slug') {
                continue;
            }
            $fromVal = isset($data[$f['from']]) ? (I18n::parse($data[$f['from']])['pl'] ?? '') : '';
            $wanted = $this->req->str($f['name'], 190) ?: $fromVal;
            $data[$f['name']] = $wanted !== '' ? $this->uniqueSlug($r['table'], $wanted, $existing ? (int) $existing['id'] : null) : null;
            if (!$data[$f['name']]) {
                $errors[$f['name']] = 'Uzupełnij adres albo tytuł.';
            }
        }
        if ($errors) {
            $values = $this->rowValues($r, $data);
            return $this->render('panel/form.twig', ['title' => 'Popraw błędy', 'r' => $r, 'row' => $existing ?: [], 'values' => $values, 'previews' => $this->imagePreviews($r['fields'], $values), 'errors' => $errors, 'isNew' => $isNew, 'gallery' => !empty($r['gallery']) && $existing ? $this->galleryItems((int) $existing['id']) : null], 422);
        }
        if ($isNew) {
            $id = (string) Db::insert($r['table'], array_filter($data, fn ($v) => $v !== null));
        } else {
            Db::update($r['table'], [...$data, 'updated_at' => Util::now()], 'id = ?', [$id]);
        }
        if ($r['table'] === 'events') {
            Events::normalizeTimes((int) $id);
            Events::syncNews((int) $id);
        }
        $first = $r['fields'][0]['name'];
        $this->log($r['title'] . ': ' . (I18n::pick($data[$first], 'pl') ?: (string) $data[$first]), $r['title']);
        $this->pflash('Zapisano.');
        return $this->redirect("/panel/{$r['route']}/$id");
    }

    protected function resDelete(string $res, string $id): bool
    {
        $r = $this->resource($res);
        if (!$r) {
            return false;
        }
        if ($this->denyRes($r)) {
            return true;
        }
        $row = Db::find($r['table'], $id);
        if ($row) {
            Db::delete($r['table'], 'id = ?', [$row['id']]);
            if ($r['table'] === 'events') {
                Db::delete('posts', 'event_id = ?', [$row['id']]);
            }
            $first = $r['fields'][0]['name'];
            $this->log('Usunięto: ' . (I18n::pick($row[$first], 'pl') ?: (string) $row[$first]), $r['title']);
            $this->pflash('Usunięto.');
        }
        return $this->redirect("/panel/{$r['route']}");
    }
}
