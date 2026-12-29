<?php
declare(strict_types=1);

namespace Jsjd;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/** Szablony Twig (views/) z filtrami i funkcjami strony. */
final class View
{
    private static ?Environment $twig = null;
    /** Zmienne bieżącego renderowania (dostępne też w makrach). */
    public static array $vars = [];

    private static function viewsStamp(): string
    {
        $h = '';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APP_ROOT . '/views', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $h .= $f->getPathname() . ':' . $f->getSize() . ':' . $f->getMTime() . ';';
        }
        return substr(md5($h), 0, 12);
    }

    public static function twig(): Environment
    {
        if (self::$twig) {
            return self::$twig;
        }
        // Pamięć szablonów w katalogu zależnym od stanu plików widoków (rozmiar i data każdego pliku).
        // Po wgraniu nowej paczki powstaje nowy katalog, nawet gdy rozpakowane pliki mają starszą datę niż zapamiętana wersja.
        $cacheDir = APP_ROOT . '/storage/cache/twig/' . self::viewsStamp();
        $twig = new Environment(new FilesystemLoader(APP_ROOT . '/views'), [
            'cache' => Env::isProd() ? $cacheDir : false,
            'auto_reload' => true,
            'autoescape' => 'html',
            'strict_variables' => false,
        ]);
        $lang = fn (array $ctx) => $ctx['lang'] ?? self::$vars['lang'] ?? 'pl';

        $filters = [
            'pick' => fn ($v, ?string $l = null) => I18n::pick($v, $l),
            'fdate' => fn ($v, string $l = 'pl', array $o = []) => Util::fmtDate($v, $l, $o),
            'time' => fn ($v) => Util::fmtTime($v),
            'month' => fn ($v, string $l = 'pl') => Util::monthShort($v, $l),
            'day' => fn ($v) => ($t = Util::ts($v)) ? date('d', $t) : '',
            'year' => fn ($v) => ($t = Util::ts($v)) ? date('Y', $t) : '',
            'money' => fn ($v) => Util::money($v),
            'img' => fn ($m, string $size = 'lg') => Media::url(is_array($m) ? $m : null, $size),
            'strip' => fn ($v) => Util::stripHtml(is_string($v) ? $v : ''),
            'truncate_words' => fn ($v, int $n = 30) => Util::truncateWords((string) $v, $n),
            'inputDate' => fn ($v, bool $t = true) => Util::inputDate($v, $t),
            'pad' => fn ($v, int $n = 2) => str_pad((string) $v, $n, '0', STR_PAD_LEFT),
            'string' => fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v),
            'rx_replace' => fn ($v, string $pattern, string $with = '') => preg_replace($pattern, $with, (string) $v),
            'json' => fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
        ];
        foreach ($filters as $name => $fn) {
            $twig->addFilter(new TwigFilter($name, $fn));
        }
        // Teksty z makiety w wersjach językowych: {% apply mk %}…{% endapply %} albo 'tekst'|mk
        $twig->addFilter(new TwigFilter('mk', fn (array $ctx, $v) => MockupI18n::html((string) $v, $lang($ctx)), ['needs_context' => true, 'is_safe' => ['html'], 'pre_escape' => 'html']));
        $twig->addFilter(new TwigFilter('mkt', fn (array $ctx, $v) => MockupI18n::tr((string) $v, $lang($ctx)), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('t', fn (array $ctx, string $key, array $vars = []) => I18n::t($lang($ctx), $key, $vars), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('url', fn (array $ctx, string $p = '/') => I18n::url($lang($ctx), $p), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('pick', fn ($v, ?string $l = null) => I18n::pick($v, $l)));
        $twig->addFunction(new TwigFunction('money', fn ($v) => Util::money($v)));
        $twig->addFunction(new TwigFunction('mediaUrl', fn ($m, string $s = 'lg') => Media::url(is_array($m) ? $m : null, $s)));
        $twig->addFunction(new TwigFunction('csrfToken', fn () => App::csrfToken()));
        $twig->addFunction(new TwigFunction('personUrl', fn (array $ctx, array $p) => I18n::url($lang($ctx), '/ludzie/' . (int) $p['id'] . '-' . \Jsjd\Util::slugify((string) $p['name'], 60)), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('postUrl', fn (array $ctx, array $p) => !empty($p['link']) ? (str_starts_with((string) $p['link'], '/') ? I18n::url($lang($ctx), (string) $p['link']) : (string) $p['link']) : I18n::url($lang($ctx), '/aktualnosci/' . ($p['slug'] ?? '')), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('path', fn (array $e) => \Jsjd\Events::path($e)));
        $twig->addFunction(new TwigFunction('evTimes', fn (array $e) => \Jsjd\Events::times($e['times'] ?? '')));
        // Pole bieżącej strony z panelu: f('lead')
        $twig->addFunction(new TwigFunction('f', fn (array $ctx, string $name) => Content::field($ctx['page'] ?? self::$vars['page'] ?? null, $name, $lang($ctx)), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('label', fn (array $ctx, array $field) => Forms::label($field, $lang($ctx)), ['needs_context' => true]));
        $twig->addFunction(new TwigFunction('optLabel', fn (array $ctx, array $o) => $o['label'][$lang($ctx)] ?? $o['label']['pl'] ?? $o['value'], ['needs_context' => true]));
        $twig->addGlobal('LANGS', I18n::LANGS);
        $twig->addGlobal('LANG_NAMES', I18n::NAMES);
        $twig->addGlobal('currentYear', (int) date('Y'));
        self::$twig = $twig;
        return $twig;
    }

    public static function addGlobal(string $name, mixed $value): void
    {
        self::twig()->addGlobal($name, $value);
    }

    public static function render(string $template, array $vars = []): string
    {
        self::$vars = $vars + self::$vars;
        return self::twig()->render($template, $vars);
    }
}
