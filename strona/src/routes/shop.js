const express = require('express');
const crypto = require('crypto');
const { rateLimit } = require('express-rate-limit');
const db = require('../db');
const { pick } = require('../i18n');
const { getPage, field, withMedia } = require('../content');
const { PRODUCT_CATEGORIES } = require('../resources');
const mail = require('../mail');
const util = require('../util');

const router = express.Router();
const orderLimiter = rateLimit({ windowMs: 10 * 60 * 1000, limit: 15, standardHeaders: true, legacyHeaders: false });

function cart(req) {
  if (!Array.isArray(req.session.cart)) req.session.cart = [];
  return req.session.cart;
}

/** Cart lines with products, prices and totals. Drops products that are no longer sold. */
async function cartView(req, settings) {
  const lines = cart(req);
  const ids = lines.map((l) => l.id);
  const products = ids.length ? await db('products').whereIn('id', ids).where('active', true) : [];
  await withMedia(products);
  const items = [];
  for (const l of lines) {
    const p = products.find((x) => x.id === l.id);
    if (!p) continue;
    const qty = Math.max(1, Math.min(l.qty, p.stock == null ? 99 : p.stock));
    if (qty < 1 || (p.stock != null && p.stock <= 0)) continue;
    items.push({ product: p, qty, sum: p.price * qty });
  }
  req.session.cart = items.map((i) => ({ id: i.product.id, qty: i.qty }));
  const itemsTotal = items.reduce((s, i) => s + i.sum, 0);
  const shippingOptions = Array.isArray(settings.shipping) ? settings.shipping : [];
  return { items, itemsTotal, shippingOptions };
}

function shippingCost(option, itemsTotal, settings) {
  if (!option) return 0;
  const free = Number(settings.free_shipping_from) || 0;
  if (free && itemsTotal >= free) return 0;
  return Number(option.cost) || 0;
}

router.get('/sklep', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('sklep');
  const cat = PRODUCT_CATEGORIES.some(([k]) => k === req.query.kategoria) ? req.query.kategoria : null;
  const q = db('products').where('active', true);
  if (cat) q.where('category', cat);
  const products = await q.orderBy([{ column: 'sort', order: 'asc' }, { column: 'year', order: 'desc' }, { column: 'id', order: 'desc' }]);
  await withMedia(products);
  res.render('site/shop.njk', { page, products, cat, categories: PRODUCT_CATEGORIES, f: (n) => field(page, n, lang), title: pick(page && page.title, lang) || 'Sklep' });
});

router.get('/sklep/:slug', async (req, res, next) => {
  const p = await db('products').where({ slug: req.params.slug, active: true }).first();
  if (!p) return next();
  await withMedia([p]);
  const related = p.year ? await db('products').where({ year: p.year, active: true }).whereNot('id', p.id).limit(4) : [];
  await withMedia(related);
  res.render('site/product.njk', { p, related, title: pick(p.name, req.lang), description: util.stripHtml(pick(p.description, req.lang)).slice(0, 160) });
});

router.post('/koszyk/dodaj', async (req, res) => {
  const id = Number(req.body.id);
  const qty = Math.max(1, Math.min(99, Number(req.body.qty) || 1));
  const p = await db('products').where({ id, active: true }).first();
  if (p && (p.stock == null || p.stock > 0)) {
    const c = cart(req);
    const line = c.find((l) => l.id === id);
    if (line) line.qty += qty; else c.push({ id, qty });
    req.session.flash = res.locals.t('cart.added', { name: pick(p.name, req.lang) });
  }
  res.redirect(res.locals.url('/koszyk'));
});

router.get('/koszyk', async (req, res) => {
  const view = await cartView(req, res.locals.settings);
  res.render('site/cart.njk', { ...view, title: res.locals.t('cart.title') });
});

router.post('/koszyk', async (req, res) => {
  const c = cart(req);
  for (const l of c) {
    const v = req.body[`qty_${l.id}`];
    if (v !== undefined) l.qty = Math.max(0, Math.min(99, Number(v) || 0));
  }
  if (req.body.remove) {
    const rid = Number(req.body.remove);
    req.session.cart = c.filter((l) => l.id !== rid);
  } else {
    req.session.cart = c.filter((l) => l.qty > 0);
  }
  res.redirect(res.locals.url('/koszyk'));
});

router.get('/zamowienie', async (req, res) => {
  const view = await cartView(req, res.locals.settings);
  if (!view.items.length) return res.redirect(res.locals.url('/koszyk'));
  res.render('site/checkout.njk', { ...view, values: { country: 'Polska', shipping: view.shippingOptions[0] && view.shippingOptions[0].id }, errors: {}, title: res.locals.t('checkout.title') });
});

