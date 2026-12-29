const { test, before, after } = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'jsjd-test-'));
// Domyślnie SQLite w katalogu tymczasowym. Test na MariaDB: TEST_DB_CLIENT=mysql2 DB_NAME=... DB_USER=... DB_PASSWORD=... npm test
// (baza testowa musi być pusta).
process.env.DB_CLIENT = process.env.TEST_DB_CLIENT || 'better-sqlite3';
process.env.DB_FILE = path.join(tmp, 'test.sqlite');
process.env.UPLOAD_DIR = path.join(tmp, 'uploads');
process.env.NODE_ENV = 'test';
delete process.env.SMTP_HOST;

const request = require('supertest');
const session = require('express-session');
const bcrypt = require('bcryptjs');
const sharp = require('sharp');
const db = require('../src/db');
const { ensureDatabase } = require('../src/setup');
const { createApp } = require('../src/app');
const mail = require('../src/mail');

let app;

/** Agent with a session; returns the CSRF token from a page. */
async function csrfOf(agent, url) {
  const res = await agent.get(url);
  const m = /name="_csrf" value="([a-f0-9]+)"/.exec(res.text) || /name="csrf" content="([a-f0-9]+)"/.exec(res.text);
  assert.ok(m, `brak tokenu CSRF na ${url}`);
  return m[1];
}

async function login(email = 'admin@test.pl', password = 'haslo-testowe-123') {
  const agent = request.agent(app);
  const csrf = await csrfOf(agent, '/panel/logowanie');
  const res = await agent.post('/panel/logowanie').type('form').send({ _csrf: csrf, email, password });
  return { agent, res };
}

before(async () => {
  await ensureDatabase();
  await db('users').insert({ name: 'Admin', email: 'admin@test.pl', password_hash: await bcrypt.hash('haslo-testowe-123', 4), role: 'admin' });
  await db('users').insert({ name: 'Edytor', email: 'edytor@test.pl', password_hash: await bcrypt.hash('haslo-testowe-123', 4), role: 'editor' });
  app = createApp({ sessionStore: new session.MemoryStore() });
});

after(async () => { await db.destroy(); fs.rmSync(tmp, { recursive: true, force: true }); });

test('strony publiczne działają w czterech językach', async () => {
  for (const p of ['/', '/aktualnosci', '/wydarzenia', '/sklep', '/dolacz', '/kontakt', '/wesprzyj', '/galeria', '/ludzie', '/plyty', '/transmisja', '/koncert']) {
    for (const l of ['', '/en', '/de', '/es']) {
      const res = await request(app).get(l + (p === '/' && l ? '' : p));
      assert.strictEqual(res.status, 200, `${l}${p}`);
    }
  }
  const en = await request(app).get('/en/sklep');
  assert.match(en.text, /lang="en"/);
  assert.match(en.text, /Add to cart|No products/);
  const missing = await request(app).get('/nie-ma-takiej');
  assert.strictEqual(missing.status, 404);
});

test('panel wymaga logowania, a błędne hasło blokuje konto po 5 próbach', async () => {
  const res = await request(app).get('/panel');
  assert.strictEqual(res.status, 302);
  assert.match(res.headers.location, /logowanie/);
  await db('users').insert({ name: 'X', email: 'x@test.pl', password_hash: await bcrypt.hash('dobre-haslo-123', 4), role: 'editor' });
  for (let i = 0; i < 5; i++) await login('x@test.pl', 'zle');
  const { res: r } = await login('x@test.pl', 'dobre-haslo-123');
  assert.strictEqual(r.status, 401);
  assert.match(r.text, /zablokowane/);
});

test('formularz bez tokenu CSRF jest odrzucany', async () => {
  const res = await request(app).post('/kontakt').type('form').send({ first_name: 'A' });
  assert.strictEqual(res.status, 403);
});

test('edytor nie ma dostępu do użytkowników, administrator ma', async () => {
  const { agent: ed } = await login('edytor@test.pl');
  assert.strictEqual((await ed.get('/panel/uzytkownicy')).status, 403);
  assert.strictEqual((await ed.get('/panel/aktualnosci')).status, 200);
  const { agent } = await login();
  assert.strictEqual((await agent.get('/panel/uzytkownicy')).status, 200);
});

