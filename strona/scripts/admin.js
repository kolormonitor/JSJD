// Tworzy konto administratora albo ustawia nowe hasło.
// Użycie: node scripts/admin.js adres@email.pl "Imię Nazwisko"
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env'), quiet: true });
const crypto = require('crypto');
const bcrypt = require('bcryptjs');
const db = require('../src/db');
const { ensureDatabase } = require('../src/setup');

(async () => {
  const [email, name] = process.argv.slice(2);
  if (!email) {
    console.log('Użycie: node scripts/admin.js adres@email.pl "Imię Nazwisko"');
    process.exit(1);
  }
  await ensureDatabase();
  const password = crypto.randomBytes(9).toString('base64url');
  const hash = await bcrypt.hash(password, 12);
  const existing = await db('users').whereRaw('LOWER(email) = ?', [email.toLowerCase()]).first();
  if (existing) {
    await db('users').where('id', existing.id).update({ password_hash: hash, role: 'admin', active: true, failed_attempts: 0, locked_until: null });
    console.log(`Ustawiono nowe hasło dla ${email}.`);
  } else {
    await db('users').insert({ email: email.toLowerCase(), name: name || email, password_hash: hash, role: 'admin', active: true });
    console.log(`Utworzono administratora ${email}.`);
  }
  console.log(`Hasło: ${password}\nZaloguj się na /panel i zmień hasło w „Moje konto”.`);
  await db.destroy();
})().catch(async (e) => { console.error(e.message); await db.destroy(); process.exit(1); });
