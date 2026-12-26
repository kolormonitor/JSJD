// Wgrywa zdjęcia z makiety (makieta/img) do biblioteki i ustawia slider strony głównej.
// Użycie: node scripts/zdjecia-startowe.js
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env'), quiet: true });
const fs = require('fs');
const path = require('path');
const db = require('../src/db');
const { ensureDatabase } = require('../src/setup');
const { processImage } = require('../src/media');

const SRC = path.join(__dirname, '..', '..', 'makieta', 'img');
const SLIDER = ['dron-tlum-czerwony', 'dron-tlum-zielony', 'publicznosc-slonce', 'chor-na-scenie', 'krag-swiec', 'swiece-dziewczyny', 'solistka-chor-kwiaty', 'artysci-na-scenie', 'dron-park', 'zdjecie-grupowe'];

(async () => {
  await ensureDatabase();
  const ids = {};
  for (const f of fs.readdirSync(SRC).filter((x) => /\.(jpe?g|png|webp)$/i.test(x))) {
    const base = f.replace(/\.[^.]+$/, '');
    const exists = await db('media').where('original_name', f).first();
    if (exists) { ids[base] = exists.id; continue; }
    const out = await processImage(fs.readFileSync(path.join(SRC, f)), f);
    const [id] = await db('media').insert({ ...out, original_name: f, folder: 'makieta' });
    ids[base] = typeof id === 'object' ? id.id : id;
    console.log(`  ${f}`);
  }
  const home = await db('pages').where('slug', 'home').first();
  const content = JSON.parse(home.content || '{}');
  if (!content.slider || !content.slider.length) {
    content.slider = SLIDER.map((s) => ids[s]).filter(Boolean);
    content.join_image = ids['chor-grupa'] || null;
    content.live_image = ids['dron-tlum-zielony'] || null;
    await db('pages').where('id', home.id).update({ content: JSON.stringify(content) });
    console.log(`Slider strony głównej: ${content.slider.length} zdjęć.`);
  }
  const join = await db('pages').where('slug', 'dolacz').first();
  const jc = JSON.parse(join.content || '{}');
  if (!jc.choir_image) {
    Object.assign(jc, { choir_image: ids.chorzystki, orchestra_image: ids.basista, volunteer_image: ids['zdjecie-grupowe'], hero: ids['chor-na-scenie'] });
    await db('pages').where('id', join.id).update({ content: JSON.stringify(jc) });
  }
  await db.destroy();
})().catch(async (e) => { console.error(e); await db.destroy(); process.exit(1); });