test('aktualność z panelu pojawia się na stronie w wersjach językowych', async () => {
  const { agent } = await login();
  const csrf = await csrfOf(agent, '/panel/aktualnosci/nowy');
  const res = await agent.post('/panel/aktualnosci/nowy').type('form').send({
    _csrf: csrf, title__pl: 'Wieczór Kolęd 2027', title__en: 'Carol Evening 2027', lead__pl: 'Zapraszamy', body__pl: '<p>Treść <script>alert(1)</script><b>ważna</b></p>',
    published_at: '2026-12-01T18:00', status: 'published', category: 'wydarzenia',
  });
  assert.strictEqual(res.status, 302);
  const post = await db('posts').where('slug', 'wieczor-koled-2027').first();
  assert.ok(post);
  assert.doesNotMatch(post.body, /script/);
  const pl = await request(app).get('/aktualnosci/wieczor-koled-2027');
  assert.match(pl.text, /Wieczór Kolęd 2027/);
  const en = await request(app).get('/en/aktualnosci/wieczor-koled-2027');
  assert.match(en.text, /Carol Evening 2027/);
  const de = await request(app).get('/de/aktualnosci/wieczor-koled-2027');
  assert.match(de.text, /Wieczór Kolęd 2027/, 'brak tłumaczenia pokazuje wersję polską');
});

test('edycja strony i zdjęcia: wgranie, slider, podmiana', async () => {
  const { agent } = await login();
  const csrf = await csrfOf(agent, '/panel/media');
  const png = await sharp({ create: { width: 3000, height: 2000, channels: 3, background: '#0050C8' } }).jpeg().toBuffer();
  const up = await agent.post('/panel/media/upload').set('Accept', 'application/json').set('X-CSRF-Token', csrf).attach('files', png, 'koncert.jpg');
  assert.strictEqual(up.status, 200);
  const id = up.body.saved[0].id;
  const media = await db('media').where('id', id).first();
  assert.strictEqual(media.width, 3000);
  const lg = await sharp(path.join(process.env.UPLOAD_DIR, 'media', `${media.file}-lg.webp`)).metadata();
  assert.strictEqual(lg.width, 2400);

  const home = await db('pages').where('slug', 'home').first();
  const csrf2 = await csrfOf(agent, `/panel/strony/${home.id}`);
  const save = await agent.post(`/panel/strony/${home.id}`).type('form').send({ _csrf: csrf2, title__pl: 'Strona główna', slider: String(id), status: 'published', join_title__pl: 'Dołącz do nas!' });
  assert.strictEqual(save.status, 302);
  const page = await request(app).get('/');
  assert.match(page.text, new RegExp(`${media.file}-lg.webp`));
  assert.match(page.text, /Dołącz do nas!/);

  const newer = await sharp({ create: { width: 800, height: 600, channels: 3, background: '#45B8E2' } }).jpeg().toBuffer();
  const csrf3 = await csrfOf(agent, `/panel/media/${id}`);
  await agent.post(`/panel/media/${id}/podmien`).field('_csrf', csrf3).attach('file', newer, 'nowe.jpg');
  const after = await db('media').where('id', id).first();
  assert.notStrictEqual(after.file, media.file);
  const page2 = await request(app).get('/');
  assert.match(page2.text, new RegExp(`${after.file}-lg.webp`), 'podmienione zdjęcie widać na stronie');
});

