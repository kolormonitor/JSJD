const express = require('express');
const crypto = require('crypto');
const bcrypt = require('bcryptjs');
const multer = require('multer');
const { rateLimit } = require('express-rate-limit');
const ExcelJS = require('exceljs');

const db = require('../db');
const i18n = require('../i18n');
const util = require('../util');
const settings = require('../settings');
const mail = require('../mail');
const { processImage, removeFiles, mediaUrl } = require('../media');
const { resources, STATUS, FORMS: FORM_CHOICES } = require('../resources');
const { TEMPLATES, SYSTEM_PAGES, fieldsFor, isSystem } = require('../pages');
const { FORMS, describe } = require('../forms');
const { withMedia, mediaMap } = require('../content');

const router = express.Router();
const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: 40 * 1024 * 1024, files: 50 },
  fileFilter: (req, file, cb) => cb(null, /^image\/(jpeg|png|webp|gif|tiff|heic|heif|avif)$/.test(file.mimetype)),
});

const ROLES = { admin: 'Administrator', editor: 'Edytor', forms: 'Koordynator zgłoszeń', shop: 'Sklep' };
const ROLE_DESC = {
  admin: 'Wszystkie działy, użytkownicy i ustawienia.',
  editor: 'Strony, aktualności, wydarzenia, ludzie, filmy, galerie i zdjęcia.',
  forms: 'Zgłoszenia i nabory. Widzi dane osobowe zgłoszonych.',
  shop: 'Produkty, zamówienia i wysyłka.',
};
const ORDER_STATUS = [['new', 'Nowe'], ['paid', 'Opłacone'], ['shipped', 'Wysłane'], ['done', 'Zakończone'], ['cancelled', 'Anulowane']];
const SUB_STATUS = [['new', 'Nowe'], ['accepted', 'Zaakceptowane'], ['reserve', 'Lista rezerwowa'], ['rejected', 'Odrzucone']];

// Adres w panelu -> opis działu w resources.js
const ROUTE_RES = { aktualnosci: 'posts', wydarzenia: 'events', ludzie: 'people', filmy: 'videos', galerie: 'galleries', produkty: 'products', nabory: 'recruitments' };

const NAV = [
  { key: 'pulpit', label: 'Pulpit', roles: ['admin', 'editor', 'forms', 'shop'] },
  { head: 'Treści' },
  { key: 'strony', label: 'Strony', roles: ['admin', 'editor'] },
  { key: 'aktualnosci', label: 'Aktualności', roles: ['admin', 'editor'] },
  { key: 'wydarzenia', label: 'Wydarzenia', roles: ['admin', 'editor'] },
  { key: 'ludzie', label: 'Ludzie koncertu', roles: ['admin', 'editor'] },
  { key: 'filmy', label: 'Filmy', roles: ['admin', 'editor'] },
  { key: 'galerie', label: 'Galerie zdjęć', roles: ['admin', 'editor'] },
  { key: 'media', label: 'Biblioteka zdjęć', roles: ['admin', 'editor'] },
  { head: 'Zgłoszenia i wsparcie' },
  { key: 'zgloszenia', label: 'Zgłoszenia', roles: ['admin', 'forms'], badge: 'submissions' },
  { key: 'nabory', label: 'Nabory', roles: ['admin', 'forms'] },
  { key: 'wsparcie', label: 'Wsparcie', roles: ['admin'] },
  { head: 'Sklep' },
  { key: 'zamowienia', label: 'Zamówienia', roles: ['admin', 'shop'], badge: 'orders' },
  { key: 'produkty', label: 'Produkty', roles: ['admin', 'shop'] },
  { key: 'wysylka', label: 'Wysyłka', roles: ['admin', 'shop'] },
  { head: 'Administracja' },
  { key: 'uzytkownicy', label: 'Użytkownicy i role', roles: ['admin'] },
  { key: 'ustawienia', label: 'Ustawienia strony', roles: ['admin'] },
];

// ---------------------------------------------------------------- logowanie
const loginLimiter = rateLimit({ windowMs: 15 * 60 * 1000, limit: 30, standardHeaders: true, legacyHeaders: false, message: 'Za dużo prób logowania. Spróbuj za 15 minut.' });

router.use((req, res, next) => {
  res.locals.panel = true;
  res.locals.user = req.session.user || null;
  res.locals.ROLES = ROLES;
  res.locals.LANGS = i18n.LANGS;
  res.locals.pick = i18n.pick;
  res.locals.fmt = util;
  next();
});

router.get('/logowanie', (req, res) => {
  if (req.session.user) return res.redirect('/panel');
  res.render('panel/login.njk', { title: 'Logowanie' });
});

router.post('/logowanie', loginLimiter, async (req, res) => {
  const email = String(req.body.email || '').trim().toLowerCase();
  const password = String(req.body.password || '');
  const user = await db('users').whereRaw('LOWER(email) = ?', [email]).first();
  const now = new Date();
  const fail = (msg) => res.status(401).render('panel/login.njk', { title: 'Logowanie', error: msg, email });
  if (!user || !user.active) return fail('Nieprawidłowy e-mail lub hasło.');
  if (user.locked_until && util.toDate(user.locked_until) > now) return fail('Konto jest zablokowane na 15 minut po 5 błędnych próbach.');
  const ok = await bcrypt.compare(password, user.password_hash);
  if (!ok) {
    const attempts = (user.failed_attempts || 0) + 1;
    const upd = { failed_attempts: attempts };
    if (attempts >= 5) { upd.locked_until = util.dbDate(util.inputDate(new Date(now.getTime() + 15 * 60000))); upd.failed_attempts = 0; }
    await db('users').where('id', user.id).update(upd);
    return fail('Nieprawidłowy e-mail lub hasło.');
  }
  await db('users').where('id', user.id).update({ failed_attempts: 0, locked_until: null, last_login: util.nowDb() });
  req.session.regenerate((err) => {
    if (err) throw err;
    req.session.user = { id: user.id, name: user.name, email: user.email, role: user.role };
    if (req.body.remember) req.session.cookie.maxAge = 1000 * 60 * 60 * 24 * 30;
    else req.session.cookie.maxAge = 1000 * 60 * 60 * 12;
    req.session.save(() => res.redirect(req.session.returnTo || '/panel'));
  });
});

router.post('/wyloguj', (req, res) => {
  req.session.destroy(() => res.redirect('/panel/logowanie'));
});

