<?php
// Testy strony: uruchamiają wbudowany serwer PHP na osobnej bazie i sprawdzają najważniejsze ścieżki.
// Użycie: TEST_DB_NAME=jsjd_test TEST_DB_USER=jsjd TEST_DB_PASSWORD=… php tests/run.php
declare(strict_types=1);

$root = dirname(__DIR__);
$port = (int) (getenv('TEST_PORT') ?: 8765);
$base = "http://127.0.0.1:$port";
$env = [
    'APP_ENV' => 'test', 'DB_HOST' => getenv('TEST_DB_HOST') ?: '127.0.0.1', 'DB_NAME' => getenv('TEST_DB_NAME') ?: 'jsjd_test',
    'DB_USER' => getenv('TEST_DB_USER') ?: 'jsjd', 'DB_PASSWORD' => getenv('TEST_DB_PASSWORD') ?: 'jsjdtest', 'MAIL_TRANSPORT' => 'log', 'RATE_LIMIT' => 'off',
    'SITE_URL' => $base, 'UPLOAD_DIR' => sys_get_temp_dir() . '/jsjd-test-uploads', 'ORIGINALS_DIR' => sys_get_temp_dir() . '/jsjd-test-originals',
];
foreach ($env as $k => $v) {
    putenv("$k=$v");
}

// Czysta baza testowa
$pdo = new PDO("mysql:host={$env['DB_HOST']};dbname={$env['DB_NAME']};charset=utf8mb4", $env['DB_USER'], $env['DB_PASSWORD']);
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $pdo->exec("DROP TABLE `$t`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
array_map('unlink', glob("$root/storage/cache/schema-*.ok") ?: []);

$cmd = sprintf('exec php -S 127.0.0.1:%d -t %s %s', $port, escapeshellarg("$root/public_html"), escapeshellarg("$root/public_html/index.php"));
$server = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', sys_get_temp_dir() . '/jsjd-test-server.log', 'w']], $pipes, null, $env + $_ENV);
register_shutdown_function(function () use ($server, $root) {
    proc_terminate($server);
    array_map('unlink', glob("$root/storage/cache/schema-*.ok") ?: []);
});
usleep(400000);

$jar = tempnam(sys_get_temp_dir(), 'jar');
$fails = 0;
$count = 0;

function req(string $method, string $path, array $data = [], array $headers = [], bool $multipart = false): array
{
    global $base, $jar;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data));
    }
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $head = substr($raw, 0, $hs);
    preg_match('/^Location:\s*(.+)$/mi', $head, $m);
    return ['code' => $code, 'body' => substr($raw, $hs), 'location' => trim($m[1] ?? ''), 'head' => $head];
}

function check(string $name, bool $ok, string $info = ''): void
{
    global $fails, $count;
    $count++;
    echo ($ok ? '  ✓ ' : '  ✗ ') . $name . ($ok || $info === '' ? '' : " — $info") . "\n";
    if (!$ok) {
        $fails++;
    }
}

function csrf(string $path): string
{
    $r = req('GET', $path);
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $r['body'], $m);
    return $m[1] ?? '';
}

echo "Strona publiczna\n";
foreach (['/', '/en', '/de', '/es', '/aktualnosci', '/wydarzenia', '/ludzie', '/utwory', '/reportaze', '/transmisja', '/plyty', '/galeria', '/dolacz', '/dolacz/chor', '/dolacz/orkiestra', '/dolacz/wolontariusz', '/akredytacje', '/kontakt', '/wesprzyj', '/darczyncy', '/koncert', '/sklep', '/koszyk', '/en/kontakt'] as $p) {
    $r = req('GET', $p);
    check("GET $p", $r['code'] === 200 && !str_contains($r['body'], '<pre>'), "kod {$r['code']}");
}
check('404 dla nieznanego adresu', req('GET', '/nie-ma-takiej')['code'] === 404);
$r = req('GET', '/en');
check('wersja angielska ma lang="en" i menu po angielsku', str_contains($r['body'], 'lang="en"') && str_contains($r['body'], '>News<'));
check('nagłówki bezpieczeństwa (CSP)', str_contains($r['head'], 'Content-Security-Policy'));

echo "Ochrona formularzy\n";
check('POST bez tokenu CSRF jest odrzucany', req('POST', '/kontakt', ['first_name' => 'x'])['code'] === 403);

