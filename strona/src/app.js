const path = require('path');
const crypto = require('crypto');
const express = require('express');
const session = require('express-session');
const helmet = require('helmet');
const nunjucks = require('nunjucks');

const db = require('./db');
const i18n = require('./i18n');
const util = require('./util');
const settings = require('./settings');
const { mediaUrl, UPLOAD_DIR } = require('./media');

function createApp({ sessionStore } = {}) {
  const app = express();
  const prod = process.env.NODE_ENV === 'production';
  app.set('trust proxy', 1);
  app.disable('x-powered-by');

  // --- Szablony ---
  const env = nunjucks.configure(path.join(__dirname, '..', 'views'), { autoescape: true, express: app, noCache: !prod });
  app.set('view engine', 'njk');
  env.addFilter('pick', (v, lang) => i18n.pick(v, lang));
  env.addFilter('date', (v, lang, opts) => util.fmtDate(v, lang, opts || {}));
  env.addFilter('time', (v) => util.fmtTime(v));
  env.addFilter('month', (v, lang) => util.monthShort(v, lang));
  env.addFilter('day', (v) => { const d = util.toDate(v); return d ? String(d.getDate()).padStart(2, '0') : ''; });
  env.addFilter('year', (v) => { const d = util.toDate(v); return d ? d.getFullYear() : ''; });
  env.addFilter('money', (v) => util.money(v));
  env.addFilter('img', (m, size) => mediaUrl(m, size));
  env.addFilter('strip', (v) => util.stripHtml(v));
  env.addFilter('truncate_words', (v, n = 30) => { const w = String(v || '').split(/\s+/); return w.length > n ? `${w.slice(0, n).join(' ')}…` : w.join(' '); });
  env.addFilter('json', (v) => JSON.stringify(v ?? null));
  env.addFilter('inputDate', (v, withTime = true) => util.inputDate(v, withTime));
  env.addFilter('pad', (v, n = 2) => String(v).padStart(n, '0'));
  env.addGlobal('LANGS', i18n.LANGS);
  env.addGlobal('currentYear', new Date().getFullYear());
  env.addGlobal('LANG_NAMES', i18n.LANG_NAMES);

  // --- Bezpieczeństwo ---
  app.use(helmet({
    contentSecurityPolicy: {
      directives: {
        defaultSrc: ["'self'"],
        scriptSrc: ["'self'"],
        styleSrc: ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
        fontSrc: ["'self'", 'https://fonts.gstatic.com', 'data:'],
        imgSrc: ["'self'", 'data:', 'blob:', 'https://i.ytimg.com', 'https://jednegoserca.pl', 'https://www.jednegoserca.pl'],
        frameSrc: ['https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://www.google.com', 'https://open.spotify.com', 'https://www.facebook.com'],
        connectSrc: ["'self'"],
        formAction: ["'self'"],
        upgradeInsecureRequests: prod ? [] : null,
      },
    },
    crossOriginEmbedderPolicy: false,
  }));

  // --- Pliki statyczne ---
  app.use('/static', express.static(path.join(__dirname, '..', 'public'), { maxAge: prod ? '7d' : 0 }));
  app.use('/vendor/quill', express.static(path.join(path.dirname(require.resolve('quill/package.json')), 'dist'), { maxAge: '30d' }));
  app.use('/uploads/media', express.static(path.join(UPLOAD_DIR, 'media'), { maxAge: '30d' }));
  app.get('/favicon.ico', (req, res) => res.redirect(301, '/static/img/logo-kolo.jpg'));

  app.use(express.urlencoded({ extended: true, limit: '5mb' }));
  app.use(express.json({ limit: '1mb' }));

  // --- Sesje (w bazie danych, żeby przetrwały restart aplikacji) ---
  let store = sessionStore;
  if (!store) {
    const { ConnectSessionKnexStore } = require('connect-session-knex');
    store = new ConnectSessionKnexStore({ knex: db, tableName: 'sessions', cleanupInterval: 3600000 });
  }
  app.use(session({
    name: 'jsjd.sid',
    secret: process.env.SESSION_SECRET || 'tylko-do-testow-zmien-w-env',
    resave: false,
    saveUninitialized: false,
    store,
    cookie: { httpOnly: true, sameSite: 'lax', secure: prod && process.env.COOKIE_SECURE !== 'false', maxAge: 1000 * 60 * 60 * 24 * 14 },
  }));

  // --- Ochrona formularzy (CSRF) ---
  app.use((req, res, next) => {
    res.locals.csrfToken = () => {
      if (!req.session.csrf) req.session.csrf = crypto.randomBytes(24).toString('hex');
      return req.session.csrf;
    };
    req.checkCsrf = () => {
      const sent = (req.body && req.body._csrf) || req.get('x-csrf-token') || req.query._csrf;
      const want = req.session && req.session.csrf;
      if (!want || !sent || String(sent).length !== want.length) return false;
      return crypto.timingSafeEqual(Buffer.from(String(sent)), Buffer.from(want));
    };
    const multipart = (req.get('content-type') || '').startsWith('multipart/');
    if (req.method === 'POST' && !multipart && !req.checkCsrf()) {
      return res.status(403).send('Sesja wygasła. Wróć, odśwież stronę i spróbuj ponownie.');
    }
    next();
  });

  // --- Wspólne dane dla szablonów ---
  app.use(async (req, res, next) => {
    try {
      res.locals.settings = await settings.all();
      res.locals.money = util.money;
      res.locals.mediaUrl = mediaUrl;
      res.locals.currentPath = req.path;
      if (req.session && req.session.flash) {
        res.locals.flash = req.session.flash;
        delete req.session.flash;
      }
      next();
    } catch (e) { next(e); }
  });

  app.get('/health', (req, res) => res.json({ ok: true }));

  // Wersja testowa: SITE_PASSWORD w .env zamyka całą stronę hasłem i ukrywa ją przed Google.
  const sitePassword = process.env.SITE_PASSWORD;
  if (sitePassword) {
    app.use((req, res, next) => {
      res.set('X-Robots-Tag', 'noindex, nofollow');
      const [, b64] = String(req.get('authorization') || '').split(' ');
      const pass = b64 ? Buffer.from(b64, 'base64').toString().split(':').slice(1).join(':') : '';
      if (pass && Buffer.byteLength(pass) === Buffer.byteLength(sitePassword) && crypto.timingSafeEqual(Buffer.from(pass), Buffer.from(sitePassword))) return next();
      res.set('WWW-Authenticate', 'Basic realm="Wersja testowa JSJD"').status(401).send('Wersja testowa strony JSJD. Podaj hasło (dowolny login).');
    });
  }

  app.use('/panel', require('./routes/panel'));

  // --- Wersje językowe: /en/..., /de/..., /es/... ---
  app.use((req, res, next) => {
    const { lang, rest } = i18n.splitLang(req.path);
    req.lang = lang;
    req.pathNoLang = rest;
    if (lang !== i18n.DEFAULT_LANG) {
      const q = req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : '';
      req.url = rest + q;
    }
    res.locals.lang = lang;
    res.locals.t = (key, vars) => i18n.t(lang, key, vars);
    res.locals.url = (p) => i18n.localUrl(lang, p);
    res.locals.langUrls = Object.fromEntries(i18n.LANGS.map((l) => [l, i18n.localUrl(l, rest)]));
    res.locals.cartCount = (req.session.cart || []).reduce((s, i) => s + i.qty, 0);
    next();
  });

  app.use(require('./routes/shop'));
  app.use(require('./routes/public'));

  // --- Błędy ---
  app.use((req, res) => {
    res.status(404).render('site/404.njk', { title: i18n.t(req.lang || 'pl', 'notFound.title') });
  });
  // eslint-disable-next-line no-unused-vars
  app.use((err, req, res, next) => {
    console.error(err);
    res.status(500).send(prod ? 'Wystąpił błąd. Spróbuj ponownie za chwilę.' : `<pre>${util.escapeHtml(err.stack)}</pre>`);
  });

  return app;
}

module.exports = { createApp };
