require('dotenv').config({ path: require('path').join(__dirname, '.env'), quiet: true });
const path = require('path');

function config() {
  const client = process.env.DB_CLIENT || 'better-sqlite3';
  const base = { migrations: { directory: path.join(__dirname, 'migrations') } };
  if (client === 'better-sqlite3') {
    return {
      ...base,
      client,
      useNullAsDefault: true,
      connection: { filename: process.env.DB_FILE || path.join(__dirname, 'data', 'dev.sqlite') },
    };
  }
  return {
    ...base,
    client: 'mysql2',
    connection: {
      host: process.env.DB_HOST || 'localhost',
      port: Number(process.env.DB_PORT || 3306),
      database: process.env.DB_NAME,
      user: process.env.DB_USER,
      password: process.env.DB_PASSWORD,
      charset: 'utf8mb4',
      dateStrings: true,
    },
    pool: { min: 0, max: 5 },
  };
}

module.exports = config();
