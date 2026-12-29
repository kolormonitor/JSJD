// Punkt startowy aplikacji. Na hostingu ustaw ten plik jako „Application startup file”.
require('dotenv').config({ path: require('path').join(__dirname, '.env'), quiet: true });
const { createApp } = require('./src/app');
const { ensureDatabase } = require('./src/setup');

const port = Number(process.env.PORT || 3000);

ensureDatabase()
  .then(() => {
    const app = createApp();
    app.listen(port, () => console.log(`Strona JSJD działa: http://localhost:${port}`));
  })
  .catch((e) => {
    console.error('Nie udało się przygotować bazy danych:', e.message);
    process.exit(1);
  });
