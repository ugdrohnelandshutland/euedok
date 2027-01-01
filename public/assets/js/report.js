/* EÜDOK – Berichtsformular: Auswahl per Antippen, Autosave (Server + Gerät), Divera, Abschließen */
(function () {
  'use strict';

  var cfgEl = document.getElementById('cfg');
  if (!cfgEl) return;
  var cfg = JSON.parse(cfgEl.textContent);
  var R = cfg.report;
  var api = function (a, p) { return window.EUEDOK.api(a, p, cfg.urls.api); };
  var toast = function (t, k) { window.EUEDOK.toast(t, k); };
  var $ = function (id) { return document.getElementById(id); };
  // an Nummer UND Anlegezeitpunkt gebunden: eine nach dem Löschen neu vergebene Nummer holt keine alten Eingaben zurück
  var LS_KEY = 'euedok-draft-' + cfg.number + '-' + ((R.history && R.history[0] && R.history[0].at) || '');
  var LS_PERSON = 'euedok-created-by';
  var wide = window.matchMedia('(min-width:1000px)');

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function ic(name, cls) { return '<svg class="i ' + (cls || '') + '" aria-hidden="true"><use href="' + cfg.urls.sprite + '#i-' + name + '"/></svg>'; }
  function initials(name) {
    var p = String(name).split(/[\s,]+/).filter(Boolean);
    if (name.indexOf(',') > -1 && p.length > 1) return (p[1][0] + p[0][0]).toUpperCase();
    return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function localIso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  function fmtDt(iso) { if (!iso) return ''; var d = new Date(iso); return pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  function isReq(f) { return cfg.required.indexOf(f) > -1; }
  // abweichende Zeit (from/to) nur übernehmen, wenn gesetzt – sonst keine leeren Schlüssel
  function withTimes(o, x) { if (x.from) o.from = x.from; if (x.to) o.to = x.to; return o; }
  function pEntry(p) { var o = withTimes({ id: p.id, name: p.name, divera_id: p.divera_id, fields: p.fields || {} }, p); if (p.at_station != null) o.at_station = p.at_station; return o; }
  function vEntry(v) { var o = withTimes({ id: v.id, label: v.label, source: v.source, fields: v.fields || {} }, v); if (v.status_added) o.status_added = true; if (v.status_times) o.status_times = v.status_times; return o; } // status_times: nur mitführen, nie anzeigen

  /* ---------- Zustand ---------- */
  var data = {
    start: R.start, end: R.end, location: R.location || '', subject: R.subject || '',
    alert_source: R.alert_source, narrative: R.narrative || '', defects: R.defects || '',
    equipment: (R.equipment || []).map(function (q) { return q.id; }),
    personnel: (R.personnel || []).map(pEntry),
    lead: R.lead,
    vehicles: (R.vehicles || []).map(vEntry),
    other_units: R.other_units || [],
    custom_fields: R.custom_fields && !Array.isArray(R.custom_fields) ? R.custom_fields : {},
    created_by: R.created_by ? R.created_by.id : null,
    attachments: (R.attachments || []).map(function (a) { return { file: a.file, caption: a.caption || '' }; })
  };
  var rev = cfg.rev;
  var MAX_ATT = 10, attachBusy = 0;
  var closed = false;

  var peopleById = {};
  cfg.lists.personnel.items.forEach(function (p) { peopleById[p.id] = p; });
  // Gleiche Namen (z. B. doppeltes Divera-Konto) mit Kennung unterscheidbar machen
  var nameCount = {};
  cfg.lists.personnel.items.forEach(function (p) { nameCount[p.name] = (nameCount[p.name] || 0) + 1; });
  function personLabel(p) {
    if ((nameCount[p.name] || 0) < 2) return esc(p.name);
    return esc(p.name) + ' <small class="pid">' + esc(p.divera_id ? '#' + p.divera_id : p.id) + '</small>';
  }
  data.personnel.forEach(function (p) { if (!peopleById[p.id]) peopleById[p.id] = { id: p.id, name: p.name, divera_id: p.divera_id, gone: true }; });
  var vehById = {};
  cfg.lists.vehicles.items.forEach(function (v) { vehById[v.id] = v; });
  data.vehicles.forEach(function (v) { if (!vehById[v.id]) { vehById[v.id] = { id: v.id, label: v.label, source: v.source, radio_call_sign: '' }; cfg.lists.vehicles.items.push(vehById[v.id]); } });

  /* ---------- Banner ---------- */
  function banner(id, kind, html, btn) {
    var box = $('banners');
    var old = document.getElementById('bn-' + id);
    if (old) old.remove();
    if (!html) return;
    var d = document.createElement('div');
    d.className = 'banner ' + kind;
    d.id = 'bn-' + id;
    d.innerHTML = ic(kind === 'warn' ? 'alert' : 'cloud') + '<span>' + html + '</span>';
    if (btn) {
      btn.forEach(function (b) {
        var el = document.createElement('button');
        el.type = 'button';
        el.className = 'btn sm';
        el.textContent = b.text;
        el.addEventListener('click', b.fn);
        d.appendChild(el);
      });
    }
    box.appendChild(d);
  }

  /* ---------- Speichern ---------- */
  var saveTimer = null, saving = false, pending = false, retryTimer = null;
  function setSave(state, text) {
    var el = $('save-state');
    el.className = 'save' + (state ? ' ' + state : '');
    el.textContent = text;
  }
  function backup() {
    try { localStorage.setItem(LS_KEY, JSON.stringify({ at: new Date().toISOString(), rev: rev, data: data })); } catch (e) { /* voll */ }
  }
  function clearBackup() { try { localStorage.removeItem(LS_KEY); } catch (e) { /* egal */ } }

  function changed() {
    if (closed) return;
    backup();
    progress();
    if (cfg.correction) { setSave('dev', 'geändert – noch nicht abgeschlossen'); return; }
    setSave('busy', 'Speichert …');
    clearTimeout(saveTimer);
    saveTimer = setTimeout(save, 700);
  }

  function save() {
    if (cfg.correction || closed) return Promise.resolve(true);
    // laufender Upload: die Liste wäre veraltet und würde das neue Bild beim Speichern entfernen
    if (attachBusy > 0) { clearTimeout(saveTimer); saveTimer = setTimeout(save, 500); return Promise.resolve(false); }
    if (saving) { pending = true; return Promise.resolve(false); }
    saving = true;
    pending = false;
    return api('save', { n: cfg.number, rev: rev, data: data }).then(function (res) {
      saving = false;
      if (res.ok) {
        rev = res.rev;
        clearBackup();
        setSave('', 'Gespeichert');
        banner('offline');
        if (pending) save();
        return true;
      }
      if (res.offline) {
        setSave('dev', 'Nur auf Gerät gespeichert');
        banner('offline', 'warn', 'Keine Verbindung – alles bleibt auf diesem Gerät und wird automatisch nachgeschickt.');
        clearTimeout(retryTimer);
        retryTimer = setTimeout(save, 15000);
        return false;
      }
      if (res.conflict) {
        setSave('err', 'Nicht gespeichert');
        banner('conflict', 'warn', esc(res.error) + ' Deine Eingaben sind auf diesem Gerät gesichert.', [{ text: 'Neu laden', fn: function () { location.reload(); } }]);
        return false;
      }
      if (res.closed) {
        setSave('err', 'Abgeschlossen');
        banner('conflict', 'warn', 'Dieser Bericht wurde bereits abgeschlossen.', [{ text: 'Ansehen', fn: function () { location.href = cfg.urls.back; } }]);
        return false;
      }
      setSave('err', 'Fehler');
      toast(res.error || 'Speichern fehlgeschlagen', 'err');
      return false;
    });
  }
  window.addEventListener('online', function () { if (!cfg.correction) save(); });

  /* ---------- Statische Felder ---------- */
  function bindInput(id, key) {
    var el = $(id);
    if (!el) return;
    el.value = data[key] || '';
    el.addEventListener('input', function () { data[key] = el.value; if (key === 'start' || key === 'end') rangeChanged(); changed(); });
  }
  bindInput('f-start', 'start');
  bindInput('f-end', 'end');
  bindInput('f-location', 'location');
  bindInput('f-subject', 'subject');
  bindInput('f-narrative', 'narrative');
  bindInput('f-defects', 'defects');
  function openDefects() { var d = $('defects-box'); if (d && (data.defects || '').trim() !== '') d.open = true; }
  openDefects();

  function fixMidnight() {
    // Ende vor Beginn am selben Tag → über Mitternacht: Ende einen Tag später
    if (!data.start || !data.end) return;
    var s = new Date(data.start), e = new Date(data.end);
    if (e < s && data.start.slice(0, 10) === data.end.slice(0, 10)) {
      e.setDate(e.getDate() + 1);
      data.end = localIso(e);
      $('f-end').value = data.end;
      $('dur-hint').textContent = ' · Ende auf den Folgetag gesetzt';
    }
  }
  $('f-end').addEventListener('change', function () { fixMidnight(); rangeChanged(); changed(); });

  function duration() {
    var out = '–', hint = '';
    if (data.start && data.end) {
      var m = Math.round((new Date(data.end) - new Date(data.start)) / 60000);
      if (m >= 0) out = Math.floor(m / 60) + ':' + pad(m % 60) + ' h';
      else hint = ' · Ende liegt vor dem Beginn';
    }
    $('duration').textContent = out;
    if (hint) $('dur-hint').textContent = hint;
    else if ($('dur-hint').textContent.indexOf('Folgetag') < 0) $('dur-hint').textContent = '';
  }
  $('end-now').addEventListener('click', function () {
    data.end = localIso(new Date());
    $('f-end').value = data.end;
    $('dur-hint').textContent = '';
    rangeChanged();
    changed();
  });
  duration();
  // Beginn/Ende geändert → Hinweis an Personen, deren abweichende Zeit nicht mehr passt
  function rangeChanged() { duration(); data.personnel.forEach(stationTime); if (data.personnel.some(function (p) { return hasTime(p) || atStation(p); })) renderPeople(); if (data.vehicles.some(hasTime)) renderVehicles(); }

  var dl = $('subjects');
  (cfg.subjects || []).forEach(function (s) { var o = document.createElement('option'); o.value = s; dl.appendChild(o); });

  /* ---------- Erstellt durch (QR) ---------- */
  var cb = $('f-created_by');
  if (cb) {
    byName(cfg.lists.personnel.items).forEach(function (p) {
      var o = document.createElement('option'); o.value = p.id; o.textContent = p.name + ((nameCount[p.name] || 0) > 1 ? ' (' + (p.divera_id ? '#' + p.divera_id : p.id) + ')' : ''); cb.appendChild(o);
    });
    if (!data.created_by) {
      try { var last = localStorage.getItem(LS_PERSON); if (last && peopleById[last]) { data.created_by = last; setTimeout(changed, 0); } } catch (e) { /* egal */ }
    }
    cb.value = data.created_by || '';
    cb.addEventListener('change', function () {
      data.created_by = cb.value || null;
      try { localStorage.setItem(LS_PERSON, cb.value); } catch (e) { /* egal */ }
      // wer den Bericht erstellt, war in der Regel dabei
      if (cb.value && !data.personnel.some(function (p) { return p.id === cb.value; }) && cfg.modules.personnel) togglePerson(cb.value, true);
      changed();
    });
  }

  /* ---------- Alarmierung ---------- */
  function renderAlert() {
    var box = $('alert-chips');
    if (!box) return;
    var cur = data.alert_source;
    var other = cur && !cur.id;
    var html = cfg.lists.alert_sources.map(function (s) {
      return '<button type="button" class="chip' + (cur && cur.id === s.id ? ' on' : '') + '" data-alert="' + esc(s.id) + '">' + esc(s.label) + '</button>';
    }).join('');
    html += '<button type="button" class="chip add' + (other ? ' on' : '') + '" data-alert="__other">' + ic('edit') + 'Andere …</button>';
    box.innerHTML = html;
    var inp = $('f-alert-other');
    inp.hidden = !other;
    if (other) inp.value = cur.label;
  }
  if ($('alert-chips')) {
    $('alert-chips').addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-alert]');
      if (!b) return;
      var id = b.getAttribute('data-alert');
      if (id === '__other') {
        data.alert_source = { id: null, label: $('f-alert-other').value || '' };
        renderAlert();
        $('f-alert-other').focus();
      } else {
        data.alert_source = (data.alert_source && data.alert_source.id === id) ? null : { id: id, label: b.textContent };
        renderAlert();
      }
      changed();
    });
    $('f-alert-other').addEventListener('input', function () { data.alert_source = { id: null, label: this.value }; changed(); });
    renderAlert();
  }

  /* ---------- Zusatzfelder ---------- */
  function fieldControl(def, value, scope, owner) {
    var attrs = ' data-scope="' + scope + '" data-owner="' + esc(owner) + '" data-field="' + esc(def.id) + '"';
    var label = esc(def.label) + (def.required ? ' <span style="color:var(--fault)">*</span>' : '');
    if (def.type === 'number') {
      var icn = def.unit === 'min' ? 'clock' : (def.unit === 'km' ? 'truck' : 'sliders');
      return '<div class="stp"><span class="lb">' + ic(icn) + label + '</span>' +
        '<button type="button" class="b" data-step="-1"' + attrs + ' aria-label="weniger">' + ic('minus') + '</button>' +
        '<input class="v" type="text" inputmode="decimal" pattern="[0-9]*[.,]?[0-9]*" value="' + (value == null ? '' : esc(value)) + '" placeholder="–"' + attrs + ' aria-label="' + esc(def.label) + '">' +
        '<button type="button" class="b" data-step="1"' + attrs + ' aria-label="mehr">' + ic('plus') + '</button>' +
        '<span class="unit">' + esc(def.unit || '') + '</span></div>';
    }
    if (def.type === 'checkbox') {
      return '<label class="toggle-row" style="border:0"><span class="tx"><b style="font-size:14px">' + label + '</b></span><span class="sw"><input type="checkbox"' + (value ? ' checked' : '') + attrs + '><span></span></span></label>';
    }
    if (def.type === 'select') {
      return '<label class="f">' + label + '<select class="in"' + attrs + '><option value="">–</option>' + (def.options || []).map(function (o) {
        return '<option' + (o === value ? ' selected' : '') + '>' + esc(o) + '</option>';
      }).join('') + '</select></label>';
    }
    var type = def.type === 'date' ? 'date' : 'text';
    return '<label class="f">' + label + '<input class="in" type="' + type + '" value="' + (value == null ? '' : esc(value)) + '"' + attrs + '></label>';
  }

  function fieldTarget(el) {
    var scope = el.getAttribute('data-scope'), owner = el.getAttribute('data-owner');
    if (scope === 'report') return data.custom_fields;
    var list = scope === 'person' ? data.personnel : data.vehicles;
    for (var i = 0; i < list.length; i++) if (list[i].id === owner) return list[i].fields;
    return null;
  }
  function parseNum(v) { v = String(v).replace(',', '.').trim(); if (v === '') return null; var n = Number(v); return isFinite(n) ? n : null; }

  document.addEventListener('input', function (ev) {
    var el = ev.target.closest('[data-field]');
    if (!el || el.tagName === 'BUTTON') return;
    var t = fieldTarget(el);
    if (!t) return;
    var f = el.getAttribute('data-field');
    if (el.type === 'checkbox') t[f] = el.checked;
    else if (el.classList.contains('v')) t[f] = parseNum(el.value);
    else t[f] = el.value === '' ? null : el.value;
    sums();
    changed();
  });
  document.addEventListener('change', function (ev) {
    var el = ev.target.closest('[data-field]');
    if (el && el.type === 'checkbox') { var t = fieldTarget(el); if (t) { t[el.getAttribute('data-field')] = el.checked; changed(); } }
  });
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[data-step]');
    if (!b) return;
    var t = fieldTarget(b);
    if (!t) return;
    var f = b.getAttribute('data-field');
    var inp = b.parentNode.querySelector('input.v');
    var unit = (b.parentNode.querySelector('.unit') || {}).textContent;
    var step = unit === 'min' ? 5 : 1;
    var cur = t[f] == null ? 0 : Number(t[f]);
    var next = Math.max(0, cur + step * Number(b.getAttribute('data-step')));
    if (unit === 'min' && cur % 5 !== 0) next = Number(b.getAttribute('data-step')) > 0 ? Math.ceil(cur / 5) * 5 : Math.floor(cur / 5) * 5;
    t[f] = next;
    inp.value = next;
    sums();
    changed();
  });

  function renderReportFields() {
    var defs = cfg.fields.report;
    var card = $('report-fields-card');
    if (!defs.length) return;
    card.hidden = false;
    $('report-fields').innerHTML = defs.map(function (d) { return '<div data-req="cf_' + esc(d.id) + '">' + fieldControl(d, data.custom_fields[d.id], 'report', '') + '</div>'; }).join('');
  }
  renderReportFields();

  /* ---------- Personal ---------- */
  // Nur für die Anzeige: data.personnel bleibt in Antipp-Reihenfolge (autoLead nimmt die erste Person)
  function byName(list) {
    return list.slice().sort(function (a, b) {
      var x = a.name.split(', '), y = b.name.split(', ');
      return x[0].localeCompare(y[0], 'de') || (x[1] || '').localeCompare(y[1] || '', 'de');
    });
  }
  var search = '', showAll = false;
  function togglePerson(id, on) {
    var idx = -1;
    data.personnel.forEach(function (p, i) { if (p.id === id) idx = i; });
    if (on === undefined) on = idx < 0;
    if (on && idx < 0) {
      var p = peopleById[id];
      var fields = {};
      cfg.fields.person.forEach(function (d) { fields[d.id] = null; });
      data.personnel.push({ id: p.id, name: p.name, divera_id: p.divera_id, fields: fields });
    } else if (!on && idx > -1) {
      data.personnel.splice(idx, 1);
      if (data.lead === id) data.lead = null; // renderLead() wählt automatisch neu
    }
    renderPeople();
  }

  // Suche: Wortanfänge von Vor-/Nachname, alle Suchwörter müssen passen; 2–3 Buchstaben auch als Initialen (beide Reihenfolgen).
  // Umlaute zweifach gefaltet (ü→ue und ü→u), damit „mueller“ und „muller“ beide „Müller“ finden.
  function foldName(s, mode) {
    s = String(s).toLowerCase();
    if (mode === 0) s = s.replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue');
    return s.replace(/ß/g, 'ss').normalize('NFD').replace(/[̀-ͯ]/g, '');
  }
  function matchesPerson(name, q) {
    q = String(q).trim();
    if (!q) return true;
    for (var m = 0; m < 2; m++) {
      var words = foldName(name, m).split(/[\s,\-]+/).filter(Boolean);
      var qw = foldName(q, m).split(/\s+/);
      if (qw.every(function (w) { return words.some(function (x) { return x.indexOf(w) === 0; }); })) return true;
    }
    var ini = foldName(initials(name), 1), qi = foldName(q, 1);
    return /^[a-z]{2,3}$/.test(qi) && (qi === ini || qi === ini.split('').reverse().join(''));
  }

  function addGuest(first, last) {
    var fields = {};
    cfg.fields.person.forEach(function (d) { fields[d.id] = null; });
    data.personnel.push({ id: 'g-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8), name: last + ', ' + first, guest: true, fields: fields });
    renderPeople();
    changed();
  }
  function guestDialog() {
    var d = dialog('<h2>' + ic('user-plus') + 'Gast hinzufügen<button type="button" class="tb-x" data-act="cancel" aria-label="Schließen">' + ic('x') + '</button></h2>' +
      '<div class="stack" style="gap:8px"><input class="in" id="g-first" placeholder="Vorname" aria-label="Vorname" maxlength="40" autocomplete="off"><input class="in" id="g-last" placeholder="Nachname" aria-label="Nachname" maxlength="40" autocomplete="off">' +
      '<p class="muted small" id="g-err" role="alert" hidden style="color:var(--fault)">Bitte Vor- und Nachname eingeben.</p></div>' +
      '<div class="acts"><button type="button" class="btn" data-act="cancel">Abbrechen</button><button type="button" class="btn pri" data-act="add">Hinzufügen</button></div>');
    var f = d.el.querySelector('#g-first'), l = d.el.querySelector('#g-last');
    f.focus();
    function add() {
      var a = f.value.trim().replace(/[,\s]+$/, ''), b = l.value.trim().replace(/[,\s]+$/, '');
      if (!a || !b) { d.el.querySelector('#g-err').hidden = false; (a ? l : f).focus(); return; }
      d.close();
      addGuest(a, b);
    }
    d.el.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); add(); } });
    d.el.addEventListener('click', function (ev) {
      var a = ev.target.closest('[data-act]');
      if (a && a.getAttribute('data-act') === 'add') add();
      else if (ev.target === d.el || (a && a.getAttribute('data-act') === 'cancel')) d.close();
    });
  }
  if ($('guest-add')) $('guest-add').addEventListener('click', guestDialog);

  function renderPeople() {
    if (!$('people-chips')) return;
    var src = cfg.lists.personnel;
    var selected = {};
    data.personnel.forEach(function (p) { selected[p.id] = p; });
    var items = src.items.filter(function (p) { return matchesPerson(p.name, search); });
    var limit = showAll ? items.length : 20;
    var html = items.slice(0, limit).map(function (p) {
      var sp = selected[p.id];
      var chip = '<button type="button" class="chip' + (sp ? ' on' : '') + '" data-person="' + esc(p.id) + '" aria-pressed="' + (sp ? 'true' : 'false') + '"><span class="av">' + (sp ? ic('check') : esc(initials(p.name))) + '</span><span class="nm">' + personLabel(p) + '</span>' + (sp && hasTime(sp) ? '<span class="pb' + (timeIssue(sp) ? ' bad' : '') + '" aria-label="' + (atStation(sp) ? 'am Gerätehaus' : 'abweichende Zeit') + '">' + ic(atStation(sp) ? 'home' : 'clock') + '</span>' : '') + '</button>';
      return chip;
    }).join('');
    if (items.length > limit) html += '<button type="button" class="btn sm" data-people-all>Alle anzeigen (' + (items.length - limit) + ' weitere)</button>';
    if (!items.length) html = '<span class="hint">Keine Person gefunden.</span>';
    $('people-chips').innerHTML = html;

    $('people-count').textContent = data.personnel.length;
    var stay = data.personnel.filter(atStation).length;
    $('people-station').textContent = stay ? ' · davon ' + stay + ' am Gerätehaus' : '';
    $('people-sel').textContent = data.personnel.length;
    $('people-sel').classList.toggle('on', data.personnel.length > 0);
    var pt = !!cfg.modules.person_times;
    if ($('people-swap')) $('people-swap').hidden = !(pt && data.personnel.length >= 2);
    // Karten bleiben beim Antippen gleich hoch: Zeitzeile steht immer da, Felder werden nur gesperrt statt entfernt
    var line = pt || !!cfg.modules.at_station || data.personnel.some(hasTime);
    $('people-list').innerHTML = byName(data.personnel).map(function (p) {
      var bad = timeIssue(p), f = cfg.fields.person.map(function (d) { return fieldControl(d, p.fields[d.id], 'person', p.id); }).join('');
      return '<div class="card pc"' + (bad ? ' data-req="ptime"' : '') + '><div class="hd"><div class="av2">' + esc(initials(p.name)) + '</div><div class="who"><b>' + personLabel(p) + (p.guest ? ' <span class="src">Gast</span>' : '') + '</b>' + (line ? personTime(p, bad) : '') + '</div>' +
        (timeBtnOn(p, 'p') ? timeBtn(p, 'p', p.name) : '') + stationBtn(p) + '<button type="button" class="x" data-person-remove="' + esc(p.id) + '" aria-label="' + esc(p.name) + ' entfernen">' + ic('x') + '</button></div>' + (bad ? '<div class="ptm bad">' + ic('alert') + '<span>' + esc(bad) + '</span></div>' : '') +
        (f ? '<fieldset class="pf"' + (atStation(p) ? ' disabled' : '') + '>' + f + '</fieldset>' : '') + '</div>';
    }).join('');
    renderLead();
    sums();
  }
  if ($('people-swap')) $('people-swap').addEventListener('click', function () {
    if (!timeRange()) { toast('Bitte zuerst den Beginn eintragen.', 'warn'); return; }
    swapDialog();
  });
  if ($('people-chips')) {
    $('people-chips').addEventListener('click', function (ev) {
      var t = ev.target.closest('[data-ptime]');
      if (t) { timeDialog('p', t.getAttribute('data-ptime')); return; }
      if (ev.target.closest('[data-people-all]')) { showAll = true; renderPeople(); return; }
      var b = ev.target.closest('[data-person]');
      if (!b) return;
      togglePerson(b.getAttribute('data-person'));
      changed();
    });
    $('people-list').addEventListener('click', function (ev) {
      var t = ev.target.closest('[data-ptime]');
      if (t) { timeDialog('p', t.getAttribute('data-ptime')); return; }
      var s = ev.target.closest('[data-station]');
      if (s) {
        var sid = s.getAttribute('data-station');
        toggleStation(sid);
        // Liste wurde neu aufgebaut: Fokus zurück auf den Knopf (Tastatur, Vorleser)
        document.querySelector('#people-list [data-station="' + CSS.escape(sid) + '"]').focus({ preventScroll: true });
        return;
      }
      var b = ev.target.closest('[data-person-remove]');
      if (!b) return;
      togglePerson(b.getAttribute('data-person-remove'), false);
      changed();
    });
    $('people-search').addEventListener('input', function () { search = this.value; renderPeople(); });
    $('people-search').addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      var hits = cfg.lists.personnel.items.filter(function (p) { return matchesPerson(p.name, search); });
      if (hits.length !== 1) return;
      togglePerson(hits[0].id, true);
      changed();
      search = this.value = '';
      renderPeople();
    });
    if (cfg.lists.personnel.stale) {
      banner('stale', 'warn', 'Divera nicht erreichbar – Personal-Stand vom ' + esc(fmtDt(cfg.lists.personnel.fetched_at) || 'unbekannt') + '.');
    }
  }

  /* Abweichende Zeit pro Person bzw. Fahrzeug (kind 'p' / 'v'): Eingabe nur Uhrzeit, Datum wird in [Beginn, Ende] gesucht.
     Ohne Ende (läuft noch) gilt Beginn + 1 Tag. Passt die Uhrzeit auf mehrere Tage oder dauert der
     Bericht über 24 h, erscheint zusätzlich eine Tagesauswahl. */
  var WD = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  var TL = { p: ['Gekommen', 'Gegangen'], v: ['Ausgerückt', 'Eingerückt'] };
  function hasTime(p) { return !!(p.from || p.to); }
  // Bei Pauschale zählt die Zeit vor dem Markieren: so erscheint oder verschwindet der Zeit-Knopf beim Antippen nicht
  function timeBtnOn(p, kind) { return !!cfg.modules[kind === 'v' ? 'vehicle_times' : 'person_times'] || hasTime(p.at_station ? timesBefore[p.id] || {} : p); }
  /* Am Gerätehaus verblieben: at_station = gewertete Minuten ab Beginn, 0 = markiert mit selbst eingetragener Zeit.
     Gleiche Rechnung wie Reports::stationTime. Personenfelder sind gesperrt, der Server speichert sie leer. */
  function atStation(p) { return p.at_station != null; }
  function stationTime(p) {
    if (!p.at_station) return;
    delete p.from;
    delete p.to;
    if (!data.start || (data.end && data.end <= data.start)) return;
    var d = new Date(data.start);
    d.setMinutes(d.getMinutes() + p.at_station); // auf die Uhrzeit rechnen: sonst läge das Ende bei der Zeitumstellung im Oktober vor dem Beginn
    var t = localIso(d);
    p.to = data.end && t > data.end ? data.end : t;
  }
  var timesBefore = {}; // Person → abweichende Zeit vor dem Markieren, kommt beim Zurücknehmen wieder (nur bis zum Neuladen)
  function toggleStation(id) {
    data.personnel.forEach(function (p) {
      if (p.id !== id) return;
      if (!atStation(p)) {
        timesBefore[id] = withTimes({}, p);
        p.at_station = cfg.station_minutes;
        stationTime(p);
        if (data.lead === id) data.lead = null; // renderLead() wählt automatisch neu
      } else {
        if (p.at_station || timesBefore[id]) { delete p.from; delete p.to; withTimes(p, timesBefore[id] || {}); }
        delete timesBefore[id];
        delete p.at_station;
      }
    });
    renderPeople();
    changed();
  }
  function stationBtn(p) {
    if (!cfg.modules.at_station && !atStation(p)) return '';
    return '<button type="button" class="ptb ico' + (atStation(p) ? ' on' : '') + '" data-station="' + esc(p.id) + '" aria-pressed="' + atStation(p) + '" aria-label="Am Gerätehaus verblieben: ' + esc(p.name) + '" title="Am Gerätehaus verblieben">' + ic('home') + '</button>';
  }
  function timeBtn(p, kind, name) { return '<button type="button" class="ptb' + (hasTime(p) && !p.at_station ? ' on' : '') + '" data-' + kind + 'time="' + esc(p.id) + '" aria-label="Abweichende Zeit für ' + esc(name) + '" title="Abweichende Zeit">' + ic('clock') + 'Zeit</button>'; }
  function addDay(iso) { var d = new Date(iso); d.setDate(d.getDate() + 1); return localIso(d); }
  function timeRange() { return data.start ? { s: data.start, e: data.end || addDay(data.start) } : null; }
  function rangeDays(s, e) {
    var out = [], d = new Date(s.slice(0, 10) + 'T00:00'), last = e.slice(0, 10);
    while (localIso(d).slice(0, 10) <= last && out.length < 62) { out.push(localIso(d).slice(0, 10)); d.setDate(d.getDate() + 1); }
    return out;
  }
  function timeCandidates(hm, s, e) { return rangeDays(s, e).map(function (d) { return d + 'T' + hm; }).filter(function (v) { return v >= s && v <= e; }); }
  function needDaySelect(hm, s, e) { return new Date(e) - new Date(s) > 864e5 || (!!hm && timeCandidates(hm, s, e).length > 1); }
  function dayLabel(d) { var x = new Date(d + 'T12:00'); return WD[x.getDay()] + ' ' + d.slice(8, 10) + '.' + d.slice(5, 7) + '.'; }
  // gleiche Prüfung wie Reports::timeIssue (Textvergleich, gleiches Format)
  function timeIssue(p, kind) {
    if (!hasTime(p)) return '';
    var s = data.start, e = data.end, f = p.from || s, t = p.to || e, lb = TL[kind === 'v' ? 'v' : 'p'];
    if ((s && f < s) || (e && (f > e || (t && t > e))) || (s && t && t < s)) return 'außerhalb von Beginn/Ende';
    if (f && t && f >= t) return '„' + lb[0] + '“ nach „' + lb[1] + '“';
    return '';
  }
  function vTimeIssue(v) { return timeIssue(v, 'v'); }
  function timeShort(v) {
    var day = (data.start || '').slice(0, 10);
    return (v.slice(0, 10) !== day ? v.slice(8, 10) + '.' + v.slice(5, 7) + '. ' : '') + v.slice(11, 16);
  }
  function personTime(p, bad) {
    var st = atStation(p), f = p.at_station ? function (v) { return v.slice(11, 16); } : timeShort; // Pauschale ohne Datum, sonst bricht die Zeile um
    var txt = !hasTime(p) ? (st ? 'Gerätehaus' : 'ganze Zeit')
      : st || (p.from && p.to) ? (p.from || data.start ? f(p.from || data.start) : '') + '–' + (p.to || data.end ? f(p.to || data.end) : '')
      : p.from ? 'ab ' + f(p.from) : 'bis ' + f(p.to);
    return '<small class="' + (bad ? 'bad' : st || hasTime(p) ? 'on' : '') + '">' + (st ? ic('home') : hasTime(p) ? ic('clock') : '') + esc(txt) + '</small>';
  }
  function timeMark(v) {
    if (!hasTime(v)) return '';
    var f = timeShort, bad = vTimeIssue(v);
    var txt = v.from && v.to ? 'ab ' + f(v.from) + ' – bis ' + f(v.to) : (v.from ? 'ab ' + f(v.from) : 'bis ' + f(v.to));
    return '<button type="button" class="ptm' + (bad ? ' bad' : '') + '" data-vtime="' + esc(v.id) + '">' + ic(bad ? 'alert' : 'clock') + '<span>' + esc(txt) + (bad ? ' · ' + esc(bad) : '') + '</span></button>';
  }
  window.EUEDOK.personTime = { candidates: timeCandidates, needDaySelect: needDaySelect, days: rangeDays }; // für Tests

  // Zeitzeile (Uhrzeit + „Jetzt“ + Tagesauswahl), gemeinsam für Einzel- und Wechsel-Dialog
  function timeRowHtml(k, label, v, days) {
    return '<div class="dt-row"><label class="f">' + label + '<input class="in" type="time" data-t="' + k + '" value="' + esc(v.slice(11, 16)) + '"></label><button type="button" class="btn" data-now="' + k + '">Jetzt</button>' +
      '<label class="f" data-dwrap="' + k + '" hidden>Tag<select class="in" data-d="' + k + '">' + days.map(function (d) {
        return '<option value="' + d + '"' + (v.slice(0, 10) === d ? ' selected' : '') + '>' + dayLabel(d) + '</option>';
      }).join('') + '</select></label></div>';
  }
  // verdrahtet die Zeilen für „from“/„to“ in root; onEdit(k) nach jeder Nutzereingabe
  function timeBind(root, rg, days, onEdit) {
    var q = function (sel) { return root.querySelector(sel); };
    var exact = {}; // per „Jetzt“ gesetzter, echter Zeitpunkt (kein Tag-Schluss)
    var sync = function (k) {
      var hm = q('[data-t="' + k + '"]').value, sel = q('[data-d="' + k + '"]');
      q('[data-dwrap="' + k + '"]').hidden = !needDaySelect(hm, rg.s, rg.e);
      var c = hm ? timeCandidates(hm, rg.s, rg.e) : [];
      // gewählter Tag passt nicht (mehr) → ersten passenden Tag vorschlagen
      if (c.length && c.indexOf(sel.value + 'T' + hm) < 0) sel.value = c[0].slice(0, 10);
    };
    var read = function (k, label) {
      var hm = q('[data-t="' + k + '"]').value;
      if (!hm) return { v: null };
      var v = exact[k] ? exact[k] : !q('[data-dwrap="' + k + '"]').hidden ? q('[data-d="' + k + '"]').value + 'T' + hm : timeCandidates(hm, rg.s, rg.e)[0];
      if (!v || v < rg.s || v > rg.e) return { err: '„' + label + '“ liegt außerhalb von Beginn und Ende des Berichts.' };
      return { v: v };
    };
    var edit = function (k) { if (onEdit) onEdit(k); };
    ['from', 'to'].forEach(function (k) {
      sync(k);
      q('[data-t="' + k + '"]').addEventListener('input', function () { delete exact[k]; sync(k); edit(k); });
      q('[data-d="' + k + '"]').addEventListener('change', function () { delete exact[k]; edit(k); });
    });
    root.addEventListener('click', function (ev) {
      var n = ev.target.closest('[data-now]');
      if (!n) return;
      var k = n.getAttribute('data-now'), now = localIso(new Date()), sel = q('[data-d="' + k + '"]');
      q('[data-t="' + k + '"]').value = now.slice(11, 16);
      if (!Array.prototype.some.call(sel.options, function (o) { return o.value === now.slice(0, 10); })) {
        var o = document.createElement('option'); o.value = now.slice(0, 10); o.textContent = dayLabel(o.value); sel.appendChild(o);
      }
      sel.value = now.slice(0, 10);
      exact[k] = now;
      q('[data-dwrap="' + k + '"]').hidden = !needDaySelect(now.slice(11, 16), rg.s, rg.e) && sel.options.length === days.length;
      edit(k);
    });
    // „Gehen bis“ übernimmt „Kommen ab“ (Zeit, Tag, Jetzt-Wert)
    var mirror = function () {
      q('[data-t="to"]').value = q('[data-t="from"]').value;
      q('[data-d="to"]').innerHTML = q('[data-d="from"]').innerHTML;
      q('[data-d="to"]').value = q('[data-d="from"]').value;
      if (exact.from) exact.to = exact.from; else delete exact.to;
      q('[data-dwrap="to"]').hidden = q('[data-dwrap="from"]').hidden;
    };
    return { read: read, mirror: mirror };
  }

  /* Personalwechsel: Gruppen-Zeit für „kommt“ (from) und „geht“ (to); Einzelzeiten über den Dialog „Zeit“. */
  function swapDialog() {
    var rg = timeRange();
    if (!rg) return;
    var days = rangeDays(rg.s, rg.e);
    var here = byName(data.personnel).filter(function (p) { return !p.to && !atStation(p); });
    var gone = byName(data.personnel).filter(function (p) { return !!p.to && !atStation(p); });
    var st = {};
    here.forEach(function (p) { st[p.id] = 'stay'; });
    var touched = false; // „Gehen bis“ selbst bearbeitet → nicht mehr spiegeln
    var d = dialog('<h2>' + ic('refresh') + 'Personalwechsel</h2>' +
      '<p class="muted small">Bericht ' + esc(fmtDt(data.start)) + ' – ' + (data.end ? esc(fmtDt(data.end)) : 'läuft noch') + '</p>' +
      timeRowHtml('from', 'Kommen ab', '', days) + timeRowHtml('to', 'Gehen bis', '', days) +
      '<p class="muted small" data-hint hidden></p>' +
      '<div class="swap-cnt"><b>Personal · ' + here.length + '</b><span data-cnt></span></div>' +
      '<div class="swap-list" data-swl></div>' +
      (gone.length ? '<div class="swap-cnt"><b>Schon gegangen</b></div><div class="swap-list">' + gone.map(function (p) {
        return '<div class="swap-row"><div class="swap-who"><span class="swap-nm">' + personLabel(p) + '</span><span class="swap-st">bis ' + esc(timeShort(p.to)) + '</span></div></div>';
      }).join('') + '</div>' : '') +
      '<div class="msg warn" data-err hidden>' + ic('alert') + '<span></span></div>' +
      '<div class="acts"><button type="button" class="btn pri" data-act="ok">' + ic('check') + 'Übernehmen</button>' +
      '<button type="button" class="btn" data-act="cancel">Abbrechen</button></div>');
    var q = function (sel) { return d.el.querySelector(sel); };
    var ctl = timeBind(d.el, rg, days, function (k) {
      if (k === 'to') touched = true; else if (!touched) ctl.mirror();
      upd();
    });
    var upd = function () {
      var f = ctl.read('from', 'Kommen ab'), t = ctl.read('to', 'Gehen bis');
      var nc = 0, ng = 0;
      here.forEach(function (p) { if (st[p.id] === 'come') nc++; else if (st[p.id] === 'go') ng++; });
      q('[data-cnt]').textContent = nc + ' kommen · ' + ng + ' gehen';
      var h = q('[data-hint]');
      h.hidden = !(nc && ng && f.v && t.v && t.v > f.v);
      if (!h.hidden) h.textContent = 'Übergabe ' + Math.round((new Date(t.v) - new Date(f.v)) / 6e4) + ' Min – beide Gruppen gleichzeitig vor Ort';
      q('[data-err]').hidden = true;
      q('[data-swl]').innerHTML = here.map(function (p) {
        var s = st[p.id];
        return '<div class="swap-row"><div class="swap-who"><span class="swap-nm">' + personLabel(p) + '</span><span class="swap-st">' + (p.from ? 'ab ' + esc(timeShort(p.from)) : 'ganze Zeit') + '</span></div>' +
          '<div class="seg" role="group" aria-label="' + esc(p.name) + '">' + [['stay', 'bleibt'], ['come', 'kommt'], ['go', 'geht']].map(function (m) {
            return '<button type="button" data-mode="' + m[0] + '" data-id="' + esc(p.id) + '" class="' + (s === m[0] ? 'on' : '') + '" aria-pressed="' + (s === m[0] ? 'true' : 'false') + '"' + (m[0] === 'come' && p.from ? ' disabled' : '') + '>' + m[1] + '</button>';
          }).join('') + '</div></div>';
      }).join('');
    };
    upd();
    d.el.addEventListener('click', function (ev) {
      var m = ev.target.closest('[data-mode]');
      if (m) { if (!m.disabled) { st[m.getAttribute('data-id')] = m.getAttribute('data-mode'); upd(); } return; }
      var a = ev.target.closest('[data-act]');
      if (!a) { if (ev.target === d.el) d.close(); return; }
      if (a.getAttribute('data-act') === 'cancel') { d.close(); return; }
      var chg = here.filter(function (p) { return st[p.id] !== 'stay'; });
      if (!chg.length) { d.close(); return; }
      var f = ctl.read('from', 'Kommen ab'), t = ctl.read('to', 'Gehen bis'), err = '';
      if (chg.some(function (p) { return st[p.id] === 'come'; })) err = f.err || (f.v ? '' : 'Bitte „Kommen ab“ eintragen.');
      if (!err && chg.some(function (p) { return st[p.id] === 'go'; })) err = t.err || (t.v ? '' : 'Bitte „Gehen bis“ eintragen.');
      var res = [];
      chg.forEach(function (p) {
        if (err) return;
        var come = st[p.id] === 'come', v = come ? f.v : t.v;
        var fe = (come ? v : p.from) || data.start, te = (come ? p.to : v) || data.end;
        if (fe && te && fe >= te) { err = p.name + ': „Gekommen“ muss vor „Gegangen“ liegen.'; return; }
        res.push([p, come ? 'from' : 'to', v]);
      });
      if (err) { var box = q('[data-err]'); box.querySelector('span').textContent = err; box.hidden = false; return; }
      res.forEach(function (r) { r[0][r[1]] = r[2]; });
      d.close();
      renderPeople();
      changed();
    });
  }

  function timeDialog(kind, id) {
    var p = null, lb = TL[kind];
    (kind === 'v' ? data.vehicles : data.personnel).forEach(function (x) { if (x.id === id) p = x; });
    if (!p) return;
    var rg = timeRange();
    if (!rg) { toast('Bitte zuerst den Beginn eintragen.', 'warn'); return; }
    var days = rangeDays(rg.s, rg.e);
    var row = function (k, label) { return timeRowHtml(k, label, p[k] || '', days); };
    var d = dialog('<h2>' + ic('clock') + 'Abweichende Zeit</h2>' +
      '<p class="muted small"><b>' + (kind === 'v' ? esc(p.label) : personLabel(p)) + '</b> · Bericht ' + esc(fmtDt(data.start)) + ' – ' + (data.end ? esc(fmtDt(data.end)) : 'läuft noch') + '. Leer lassen = Beginn bzw. Ende des Berichts.</p>' +
      row('from', lb[0]) + row('to', lb[1]) +
      '<div class="msg warn" data-err hidden>' + ic('alert') + '<span></span></div>' +
      '<div class="acts"><button type="button" class="btn pri" data-act="ok">' + ic('check') + 'OK</button>' +
      '<button type="button" class="btn" data-act="reset">Zurücksetzen</button><button type="button" class="btn" data-act="cancel">Abbrechen</button></div>');
    var q = function (sel) { return d.el.querySelector(sel); };
    var read = timeBind(d.el, rg, days).read;
    d.el.addEventListener('click', function (ev) {
      var a = ev.target.closest('[data-act]');
      if (!a) { if (ev.target === d.el) d.close(); return; }
      var act = a.getAttribute('data-act');
      if (act === 'cancel') { d.close(); return; }
      if (act === 'ok') {
        var f = read('from', lb[0]), t = read('to', lb[1]);
        var err = f.err || t.err;
        var fe = f.v || data.start, te = t.v || data.end;
        if (!err && fe && te && fe >= te) err = '„' + lb[0] + '“ muss vor „' + lb[1] + '“ liegen.';
        if (err) { var box = q('[data-err]'); box.querySelector('span').textContent = err; box.hidden = false; return; }
        var same = (f.v || '') === (p.from || '') && (t.v || '') === (p.to || '');
        if (f.v) p.from = f.v; else delete p.from;
        if (t.v) p.to = t.v; else delete p.to;
        if (kind === 'p' && atStation(p) && !same) p.at_station = 0; // eigene Eingabe geht vor Pauschale
      } else {
        delete p.from;
        delete p.to;
      }
      if (kind === 'p' && atStation(p) && !hasTime(p)) { p.at_station = p.at_station || cfg.station_minutes; stationTime(p); }
      d.close();
      if (kind === 'v') renderVehicles(); else renderPeople();
      changed();
    });
  }

  /* Einheitsführer: automatisch Ersteller bzw. angemeldete Person, sonst erste eingesetzte Person.
     „Ändern“ öffnet eine Auswahl aus den eingesetzten Personen. */
  function isDeployed(id) { return data.personnel.some(function (p) { return p.id === id && !atStation(p); }); }
  function canLead(p) { return !p.guest && !atStation(p); }
  function autoLead() {
    if (data.lead && isDeployed(data.lead) && data.lead.indexOf('g-') !== 0) return false;
    var before = data.lead;
    var pref = [cfg.me_person, data.created_by].filter(Boolean);
    var pick = null, staff = data.personnel.filter(canLead);
    pref.forEach(function (id) { if (!pick && isDeployed(id)) pick = id; });
    if (!pick && staff.length) pick = staff[0].id;
    data.lead = pick;
    return data.lead !== before;
  }
  function renderLead() {
    var line = document.querySelector('.lead-line');
    if (!line) return false;
    var autoChanged = autoLead();
    var p = null;
    data.personnel.forEach(function (x) { if (x.id === data.lead) p = x; });
    $('lead-name').innerHTML = p ? personLabel(p) : 'noch offen – zuerst Personal auswählen';
    line.classList.toggle('empty', !p);
    $('lead-change').disabled = data.personnel.filter(canLead).length < 2;
    return autoChanged;
  }
  if ($('lead-change')) {
    $('lead-change').addEventListener('click', function () {
      var mine = [cfg.me_person, data.created_by].filter(Boolean);
      var list = byName(data.personnel).filter(canLead).map(function (p) {
        var note = mine.indexOf(p.id) > -1 ? '<small>' + (cfg.mode === 'qr' ? 'Ersteller' : 'angemeldet') + '</small>' : '';
        return '<button type="button" class="cand' + (p.id === data.lead ? ' on' : '') + '" data-pick="' + esc(p.id) + '"><b>' + personLabel(p) + '</b>' + note + '</button>';
      }).join('');
      var d = dialog('<h2>' + ic('star') + 'Einheitsführer wählen</h2><div class="stack" style="gap:8px">' + list + '</div>' +
        '<div class="acts"><button type="button" class="btn" data-act="cancel">Abbrechen</button></div>');
      d.el.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-pick]');
        if (b) {
          data.lead = b.getAttribute('data-pick');
          d.close();
          renderLead();
          changed();
          return;
        }
        if (ev.target.closest('[data-act="cancel"]') || ev.target === d.el) d.close();
      });
    });
  }

  function sumBox(defs, list) {
    return defs.filter(function (d) { return d.type === 'number' && d.show_total; }).map(function (d) {
      var total = 0, any = false;
      list.forEach(function (x) { var v = x.fields[d.id]; if (v != null && v !== '') { total += Number(v); any = true; } });
      if (!any) return '';
      var icn = d.unit === 'min' ? 'clock' : (d.unit === 'km' ? 'truck' : 'sliders');
      var shown = Math.round(total * 10) / 10;
      var extra = d.unit === 'min' && total >= 60 ? ' <span style="opacity:.7;font-size:13px">(' + Math.floor(total / 60) + ':' + pad(total % 60) + ' h)</span>' : '';
      return '<div class="sum">' + ic(icn) + '<span>' + esc(d.label) + ' gesamt' + extra + '</span><b>' + String(shown).replace('.', ',') + ' ' + esc(d.unit || '') + '</b></div>';
    }).join('');
  }
  function sums() {
    if ($('people-sums')) $('people-sums').innerHTML = sumBox(cfg.fields.person, data.personnel.filter(function (p) { return !atStation(p); }));
    if ($('veh-sums')) $('veh-sums').innerHTML = data.vehicles.length > 1 ? sumBox(cfg.fields.vehicle, data.vehicles) : '';
  }

  /* ---------- Geräte ---------- */
  function renderEquipment() {
    var box = $('equip-chips');
    if (!box) return;
    box.innerHTML = cfg.lists.equipment.map(function (q) {
      var on = data.equipment.indexOf(q.id) > -1;
      return '<button type="button" class="chip' + (on ? ' on' : '') + '" data-equip="' + esc(q.id) + '" aria-pressed="' + on + '">' + ic(on ? 'check' : 'plus', 'tick') + '<span class="nm">' + esc(q.label) + '</span></button>'; // Symbol immer da → Breite bleibt beim Anhaken gleich
    }).join('') || '<span class="hint">Keine Geräte hinterlegt.</span>';
    // immer anzeigen (auch „0 gewählt“): sonst erscheint die Zeile beim ersten Antippen und schiebt alle Geräte nach unten
    $('equip-count').textContent = data.equipment.length + ' gewählt';
  }
  if ($('equip-chips')) {
    $('equip-chips').addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-equip]');
      if (!b) return;
      var id = b.getAttribute('data-equip');
      var i = data.equipment.indexOf(id);
      if (i > -1) data.equipment.splice(i, 1); else data.equipment.push(id);
      // nur diesen Chip umschalten statt neu aufbauen – nichts verschiebt oder flackert unter dem Finger
      var on = i < 0;
      b.classList.toggle('on', on);
      b.setAttribute('aria-pressed', String(on));
      b.querySelector('use').setAttribute('href', cfg.urls.sprite + '#i-' + (on ? 'check' : 'plus'));
      $('equip-count').textContent = data.equipment.length + ' gewählt';
      changed();
    });
  }

  /* ---------- Weitere Einheiten ---------- */
  // Liste der Seite: abgewählte freie Einträge bleiben bis zum Neuladen sichtbar, gespeichert wird nur „on“
  var units = [];
  function unitIndex(label) {
    var l = label.toLowerCase();
    for (var i = 0; i < units.length; i++) if (units[i].label.toLowerCase() === l) return i;
    return -1;
  }
  function unitChip(u, i) {
    return '<button type="button" class="chip' + (u.on ? ' on' : '') + '" data-unit="' + i + '" aria-pressed="' + u.on + '">' + ic(u.on ? 'check' : 'plus', 'tick') + '<span class="nm">' + esc(u.label) + '</span></button>';
  }
  function unitCount() {
    var n = data.other_units.length, c = $('unit-count');
    c.textContent = n + ' gewählt';
    c.hidden = !n && !$('units-box').open; // offen immer zeigen, sonst springt die Zeile beim ersten Antippen
  }
  function renderUnits() {
    if (!$('units-box')) return;
    units = cfg.lists.other_units.map(function (u) { return { id: u.id, label: u.label, on: false }; });
    data.other_units.forEach(function (s) {
      var i = -1;
      if (s.id) units.forEach(function (u, k) { if (u.id === s.id) i = k; });
      if (i < 0) i = unitIndex(s.label); // frei eingetragen oder gelöscht und neu angelegt
      if (i < 0) i = units.push({ id: s.id, label: s.label }) - 1;
      units[i].on = true;
      if (s.id) units[i].label = s.label; // gespeicherte Bezeichnung gilt, auch nach Umbenennen
    });
    $('unit-chips').innerHTML = units.map(unitChip).join('');
    if (data.other_units.length) $('units-box').open = true;
    unitCount();
  }
  // nur diesen Chip umschalten, wie bei den Geräten
  function setUnit(i, on) {
    units[i].on = on;
    var b = $('unit-chips').children[i];
    b.classList.toggle('on', on);
    b.setAttribute('aria-pressed', String(on));
    b.querySelector('use').setAttribute('href', cfg.urls.sprite + '#i-' + (on ? 'check' : 'plus'));
    data.other_units = units.filter(function (u) { return u.on; }).map(function (u) { return { id: u.id, label: u.label }; });
    unitCount();
    changed();
  }
  function addUnit() {
    var inp = $('unit-new');
    var label = inp ? inp.value.replace(/\s+/g, ' ').trim() : '';
    if (!label) return;
    inp.value = '';
    var i = unitIndex(label);
    if (i < 0) {
      i = units.push({ id: null, label: label, on: false }) - 1;
      $('unit-chips').insertAdjacentHTML('beforeend', unitChip(units[i], i));
    }
    setUnit(i, true);
  }
  if ($('units-box')) {
    $('units-box').addEventListener('toggle', unitCount);
    $('unit-chips').addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-unit]');
      if (b) { var i = +b.getAttribute('data-unit'); setUnit(i, !units[i].on); }
    });
    $('unit-new').addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && !ev.isComposing) { ev.preventDefault(); addUnit(); }
    });
    $('unit-new').addEventListener('change', addUnit); // getippt, aber nicht hinzugefügt
    // ohne blur/change vor dem Klick: sonst rutscht der Knopf unter dem Finger weg
    $('unit-add').addEventListener('mousedown', function (ev) { ev.preventDefault(); });
    $('unit-add').addEventListener('click', function () { addUnit(); $('unit-new').focus(); });
  }

  /* ---------- Fahrzeuge ---------- */
  function renderVehicles() {
    var box = $('veh-list');
    if (!box) return;
    var vs = cfg.lists.vehicles;
    var chosen = {};
    data.vehicles.forEach(function (v) { chosen[v.id] = v; });
    var anyTime = !!cfg.modules.vehicle_times && data.vehicles.some(hasTime);
    box.innerHTML = vs.items.map(function (v) {
      var c = chosen[v.id];
      var sub = [v.source === 'divera' ? 'Divera' : 'eigenes Fahrzeug', v.radio_call_sign, v.license_plate].filter(Boolean).join(' · ');
      var f = c ? cfg.fields.vehicle.map(function (d) { return fieldControl(d, c.fields[d.id], 'vehicle', v.id); }).join('') : '';
      // Zeit-Knopf neben (nicht in) der Umschaltzeile, sonst schaltet ein Klick das Fahrzeug ab
      var tb = c && timeBtnOn(c, 'v') ? timeBtn(c, 'v', v.label) : '';
      var tm = c ? (timeMark(c) || (anyTime ? '<div class="ptq">ganze Zeit</div>' : '')) : '';
      return '<div class="veh' + (c ? ' on' : '') + (c && c.status_added ? ' auto' : '') + '"' + (c && vTimeIssue(c) ? ' data-req="vtime"' : '') + '><div class="vh"><div class="top-row" data-veh="' + esc(v.id) + '" role="button" tabindex="0" aria-pressed="' + (c ? 'true' : 'false') + '"><span class="vck">' + ic('check') + '</span>' +
        '<div class="nm"><b>' + esc(v.label) + '</b><span>' + esc(sub) + '</span></div></div>' + tb + '</div>' + (c && c.status_added ? '<div class="vtl">' + tm + '<span class="vauto">' + (tm ? '· ' : '') + 'lt. Divera Status</span></div>' : tm) + f + '</div>';
    }).join('') || '<span class="hint">Keine Fahrzeuge hinterlegt.</span>';
    sums();
  }
  if ($('veh-list')) {
    var vehToggle = function (row) {
      var id = row.getAttribute('data-veh');
      var i = -1;
      data.vehicles.forEach(function (v, k) { if (v.id === id) i = k; });
      if (i > -1) data.vehicles.splice(i, 1);
      else {
        var fields = {};
        cfg.fields.vehicle.forEach(function (d) { fields[d.id] = null; });
        data.vehicles.push({ id: id, label: vehById[id].label, source: vehById[id].source, fields: fields });
      }
      renderVehicles();
      changed();
    };
    $('veh-list').addEventListener('click', function (ev) {
      var t = ev.target.closest('[data-vtime]');
      if (t) { timeDialog('v', t.getAttribute('data-vtime')); return; }
      var row = ev.target.closest('[data-veh]'); if (row) vehToggle(row);
    });
    $('veh-list').addEventListener('keydown', function (ev) {
      var row = ev.target.closest('[data-veh]');
      if (row && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); vehToggle(row); }
    });
    if ($('veh-times')) $('veh-times').addEventListener('click', function () {
      if (!data.start) { toast('Bitte zuerst den Beginn eintragen.', 'warn'); return; }
      if (!data.vehicles.length) { toast('Bitte zuerst die Fahrzeuge auswählen.', 'warn'); return; }
      if (!data.vehicles.some(hasTime)) { vehTimesFetch(); return; }
      var d = dialog('<h2>' + ic('clock') + 'Zeiten aus Divera</h2><p>Vorhandene Aus- und Einrückzeiten werden mit den Statuswechseln aus Divera überschrieben.</p>' +
        '<div class="acts"><button type="button" class="btn pri" data-act="ok">' + ic('check') + 'Überschreiben</button><button type="button" class="btn" data-act="cancel">Abbrechen</button></div>');
      d.el.addEventListener('click', function (ev) {
        var a = ev.target.closest('[data-act]');
        if (!a) { if (ev.target === d.el) d.close(); return; }
        d.close();
        if (a.getAttribute('data-act') === 'ok') vehTimesFetch();
      });
    });
    if (cfg.lists.vehicles.stale) banner('vstale', 'warn', 'Divera nicht erreichbar – Fahrzeug-Stand vom ' + esc(fmtDt(cfg.lists.vehicles.fetched_at) || 'unbekannt') + '.');
  }

  // Aus-/Einrückzeiten aus dem Divera-Statusprotokoll (Status 3 / erster Status 2 danach); Hinweise je Fahrzeug im Dialog
  function vehTimesFetch() {
    var lock = window.EUEDOK.busy('Fahrzeugzeiten werden abgefragt …', 'Divera247 wird nach den Statuswechseln gefragt.', true);
    api('divera_vehicle_times', { n: cfg.number, data: { start: data.start, end: data.end, vehicles: data.vehicles.map(function (v) { return { id: v.id }; }) } }).then(function (res) {
      lock.close();
      if (!res.ok) { toast(res.error || 'Divera nicht erreichbar.', 'err'); return; }
      var set = 0, silent = false, notes = [];
      data.vehicles.forEach(function (v) {
        var t = res.times[v.id];
        if (!t) return;
        if (t.status_times && Object.keys(t.status_times).length) { v.status_times = Object.assign({}, v.status_times, t.status_times); silent = true; }
        if (t.from || t.to) {
          delete v.from; delete v.to;
          if (t.from) v.from = t.from;
          if (t.to) v.to = t.to;
          set++;
        }
        if (t.note) notes.push('<li><b>' + esc(v.label) + '</b> – ' + esc(t.note) + '</li>');
      });
      renderVehicles();
      if (set || silent) changed();
      if (!notes.length) { toast(set === 1 ? 'Zeit für 1 Fahrzeug übernommen.' : 'Zeiten für ' + set + ' Fahrzeuge übernommen.', 'ok'); return; }
      var d = dialog('<h2>' + ic('clock') + 'Zeiten aus Divera</h2><p>' + (set ? 'Übernommen für ' + set + ' von ' + data.vehicles.length + ' Fahrzeugen.' : 'Keine Zeiten übernommen.') + '</p><ul class="small">' + notes.join('') + '</ul>' +
        '<div class="acts"><button type="button" class="btn pri" data-act="ok">OK</button></div>');
      d.el.addEventListener('click', function (ev) { if (ev.target === d.el || ev.target.closest('[data-act]')) d.close(); });
    });
  }

  /* ---------- Divera-Bezug ---------- */
  function renderDiveraRef() {
    var d = R.divera;
    if (!d) return;
    $('divera-ref').hidden = false;
    $('divera-ref-text').innerHTML = (d.type === 'alarm' ? 'Alarm' : 'Termin') + ' Nr. ' + esc(d.id) + ' · <b>' + esc(d.title) + '</b>' + (d.text ? '<br><span class="muted">' + esc(d.text).replace(/\n/g, '<br>') + '</span>' : '');
    if ($('divera-btn')) $('divera-btn').hidden = true;
  }
  renderDiveraRef();

  /* ---------- Pflichtangaben ---------- */
  function missingList() {
    var m = [];
    var c = function (key, empty) { if (isReq(key) && empty) m.push(key); };
    c('start', !data.start);
    c('end', !data.end);
    c('location', !data.location.trim());
    c('subject', !data.subject.trim());
    c('narrative', !data.narrative.trim());
    if (cfg.modules.alert_source) c('alert_source', !data.alert_source || !(data.alert_source.id || (data.alert_source.label || '').trim()));
    if (cfg.modules.personnel) { c('personnel', data.personnel.every(atStation)); c('lead', !data.lead); }
    if (cfg.modules.equipment) c('equipment', !data.equipment.length);
    if (cfg.modules.vehicles) c('vehicles', !data.vehicles.length);
    cfg.fields.report.forEach(function (d) { if (d.required && data.custom_fields[d.id] == null) m.push('cf_' + d.id); });
    if (cfg.mode === 'qr' && !data.created_by) m.push('created_by');
    return m;
  }
  function totalRequired() {
    var n = cfg.required.filter(function (k) {
      if (k === 'type') return false;
      if (k === 'alert_source') return cfg.modules.alert_source;
      if (k === 'personnel' || k === 'lead') return cfg.modules.personnel;
      if (k === 'equipment') return cfg.modules.equipment;
      if (k === 'vehicles') return cfg.modules.vehicles;
      return true;
    }).length;
    n += cfg.fields.report.filter(function (d) { return d.required; }).length;
    if (cfg.mode === 'qr') n++;
    return n;
  }
  function paneOf(key) {
    var el = document.querySelector('[data-req="' + key + '"]');
    var pane = el && el.closest('.pane');
    return pane ? pane.getAttribute('data-pane') : 'basics';
  }
  function progress() {
    var miss = missingList();
    var total = totalRequired();
    var done = Math.max(0, total - miss.length);
    $('prog-text').textContent = 'Pflichtangaben ' + done + ' / ' + total;
    var bar = $('prog-bar');
    bar.querySelector('i').style.width = (total ? Math.round(done / total * 100) : 100) + '%';
    bar.classList.toggle('full', !miss.length);
    var missPanes = {};
    miss.forEach(function (k) { missPanes[paneOf(k)] = true; });
    document.querySelectorAll('#tabs button').forEach(function (b) {
      var p = b.getAttribute('data-pane');
      var label = b.textContent.trim();
      var done = !missPanes[p] && !b.classList.contains('on') && (visited[p] || wide.matches);
      b.classList.toggle('dn', done);
      b.innerHTML = (done ? ic('check') : '') + esc(label);
    });
    document.querySelectorAll('.miss-field').forEach(function (el) {
      var k = el.getAttribute('data-req');
      // ptime/vtime fehlen in missingList; diese Karten werden beim Korrigieren ohnehin neu aufgebaut
      if (miss.indexOf(k) < 0 && k !== 'ptime' && k !== 'vtime') el.classList.remove('miss-field');
    });
    return miss;
  }

  /* ---------- Tabs ---------- */
  var tabs = Array.prototype.slice.call(document.querySelectorAll('#tabs button'));
  function stickyOffset() {
    var h = 12;
    ['.tb', '#tabs'].forEach(function (sel) { var el = document.querySelector(sel); if (el && !el.hidden) h += el.getBoundingClientRect().height; });
    return h;
  }
  var visited = {};
  function showPane(name, scroll) {
    tabs.forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-pane') === name); });
    document.querySelectorAll('.pane').forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pane') === name); });
    var idx = tabs.findIndex(function (b) { return b.classList.contains('on'); });
    visited[name] = true;
    $('btn-next').hidden = wide.matches || idx >= tabs.length - 1;
    document.querySelector('.bb').classList.toggle('mid', idx < tabs.length - 1);
    progress();
    if (scroll !== false) {
      var pane = document.getElementById('pane-' + name);
      if (wide.matches && pane) {
        // unter Kopf- und Registerleiste (beide fixiert) landen, nicht dahinter
        var top = pane.getBoundingClientRect().top + window.pageYOffset - stickyOffset();
        window.scrollTo({ top: name === tabs[0].getAttribute('data-pane') ? 0 : Math.max(0, top), behavior: 'smooth' });
      } else window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  }
  tabs.forEach(function (b) { b.addEventListener('click', function () { showPane(b.getAttribute('data-pane')); }); });
  $('btn-next').addEventListener('click', function () {
    var idx = tabs.findIndex(function (b) { return b.classList.contains('on'); });
    if (idx < tabs.length - 1) showPane(tabs[idx + 1].getAttribute('data-pane'));
  });
  wide.addEventListener ? wide.addEventListener('change', function () { showPane(tabs[0].getAttribute('data-pane'), false); }) : null;

  /* ---------- Textbausteine ---------- */
  function tbDialog() {
    var blocks = cfg.lists.text_blocks || [], groups = [], sel = null;
    blocks.forEach(function (b) { if (groups.indexOf(b.group) < 0) groups.push(b.group); });
    var d = dialog('<h2>' + ic('text-plus') + 'Textbausteine<button type="button" class="tb-x" data-act="cancel" aria-label="Schließen">' + ic('x') + '</button></h2>' +
      '<input class="in" type="search" id="tb-q" placeholder="Baustein suchen" aria-label="Baustein suchen" autocomplete="off">' +
      '<div class="tb-list" id="tb-list"></div><button type="button" class="btn pri tb-ins" data-act="ins"></button>');
    d.el.firstChild.classList.add('tb-dlg');
    var list = d.el.querySelector('#tb-list'), q = d.el.querySelector('#tb-q'), ins = d.el.querySelector('[data-act="ins"]');
    var open = {}; // alle Gruppen zu: die erste ist nicht zwingend die passende
    function render() {
      var term = q.value.trim().toLowerCase(), html = '', hits = 0;
      groups.forEach(function (g) {
        var all = blocks.filter(function (b) { return b.group === g; });
        var vis = all.filter(function (b) { return !term || (b.name + ' ' + b.text).toLowerCase().indexOf(term) > -1; });
        if (!vis.length) return;
        hits++;
        var on = term ? true : !!open[g];
        html += '<div class="tb-grp' + (on ? ' on' : '') + '"><button type="button" class="tb-gh" data-g="' + esc(g) + '" aria-expanded="' + on + '"><b>' + esc(g) + '</b><span class="muted">' + all.length + '</span>' + ic('cd', 'tb-chev') + '</button>';
        if (on) vis.forEach(function (b) {
          html += '<button type="button" class="tb-row' + (sel === b.id ? ' on' : '') + '" data-b="' + esc(b.id) + '" aria-pressed="' + (sel === b.id) + '"><span class="tb-tx"><b>' + esc(b.name) + '</b><span>' + esc(b.text.split('\n')[0]) + '</span></span></button>';
        });
        html += '</div>';
      });
      list.innerHTML = html || '<p class="muted">Kein Baustein gefunden.</p>';
      ins.textContent = sel !== null ? 'Einfügen' : 'Baustein antippen';
      ins.classList.toggle('off', sel === null);
    }
    d.el.addEventListener('click', function (ev) {
      var g = ev.target.closest('[data-g]'), b = ev.target.closest('[data-b]'), a = ev.target.closest('[data-act]');
      if (g) { var k = g.getAttribute('data-g'); open[k] = !open[k]; render(); return; }
      if (b) { var id = b.getAttribute('data-b'); var hit = blocks.filter(function (x) { return String(x.id) === id; })[0]; sel = !hit || sel === hit.id ? null : hit.id; render(); return; }
      if (!a) { if (ev.target === d.el) d.close(); return; }
      if (a.getAttribute('data-act') === 'cancel') { d.close(); return; }
      var pick = blocks.filter(function (x) { return x.id === sel; })[0];
      if (!pick) return;
      var add = pick.text;
      var ta = $('f-narrative'), cur = ta.value;
      ta.value = (cur && !/\n$/.test(cur) ? cur + '\n' : cur) + add;
      ta.dispatchEvent(new Event('input', { bubbles: true })); // gleicher Weg wie Tippen: data + changed()
      d.close();
      ta.focus();
      ta.scrollTop = ta.scrollHeight;
    });
    q.addEventListener('input', render);
    render();
  }
  if ($('tb-open')) $('tb-open').addEventListener('click', tbDialog);

  /* ---------- Spracheingabe ---------- */
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition, rec = null, recBtn = null;
  function speechReset() {
    if (recBtn) { recBtn.classList.remove('on'); recBtn.setAttribute('aria-pressed', 'false'); recBtn.title = recBtn.dataset.t || 'Spracheingabe starten'; recBtn.setAttribute('aria-label', 'Spracheingabe starten'); }
    rec = recBtn = null;
  }
  function speechStop() { if (rec) { var r = rec; speechReset(); r.stop(); } }
  function speechStart(btn) {
    var ta = $(btn.dataset.speech);
    if (!ta || ta.disabled || ta.readOnly) return;
    var r = rec = new SR();
    r.lang = 'de-DE'; r.continuous = true; r.interimResults = true;
    r.onresult = function (e) {
      for (var i = e.resultIndex; i < e.results.length; i++) {
        if (!e.results[i].isFinal) continue;
        var t = e.results[i][0].transcript.trim(), v = ta.value;
        if (!t) continue;
        if (!v || /[.!?\n]\s*$/.test(v)) t = t.charAt(0).toUpperCase() + t.slice(1);
        ta.value = v + (v && !/\s$/.test(v) ? ' ' : '') + t;
        ta.dispatchEvent(new Event('input', { bubbles: true }));
      }
    };
    r.onerror = function (e) {
      if (e.error === 'not-allowed' || e.error === 'service-not-allowed') toast('Mikrofon nicht erlaubt.', 'warn');
    };
    r.onend = function () { if (rec === r) speechReset(); };
    recBtn = btn;
    btn.classList.add('on'); btn.setAttribute('aria-pressed', 'true');
    btn.title = 'Spracheingabe beenden'; btn.setAttribute('aria-label', 'Spracheingabe beenden');
    try { r.start(); } catch (x) { speechReset(); }
  }
  if (SR) {
    document.querySelectorAll('[data-speech]').forEach(function (b) {
      b.hidden = false;
      b.addEventListener('click', function (ev) { ev.preventDefault(); var same = recBtn === b; speechStop(); if (!same) speechStart(b); });
    });
    document.addEventListener('visibilitychange', function () { if (document.hidden) speechStop(); });
    window.addEventListener('pagehide', speechStop);
  }

  /* ---------- Dialog ---------- */
  function dialog(html) {
    var bg = document.createElement('div');
    bg.className = 'dlg-bg';
    bg.innerHTML = '<div class="dlg" role="dialog" aria-modal="true">' + html + '</div>';
    document.body.appendChild(bg);
    var first = bg.querySelector('button.pri') || bg.querySelector('button');
    if (first) first.focus();
    return { el: bg, close: function () { bg.remove(); } };
  }

  /* ---------- Divera ---------- */
  function diveraLookup(auto) {
    var isAlarm = cfg.divera.lookup === 'alarm';
    if (!auto) toast('Frage Divera ab …', 'info');
    api('divera_candidates', { n: cfg.number }).then(function (res) {
      if (!res.ok) {
        if (!auto || res.offline || res.unreachable) toast('Divera nicht erreichbar – bitte manuell ausfüllen.', 'warn');
        return;
      }
      if (!res.items.length) {
        if (!auto) toast(isAlarm ? 'Kein Alarm in den letzten ' + res.window + ' h.' : 'Kein Termin in den letzten ' + res.window + ' h.', 'info');
        return;
      }
      var sel = res.items[0].id;
      var list = res.items.map(function (c, i) {
        return '<button type="button" class="cand' + (i === 0 ? ' on' : '') + '" data-cand="' + esc(c.id) + '"><b>' + esc(c.title) + '</b>' +
          '<span>' + esc(fmtDt(c.start)) + (c.address ? ' · ' + esc(c.address) : '') + '</span>' +
          '<span>' + (isAlarm ? 'Rückmeldungen „eingesetzt“: ' : 'Zusagen: ') + c.attending + '</span>' +
          (c.imported_in ? '<span class="warn">' + ic('alert') + ' bereits in ' + esc(c.imported_in) + '</span>' : '') + '</button>';
      }).join('');
      var d = dialog('<h2>' + ic('radio') + (isAlarm ? 'Einsatz in Divera gefunden' : 'Übung in Divera gefunden') + '<button type="button" class="tb-x" data-act="skip" aria-label="Schließen">' + ic('x') + '</button></h2>' +
        (res.items.length > 1 ? '<p class="muted small dv-hint">' + res.items.length + (isAlarm ? ' Alarme' : ' Termine') + ' im Zeitfenster – bitte auswählen.</p>' : '') +
        '<div class="tb-list">' + list + '</div>' +
        '<div class="dv-foot"><div class="acts"><button type="button" class="btn pri" data-act="take">' + ic('check') + 'Übernehmen</button><button type="button" class="btn" data-act="skip">Ohne Divera-Daten weiter</button></div>' +
        '<p class="muted small">Übernommen werden Zeit, Stichwort, Ort' + (cfg.modules.personnel ? ', Personal' : '') + (isAlarm && cfg.modules.vehicles ? ', Fahrzeuge' : '') + '. Alles bleibt änderbar.</p></div>');
      d.el.firstChild.classList.add('dv-dlg');
      d.el.addEventListener('click', function (ev) {
        var c = ev.target.closest('[data-cand]');
        if (c) {
          sel = c.getAttribute('data-cand');
          d.el.querySelectorAll('.cand').forEach(function (x) { x.classList.toggle('on', x === c); });
          return;
        }
        var a = ev.target.closest('[data-act]');
        if (!a) return;
        if (a.getAttribute('data-act') === 'skip') { d.close(); return; }
        a.disabled = true;
        save().then(function () {
          return api('divera_import', { n: cfg.number, source: cfg.divera.lookup, id: sel });
        }).then(function (r) {
          d.close();
          if (!r.ok) { toast(r.error || 'Übernahme fehlgeschlagen', 'err'); return; }
          applyImport(r.report, r.rev);
          toast('Aus Divera übernommen.' + (r.status_added && r.status_added.length ? ' Laut Fahrzeugstatus ergänzt: ' + r.status_added.join(', ') + '.' : ''), 'ok');
        });
      });
    });
  }
  function applyImport(rep, newRev) {
    rev = newRev;
    R = rep;
    ['start', 'end', 'location', 'subject'].forEach(function (k) { data[k] = rep[k] || ''; var el = $('f-' + k); if (el) el.value = data[k]; });
    data.alert_source = rep.alert_source;
    data.personnel = rep.personnel.map(function (p) {
      if (!peopleById[p.id]) peopleById[p.id] = { id: p.id, name: p.name, divera_id: p.divera_id };
      return pEntry(p);
    });
    data.vehicles = (rep.vehicles || []).map(function (v) {
      if (!vehById[v.id]) { vehById[v.id] = { id: v.id, label: v.label, source: v.source }; cfg.lists.vehicles.items.push(vehById[v.id]); }
      return vEntry(v);
    });
    duration(); renderAlert(); renderPeople(); renderVehicles(); renderDiveraRef(); progress();
    if (data.lead) changed(); // automatisch gesetzten Einheitsführer speichern
    clearBackup();
  }
  if ($('divera-btn')) $('divera-btn').addEventListener('click', function () { diveraLookup(false); });

  /* ---------- Bildanhänge ---------- */
  function renderAttachments() {
    var box = $('attach-list');
    if (!box) return;
    box.innerHTML = data.attachments.map(function (a, i) {
      return '<div class="att"><img src="' + esc(cfg.urls.attachments + encodeURIComponent(a.file)) + '" alt="Anlage ' + (i + 1) + '">' +
        '<input class="in" data-att="' + i + '" maxlength="120" aria-label="Beschriftung Anlage ' + (i + 1) + '" placeholder="Beschriftung, z. B. Checkliste Atemschutz" value="' + esc(a.caption) + '">' +
        '<button type="button" class="btn sm" data-att-del="' + i + '" aria-label="Anlage ' + (i + 1) + ' entfernen">' + ic('trash') + '</button></div>';
    }).join('');
    $('attach-count').textContent = data.attachments.length + ' / ' + MAX_ATT;
    if ($('attach-camera')) $('attach-camera').disabled = $('attach-gallery').disabled = data.attachments.length + attachBusy >= MAX_ATT;
  }
  // längste Kante höchstens 2000 px, JPEG 85 %; createImageBitmap dreht nach EXIF-Ausrichtung
  function downscale(file) {
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bm) {
      var s = Math.min(1, 2000 / Math.max(bm.width, bm.height));
      var c = document.createElement('canvas');
      c.width = Math.round(bm.width * s);
      c.height = Math.round(bm.height * s);
      var ctx = c.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(bm, 0, 0, c.width, c.height);
      if (bm.close) bm.close();
      return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', 0.85); });
    });
  }
  function addImage(file) {
    if (data.attachments.length + attachBusy >= MAX_ATT) { toast('Höchstens ' + MAX_ATT + ' Bilder pro Bericht.', 'warn'); return Promise.resolve(); }
    attachBusy++;
    renderAttachments();
    return downscale(file).then(function (blob) {
      if (!blob) throw new Error('leer');
      var fd = new FormData();
      fd.append('n', cfg.number);
      fd.append('rev', rev);
      fd.append('image', blob, 'foto.jpg');
      return fetch(cfg.urls.api + '?action=attachment_add', { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.EUEDOK.csrf }, body: fd })
        .then(function (r) { return r.json(); });
    }).then(function (res) {
      if (res.conflict) { banner('conflict', 'warn', esc(res.error) + ' Deine Eingaben sind auf diesem Gerät gesichert.', [{ text: 'Neu laden', fn: function () { location.reload(); } }]); return; }
      if (!res.ok) { toast(res.error || 'Bild konnte nicht hochgeladen werden.', 'err'); return; }
      rev = res.rev;
      data.attachments.push({ file: res.attachment.file, caption: '' });
    }).catch(function () {
      toast('Bild konnte nicht gelesen oder hochgeladen werden.', 'err');
    }).then(function () {
      attachBusy--;
      renderAttachments();
      backup();
    });
  }
  if ($('attach-list')) {
    [['attach-camera', 'attach-in-camera'], ['attach-gallery', 'attach-in-gallery']].forEach(function (p) {
      if (!$(p[0])) return;
      $(p[0]).addEventListener('click', function () { $(p[1]).click(); });
      $(p[1]).addEventListener('change', function (ev) {
        var files = Array.prototype.slice.call(ev.target.files);
        ev.target.value = '';
        // nacheinander hochladen, damit die Obergrenze sicher greift
        files.reduce(function (chain, f) { return chain.then(function () { return addImage(f); }); }, Promise.resolve());
      });
    });
    $('attach-list').addEventListener('input', function (ev) {
      var i = ev.target.getAttribute('data-att');
      if (i === null) return;
      data.attachments[+i].caption = ev.target.value;
      changed();
    });
    $('attach-list').addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-att-del]');
      if (!b) return;
      data.attachments.splice(+b.getAttribute('data-att-del'), 1);
      renderAttachments();
      changed();
    });
    renderAttachments();
  }

  /* ---------- Abschließen ---------- */
  function markMissing(miss, srv) {
    miss.forEach(function (k) {
      var el = document.querySelector('[data-req="' + k + '"]');
      if (el) el.classList.add('miss-field');
    });
    var first = miss[0];
    showPane(paneOf(first), false);
    var el = document.querySelector('[data-req="' + first + '"]');
    if (el) {
      var y = el.getBoundingClientRect().top + window.pageYOffset - stickyOffset() - 8;
      window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
      var f = el.matches('input,textarea,select') ? el : el.querySelector('input,textarea,select');
      if (f) setTimeout(function () { f.focus({ preventScroll: true }); }, 300);
    }
    var labels = miss.map(function (k) { return (srv && srv[k]) || (k === 'personnel' && data.personnel.length ? 'mindestens eine ausgerückte Person' : cfg.required_labels[k]) || (k === 'created_by' ? 'Erstellt durch' : k === 'ptime' || k === 'vtime' ? 'passende abweichende Zeit' : k.replace(/^cf_/, '')); });
    toast('Es fehlt noch: ' + labels.join(', '), 'warn');
  }

  $('btn-close').addEventListener('click', function () {
    if (attachBusy > 0) { toast('Bitte kurz warten, Bilder werden noch hochgeladen.', 'warn'); return; }
    addUnit(); // iOS nimmt beim Antippen eines Knopfs den Fokus nicht weg
    var miss = missingList();
    if (data.personnel.some(function (p) { return timeIssue(p); })) miss.push('ptime');
    if (data.vehicles.some(vTimeIssue)) miss.push('vtime');
    if (miss.length) { markMissing(miss); return; }
    var d = dialog('<h2>' + ic('check') + (cfg.correction ? 'Korrektur abschließen?' : 'Bericht abschließen?') + '</h2>' +
      '<p>' + esc(cfg.type.title) + ' <b>' + esc(cfg.number) + '</b> wird als PDF und JSON gespeichert' + (cfg.correction ? ' und als Korrektur erneut versendet.' : ' und per Mail versendet.') + '</p>' +
      (cfg.mode === 'qr' ? '<p class="muted small">Danach kann der Bericht nur noch nach Anmeldung geändert werden.</p>' : '') +
      '<div class="acts"><button type="button" class="btn pri" data-act="ok">' + ic('check') + 'Abschließen</button><button type="button" class="btn" data-act="no">Weiter bearbeiten</button></div>');
    d.el.addEventListener('click', function (ev) {
      var a = ev.target.closest('[data-act]');
      if (!a) return;
      if (a.getAttribute('data-act') === 'no') { d.close(); return; }
      d.close();
      var lock = window.EUEDOK.busy(cfg.correction ? 'Korrektur wird abgeschlossen …' : 'Bericht wird abgeschlossen …',
        (cfg.correction ? 'PDF wird neu erzeugt' : 'PDF wird erzeugt') + (cfg.mail ? (cfg.correction ? ' und erneut per Mail versendet.' : ' und per Mail versendet.') : '.'), true);
      clearTimeout(saveTimer);
      api('close', { n: cfg.number, rev: rev, data: data }).then(function (res) {
        lock.close();
        if (res.ok) { finish(res); return; }
        if (res.missing) { markMissing(Object.keys(res.missing), res.missing); return; }
        if (res.offline) { toast('Keine Verbindung – Abschließen braucht Netz. Deine Eingaben sind auf dem Gerät gesichert.', 'warn'); return; }
        if (res.conflict) { banner('conflict', 'warn', esc(res.error), [{ text: 'Neu laden', fn: function () { location.reload(); } }]); return; }
        toast(res.error || 'Abschließen fehlgeschlagen', 'err');
      });
    });
  });

  function finish(res) {
    closed = true;
    clearBackup();
    var mail = res.mail || {};
    var mailHtml = mail.status === 'sent' ? '<div class="msg ok">' + ic('send') + '<span>Per Mail versendet an ' + esc((mail.to || []).join(', ')) + '</span></div>'
      : mail.status === 'failed' ? '<div class="msg warn">' + ic('alert') + '<span>Bericht ist gespeichert, aber der Mailversand ist fehlgeschlagen' + (cfg.mode === 'qr' ? ' – die Leitung sieht das in der Übersicht.' : '. In der Übersicht „Erneut senden“.') + '</span></div>'
      : '<div class="msg info">' + ic('mail') + '<span>Mailversand ist ausgeschaltet – Bericht ist gespeichert.</span></div>';
    var acts = '<a class="btn pri block" href="' + esc(res.pdf_url || cfg.urls.pdf) + '" target="_blank" rel="noopener"' + (cfg.mode === 'qr' ? '' : ' data-pdf="' + esc(cfg.number) + '.pdf"') + '>' + ic('file') + 'PDF ansehen / herunterladen</a>';
    if (cfg.mode === 'qr') {
      acts += '<a class="btn block" href="' + esc(cfg.urls.restart) + '">' + ic('plus') + 'Weiteren Bericht erstellen</a>' +
        '<p class="muted small">Das PDF ist hier 24 Stunden auf diesem Gerät abrufbar.</p>';
    } else {
      acts += '<a class="btn block" href="' + esc(cfg.urls.home) + '">' + ic('home') + 'Zur Startseite</a>';
    }
    document.getElementById('tabs').hidden = true;
    document.querySelector('.bb').hidden = true;
    $('banners').innerHTML = '';
    setSave('', 'Abgeschlossen');
    $('form').innerHTML = '<div class="done" style="grid-column:1/-1"><div class="ok-ic">' + ic('check') + '</div><h1>' + esc(cfg.number) + ' abgeschlossen</h1>' +
      '<p class="muted">' + esc(cfg.type.title) + (res.correction ? ' · Korrektur ' + res.correction : '') + '</p>' +
      '<div class="stack" style="width:100%;max-width:440px">' + mailHtml + acts + '</div></div>';
    window.scrollTo(0, 0);
  }

  /* ---------- Start ---------- */
  renderPeople();
  // Einheitsführer beim Öffnen automatisch gesetzt (ältere Entwürfe) → speichern
  if (data.lead && data.lead !== R.lead && cfg.status === 'draft') setTimeout(changed, 0);
  renderEquipment();
  renderUnits();
  renderVehicles();
  showPane(tabs[0].getAttribute('data-pane'), false);

  // Auf diesem Gerät liegen neuere Eingaben, die den Server nicht erreicht haben?
  try {
    var bk = JSON.parse(localStorage.getItem(LS_KEY) || 'null');
    if (bk && bk.data && JSON.stringify(bk.data) !== JSON.stringify(data)) {
      banner('restore', 'info', 'Auf diesem Gerät gibt es noch nicht gespeicherte Eingaben vom ' + esc(fmtDt(bk.at)) + '.', [
        { text: 'Übernehmen', fn: function () { Object.keys(bk.data).forEach(function (k) { if (k !== 'attachments') data[k] = bk.data[k]; });
          ['start', 'end', 'location', 'subject', 'narrative', 'defects'].forEach(function (k) { var el = $('f-' + k); if (el) el.value = data[k] || ''; });
          if (cb) cb.value = data.created_by || '';
          data.personnel.forEach(function (p) { if (!peopleById[p.id]) peopleById[p.id] = { id: p.id, name: p.name }; });
          duration(); renderAlert(); renderReportFields(); renderPeople(); renderEquipment(); renderUnits(); renderVehicles(); openDefects(); banner('restore'); changed(); } },
        { text: 'Verwerfen', fn: function () { clearBackup(); banner('restore'); } }
      ]);
    } else if (bk) {
      clearBackup();
    }
  } catch (e) { /* egal */ }

  if (cfg.correction) setSave('busy', 'wird erst beim Abschließen gespeichert');
  if (cfg.divera.ask) diveraLookup(true);

  window.addEventListener('beforeunload', function (ev) {
    if (!closed && (saving || $('save-state').classList.contains('busy'))) { ev.preventDefault(); ev.returnValue = ''; }
  });
})();
