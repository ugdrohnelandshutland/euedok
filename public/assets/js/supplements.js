/* EÜDOK – Zusatzprotokolle: Vorschau mit Feldrahmen (Ausfüllen und Einstellungen), Pflichtprüfung, Dialoge im Bericht. */
(function () {
  'use strict';

  function all(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  /* ---- Bericht: Vorlagen wählen, Senden ---- */
  document.addEventListener('click', function (ev) {
    var pick = ev.target.closest('[data-pick]');
    var send = ev.target.closest('[data-send]');
    if (pick) show(document.getElementById('supp-pick'), pick);
    if (send) {
      var dlg = document.getElementById('supp-send');
      ['file', 'to', 'subject'].forEach(function (k) { dlg.querySelector('[name="' + k + '"]').value = send.getAttribute('data-' + k); });
      dlg.querySelector('[data-att]').textContent = send.getAttribute('data-file');
      show(dlg, send);
    }
    if (ev.target.closest('[data-x]') || (ev.target.classList && ev.target.classList.contains('dlg-bg'))) hide();
  });
  var opened = null, opener = null;
  function show(el, from) {
    opened = el;
    opener = from;
    el.hidden = false;
    var f = el.querySelector('input:not([type=hidden]),a,button');
    if (f) f.focus();
  }
  function hide() {
    if (!opened) return;
    opened.hidden = true;
    opened = null;
    opener.focus();
  }
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') hide(); });

  /* ---- Vorschau ---- */
  var root = document.querySelector('[data-supp]');
  if (!root) return;
  var cfg = JSON.parse(root.getAttribute('data-supp'));
  var settings = root.hasAttribute('data-editor');
  var form = settings ? root : root.querySelector('form');
  var views = []; // je Vorschau die Seitenrahmen
  var current = null;

  function row(key) { return root.querySelector('[data-key="' + key + '"]'); }

  function value(key) {
    var f = row(key);
    if (!f) return '';
    var c = f.querySelector('input[type=checkbox]');
    if (c) {
      var on = f.querySelector('input:checked');
      return on ? on.value : '';
    }
    var i = f.querySelector('input,textarea,select');
    var v = i ? i.value : '';
    return i && i.type === 'date' && v ? v.split('-').reverse().join('.') : v;
  }

  // Rahmen der Elemente aus der Vorlage plus der von Hand angelegten Felder (mm → Anteile)
  function boxes() {
    var manual = settings ? all('[data-manual]', root).filter(function (r) { return !r.hidden; }).map(function (r) {
      var n = function (k) { var i = r.querySelector('[name$="[' + k + ']"]'); return i ? parseFloat(i.value) || 0 : 0; };
      return { key: r.getAttribute('data-key'), page: n('page') || 1, x: n('x'), y: n('y'), w: n('w'), size: n('size') || 11, art: r.querySelector('select[name$="[art]"]').value };
    }) : cfg.manual;
    return cfg.boxes.concat(manual.map(function (f) {
      var p = cfg.pages[f.page - 1] || cfg.pages[0];
      var wmm = p[0] / 72 * 25.4, hmm = p[1] / 72 * 25.4, size = +f.size, multi = f.art === 'multi';
      var w = +f.w || Math.max(5, wmm - f.x - 5);
      return { key: f.key, page: +f.page, multi: multi, size: size, opt: null, box: [f.x / wmm, f.y / hmm, w / wmm, size * 0.3528 * 1.25 * (multi ? 3 : 1) / hmm] };
    }));
  }

  function paint() {
    var list = boxes();
    views.forEach(function (pages) {
      pages.forEach(function (el, n) {
        all('.zp-box', el).forEach(function (b) { b.remove(); });
        list.forEach(function (b) {
          if (b.page !== n + 1) return;
          var btn = document.createElement('button');
          var r = row(b.key);
          var v = settings ? '' : value(b.key);
          var text = b.opt === null || b.opt === undefined ? v : (v === b.opt ? '✔' : '');
          btn.type = 'button';
          btn.tabIndex = -1;
          btn.setAttribute('aria-hidden', 'true');
          btn.className = 'zp-box' + (b.opt ? ' c' : b.multi ? ' m' : '') + (current === b.key ? ' cur' : '')
            + (!settings && r && r.hasAttribute('data-req') && !v ? ' open' : '') + (text && b.pre ? ' pre' : '');
          btn.style.cssText = 'left:' + b.box[0] * 100 + '%;top:' + b.box[1] * 100 + '%;width:' + b.box[2] * 100 + '%;height:' + b.box[3] * 100 + '%';
          if (!b.opt) btn.style.fontSize = b.size / cfg.pages[n][0] * 100 + 'cqw';
          if (b.comb) { // ein Zeichen je Kasten
            if (text.length > b.comb) text = text.replace(/[.:]/g, '');
            btn.style.padding = 0;
            text.slice(0, b.comb).split('').forEach(function (c) {
              var s = document.createElement('span');
              s.style.cssText = 'flex:0 0 ' + 100 / b.comb + '%;text-align:center';
              s.textContent = c;
              btn.appendChild(s);
            });
          } else btn.textContent = text;
          btn.addEventListener('click', function () { pick(b.key); });
          el.appendChild(btn);
        });
      });
    });
  }

  function pick(key) {
    var r = row(key);
    if (!r) return;
    current = key;
    r.scrollIntoView({ block: 'center' });
    var i = r.querySelector('input:not([type=hidden]),textarea,select');
    if (i) i.focus({ preventScroll: true });
    paint();
  }

  function render(box) {
    var ctl = null, stop = false;
    window.EUEDOK.loadPdf().then(function () {
      if (stop) return;
      ctl = window.EUEDOK.pdf.render(box, cfg.pdf, function (pages) { views.push(pages); paint(); });
    }, function () { box.textContent = 'Die PDF-Anzeige konnte nicht geladen werden.'; });
    return function () {
      stop = true;
      if (ctl) ctl.destroy();
      views = views.filter(function (p) { return p.length && p[0].isConnected; });
    };
  }

  // Seitliche Vorschau erst laden, wenn sie sichtbar ist (am Handy ausgeblendet)
  var side = root.querySelector('[data-preview]');
  var sideOn = false;
  function lazySide() {
    if (side && !sideOn && side.offsetParent) {
      sideOn = true;
      render(side);
    }
  }
  window.addEventListener('resize', lazySide);
  lazySide();

  function counter() {
    var open = root.querySelector('[data-open]');
    if (!open) return;
    var n = all('[data-req]', root).filter(function (f) { return !value(f.getAttribute('data-key')); }).length;
    var span = document.createElement('span');
    span.className = 'bd ' + (n ? 'wa' : 'ok');
    span.textContent = n ? n + ' offen' : 'vollständig';
    open.replaceChildren(span);
  }

  function changed(ev) {
    var f = ev.target.closest('[data-key]');
    if (!f) return;
    var c = ev.target;
    if (!settings && c.type === 'checkbox') { // Auswahl: höchstens eine, erneutes Antippen hebt auf
      if (c.checked) all('input', f).forEach(function (o) { if (o !== c) o.checked = false; });
      all('.zp-chip', f).forEach(function (l) { l.classList.toggle('on', l.querySelector('input').checked); });
    }
    if (value(f.getAttribute('data-key'))) f.classList.remove('zp-miss');
    var err = root.querySelector('[data-err]');
    if (err && !root.querySelector('.zp-miss')) err.hidden = true;
    if (settings) {
      var fixed = f.querySelector('[data-fixed]');
      if (fixed) fixed.hidden = f.querySelector('select[name$="[source]"]').value !== 'fixed';
    }
    current = f.getAttribute('data-key');
    counter();
    paint();
  }
  form.addEventListener('input', changed);
  form.addEventListener('change', changed);
  form.addEventListener('focusin', function (ev) {
    var f = ev.target.closest('[data-key]');
    if (f && current !== f.getAttribute('data-key')) { current = f.getAttribute('data-key'); paint(); }
  });
  form.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-remove-field]')) setTimeout(paint, 0);
  });

  if (settings) return;
  counter();

  // Pflichtprüfung im Browser (der Server prüft erneut); läuft vor der Sperre aus app.js
  form.addEventListener('submit', function (ev) {
    var miss = all('[data-req]', form).filter(function (f) { return !value(f.getAttribute('data-key')); });
    all('[data-req]', form).forEach(function (f) { f.classList.toggle('zp-miss', miss.indexOf(f) >= 0); });
    if (!miss.length) return;
    ev.preventDefault();
    var box = root.querySelector('[data-err]');
    box.querySelector('span').textContent = miss.length === 1 ? 'Es fehlt noch 1 Angabe.' : 'Es fehlen noch ' + miss.length + ' Angaben.';
    box.hidden = false;
    pick(miss[0].getAttribute('data-key'));
  });

  var dlg = root.querySelector('[data-pvd]');
  var close = null;
  root.querySelector('[data-pv]').addEventListener('click', function () {
    dlg.showModal();
    close = render(dlg.querySelector('.pvd-body'));
  });
  dlg.querySelector('[data-close]').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('close', function () { if (close) close(); close = null; });
})();
