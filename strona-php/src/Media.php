<?php
declare(strict_types=1);

namespace Jsjd;

/**
 * Zdjęcia: na stronę trafiają trzy rozmiary WebP (oryginału nie zachowujemy; stare oryginały w storage/originals można usunąć w panelu)
 * (lg 2400 px, md 1200 px, sm 480 px) w public_html/uploads/media.
 * Używa Imagick, jeśli serwer go ma, a w przeciwnym razie GD.
 */
final class Media
{
    /** Rozmiary: ramka szerokość × wysokość (bez powiększania). xl = 4K: poziome do 3840 × 2160, pionowe do 2160 wysokości. */
    /** Poziome zdjęcia slidera: pełne 3840 px szerokości, bez limitu 2160 wysokości (slider ucina górę/dół na ekranie, nie w pliku). */
    public const SLIDER_XL = [3840, 3840];
    public const SIZES = ['xl' => [3840, 2160], 'lg' => [2400, 2400], 'md' => [1200, 1200], 'sm' => [480, 480]];

    public static function mediaDir(): string
    {
        return Env::get('UPLOAD_DIR', PUBLIC_DIR . '/uploads') . '/media';
    }

    public static function originalsDir(): string
    {
        return Env::get('ORIGINALS_DIR', APP_ROOT . '/storage/originals');
    }

    public static function url(?array $media, string $size = 'lg'): string
    {
        if (!$media || empty($media['file'])) {
            return '';
        }
        if ($size === 'xl' && empty($media['xl'])) {
            $size = 'lg'; // zdjęcie sprzed wersji 4K
        }
        // Wersja w adresie: po podmianie pliku przeglądarka i serwer nie pokażą starej kopii z pamięci.
        $v = (int) ($media['version'] ?? 1);
        return '/uploads/media/' . $media['file'] . '-' . $size . '.webp' . ($v > 1 ? '?v=' . $v : '');
    }

    /**
     * Podkatalog na nowe pliki: galeria/nazwa-galerii, wydarzenia/2027, aktualnosci/2027, ludzie, sklep, biblioteka/2027.
     * Pliki wgrane wcześniej zostają tam, gdzie były, i mają te same adresy.
     */
    public static function cleanDir(string $dir): string
    {
        $parts = array_values(array_filter(array_map(fn ($p) => Util::slugify($p, 60), explode('/', $dir))));
        return implode('/', array_slice($parts, 0, 3));
    }

    /** Podkatalog dla działu panelu (adres działu, np. wydarzenia) i daty z formularza. */
    public static function dirFor(string $section, string $date = '', string $slug = ''): string
    {
        $year = preg_match('/^(20\d\d)/', $date, $m) ? $m[1] : date('Y');
        return self::cleanDir(match ($section) {
            'wydarzenia' => "wydarzenia/$year",
            'aktualnosci' => "aktualnosci/$year",
            'galerie', 'galeria' => 'galeria/' . ($slug ?: 'bez-nazwy'),
            'ludzie' => 'ludzie',
            'darczyncy' => 'darczyncy',
            'produkty', 'sklep' => 'sklep',
            'strony', 'strona' => 'strona/' . ($slug ?: 'inne'),
            'filmy' => 'filmy',
            default => "biblioteka/$year",
        });
    }

    public static function slugName(?string $name): string
    {
        return Util::slugify((string) $name, 60) ?: 'zdjecie';
    }

    /**
     * Zamienia wgrany plik na rozmiary do strony.
     * @return array{file: string, width: int, height: int}
     */
    public static function process(string $path, string $originalName, string $dir = ''): array
    {
        $dir = self::cleanDir($dir);
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        $info = @getimagesize($path);
        if (!$info || empty($info[0])) {
            throw new \RuntimeException('To nie jest obraz.');
        }
        // Oryginału nie zachowujemy (Grzegorz, 29.12.2026): wystarczą rozmiary do strony.
        $d = self::mediaDir() . ($dir !== '' ? "/$dir" : '');
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
        }
        $base = ($dir !== '' ? "$dir/" : '') . self::slugName($originalName) . '-' . bin2hex(random_bytes(4));