router.get('/haslo', (req, res) => res.render('panel/reset.njk', { title: 'Nie pamiętam hasła', step: 'ask' }));
router.post('/haslo', loginLimiter, async (req, res) => {
  const email = String(req.body.email || '').trim().toLowerCase();
  const user = await db('users').whereRaw('LOWER(email) = ?', [email]).where('active', true).first();
  if (user) {
    const token = crypto.randomBytes(24).toString('hex');
    await db('users').where('id', user.id).update({ reset_token: token, reset_expires: util.dbDate(util.inputDate(new Date(Date.now() + 3600000))) });
    await mail.send({ to: user.email, subject: 'JSJD: ustawienie nowego hasła', text: `Aby ustawić nowe hasło do panelu, otwórz ten link w ciągu godziny:\n${process.env.SITE_URL || ''}/panel/haslo/${token}\n\nJeśli to nie Ty, zignoruj tę wiadomość.` });
  }
  res.render('panel/reset.njk', { title: 'Nie pamiętam hasła', step: 'sent' });
});
router.get('/haslo/:token', async (req, res) => {
  const user = await db('users').where('reset_token', req.params.token).first();
  const valid = user && util.toDate(user.reset_expires) > new Date();
  res.render('panel/reset.njk', { title: 'Nowe hasło', step: valid ? 'new' : 'invalid', token: req.params.token });
});
router.post('/haslo/:token', loginLimiter, async (req, res) => {
  const user = await db('users').where('reset_token', req.params.token).first();
  if (!user || util.toDate(user.reset_expires) <= new Date()) return res.render('panel/reset.njk', { title: 'Nowe hasło', step: 'invalid' });
  const pw = String(req.body.password || '');
  if (pw.length < 10) return res.render('panel/reset.njk', { title: 'Nowe hasło', step: 'new', token: req.params.token, error: 'Hasło musi mieć co najmniej 10 znaków.' });
  await db('users').where('id', user.id).update({ password_hash: await bcrypt.hash(pw, 12), reset_token: null, reset_expires: null, failed_attempts: 0, locked_until: null });
  res.redirect('/panel/logowanie?haslo=ok');
});

// Wszystko poniżej wymaga zalogowania.
router.use((req, res, next) => {
  if (!req.session.user) {
    if (req.method === 'GET') req.session.returnTo = req.originalUrl;
    return res.redirect('/panel/logowanie');
  }
  next();
});

function can(user, key) {
  const item = NAV.find((n) => n.key === key);
  return !!(user && item && item.roles.includes(user.role));
}

function allow(key) {
  return (req, res, next) => (can(req.session.user, key) ? next() : res.status(403).render('panel/error.njk', { title: 'Brak dostępu', message: 'Twoja rola nie ma dostępu do tego działu.' }));
}

router.use(async (req, res, next) => {
  const u = req.session.user;
  const counts = {
    submissions: can(u, 'zgloszenia') ? (await db('submissions').where('status', 'new').whereNot('form', 'newsletter').count({ n: '*' }).first()).n : 0,
    orders: can(u, 'zamowienia') ? (await db('orders').where('status', 'new').count({ n: '*' }).first()).n : 0,
  };
  res.locals.nav = NAV.filter((n) => n.head || n.roles.includes(u.role)).map((n) => ({ ...n, count: n.badge ? Number(counts[n.badge]) || 0 : 0 }))
    .filter((n, i, arr) => !n.head || (arr[i + 1] && !arr[i + 1].head));
  res.locals.section = req.path.split('/')[1] || 'pulpit';
  if (req.session.panelFlash) { res.locals.flash = req.session.panelFlash; delete req.session.panelFlash; }
  next();
});

function flash(req, msg) { req.session.panelFlash = msg; }
function log(req, what, section) {
  return db('activity').insert({ what: String(what).slice(0, 250), section, who: req.session.user.name });
}

// ------------------------------------------------------------------- pulpit
router.get('/', async (req, res) => {
  const [posts, events, subs, orders, media] = await Promise.all([
    db('posts').count({ n: '*' }).first(),
    db('events').where('starts_at', '>=', util.nowDb()).count({ n: '*' }).first(),
    db('submissions').whereNot('form', 'newsletter').count({ n: '*' }).first(),
    db('orders').whereIn('status', ['new', 'paid']).count({ n: '*' }).first(),
    db('media').count({ n: '*' }).first(),
  ]);
  const activity = await db('activity').orderBy('id', 'desc').limit(10);
  res.render('panel/dashboard.njk', {
    title: 'Pulpit',
    stats: [
      { l: 'Aktualności', v: posts.n, s: 'wpisów na stronie' },
      { l: 'Wydarzenia', v: events.n, s: 'nadchodzących' },
      { l: 'Zgłoszenia', v: subs.n, s: 'wszystkich' },
      { l: 'Zamówienia', v: orders.n, s: 'do obsłużenia' },
      { l: 'Zdjęcia', v: media.n, s: 'w bibliotece' },
    ],
    activity,
  });
});

// ------------------------------------------------- wspólne: pola formularzy
function readField(f, body, errors) {
  const raw = body[f.name];
  if (f.i18n) {
    const out = {};
    for (const l of i18n.LANGS) {
      let v = String(body[`${f.name}__${l}`] ?? '').trim();
      if (f.type === 'richtext') { v = util.cleanHtml(v); if (util.stripHtml(v) === '' && !/<(img|iframe)/.test(v)) v = ''; }
      if (v) out[l] = v;
    }
    if (f.required && !out.pl) errors[f.name] = 'Uzupełnij wersję polską.';
    return Object.keys(out).length ? JSON.stringify(out) : null;
  }
  const s = String(raw ?? '').trim();
  switch (f.type) {
    case 'number': {
      if (s === '') { if (f.required) errors[f.name] = 'Pole wymagane.'; return null; }
      const n = Number(s.replace(',', '.'));
      if (!Number.isFinite(n)) { errors[f.name] = 'Wpisz liczbę.'; return null; }
      return Math.round(n);
    }
    case 'money': {
      const n = util.parseMoney(s);
      if (n == null && (f.required || s)) errors[f.name] = 'Wpisz kwotę, np. 45 albo 45,50.';
      return n;
    }
    case 'date': return util.dbDate(s) ? util.dbDate(s).slice(0, 10) : (f.required ? ((errors[f.name] = 'Pole wymagane.'), null) : null);
    case 'datetime': {
      const d = util.dbDate(s);
      if (!d && f.required) errors[f.name] = 'Pole wymagane.';
      return d;
    }
    case 'bool': return raw === 'on' || raw === '1' || raw === 'true';
    case 'select': {
      if (!s) { if (f.required) errors[f.name] = 'Wybierz wartość.'; return null; }
      return f.options.some(([k]) => k === s) ? s : ((errors[f.name] = 'Nieprawidłowa wartość.'), null);
    }
    case 'youtube': {
      const id = util.youtubeId(s);
      if (!id) errors[f.name] = 'Wklej link do filmu z YouTube.';
      return id;
    }
    case 'image': return s && /^\d+$/.test(s) ? Number(s) : null;
    case 'images': return s.split(',').map((x) => Number(x)).filter((x) => Number.isInteger(x) && x > 0);
    case 'richtext': return util.cleanHtml(s);
    case 'email':
      if (s && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(s)) errors[f.name] = 'Nieprawidłowy adres e-mail.';
      return s || null;
    case 'url':
      if (s && !/^(https?:\/\/|\/)/i.test(s)) errors[f.name] = 'Adres musi zaczynać się od https:// lub /.';
      return s || null;
    default:
      if (!s && f.required) errors[f.name] = 'Pole wymagane.';
      return s || null;
  }
}

