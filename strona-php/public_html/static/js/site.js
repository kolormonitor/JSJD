(function () {
  'use strict';
  // Menu na telefonie
  var burger = document.querySelector('.jh-burger');
  var panel = document.getElementById('jh-menu');
  if (burger && panel) burger.addEventListener('click', function () {
    var open = panel.hasAttribute('hidden');
    if (open) panel.removeAttribute('hidden'); else panel.setAttribute('hidden', '');
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.querySelector('.jh-bar').classList.toggle('jh-solid', open || !document.body.classList.contains('is-home'));
  });

  // Slider: losowa kolejność przy każdym otwarciu (zrobiona na serwerze), zmiana co 7 s
  var slides = [].slice.call(document.querySelectorAll('.hero-slide'));
  var dots = [].slice.call(document.querySelectorAll('.hero-dots button'));
  if (slides.length > 1) {
    var idx = 0, timer;
    var show = function (i) {
      idx = (i + slides.length) % slides.length;
      slides.forEach(function (s, j) { s.classList.toggle('is-on', j === idx); s.style.opacity = j === idx ? 1 : 0; });
      dots.forEach(function (d, j) { d.classList.toggle('is-on', j === idx); });
      clearInterval(timer);
      // Slajd z transmisją: bez automatycznego przewijania, a po przejściu dalej pauza filmu.
      var f = document.querySelector('.hero-live iframe');
      if (f && !slides[idx].classList.contains('hero-live')) { try { f.contentWindow.postMessage('{"event":"command","func":"pauseVideo","args":[]}', '*'); } catch (e) {} }
      if (!document.querySelector('.hero-live')) timer = setInterval(function () { show(idx + 1); }, 7000);
    };
    dots.forEach(function (d, j) { d.addEventListener('click', function () { show(j); }); });
    var prev = document.querySelector('.hero-prev'), next = document.querySelector('.hero-next');
    if (prev) prev.addEventListener('click', function () { show(idx - 1); });
    if (next) next.addEventListener('click', function () { show(idx + 1); });
    show(0);
  }

  // Odliczanie do koncertu
  var cd = document.querySelector('[data-countdown]');
  if (cd && cd.dataset.countdown) {
    var target = new Date(cd.dataset.countdown).getTime();
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var tick = function () {
      var ms = Math.max(0, target - Date.now());
      cd.querySelector('[data-u=d]').textContent = Math.floor(ms / 86400000);
      cd.querySelector('[data-u=h]').textContent = pad(Math.floor(ms / 3600000) % 24);
      cd.querySelector('[data-u=m]').textContent = pad(Math.floor(ms / 60000) % 60);
      cd.querySelector('[data-u=s]').textContent = pad(Math.floor(ms / 1000) % 60);
    };
    tick(); setInterval(tick, 1000);
  }

  // Filmy z YouTube w okienku
  var modal = document.querySelector('.yt-modal');
  if (modal) {
    var frame = modal.querySelector('.yt-frame'), out = modal.querySelector('.yt-out');
    var close = function () { modal.setAttribute('hidden', ''); frame.innerHTML = ''; };
    document.addEventListener('click', function (e) {
      var a = e.target.closest('[data-yt]');
      if (!a) return;
      e.preventDefault();
      var id = a.getAttribute('data-yt');
      frame.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0&playsinline=1" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen title="YouTube"></iframe>';
      out.href = 'https://www.youtube.com/watch?v=' + id;
      modal.removeAttribute('hidden');
    });
    modal.addEventListener('click', function (e) { if (e.target === modal || e.target.closest('.yt-close')) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  }

  // Stare odnośniki do darczyńców na Wesprzyj prowadzą teraz do strony Darczyńcy
  if (/\/wesprzyj\/?$/.test(location.pathname) && /^#(darczyncy|partnerzy|patroni|sponsorzy|organizator|partner-strategiczny|wspolorganizator|wspolpraca|wsparcie-koncertu|darczyncy-lista)$/.test(location.hash)) {
    location.replace(location.pathname.replace(/wesprzyj\/?$/, 'darczyncy') + (location.hash === '#darczyncy' ? '' : location.hash));
  }

  // Dawna grupa „Patroni” nazywa się teraz „Patronat medialny”
  if (/\/darczyncy\/?$/.test(location.pathname) && location.hash === '#patroni') {
    history.replaceState(null, '', location.pathname + '#patronat-medialny');
    var pm = document.getElementById('patronat-medialny');
    if (pm) { pm.scrollIntoView(); }
  }

  // Galeria: powiększenie zdjęć
  var lb = document.querySelector('.lightbox');
  var links = [].slice.call(document.querySelectorAll('[data-lb]'));
  if (lb && links.length) {
    var img = lb.querySelector('img'), cur = 0;
    var open = function (i) { cur = (i + links.length) % links.length; img.src = (links[cur].dataset.xl && Math.max(screen.width, screen.height) * (window.devicePixelRatio || 1) > 2600) ? links[cur].dataset.xl : links[cur].href; img.alt = links[cur].querySelector('img').alt; lb.removeAttribute('hidden'); };
    links.forEach(function (a, i) { a.addEventListener('click', function (e) { e.preventDefault(); open(i); }); });
    lb.querySelector('.lb-close').addEventListener('click', function () { lb.setAttribute('hidden', ''); });
    lb.querySelector('.lb-prev').addEventListener('click', function () { open(cur - 1); });
    lb.querySelector('.lb-next').addEventListener('click', function () { open(cur + 1); });
    lb.addEventListener('click', function (e) { if (e.target === lb) lb.setAttribute('hidden', ''); });
    document.addEventListener('keydown', function (e) {
      if (lb.hasAttribute('hidden')) return;
      if (e.key === 'Escape') lb.setAttribute('hidden', '');
      if (e.key === 'ArrowLeft') open(cur - 1);
      if (e.key === 'ArrowRight') open(cur + 1);
    });
  }

  // Formularz: zgoda rodzica tylko dla osób poniżej 18 lat
  var year = document.getElementById('f-birth_year');
  if (year) {
    var minorEls = [].slice.call(document.querySelectorAll('[data-minor]'));
    var upd = function () {
      var y = parseInt(year.value, 10);
      var minor = y > 1900 && (new Date().getFullYear() - y) < 18;
      minorEls.forEach(function (el) { el.classList.toggle('is-hidden', !minor); });
    };
    year.addEventListener('input', upd); upd();
  }

  // Przycisk „do góry”
  var top = document.querySelector('.to-top');
  if (top) {
    window.addEventListener('scroll', function () { top.classList.toggle('is-on', window.scrollY > 800); }, { passive: true });
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
  }

  // Kopiowanie numeru konta
  [].forEach.call(document.querySelectorAll('[data-copy]'), function (el) {
    el.addEventListener('click', function () { if (navigator.clipboard) navigator.clipboard.writeText(el.dataset.copy); });
  });
})();

// Wesprzyj: wybór kwoty
(function () {
  var btns = document.querySelectorAll('[data-mk-amt]');
  if (!btns.length) return;
  var out = document.querySelector('[data-mk-amt-out]'), custom = document.querySelector('[data-mk-custom]'), inp = document.querySelector('[data-mk-amt-in]');
  var val = document.querySelector('[data-mk-amt-val]');
  function show(v) { if (out) out.innerHTML = v ? '&nbsp;' + v + ' zł&nbsp;' : '&nbsp;'; if (val) val.value = v || ''; }
  [].forEach.call(btns, function (b) {
    b.addEventListener('click', function () {
      [].forEach.call(btns, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      var v = b.getAttribute('data-mk-amt');
      if (custom) custom.hidden = !!v;
      show(v || (inp && inp.value));
    });
  });
  if (inp) inp.addEventListener('input', function () { show(inp.value); });
})();

// Udostępnij (Transmisja)
[].forEach.call(document.querySelectorAll('[data-mk-share]'), function (b) {
  b.addEventListener('click', function () {
    var u = location.href;
    if (navigator.share) { navigator.share({ title: document.title, url: u }).catch(function () {}); return; }
    if (navigator.clipboard) navigator.clipboard.writeText(u).then(function () { b.textContent = '✓'; });
  });
});

// Płyty: wybór nośnika
[].forEach.call(document.querySelectorAll('[data-album]'), function (a) {
  var btns = a.querySelectorAll('.mk-fmt');
  [].forEach.call(btns, function (b) {
    b.addEventListener('click', function () {
      [].forEach.call(btns, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      var p = a.querySelector('[data-price]'), i = a.querySelector('input[data-id]'), l = a.querySelector('[data-link]');
      if (p) p.textContent = b.getAttribute('data-price');
      if (i) i.value = b.getAttribute('data-id');
      if (l) l.href = b.getAttribute('data-slug');
    });
  });
});

// Filtry na stronach z makiety: przyciski [data-mk-f="grupa"][data-v], elementy [data-mk-i="grupa"][data-v="a b"]
[].forEach.call(document.querySelectorAll('[data-mk-f]'), function (b) {
  b.addEventListener('click', function () {
    var g = b.getAttribute('data-mk-f'), v = b.getAttribute('data-v');
    [].forEach.call(document.querySelectorAll('[data-mk-f="' + g + '"]'), function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    [].forEach.call(document.querySelectorAll('[data-mk-i="' + g + '"]'), function (it) {
      var ok = !v || (' ' + it.getAttribute('data-v') + ' ').indexOf(' ' + v + ' ') >= 0;
      if (ok) it.removeAttribute('data-mk-hide'); else it.setAttribute('data-mk-hide', '');
    });
  });
});

// Sklep: kategorie, rok, sortowanie, „pokaż więcej”
(function () {
  var root = document.querySelector('[data-shop]');
  if (!root) return;
  var items = [].slice.call(root.querySelectorAll('[data-shop-item]'));
  var grid = items.length ? items[0].parentNode : null;
  var cats = [].slice.call(root.querySelectorAll('[data-shop-cat]'));
  var year = root.querySelector('[data-shop-year]'), sort = root.querySelector('[data-shop-sort]');
  var more = root.querySelector('[data-shop-more]'), moreWrap = root.querySelector('[data-shop-more-wrap]');
  var cat = (cats.filter(function (c) { return c.getAttribute('aria-pressed') === 'true'; })[0] || { getAttribute: function () { return ''; } }).getAttribute('data-shop-cat');
  var limit = 12;
  function word(n) { return n === 1 ? 'produkt' : (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 10 || n % 100 >= 20)) ? 'produkty' : 'produktów'; }
  function apply() {
    var y = year ? year.value : '', s = sort ? sort.value : 'new';
    var list = items.filter(function (it) {
      var c = it.getAttribute('data-cat');
      var okC = !cat || c === cat || (cat === 'cd' && c === 'cddvd') || (cat === 'dvd' && c === 'cddvd');
      return okC && (!y || it.getAttribute('data-year') === y);
    });
    list.sort(function (a, b) {
      var pa = +a.getAttribute('data-price'), pb = +b.getAttribute('data-price');
      if (s === 'asc') return pa - pb; if (s === 'desc') return pb - pa;
      return +a.getAttribute('data-i') - +b.getAttribute('data-i');
    });
    items.forEach(function (it) { it.setAttribute('data-mk-hide', ''); });
    list.forEach(function (it, i) { grid.appendChild(it); if (i < limit) it.removeAttribute('data-mk-hide'); });
    var c = root.querySelector('[data-shop-count]'), w = root.querySelector('[data-shop-word]'), l = root.querySelector('[data-shop-left]');
    if (c) c.textContent = list.length; if (w) w.textContent = word(list.length);
    var left = Math.max(0, list.length - limit);
    if (l) l.textContent = left; if (moreWrap) moreWrap.style.display = left ? 'flex' : 'none';
  }
  cats.forEach(function (b) { b.addEventListener('click', function () { cat = b.getAttribute('data-shop-cat'); limit = 12; cats.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); apply(); }); });
  if (year) year.addEventListener('change', function () { limit = 12; apply(); });
  if (sort) sort.addEventListener('change', apply);
  if (more) more.addEventListener('click', function () { limit += 12; apply(); });
  apply();
})();

// Produkt: ilość − / +
[].forEach.call(document.querySelectorAll('[data-qty]'), function (b) {
  b.addEventListener('click', function () {
    var i = b.parentNode.querySelector('input[name=qty]');
    if (i) i.value = Math.max(1, Math.min(99, (parseInt(i.value, 10) || 1) + parseInt(b.getAttribute('data-qty'), 10)));
  });
});

// Teksty: wybór pieśni, szukanie, drukowanie
(function () {
  var root = document.querySelector('[data-lyrics]');
  if (!root) return;
  var rows = [].slice.call(root.querySelectorAll('[data-song]'));
  rows.forEach(function (r) {
    r.addEventListener('click', function () {
      var id = r.getAttribute('data-song');
      rows.forEach(function (x) { x.setAttribute('aria-current', x === r ? 'true' : 'false'); });
      [].forEach.call(root.querySelectorAll('[data-song-body]'), function (a) { a.hidden = a.getAttribute('data-song-body') !== id; });
      if (window.innerWidth < 900) { var a = root.querySelector('[data-song-body="' + id + '"]'); if (a) a.scrollIntoView({ behavior: 'smooth' }); }
    });
  });
  var q = root.querySelector('[data-lyrics-q]'), empty = root.querySelector('[data-lyrics-empty]');
  if (q) q.addEventListener('input', function () {
    var v = q.value.toLowerCase().trim(), n = 0;
    var yb = root.querySelector('[data-mk-f="tx"][aria-pressed="true"]'), y = yb ? yb.getAttribute('data-v') : '';
    [].forEach.call(root.querySelectorAll('[data-lyrics-text]'), function (li) {
      var ok = (!y || li.getAttribute('data-v') === y) && (!v || li.getAttribute('data-lyrics-text').indexOf(v) >= 0);
      if (ok) { li.removeAttribute('data-mk-hide'); n++; } else li.setAttribute('data-mk-hide', '');
    });
    if (empty) empty.hidden = n > 0;
  });
  [].forEach.call(root.querySelectorAll('[data-print]'), function (b) { b.addEventListener('click', function () { window.print(); }); });
})();