echo "Pierwsze uruchomienie i logowanie\n";
$r = req('GET', '/panel');
check('pusty panel prowadzi do instalacji', $r['code'] === 303 && str_ends_with($r['location'], '/panel/instalacja'));
$t = csrf('/panel/instalacja');
$r = req('POST', '/panel/instalacja', ['_csrf' => $t, 'name' => 'Test Admin', 'email' => 'admin@example.com', 'password' => 'krotkie']);
check('za krótkie hasło jest odrzucane', $r['code'] === 422);
$r = req('POST', '/panel/instalacja', ['_csrf' => $t, 'name' => 'Test Admin', 'email' => 'admin@example.com', 'password' => 'bardzo-dlugie-haslo']);
check('konto administratora założone', $r['code'] === 303);
check('instalacja nie działa drugi raz', req('GET', '/panel/instalacja')['code'] === 303);
$t = csrf('/panel/logowanie');
check('złe hasło nie loguje', req('POST', '/panel/logowanie', ['_csrf' => $t, 'email' => 'admin@example.com', 'password' => 'zle-haslo-123'])['code'] === 401);
$r = req('POST', '/panel/logowanie', ['_csrf' => $t, 'email' => 'admin@example.com', 'password' => 'bardzo-dlugie-haslo']);
check('logowanie działa', $r['code'] === 303 && str_ends_with($r['location'], '/panel'));
check('panel: link Strona otwiera stronę w nowej karcie', str_contains(req('GET', '/panel')['body'], 'class="pn-brand pn-brand-site" href="/" target="_blank"'));

echo "Panel\n";
foreach (['/panel', '/panel/strony', '/panel/aktualnosci', '/panel/aktualnosci/nowy', '/panel/wydarzenia', '/panel/ludzie', '/panel/filmy', '/panel/galerie', '/panel/media', '/panel/zgloszenia', '/panel/nabory', '/panel/nabory/nowy', '/panel/wsparcie', '/panel/zamowienia', '/panel/produkty', '/panel/produkty/nowy', '/panel/wysylka', '/panel/uzytkownicy', '/panel/uzytkownicy/nowy', '/panel/ustawienia', '/panel/konto', '/panel/import', '/panel/strony/nowa'] as $p) {
    $r = req('GET', $p);
    check("GET $p", $r['code'] === 200 && !str_contains($r['body'], '<pre>'), "kod {$r['code']}");
}
$t = csrf('/panel/aktualnosci/nowy');
$r = req('POST', '/panel/aktualnosci/nowy', ['_csrf' => $t, 'title__pl' => 'Wieczór kolęd 2026', 'title__en' => 'Carol evening 2026', 'lead__pl' => 'Zapraszamy', 'body__pl' => '<p>Treść <script>alert(1)</script><b>pogrubiona</b></p>', 'category' => 'koncert', 'published_at' => '2026-12-20T18:00', 'status' => 'published']);
check('dodanie aktualności', $r['code'] === 303 && preg_match('#/panel/aktualnosci/\d+$#', $r['location']));
$r = req('GET', '/aktualnosci/wieczor-koled-2026');
check('aktualność na stronie, bez skryptu', $r['code'] === 200 && str_contains($r['body'], '<b>pogrubiona</b>') && !str_contains($r['body'], 'alert(1)'));
check('aktualność po angielsku', str_contains(req('GET', '/en/aktualnosci/wieczor-koled-2026')['body'], 'Carol evening 2026'));

// Strona główna: edycja pola sekcji
$pid = $pdo->query("SELECT id FROM pages WHERE slug = 'home'")->fetchColumn();
$t = csrf("/panel/strony/$pid");
$r = req('POST', "/panel/strony/$pid", ['_csrf' => $t, 'title__pl' => 'Strona główna', 'events_title__pl' => 'Śpiewamy przez cały rok', 'status' => 'published']);
check('zapis strony głównej', $r['code'] === 303);
check('nowy nagłówek na stronie głównej', str_contains(req('GET', '/')['body'], 'Śpiewamy przez cały rok'));
check('przewijak darczyńców na stronie głównej', substr_count(req('GET', '/')['body'], 'class="dn-item"') >= 40);

