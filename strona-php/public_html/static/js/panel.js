(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name=csrf]') || {}).content;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };

  // Menu na telefonie
  var burger = $('.pn-burger');
  if (burger) burger.addEventListener('click', function () { $('.pn-side').classList.toggle('is-open'); });

  // Potwierdzenie usuwania
  $$('form[data-confirm]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); }); });

  // Filtry wysyłane od razu po zmianie i drukowanie
  $$('[data-autosubmit]').forEach(function (el) { el.addEventListener('change', function () { el.form.submit(); }); });
  $$('[data-print]').forEach(function (el) { el.addEventListener('click', function () { window.print(); }); });

  // Zaznacz wszystkie
  var all = $('[data-all]');
  if (all) all.addEventListener('change', function () { $$('input[name=ids]').forEach(function (c) { c.checked = all.checked; }); });

  // Zakładki języków: kliknięcie przełącza wszystkie pola naraz
  function showLang(l) {
    $$('[data-i18n]').forEach(function (box) {
      $$('.pn-langs button', box).forEach(function (b) { b.setAttribute('aria-selected', b.dataset.lang === l ? 'true' : 'false'); });
      $$('.pn-lang-pane', box).forEach(function (p) { p.hidden = p.dataset.pane !== l; });
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-i18n] .pn-langs button');
    if (b) showLang(b.dataset.lang);
  });

  // Wysyłanie plików
  // Zdjęcia wysyłamy po jednym, żeby nie przekroczyć limitów serwera (rozmiar żądania, czas).
  // Kadr zdjęcia w pionie: podgląd na żywo
  $$('[data-focus]').forEach(function (inp) {
    var img = document.querySelector('[data-focus-img]'), out = document.querySelector('[data-focus-val]');
    function upd() { img.style.objectPosition = '50% ' + inp.value + '%'; if (out) out.textContent = inp.value + '%'; }
    inp.addEventListener('input', upd); upd();
  });

  // „Kadr” z formularza: zdjęcie otwiera się w nowej karcie z przyciskiem powrotu do tej strony
  document.addEventListener('click', function (e) {
    var a = e.target.closest('.pn-thumb-crop, [data-crop]');
    if (a) a.href = a.href.split('?')[0].split('#')[0] + '?wroc=' + encodeURIComponent(location.pathname) + '#kadr';
    var b = e.target.closest('[data-back-close]');
    // Karta otwarta z edytora: zamknij ją, edytor z niezapisanymi zmianami czeka w poprzedniej karcie
    if (b && window.opener && !window.opener.closed) { e.preventDefault(); window.close(); }
  });

  // Lista: zaznacz wszystkie (zbiorcza zmiana)
  $$('[data-bulk-all]').forEach(function (all) {
    all.addEventListener('change', function () { $$('[data-bulk-id]').forEach(function (c) { c.checked = all.checked; }); });
  });

  // Podkatalog na serwerze: dział (data-upload-dir na formularzu), rok z daty w formularzu i adres galerii.
  function uploadHints(fd) {
    var f = document.querySelector('[data-upload-dir]');
    if (!f) return;
    fd.append('section', f.dataset.uploadDir);
    var d = f.querySelector('[name=starts_at], [name=published_at]');
    fd.append('date', d && d.value ? d.value : '');
    var sl = f.querySelector('[name=slug]');
    fd.append('slug', f.dataset.uploadSlug || (sl && sl.value ? sl.value : ''));
  }
  function uploadOne(url, file, onProgress) {
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('files[]', file);
    uploadHints(fd);
    return new Promise(function (resolve, reject) {
      var x = new XMLHttpRequest();
      x.open('POST', url);
      x.setRequestHeader('Accept', 'application/json');
      x.setRequestHeader('X-CSRF-Token', csrf);
      x.upload.onprogress = function (e) { if (e.lengthComputable && onProgress) onProgress(e.loaded / e.total); };
      x.onload = function () {
        var r = null;
        try { r = JSON.parse(x.responseText); } catch (err) { r = null; }
        if (x.status === 413 || !r) return resolve({ saved: [], failed: [file.name + (x.status === 413 ? ' (za duży plik)' : '')] });
        if (x.status >= 400) return reject(new Error(r.error || 'Błąd'));
        resolve(r);
      };
      x.onerror = function () { reject(new Error('Błąd sieci')); };
      x.send(fd);
    });
  }
  function upload(url, files, onProgress) {
    var list = [].slice.call(files), out = { saved: [], failed: [] }, i = 0;
    function next() {
      if (i >= list.length) return Promise.resolve(out);
      var n = i;
      return uploadOne(url, list[i++], function (p) { if (onProgress) onProgress(Math.round((n + p) / list.length * 100), n + 1, list.length); })
        .then(function (r) { out.saved = out.saved.concat(r.saved || []); out.failed = out.failed.concat(r.failed || []); return next(); });
    }
    return next();
  }

  // Przyciski, które długo pracują (np. import): pokaż komunikat i zablokuj ponowne kliknięcie
  $$('form[data-busy]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (e.defaultPrevented) return; var b = f.querySelector('button[type=submit]'); if (b) { b.disabled = true; b.textContent = f.dataset.busy; } });
  });

  // Pola wyboru: zaznacz / odznacz wszystkie
  $$('[data-checks-all],[data-checks-none]').forEach(function (b) {
    b.addEventListener('click', function () {
      var box = b.parentNode.nextElementSibling, on = b.hasAttribute('data-checks-all');
      $$('input[type=checkbox]', box).forEach(function (c) { c.checked = on; });
    });
  });

  // Stronicowanie: przejście do wpisanego numeru strony (zachowuje wyszukiwanie i filtry)
  $$('form[data-pager-go]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var inp = f.querySelector('input'), max = Number(inp.max) || 1;
      var n = Math.min(max, Math.max(1, parseInt(inp.value, 10) || 1));
      location.href = f.dataset.pagerGo + n;
    });
  });

  // Biblioteka zdjęć w okienku
  var picker = $('[data-picker]');
  var pickCb = null, pickMany = false, pickPage = 1, pickPages = 1, picked = [];
  function pickBtn(label, page, title, cls) {
    var b = document.createElement('button');
    b.type = 'button'; b.textContent = label; if (title) b.title = title;
    if (cls) b.className = cls;
    if (page === null) { b.disabled = true; if (!cls) b.className = 'is-off'; } else b.dataset.page = page;
    return b;
  }
  function pickGap() { var g = document.createElement('span'); g.className = 'is-gap'; g.textContent = '…'; return g; }
  function renderPickPager() {
    var nav = $('[data-pager]', picker); nav.innerHTML = '';
    if (pickPages <= 1) return;
    var p = pickPage, n = pickPages;
    nav.appendChild(pickBtn('«', p > 1 ? 1 : null, 'Pierwsza strona'));
    nav.appendChild(pickBtn('‹', p > 1 ? p - 1 : null, 'Poprzednia strona'));
    var from = Math.max(1, p - 2), to = Math.min(n, p + 2);
    if (from > 1) { nav.appendChild(pickBtn('1', 1)); if (from > 2) nav.appendChild(pickGap()); }
    for (var i = from; i <= to; i++) nav.appendChild(i === p ? pickBtn(String(i), null, '', 'is-on') : pickBtn(String(i), i));
    if (to < n) { if (to < n - 1) nav.appendChild(pickGap()); nav.appendChild(pickBtn(String(n), n)); }
    nav.appendChild(pickBtn('›', p < n ? p + 1 : null, 'Następna strona'));
    nav.appendChild(pickBtn('»', p < n ? n : null, 'Ostatnia strona'));
    var go = document.createElement('span'); go.className = 'pn-pager-go';
    go.innerHTML = '<label>Strona ' + p + ' z ' + n + '. Przejdź do <input class="pn-in" type="number" min="1" max="' + n + '" value="' + p + '"></label><button type="button" class="pn-btn" data-go>Idź</button>';
    nav.appendChild(go);
  }
  function goPick(n) { pickPage = Math.min(pickPages, Math.max(1, n || 1)); loadPicker(false); }
  function loadPicker(reset) {
    if (reset) pickPage = 1;
    var q = $('[data-search]', picker).value;
    fetch('/panel/media.json?strona=' + pickPage + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      $('[data-grid]', picker).innerHTML = '';
      pickPage = d.p; pickPages = d.pages;
      d.items.forEach(function (m) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'pn-grid-item'; b.dataset.id = m.id; b.dataset.url = m.url;
        b.innerHTML = '<img src="' + m.url + '" alt="" loading="lazy"><span></span>';
        b.querySelector('span').textContent = m.name;
        if (picked.some(function (x) { return x.id === Number(m.id); })) b.classList.add('is-picked');
        $('[data-grid]', picker).appendChild(b);
      });
      renderPickPager();
      $('[data-grid]', picker).scrollTop = 0;
    });
  }
  function openPicker(many, cb) {
    pickCb = cb; pickMany = many; picked = [];
    $('[data-done]', picker).hidden = !many;
    picker.hidden = false; loadPicker(true);
  }
  if (picker) {
    $('[data-close]', picker).addEventListener('click', function () { picker.hidden = true; });
    var pnav = $('[data-pager]', picker);
    pnav.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      if (b.dataset.page) goPick(Number(b.dataset.page));
      else if (b.hasAttribute('data-go')) goPick(parseInt($('input', pnav).value, 10));
    });
    pnav.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); goPick(parseInt(e.target.value, 10)); } });
    var t; $('[data-search]', picker).addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { loadPicker(true); }, 300); });
    $('[data-grid]', picker).addEventListener('click', function (e) {
      var b = e.target.closest('.pn-grid-item'); if (!b) return;
      var item = { id: Number(b.dataset.id), url: b.dataset.url };
      if (!pickMany) { picker.hidden = true; pickCb([item]); return; }
      b.classList.toggle('is-picked');
      if (b.classList.contains('is-picked')) picked.push(item); else picked = picked.filter(function (p) { return p.id !== item.id; });
    });
    $('[data-done]', picker).addEventListener('click', function () { picker.hidden = true; pickCb(picked); });
  }

  // Pole „jedno zdjęcie”
  $$('[data-image]').forEach(function (box) {
    var input = $('input[type=hidden]', box), prev = $('.pn-img-prev', box);
    var crop = $('[data-crop]', box);
    var set = function (m) { input.value = m ? m.id : ''; prev.innerHTML = m ? '<img src="' + m.url + '" alt="">' : '<span>Brak zdjęcia</span>'; if (crop) { crop.hidden = !m; if (m) crop.href = '/panel/media/' + m.id + '#kadr'; } };
    $('[data-pick]', box).addEventListener('click', function () { openPicker(false, function (l) { set(l[0]); }); });
    $('[data-clear]', box).addEventListener('click', function () { set(null); });
    $('[data-upload]', box).addEventListener('change', function (e) {
      prev.innerHTML = '<span>Wgrywam…</span>';
      upload('/panel/media/upload', e.target.files).then(function (r) { set(r.saved[0]); }).catch(function (err) { prev.innerHTML = '<span>' + err.message + '</span>'; });
    });
  });

  // Kadr portretu (np. osoba w Ludziach): podgląd w proporcjach karty, zdjęcie z pola obok
  $$('[data-pfocus]').forEach(function (box) {
    var form = box.closest('form'), frame = $('.pn-pfocus-box', box);
    var ins = {}; $$('[data-pfocus-in]', box).forEach(function (i) { ins[i.dataset.pfocusIn] = i; });
    var src = form && form.querySelector('[name="' + box.dataset.pfocus + '"]');
    var prev = src && src.closest('[data-image]') ? $('.pn-img-prev', src.closest('[data-image]')) : null;
    var none = $('[data-pfocus-none]', box);
    function upd() {
      var x = ins.x.value, img = $('img', frame);
      if (img) {
        img.style.objectPosition = x + '% 50%';
        var check = function () { var fr = frame.clientWidth / frame.clientHeight; var tight = img.naturalWidth / img.naturalHeight <= fr + 0.01; none.hidden = !tight; ins.x.disabled = tight; if (tight) { ins.x.value = 50; img.style.objectPosition = '50% 50%'; $$('[data-pfocus-out]', box).forEach(function (o) { o.textContent = '50%'; }); } };
        if (img.complete && img.naturalWidth) check(); else img.onload = check;
      } else { none.hidden = true; ins.x.disabled = false; }
      $$('[data-pfocus-out]', box).forEach(function (o) { o.textContent = ins[o.dataset.pfocusOut].value + '%'; });
    }
    function sync() { var i = prev && $('img', prev); frame.innerHTML = i ? '<img src="' + i.getAttribute('src') + '" alt="">' : '<span>Najpierw wybierz zdjęcie</span>'; upd(); }
    Object.keys(ins).forEach(function (k) { ins[k].addEventListener('input', upd); });
    $('[data-pfocus-reset]', box).addEventListener('click', function () { ins.x.value = 50; upd(); });
    if (prev) new MutationObserver(sync).observe(prev, { childList: true });
    // Przeciąganie zdjęcia w podglądzie myszą lub palcem (tylko w poziomie)
    var drag = null;
    frame.style.cursor = 'grab'; frame.style.touchAction = 'none';
    frame.addEventListener('pointerdown', function (e) { if (!$('img', frame) || ins.x.disabled) return; drag = { x: e.clientX, vx: +ins.x.value }; frame.setPointerCapture(e.pointerId); frame.style.cursor = 'grabbing'; });
    frame.addEventListener('pointermove', function (e) {
      if (!drag) return;
      var r = frame.getBoundingClientRect();
      ins.x.value = Math.max(0, Math.min(100, Math.round(drag.vx - (e.clientX - drag.x) / r.width * 100)));
      upd();
    });
    ['pointerup', 'pointercancel'].forEach(function (ev) { frame.addEventListener(ev, function () { drag = null; frame.style.cursor = 'grab'; }); });
    upd();
  });

  // Przeciąganie miniaturek
  function sortable(list, onChange) {
    var drag = null;
    list.addEventListener('dragstart', function (e) { drag = e.target.closest('.pn-thumb'); if (drag) drag.classList.add('is-drag'); });
    list.addEventListener('dragend', function () { if (drag) drag.classList.remove('is-drag'); drag = null; onChange(); });
    list.addEventListener('dragover', function (e) {
      e.preventDefault();
      var over = e.target.closest('.pn-thumb');
      if (!drag || !over || over === drag) return;
      var r = over.getBoundingClientRect();
      list.insertBefore(drag, (e.clientX - r.left) > r.width / 2 ? over.nextSibling : over);
    });
    list.addEventListener('click', function (e) { var b = e.target.closest('[data-remove]'); if (b) { b.closest('.pn-thumb').remove(); onChange(); } });
  }
  function thumb(m) {
    var d = document.createElement('div');
    d.className = 'pn-thumb'; d.dataset.id = m.id; d.draggable = true;
    d.innerHTML = '<img src="' + m.url + '" alt=""><a class="pn-thumb-crop" href="/panel/media/' + m.id + '#kadr" target="_blank" rel="opener" title="Ustaw kadr">Kadr</a><button type="button" data-remove aria-label="Usuń">×</button>';
    return d;
  }

  // Pole „wiele zdjęć” (np. slider)
  $$('[data-images]').forEach(function (box) {
    var input = $('input[type=hidden]', box), list = $('[data-sortable]', box);
    var sync = function () { input.value = $$('.pn-thumb', list).map(function (t) { return t.dataset.id; }).join(','); };
    sortable(list, sync);
    $('[data-pick-many]', box).addEventListener('click', function () { openPicker(true, function (l) { l.forEach(function (m) { list.appendChild(thumb(m)); }); sync(); }); });
    $('[data-upload-many]', box).addEventListener('change', function (e) {
      upload('/panel/media/upload', e.target.files).then(function (r) { r.saved.forEach(function (m) { list.appendChild(thumb(m)); }); sync(); }).catch(function (err) { alert(err.message); });
    });
  });

  // Galeria: kolejność, usuwanie, dodawanie z biblioteki
  var gform = $('[data-gallery]');
  if (gform) {
    var glist = $('[data-sortable]', gform);
    sortable(glist, function () {});
    gform.addEventListener('submit', function () {
      gform.elements.order.value = $$('.pn-thumb:not([data-new])', glist).map(function (t) { return t.dataset.id; }).join(',');
      gform.elements.add.value = $$('.pn-thumb[data-new]', glist).map(function (t) { return t.dataset.id; }).join(',');
    });
    $('[data-pick-gallery]', gform).addEventListener('click', function () {
      openPicker(true, function (l) { l.forEach(function (m) { var t = thumb(m); t.dataset.new = '1'; glist.appendChild(t); }); });
    });
  }

  // Strefa „przeciągnij zdjęcia”
  $$('[data-drop]').forEach(function (zone) {
    var prog = $('.pn-progress', zone), input = $('input[type=file]', zone);
    var send = function (files) {
      if (!files.length) return;
      prog.hidden = false; prog.textContent = 'Wgrywam ' + files.length + ' plików…';
      upload(zone.dataset.drop, files, function (p, n, all) { prog.textContent = 'Wgrywam ' + n + ' z ' + all + '… ' + p + '%'; })
        .then(function (r) { prog.textContent = 'Gotowe: ' + r.saved.length + (r.failed.length ? '. Nie udało się: ' + r.failed.join(', ') : ''); setTimeout(function () { location.reload(); }, 600); })
        .catch(function (err) { prog.textContent = err.message; });
    };
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('is-over'); });
    zone.addEventListener('dragleave', function () { zone.classList.remove('is-over'); });
    zone.addEventListener('drop', function (e) { e.preventDefault(); zone.classList.remove('is-over'); send(e.dataTransfer.files); });
    if (input) input.addEventListener('change', function () { send(input.files); });
  });

  // Edytor tekstu (Quill)
  window.addEventListener('load', function () {
    if (!window.Quill) return;
    $$('.pn-rte').forEach(function (el) {
      var src = el.parentNode.querySelector('textarea[name="' + el.dataset.rte + '"]');
      var q = new window.Quill(el, {
        theme: 'snow',
        modules: { toolbar: { container: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline'], ['link', 'blockquote'], [{ list: 'ordered' }, { list: 'bullet' }], ['image', 'video'], ['clean']],
          handlers: { image: function () { var qq = this.quill; openPicker(false, function (l) { var range = qq.getSelection(true); qq.insertEmbed(range.index, 'image', l[0].url.replace('-sm.webp', '-md.webp')); }); } } } },
      });
      if (src.value) q.clipboard.dangerouslyPasteHTML(src.value);
      var sync = function () { src.value = q.root.innerHTML === '<p><br></p>' ? '' : q.root.innerHTML; };
      q.on('text-change', sync);
      el.closest('form').addEventListener('submit', sync);
    });
  });
})();
