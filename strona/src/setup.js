// Przygotowanie bazy: migracje i strony stałe. Wywoływane przy starcie aplikacji i w testach.
const db = require('./db');
const { SYSTEM_PAGES } = require('./pages');

async function ensureDatabase() {
  await db.migrate.latest();
  let sort = 0;
  for (const p of SYSTEM_PAGES) {
    sort += 1;
    // eslint-disable-next-line no-await-in-loop
    const exists = await db('pages').where('slug', p.slug).first();
    if (!exists) {
      // eslint-disable-next-line no-await-in-loop
      await db('pages').insert({ slug: p.slug, template: p.template, title: JSON.stringify({ pl: p.title }), content: '{}', status: 'published', sort });
    }
  }
}

module.exports = { ensureDatabase };
