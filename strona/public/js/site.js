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
      slides.forEach(function (s, j) { s.classList.toggle('is-on', j === idx); });
      dots.forEach(function (d, j) { d.classList.toggle('is-on', j === idx); });
      clearInterval(timer); timer = setInterval(function () { show(idx + 1); }, 7000);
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

  // Galeria: powiększenie zdjęć
  var lb = document.querySelector('.lightbox');
  var links = [].slice.call(document.querySelectorAll('[data-lb]'));
  if (lb && links.length) {
    var img = lb.querySelector('img'), cur = 0;
    var open = function (i) { cur = (i + links.length) % links.length; img.src = links[cur].href; img.alt = links[cur].querySelector('img').alt; lb.removeAttribute('hidden'); };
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
