const express = require('express');
const { rateLimit } = require('express-rate-limit');
const db = require('../db');
const { pick } = require('../i18n');
const { getPage, field, withMedia } = require('../content');
const { FORMS, validate, describe, label } = require('../forms');
const { PEOPLE_SECTIONS } = require('../resources');
const mail = require('../mail');
const util = require('../util');

const router = express.Router();
const PER_PAGE = 12;

const formLimiter = rateLimit({ windowMs: 10 * 60 * 1000, limit: 20, standardHeaders: true, legacyHeaders: false, message: 'Za dużo zgłoszeń z tego adresu. Spróbuj za kilka minut.' });

function seo(page, lang, fallbackTitle) {
  return {
    title: pick(page && page.seo_title, lang) || pick(page && page.title, lang) || fallbackTitle,
    description: pick(page && page.seo_desc, lang) || util.stripHtml(field(page, 'lead', lang)).slice(0, 160),
  };
}

function shuffle(a) {
  const arr = [...a];
  for (let i = arr.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [arr[i], arr[j]] = [arr[j], arr[i]]; }
  return arr;
}

const published = (q) => q.where('status', 'published');

// --- Strona główna ---
router.get('/', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('home');
  const now = util.nowDb();
  const [posts, events, albums, songs, partners] = await Promise.all([
    published(db('posts')).orderBy('published_at', 'desc').limit(3),
    published(db('events')).where('starts_at', '>=', now).orderBy('starts_at', 'asc').limit(4),
    db('products').where({ active: true, category: 'muzyka', format: 'cd' }).orderBy('year', 'desc').limit(2),
    published(db('videos')).where('kind', 'utwor').orderBy([{ column: 'year', order: 'desc' }, { column: 'sort', order: 'asc' }]).limit(7),
    Promise.resolve([]),
  ]);
  await withMedia(posts);
  await withMedia(events);
  await withMedia(albums);
  const slides = shuffle((page && page.m.slider) || []);
  res.render('site/home.njk', {
    page, slides, posts, events, albums, songs, partners,
    f: (n) => field(page, n, lang),
    ...seo(page, lang, 'Jednego Serca Jednego Ducha'),
    isHome: true,
  });
});

// --- Aktualności ---
router.get('/aktualnosci', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('aktualnosci');
  const p = Math.max(1, Number(req.query.strona) || 1);
  const cat = req.query.kategoria;
  const q = published(db('posts'));
  if (cat) q.where('category', cat);
  const total = (await q.clone().count({ n: '*' }).first()).n;
  const posts = await q.orderBy('published_at', 'desc').limit(PER_PAGE).offset((p - 1) * PER_PAGE);
  await withMedia(posts);
  res.render('site/news-list.njk', { page, posts, p, pages: Math.ceil(total / PER_PAGE), cat, f: (n) => field(page, n, lang), ...seo(page, lang, 'Aktualności') });
});

router.get('/aktualnosci/:slug', async (req, res, next) => {
  const post = await published(db('posts')).where('slug', req.params.slug).first();
  if (!post) return next();
  await withMedia([post]);
  const more = await published(db('posts')).whereNot('id', post.id).orderBy('published_at', 'desc').limit(3);
  await withMedia(more);
  res.render('site/news-item.njk', { post, more, title: pick(post.title, req.lang), description: util.stripHtml(pick(post.lead, req.lang)).slice(0, 160) });
});

// --- Wydarzenia ---
router.get('/wydarzenia', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('wydarzenia');
  const now = util.nowDb();
  const upcoming = await published(db('events')).where('starts_at', '>=', now).orderBy('starts_at', 'asc');
  const past = await published(db('events')).where('starts_at', '<', now).orderBy('starts_at', 'desc').limit(200);
  await withMedia(upcoming);
  const byYear = {};
  for (const e of past) { const y = util.toDate(e.starts_at).getFullYear(); (byYear[y] = byYear[y] || []).push(e); }
  res.render('site/events.njk', { page, upcoming, byYear: Object.entries(byYear).sort((a, b) => b[0] - a[0]), f: (n) => field(page, n, lang), ...seo(page, lang, 'Wydarzenia') });
});

// --- Ludzie ---
router.get('/ludzie', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('ludzie');
  const people = await published(db('people')).orderBy([{ column: 'sort', order: 'asc' }, { column: 'name', order: 'asc' }]);
  await withMedia(people);
  const sections = PEOPLE_SECTIONS.map(([key, name]) => ({ key, name, people: people.filter((x) => x.section === key) })).filter((s) => s.people.length);
  res.render('site/people.njk', { page, sections, f: (n) => field(page, n, lang), ...seo(page, lang, 'Ludzie koncertu') });
});

