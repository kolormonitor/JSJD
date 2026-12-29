<?php
declare(strict_types=1);

namespace Jsjd;

use DOMDocument;
use DOMElement;
use DOMNode;

/** Czyszczenie HTML z edytora: zostają tylko bezpieczne znaczniki i atrybuty. */
final class Html
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'img', 'figure', 'figcaption', 'hr', 'iframe', 'span', 'sub', 'sup', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'pre', 'code'];
    private const ATTRS = [
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'iframe' => ['src', 'width', 'height', 'allow', 'allowfullscreen', 'frameborder', 'title'],
        'span' => ['class'], 'p' => ['class'], 'li' => ['class'], 'ol' => ['class'],
    ];
    private const DROP_WITH_CONTENT = ['script', 'style', 'textarea', 'option', 'noscript', 'object', 'embed', 'svg', 'math', 'template', 'head', 'title'];
    private const IFRAME_HOSTS = ['www.youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com', 'www.google.com', 'www.facebook.com', 'open.spotify.com'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="__root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('__root');
        if (!$root) {
            return '';
        }
        self::walk($root);
        $out = '';
        foreach ($root->childNodes as $c) {
            $out .= $doc->saveHTML($c);
        }
        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $c) {
            $children[] = $c;
        }
        foreach ($children as $c) {
            if ($c instanceof DOMElement) {
                $tag = strtolower($c->nodeName);
                if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                    $node->removeChild($c);
                    continue;
                }
                if (!in_array($tag, self::TAGS, true)) {
                    self::walk($c);
                    while ($c->firstChild) {
                        $node->insertBefore($c->firstChild, $c);
                    }
                    $node->removeChild($c);
                    continue;
                }
                if (!self::cleanAttrs($c, $tag)) {
                    $node->removeChild($c);
                    continue;
                }
                self::walk($c);
            } elseif ($c->nodeType === XML_COMMENT_NODE || $c->nodeType === XML_PI_NODE) {
                $node->removeChild($c);
            }
        }
    }

    /** Zwraca false, gdy element trzeba usunąć (np. iframe z obcej strony). */
    private static function cleanAttrs(DOMElement $el, string $tag): bool
    {
        $allowed = self::ATTRS[$tag] ?? [];
        $remove = [];
        foreach ($el->attributes as $a) {
            $name = strtolower($a->nodeName);
            $val = trim($a->nodeValue ?? '');
            if (!in_array($name, $allowed, true)) {
                $remove[] = $a->nodeName;
                continue;
            }
            if ($name === 'class') {
                $keep = array_filter(preg_split('/\s+/', $val) ?: [], fn ($c) => str_starts_with($c, 'ql-'));
                if ($keep) {
                    $el->setAttribute('class', implode(' ', $keep));
                } else {
                    $remove[] = $a->nodeName;
                }
            }
            if (in_array($name, ['href', 'src'], true) && !self::safeUrl($val)) {
                $remove[] = $a->nodeName;
            }
        }
        foreach ($remove as $r) {
            $el->removeAttribute($r);
        }
        if ($tag === 'iframe') {
            $host = strtolower((string) parse_url($el->getAttribute('src'), PHP_URL_HOST));
            if (!in_array($host, self::IFRAME_HOSTS, true)) {
                return false;
            }
        }
        if ($tag === 'a' && preg_match('#^https?:#i', $el->getAttribute('href'))) {
            $el->setAttribute('rel', 'noopener');
        }
        return true;
    }

    private static function safeUrl(string $url): bool
    {
        $u = preg_replace('/[\x00-\x20]+/', '', $url) ?? '';
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $u, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
        }
        return true; // adres względny, np. /aktualnosci/x albo #kotwica
    }
}
