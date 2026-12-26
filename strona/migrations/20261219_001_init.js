// Pierwsza wersja bazy danych strony JSJD.
// Pola tłumaczone (np. title) przechowują JSON: {"pl": "...", "en": "...", "de": "...", "es": "..."}.

exports.up = async function (knex) {
  const long = (t, name) => t.text(name, 'longtext');
  const mid = (t, name) => t.text(name, 'mediumtext');

  await knex.schema.createTable('users', (t) => {
    t.increments('id');
    t.string('name', 120).notNullable();
    t.string('email', 190).notNullable().unique();
    t.string('password_hash', 120).notNullable();
    t.string('role', 20).notNullable().defaultTo('editor');
    t.integer('failed_attempts').notNullable().defaultTo(0);
    t.dateTime('locked_until');
    t.dateTime('last_login');
    t.string('reset_token', 64);
    t.dateTime('reset_expires');
    t.boolean('active').notNullable().defaultTo(true);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('settings', (t) => {
    t.string('key', 80).primary();
    mid(t, 'value');
  });

  await knex.schema.createTable('media', (t) => {
    t.increments('id');
    t.string('file', 190).notNullable();
    t.string('original_name', 255);
    t.integer('width');
    t.integer('height');
    t.text('alt');
    t.string('author', 120);
    t.string('folder', 80);
    t.integer('version').notNullable().defaultTo(1);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('pages', (t) => {
    t.increments('id');
    t.string('slug', 120).notNullable().unique();
    t.string('template', 40).notNullable().defaultTo('content');
    t.text('title');
    long(t, 'content');
    t.text('seo_title');
    t.text('seo_desc');
    t.string('status', 20).notNullable().defaultTo('published');
    t.integer('sort').notNullable().defaultTo(0);
    t.string('updated_by', 120);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('posts', (t) => {
    t.increments('id');
    t.string('slug', 190).notNullable().unique();
    t.text('title');
    t.text('lead');
    long(t, 'body');
    t.string('category', 60);
    t.integer('media_id').unsigned();
    t.string('image_url', 500);
    t.string('status', 20).notNullable().defaultTo('published');
    t.dateTime('published_at');
    t.string('old_url', 500);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('events', (t) => {
    t.increments('id');
    t.text('title');
    mid(t, 'description');
    t.dateTime('starts_at');
    t.dateTime('ends_at');
    t.string('place', 190);
    t.string('city', 120);
    t.string('admission', 20).defaultTo('free');
    t.string('link', 500);
    t.integer('media_id').unsigned();
    t.boolean('featured').notNullable().defaultTo(false);
    t.string('status', 20).notNullable().defaultTo('published');
    t.timestamps(true, true);
  });

  await knex.schema.createTable('people', (t) => {
    t.increments('id');
    t.string('name', 160).notNullable();
    t.string('section', 40);
    t.text('role');
    mid(t, 'bio');
    t.integer('media_id').unsigned();
    t.string('editions', 120);
    t.integer('sort').notNullable().defaultTo(0);
    t.string('status', 20).notNullable().defaultTo('published');
    t.timestamps(true, true);
  });

  await knex.schema.createTable('videos', (t) => {
    t.increments('id');
    t.text('title');
    t.string('kind', 20).notNullable().defaultTo('utwor');
    t.integer('year');
    t.string('youtube_id', 40).notNullable();
    t.integer('sort').notNullable().defaultTo(0);
    t.string('status', 20).notNullable().defaultTo('published');
    t.timestamps(true, true);
  });

  await knex.schema.createTable('galleries', (t) => {
    t.increments('id');
    t.string('slug', 160).notNullable().unique();
    t.text('title');
    t.text('description');
    t.string('author', 120);
    t.integer('year');
    t.string('status', 20).notNullable().defaultTo('published');
    t.timestamps(true, true);
  });

  await knex.schema.createTable('gallery_items', (t) => {
    t.increments('id');
    t.integer('gallery_id').unsigned().notNullable().references('galleries.id').onDelete('CASCADE');
    t.integer('media_id').unsigned().notNullable().references('media.id').onDelete('CASCADE');
    t.integer('sort').notNullable().defaultTo(0);
  });

  await knex.schema.createTable('products', (t) => {
    t.increments('id');
    t.string('slug', 190).notNullable().unique();
    t.text('name');
    mid(t, 'description');
    t.string('category', 40);
    t.string('format', 40);
    t.integer('year');
    t.integer('price').notNullable().defaultTo(0); // w groszach
    t.integer('stock'); // null = bez limitu
    t.integer('media_id').unsigned();
    t.string('image_url', 500);
    t.boolean('active').notNullable().defaultTo(true);
    t.integer('sort').notNullable().defaultTo(0);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('orders', (t) => {
    t.increments('id');
    t.string('number', 20).notNullable().unique();
    t.string('token', 64).notNullable();
    t.string('status', 20).notNullable().defaultTo('new');
    t.string('name', 160);
    t.string('email', 190);
    t.string('phone', 40);
    t.string('street', 190);
    t.string('zip', 20);
    t.string('city', 120);
    t.string('country', 60);
    t.string('shipping', 40);
    t.integer('shipping_cost').notNullable().defaultTo(0);
    t.integer('items_total').notNullable().defaultTo(0);
    t.integer('total').notNullable().defaultTo(0);
    t.string('payment', 40);
    t.text('notes');
    t.string('lang', 5);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('order_items', (t) => {
    t.increments('id');
    t.integer('order_id').unsigned().notNullable().references('orders.id').onDelete('CASCADE');
    t.integer('product_id').unsigned();
    t.string('name', 255);
    t.integer('price').notNullable();
    t.integer('qty').notNullable();
  });

  await knex.schema.createTable('recruitments', (t) => {
    t.increments('id');
    t.string('name', 190).notNullable();
    t.string('form', 30).notNullable(); // chor | orkiestra | wolontariusz | akredytacja
    t.date('until');
    t.boolean('open').notNullable().defaultTo(true);
    t.integer('limit');
    t.string('notify_email', 190);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('submissions', (t) => {
    t.increments('id');
    t.string('form', 30).notNullable();
    t.integer('recruitment_id').unsigned();
    t.string('first_name', 120);
    t.string('last_name', 120);
    t.string('email', 190);
    long(t, 'data');
    t.string('status', 20).notNullable().defaultTo('new');
    t.string('lang', 5);
    t.timestamps(true, true);
  });

  await knex.schema.createTable('activity', (t) => {
    t.increments('id');
    t.string('what', 255);
    t.string('section', 60);
    t.string('who', 120);
    t.dateTime('created_at').defaultTo(knex.fn.now());
  });
};

exports.down = async function (knex) {
  for (const t of ['activity', 'submissions', 'recruitments', 'order_items', 'orders', 'products',
    'gallery_items', 'galleries', 'videos', 'people', 'events', 'posts', 'pages', 'media', 'settings', 'users']) {
    await knex.schema.dropTableIfExists(t);
  }
};
