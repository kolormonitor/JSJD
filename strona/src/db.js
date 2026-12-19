const knex = require('knex');
const config = require('../knexfile');

const db = knex(config);
db.isSqlite = config.client === 'better-sqlite3';

module.exports = db;