async function uniqueSlug(table, base, id) {
  let slug = util.slugify(base) || 'wpis';
  let n = 1;
  // eslint-disable-next-line no-await-in-loop
  while (await db(table).where('slug', slug).modify((q) => { if (id) q.whereNot('id', id); }).first()) {
    n += 1;
    slug = `${util.slugify(base)}-${n}`;
  }
  return slug;
}

/** Image fields need their media rows for previews in the form. */
async function imagePreviews(fields, values) {
  const ids = [];
  for (const f of fields) {
    if (f.type === 'image' && values[f.name]) ids.push(values[f.name]);
    if (f.type === 'images' && Array.isArray(values[f.name])) ids.push(...values[f.name]);
  }
  const map = await mediaMap(ids);
  const out = {};
  for (const [id, m] of map) out[id] = { id, url: mediaUrl(m, 'sm'), name: m.original_name || m.file };
  return out;
}

// ------------------------------------------------------------------- strony
router.get('/strony', allow('strony'), async (req, res) => {
  const pages = await db('pages').orderBy([{ column: 'sort', order: 'asc' }, { column: 'id', order: 'asc' }]);
  for (const p of pages) {
    p.system = isSystem(p.slug);
    p.langs = i18n.filledLangs(p.title);
    p.templateLabel = (TEMPLATES[p.template] || TEMPLATES.content).label;
  }
  res.render('panel/pages.njk', { title: 'Strony', pages });
});

router.get('/strony/nowa', allow('strony'), (req, res) => {
  res.render('panel/page-edit.njk', { title: 'Nowa strona', page: { template: 'content', status: 'draft' }, values: {}, fields: fieldsFor('content'), previews: {}, errors: {}, isNew: true });
});

async function pageForm(page) {
  let content = {};
  try { content = JSON.parse(page.content || '{}') || {}; } catch { content = {}; }
  const fields = fieldsFor(page.template);
  const values = { ...content, title: i18n.parseI18n(page.title), seo_title: i18n.parseI18n(page.seo_title), seo_desc: i18n.parseI18n(page.seo_desc) };
  for (const f of fields) if (f.i18n) values[f.name] = i18n.parseI18n(content[f.name]);
  return { fields, values, previews: await imagePreviews(fields, values) };
}

router.get('/strony/:id', allow('strony'), async (req, res, next) => {
  const page = await db('pages').where('id', req.params.id).first();
  if (!page) return next();
  page.system = isSystem(page.slug);
  res.render('panel/page-edit.njk', { title: i18n.pick(page.title, 'pl') || page.slug, page, ...(await pageForm(page)), errors: {} });
});

router.post(['/strony/nowa', '/strony/:id'], allow('strony'), async (req, res, next) => {
  const isNew = !req.params.id;
  const page = isNew ? { template: 'content' } : await db('pages').where('id', req.params.id).first();
  if (!page) return next();
  const errors = {};
  const title = readField({ name: 'title', i18n: true, required: true }, req.body, errors);
  const seo_title = readField({ name: 'seo_title', i18n: true }, req.body, errors);
  const seo_desc = readField({ name: 'seo_desc', i18n: true }, req.body, errors);
  const fields = fieldsFor(page.template);
  let content = {};
  try { content = JSON.parse(page.content || '{}') || {}; } catch { content = {}; }
  for (const f of fields) {
    if (!f.name) continue;
    const v = readField(f, req.body, errors);
    content[f.name] = f.i18n ? (v ? JSON.parse(v) : {}) : v;
  }
  const status = STATUS.some(([k]) => k === req.body.status) ? req.body.status : 'published';
  let { slug } = page;
  if (isNew || !isSystem(page.slug)) {
    const wanted = String(req.body.slug || '').trim() || (title ? JSON.parse(title).pl : '');
    const reserved = ['panel', 'static', 'uploads', 'vendor', 'en', 'de', 'es', 'koszyk', 'zamowienie', 'newsletter', 'akredytacje', 'health'];
    slug = await uniqueSlug('pages', reserved.includes(util.slugify(wanted)) ? `${wanted}-strona` : wanted, page.id);
  }
  if (Object.keys(errors).length) {
    const values = { ...content, title: i18n.parseI18n(title), seo_title: i18n.parseI18n(seo_title), seo_desc: i18n.parseI18n(seo_desc) };
    return res.status(422).render('panel/page-edit.njk', { title: 'Popraw błędy', page: { ...page, slug, status }, fields, values, previews: await imagePreviews(fields, values), errors, isNew });
  }
  const row = { title, seo_title, seo_desc, content: JSON.stringify(content), status, slug, updated_by: req.session.user.name, updated_at: util.nowDb() };
  let id = page.id;
  if (isNew) [id] = await db('pages').insert({ ...row, template: 'content', sort: 100 });
  else await db('pages').where('id', id).update(row);
  await log(req, `Strona „${JSON.parse(title).pl}”`, 'Strony');
  flash(req, 'Zapisano stronę.');
  res.redirect(`/panel/strony/${id}`);
});

router.post('/strony/:id/usun', allow('strony'), async (req, res) => {
  const page = await db('pages').where('id', req.params.id).first();
  if (page && !isSystem(page.slug)) {
    await db('pages').where('id', page.id).del();
    await log(req, `Usunięto stronę „${i18n.pick(page.title, 'pl')}”`, 'Strony');
    flash(req, 'Usunięto stronę.');
  }
  res.redirect('/panel/strony');
});

// ---------------------------------------------------------- biblioteka zdjęć
const MEDIA_PER_PAGE = 48;

async function mediaList(req) {
  const p = Math.max(1, Number(req.query.strona) || 1);
  const q = db('media');
  if (req.query.q) q.where((w) => w.where('original_name', 'like', `%${req.query.q}%`).orWhere('alt', 'like', `%${req.query.q}%`).orWhere('author', 'like', `%${req.query.q}%`));
  const total = Number((await q.clone().count({ n: '*' }).first()).n);
  const rows = await q.orderBy('id', 'desc').limit(MEDIA_PER_PAGE).offset((p - 1) * MEDIA_PER_PAGE);
  return { rows, p, pages: Math.max(1, Math.ceil(total / MEDIA_PER_PAGE)), total };
}

