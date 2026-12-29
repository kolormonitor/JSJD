<?php
declare(strict_types=1);

namespace Jsjd;

/** Odczyt stron z panelu (dział „Strony”) dla strony publicznej. */
final class Content
{
    /** Strona z polami treści (c) i zdjęciami (m), albo null. */
    public static function page(string $slug, bool $includeDraft = false): ?array
    {
        $page = Db::one('SELECT * FROM pages WHERE slug = ?', [$slug]);
        if (!$page) {
            foreach (Config::systemPages() as $sys) {
                if ($sys['slug'] === $slug) {
                    return ['slug' => $slug, 'template' => $sys['template'], 'title' => json_encode(['pl' => $sys['title']], JSON_UNESCAPED_UNICODE), 'c' => [], 'm' => [], 'status' => 'published'];
                }
            }
            return null;
        }
        if (!$includeDraft && $page['status'] !== 'published') {
            return null;
        }
        $c = json_decode((string) ($page['content'] ?? '{}'), true);
        $page['c'] = is_array($c) ? $c : [];
        $ids = [];
        foreach ($page['c'] as $v) {
            if (is_int($v)) {
                $ids[] = $v;
            } elseif (is_array($v) && array_is_list($v)) {
                foreach ($v as $x) {
                    if (is_int($x)) {
                        $ids[] = $x;
                    }
                }
            }
        }
        $map = Media::map($ids);
        $page['m'] = [];
        foreach ($page['c'] as $k => $v) {
            if (is_int($v)) {
                $page['m'][$k] = $map[$v] ?? null;
            } elseif (is_array($v) && array_is_list($v)) {
                $page['m'][$k] = array_values(array_filter(array_map(fn ($x) => is_int($x) ? ($map[$x] ?? null) : null, $v)));
            }
        }
        return $page;
    }

    /** Pole strony w danym języku (z zapasem po polsku). */
    public static function field(?array $page, string $name, string $lang): mixed
    {
        if (!$page || !isset($page['c'][$name])) {
            return '';
        }
        $v = $page['c'][$name];
        if (is_array($v) && !array_is_list($v)) {
            return I18n::pick($v, $lang);
        }
        if (is_array($v) && !$v) {
            return '';
        }
        return $v;
    }

    /** Jednorazowo wpisuje listę darczyńców indywidualnych ze starej strony (jednegoserca.pl/darczyncy-indywidualni). */
    private static function seedIndividuals(): void
    {
        $row = Db::one("SELECT id, content FROM pages WHERE slug = 'darczyncy'");
        if (!$row) {
            return;
        }
        $c = json_decode((string) $row['content'], true) ?: [];
        $full = str_replace("\r\n", "\n", (string) @file_get_contents(APP_ROOT . '/config/darczyncy-indywidualni.txt'));
        if (array_key_exists('individuals', $c)) {
            // Starszy panel ucinał to pole do 500 znaków przy zapisie strony Darczyńcy. Gdy zapisany tekst
            // jest tylko obciętym początkiem pełnej listy (nikt go nie zmieniał), przywracamy całość.
            $cur = trim(str_replace("\r\n", "\n", (string) $c['individuals']));
            if ($cur === '' || mb_strlen($cur) > 520 || !str_starts_with($full, $cur) || mb_strlen($cur) >= mb_strlen(trim($full))) {
                return;
            }
        }
        $c['individuals'] = $full;
        Db::run('UPDATE pages SET content = ? WHERE id = ?', [json_encode($c, JSON_UNESCAPED_UNICODE), $row['id']]);
    }

    /** Dodaje brakujące strony stałe (wywoływane po migracjach). */
    public static function seedSystemPages(): void
    {
        $sort = 0;
        foreach (Config::systemPages() as $p) {
            $sort++;
            if (!Db::val('SELECT id FROM pages WHERE slug = ?', [$p['slug']])) {
                Db::insert('pages', ['slug' => $p['slug'], 'template' => $p['template'], 'title' => json_encode(['pl' => $p['title']], JSON_UNESCAPED_UNICODE), 'content' => '{}', 'status' => 'published', 'sort' => $sort]);
            }
        }
        self::seedIndividuals();
    }
}