// Wydarzenie dodane w panelu tak, jak wysyła je formularz (puste pola opcjonalne)
$t = csrf('/panel/wydarzenia/nowy');
$r = req('POST', '/panel/wydarzenia/nowy', ['_csrf' => $t, 'title__pl' => 'Kolędowanie testowe', 'title__en' => '', 'title__de' => '', 'title__es' => '', 'starts_at' => '2027-01-10T18:00', 'ends_at' => '', 'place' => 'Hala', 'city' => 'Rzeszów', 'admission' => '', 'link' => '', 'description__pl' => '', 'description__en' => '', 'description__de' => '', 'description__es' => '', 'media_id' => '', 'status' => 'published']);
check('dodanie wydarzenia w panelu', $r['code'] === 303);
check('wydarzenie na stronie', str_contains(req('GET', '/wydarzenia')['body'], 'Kolędowanie testowe'));

// Wydarzenie z dwiema godzinami i biletami (płatność przelewem, bez Tpay w .env)
$t = csrf('/panel/wydarzenia/nowy');
$r = req('POST', '/panel/wydarzenia/nowy', ['_csrf' => $t, 'title__pl' => 'Koncert biletowany', 'starts_at' => '2027-01-24T15:00', 'place' => 'Hotel', 'city' => 'Rzeszów', 'admission' => 'tickets',
    'time2' => '18.30', 'tickets' => "15:00 | Bilet zwykły | 69,99 | 3\n18:30 | Bilet zwykły | 69,99 | 10", 'registration' => 'on', 'reg_max' => '5', 'status' => 'published']);
check('wydarzenie z biletami w panelu', $r['code'] === 303, $r['body']);
$evId = (int) $pdo->query("SELECT id FROM events WHERE title LIKE '%Koncert biletowany%'")->fetchColumn();
$t = csrf("/wydarzenia/$evId");
$page = req('GET', "/wydarzenia/$evId")['body'];
check('strona wydarzenia z godzinami i biletami', str_contains($page, '18:30') && str_contains($page, 'qty[t1]'));
$order = ['_csrf' => $t, 'started_at' => (string) (int) ((microtime(true) - 10) * 1000), 'slot' => '0', 'qty' => ['t0' => '4'], 'first_name' => 'Ewa', 'last_name' => 'Kowal', 'email' => 'ewa@example.com', 'phone' => '600', 'consent' => '1'];
check('nie sprzeda więcej niż pula', req('POST', "/wydarzenia/$evId", $order)['code'] === 422);
$order['qty'] = ['t0' => '2'];
$r = req('POST', "/wydarzenia/$evId", $order);
preg_match('/([A-Z0-9]{4}-[A-Z0-9]{4})/', $r['body'], $m);
check('rezerwacja biletów z kodem', $r['code'] === 200 && !empty($m[1]) && str_contains($r['body'], 'Dane do przelewu'));
$code = $m[1] ?? '';
$sid = (int) $pdo->query("SELECT id FROM submissions WHERE form = 'wydarzenie' ORDER BY id DESC LIMIT 1")->fetchColumn();
check('panel: bilety i wyszukiwanie kodu', str_contains(req('GET', "/panel/bilety?q=$code")['body'], 'Ewa'));
$t = csrf('/panel/bilety');
req('POST', '/panel/bilety', ['_csrf' => $t, 'id' => $sid, 'do' => 'paid']);
req('POST', '/panel/bilety', ['_csrf' => $t, 'id' => $sid, 'do' => 'enter']);
$st = $pdo->query("SELECT status, data FROM submissions WHERE id = $sid")->fetch(PDO::FETCH_ASSOC);
check('opłacenie i wejście', $st['status'] === 'accepted' && str_contains($st['data'], 'entered_at'));
check('status biletu na stronie', str_contains(req('GET', "/wydarzenia/$evId?bilet=$code")['body'], 'Bilet opłacony'));
check('powiadomienie Tpay bez podpisu odrzucone', req('POST', '/tpay/powiadomienie', ['tr_crc' => "S$sid", 'tr_status' => 'TRUE'])['code'] === 400);

// Wydarzenie z zaznaczonym „Pokaż w Aktualnościach” tworzy kafelek prowadzący na stronę wydarzenia
$t = csrf('/panel/wydarzenia/nowy');
req('POST', '/panel/wydarzenia/nowy', ['_csrf' => $t, 'title__pl' => 'Spotkanie opłatkowe', 'description__pl' => '<p>Zapraszamy na spotkanie.</p>', 'starts_at' => '2027-01-05T18:00', 'in_news' => 'on', 'status' => 'published']);
$news = req('GET', '/aktualnosci')['body'];
check('wydarzenie w Aktualnościach', str_contains($news, 'Spotkanie opłatkowe') && preg_match('#href="/wydarzenia/\d+-spotkanie-oplatkowe"#', $news) === 1);

