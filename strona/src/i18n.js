const fs = require('fs');
const path = require('path');

const LANGS = ['pl', 'en', 'de', 'es'];
const DEFAULT_LANG = 'pl';
const LANG_NAMES = { pl: 'Polski', en: 'English', de: 'Deutsch', es: 'Español' };

const dictionaries = {};
for (const l of LANGS) {
  const file = path.join(__dirname, '..', 'locales', `${l}.json`);
  dictionaries[l] = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
}

/** Parse a stored translatable value (JSON text or object) into {pl, en, ...}. */
function parseI18n(value) {
  if (value == null || value === '') return {};
  if (typeof value === 'object') return value;
  try {
    const v = JSON.parse(value);
    return v && typeof v === 'object' && !Array.isArray(v) ? v : { pl: String(value) };
  } catch {
    return { pl: String(value) };
  }
}

/** Pick the text for a language, falling back to Polish. */
function pick(value, lang = DEFAULT_LANG) {
  const v = parseI18n(value);
  return (v[lang] && String(v[lang]).trim()) ? v[lang] : (v[DEFAULT_LANG] || '');
}

/** Which languages have text filled in for a translatable value. */
function filledLangs(value) {
  const v = parseI18n(value);
  return LANGS.filter((l) => v[l] && String(v[l]).trim());
}

/** Interface text from locales/*.json, falling back to Polish, then to the key. */
function t(lang, key, vars) {
  let s = (dictionaries[lang] && dictionaries[lang][key]) || dictionaries[DEFAULT_LANG][key] || key;
  if (vars) for (const [k, v] of Object.entries(vars)) s = s.split(`{${k}}`).join(v);
  return s;
}

/** Address of a path in a given language: Polish has no prefix, others get /en, /de, /es. */
function localUrl(lang, p = '/') {
  if (!p.startsWith('/')) p = `/${p}`;
  if (lang === DEFAULT_LANG) return p;
  return p === '/' ? `/${lang}` : `/${lang}${p}`;
}

/** Split a request path into language and the rest. */
function splitLang(p) {
  const m = /^\/(en|de|es)(\/.*)?$/.exec(p);
  if (m) return { lang: m[1], rest: m[2] || '/' };
  return { lang: DEFAULT_LANG, rest: p };
}

module.exports = { LANGS, DEFAULT_LANG, LANG_NAMES, parseI18n, pick, filledLangs, t, localUrl, splitLang, dictionaries };
