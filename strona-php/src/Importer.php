<?php
declare(strict_types=1);

namespace Jsjd;

/**
 * Treści startowe: import ze starej strony (dane/tresci, eksport z WordPressa)
 * i zdjęcia z makiety (dane/zdjecia-startowe). Można uruchamiać wielokrotnie: to, co już jest, zostaje pominięte.
 */
final class Importer
{
    private const SLIDER = ['dron-tlum-czerwony', 'dron-tlum-zielony', 'publicznosc-slonce', 'chor-na-scenie', 'krag-swiec', 'swiece-dziewczyny', 'solistka-chor-kwiaty', 'artysci-na-scenie', 'dron-park', 'zdjecie-grupowe'];
    private const CATS = ['Muzyka (audio)' => 'muzyka', 'Film (video)' => 'film', 'Jan Budziaszek' => 'budziaszek'];

    public static function dir(): string
    {
        return Env::get('IMPORT_DIR', APP_ROOT . '/dane/tresci');
    }

    public static function photosDir(): string
    {
        return APP_ROOT . '/dane/zdjecia-startowe';
    }

    private static function json(string $file): array
    {
        $path = self::dir() . '/' . $file;
        return is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    }

    private static function i18(?string $pl): ?string
    {
        return ($pl !== null && $pl !== '') ? json_encode(['pl' => $pl], JSON_UNESCAPED_UNICODE) : null;
    }

    private static function markdown(string $md): string
    {
        $p = new \Parsedown();
        $p->setBreaksEnabled(true);
        $p->setSafeMode(false);
        return Html::clean($p->text($md));
    }

    private static function readMd(string $file): string
    {
        $raw = (string) @file_get_contents(self::dir() . '/' . $file);
        $body = preg_match('/^---\n.*?\n---\n?(.*)$/s', $raw, $m) ? $m[1] : $raw;
        $body = (string) preg_replace('/^\s*# .*\n/', '', $body, 1);
        return self::markdown($body);
    }