// --- Filmy ---
async function videosPage(req, res, slug, kind) {
  const lang = req.lang;
  const page = await getPage(slug);
  const videos = await published(db('videos')).where('kind', kind).orderBy([{ column: 'year', order: 'desc' }, { column: 'sort', order: 'asc' }]);
  res.render('site/videos.njk', { page, videos, f: (n) => field(page, n, lang), ...seo(page, lang, slug) });
}
router.get('/utwory', (req, res) => videosPage(req, res, 'utwory', 'utwor'));
router.get('/reportaze', (req, res) => videosPage(req, res, 'reportaze', 'reportaz'));
router.get('/filmy', (req, res) => res.redirect(301, res.locals.url('/utwory')));

router.get('/transmisja', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('transmisja');
  const archive = await published(db('videos')).where('kind', 'transmisja').orderBy('year', 'desc');
  res.render('site/live.njk', { page, archive, f: (n) => field(page, n, lang), ...seo(page, lang, 'Transmisja') });
});

// --- Płyty ---
router.get('/plyty', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('plyty');
  const products = await db('products').where({ active: true }).whereIn('category', ['muzyka', 'film']).orderBy('year', 'desc');
  await withMedia(products);
  const years = {};
  for (const p of products) { if (!p.year) continue; (years[p.year] = years[p.year] || []).push(p); }
  res.render('site/albums.njk', { page, years: Object.entries(years).sort((a, b) => b[0] - a[0]), f: (n) => field(page, n, lang), ...seo(page, lang, 'Płyty') });
});

// --- Galeria ---
router.get('/galeria', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('galeria');
  const galleries = await published(db('galleries')).orderBy([{ column: 'year', order: 'desc' }, { column: 'id', order: 'desc' }]);
  for (const g of galleries) {
    const first = await db('gallery_items').where('gallery_id', g.id).orderBy('sort').first();
    g.cover_media_id = first && first.media_id;
    g.count = (await db('gallery_items').where('gallery_id', g.id).count({ n: '*' }).first()).n;
  }
  await withMedia(galleries, 'cover_media_id', 'cover');
  res.render('site/galleries.njk', { page, galleries, f: (n) => field(page, n, lang), ...seo(page, lang, 'Galeria') });
});

router.get('/galeria/:slug', async (req, res, next) => {
  const g = await published(db('galleries')).where('slug', req.params.slug).first();
  if (!g) return next();
  const items = await db('gallery_items').where('gallery_id', g.id).orderBy('sort');
  await withMedia(items);
  res.render('site/gallery.njk', { g, items: items.filter((i) => i.media), title: pick(g.title, req.lang) });
});

// --- Dołącz i formularze ---
async function openRecruitments(form) {
  const today = util.nowDb().slice(0, 10);
  const rows = await db('recruitments').where({ form, open: true }).orderBy('until', 'asc');
  const out = [];
  for (const r of rows) {
    if (r.until && String(r.until).slice(0, 10) < today) continue;
    if (r.limit) {
      const n = (await db('submissions').where('recruitment_id', r.id).count({ n: '*' }).first()).n;
      if (n >= r.limit) continue;
    }
    out.push(r);
  }
  return out;
}

router.get('/dolacz', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('dolacz');
  const open = {};
  for (const k of ['chor', 'orkiestra', 'wolontariusz']) open[k] = (await openRecruitments(k)).length > 0;
  res.render('site/join.njk', { page, open, f: (n) => field(page, n, lang), ...seo(page, lang, 'Dołącz') });
});

function renderForm(res, formKey, extra = {}) {
  const lang = res.locals.lang;
  const form = FORMS[formKey];
  res.render('site/form.njk', {
    formKey, form, label: (fl) => label(fl, lang), optLabel: (o) => o.label[lang] || o.label.pl,
    values: {}, errors: {}, title: form.title[lang] || form.title.pl, startedAt: Date.now(), ...extra,
  });
}

const FORM_PATHS = { chor: '/dolacz/chor', orkiestra: '/dolacz/orkiestra', wolontariusz: '/dolacz/wolontariusz', akredytacja: '/akredytacje', kontakt: '/kontakt' };

router.get(['/dolacz/:form', '/akredytacje'], async (req, res, next) => {
  const formKey = req.params.form || 'akredytacja';
  if (!FORMS[formKey] || formKey === 'kontakt') return next();
  const recruitments = await openRecruitments(formKey);
  renderForm(res, formKey, { recruitments });
});

router.get('/kontakt', async (req, res) => {
  const page = await getPage('kontakt');
  renderForm(res, 'kontakt', { page, f: (n) => field(page, n, req.lang), ...seo(page, req.lang, 'Kontakt') });
});