router.get('/media', allow('media'), async (req, res) => {
  const { rows, p, pages, total } = await mediaList(req);
  res.render('panel/media.njk', { title: 'Biblioteka zdjęć', items: rows.map((m) => ({ ...m, url: mediaUrl(m, 'sm') })), p, pages, total, q: req.query.q || '' });
});

router.get('/media.json', allow('media'), async (req, res) => {
  const { rows, p, pages } = await mediaList(req);
  res.json({ p, pages, items: rows.map((m) => ({ id: m.id, url: mediaUrl(m, 'sm'), name: m.original_name || m.file, width: m.width, height: m.height })) });
});

async function saveUploads(req, files, extra = {}) {
  const saved = [];
  const failed = [];
  for (const file of files || []) {
    try {
      // eslint-disable-next-line no-await-in-loop
      const out = await processImage(file.buffer, file.originalname);
      // eslint-disable-next-line no-await-in-loop
      const [id] = await db('media').insert({ ...out, original_name: file.originalname.slice(0, 250), author: extra.author || null, folder: extra.folder || null });
      saved.push({ id: typeof id === 'object' ? id.id : id, url: `/uploads/media/${out.file}-sm.webp`, name: file.originalname });
    } catch (e) {
      failed.push(file.originalname);
    }
  }
  if (saved.length) await log(req, `Wgrano ${saved.length} zdj.`, 'Biblioteka zdjęć');
  return { saved, failed };
}

router.post('/media/upload', allow('media'), upload.array('files', 50), async (req, res) => {
  if (!req.checkCsrf()) return res.status(403).json({ error: 'Sesja wygasła, odśwież stronę.' });
  const { saved, failed } = await saveUploads(req, req.files, { author: req.body.author });
  if (req.get('accept') && req.get('accept').includes('application/json')) return res.json({ saved, failed });
  flash(req, `Wgrano ${saved.length} zdjęć.${failed.length ? ` Nie udało się: ${failed.join(', ')}.` : ''}`);
  res.redirect('/panel/media');
});

router.get('/media/:id', allow('media'), async (req, res, next) => {
  const m = await db('media').where('id', req.params.id).first();
  if (!m) return next();
  // Gdzie zdjęcie jest użyte
  const used = [];
  for (const [table, label, nameCol] of [['posts', 'Aktualności', 'title'], ['events', 'Wydarzenia', 'title'], ['people', 'Ludzie', 'name'], ['products', 'Sklep', 'name']]) {
    // eslint-disable-next-line no-await-in-loop
    const rows = await db(table).where('media_id', m.id).select('id', nameCol).limit(10);
    for (const r of rows) used.push(`${label}: ${i18n.pick(r[nameCol], 'pl') || r[nameCol]}`);
  }
  const pages = await db('pages').select('slug', 'title', 'content');
  for (const p of pages) if (new RegExp(`(:|\\[|,)${m.id}(,|\\]|})`).test(p.content || '')) used.push(`Strona: ${i18n.pick(p.title, 'pl')}`);
  const galleries = await db('gallery_items').join('galleries', 'galleries.id', 'gallery_items.gallery_id').where('gallery_items.media_id', m.id).select('galleries.title');
  for (const g of galleries) used.push(`Galeria: ${i18n.pick(g.title, 'pl')}`);
  res.render('panel/media-edit.njk', { title: m.original_name || m.file, m, alt: i18n.parseI18n(m.alt), url: mediaUrl(m, 'md'), urls: { lg: mediaUrl(m, 'lg'), md: mediaUrl(m, 'md'), sm: mediaUrl(m, 'sm') }, used });
});

router.post('/media/:id', allow('media'), async (req, res) => {
  const errors = {};
  const alt = readField({ name: 'alt', i18n: true }, req.body, errors);
  await db('media').where('id', req.params.id).update({ alt, author: String(req.body.author || '').trim() || null, updated_at: util.nowDb() });
  flash(req, 'Zapisano opis zdjęcia.');
  res.redirect(`/panel/media/${req.params.id}`);
});

router.post('/media/:id/podmien', allow('media'), upload.single('file'), async (req, res, next) => {
  if (!req.checkCsrf()) return res.status(403).send('Sesja wygasła.');
  const m = await db('media').where('id', req.params.id).first();
  if (!m) return next();
  if (!req.file) { flash(req, 'Wybierz plik ze zdjęciem.'); return res.redirect(`/panel/media/${m.id}`); }
  const out = await processImage(req.file.buffer, req.file.originalname);
  await db('media').where('id', m.id).update({ ...out, original_name: req.file.originalname.slice(0, 250), version: (m.version || 1) + 1, updated_at: util.nowDb() });
  removeFiles(m.file);
  await log(req, `Podmieniono zdjęcie ${m.original_name || m.file}`, 'Biblioteka zdjęć');
  flash(req, 'Podmieniono zdjęcie wszędzie, gdzie było użyte.');
  res.redirect(`/panel/media/${m.id}`);
});

router.post('/media/:id/usun', allow('media'), async (req, res) => {
  const m = await db('media').where('id', req.params.id).first();
  if (m) {
    for (const t of ['posts', 'events', 'people', 'products']) await db(t).where('media_id', m.id).update({ media_id: null });
    await db('gallery_items').where('media_id', m.id).del();
    await db('media').where('id', m.id).del();
    removeFiles(m.file);
    await log(req, `Usunięto zdjęcie ${m.original_name || m.file}`, 'Biblioteka zdjęć');
    flash(req, 'Usunięto zdjęcie.');
  }
  res.redirect('/panel/media');
});

// ------------------------------------------------------------ galerie: zdjęcia
router.post('/galerie/:id/zdjecia', allow('galerie'), upload.array('files', 50), async (req, res, next) => {
  if (!req.checkCsrf()) return res.status(403).json({ error: 'Sesja wygasła, odśwież stronę.' });
  const g = await db('galleries').where('id', req.params.id).first();
  if (!g) return next();
  const { saved, failed } = await saveUploads(req, req.files, { author: g.author, folder: `galeria-${g.id}` });
  const max = Number((await db('gallery_items').where('gallery_id', g.id).max({ m: 'sort' }).first()).m) || 0;
  let i = max;
  for (const s of saved) { i += 1; await db('gallery_items').insert({ gallery_id: g.id, media_id: s.id, sort: i }); }
  if (req.get('accept') && req.get('accept').includes('application/json')) return res.json({ saved, failed });
  flash(req, `Dodano ${saved.length} zdjęć do galerii.`);
  res.redirect(`/panel/galerie/${g.id}`);
});

