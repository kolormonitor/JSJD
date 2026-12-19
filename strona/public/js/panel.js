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
  function upload(url, files, onProgress) {
    var fd = new FormData();
    fd.append('_csrf', csrf);
    [].forEach.call(files, function (f) { fd.append('files', f); });
    return new Promise(function (resolve, reject) {
      var x = new XMLHttpRequest();
      x.open('POST', url);
      x.setRequestHeader('Accept', 'application/json');
      x.setRequestHeader('X-CSRF-Token', csrf);
      x.upload.onprogress = function (e) { if (e.lengthComputable && onProgress) onProgress(Math.round(e.loaded / e.total * 100)); };
      x.onload = function () { try { var r = JSON.parse(x.responseText); if (x.status >= 400) reject(new Error(r.error || 'Błąd')); else resolve(r); } catch (err) { reject(err); } };
      x.onerror = function () { reject(new Error('Błąd sieci')); };
      x.send(fd);
    });
  }

  // Biblioteka zdjęć w okienku
  var picker = $('[data-picker]');
  var pickCb = null, pickMany = false, pickPage = 1, picked = [];
  function loadPicker(reset) {
    if (reset) { pickPage = 1; $('[data-grid]', picker).innerHTML = ''; }
    var q = $('[data-search]', picker).value;
    fetch('/panel/media.json?strona=' + pickPage + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      d.items.forEach(function (m) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'pn-grid-item'; b.dataset.id = m.id; b.dataset.url = m.url;
        b.innerHTML = '<img src="' + m.url + '" alt="" loading="lazy"><span></span>';
        b.querySelector('span').textContent = m.name;
        $('[data-grid]', picker).appendChild(b);
      });
      $('[data-more]', picker).hidden = d.p >= d.pages;
    });
  }
  function openPicker(many, cb) {
    pickCb = cb; pickMany = many; picked = [];
    $('[data-done]', picker).hidden = !many;
    picker.hidden = false; loadPicker(true);
  }
  if (picker) {
    $('[data-close]', picker).addEventListener('click', function () { picker.hidden = true; });
    $('[data-more]', picker).addEventListener('click', function () { pickPage++; loadPicker(false); });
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
    var set = function (m) { input.value = m ? m.id : ''; prev.innerHTML = m ? '<img src="' + m.url + '" alt="">' : '<span>Brak zdjęcia</span>'; };
    $('[data-pick]', box).addEventListener('click', function () { openPicker(false, function (l) { set(l[0]); }); });
    $('[data-clear]', box).addEventListener('click', function () { set(null); });
    $('[data-upload]', box).addEventListener('change', function (e) {
      prev.innerHTML = '<span>Wgrywam…</span>';
      upload('/panel/media/upload', e.target.files).then(function (r) { set(r.saved[0]); }).catch(function (err) { prev.innerHTML = '<span>' + err.message + '</span>'; });
    });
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
    d.innerHTML = '<img src="' + m.url + '" alt=""><button type="button" data-remove aria-label="Usuń">×</button>';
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
      upload(zone.dataset.drop, files, function (p) { prog.textContent = p < 100 ? 'Wgrywam… ' + p + '%' : 'Zmniejszam zdjęcia…'; })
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
