const db = require('./db');

// Ustawienia strony edytowane w panelu (Ustawienia, Wsparcie, Sklep → Wysyłka).
const DEFAULTS = {
  site_name: 'Jednego Serca Jednego Ducha',
  foundation_name: 'Fundacja Jednego Serca Jednego Ducha',
  contact_email: 'fundacja@jednegoserca.pl',
  contact_phone: '',
  address: 'ul. Witolda 11A, 35-302 Rzeszów',
  nip: '8133760174',
  publisher: 'Pro JSJD Sp. z o.o.',
  organizers: 'ks. Andrzej Cypryś, 601 080 004\nks. Mariusz Mik, 606 909 023',
  choir_email: 'chor@jednegoserca.pl',
  notify_email: 'fundacja@jednegoserca.pl',
  krs: '0000701950',
  bank_account: 'PEKAO S.A.: 21 1240 1792 1111 0010 7686 8350',
  transfer_title: 'Darowizna na Koncert JSJD 2027',
  donation_amounts: '20, 50, 100, 200',
  donation_goal: 500000,
  donation_collected: 0,
  donation_show_progress: true,
  concert_date: '2027-05-27 19:00:00',
  concert_place: 'Park Sybiraków · Rzeszów',
  concert_edition: '25',
  live_on: false,
  live_youtube: '',
  social_facebook: 'https://www.facebook.com/jednego.serca.jednego.ducha/',
  social_instagram: 'https://instagram.com/jednego.serca.jednego.ducha',
  social_youtube: 'https://www.youtube.com/user/jednegosercapl',
  social_spotify: 'https://open.spotify.com/artist/67XNGmLWoQnzCSXYnR3zKu',
  shop_open: true,
  shop_notify_email: 'sklep@jednegoserca.pl',
  shipping: [
    { id: 'paczkomat', name: 'Paczkomat InPost', cost: 1500 },
    { id: 'kurier', name: 'Kurier', cost: 2000 },
    { id: 'odbior', name: 'Odbiór osobisty w Rzeszowie', cost: 0 },
  ],
  free_shipping_from: 0,
  payment_methods: ['przelew'],
};

let cache = null;

async function load() {
  const rows = await db('settings').select('key', 'value');
  const out = { ...DEFAULTS };
  for (const r of rows) {
    try { out[r.key] = JSON.parse(r.value); } catch { out[r.key] = r.value; }
  }
  cache = out;
  return out;
}

async function all() {
  return cache || load();
}

async function set(values) {
  for (const [key, value] of Object.entries(values)) {
    const v = JSON.stringify(value);
    const exists = await db('settings').where({ key }).first();
    if (exists) await db('settings').where({ key }).update({ value: v });
    else await db('settings').insert({ key, value: v });
  }
  cache = null;
}

function reset() { cache = null; }

module.exports = { all, set, reset, DEFAULTS };