router.post('/galerie/:id/kolejnosc', allow('galerie'), async (req, res) => {
  const ids = String(req.body.order || '').split(',').map(Number).filter(Boolean);
  const keep = new Set(ids);
  const items = await db('gallery_items').where('gallery_id', req.params.id);
  for (const it of items) {
    if (!keep.has(it.id)) await db('gallery_items').where('id', it.id).del();
    else await db('gallery_items').where('id', it.id).update({ sort: ids.indexOf(it.id) });
  }
  // Dodanie zdjęć z biblioteki
  const add = String(req.body.add || '').split(',').map(Number).filter(Boolean);
  let s = ids.length;
  for (const mid of add) { s += 1; await db('gallery_items').insert({ gallery_id: req.params.id, media_id: mid, sort: s }); }
  flash(req, 'Zapisano galerię.');
  res.redirect(`/panel/galerie/${req.params.id}`);
});

// ------------------------------------------------------------------ zgłoszenia
function submissionsQuery(req) {
  const q = db('submissions').leftJoin('recruitments', 'recruitments.id', 'submissions.recruitment_id')
    .select('submissions.*', 'recruitments.name as recruitment_name');
  const { form, nabor, status, q: text } = req.query;
  if (form) q.where('submissions.form', form); else q.whereNot('submissions.form', 'newsletter');
  if (nabor) q.where('submissions.recruitment_id', nabor);
  if (status) q.where('submissions.status', status);
  if (text) q.where((w) => w.where('submissions.last_name', 'like', `%${text}%`).orWhere('submissions.first_name', 'like', `%${text}%`).orWhere('submissions.email', 'like', `%${text}%`).orWhere('submissions.data', 'like', `%${text}%`));
  const sorts = { data: 'submissions.created_at', nazwisko: 'submissions.last_name', imie: 'submissions.first_name', status: 'submissions.status', rola: 'submissions.form' };
  const col = sorts[req.query.sort] || 'submissions.created_at';
  const dir = req.query.dir === 'asc' ? 'asc' : 'desc';
  q.orderBy(col, dir).orderBy('submissions.id', 'desc');
  return q;
}

function subRow(s) {
  let data = {};
  try { data = JSON.parse(s.data || '{}'); } catch { data = {}; }
  const form = FORMS[s.form];
  const detail = form ? (form.summary || []).map((k) => (Array.isArray(data[k]) ? data[k].join(', ') : data[k])).filter(Boolean).join(' · ') : (data.email || '');
  const age = data.birth_year ? new Date().getFullYear() - Number(data.birth_year) : null;
  return { ...s, data, formLabel: form ? form.title.pl : (s.form === 'newsletter' ? 'Zapis na wiadomości' : s.form), detail, age, minor: !!data.minor, parentOk: !!data.parent_consent };
}

router.get('/zgloszenia', allow('zgloszenia'), async (req, res) => {
  const p = Math.max(1, Number(req.query.strona) || 1);
  const q = submissionsQuery(req);
  const all = await q.clone();
  const rows = all.slice((p - 1) * 50, p * 50).map(subRow);
  const recruitments = await db('recruitments').orderBy('until', 'desc');
  const newCount = all.filter((r) => r.status === 'new').length;
  res.render('panel/submissions.njk', {
    title: 'Zgłoszenia', rows, total: all.length, newCount, p, pages: Math.max(1, Math.ceil(all.length / 50)),
    recruitments, forms: [...FORM_CHOICES, ['kontakt', 'Kontakt'], ['newsletter', 'Zapisy na wiadomości']], statuses: SUB_STATUS, query: req.query,
    qs: new URLSearchParams(Object.entries(req.query).filter(([k]) => k !== 'strona' && k !== 'sort' && k !== 'dir')).toString(),
  });
});

function exportRows(rows) {
  const keys = new Set();
  for (const r of rows) for (const k of Object.keys(r.data)) keys.add(k);
  const labels = {};
  for (const f of Object.values(FORMS)) for (const fl of f.fields) if (fl.name && !labels[fl.name]) labels[fl.name] = fl.label.pl;
  const cols = [...keys].filter((k) => !['first_name', 'last_name', 'email'].includes(k));
  const header = ['Data zgłoszenia', 'Formularz', 'Nabór', 'Status', 'Nazwisko', 'Imię', 'E-mail', ...cols.map((k) => labels[k] || k)];
  const body = rows.map((r) => [
    util.fmtDate(r.created_at, 'pl', { short: true }), r.formLabel, r.recruitment_name || '', (SUB_STATUS.find(([k]) => k === r.status) || [, r.status])[1],
    r.last_name || '', r.first_name || '', r.email || '',
    ...cols.map((k) => { const v = r.data[k]; return Array.isArray(v) ? v.join(', ') : typeof v === 'boolean' ? (v ? 'tak' : 'nie') : (v ?? ''); }),
  ]);
  return { header, body };
}

router.get('/zgloszenia/eksport.xlsx', allow('zgloszenia'), async (req, res) => {
  const rows = (await submissionsQuery(req)).map(subRow);
  const { header, body } = exportRows(rows);
  const wb = new ExcelJS.Workbook();
  const ws = wb.addWorksheet('Zgłoszenia');
  ws.addRow(header).font = { bold: true };
  for (const r of body) ws.addRow(r);
  ws.columns.forEach((c) => { c.width = 18; });
  ws.views = [{ state: 'frozen', ySplit: 1 }];
  res.setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
  res.setHeader('Content-Disposition', `attachment; filename="zgloszenia-${util.nowDb().slice(0, 10)}.xlsx"`);
  await wb.xlsx.write(res);
  res.end();
});

router.get('/zgloszenia/eksport.csv', allow('zgloszenia'), async (req, res) => {
  const rows = (await submissionsQuery(req)).map(subRow);
  const { header, body } = exportRows(rows);
  const esc = (v) => `"${String(v).replace(/"/g, '""')}"`;
  res.setHeader('Content-Type', 'text/csv; charset=utf-8');
  res.setHeader('Content-Disposition', `attachment; filename="zgloszenia-${util.nowDb().slice(0, 10)}.csv"`);
  res.send(`\uFEFF${[header, ...body].map((r) => r.map(esc).join(';')).join('\r\n')}`);
});

