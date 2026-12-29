// Odczyt treści dla strony publicznej.
const db = require('./db');
const { parseI18n } = require('./i18n');
const { SYSTEM_PAGES } = require('./pages');

/** Load media rows for the given ids. Returns a Map id -> row. */
async function mediaMap(ids) {
  const list = [...new Set(ids.filter(Boolean).map(Number))];
  if (!list.length) return new Map();
  const rows = await db('media').whereIn('id', list);
  return new Map(rows.map((r) => [r.id, r]));
}

/** Add `media` (and other image fields) to each row. */
async function withMedia(rows, field = 'media_id', as = 'media') {
  const map = await mediaMap(rows.map((r) => r[field]));
  for (const r of rows) r[as] = map.get(Number(r[field])) || null;
  return rows;
}

/** Read a page with its content fields and media resolved. */
async function getPage(slug, { includeDraft = false } = {}) {
  const page = await db('pages').where({ slug }).first();
  if (!page) {
    const sys = SYSTEM_PAGES.find((p) => p.slug === slug);
    return sys ? { slug, template: sys.template, title: JSON.stringify({ pl: sys.title }), c: {}, m: {}, status: 'published' } : null;
  }
  if (!includeDraft && page.status !== 'published') return null;
  let c = {};
  try { c = JSON.parse(page.content || '{}') || {}; } catch { c = {}; }
  page.c = c;
  // Pola obrazków to liczby (id), listy obrazków to tablice id.
  const ids = [];
  for (const v of Object.values(c)) {
    if (typeof v === 'number') ids.push(v);
    else if (Array.isArray(v)) ids.push(...v.filter((x) => typeof x === 'number'));
  }
  const map = await mediaMap(ids);
  page.m = {};
  for (const [k, v] of Object.entries(c)) {
    if (typeof v === 'number') page.m[k] = map.get(v) || null;
    else if (Array.isArray(v)) page.m[k] = v.map((x) => map.get(x)).filter(Boolean);
  }
  return page;
}

function field(page, name, lang) {
  if (!page || !page.c) return '';
  const v = page.c[name];
  if (v == null) return '';
  if (typeof v === 'object' && !Array.isArray(v)) {
    const o = parseI18n(v);
    return (o[lang] && String(o[lang]).trim()) ? o[lang] : (o.pl || '');
  }
  return v;
}

module.exports = { mediaMap, withMedia, getPage, field };
