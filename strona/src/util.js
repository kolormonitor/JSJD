const sanitizeHtml = require('sanitize-html');
const { slugifyName } = require('./media');

const MONTHS = {
  pl: ['stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca', 'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'],
  pl_short: ['sty', 'lut', 'mar', 'kwi', 'maj', 'cze', 'lip', 'sie', 'wrz', 'paź', 'lis', 'gru'],
};
const LOCALES = { pl: 'pl-PL', en: 'en-GB', de: 'de-DE', es: 'es-ES' };

function slugify(s) {
  return slugifyName(s).slice(0, 120);
}

/** Parse a date stored by MariaDB (string) or SQLite (string/number). */
function toDate(v) {
  if (!v) return null;
  if (v instanceof Date) return v;
  const s = String(v).replace(' ', 'T');
  const d = new Date(s);
  return Number.isNaN(d.getTime()) ? null : d;
}

function fmtDate(v, lang = 'pl', opts = {}) {
  const d = toDate(v);
  if (!d) return '';
  if (lang === 'pl' && !opts.short) return `${d.getDate()} ${MONTHS.pl[d.getMonth()]} ${d.getFullYear()}`;
  return d.toLocaleDateString(LOCALES[lang] || 'pl-PL', opts.short ? { day: '2-digit', month: '2-digit', year: 'numeric' } : { day: 'numeric', month: 'long', year: 'numeric' });
}

function fmtTime(v) {
  const d = toDate(v);
  if (!d) return '';
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

function monthShort(v, lang = 'pl') {
  const d = toDate(v);
  if (!d) return '';
  if (lang === 'pl') return MONTHS.pl_short[d.getMonth()];
  return d.toLocaleDateString(LOCALES[lang], { month: 'short' }).replace('.', '');
}

/** Money is stored in grosze. */
function money(grosze) {
  const n = Number(grosze || 0) / 100;
  return `${n.toLocaleString('pl-PL', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 })} zł`;
}

function parseMoney(s) {
  if (s === '' || s == null) return null;
  const n = Number(String(s).replace(/\s|zł/g, '').replace(',', '.'));
  return Number.isFinite(n) ? Math.round(n * 100) : null;
}

/** Date value for <input type="datetime-local"> / <input type="date">. */
function inputDate(v, withTime = true) {
  const d = toDate(v);
  if (!d) return '';
  const p = (n) => String(n).padStart(2, '0');
  const date = `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
  return withTime ? `${date}T${p(d.getHours())}:${p(d.getMinutes())}` : date;
}

/** Store dates as 'YYYY-MM-DD HH:MM:SS' (works in MariaDB and SQLite). */
function dbDate(v) {
  if (!v) return null;
  const s = String(v).trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
  const m = /^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})(:\d{2})?/.exec(s);
  if (!m) return null;
  if (Number(m[2]) > 23) return `${m[1]} 23:59:00`; // np. „24:00” ze starej strony
  return `${m[1]} ${m[2]}:${m[3]}${m[4] || ':00'}`;
}

function nowDb() {
  return dbDate(inputDate(new Date()));
}

const RICH_OPTIONS = {
  allowedTags: ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'img', 'figure', 'figcaption', 'hr', 'iframe', 'span', 'sub', 'sup', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'pre', 'code'],
  allowedAttributes: {
    a: ['href', 'target', 'rel'], img: ['src', 'alt', 'width', 'height', 'loading'],
    iframe: ['src', 'width', 'height', 'allow', 'allowfullscreen', 'frameborder', 'title'],
    span: ['class'], p: ['class'], li: ['class'], ol: ['class'],
  },
  allowedClasses: { span: [/^ql-/], p: [/^ql-/], li: [/^ql-/], ol: [/^ql-/] },
  allowedIframeHostnames: ['www.youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com', 'www.google.com', 'www.facebook.com', 'open.spotify.com'],
  allowedSchemes: ['http', 'https', 'mailto', 'tel'],
  transformTags: { a: (tag, attribs) => ({ tagName: 'a', attribs: /^https?:/.test(attribs.href || '') ? { ...attribs, rel: 'noopener' } : attribs }) },
};

function cleanHtml(html) {
  return sanitizeHtml(String(html || ''), RICH_OPTIONS);
}

function stripHtml(html) {
  return sanitizeHtml(String(html || '').replace(/<br\s*\/?>|<\/(p|li|h[1-6]|div|blockquote)>/gi, ' '), { allowedTags: [], allowedAttributes: {} }).replace(/\s+/g, ' ').trim();
}

function youtubeId(v) {
  const s = String(v || '').trim();
  const m = /(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})/.exec(s);
  if (m) return m[1];
  return /^[\w-]{11}$/.test(s) ? s : null;
}

function escapeHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

module.exports = { slugify, toDate, fmtDate, fmtTime, monthShort, money, parseMoney, inputDate, dbDate, nowDb, cleanHtml, stripHtml, youtubeId, escapeHtml, MONTHS };