router.get('/zgloszenia/lista', allow('zgloszenia'), async (req, res) => {
  const rows = (await submissionsQuery(req)).map(subRow).sort((a, b) => String(a.last_name).localeCompare(String(b.last_name), 'pl'));
  const groups = {};
  for (const r of rows) {
    const key = r.data.voice || r.data.instrument || (Array.isArray(r.data.areas) ? r.data.areas[0] : null) || r.formLabel;
    (groups[key] = groups[key] || []).push(r);
  }
  const recruitment = req.query.nabor ? await db('recruitments').where('id', req.query.nabor).first() : null;
  res.render('panel/attendance.njk', { title: 'Lista obecności', groups: Object.entries(groups).sort((a, b) => a[0].localeCompare(b[0], 'pl')), recruitment });
});

router.get('/zgloszenia/:id', allow('zgloszenia'), async (req, res, next) => {
  const s = await db('submissions').leftJoin('recruitments', 'recruitments.id', 'submissions.recruitment_id').select('submissions.*', 'recruitments.name as recruitment_name').where('submissions.id', req.params.id).first();
  if (!s) return next();
  const row = subRow(s);
  res.render('panel/submission.njk', { title: `${s.first_name || ''} ${s.last_name || ''}`.trim() || 'Zgłoszenie', s: row, lines: FORMS[s.form] ? describe(s.form, row.data) : Object.entries(row.data), statuses: SUB_STATUS });
});

router.post('/zgloszenia/:id', allow('zgloszenia'), async (req, res) => {
  if (SUB_STATUS.some(([k]) => k === req.body.status)) {
    await db('submissions').where('id', req.params.id).update({ status: req.body.status, updated_at: util.nowDb() });
    flash(req, 'Zmieniono status.');
  }
  res.redirect(req.body.back || `/panel/zgloszenia/${req.params.id}`);
});

router.post('/zgloszenia-zbiorczo', allow('zgloszenia'), async (req, res) => {
  const ids = [].concat(req.body.ids || []).map(Number).filter(Boolean);
  if (ids.length && req.body.action === 'usun' && req.session.user.role === 'admin') {
    await db('submissions').whereIn('id', ids).del();
    flash(req, `Usunięto ${ids.length} zgłoszeń.`);
  } else if (ids.length && SUB_STATUS.some(([k]) => k === req.body.action)) {
    await db('submissions').whereIn('id', ids).update({ status: req.body.action, updated_at: util.nowDb() });
    flash(req, `Zmieniono status ${ids.length} zgłoszeń.`);
  }
  res.redirect(req.body.back || '/panel/zgloszenia');
});

// ------------------------------------------------------------------ zamówienia
router.get('/zamowienia', allow('zamowienia'), async (req, res) => {
  const q = db('orders');
  if (req.query.status) q.where('status', req.query.status);
  if (req.query.q) q.where((w) => w.where('number', 'like', `%${req.query.q}%`).orWhere('name', 'like', `%${req.query.q}%`).orWhere('email', 'like', `%${req.query.q}%`));
  const orders = await q.orderBy('id', 'desc').limit(300);
  const items = orders.length ? await db('order_items').whereIn('order_id', orders.map((o) => o.id)) : [];
  for (const o of orders) o.items = items.filter((i) => i.order_id === o.id).map((i) => `${i.name}${i.qty > 1 ? ` ×${i.qty}` : ''}`).join(', ');
  res.render('panel/orders.njk', { title: 'Zamówienia', orders, statuses: ORDER_STATUS, query: req.query });
});

router.get('/zamowienia/:id', allow('zamowienia'), async (req, res, next) => {
  const order = await db('orders').where('id', req.params.id).first();
  if (!order) return next();
  const items = await db('order_items').where('order_id', order.id);
  res.render('panel/order.njk', { title: `Zamówienie #${order.number}`, order, items, statuses: ORDER_STATUS });
});

router.post('/zamowienia/:id', allow('zamowienia'), async (req, res, next) => {
  const order = await db('orders').where('id', req.params.id).first();
  if (!order) return next();
  const status = req.body.status;
  if (ORDER_STATUS.some(([k]) => k === status) && status !== order.status) {
    await db('orders').where('id', order.id).update({ status, updated_at: util.nowDb() });
    if (status === 'cancelled' && order.status !== 'cancelled') {
      const items = await db('order_items').where('order_id', order.id);
      for (const i of items) if (i.product_id) await db('products').where('id', i.product_id).whereNotNull('stock').increment('stock', i.qty);
    }
    if (req.body.notify && order.email) {
      const label = ORDER_STATUS.find(([k]) => k === status)[1];
      await mail.send({ to: order.email, subject: `Zamówienie #${order.number}: ${label}`, text: `Dzień dobry,\n\nstatus Twojego zamówienia #${order.number} w sklepie JSJD zmienił się na: ${label}.\n\nDziękujemy!\nFundacja Jednego Serca Jednego Ducha` });
    }
    await log(req, `Zamówienie #${order.number}: ${status}`, 'Sklep');
    flash(req, 'Zmieniono status zamówienia.');
  }
  res.redirect(`/panel/zamowienia/${order.id}`);
});

// ------------------------------------------------------ wysyłka, wsparcie, ustawienia
router.get('/wysylka', allow('wysylka'), async (req, res) => {
  res.render('panel/shipping.njk', { title: 'Wysyłka', s: await settings.all() });
});

router.post('/wysylka', allow('wysylka'), async (req, res) => {
  const names = [].concat(req.body.ship_name || []);
  const costs = [].concat(req.body.ship_cost || []);
  const ids = [].concat(req.body.ship_id || []);
  const shipping = names.map((n, i) => ({ id: ids[i] || util.slugify(n), name: String(n).trim(), cost: util.parseMoney(costs[i]) || 0 })).filter((x) => x.name);
  await settings.set({
    shipping,
    free_shipping_from: util.parseMoney(req.body.free_shipping_from) || 0,
    shop_notify_email: String(req.body.shop_notify_email || '').trim(),
    shop_open: req.body.shop_open === 'on',
  });
  flash(req, 'Zapisano ustawienia wysyłki.');
  res.redirect('/panel/wysylka');
});

router.get('/wsparcie', allow('wsparcie'), async (req, res) => {
  res.render('panel/support.njk', { title: 'Wsparcie', s: await settings.all() });
});

router.post('/wsparcie', allow('wsparcie'), async (req, res) => {
  const b = req.body;
  await settings.set({
    bank_account: String(b.bank_account || '').trim(),
    transfer_title: String(b.transfer_title || '').trim(),
    krs: String(b.krs || '').trim(),
    donation_amounts: String(b.donation_amounts || '').trim(),
    donation_goal: Number(String(b.donation_goal || '0').replace(/\s/g, '')) || 0,
    donation_collected: Number(String(b.donation_collected || '0').replace(/\s/g, '')) || 0,
    donation_show_progress: b.donation_show_progress === 'on',
  });
  flash(req, 'Zapisano ustawienia wsparcia.');
  res.redirect('/panel/wsparcie');
});

