<?php
declare(strict_types=1);

namespace Jsjd\Controllers;

use Jsjd\Config;
use Jsjd\Content;
use Jsjd\Db;
use Jsjd\Env;
use Jsjd\I18n;
use Jsjd\Mail;
use Jsjd\Media;
use Jsjd\RateLimit;
use Jsjd\Settings;
use Jsjd\Tpay;
use Jsjd\Util;

/** Sklep: lista, produkt, koszyk, zamówienie z płatnością przelewem. */
final class ShopController extends Controller
{
    protected function routes(): array
    {
        return [
            ['GET', '/sklep', 'shop'],
            ['GET', '/sklep/{slug}', 'product'],
            ['POST', '/koszyk/dodaj', 'add'],
            ['GET', '/koszyk', 'cart'],
            ['POST', '/koszyk', 'cartUpdate'],
            ['GET', '/zamowienie', 'checkout'],
            ['POST', '/zamowienie', 'order'],
            ['GET', '/zamowienie/{number}', 'thanks'],
        ];
    }

    private function &cartLines(): array
    {
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        return $_SESSION['cart'];
    }

    /** Pozycje koszyka z produktami, cenami i sumą. Pomija produkty wycofane ze sprzedaży. */
    private function cartView(): array
    {
        $lines = $this->cartLines();
        $ids = array_map(fn ($l) => (int) $l['id'], $lines);
        $products = $ids ? Media::attach(Db::all('SELECT * FROM products WHERE active = 1 AND id IN (' . Db::in($ids) . ')', $ids)) : [];
        $byId = array_column($products, null, 'id');
        $items = [];
        foreach ($lines as $l) {
            $p = $byId[(int) $l['id']] ?? null;
            if (!$p) {
                continue;
            }
            $max = $p['stock'] === null ? 99 : (int) $p['stock'];
            $qty = max(1, min((int) $l['qty'], $max));
            if ($p['stock'] !== null && (int) $p['stock'] <= 0) {
                continue;
            }
            $items[] = ['product' => $p, 'qty' => $qty, 'sum' => (int) $p['price'] * $qty];
        }
        $_SESSION['cart'] = array_map(fn ($i) => ['id' => (int) $i['product']['id'], 'qty' => $i['qty']], $items);
        $s = Settings::all();
        return [
            'items' => $items,
            'itemsTotal' => array_sum(array_column($items, 'sum')),
            'shippingOptions' => is_array($s['shipping'] ?? null) ? $s['shipping'] : [],
        ];
    }

    private function shippingCost(?array $option, int $itemsTotal): int
    {
        if (!$option) {
            return 0;
        }
        $free = (int) Settings::get('free_shipping_from', 0);
        return ($free && $itemsTotal >= $free) ? 0 : (int) ($option['cost'] ?? 0);
    }

    protected function shop(): bool
    {
        $page = Content::page('sklep');
        $cats = Config::list('PRODUCT_CATEGORIES');
        $cat = in_array($this->req->q('kategoria'), array_column($cats, 0), true) ? $this->req->q('kategoria') : null;
        $products = Media::attach(Db::all('SELECT * FROM products WHERE active = 1' . ($cat ? ' AND category = ?' : '') . ' ORDER BY sort ASC, year DESC, id DESC', $cat ? [$cat] : []));
        return $this->render('site/shop.twig', ['page' => $page, 'products' => $products, 'cat' => $cat, 'categories' => $cats, 'cart' => $this->cartView(), 'title' => I18n::pick($page['title'] ?? null, $this->req->lang) ?: 'Sklep']);
    }

    protected function product(string $slug): bool
    {
        $p = Db::one('SELECT * FROM products WHERE slug = ? AND active = 1', [$slug]);
        if (!$p) {
            return false;
        }
        [$p] = Media::attach([$p]);
        $same = $p['year'] ? Db::all("SELECT * FROM products WHERE year = ? AND active = 1 AND category <> 'budziaszek' ORDER BY FIELD(format, 'cd', 'dvd', 'pendrive'), id", [$p['year']]) : [];
        $variants = $p['category'] !== 'budziaszek' && count($same) > 1 ? $same : [];
        $related = $p['year'] ? Media::attach(Db::all("SELECT * FROM products WHERE year = ? AND active = 1 AND category <> 'budziaszek' ORDER BY FIELD(format, 'cd', 'dvd', 'pendrive') LIMIT 4", [(int) $p['year'] - 1])) : [];
        if (!$related) {
            $related = Media::attach(Db::all('SELECT * FROM products WHERE active = 1 AND id <> ? AND category = ? ORDER BY year DESC, id DESC LIMIT 4', [$p['id'], $p['category']]));
        }
        [$tracks, $desc] = self::tracks(I18n::pick($p['description'], $this->req->lang));
        return $this->render('site/product.twig', ['p' => $p, 'tracks' => $tracks, 'desc' => $desc, 'related' => $related, 'variants' => $variants, 'shipping' => $this->cartView()['shippingOptions'], 'title' => I18n::pick($p['name'], $this->req->lang), 'description' => mb_substr(Util::stripHtml(I18n::pick($p['description'], $this->req->lang)), 0, 160)]);
    }