router.post('/zamowienie', orderLimiter, async (req, res) => {
  const s = res.locals.settings;
  const view = await cartView(req, s);
  if (!view.items.length) return res.redirect(res.locals.url('/koszyk'));
  const b = req.body;
  const v = {};
  for (const k of ['name', 'email', 'phone', 'street', 'zip', 'city', 'country', 'shipping', 'notes']) v[k] = String(b[k] || '').trim().slice(0, k === 'notes' ? 2000 : 190);
  const errors = {};
  const option = view.shippingOptions.find((o) => o.id === v.shipping);
  const needsAddress = option && option.id !== 'odbior';
  const req1 = res.locals.t('form.required');
  for (const k of ['name', 'email', 'phone']) if (!v[k]) errors[k] = req1;
  if (needsAddress) for (const k of ['street', 'zip', 'city']) if (!v[k]) errors[k] = req1;
  if (v.email && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.email)) errors.email = res.locals.t('form.invalid');
  if (!option) errors.shipping = req1;
  if (!b.terms) errors.terms = req1;
  if (Object.keys(errors).length) {
    return res.status(422).render('site/checkout.njk', { ...view, values: { ...v, terms: b.terms }, errors, title: res.locals.t('checkout.title') });
  }
  const ship = shippingCost(option, view.itemsTotal, s);
  const token = crypto.randomBytes(16).toString('hex');
  const order = {
    number: `T${token.slice(0, 10)}`, token, status: 'new',
    name: v.name, email: v.email, phone: v.phone, street: v.street, zip: v.zip, city: v.city, country: v.country || 'Polska',
    shipping: option.name, shipping_cost: ship, items_total: view.itemsTotal, total: view.itemsTotal + ship,
    payment: 'przelew', notes: v.notes, lang: req.lang,
  };
  let orderId;
  await db.transaction(async (trx) => {
    [orderId] = await trx('orders').insert(order);
    if (typeof orderId === 'object') orderId = orderId.id;
    order.number = String(1000 + Number(orderId));
    await trx('orders').where('id', orderId).update({ number: order.number });
    for (const i of view.items) {
      await trx('order_items').insert({ order_id: orderId, product_id: i.product.id, name: pick(i.product.name, 'pl'), price: i.product.price, qty: i.qty });
      if (i.product.stock != null) await trx('products').where('id', i.product.id).decrement('stock', i.qty);
    }
    await trx('activity').insert({ what: `Zamówienie #${order.number} · ${view.items.map((i) => pick(i.product.name, 'pl')).join(', ').slice(0, 150)}`, section: 'Sklep', who: 'klient' });
  });
  req.session.cart = [];

  const lines = view.items.map((i) => `${pick(i.product.name, 'pl')} × ${i.qty} = ${util.money(i.sum)}`).join('\n');
  const summary = `${lines}\n${res.locals.t('checkout.shipping')}: ${option.name} ${util.money(ship)}\n${res.locals.t('cart.total')}: ${util.money(order.total)}`;
  mail.send({
    to: s.shop_notify_email || s.notify_email,
    replyTo: v.email,
    subject: `[JSJD sklep] Zamówienie #${order.number} · ${util.money(order.total)}`,
    text: `${summary}\n\n${v.name}\n${v.email} · ${v.phone}\n${v.street} ${v.zip} ${v.city}\n${v.notes}\n\nPanel: ${process.env.SITE_URL || ''}/panel/zamowienia/${orderId}`,
  });
  mail.send({
    to: v.email,
    subject: res.locals.t('checkout.mailSubject', { number: order.number }),
    text: `${res.locals.t('checkout.mailBody', { number: order.number })}\n\n${summary}\n\n${res.locals.t('checkout.transfer')}\n${s.bank_account}\n${res.locals.t('checkout.transferTitle')}: ${res.locals.t('checkout.order')} ${order.number}\n\n${s.foundation_name}`,
  });
  res.redirect(`${res.locals.url(`/zamowienie/${order.number}`)}?t=${token}`);
});

router.get('/zamowienie/:number', async (req, res, next) => {
  const order = await db('orders').where({ number: req.params.number }).first();
  if (!order || order.token !== req.query.t) return next();
  const items = await db('order_items').where('order_id', order.id);
  res.render('site/order.njk', { order, items, title: `${res.locals.t('checkout.order')} ${order.number}` });
});

module.exports = router;
