// Import treści ze starej strony (katalog tresci/ z repozytorium) do bazy.
// Użycie: node scripts/import-tresci.js ../tresci [--pobierz-zdjecia]
//  --pobierz-zdjecia  pobiera zdjęcia główne wpisów i produktów do biblioteki zdjęć,
//                     żeby nie zależały od starej strony (trwa kilka minut).
// Import można uruchomić ponownie: wpisy, wydarzenia i produkty, które już są w bazie, zostaną pominięte.
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env'), quiet: true });
const fs = require('fs');
const path = require('path');
const { marked } = require('marked');
const db = require('../src/db');
const { ensureDatabase } = require('../src/setup');
const { processImage } = require('../src/media');
const util = require('../src/util');

const dir = path.resolve(process.argv[2] || path.join(__dirname, '..', '..', 'tresci'));
const download = process.argv.includes('--pobierz-zdjecia');
const i18 = (pl) => (pl ? JSON.stringify({ pl }) : null);

async function fetchImage(url) {
  if (!download || !url) return null;
  try {
    const r = await fetch(url);
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    const buf = Buffer.from(await r.arrayBuffer());
    const name = decodeURIComponent(url.split('/').pop().split('?')[0]);
    const out = await processImage(buf, name);
    const [id] = await db('media').insert({ ...out, original_name: name.slice(0, 250), folder: 'import' });
    return typeof id === 'object' ? id.id : id;
  } catch (e) {
    console.warn(`  nie pobrano ${url}: ${e.message}`);
    return null;
  }
}

function readMd(file) {
  const raw = fs.readFileSync(path.join(dir, file), 'utf8');
  const m = /^---\n([\s\S]*?)\n---\n?([\s\S]*)$/.exec(raw);
  let body = m ? m[2] : raw;
  body = body.replace(/^\s*# .*\n/, ''); // tytuł jest osobno
  return util.cleanHtml(marked.parse(body, { breaks: true }));
}

function lead(html) {
  const text = util.stripHtml(html);
  if (text.length <= 220) return text;
  return `${text.slice(0, 220).replace(/\s+\S*$/, '')}…`;
}

async function importPosts() {
  const list = JSON.parse(fs.readFileSync(path.join(dir, 'aktualnosci.json'), 'utf8'));
  let n = 0;
  for (const p of list) {
    const slug = util.slugify(path.basename(p.plik, '.md').replace(/^\d{4}-\d{2}-\d{2}-/, ''));
    if (await db('posts').where('old_url', p.stary_adres).orWhere('slug', slug).first()) continue;
    const body = readMd(p.plik);
    const mediaId = await fetchImage(p.zdjecie);
    await db('posts').insert({
      slug, title: i18(p.tytul), lead: i18(lead(body)), body: i18(body), status: 'published',
      published_at: `${p.data} 12:00:00`, old_url: p.stary_adres, image_url: mediaId ? null : p.zdjecie, media_id: mediaId,
    });
    n += 1;
  }
  console.log(`Aktualności: dodano ${n} z ${list.length}.`);
}

async function importEvents() {
  const list = JSON.parse(fs.readFileSync(path.join(dir, 'wydarzenia.json'), 'utf8'));
  let n = 0;
  for (const e of list) {
    const starts = util.dbDate(e.od);
    if (await db('events').where('starts_at', starts).where('title', i18(e.tytul)).first()) continue;
    let link = e.link;
    if (!link && e.wpis) {
      const slug = util.slugify(path.basename(e.wpis, '.md').replace(/^\d{4}-\d{2}-\d{2}-/, ''));
      link = `/aktualnosci/${slug}`;
    }
    const isMain = /koncert jsjd|koncert jednego serca/i.test(e.tytul);
    await db('events').insert({
      title: i18(e.tytul), description: e.opis ? i18(util.cleanHtml(marked.parse(e.opis, { breaks: true }))) : null,
      starts_at: starts, ends_at: util.dbDate(e.do), city: 'Rzeszów', admission: 'free', link, featured: isMain, status: 'published',
    });
    n += 1;
  }
  console.log(`Wydarzenia: dodano ${n} z ${list.length}. Miejsce ustawiono na „Rzeszów”, popraw w panelu tam, gdzie było inne.`);
}

const CATS = { 'Muzyka (audio)': 'muzyka', 'Film (video)': 'film', 'Jan Budziaszek': 'budziaszek' };

function formatOf(name) {
  if (/PENDRIVE/i.test(name)) return 'pendrive';
  if (/KSIĄŻ/i.test(name)) return 'ksiazka';
  if (/DVD/i.test(name) && !/CD\+DVD/i.test(name)) return 'dvd';
  if (/CD/i.test(name)) return 'cd';
  return 'inne';
}

async function importProducts() {
  const list = JSON.parse(fs.readFileSync(path.join(dir, 'produkty.json'), 'utf8'));
  let n = 0;
  for (const p of list) {
    const slug = util.slugify(p.stary_adres.replace(/\/$/, '').split('/').pop());
    if (await db('products').where('slug', slug).first()) continue;
    const year = Number((/\b(20\d\d)\b/.exec(p.nazwa) || [])[1]) || null;
    const mediaId = await fetchImage(p.zdjecie);
    const gallery = (p.galeria || []).map((u) => `<p><img src="${u}" alt=""></p>`).join('');
    await db('products').insert({
      slug, name: i18(p.nazwa), description: i18(util.cleanHtml(`<p>${p.opis || ''}</p>${gallery}`)),
      category: CATS[(p.kategorie || [])[0]] || 'muzyka', format: formatOf(p.nazwa), year,
      price: util.parseMoney(p.cena) || 0, stock: p.dostepny ? null : 0, active: true,
      media_id: mediaId, image_url: mediaId ? null : p.zdjecie, sort: year ? 3000 - year : 5000,
    });
    n += 1;
  }
  console.log(`Produkty: dodano ${n} z ${list.length}. Niedostępne w starym sklepie mają stan 0 (widać je jako „Wyprzedane”).`);
}

(async () => {
  if (!fs.existsSync(path.join(dir, 'aktualnosci.json'))) {
    console.error(`Nie ma treści w ${dir}. Podaj ścieżkę do katalogu tresci/.`);
    process.exit(1);
  }
  await ensureDatabase();
  await importPosts();
  await importEvents();
  await importProducts();
  await db.destroy();
})().catch(async (e) => { console.error(e); await db.destroy(); process.exit(1); });