    private static function lead(string $html): string
    {
        $text = Util::stripHtml($html);
        if (mb_strlen($text) <= 220) {
            return $text;
        }
        return preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, 220)) . '…';
    }

    private static function postSlug(string $file): string
    {
        return Util::slugify((string) preg_replace('/^\d{4}-\d{2}-\d{2}-/', '', basename($file, '.md')));
    }

    public static function status(): array
    {
        $remote = (int) Db::val("SELECT COUNT(*) FROM posts WHERE media_id IS NULL AND image_url LIKE 'http%'")
            + (int) Db::val("SELECT COUNT(*) FROM products WHERE media_id IS NULL AND image_url LIKE 'http%'")
            + (int) Db::val("SELECT COUNT(*) FROM donors WHERE media_id IS NULL AND logo_url LIKE 'http%'");
        return [
            'posts' => (int) Db::val('SELECT COUNT(*) FROM posts'),
            'events' => (int) Db::val('SELECT COUNT(*) FROM events'),
            'products' => (int) Db::val('SELECT COUNT(*) FROM products'),
            'media' => (int) Db::val('SELECT COUNT(*) FROM media'),
            'srcPosts' => count(self::json('aktualnosci.json')),
            'srcEvents' => count(self::json('wydarzenia.json')),
            'srcProducts' => count(self::json('produkty.json')),
            'srcPhotos' => count(glob(self::photosDir() . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: []),
            'remoteImages' => $remote,
            'looseMedia' => self::looseMedia(),
            'originals' => Media::originalsStats(),
            'xlPending' => Media::xlPending(),
        ];
    }

    /** @return string[] opis wyniku */
    public static function content(): array
    {
        if (!is_file(self::dir() . '/aktualnosci.json')) {
            return ['Nie ma plików z treściami w ' . self::dir() . '.'];
        }
        return [self::posts(), self::events(), self::products()];
    }

    private static function posts(): string
    {
        $list = self::json('aktualnosci.json');
        $n = 0;
        foreach ($list as $p) {
            $slug = self::postSlug($p['plik']);
            if (Db::val('SELECT id FROM posts WHERE old_url = ? OR slug = ?', [$p['stary_adres'], $slug])) {
                continue;
            }
            $body = self::readMd($p['plik']);
            Db::insert('posts', [
                'slug' => $slug, 'title' => self::i18($p['tytul']), 'lead' => self::i18(self::lead($body)), 'body' => self::i18($body), 'status' => 'published',
                'published_at' => $p['data'] . ' 12:00:00', 'old_url' => $p['stary_adres'], 'image_url' => $p['zdjecie'] ?? null,
            ]);
            $n++;
        }
        return "Aktualności: dodano $n z " . count($list) . '.';
    }

    private static function events(): string
    {
        $list = self::json('wydarzenia.json');
        $n = 0;
        foreach ($list as $e) {
            $starts = Util::dbDate($e['od']);
            if (Db::val('SELECT id FROM events WHERE starts_at = ? AND title = ?', [$starts, self::i18($e['tytul'])])) {
                continue;
            }
            $link = $e['link'] ?? null;
            if (!$link && !empty($e['wpis'])) {
                $link = '/aktualnosci/' . self::postSlug($e['wpis']);
            }
            Db::insert('events', [
                'title' => self::i18($e['tytul']), 'description' => !empty($e['opis']) ? self::i18(self::markdown($e['opis'])) : null,
                'starts_at' => $starts, 'ends_at' => Util::dbDate($e['do'] ?? ''), 'city' => 'Rzeszów', 'admission' => 'free', 'link' => $link,
                'featured' => (bool) preg_match('/koncert jsjd|koncert jednego serca/i', $e['tytul']), 'status' => 'published',
            ]);
            $n++;
        }
        return "Wydarzenia: dodano $n z " . count($list) . '. Miejsce ustawiono na „Rzeszów”, popraw w panelu tam, gdzie było inne.';
    }

    private static function formatOf(string $name): string
    {
        if (preg_match('/PENDRIVE/iu', $name)) {
            return 'pendrive';
        }
        if (preg_match('/KSIĄŻ/iu', $name)) {
            return 'ksiazka';
        }
        if (preg_match('/DVD/i', $name) && !preg_match('/CD\+DVD/i', $name)) {
            return 'dvd';
        }
        return preg_match('/CD/i', $name) ? 'cd' : 'inne';
    }

    private static function products(): string
    {
        $list = self::json('produkty.json');
        $n = 0;
        foreach ($list as $p) {
            $parts = explode('/', rtrim($p['stary_adres'], '/'));
            $slug = Util::slugify(end($parts));
            if (Db::val('SELECT id FROM products WHERE slug = ?', [$slug])) {
                continue;
            }
            $year = preg_match('/\b(20\d\d)\b/', $p['nazwa'], $m) ? (int) $m[1] : null;
            $gallery = implode('', array_map(fn ($u) => '<p><img src="' . Util::e($u) . '" alt=""></p>', $p['galeria'] ?? []));
            Db::insert('products', [
                'slug' => $slug, 'name' => self::i18($p['nazwa']), 'description' => self::i18(Html::clean('<p>' . Util::e($p['opis'] ?? '') . '</p>' . $gallery)),
                'category' => self::CATS[$p['kategorie'][0] ?? ''] ?? 'muzyka', 'format' => self::formatOf($p['nazwa']), 'year' => $year,
                'price' => Util::parseMoney($p['cena']) ?? 0, 'stock' => !empty($p['dostepny']) ? null : 0, 'active' => 1,
                'image_url' => $p['zdjecie'] ?? null, 'sort' => $year ? 3000 - $year : 5000,
            ]);
            $n++;
        }
        return "Produkty: dodano $n z " . count($list) . '. Niedostępne w starym sklepie mają stan 0 (widać je jako „Wyprzedane”).';
    }

    /** Zdjęcia z makiety do biblioteki + slider strony głównej i kafelki „Dołącz”. */
    public static function startPhotos(): array
    {
        $ids = [];
        $added = 0;
        foreach (glob(self::photosDir() . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $file) {
            $name = basename($file);
            $base = pathinfo($name, PATHINFO_FILENAME);
            if (str_starts_with($base, 'logo')) {
                continue;
            }
            $exists = Db::val('SELECT id FROM media WHERE original_name = ?', [$name]);
            if ($exists) {
                $ids[$base] = (int) $exists;
                continue;
            }
            $out = Media::process($file, $name, 'strona/zdjecia');
            $ids[$base] = Db::insert('media', [...$out, 'original_name' => $name, 'folder' => 'makieta']);
            $added++;
        }
        $lines = ["Zdjęcia: dodano $added, w bibliotece z makiety jest " . count($ids) . '.'];
        $home = Db::one("SELECT * FROM pages WHERE slug = 'home'");
        $c = json_decode((string) ($home['content'] ?? '{}'), true) ?: [];
        if (empty($c['slider'])) {
            $c['slider'] = array_values(array_filter(array_map(fn ($s) => $ids[$s] ?? null, self::SLIDER)));
            $c['join_image'] = $ids['chor-grupa'] ?? null;
            $c['live_image'] = $ids['dron-tlum-zielony'] ?? null;
            Db::update('pages', ['content' => json_encode($c, JSON_UNESCAPED_UNICODE)], 'id = ?', [$home['id']]);
            $lines[] = 'Slider strony głównej: ' . count($c['slider']) . ' zdjęć.';
        }
        $join = Db::one("SELECT * FROM pages WHERE slug = 'dolacz'");
        $jc = json_decode((string) ($join['content'] ?? '{}'), true) ?: [];
        if (empty($jc['choir_image'])) {
            $jc = [...$jc, 'choir_image' => $ids['chorzystki'] ?? null, 'orchestra_image' => $ids['basista'] ?? null, 'volunteer_image' => $ids['zdjecie-grupowe'] ?? null, 'hero' => $ids['chor-na-scenie'] ?? null];
            Db::update('pages', ['content' => json_encode($jc, JSON_UNESCAPED_UNICODE)], 'id = ?', [$join['id']]);
            $lines[] = 'Strona „Dołącz”: zdjęcia kafelków ustawione.';
        }
        return $lines;
    }

    /** Dorabia wersje 4K zdjęć wgranych wcześniej (z oryginałów), partiami. */
    public static function makeXl(int $limit = 20): array
    {
        $done = 0;
        foreach (Db::all('SELECT * FROM media WHERE xl = 0 ORDER BY id') as $m) {
            if ($done >= $limit) {
                break;
            }
            try {
                if (Media::makeXl($m)) {
                    $done++;
                }
            } catch (\Throwable $e) {
                error_log('[4K] ' . $m['file'] . ': ' . $e->getMessage());
            }
        }
        $left = Media::xlPending();
        return ["Zrobiono wersję 4K dla $done zdjęć." . ($left ? " Zostało $left, kliknij ponownie." : ' Wszystkie zdjęcia z oryginałem mają już wersję 4K.')];
    }

    /** Ile zdjęć leży jeszcze luzem w uploads/media (sprzed podziału na katalogi). */
    public static function looseMedia(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM media WHERE file NOT LIKE '%/%'");
    }

    /**
     * Przenosi zdjęcia leżące luzem do katalogów według tego, gdzie są użyte:
     * galeria/nazwa, wydarzenia/rok, aktualnosci/rok, ludzie, sklep, strona/nazwa, biblioteka/rok.
     * Stare adresy dalej działają (przekierowanie w App).
     */
    public static function tidyMedia(int $limit = 300): array
    {
        $loose = Db::all("SELECT * FROM media WHERE file NOT LIKE '%/%' ORDER BY id LIMIT " . max(1, $limit));
        if (!$loose) {
            return ['Wszystkie zdjęcia są już w katalogach.'];
        }
        $dirs = [];
        $put = function (int $id, string $dir) use (&$dirs): void {
            if ($id && !isset($dirs[$id])) {
                $dirs[$id] = $dir;
            }
        };
        foreach (Db::all('SELECT gi.media_id, g.slug, g.id FROM gallery_items gi JOIN galleries g ON g.id = gi.gallery_id ORDER BY gi.id') as $r) {
            $put((int) $r['media_id'], Media::dirFor('galeria', '', (string) ($r['slug'] ?: 'galeria-' . $r['id'])));
        }
        foreach (Db::all('SELECT media_id, thumb_id, starts_at FROM events') as $r) {
            foreach ([$r['media_id'], $r['thumb_id']] as $mid) {
                $put((int) $mid, Media::dirFor('wydarzenia', (string) $r['starts_at']));
            }
        }
        foreach (Db::all('SELECT media_id, thumb_id, published_at FROM posts') as $r) {
            foreach ([$r['media_id'], $r['thumb_id']] as $mid) {
                $put((int) $mid, Media::dirFor('aktualnosci', (string) $r['published_at']));
            }
        }
        foreach (Db::all('SELECT media_id FROM people') as $r) {
            $put((int) $r['media_id'], 'ludzie');
        }
        foreach (Db::all('SELECT media_id FROM products') as $r) {
            $put((int) $r['media_id'], 'sklep');
        }
        foreach (Db::all('SELECT media_id FROM donors') as $r) {
            $put((int) $r['media_id'], 'darczyncy');
        }
        foreach (Db::all('SELECT slug, content FROM pages') as $r) {
            $walk = function ($v, string $k) use (&$walk, $put, $r): void {
                if (is_array($v)) {
                    foreach ($v as $kk => $vv) {
                        $walk($vv, is_string($kk) ? $kk : $k);
                    }
                } elseif (is_int($v) || (is_string($v) && ctype_digit($v))) {
                    if (preg_match('/image|hero|slider|photo|media|cover|logo/i', $k)) {
                        $put((int) $v, Media::dirFor('strona', '', (string) $r['slug']));
                    }
                }
            };
            $walk(json_decode((string) $r['content'], true) ?: [], '');
        }
        $moved = 0;
        foreach ($loose as $m) {
            $dir = $dirs[(int) $m['id']] ?? ($m['folder'] === 'makieta' ? 'strona/zdjecia' : Media::dirFor('biblioteka', (string) $m['created_at']));
            if (Media::move($m, $dir)) {
                $moved++;
            }
        }
        $left = self::looseMedia();
        return ["Przeniesiono do katalogów $moved zdjęć." . ($left ? " Zostało jeszcze $left, kliknij ponownie." : ' Wszystkie zdjęcia są już w katalogach.')];
    }

    /** Pobiera do biblioteki zdjęcia wpisów i produktów, które jeszcze są linkami do starej strony. */
    public static function downloadImages(int $limit = 25): array
    {
        $rows = [
            ...array_map(fn ($r) => ['posts', ...$r], Db::all("SELECT id, image_url, published_at FROM posts WHERE media_id IS NULL AND image_url LIKE 'http%' ORDER BY published_at DESC LIMIT $limit")),
        ];
        if (count($rows) < $limit) {
            $rest = $limit - count($rows);
            $rows = [...$rows, ...array_map(fn ($r) => ['products', ...$r], Db::all("SELECT id, image_url FROM products WHERE media_id IS NULL AND image_url LIKE 'http%' ORDER BY sort LIMIT $rest"))];
        }
        if (count($rows) < $limit) {
            $rest = $limit - count($rows);
            $rows = [...$rows, ...array_map(fn ($r) => ['donors', ...$r], Db::all("SELECT id, logo_url AS image_url FROM donors WHERE media_id IS NULL AND logo_url LIKE 'http%' ORDER BY sort LIMIT $rest"))];
        }
        $ok = 0;
        $fail = [];
        foreach ($rows as $r) {
            [$table, $id, $url] = [$r[0], $r['id'], $r['image_url']];
            $tmp = tempnam(sys_get_temp_dir(), 'jsjd');
            $data = self::fetch($url);
            if ($data === null || !file_put_contents($tmp, $data)) {
                $fail[] = $url;
                @unlink($tmp);
                continue;
            }
            try {
                $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
                $out = Media::process($tmp, $name, match ($table) { 'posts' => Media::dirFor('aktualnosci', (string) ($r['published_at'] ?? '')), 'donors' => 'darczyncy', default => 'sklep' });
                $mid = Db::insert('media', [...$out, 'original_name' => mb_substr($name, 0, 250), 'folder' => 'import']);
                Db::update($table, ['media_id' => $mid, $table === 'donors' ? 'logo_url' : 'image_url' => null], 'id = ?', [$id]);
                $ok++;
            } catch (\Throwable $e) {
                $fail[] = $url;
            } finally {
                @unlink($tmp);
            }
        }
        $lines = ["Przeniesiono $ok zdjęć do biblioteki."];
        if ($fail) {
            $lines[] = 'Nie udało się pobrać ' . count($fail) . ' (zostają linki do starej strony): ' . implode(', ', array_slice($fail, 0, 5)) . (count($fail) > 5 ? '…' : '');
        }
        return $lines;
    }

    private static function fetch(string $url): ?string
    {
        if (!preg_match('#^https?://#', $url)) {
            return null;
        }
        // Polskie litery w adresie (także zapisane jako litera + znak łączący) muszą iść zakodowane.
        $url = preg_replace_callback('/[^\x21-\x7E]/', fn ($m) => rawurlencode($m[0]), $url) ?? $url;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'JSJD-import/1.0', CURLOPT_MAXFILESIZE => 40 * 1024 * 1024]);
            $data = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($data !== false && $code === 200) ? (string) $data : null;
        }
        $data = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 30]]));
        return $data === false ? null : $data;
    }
}