// Transmisja jako pierwszy slajd strony głównej i BLIK na Wesprzyj
$pdo->exec("INSERT INTO settings (`key`, value) VALUES ('home_live_from', '\"2020-01-01 00:00:00\"'), ('home_live_to', '\"2099-01-01 00:00:00\"') ON DUPLICATE KEY UPDATE value = VALUES(value)");
check('slajd z transmisją na stronie głównej', str_contains(req('GET', '/')['body'], 'data-live'));
$pdo->exec("UPDATE settings SET value = '\"2020-01-02 00:00:00\"' WHERE `key` = 'home_live_to'");
check('po terminie wraca slider', !str_contains(req('GET', '/')['body'], 'data-live'));
check('BLIK na telefon na Wesprzyj', str_contains(req('GET', '/wesprzyj')['body'], '510 370 000'));

// Zdjęcia
$img = imagecreatetruecolor(3000, 2000);
imagefill($img, 0, 0, imagecolorallocate($img, 0, 80, 200));
$jpg = sys_get_temp_dir() . '/jsjd-test.jpg';
imagejpeg($img, $jpg, 85);
$t = csrf('/panel/media');
$r = req('POST', '/panel/media/upload', ['_csrf' => $t, 'files[]' => new CURLFile($jpg, 'image/jpeg', 'Koncert 2026.jpg')], ['Accept: application/json', "X-CSRF-Token: $t"], true);
$j = json_decode($r['body'], true);
check('wgranie zdjęcia', $r['code'] === 200 && count($j['saved'] ?? []) === 1, $r['body']);
$file = $pdo->query('SELECT file, width FROM media ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
check('zdjęcie zmniejszone do 3 rozmiarów WebP', is_file($env['UPLOAD_DIR'] . "/media/{$file['file']}-lg.webp") && getimagesize($env['UPLOAD_DIR'] . "/media/{$file['file']}-lg.webp")[0] === 2400 && getimagesize($env['UPLOAD_DIR'] . "/media/{$file['file']}-sm.webp")[0] === 480);
check('nowe zdjęcie w podkatalogu biblioteka/rok', str_starts_with($file['file'], 'biblioteka/' . date('Y') . '/'), $file['file']);
$r = req('POST', '/panel/media/upload', ['_csrf' => $t, 'section' => 'wydarzenia', 'date' => '2027-01-24T15:00', 'files[]' => new CURLFile($jpg, 'image/jpeg', 'Plakat.jpg')], ['Accept: application/json', "X-CSRF-Token: $t"], true);
$f2 = $pdo->query('SELECT file FROM media ORDER BY id DESC LIMIT 1')->fetchColumn();
check('zdjęcie wydarzenia w wydarzenia/2027', str_starts_with((string) $f2, 'wydarzenia/2027/') && is_file($env['UPLOAD_DIR'] . "/media/$f2-sm.webp"), (string) $f2);
// Porządkowanie starych zdjęć: plik leżący luzem trafia do katalogu, stary adres przekierowuje.
$loose = 'stare-zdjecie-abcd1234';
foreach (['lg', 'md', 'sm'] as $sz) { copy($env['UPLOAD_DIR'] . "/media/$f2-$sz.webp", $env['UPLOAD_DIR'] . "/media/$loose-$sz.webp"); }
$pdo->exec("INSERT INTO media (file, original_name) VALUES ('$loose', 'stare.jpg')");
$looseId = (int) $pdo->lastInsertId();
$pdo->exec("UPDATE people SET media_id = $looseId ORDER BY id LIMIT 1");
req('POST', '/panel/import', ['_csrf' => $t, 'what' => 'porzadek']);
$nf = $pdo->query("SELECT file FROM media WHERE id = $looseId")->fetchColumn();
$hasPerson = (int) $pdo->query("SELECT COUNT(*) FROM people WHERE media_id = $looseId")->fetchColumn();
check('porządkowanie przenosi stare zdjęcie do katalogu', $nf === ($hasPerson ? 'ludzie/' : 'biblioteka/' . date('Y') . '/') . $loose && is_file($env['UPLOAD_DIR'] . "/media/$nf-md.webp") && !is_file($env['UPLOAD_DIR'] . "/media/$loose-md.webp"), (string) $nf);
$r = req('GET', "/uploads/media/$loose-md.webp");
check('stary adres zdjęcia przekierowuje na nowy', $r['code'] === 301 && $r['location'] === "/uploads/media/$nf-md.webp", json_encode(array_slice($r, 0, 2)));
check('darczyńcy ze starej strony w bazie', (int) $pdo->query('SELECT COUNT(*) FROM donors')->fetchColumn() === 171 && str_contains((string) $pdo->query("SELECT description FROM donors WHERE name = 'DREWGER'")->fetchColumn(), 'Podłogi'));
check('panel: lista darczyńców', str_contains(req('GET', '/panel/darczyncy')['body'], 'Miasto Rzeszów'));
$ids = $pdo->query('SELECT id FROM donors ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
req('POST', '/panel/darczyncy/zbiorczo', ['_csrf' => $t, 'value' => 'patron', 'ids' => $ids]);
check('zbiorcze przypisanie rodzaju darczyńców', (int) $pdo->query("SELECT COUNT(*) FROM donors WHERE kind = 'patron'")->fetchColumn() === 3);
check('panel: filtr nieprzypisanych', str_contains(req('GET', '/panel/darczyncy?kind=-')['body'], 'Nieprzypisanych: 168'));
req('POST', '/panel/darczyncy/zbiorczo', ['_csrf' => $t, 'status' => 'hidden', 'ids' => [$ids[0]]]);
$hid = $pdo->query("SELECT name FROM donors WHERE id = " . (int) $ids[0])->fetchColumn();
check('ukryty darczyńca znika z Wesprzyj, zostaje w panelu', !str_contains(req('GET', '/darczyncy')['body'], 'alt="' . htmlspecialchars($hid) . '"') && str_contains(req('GET', '/panel/darczyncy?status=hidden')['body'], 'Ukryty'));
$w = req('GET', '/darczyncy')['body'];
check('Darczyńcy: link do Patronatu medialnego u góry i grupa', str_contains($w, 'href="#patronat-medialny"') && str_contains($w, 'id="patronat-medialny"') && str_contains($w, 'Patronat medialny'));
$w = req('GET', '/wesprzyj')['body'];
check('Wesprzyj: belka do Darczyńców, bez listy logotypów', str_contains($w, 'href="/darczyncy"') && !str_contains($w, 'class="dn-grid"'));
req('POST', "/panel/media/$looseId", ['_csrf' => $t, 'focus_y' => '20']);
$r = req('POST', "/panel/media/$looseId", ['_csrf' => $t, 'focus_y' => '30', 'wroc' => '/panel/strony/1']);
check('po zapisie kadru zostaje powrót do edycji strony', str_contains($r['location'], 'wroc=%2Fpanel%2Fstrony%2F1') && str_contains(req('GET', "/panel/media/$looseId?wroc=/panel/strony/1")['body'], 'Wróć do edycji strony'));
check('obcy adres powrotu jest ignorowany', !str_contains(req('GET', "/panel/media/$looseId?wroc=https://zla.pl")['body'], 'Wróć do edycji strony'));
check('kadr zdjęcia w pionie zapisany', (int) $pdo->query("SELECT focus_y FROM media WHERE id = $looseId")->fetchColumn() === 30);
check('nowe zdjęcia bez oryginału', !glob($env['ORIGINALS_DIR'] . '/wydarzenia/2027/*') && !glob($env['ORIGINALS_DIR'] . '/biblioteka/*/*'));
@mkdir($env['ORIGINALS_DIR'] . '/stare', 0775, true);
file_put_contents($env['ORIGINALS_DIR'] . '/stare/x.jpg', str_repeat('x', 1000));
check('panel pokazuje rozmiar starych oryginałów', str_contains(req('GET', '/panel/import')['body'], 'Usuń oryginały'));
req('POST', '/panel/import', ['_csrf' => $t, 'what' => 'oryginaly']);
check('przycisk usuwa stare oryginały', !is_file($env['ORIGINALS_DIR'] . '/stare/x.jpg'));
$big = sys_get_temp_dir() . '/jsjd-pion.jpg';
$im = imagecreatetruecolor(3000, 5000); imagejpeg($im, $big); imagedestroy($im);
req('POST', '/panel/media/upload', ['_csrf' => $t, 'files[]' => new CURLFile($big, 'image/jpeg', 'pion.jpg')], ['Accept: application/json', "X-CSRF-Token: $t"], true);
$pf = $pdo->query('SELECT file FROM media ORDER BY id DESC LIMIT 1')->fetchColumn();
$xs = @getimagesize($env['UPLOAD_DIR'] . "/media/$pf-xl.webp");
check('pionowe zdjęcie 4K: 2160 px wysokości, bez kadrowania', $xs && $xs[1] === 2160 && $xs[0] === 1296, json_encode($xs));
$wide = sys_get_temp_dir() . '/jsjd-poziom.jpg';
$im = imagecreatetruecolor(6000, 4000); imagejpeg($im, $wide); imagedestroy($im);
req('POST', '/panel/media/upload', ['_csrf' => $t, 'section' => 'strona', 'slug' => 'home', 'files[]' => new CURLFile($wide, 'image/jpeg', 'slider.jpg')], ['Accept: application/json', "X-CSRF-Token: $t"], true);
$sf = $pdo->query('SELECT file FROM media ORDER BY id DESC LIMIT 1')->fetchColumn();
$xs = @getimagesize($env['UPLOAD_DIR'] . "/media/$sf-xl.webp");
check('zdjęcie slidera: pełne 3840 px szerokości', $xs && $xs[0] === 3840 && $xs[1] === 2560, json_encode($xs));
req('POST', '/panel/ludzie/nowy', ['_csrf' => $t, 'name' => 'Test Dwie Role', 'section' => ['muzycy', 'kompozytorzy'], 'status' => 'published']);
$lp = req('GET', '/ludzie')['body'];
check('osoba w dwóch zaznaczonych sekcjach, bez przykładowych osób', substr_count($lp, 'Test Dwie Role') >= 2 && !str_contains($lp, '[Imię i nazwisko]'));
check('lista zdjęć JSON', count(json_decode(req('GET', '/panel/media.json')['body'], true)['items'] ?? []) === 5);

// Nabór i zgłoszenie do chóru
$t = csrf('/panel/nabory/nowy');
$r = req('POST', '/panel/nabory/nowy', ['_csrf' => $t, 'name' => 'Koncert Boże Ciało 2027', 'form' => 'chor', 'until' => date('Y-m-d', time() + 86400 * 30), 'open' => 'on']);
check('dodanie naboru', $r['code'] === 303);
$t = csrf('/dolacz/chor');
$form = ['_csrf' => $t, 'started_at' => (string) (int) ((microtime(true) - 10) * 1000), 'first_name' => 'Anna', 'last_name' => 'Nowak', 'birth_year' => '2012', 'phone' => '600100200', 'email' => 'anna@example.com', 'city' => 'Rzeszów', 'voice' => 'Sopran', 'availability' => ['Próba generalna'], 'rodo' => 'on'];
$r = req('POST', '/dolacz/chor', $form);
check('osoba niepełnoletnia bez zgody rodzica jest zatrzymana', $r['code'] === 422);
$r = req('POST', '/dolacz/chor', $form + ['parent_name' => 'Jan Nowak', 'parent_phone' => '600100300', 'parent_consent' => 'on']);
check('zgłoszenie do chóru przyjęte', $r['code'] === 200 && str_contains($r['body'], 'notice'));
$r = req('GET', '/panel/zgloszenia');
check('zgłoszenie widać w panelu', str_contains($r['body'], 'Nowak'));
$r = req('GET', '/panel/zgloszenia/eksport.xlsx');
check('eksport XLSX', $r['code'] === 200 && str_starts_with($r['body'], 'PK'));
$r = req('GET', '/panel/zgloszenia/eksport.csv');
check('eksport CSV', $r['code'] === 200 && str_contains($r['body'], 'Nowak'));
check('lista obecności', str_contains(req('GET', '/panel/zgloszenia/lista')['body'], 'Sopran'));
$sid = $pdo->query('SELECT id FROM submissions ORDER BY id DESC LIMIT 1')->fetchColumn();
check('szczegóły zgłoszenia', str_contains(req('GET', "/panel/zgloszenia/$sid")['body'], 'Jan Nowak'));

// Sklep
$t = csrf('/panel/produkty/nowy');
$r = req('POST', '/panel/produkty/nowy', ['_csrf' => $t, 'name__pl' => 'Płyta CD 2026', 'category' => 'muzyka', 'format' => 'cd', 'year' => '2026', 'price' => '45', 'stock' => '3', 'active' => 'on']);
check('dodanie produktu', $r['code'] === 303);
$prod = $pdo->query('SELECT id, slug FROM products ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$t = csrf('/sklep/' . $prod['slug']);
req('POST', '/koszyk/dodaj', ['_csrf' => $t, 'id' => $prod['id'], 'qty' => '2']);
check('produkt w koszyku', str_contains(req('GET', '/koszyk')['body'], 'Płyta CD 2026'));
$t = csrf('/zamowienie');
$r = req('POST', '/zamowienie', ['_csrf' => $t, 'name' => 'Jan Kowalski', 'email' => 'jan@example.com', 'phone' => '600', 'shipping' => 'odbior', 'terms' => 'on']);
check('złożenie zamówienia', $r['code'] === 303 && str_contains($r['location'], '/zamowienie/1001?t='), $r['location']);
check('strona podziękowania', str_contains(req('GET', $r['location'])['body'], '90 zł'));
check('stan magazynowy zmniejszony', (int) $pdo->query("SELECT stock FROM products WHERE id = {$prod['id']}")->fetchColumn() === 1);
$oid = $pdo->query('SELECT id FROM orders ORDER BY id DESC LIMIT 1')->fetchColumn();
$t = csrf("/panel/zamowienia/$oid");
req('POST', "/panel/zamowienia/$oid", ['_csrf' => $t, 'status' => 'cancelled']);
check('anulowanie zwraca stan', (int) $pdo->query("SELECT stock FROM products WHERE id = {$prod['id']}")->fetchColumn() === 3);

// Użytkownicy i role
$t = csrf('/panel/uzytkownicy/nowy');
$r = req('POST', '/panel/uzytkownicy/nowy', ['_csrf' => $t, 'name' => 'Sklepik', 'email' => 'sklep@example.com', 'role' => 'shop', 'password' => 'haslo-sklepu-123', 'active' => 'on']);
check('dodanie konta z rolą Sklep', $r['code'] === 303);
$t = csrf('/panel');
req('POST', '/panel/wyloguj', ['_csrf' => $t]);
check('po wylogowaniu panel wymaga logowania', req('GET', '/panel')['code'] === 303);
$t = csrf('/panel/logowanie');
req('POST', '/panel/logowanie', ['_csrf' => $t, 'email' => 'sklep@example.com', 'password' => 'haslo-sklepu-123']);
check('rola Sklep widzi zamówienia', req('GET', '/panel/zamowienia')['code'] === 200);
check('rola Sklep nie widzi zgłoszeń', req('GET', '/panel/zgloszenia')['code'] === 403);

// Import treści startowych
$t = csrf('/panel');
req('POST', '/panel/wyloguj', ['_csrf' => $t]);
$t = csrf('/panel/logowanie');
req('POST', '/panel/logowanie', ['_csrf' => $t, 'email' => 'admin@example.com', 'password' => 'bardzo-dlugie-haslo']);
$t = csrf('/panel/import');
req('POST', '/panel/import', ['_csrf' => $t, 'what' => 'tresci']);
check('import treści ze starej strony', (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn() > 50);
check('stare aktualności na stronie', req('GET', '/aktualnosci?strona=3')['code'] === 200);

// Wersja testowa zamknięta hasłem — sprawdzane osobnym serwerem z SITE_PASSWORD
proc_terminate($server);
usleep(200000);
$server = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['SITE_PASSWORD' => 'tajne-haslo-1'] + $env + $_ENV);
usleep(400000);
@unlink($jar);
$jar = tempnam(sys_get_temp_dir(), 'jar');
echo "Wersja testowa (SITE_PASSWORD)\n";
$r = req('GET', '/');
check('bez hasła strona jest zamknięta', $r['code'] === 401 && str_contains($r['head'], 'noindex'));
preg_match('/name="_csrf" value="([a-f0-9]+)"/', $r['body'], $m);
req('POST', '/', ['_csrf' => $m[1] ?? '', 'site_password' => 'tajne-haslo-1']);
check('po haśle strona działa', req('GET', '/')['code'] === 200);

echo "\n" . ($fails ? "Nie przeszło: $fails z $count" : "Wszystkie testy przeszły ($count)") . "\n";
exit($fails ? 1 : 0);