    /** Lista utworów z opisu ze starego sklepu („1. **Tytuł** muz. …”) i reszta opisu. */
    public static function tracks(string $html): array
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br />', '<br/>', '</p>'], "\n", $html)), ENT_QUOTES, 'UTF-8');
        $parts = preg_split('/\s+(?=\d{1,2}\.\s*\*\*)/u', ' ' . $text) ?: [];
        $rest = trim((string) array_shift($parts));
        $tracks = [];
        foreach ($parts as $part) {
            if (preg_match('/^(\d{1,2})\.\s*\*\*(.+?)\*\*\s*(.*)$/su', trim($part), $x)) {
                $tracks[] = ['n' => str_pad($x[1], 2, '0', STR_PAD_LEFT), 't' => trim($x[2]), 'c' => trim(preg_replace('/\s+/u', ' ', $x[3]) ?? '')];
            }
        }
        if (count($tracks) < 3) {
            return [[], $html];
        }
        return [$tracks, $rest !== '' ? '<p>' . nl2br(htmlspecialchars($rest)) . '</p>' : ''];
    }

    protected function add(): bool
    {
        $id = (int) ($this->req->body['id'] ?? 0);
        $qty = max(1, min(99, (int) ($this->req->body['qty'] ?? 1)));
        $p = Db::one('SELECT * FROM products WHERE id = ? AND active = 1', [$id]);
        if ($p && ($p['stock'] === null || (int) $p['stock'] > 0)) {
            $c = &$this->cartLines();
            $found = false;
            foreach ($c as &$l) {
                if ((int) $l['id'] === $id) {
                    $l['qty'] += $qty;
                    $found = true;
                }
            }
            unset($l);
            if (!$found) {
                $c[] = ['id' => $id, 'qty' => $qty];
            }
            $this->flash($this->t('cart.added', ['name' => I18n::pick($p['name'], $this->req->lang)]));
        }
        return $this->redirect($this->back() ?? $this->url('/koszyk'));
    }

    protected function cart(): bool
    {
        return $this->render('site/cart.twig', [...$this->cartView(), 'title' => $this->t('cart.title')]);
    }

    protected function cartUpdate(): bool
    {
        $c = $this->cartLines();
        foreach ($c as &$l) {
            $v = $this->req->body['qty_' . $l['id']] ?? null;
            if ($v !== null) {
                $l['qty'] = max(0, min(99, (int) $v));
            }
        }
        unset($l);
        if (!empty($this->req->body['remove'])) {
            $rid = (int) $this->req->body['remove'];
            $c = array_values(array_filter($c, fn ($l) => (int) $l['id'] !== $rid));
        } else {
            $c = array_values(array_filter($c, fn ($l) => $l['qty'] > 0));
        }
        $_SESSION['cart'] = $c;
        return $this->redirect($this->back() ?? $this->url('/koszyk'));
    }

    /** Powrót na stronę sklepu po dodaniu/usunięciu (tylko ścieżki tej strony). */
    private function back(): ?string
    {
        $b = (string) ($this->req->body['back'] ?? '');
        return preg_match('#^/(?:(?:en|de|es)/)?(?:sklep|plyty)(?:/[a-z0-9-]+)?(?:\?[a-z0-9=&%-]*)?$#i', $b) ? $b : null;
    }

    protected function checkout(): bool
    {
        $view = $this->cartView();
        if (!$view['items']) {
            return $this->redirect($this->url('/koszyk'));
        }
        return $this->render('site/checkout.twig', [...$view, 'values' => ['country' => 'Polska', 'shipping' => $view['shippingOptions'][0]['id'] ?? ''], 'errors' => [], 'title' => $this->t('checkout.title')]);
    }

    protected function order(): bool
    {
        if (!RateLimit::hit('order', 15, 600)) {
            http_response_code(429);
            echo 'Za dużo zamówień z tego adresu. Spróbuj za kilka minut.';
            return true;
        }
        $s = Settings::all();
        $view = $this->cartView();
        if (!$view['items']) {
            return $this->redirect($this->url('/koszyk'));
        }
        $v = [];
        foreach (['name', 'email', 'phone', 'street', 'zip', 'city', 'country', 'shipping', 'notes'] as $k) {
            $v[$k] = $this->req->str($k, $k === 'notes' ? 2000 : 190);
        }
        $errors = [];
        $option = null;
        foreach ($view['shippingOptions'] as $o) {
            if ((string) $o['id'] === $v['shipping']) {
                $option = $o;
            }
        }
        $required = $this->t('form.required');
        foreach (['name', 'email', 'phone'] as $k) {
            if ($v[$k] === '') {
                $errors[$k] = $required;
            }
        }
        if ($option && $option['id'] !== 'odbior') {
            foreach (['street', 'zip', 'city'] as $k) {
                if ($v[$k] === '') {
                    $errors[$k] = $required;
                }
            }
        }
        if ($v['email'] !== '' && !Util::isEmail($v['email'])) {
            $errors['email'] = $this->t('form.invalid');
        }
        if (!$option) {
            $errors['shipping'] = $required;
        }
        if (empty($this->req->body['terms'])) {
            $errors['terms'] = $required;
        }
        if ($errors) {
            return $this->render('site/checkout.twig', [...$view, 'values' => [...$v, 'terms' => $this->req->body['terms'] ?? null], 'errors' => $errors, 'title' => $this->t('checkout.title')], 422);
        }
        $ship = $this->shippingCost($option, $view['itemsTotal']);
        $token = Util::randomToken(16);
        $order = [
            'number' => 'T' . substr($token, 0, 10), 'token' => $token, 'status' => 'new',
            'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone'], 'street' => $v['street'], 'zip' => $v['zip'], 'city' => $v['city'], 'country' => $v['country'] ?: 'Polska',
            'shipping' => $option['name'], 'shipping_cost' => $ship, 'items_total' => $view['itemsTotal'], 'total' => $view['itemsTotal'] + $ship,
            'payment' => Tpay::enabled() ? 'tpay' : 'przelew', 'notes' => $v['notes'], 'lang' => $this->req->lang,
        ];
        $orderId = Db::transaction(function () use (&$order, $view) {
            $id = Db::insert('orders', $order);
            $order['number'] = (string) (1000 + $id);
            Db::update('orders', ['number' => $order['number']], 'id = ?', [$id]);
            foreach ($view['items'] as $i) {
                Db::insert('order_items', ['order_id' => $id, 'product_id' => $i['product']['id'], 'name' => I18n::pick($i['product']['name'], 'pl'), 'price' => $i['product']['price'], 'qty' => $i['qty']]);
                if ($i['product']['stock'] !== null) {
                    Db::run('UPDATE products SET stock = stock - ? WHERE id = ?', [$i['qty'], $i['product']['id']]);
                }
            }
            $names = implode(', ', array_map(fn ($i) => I18n::pick($i['product']['name'], 'pl'), $view['items']));
            Db::insert('activity', ['what' => mb_substr("Zamówienie #{$order['number']} · $names", 0, 250), 'section' => 'Sklep', 'who' => 'klient']);
            return $id;
        });
        $_SESSION['cart'] = [];

        $lines = implode("\n", array_map(fn ($i) => I18n::pick($i['product']['name'], 'pl') . ' × ' . $i['qty'] . ' = ' . Util::money($i['sum']), $view['items']));
        $summary = "$lines\n" . $this->t('checkout.shipping') . ": {$option['name']} " . Util::money($ship) . "\n" . $this->t('cart.total') . ': ' . Util::money($order['total']);
        Mail::send((string) (($s['shop_notify_email'] ?? '') ?: $s['notify_email']), "[JSJD sklep] Zamówienie #{$order['number']} · " . Util::money($order['total']),
            "$summary\n\n{$v['name']}\n{$v['email']} · {$v['phone']}\n{$v['street']} {$v['zip']} {$v['city']}\n{$v['notes']}\n\nPanel: " . Env::siteUrl() . "/panel/zamowienia/$orderId", $v['email']);
        $back = $this->url('/zamowienie/' . $order['number']) . '?t=' . $token;
        if ($order['payment'] === 'tpay') {
            Mail::send($v['email'], $this->t('checkout.mailSubject', ['number' => $order['number']]),
                $this->t('checkout.mailBody', ['number' => $order['number']]) . "\n\n$summary\n\nPłatność: Tpay. Jeśli płatność się nie udała, zapłać przelewem:\n{$s['bank_account']}\n" . $this->t('checkout.transferTitle') . ': ' . $this->t('checkout.order') . " {$order['number']}\n\n{$s['foundation_name']}");
            try {
                $tr = Tpay::create((int) $order['total'], 'Zamówienie ' . $order['number'] . ' · sklep JSJD', 'O' . $orderId, $v['email'], $v['name'], Env::siteUrl() . $back, $this->req->lang);
                return $this->redirect((string) $tr['transactionPaymentUrl']);
            } catch (\Throwable $ex) {
                error_log((string) $ex);
                return $this->redirect($back . '&platnosc=blad');
            }
        }
        Mail::send($v['email'], $this->t('checkout.mailSubject', ['number' => $order['number']]),
            $this->t('checkout.mailBody', ['number' => $order['number']]) . "\n\n$summary\n\n" . $this->t('checkout.transfer') . "\n{$s['bank_account']}\n" . $this->t('checkout.transferTitle') . ': ' . $this->t('checkout.order') . " {$order['number']}\n\n{$s['foundation_name']}");
        return $this->redirect($back);
    }

    protected function thanks(string $number): bool
    {
        $order = Db::one('SELECT * FROM orders WHERE number = ?', [$number]);
        if (!$order || !hash_equals((string) $order['token'], $this->req->q('t'))) {
            return false;
        }
        $items = Db::all('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]);
        return $this->render('site/order.twig', ['order' => $order, 'items' => $items, 'payFailed' => $this->req->q('platnosc') === 'blad', 'title' => $this->t('checkout.order') . ' ' . $order['number']]);
    }
}
