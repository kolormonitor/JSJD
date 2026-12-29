<?php
declare(strict_types=1);

namespace Jsjd;

/** Dostęp do plików z katalogu config/ (formularze, działy panelu, szablony stron). */
final class Config
{
    private static array $cache = [];

    public static function get(string $name): array
    {
        return self::$cache[$name] ??= require APP_ROOT . "/config/$name.php";
    }

    public static function forms(): array
    {
        return self::get('forms');
    }

    public static function resources(): array
    {
        return self::get('resources')['resources'];
    }

    public static function list(string $name): array
    {
        return self::get('resources')['lists'][$name];
    }

    public static function systemPages(): array
    {
        return self::get('pages')['SYSTEM_PAGES'];
    }

    public static function templates(): array
    {
        return self::get('pages')['TEMPLATES'];
    }

    /** Pola strony danego szablonu (wspólne + własne). */
    public static function pageFields(string $template, string $slug = ''): array
    {
        $tpls = self::templates();
        $tpl = $tpls[$template] ?? $tpls['content'];
        $fields = (($tpl['common'] ?? true) === false) ? $tpl['fields'] : [...self::get('pages')['COMMON'], ...$tpl['fields']];
        $extra = self::get('pages')['SLUG_FIELDS'][$slug] ?? [];
        return $extra ? [...$fields, ['group' => 'Zdjęcia i elementy tej strony (puste = jak w makiecie)'], ...$extra] : $fields;
    }

    public static function isSystemPage(string $slug): bool
    {
        foreach (self::systemPages() as $p) {
            if ($p['slug'] === $slug) {
                return true;
            }
        }
        return false;
    }
}