async function handleForm(req, res, formKey) {
  const lang = req.lang;
  const form = FORMS[formKey];
  const recruitments = form.recruit ? await openRecruitments(formKey) : [];
  const page = formKey === 'kontakt' ? await getPage('kontakt') : null;
  const extra = { recruitments, page, f: (n) => field(page, n, lang) };
  // Pułapka na boty: ukryte pole i zbyt szybkie wysłanie.
  if (req.body.website || (Number(req.body.started_at) && Date.now() - Number(req.body.started_at) < 2500)) {
    return renderForm(res, formKey, { ...extra, sent: true });
  }
  const { data, errors } = validate(formKey, req.body, lang);
  let recruitment = null;
  if (form.recruit) {
    recruitment = recruitments.find((r) => String(r.id) === String(req.body.recruitment_id)) || (recruitments.length === 1 ? recruitments[0] : null);
    if (!recruitment) errors.recruitment_id = recruitments.length ? res.locals.t('form.pickEvent') : res.locals.t('form.closed');
  }
  if (Object.keys(errors).length) {
    return res.status(422).render('site/form.njk', {
      formKey, form, label: (fl) => label(fl, lang), optLabel: (o) => o.label[lang] || o.label.pl,
      values: req.body, errors, title: form.title[lang] || form.title.pl, startedAt: req.body.started_at, ...extra,
    });
  }
  const [id] = await db('submissions').insert({
    form: formKey, recruitment_id: recruitment ? recruitment.id : null,
    first_name: data.first_name || null, last_name: data.last_name || null, email: data.email || null,
    data: JSON.stringify(data), status: 'new', lang,
  });
  await db('activity').insert({ what: `Nowe zgłoszenie: ${data.first_name || ''} ${data.last_name || ''} (${form.title.pl})`.trim(), section: 'Zgłoszenia', who: 'formularz' });

  const lines = describe(formKey, data);
  const text = `${form.title.pl}${recruitment ? ` · ${recruitment.name}` : ''}\n\n${lines.map(([k, v]) => `${k}: ${v}`).join('\n')}`;
  const s = res.locals.settings;
  const to = (recruitment && recruitment.notify_email) || (formKey === 'kontakt' ? s.contact_email : s.notify_email);
  mail.send({ to, replyTo: data.email, subject: `[JSJD] ${form.title.pl}: ${data.first_name || ''} ${data.last_name || ''}`.trim(), text: `${text}\n\nPanel: ${process.env.SITE_URL || ''}/panel/zgloszenia/${id}` });
  if (data.email) {
    mail.send({
      to: data.email,
      subject: res.locals.t('form.mailSubject'),
      text: `${res.locals.t('form.mailHello', { name: data.first_name || '' })}\n\n${res.locals.t('form.mailBody')}\n\n${text}\n\n${s.foundation_name}\n${process.env.SITE_URL || ''}`,
    });
  }
  renderForm(res, formKey, { ...extra, sent: true });
}

router.post(['/dolacz/:form', '/akredytacje'], formLimiter, async (req, res, next) => {
  const formKey = req.params.form || 'akredytacja';
  if (!FORMS[formKey] || formKey === 'kontakt') return next();
  await handleForm(req, res, formKey);
});
router.post('/kontakt', formLimiter, (req, res) => handleForm(req, res, 'kontakt'));

router.post('/newsletter', formLimiter, async (req, res) => {
  const email = String(req.body.email || '').trim();
  if (/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email) && req.body.zgoda) {
    const exists = await db('submissions').where({ form: 'newsletter', email }).first();
    if (!exists) await db('submissions').insert({ form: 'newsletter', email, data: JSON.stringify({ email }), status: 'new', lang: req.lang });
    req.session.flash = res.locals.t('newsletter.ok');
  } else {
    req.session.flash = res.locals.t('newsletter.bad');
  }
  res.redirect(`${res.locals.url('/')}#newsletter`);
});

// --- Wesprzyj ---
router.get('/wesprzyj', async (req, res) => {
  const lang = req.lang;
  const page = await getPage('wesprzyj');
  const s = res.locals.settings;
  const goal = Number(s.donation_goal) || 0;
  const progress = goal ? Math.min(100, Math.round((Number(s.donation_collected) || 0) / goal * 100)) : 0;
  const amounts = String(s.donation_amounts || '').split(',').map((x) => x.trim()).filter(Boolean);
  res.render('site/support.njk', { page, progress, amounts, f: (n) => field(page, n, lang), ...seo(page, lang, 'Wesprzyj') });
});

// --- Zwykłe strony (np. /koncert, /teksty, /nuty i strony dodane w panelu) ---
router.get('/:slug', async (req, res, next) => {
  if (req.params.slug === 'home') return next();
  const preview = req.query.podglad && req.session.user;
  const page = await getPage(req.params.slug, { includeDraft: !!preview });
  if (!page || !page.id) return next();
  res.render('site/page.njk', { page, f: (n) => field(page, n, req.lang), ...seo(page, req.lang, req.params.slug) });
});

router.FORM_PATHS = FORM_PATHS;
module.exports = router;