const SETTINGS_FIELDS = [
  { group: 'Koncert' },
  { name: 'concert_edition', label: 'Numer edycji (np. 25)' },
  { name: 'concert_date', label: 'Data i godzina koncertu (odliczanie na stronie głównej)', type: 'datetime' },
  { name: 'concert_place', label: 'Miejsce' },
  { name: 'live_on', label: 'Trwa transmisja na żywo (czerwony pasek na stronie)', type: 'bool' },
  { name: 'live_youtube', label: 'Transmisja: link do YouTube', type: 'youtube' },
  { group: 'Kontakt' },
  { name: 'foundation_name', label: 'Nazwa fundacji' },
  { name: 'contact_email', label: 'E-mail kontaktowy (formularz Kontakt)' },
  { name: 'choir_email', label: 'E-mail chóru i orkiestry' },
  { name: 'notify_email', label: 'E-mail do powiadomień o zgłoszeniach' },
  { name: 'contact_phone', label: 'Telefon' },
  { name: 'address', label: 'Adres', type: 'textarea' },
  { name: 'nip', label: 'NIP' },
  { name: 'organizers', label: 'Organizatorzy w stopce (każda osoba w nowej linii)', type: 'textarea' },
  { name: 'publisher', label: 'Wydawca (stopka)' },
  { group: 'Media społecznościowe' },
  { name: 'social_facebook', label: 'Facebook' },
  { name: 'social_instagram', label: 'Instagram' },
  { name: 'social_youtube', label: 'YouTube' },
  { name: 'social_spotify', label: 'Spotify' },
];

router.get('/ustawienia', allow('ustawienia'), async (req, res) => {
  res.render('panel/settings.njk', { title: 'Ustawienia strony', s: await settings.all(), fields: SETTINGS_FIELDS });
});

router.post('/ustawienia', allow('ustawienia'), async (req, res) => {
  const out = {};
  for (const f of SETTINGS_FIELDS) {
    if (!f.name) continue;
    const v = req.body[f.name];
    if (f.type === 'bool') out[f.name] = v === 'on';
    else if (f.type === 'datetime') out[f.name] = util.dbDate(v) || '';
    else if (f.type === 'youtube') out[f.name] = util.youtubeId(v) || '';
    else out[f.name] = String(v || '').trim();
  }
  await settings.set(out);
  await log(req, 'Ustawienia strony', 'Ustawienia');
  flash(req, 'Zapisano ustawienia.');
  res.redirect('/panel/ustawienia');
});

// ---------------------------------------------------------------- użytkownicy
router.get('/uzytkownicy', allow('uzytkownicy'), async (req, res) => {
  const users = await db('users').orderBy('name');
  res.render('panel/users.njk', { title: 'Użytkownicy i role', users, roleDesc: ROLE_DESC });
});

router.get('/uzytkownicy/nowy', allow('uzytkownicy'), (req, res) => res.render('panel/user-edit.njk', { title: 'Nowy użytkownik', u: { role: 'editor', active: true }, isNew: true, errors: {} }));
router.get('/uzytkownicy/:id', allow('uzytkownicy'), async (req, res, next) => {
  const u = await db('users').where('id', req.params.id).first();
  if (!u) return next();
  res.render('panel/user-edit.njk', { title: u.name, u, errors: {} });
});

router.post(['/uzytkownicy/nowy', '/uzytkownicy/:id'], allow('uzytkownicy'), async (req, res) => {
  const isNew = !req.params.id;
  const b = req.body;
  const u = { name: String(b.name || '').trim(), email: String(b.email || '').trim().toLowerCase(), role: ROLES[b.role] ? b.role : 'editor', active: b.active === 'on' };
  const errors = {};
  if (!u.name) errors.name = 'Pole wymagane.';
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(u.email)) errors.email = 'Nieprawidłowy e-mail.';
  const dupe = await db('users').whereRaw('LOWER(email) = ?', [u.email]).modify((q) => { if (!isNew) q.whereNot('id', req.params.id); }).first();
  if (dupe) errors.email = 'Taki e-mail już jest w panelu.';
  const pw = String(b.password || '');
  if ((isNew || pw) && pw.length < 10) errors.password = 'Hasło musi mieć co najmniej 10 znaków.';
  if (!isNew && Number(req.params.id) === req.session.user.id && (u.role !== 'admin' || !u.active)) errors.role = 'Nie możesz odebrać sobie roli administratora ani wyłączyć swojego konta.';
  if (Object.keys(errors).length) return res.status(422).render('panel/user-edit.njk', { title: 'Popraw błędy', u: { ...u, id: req.params.id }, isNew, errors });
  if (pw) u.password_hash = await bcrypt.hash(pw, 12);
  if (isNew) await db('users').insert(u);
  else await db('users').where('id', req.params.id).update({ ...u, updated_at: util.nowDb() });
  await log(req, `Konto: ${u.name}`, 'Użytkownicy');
  flash(req, 'Zapisano konto.');
  res.redirect('/panel/uzytkownicy');
});

router.get('/konto', (req, res) => res.render('panel/account.njk', { title: 'Moje konto' }));
router.post('/konto', async (req, res) => {
  const user = await db('users').where('id', req.session.user.id).first();
  const ok = await bcrypt.compare(String(req.body.current || ''), user.password_hash);
  const pw = String(req.body.password || '');
  if (!ok) return res.status(422).render('panel/account.njk', { title: 'Moje konto', error: 'Obecne hasło jest nieprawidłowe.' });
  if (pw.length < 10) return res.status(422).render('panel/account.njk', { title: 'Moje konto', error: 'Nowe hasło musi mieć co najmniej 10 znaków.' });
  await db('users').where('id', user.id).update({ password_hash: await bcrypt.hash(pw, 12) });
  flash(req, 'Zmieniono hasło.');
  res.redirect('/panel/konto');
});

// ------------------------------------------- działy z listą i formularzem (wspólne)
function resource(req) {
  const key = ROUTE_RES[req.params.res];
  return key ? { key, route: req.params.res, ...resources[key] } : null;
}

const PER_PAGE = 30;

function displayValue(r, row, col) {
  const f = r.fields.find((x) => x.name === col) || {};
  const v = row[col];
  if (f.i18n) return i18n.pick(v, 'pl');
  if (f.type === 'select') return (f.options.find(([k]) => k === v) || [, v || '—'])[1];
  if (f.type === 'money') return util.money(v);
  if (f.type === 'bool') return v ? 'Tak' : 'Nie';
  if (f.type === 'datetime') return util.fmtDate(v, 'pl', { short: true }) + (util.fmtTime(v) && util.fmtTime(v) !== '00:00' ? `, ${util.fmtTime(v)}` : '');
  if (f.type === 'date') return util.fmtDate(v, 'pl', { short: true });
  if (col === 'stock' && v == null) return 'bez limitu';
  return v == null || v === '' ? '—' : String(v);
}