test('zgłoszenie do chóru: nabór, walidacja, zgoda rodzica, e-mail, eksport', async () => {
  const [rid] = await db('recruitments').insert({ name: 'Koncert 2027', form: 'chor', until: '2099-01-01', open: true, notify_email: 'chor@test.pl' });
  const agent = request.agent(app);
  let csrf = await csrfOf(agent, '/dolacz/chor');
  const base = { _csrf: csrf, started_at: '1', recruitment_id: String(rid), first_name: 'Anna', last_name: 'Kowalczyk', phone: '600000000', email: 'anna@test.pl', city: 'Rzeszów', voice: 'Sopran', 'availability[]': 'Próby łączone', rodo: 'on' };
  const bad = await agent.post('/dolacz/chor').type('form').send({ ...base, birth_year: '2012' });
  assert.strictEqual(bad.status, 422, 'osoba niepełnoletnia bez zgody rodzica');
  csrf = await csrfOf(agent, '/dolacz/chor');
  mail.outbox.length = 0;
  const ok = await agent.post('/dolacz/chor').type('form').send({ ...base, _csrf: csrf, birth_year: '2012', parent_name: 'Jan K.', parent_phone: '600111222', parent_consent: 'on' });
  assert.strictEqual(ok.status, 200);
  assert.match(ok.text, /Dziękujemy/);
  const s = await db('submissions').where('last_name', 'Kowalczyk').first();
  assert.strictEqual(s.recruitment_id, rid);
  assert.deepStrictEqual(JSON.parse(s.data).availability, ['Próby łączone']);
  assert.ok(mail.outbox.some((m) => m.to === 'chor@test.pl'));
  assert.ok(mail.outbox.some((m) => m.to === 'anna@test.pl'));

  const { agent: adm } = await login();
  const list = await adm.get('/panel/zgloszenia?form=chor');
  assert.match(list.text, /Kowalczyk/);
  const xlsx = await adm.get('/panel/zgloszenia/eksport.xlsx').buffer(true).parse((res, cb) => { const c = []; res.on('data', (d) => c.push(d)); res.on('end', () => cb(null, Buffer.concat(c))); });
  assert.strictEqual(xlsx.status, 200);
  assert.strictEqual(xlsx.body.slice(0, 2).toString(), 'PK');
  const csv = await adm.get('/panel/zgloszenia/eksport.csv');
  assert.match(csv.text, /Kowalczyk/);

  await db('recruitments').where('id', rid).update({ until: '2000-01-01' });
  const closed = await request(app).get('/dolacz/chor');
  assert.match(closed.text, /zamknięte/);
});

test('sklep: koszyk, zamówienie, stan magazynowy, anulowanie', async () => {
  const [pid] = await db('products').insert({ slug: 'cd-2026', name: JSON.stringify({ pl: 'CD 2026' }), category: 'muzyka', format: 'cd', year: 2026, price: 4500, stock: 3, active: true });
  const agent = request.agent(app);
  let csrf = await csrfOf(agent, '/sklep/cd-2026');
  await agent.post('/koszyk/dodaj').type('form').send({ _csrf: csrf, id: String(pid), qty: '2' });
  const cart = await agent.get('/koszyk');
  assert.match(cart.text, /90 zł/);
  csrf = await csrfOf(agent, '/zamowienie');
  const missing = await agent.post('/zamowienie').type('form').send({ _csrf: csrf, name: 'Jan', shipping: 'kurier' });
  assert.strictEqual(missing.status, 422);
  csrf = await csrfOf(agent, '/zamowienie');
  const ok = await agent.post('/zamowienie').type('form').send({ _csrf: csrf, name: 'Jan Nowak', email: 'jan@test.pl', phone: '600', street: 'Długa 1', zip: '35-001', city: 'Rzeszów', country: 'Polska', shipping: 'kurier', terms: 'on' });
  assert.strictEqual(ok.status, 302);
  const order = await db('orders').orderBy('id', 'desc').first();
  assert.strictEqual(order.total, 9000 + 2000);
  assert.strictEqual((await db('products').where('id', pid).first()).stock, 1);
  const thanks = await agent.get(ok.headers.location);
  assert.match(thanks.text, new RegExp(order.number));
  assert.strictEqual((await request(app).get(`/zamowienie/${order.number}?t=zly`)).status, 404, 'cudze zamówienie niewidoczne');

  const { agent: adm } = await login();
  const c2 = await csrfOf(adm, `/panel/zamowienia/${order.id}`);
  await adm.post(`/panel/zamowienia/${order.id}`).type('form').send({ _csrf: c2, status: 'cancelled' });
  assert.strictEqual((await db('products').where('id', pid).first()).stock, 3, 'anulowanie zwraca towar');
});

test('wersja testowa zamknięta hasłem', async () => {
  process.env.SITE_PASSWORD = 'tajne-haslo';
  const locked = createApp({ sessionStore: new session.MemoryStore() });
  delete process.env.SITE_PASSWORD;
  assert.strictEqual((await request(locked).get('/')).status, 401);
  assert.strictEqual((await request(locked).get('/').auth('x', 'zle')).status, 401);
  const ok = await request(locked).get('/').auth('jsjd', 'tajne-haslo');
  assert.strictEqual(ok.status, 200);
  assert.strictEqual(ok.headers['x-robots-tag'], 'noindex, nofollow');
});