        $sizes = self::SIZES;
        if (str_starts_with($dir, 'strona/home') && $info[0] >= $info[1]) {
            $sizes['xl'] = self::SLIDER_XL;
        }
        $dims = class_exists(\Imagick::class) ? self::withImagick($path, $base, $sizes) : self::withGd($path, $base, $info, $sizes);
        return ['file' => $base, 'width' => $dims[0], 'height' => $dims[1], 'xl' => 1];
    }

    /** Dorabia wersję 4K (xl) zdjęcia wgranego wcześniej, z zachowanego oryginału. */
    public static function makeXl(array $m): bool
    {
        $orig = (glob(self::originalsDir() . '/' . $m['file'] . '.*') ?: [])[0] ?? null;
        $info = $orig ? @getimagesize($orig) : false;
        if (!$orig || !$info) {
            return false;
        }
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        $sizes = ['xl' => self::SIZES['xl']];
        if ($info[0] >= $info[1] && in_array((int) $m['id'], self::sliderIds(), true)) {
            $sizes['xl'] = self::SLIDER_XL;
        }
        class_exists(\Imagick::class) ? self::withImagick($orig, $m['file'], $sizes) : self::withGd($orig, $m['file'], $info, $sizes);
        Db::update('media', ['xl' => 1], 'id = ?', [$m['id']]);
        return true;
    }

    /** Id zdjęć w sliderze strony głównej. */
    public static function sliderIds(): array
    {
        $c = json_decode((string) Db::val("SELECT content FROM pages WHERE slug = 'home'"), true) ?: [];
        return array_map('intval', (array) ($c['slider'] ?? []));
    }

    /** Ile zdjęć czeka na wersję 4K i ma jeszcze oryginał. */
    public static function xlPending(): int
    {
        $n = 0;
        foreach (Db::all('SELECT file FROM media WHERE xl = 0') as $m) {
            if (glob(self::originalsDir() . '/' . $m['file'] . '.*')) {
                $n++;
            }
        }
        return $n;
    }

    /** @return array{0:int,1:int} */
    private static function withImagick(string $path, string $base, array $sizes): array
    {
        $img = new \Imagick();
        $img->setOption('jpeg:size', '4800x4800');
        $img->readImage($path);
        $img = $img->coalesceImages()->getImage();
        if (method_exists($img, 'autoOrient')) {
            $img->autoOrient();
        }
        $img->setImageColorspace(\Imagick::COLORSPACE_SRGB);
        $w = $img->getImageWidth();
        $h = $img->getImageHeight();
        $origW = $w;
        $origH = $h;
        foreach ($sizes as $size => [$bw, $bh]) {
            $c = clone $img;
            if ($w > $bw || $h > $bh) {
                $c->thumbnailImage($bw, $bh, true);
            }
            $c->stripImage();
            $c->setImageFormat('webp');
            $c->setImageCompressionQuality($size === 'sm' ? 75 : 82);
            $c->writeImage(self::mediaDir() . "/$base-$size.webp");
            $c->destroy();
        }
        $img->destroy();
        return [$origW, $origH];
    }

    /** @return array{0:int,1:int} */
    private static function withGd(string $path, string $base, array $info, array $sizes): array
    {
        if (!function_exists('imagewebp')) {
            throw new \RuntimeException('Serwer nie obsługuje zapisu zdjęć WebP (brak GD z WebP).');
        }
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($path),
            IMAGETYPE_PNG => imagecreatefrompng($path),
            IMAGETYPE_GIF => imagecreatefromgif($path),
            IMAGETYPE_WEBP => imagecreatefromwebp($path),
            IMAGETYPE_BMP => imagecreatefrombmp($path),
            default => false,
        };
        if (!$src) {
            throw new \RuntimeException('Nie udało się odczytać zdjęcia. Wgraj JPG, PNG albo WebP.');
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $o = (int) ($exif['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) {
                $r = imagerotate($src, $rot, 0);
                if ($r) {
                    imagedestroy($src);
                    $src = $r;
                }
            }
        }
        $w = imagesx($src);
        $h = imagesy($src);
        imagepalettetotruecolor($src);
        imagealphablending($src, true);
        imagesavealpha($src, true);
        // Od największego do najmniejszego: każdy mniejszy rozmiar powstaje z poprzedniego (mniej pamięci).
        $cur = $src;
        foreach ($sizes as $size => [$bw, $bh]) {
            $scale = min(1, $bw / $w, $bh / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            if ($nw !== imagesx($cur)) {
                $dst = imagecreatetruecolor($nw, $nh);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $cur, 0, 0, 0, 0, $nw, $nh, imagesx($cur), imagesy($cur));
                if ($cur !== $src) {
                    imagedestroy($cur);
                } else {
                    imagedestroy($src);
                }
                $cur = $dst;
            }
            imagewebp($cur, self::mediaDir() . "/$base-$size.webp", $size === 'sm' ? 75 : 82);
        }
        imagedestroy($cur);
        return [$w, $h];
    }

    public static function removeFiles(?string $base): void
    {
        if (!$base || !preg_match('#^[a-z0-9-]+(/[a-z0-9-]+){0,3}$#', $base)) {
            return;
        }
        foreach (array_keys(self::SIZES) as $size) {
            @unlink(self::mediaDir() . "/$base-$size.webp");
        }
        foreach (glob(self::originalsDir() . "/$base.*") ?: [] as $f) {
            @unlink($f);
        }
    }

    /** Stare oryginały w storage/originals: [liczba plików, bajty]. */
    public static function originalsStats(): array
    {
        $n = 0;
        $bytes = 0;
        $dir = self::originalsDir();
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile()) {
                    $n++;
                    $bytes += $f->getSize();
                }
            }
        }
        return [$n, $bytes];
    }

    /** Usuwa wszystkie stare oryginały (zdjęcia na stronie zostają). */
    public static function deleteOriginals(): int
    {
        $dir = self::originalsDir();
        if (!is_dir($dir)) {
            return 0;
        }
        $n = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if ($f->isDir()) {
                @rmdir($f->getPathname());
            } elseif (@unlink($f->getPathname())) {
                $n++;
            }
        }
        return $n;
    }

    /** Przenosi pliki zdjęcia (3 rozmiary i oryginał) do podkatalogu i zapisuje nową nazwę. */
    public static function move(array $m, string $dir): ?string
    {
        $dir = self::cleanDir($dir);
        $old = (string) $m['file'];
        if ($dir === '' || !preg_match('#^[a-z0-9-]+(/[a-z0-9-]+){0,3}$#', $old)) {
            return null;
        }
        $new = $dir . '/' . basename($old);
        if ($new === $old) {
            return null;
        }
        foreach ([self::mediaDir(), self::originalsDir()] as $d) {
            if (!is_dir("$d/$dir")) {
                mkdir("$d/$dir", 0775, true);
            }
        }
        foreach (array_keys(self::SIZES) as $size) {
            $from = self::mediaDir() . "/$old-$size.webp";
            if (is_file($from)) {
                rename($from, self::mediaDir() . "/$new-$size.webp");
            }
        }
        foreach (glob(self::originalsDir() . "/$old.*") ?: [] as $f) {
            rename($f, self::originalsDir() . "/$dir/" . basename($f));
        }
        Db::update('media', ['file' => $new], 'id = ?', [$m['id']]);
        return $new;
    }

    /**
     * Stary adres pliku sprzed porządkowania (/uploads/media/nazwa-md.webp): nowy adres albo null.
     */
    public static function movedUrl(string $path): ?string
    {
        if (!preg_match('#^/uploads/media/((?:[a-z0-9-]+/)*)([a-z0-9-]+)-(lg|md|sm)\.webp$#', $path, $x)) {
            return null;
        }
        $file = Db::val('SELECT file FROM media WHERE file LIKE ? ORDER BY id LIMIT 1', ['%/' . $x[2]]);
        return $file && $file !== $x[1] . $x[2] ? "/uploads/media/$file-{$x[3]}.webp" : null;
    }

    /** Wiersze media dla podanych id: [id => wiersz]. */
    public static function map(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (Db::all('SELECT * FROM media WHERE id IN (' . Db::in($ids) . ')', $ids) as $r) {
            $out[(int) $r['id']] = $r;
        }
        return $out;
    }

    /** Dodaje do każdego wiersza klucz z wierszem zdjęcia (domyślnie media_id → media). */
    public static function attach(array $rows, string $field = 'media_id', string $as = 'media'): array
    {
        $map = self::map(array_column($rows, $field));
        foreach ($rows as &$r) {
            $r[$as] = $map[(int) ($r[$field] ?? 0)] ?? null;
        }
        return $rows;
    }
}