router.get('/:res', async (req, res, next) => {
  const r = resource(req);
  if (!r) return next();
  if (!can(req.session.user, r.route)) return allow(r.route)(req, res, next);
  const p = Math.max(1, Number(req.query.strona) || 1);
  const q = db(r.table);
  if (req.query.q && r.search) q.where((w) => { for (const c of r.search) w.orWhere(c, 'like', `%${req.query.q}%`); });
  for (const f of r.filters || []) if (req.query[f.name]) q.where(f.name, req.query[f.name]);
  const total = Number((await q.clone().count({ n: '*' }).first()).n);
  const sortCol = r.list.some(([c]) => c === req.query.sort) ? req.query.sort : null;
  if (sortCol) q.orderBy(sortCol, req.query.dir === 'asc' ? 'asc' : 'desc');
  for (const [c, d] of r.order) q.orderBy(c, d);
  const rows = await q.limit(PER_PAGE).offset((p - 1) * PER_PAGE);
  if (r.fields.some((f) => f.name === 'media_id')) await withMedia(rows);
  res.render('panel/list.njk', {
    title: r.title, r, p, pages: Math.max(1, Math.ceil(total / PER_PAGE)), total, query: req.query,
    rows: rows.map((row) => ({ id: row.id, thumb: row.media ? mediaUrl(row.media, 'sm') : (row.image_url || (row.youtube_id ? `https://i.ytimg.com/vi/${row.youtube_id}/default.jpg` : '')), langs: i18n.filledLangs(row[r.list[0][0]]), cells: r.list.map(([c]) => displayValue(r, row, c)), status: row.status })),
    qs: new URLSearchParams(Object.entries(req.query).filter(([k]) => k !== 'strona' && k !== 'sort' && k !== 'dir')).toString(),
    hasThumbs: r.fields.some((f) => f.type === 'image' || f.type === 'youtube'),
  });
});

function rowValues(r, row) {
  const values = {};
  for (const f of r.fields) values[f.name] = f.i18n ? i18n.parseI18n(row[f.name]) : row[f.name];
  return values;
}

async function galleryItems(id) {
  const items = await db('gallery_items').where('gallery_id', id).orderBy('sort');
  await withMedia(items);
  return items.filter((i) => i.media).map((i) => ({ id: i.id, url: mediaUrl(i.media, 'sm'), name: i.media.original_name }));
}

router.get('/:res/nowy', async (req, res, next) => {
  const r = resource(req);
  if (!r) return next();
  if (!can(req.session.user, r.route)) return allow(r.route)(req, res, next);
  const defaults = {};
  for (const f of r.fields) {
    if (f.name === 'status') defaults.status = 'published';
    if (f.type === 'bool' && ['active', 'open'].includes(f.name)) defaults[f.name] = true;
    if (f.i18n) defaults[f.name] = {};
  }
  if (r.key === 'posts') defaults.published_at = util.nowDb();
  res.render('panel/form.njk', { title: `Nowy ${r.single}`.replace('Nowy osobę', 'Nowa osoba').replace('Nowy galerię', 'Nowa galeria'), r, row: {}, values: defaults, previews: {}, errors: {}, isNew: true });
});

router.get('/:res/:id', async (req, res, next) => {
  const r = resource(req);
  if (!r || !/^\d+$/.test(req.params.id)) return next();
  if (!can(req.session.user, r.route)) return allow(r.route)(req, res, next);
  const row = await db(r.table).where('id', req.params.id).first();
  if (!row) return next();
  const values = rowValues(r, row);
  res.render('panel/form.njk', {
    title: i18n.pick(row[r.fields[0].name], 'pl') || row[r.fields[0].name] || r.title, r, row, values,
    previews: await imagePreviews(r.fields, values), errors: {},
    gallery: r.gallery ? await galleryItems(row.id) : null,
  });
});

router.post(['/:res/nowy', '/:res/:id'], async (req, res, next) => {
  const r = resource(req);
  if (!r || (req.params.id && !/^\d+$/.test(req.params.id))) return next();
  if (!can(req.session.user, r.route)) return allow(r.route)(req, res, next);
  const isNew = !req.params.id;
  const existing = isNew ? null : await db(r.table).where('id', req.params.id).first();
  if (!isNew && !existing) return next();
  const errors = {};
  const data = {};
  for (const f of r.fields) {
    if (f.type === 'slug') continue;
    data[f.name] = readField(f, req.body, errors);
  }
  for (const f of r.fields.filter((x) => x.type === 'slug')) {
    const fromVal = data[f.from] ? (i18n.parseI18n(data[f.from]).pl || '') : '';
    const wanted = String(req.body[f.name] || '').trim() || fromVal;
    data[f.name] = wanted ? await uniqueSlug(r.table, wanted, existing && existing.id) : null;
    if (!data[f.name]) errors[f.name] = 'Uzupełnij adres albo tytuł.';
  }
  if (Object.keys(errors).length) {
    const values = rowValues(r, data);
    return res.status(422).render('panel/form.njk', { title: 'Popraw błędy', r, row: existing || {}, values, previews: await imagePreviews(r.fields, values), errors, isNew, gallery: r.gallery && existing ? await galleryItems(existing.id) : null });
  }
  let id = existing && existing.id;
  if (isNew) {
    [id] = await db(r.table).insert(data);
    if (typeof id === 'object') id = id.id;
  } else {
    await db(r.table).where('id', id).update({ ...data, updated_at: util.nowDb() });
  }
  const name = i18n.pick(data[r.fields[0].name], 'pl') || data[r.fields[0].name];
  await log(req, `${r.title}: ${name}`, r.title);
  flash(req, 'Zapisano.');
  res.redirect(`/panel/${r.route}/${id}`);
});

router.post('/:res/:id/usun', async (req, res, next) => {
  const r = resource(req);
  if (!r) return next();
  if (!can(req.session.user, r.route)) return allow(r.route)(req, res, next);
  const row = await db(r.table).where('id', req.params.id).first();
  if (row) {
    await db(r.table).where('id', row.id).del();
    await log(req, `Usunięto: ${i18n.pick(row[r.fields[0].name], 'pl') || row[r.fields[0].name]}`, r.title);
    flash(req, 'Usunięto.');
  }
  res.redirect(`/panel/${r.route}`);
});

router.use((req, res) => res.status(404).render('panel/error.njk', { title: 'Nie znaleziono', message: 'Nie ma takiej strony w panelu.' }));

module.exports = router;
module.exports.NAV = NAV;
module.exports.ROLES = ROLES;
