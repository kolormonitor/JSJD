const nodemailer = require('nodemailer');

let transport = null;
const outbox = []; // w testach i bez SMTP: ostatnie wiadomości

function getTransport() {
  if (transport !== null) return transport;
  if (!process.env.SMTP_HOST) { transport = false; return transport; }
  transport = nodemailer.createTransport({
    host: process.env.SMTP_HOST,
    port: Number(process.env.SMTP_PORT || 465),
    secure: String(process.env.SMTP_SECURE || 'true') === 'true',
    auth: process.env.SMTP_USER ? { user: process.env.SMTP_USER, pass: process.env.SMTP_PASSWORD } : undefined,
  });
  return transport;
}

/** Send an e-mail. Without SMTP settings the message is only logged, so the site keeps working. */
async function send({ to, subject, text, html, replyTo }) {
  if (!to) return false;
  const msg = { from: process.env.MAIL_FROM || 'Jednego Serca Jednego Ducha <strona@jednegoserca.pl>', to, subject, text, html, replyTo };
  const t = getTransport();
  if (!t) {
    outbox.push(msg);
    if (outbox.length > 50) outbox.shift();
    if (process.env.NODE_ENV !== 'test') console.log(`[poczta] (brak SMTP) do: ${to} · ${subject}`);
    return false;
  }
  try {
    await t.sendMail(msg);
    return true;
  } catch (e) {
    console.error('[poczta] błąd wysyłki:', e.message);
    return false;
  }
}

module.exports = { send, outbox };
