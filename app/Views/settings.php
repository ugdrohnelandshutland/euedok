<?php
use Euedok\Analysis;
use Euedok\Auth;
use Euedok\Confirmations;
use Euedok\Divera;
use Euedok\Log;
use Euedok\MasterData;
use Euedok\QrAccess;
use Euedok\Reports;
use Euedok\Settings;
use Euedok\SettingsPage;
use Euedok\Supplements;
use Euedok\Updater;

$unit = Settings::unit();
$md = Settings::masterData();
$action = static fn (string $a) => e(base_url('settings/' . $section . '?action=' . $a));
$sw = static fn (string $name, bool $on, string $extra = '') => '<span class="sw"><input type="checkbox" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . $extra . '><span></span></span>';
$toggle = static fn (string $name, bool $on, string $title, string $sub = '') => '<label class="toggle-row"><span class="tx"><b>' . e($title) . '</b>' . ($sub !== '' ? '<span>' . e($sub) . '</span>' : '') . '</span>' . $sw($name, $on) . '</label>';
$mv = '<span class="mv"><button type="button" data-move="up" aria-label="nach oben" style="transform:rotate(-90deg)">' . icon('cr') . '</button><button type="button" data-move="down" aria-label="nach unten">' . icon('cd') . '</button></span>';
// Zellen der Listen-Editoren: Beschriftung am Handy sichtbar (am PC steht sie in der Kopfzeile)
$cell = static fn (string $label, string $control, string $cls = '') => '<label class="cell ' . $cls . '"><span class="cl">' . e($label) . '</span>' . $control . '</label>';
$swCell = static fn (string $label, string $name, bool $on, string $extra = '') => '<label class="cell sw-cell" title="' . e($label) . '"><span class="cl">' . e($label) . '</span>' . $sw($name, $on, $extra) . '</label>';
$mvCell = '<div class="cell mv-cell"><span class="cl">Reihenfolge</span>' . $mv . '</div>';
$delCell = static fn (string $title) => '<div class="cell mv-cell"><span class="cl">Reihenfolge</span><span class="tb-ed">' . $mv . '<button type="button" class="tb-del" data-remove-field aria-label="' . e($title) . '" title="' . e($title) . '">' . icon('x') . '</button></span></div>';

/**
 * Einfache Liste: Bezeichnung (+ Zusatzspalten) + aktiv + Reihenfolge; mit $deletable Löschen statt „aktiv“.
 * @param array<string,string> $cols Schlüssel → Überschrift (erste Spalte = Bezeichnung)
 */
$listEditor = static function (string $name, array $items, array $cols, bool $sortable = false, bool $deletable = false) use ($cell, $swCell, $mvCell, $delCell): string {
    $grid = 'grid-template-columns:' . implode(' ', array_map(static fn ($k) => $k === 'keywords' ? 'minmax(0,2fr)' : 'minmax(0,1fr)', array_keys($cols))) . ($deletable ? ' 124px' : ' 64px 80px');
    $row = static function ($idx, array $it) use ($cols, $name, $cell, $swCell, $mvCell, $delCell, $deletable, $grid): string {
        $h = '<div class="ed-row' . (!$deletable && empty($it['active']) && isset($it['id']) ? ' inactive' : '') . '" style="' . $grid . '">';
        $h .= '<input type="hidden" name="' . $name . '[' . $idx . '][id]" value="' . e($it['id'] ?? '') . '">';
        $first = true;
        foreach ($cols as $k => $title) {
            $h .= $cell($title, '<input class="in"' . ($k === 'email' ? ' type="email" inputmode="email" autocapitalize="none"' : ($k === 'keywords' ? ' maxlength="500"' : '')) . ' name="' . $name . '[' . $idx . '][' . $k . ']" value="' . e($it[$k] ?? '') . '" placeholder="' . e($title) . '">', $first || $k === 'email' || $k === 'keywords' ? 'wide' : '');
            $first = false;
        }
        $h .= ($deletable ? $delCell('Eintrag löschen') : $swCell('aktiv', $name . '[' . $idx . '][active]', !isset($it['id']) || !empty($it['active'])) . $mvCell) . '</div>';
        return $h;
    };
    $out = '<div class="ed-head" style="' . $grid . '">';
    foreach ($cols as $title) {
        $out .= '<span>' . e($title) . '</span>';
    }
    $out .= ($deletable ? '' : '<span>aktiv</span>') . '<span></span></div><div id="list-' . $name . '">';
    foreach (array_values($items) as $i => $it) {
        $out .= $row($i, $it);
    }
    $out .= '</div><template id="list-' . $name . '-tpl">' . $row('__i__', []) . '</template>';
    $out .= '<button type="button" class="btn sm" data-add-row="list-' . $name . '" style="margin-top:10px">' . icon('plus') . 'Hinzufügen</button>';
    if ($sortable) {
        $out .= ' <button type="button" class="btn sm" data-sort-rows="list-' . $name . '" style="margin-top:10px;margin-left:6px">' . icon('sort') . 'Alphabetisch sortieren</button>';
    }
    return $out;
};
?>
<?php $sectionLabel = SettingsPage::SECTIONS[$section][0]; ?>
<?php /* Am Handy: /settings = nur Übersicht, /settings/<bereich> = nur Inhalt (Umschaltung per CSS); am PC immer beides */ ?>
<main class="wrap <?= $explicit ? 'is-section' : 'is-index' ?>">
  <a class="set-back" href="<?= e(base_url('settings')) ?>"><?= icon('cl') ?>Einstellungen</a>
  <h1><span class="h-desk">Einstellungen</span><span class="h-mob"><?= e($explicit ? $sectionLabel : 'Einstellungen') ?></span></h1>
  <div class="set">
    <nav class="set-nav" aria-label="Bereiche">
      <?php $grp = null; foreach (SettingsPage::SECTIONS as $k => [$label, $ic, $g]): ?>
      <?php if ($g !== $grp): $grp = $g; ?><div class="set-grp"><?= e($g) ?></div><?php endif; ?>
      <a href="<?= e(base_url('settings/' . $k)) ?>" class="<?= $k === $section ? 'on' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span><?= icon('cr', 'chev') ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="stack">

<?php if ($section === 'unit'): ?>
      <form method="post" action="<?= $action('save') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('shield') ?>Einheit</h3>
        <div class="row">
          <label class="f">Name der Einheit <input class="in" name="name" required value="<?= e($unit['name']) ?>"></label>
          <label class="f">Untertitel <input class="in" name="subtitle" value="<?= e($unit['subtitle']) ?>"></label>
        </div>
        <label class="f">App-Name auf dem Startbildschirm <input class="in" name="app_name" maxlength="30" value="<?= e($unit['app_name'] ?? '') ?>" placeholder="EÜDOK"><span class="hint">Steht unter dem Symbol, wenn EÜDOK am Handy zum Startbildschirm hinzugefügt wird. Leer = EÜDOK.</span></label>
        <div class="row">
          <label class="f">Akzentfarbe im PDF <input class="in" type="color" name="accent_color" value="<?= e($unit['accent_color']) ?>" style="padding:4px;max-width:120px"><span class="hint">Kopfzeile des Berichts-PDF</span></label>
          <label class="f">Öffentliche Adresse (für QR-Links, optional) <input class="in" name="public_url" value="<?= e($unit['public_url']) ?>" placeholder="https://berichte.example.de"></label>
        </div>
        <h3 style="margin-top:8px"><?= icon('file') ?>Fußzeile im PDF</h3>
        <p class="hint">Drei frei gestaltbare Bereiche. Text markieren und mit <b>F</b>, <i>K</i> oder <u>U</u> formatieren; Platzhalter werden im PDF ersetzt.</p>
        <?php $fp = \Euedok\Footer::parts($unit); ?>
        <div class="foot-ed">
          <?php foreach (\Euedok\Footer::POSITIONS as $pos => $posLabel): ?>
          <div class="foot-col">
            <label class="f" for="footer_<?= $pos ?>"><?= e($posLabel) ?></label>
            <div class="fmt-bar" role="toolbar" aria-label="Formatierung <?= e($posLabel) ?>">
              <button type="button" data-fmt="**" data-fmt-target="footer_<?= $pos ?>" title="Fett"><b>F</b></button>
              <button type="button" data-fmt="*" data-fmt-target="footer_<?= $pos ?>" title="Kursiv"><i>K</i></button>
              <button type="button" data-fmt="__" data-fmt-target="footer_<?= $pos ?>" title="Unterstrichen"><u>U</u></button>
              <select data-insert-target="footer_<?= $pos ?>" aria-label="Platzhalter einfügen">
                <option value="">{…} einfügen</option>
                <?php foreach (\Euedok\Footer::PLACEHOLDERS as $ph => $phLabel): ?><option value="<?= e($ph) ?>"><?= e($phLabel) ?></option><?php endforeach; ?>
              </select>
            </div>
            <textarea class="in foot-ta" id="footer_<?= $pos ?>" name="footer_<?= $pos ?>" rows="4" data-footer-part="<?= $pos ?>"><?= e($fp[$pos]) ?></textarea>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="sec-t" style="margin-top:4px">Vorschau</div>
        <div class="foot-prev" id="footer-preview" data-unit="<?= e($unit['name']) ?>"><div data-prev="left"></div><div data-prev="center"></div><div data-prev="right"></div></div>
        <label class="f">Hinweis unter „Defekte / Vorfälle“ <input class="in" name="defects_hint" value="<?= e($unit['defects_hint']) ?>"></label>
        <div class="row">
          <label class="f">Angemeldet bleiben (Tage) <input class="in" type="number" min="1" max="365" name="remember_days" value="<?= (int) $unit['remember_days'] ?>"></label>
          <label class="f">Zeitzone <input class="in" name="timezone" value="<?= e($unit['timezone']) ?>"></label>
        </div>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

<?php elseif ($section === 'types'): ?>
      <form method="post" action="<?= $action('save') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('file') ?>Berichtsarten &amp; Nummern</h3>
        <p class="hint">Nummernformat: {YYYY} = Jahr, {YY} = Jahr zweistellig, {NNN} = laufende Nummer (Zählung je Art und Jahr). Darstellung: „Einsatz (rot)“ = roter Block mit Sirene, „Neutral (blau)“ = blaugrauer Block mit Zielsymbol – betrifft nur die Anzeige, nicht PDF oder Nummern.</p>
        <?php
        $grid = 'grid-template-columns:minmax(0,1.3fr) minmax(0,1.1fr) 140px 120px 64px 80px';
        $typeRow = static function ($i, array $t) use ($cell, $swCell, $mvCell, $grid): string {
            $isNew = !isset($t['id']);
            $sel = static fn ($v, $cur) => $v === $cur ? ' selected' : '';
            return '<div class="ed-row" style="' . $grid . '">'
                . '<input type="hidden" name="types[' . $i . '][id]" value="' . e($t['id'] ?? '') . '">'
                . $cell('Bezeichnung', '<input class="in" name="types[' . $i . '][label]" value="' . e($t['label'] ?? '') . '" placeholder="z. B. Ausbildung">', 'wide')
                . $cell('Nummernformat', '<input class="in" name="types[' . $i . '][number_format]" value="' . e($t['number_format'] ?? '') . '" placeholder="A-{YYYY}-{NNN}">')
                . $cell('Darstellung', '<select class="in" name="types[' . $i . '][style]"><option value="calm"' . $sel('calm', $t['style'] ?? 'calm') . '>Neutral (blau)</option><option value="alert"' . $sel('alert', $t['style'] ?? '') . '>Einsatz (rot)</option></select>')
                . $cell('Divera', '<select class="in" name="types[' . $i . '][divera_source]"><option value="">kein Divera</option><option value="alarm"' . $sel('alarm', $t['divera_source'] ?? '') . '>Alarme</option><option value="event"' . $sel('event', $t['divera_source'] ?? '') . '>Termine</option></select>')
                . $swCell('aktiv', 'types[' . $i . '][active]', $isNew || !empty($t['active'])) . $mvCell
                . ($isNew ? $cell('Technische ID', '<input class="in" name="types[' . $i . '][new_id]" placeholder="Englisch, z. B. training">', 'wide full') : '')
                . '</div>';
        };
        ?>
        <div class="ed-head" style="<?= $grid ?>"><span>Bezeichnung</span><span>Nummernformat</span><span>Darstellung</span><span>Divera</span><span>aktiv</span><span></span></div>
        <div id="list-types"><?php foreach ($unit['report_types'] as $i => $t) { echo $typeRow($i, $t); } ?></div>
        <template id="list-types-tpl"><?= $typeRow('__i__', []) ?></template>
        <button type="button" class="btn sm" data-add-row="list-types"><?= icon('plus') ?>Berichtsart hinzufügen</button>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

<?php elseif ($section === 'modules'): ?>
      <form method="post" action="<?= $action('save') ?>" class="stack">
        <?= csrf_field() ?>
        <section class="card">
          <h3><?= icon('sliders') ?>Module</h3>
          <?= $toggle('mod_personnel', $unit['modules']['personnel'], 'Personal', 'Eingesetzte Personen und Leitung') ?>
          <?= $toggle('mod_equipment', $unit['modules']['equipment'], 'Geräte', 'Eingesetzte Geräte als Kacheln') ?>
          <?= $toggle('mod_vehicles', $unit['modules']['vehicles'], 'Fahrzeuge', 'Eingesetzte Fahrzeuge mit Fahrzeugfeldern') ?>
          <?= $toggle('mod_defects', $unit['modules']['defects'], 'Defekte / Vorfälle', 'Freitext mit Hinweis') ?>
          <?= $toggle('mod_other_units', $unit['modules']['other_units'], 'Weitere Einheiten', 'Nur bei Einsätzen: beteiligte Einheiten wie Polizei oder THW, Vorauswahl plus freie Eingabe') ?>
          <?= $toggle('mod_alert_source', $unit['modules']['alert_source'], 'Alarmierung', 'Schnellauswahl plus freie Eingabe') ?>
          <?= $toggle('mod_person_times', $unit['modules']['person_times'], 'Abweichende Zeiten pro Person', 'Später gekommen / früher gegangen, per Zeit-Knopf an der eingesetzten Person') ?>
          <?= $toggle('mod_at_station', $unit['modules']['at_station'], 'Am Gerätehaus verblieben', 'Nur bei Einsätzen: Personal, das nicht ausgerückt ist, mit einem Tipp markieren') ?>
          <label class="toggle-row sub"><span class="tx"><b>Gewertete Zeit</b><span>Ab Einsatzbeginn, höchstens bis zum Einsatzende</span></span><input class="in" type="text" inputmode="numeric" name="station_minutes" value="<?= (int) $unit['station_minutes'] ?>"><span class="muted small">min</span></label>
          <?= $toggle('mod_vehicle_times', $unit['modules']['vehicle_times'], 'Abweichende Zeiten pro Fahrzeug', 'Später ausgerückt / früher eingerückt, per Zeit-Knopf am eingesetzten Fahrzeug') ?>
          <?= $toggle('mod_attachments', $unit['modules']['attachments'] ?? false, 'Bildanhänge', 'Fotos mit Beschriftung im Bericht, im PDF je ein Bild pro Seite (bis zu 10)') ?>
        </section>
        <section class="card">
          <h3><?= icon('check') ?>Pflichtangaben zum Abschließen</h3>
          <div class="req-list">
            <?php foreach (Reports::requiredLabels() as $k => $label): ?>
            <label class="check"><input type="checkbox" name="req_<?= e($k) ?>" value="1"<?= in_array($k, $unit['required_fields'], true) ? ' checked' : '' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
          </div>
          <p class="hint">Pflicht-Zusatzfelder werden unter „Zusatzfelder“ festgelegt. Über QR ist „Erstellt durch“ immer Pflicht.</p>
        </section>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

<?php elseif ($section === 'fields'): ?>
      <form method="post" action="<?= $action('save') ?>" class="stack">
        <?= csrf_field() ?>
        <p class="muted">Felder werden deaktiviert statt gelöscht, damit alte Berichte vollständig bleiben. Sie erscheinen in Formular, PDF und JSON.</p>
        <?php
        $types = ['number' => 'Zahl', 'text' => 'Text', 'select' => 'Auswahl', 'checkbox' => 'Haken', 'date' => 'Datum'];
        $grid = 'grid-template-columns:minmax(0,1.3fr) 110px 80px 72px 72px 64px 80px';
        $fieldRow = static function (string $kind, $i, array $f) use ($cell, $swCell, $mvCell, $types, $grid): string {
            $n = 'fields_' . $kind . '[' . $i . ']';
            $isNew = !isset($f['id']);
            $opts = '';
            foreach ($types as $k => $l) {
                $opts .= '<option value="' . $k . '"' . (($f['type'] ?? 'number') === $k ? ' selected' : '') . '>' . $l . '</option>';
            }
            return '<div class="ed-row' . (!$isNew && empty($f['active']) ? ' inactive' : '') . '" style="' . $grid . '">'
                . '<input type="hidden" name="' . $n . '[id]" value="' . e($f['id'] ?? '') . '">'
                . $cell('Bezeichnung', '<input class="in" name="' . $n . '[label]" value="' . e($f['label'] ?? '') . '" placeholder="z. B. Atemschutz-Minuten">', 'wide')
                . $cell('Typ', '<select class="in" name="' . $n . '[type]" data-field-type>' . $opts . '</select>')
                . $cell('Einheit', '<input class="in" name="' . $n . '[unit]" value="' . e($f['unit'] ?? '') . '" placeholder="z. B. min">')
                . $swCell('Pflicht', $n . '[required]', !empty($f['required']))
                . $swCell('Summe', $n . '[show_total]', !empty($f['show_total']))
                . $swCell('aktiv', $n . '[active]', $isNew || !empty($f['active'])) . $mvCell
                . '<label class="cell wide full" data-options' . (($f['type'] ?? 'number') === 'select' ? '' : ' hidden') . '><span class="cl" style="display:block">Auswahlwerte (mit Komma getrennt)</span><input class="in" name="' . $n . '[options]" value="' . e(implode(', ', $f['options'] ?? [])) . '"></label>'
                . ($isNew ? $cell('Technische ID', '<input class="in" name="' . $n . '[new_id]" placeholder="Englisch, z. B. breathing_minutes">', 'wide full') : '<span class="hint wide full">ID: <span class="mono">' . e($f['id']) . '</span></span>')
                . '</div>';
        };
        $kinds = ['report' => ['Berichtsfelder', 'einmal je Bericht', 'file'], 'person' => ['Personenfelder', 'je eingesetzter Person (z. B. Atemschutz-Minuten)', 'users'], 'vehicle' => ['Fahrzeugfelder', 'je eingesetztem Fahrzeug (z. B. Kilometer)', 'truck']];
        foreach ($kinds as $kind => [$title, $sub, $ic]): ?>
        <section class="card">
          <h3><?= icon($ic) ?><?= e($title) ?> <span class="r muted small"><?= e($sub) ?></span></h3>
          <div class="ed-head" style="<?= $grid ?>"><span>Bezeichnung</span><span>Typ</span><span>Einheit</span><span>Pflicht</span><span>Summe</span><span>aktiv</span><span></span></div>
          <div id="list-f-<?= $kind ?>"><?php foreach (Settings::customFields()[$kind] as $i => $f) { echo $fieldRow($kind, $i, $f); } ?></div>
          <template id="list-f-<?= $kind ?>-tpl"><?= $fieldRow($kind, '__i__', []) ?></template>
          <button type="button" class="btn sm" data-add-row="list-f-<?= $kind ?>" style="margin-top:10px"><?= icon('plus') ?>Feld hinzufügen</button>
        </section>
        <?php endforeach; ?>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

<?php elseif ($section === 'personnel'): ?>
      <?php if (Divera::personnelFromDivera()): $p = Divera::personnel(); ?>
      <section class="card stack">
        <h3><?= icon('users') ?>Personal</h3>
        <div class="msg info"><?= icon('radio') ?><span>Wird in Divera247 verwaltet (live, kein Abgleich). Aktuell <?= count($p['items']) ?> <?= count($p['items']) === 1 ? 'Person' : 'Personen' ?><?= $p['stale'] ? ' – Divera nicht erreichbar, Stand ' . e(fmt_datetime($p['fetched_at'])) : '' ?>.</span></div>
        <p class="hint">Umstellen unter „Divera247 → Personalquelle“.</p>
      </section>
      <?php else: ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('users') ?>Personal</h3>
        <p class="hint" style="margin-bottom:10px">Angezeigt wird „Nachname, Vorname“; die E-Mail-Adresse ist optional und erscheint in keinem Bericht. Ausgeschiedene Personen deaktivieren statt löschen.</p>
        <?= $listEditor('personnel', $md['personnel'], ['lastname' => 'Nachname', 'firstname' => 'Vorname', 'email' => 'E-Mail']) ?>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>
      <?php endif; ?>

<?php elseif ($section === 'equipment'): ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('box') ?>Geräte</h3>
        <?= $listEditor('equipment', $md['equipment'], ['label' => 'Bezeichnung'], true) ?>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>

<?php elseif ($section === 'textblocks'): ?>
      <?php
      $tbGrid = 'grid-template-columns:minmax(0,1fr) minmax(0,1fr) 64px 124px';
      $tbMv = $delCell('Baustein entfernen');
      $tbRow = static function ($i, array $b) use ($cell, $swCell, $tbMv, $tbGrid): string {
          $n = 'text_blocks[' . $i . ']';
          return '<div class="ed-row' . (isset($b['id']) && empty($b['active']) ? ' inactive' : '') . '" style="' . $tbGrid . '">'
              . '<input type="hidden" name="' . $n . '[id]" value="' . e($b['id'] ?? '') . '">'
              . $cell('Name', '<input class="in" name="' . $n . '[name]" maxlength="80" value="' . e($b['name'] ?? '') . '" placeholder="z. B. Ölspur">', 'wide')
              . $cell('Gruppe', '<input class="in" name="' . $n . '[group]" maxlength="60" list="tb-groups" value="' . e($b['group'] ?? '') . '" placeholder="Allgemein">', 'wide')
              . $swCell('aktiv', $n . '[active]', !isset($b['id']) || !empty($b['active'])) . $tbMv
              . $cell('Text', '<textarea class="in" name="' . $n . '[text]" rows="4" maxlength="2000" placeholder="Text des Bausteins" style="min-height:90px;font-size:15px">' . e($b['text'] ?? '') . '</textarea>', 'wide full')
              . '</div>';
      };
      ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('file') ?>Textbausteine</h3>
        <p class="hint" style="margin-bottom:10px">Fertige Absätze für „Bericht / getroffene Maßnahmen“. Gruppen entstehen durch Eintippen eines neuen Gruppennamens und erscheinen in der Reihenfolge, in der sie hier zuerst vorkommen. Texte werden unverändert eingefügt. Mit × entfernte Bausteine werden erst beim Speichern gelöscht.</p>
        <datalist id="tb-groups"><?php foreach (array_unique(array_column($md['text_blocks'], 'group')) as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
        <div class="ed-head" style="<?= $tbGrid ?>"><span>Name</span><span>Gruppe</span><span>aktiv</span><span></span></div>
        <div id="list-text_blocks"><?php foreach (array_values($md['text_blocks']) as $i => $b) { echo $tbRow($i, $b); } ?></div>
        <template id="list-text_blocks-tpl"><?= $tbRow('__i__', []) ?></template>
        <button type="button" class="btn sm" data-add-row="list-text_blocks" style="margin-top:10px"><?= icon('plus') ?>Hinzufügen</button>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>

<?php elseif ($section === 'analysis'):
    $groups = MasterData::subjectGroups();
    $recent = array_slice(Reports::list(['status' => 'closed']), 0, 20);
    $names = array_map(static fn ($r) => Analysis::subjectGroup((string) $r['subject'], $groups), $recent);
    $hits = count(array_filter($names, static fn ($n) => $n !== Analysis::OTHER)); ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('chart') ?>Schlagwort-Gruppen</h3>
        <p class="hint" style="margin-bottom:10px">Für die Jahresübersicht: Ein Bericht gehört zur ersten Gruppe von oben, deren Suchwort im Thema / Stichwort vorkommt. Mehrere Suchwörter mit Komma trennen; ohne Suchwort gilt der Gruppenname. Was nirgends passt, zählt zu „<?= Analysis::OTHER ?>“.</p>
        <?= $listEditor('subject_groups', $md['subject_groups'], ['label' => 'Gruppe', 'keywords' => 'Suchwörter']) ?>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>
      <section class="card">
        <h3><?= icon('list') ?>Zuordnung der letzten Berichte</h3>
        <?php if (!$recent): ?>
        <p class="hint">Noch keine abgeschlossenen Berichte.</p>
        <?php else: ?>
        <p class="hint">Stand der gespeicherten Gruppen. <?= $hits ?> von <?= count($recent) ?> Berichten zugeordnet.</p>
        <?php foreach ($recent as $i => $r): ?>
        <div class="sg-row"><span><b><?= e($r['subject'] ?: 'ohne Thema') ?></b><span class="hint"><?= e($r['number'] . ' · ' . fmt_date($r['start'])) ?></span></span><span class="ut <?= $names[$i] === Analysis::OTHER ? 'wa' : 'acc' ?>"><?= e($names[$i]) ?></span></div>
        <?php endforeach; ?>
        <?php endif; ?>
      </section>

<?php elseif ($section === 'vehicles'): ?>
      <?php if (!Settings::moduleOn('vehicles')): ?><div class="msg warn"><?= icon('alert') ?><span>Das Modul „Fahrzeuge“ ist aus (Pflichtfelder &amp; Module).</span></div><?php endif; ?>
      <?php if (Divera::vehiclesFromDivera()): $v = Divera::vehicles(); ?>
      <section class="card stack">
        <h3><?= icon('truck') ?>Fahrzeuge</h3>
        <div class="msg info"><?= icon('radio') ?><span>Werden in Divera247 verwaltet (live, kein Abgleich). Aktuell <?= count($v['items']) ?> <?= count($v['items']) === 1 ? 'Fahrzeug' : 'Fahrzeuge' ?><?= $v['stale'] ? ' – Divera nicht erreichbar, Stand ' . e(fmt_datetime($v['fetched_at'])) : '' ?>.</span></div>
        <p class="hint">Umstellen unter „Divera247 → Fahrzeugquelle“.</p>
      </section>
      <?php else: ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('truck') ?>Fahrzeuge</h3>
        <p class="hint" style="margin-bottom:10px">Ausgeschiedene Fahrzeuge deaktivieren statt löschen.</p>
        <?= $listEditor('vehicles', $md['vehicles'], ['label' => 'Bezeichnung', 'radio_call_sign' => 'Funkrufname', 'license_plate' => 'Kennzeichen']) ?>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>
      <?php endif; ?>

<?php elseif ($section === 'alerts'): ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('radio') ?>Alarmierungsquellen (Schnellauswahl)</h3>
        <p class="hint" style="margin-bottom:10px">Frei eingegebene Quellen im Bericht werden hier nicht übernommen.</p>
        <?= $listEditor('alert_sources', $md['alert_sources'], ['label' => 'Bezeichnung']) ?>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>

<?php elseif ($section === 'units'): ?>
      <?php if (!Settings::moduleOn('other_units')): ?><div class="msg warn"><?= icon('alert') ?><span>Das Modul „Weitere Einheiten“ ist aus (Pflichtfelder &amp; Module).</span></div><?php endif; ?>
      <form method="post" action="<?= $action('save') ?>" class="card">
        <?= csrf_field() ?>
        <h3><?= icon('users') ?>Weitere Einheiten (Vorauswahl)</h3>
        <p class="hint" style="margin-bottom:10px">Nur bei Einsätzen, nicht bei Übungen. Bei aktivem Modul sind die Namen ohne Anmeldung in der QR-Schnellerfassung sichtbar – deshalb keine Personennamen oder Telefonnummern. Seltene Einheiten müssen hier nicht stehen, sie lassen sich im Bericht eintippen. Mit × entfernte Einheiten werden erst beim Speichern gelöscht; bestehende Berichte behalten sie.</p>
        <?= $listEditor('other_units', $md['other_units'], ['label' => 'Bezeichnung'], true, true) ?>
        <div style="margin-top:14px"><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>

<?php elseif ($section === 'mail'): $m = Settings::mail(); ?>
      <form method="post" action="<?= $action('save') ?>" class="card stack" autocomplete="off">
        <?= csrf_field() ?>
        <h3><?= icon('mail') ?>Mailversand beim Abschließen</h3>
        <?= $toggle('enabled', (bool) $m['enabled'], 'Mailversand an', 'PDF + JSON gehen an alle Empfänger') ?>
        <label class="f">Empfänger (eine Adresse je Zeile) <textarea class="in" name="recipients" rows="3" style="min-height:90px"><?= e(implode("\n", $m['recipients'])) ?></textarea></label>
        <div class="row">
          <label class="f">Absenderadresse <input class="in" type="email" name="from_address" value="<?= e($m['from_address']) ?>"></label>
          <label class="f">Absendername <input class="in" name="from_name" value="<?= e($m['from_name']) ?>"></label>
        </div>
        <label class="f">Betreffvorlage <input class="in" name="subject_template" value="<?= e($m['subject_template']) ?>"><span class="hint">Platzhalter: {type} {number} {subject} {location} {date} {unit}</span></label>
        <div class="row">
          <label class="f">Versandweg <select class="in" name="transport"><option value="smtp"<?= $m['transport'] === 'smtp' ? ' selected' : '' ?>>SMTP</option><option value="file"<?= $m['transport'] === 'file' ? ' selected' : '' ?>>Nur Datei (data/mail-outbox/)</option></select></label>
          <label class="f">SMTP-Server <input class="in" name="smtp_host" value="<?= e($m['smtp_host']) ?>" placeholder="z. B. mxf9a1.netcup.net"></label>
        </div>
        <div class="row">
          <label class="f">Port <input class="in" type="number" name="smtp_port" value="<?= (int) $m['smtp_port'] ?>"></label>
          <label class="f">Verschlüsselung <select class="in" name="smtp_security"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'keine'] as $k => $l): ?><option value="<?= $k ?>"<?= $m['smtp_security'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
          <label class="f">Benutzer <input class="in" name="smtp_user" value="<?= e($m['smtp_user']) ?>" autocomplete="off"></label>
        </div>
        <div class="secret">
          <label class="f" style="flex:1;min-width:220px">SMTP-Passwort <input class="in" type="password" name="smtp_password" autocomplete="new-password" placeholder="<?= $m['smtp_password_enc'] ? 'hinterlegt ✓ – leer = behalten' : 'nicht hinterlegt' ?>"></label>
          <?php if ($m['smtp_password_enc']): ?><label class="check"><input type="checkbox" name="smtp_password_clear" value="1"> Passwort entfernen</label><?php endif; ?>
        </div>
        <p class="hint">Das Passwort wird verschlüsselt gespeichert und nie wieder angezeigt.</p>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>
      <form method="post" action="<?= $action('test-mail') ?>" data-busy="Testmail wird gesendet …" data-busy-text="Die Verbindung zum Mailserver wird geprüft."><?= csrf_field() ?><button class="btn"><?= icon('send') ?>Testmail an die Empfänger senden</button></form>

<?php elseif ($section === 'confirmation'):
    $cf = Confirmations::config();
    $tpls = $cf['templates'];
    $fieldRow = static function ($i, array $f) use ($swCell): string {
        $nm = static fn (string $k) => 'fields[' . $i . '][' . $k . ']';
        $num = static fn (string $k, string $label, string $unit, $def, string $step = '0.1') => '<label class="nf"><span class="cl">' . e($label) . '</span><span class="nw"><input class="in" type="number" inputmode="decimal" step="' . $step . '" min="0" name="' . $nm($k) . '" value="' . e((string) ($f[$k] ?? $def)) . '">' . ($unit !== '' ? '<em>' . e($unit) . '</em>' : '') . '</span></label>';
        $al = $f['align'] ?? 'L';
        $seg = '';
        foreach (['L' => 'Links', 'C' => 'Mitte', 'R' => 'Rechts'] as $k => $l) {
            $seg .= '<label><input type="radio" name="' . $nm('align') . '" value="' . $k . '"' . ($al === $k ? ' checked' : '') . '><span>' . $l . '</span></label>';
        }
        return '<div class="ed-row cfield">'
            . '<div class="cf-top"><input class="in mono" name="' . $nm('text') . '" list="ph-list" value="' . e($f['text'] ?? '') . '" placeholder="z. B. {nachname}, {vorname}" aria-label="Platzhalter oder Text">'
            . '<button type="button" class="cf-x" data-remove-field aria-label="Feld entfernen" title="Feld entfernen">×</button></div>'
            . '<div class="cf-nums">' . $num('page', 'Seite', '', 1, '1') . $num('x', 'X', 'mm', '') . $num('y', 'Y', 'mm', '') . $num('w', 'Breite', 'mm', 0) . $num('size', 'Größe', 'pt', 11, '0.5') . $num('lines', 'Zeilen', '', 1, '1') . '</div>'
            . '<div class="cf-bot"><div class="cseg" role="radiogroup" aria-label="Ausrichtung">' . $seg . '</div>'
            . $swCell('Fett', $nm('bold'), !empty($f['bold']))
            . '</div></div>';
    };
    ?>
      <form method="post" action="<?= $action('save') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('send') ?>Einsatzbestätigung – Mail</h3>
        <p class="hint">Im abgeschlossenen Bericht öffnet „Einsatzbestätigungen“ die Liste der Personen. Jede ausgewählte Person bekommt ihre Bestätigung als PDF per Mail (Versandweg wie unter „Mailversand“).</p>
        <label class="f">CC-Adressen (eine je Zeile) <textarea class="in" name="cc" rows="2" style="min-height:70px"><?= e(implode("\n", $cf['cc'])) ?></textarea><span class="hint">Erhalten jede Bestätigung in Kopie, z. B. die Verwaltung.</span></label>
        <label class="f">Betreff <input class="in" name="subject" value="<?= e($cf['subject']) ?>" placeholder="Bestätigung {berichtsnummer}"></label>
        <label class="f">Mailtext <textarea class="in" name="body" rows="8" style="min-height:180px" placeholder="Hallo {vorname}, &#10;anbei deine Bestätigung für den {berichtsart} am {datum} ({von}–{bis} Uhr)."><?= e($cf['body']) ?></textarea></label>
        <?php
        $phGroups = ['Person' => ['{nachname}', '{vorname}', '{name}', '{email}'], 'Zeiten' => ['{datum}', '{von}', '{bis}', '{von_datum}', '{bis_datum}', '{dauer}'], 'Bericht' => ['{berichtsnummer}', '{berichtsart}', '{stichwort}', '{ort}', '{einheitsfuehrer}'], 'Benutzer (Versender)' => array_filter(array_keys(Confirmations::PLACEHOLDERS), static fn ($p) => str_starts_with($p, '{benutzer_')), 'Sonstiges' => ['{einheit}', '{heute}']];
        // Nicht zugeordnete Platzhalter landen unter „Sonstiges“, damit keiner fehlt
        $phGrouped = array_merge(...array_values($phGroups));
        $phGroups['Sonstiges'] = array_merge($phGroups['Sonstiges'], array_diff(array_keys(Confirmations::PLACEHOLDERS), $phGrouped));
        ?>
        <details class="ph-help">
          <summary>Platzhalter anzeigen</summary>
          <p class="hint">Gelten in Betreff, Mailtext und Feldern. Unbekannte Platzhalter bleiben stehen.</p>
          <?php foreach ($phGroups as $gTitle => $gList): ?>
          <div class="sec-t"><?= e($gTitle) ?></div>
          <?php foreach ($gList as $ph): if (!isset(Confirmations::PLACEHOLDERS[$ph])) { continue; } ?>
          <div class="ph-row"><code><?= e($ph) ?></code><span><?= e(Confirmations::PLACEHOLDERS[$ph]) ?></span></div>
          <?php endforeach; endforeach; ?>
        </details>
        <datalist id="ph-list"><?php foreach (array_keys(Confirmations::PLACEHOLDERS) as $ph): ?><option value="<?= e($ph) ?>"><?php endforeach; ?></datalist>

        <h3 style="margin-top:10px"><?= icon('file') ?>Vorlagen</h3>
        <?php if (!$tpls): ?>
        <div class="msg info"><?= icon('file') ?><span>Keine Vorlage hochgeladen – es gilt das eingebaute Layout (Einheit, Titel, Person, Bericht, Zeitraum, Dauer, Ort, Unterschriftslinie).</span></div>
        <?php endif; ?>
        <?php $pv = base_url('settings/confirmation') . '?preview=1'; ?>
        <?php foreach ($tpls as $t): ?>
        <div class="cfield tpl-card">
          <label class="f">Bezeichnung <input class="in" name="tpl[<?= e($t['id']) ?>][label]" value="<?= e($t['label']) ?>" maxlength="80"></label>
          <span class="muted small tpl-meta"><?= e($t['name']) ?> · <?= (int) $t['pages'] ?> <?= (int) $t['pages'] === 1 ? 'Seite' : 'Seiten' ?> · <?= e(fmt_datetime($t['uploaded_at'])) ?></span>
          <div class="tpl-act">
            <label class="tpl-def" title="Standardvorlage (mit „Speichern“ übernehmen)"><input type="radio" name="default_template" value="<?= e($t['id']) ?>"<?= $t['id'] === $cf['default_template'] ? ' checked' : '' ?>><span><b class="off">Als Standard</b><b class="on"><?= icon('check') ?>Standard</b></span></label>
            <a class="btn sm" href="<?= e($pv . '&t=' . rawurlencode($t['id'])) ?>" target="_blank" data-pdf="Vorschau Einsatzbestätigung.pdf"><?= icon('eye') ?>Vorschau</a>
            <a class="btn sm" href="<?= e($pv . '&grid=1&t=' . rawurlencode($t['id'])) ?>" target="_blank" data-pdf="Vorschau mit Raster.pdf"><?= icon('sliders') ?>Mit Raster</a>
            <button type="submit" form="tpl-del-<?= e($t['id']) ?>" class="btn sm danger" data-confirm="Vorlage „<?= e($t['label']) ?>“ entfernen?"><?= icon('trash') ?>Entfernen</button>
          </div>
        </div>
        <?php endforeach; ?>
        <div class="cfield tpl-card">
          <b>+ Vorlage hinzufügen</b>
          <?php if (!$tpls): ?>
          <div class="tpl-act"><a class="btn sm" href="<?= e($pv) ?>" target="_blank" data-pdf="Vorschau Einsatzbestätigung.pdf"><?= icon('eye') ?>Vorschau</a></div>
          <?php endif; ?>
          <label class="f">Bezeichnung (optional, sonst Dateiname) <input class="in" form="tpl-up" name="label" maxlength="80" placeholder="z. B. Einsatz Landkreis"></label>
          <label class="f">PDF-Datei, max. 5 MB <input class="in" form="tpl-up" type="file" name="template" accept="application/pdf,.pdf" required></label>
          <p class="hint">Word: „Speichern unter → PDF → Optionen → PDF/A-kompatibel“ aktivieren. Neuere PDF-Versionen mit komprimierten Querverweisen kann EÜDOK nicht lesen.</p>
          <p class="hint">Vorher Änderungen speichern – Hochladen verwirft ungespeicherte Eingaben. Die Vorschau zeigt den gespeicherten Stand mit Beispieldaten.</p>
          <div><button type="submit" form="tpl-up" class="btn"><?= icon('plus') ?>Hochladen</button></div>
        </div>
        <?php if ($tpls): ?><p class="hint">Bezeichnung und Standard werden mit „Speichern“ übernommen. Die Felder unten gelten für alle Vorlagen. Im Versanddialog wählt man die Vorlage (ab zwei Vorlagen).</p><?php endif; ?>

        <h3 style="margin-top:10px"><?= icon('sliders') ?>Felder auf der Vorlage</h3>
        <ul class="hint cf-help">
          <li>Gilt nur mit hochgeladener Vorlage. Position in mm ab der linken oberen Ecke, Y = Oberkante der Zeile.</li>
          <li>Breite 0 = automatisch: X ist dann bei „Mitte“ die Mitte, bei „Rechts“ das rechte Ende.</li>
          <li>Zeilen 1 = einzeilig (zu lang: kleiner, dann gekürzt), mehr = Umbruch in der Breite. Feld entfernen = ×, dann speichern.</li>
        </ul>
        <div id="list-cfields"><?php foreach ($cf['fields'] as $i => $f) { echo $fieldRow($i, $f); } ?></div>
        <template id="list-cfields-tpl"><?= $fieldRow('__i__', []) ?></template>
        <div><button type="button" class="btn sm" data-add-row="list-cfields"><?= icon('plus') ?>Feld hinzufügen</button></div>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

      <?php foreach ($tpls as $t): ?>
      <form id="tpl-del-<?= e($t['id']) ?>" method="post" action="<?= $action('confirm-remove') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($t['id']) ?>"></form>
      <?php endforeach; ?>

      <form id="tpl-up" method="post" enctype="multipart/form-data" action="<?= $action('confirm-upload') ?>"><?= csrf_field() ?><input type="hidden" name="MAX_FILE_SIZE" value="<?= Confirmations::MAX_UPLOAD ?>"></form>

<?php elseif ($section === 'supplements'):
    $tpls = Supplements::templates();
    $cur = Supplements::template($_GET['t'] ?? null) ?? $tpls[0] ?? null;
    $manual = $cur && !$cur['elements'];
    $fieldRow = static function ($i, array $f) use ($swCell, &$manual): string {
        $nm = static fn (string $k) => 'fields[' . $i . '][' . $k . ']';
        $choice = isset($f['options']);
        $key = $f['key'] ?? 'new' . $i;
        $opts = static function (array $list, string $on): string {
            $h = '';
            foreach ($list as $k => $l) {
                $h .= '<option value="' . e((string) $k) . '"' . ($k === $on ? ' selected' : '') . '>' . e($l) . '</option>';
            }
            return $h;
        };
        $sources = $choice ? array_intersect_key(Supplements::SOURCES, ['fill' => 1, 'fixed' => 1, 'empty' => 1]) : Supplements::sources($f['source'] ?? '');
        $arts = $choice || isset($f['values']) ? ['choice' => 'Auswahl'] : array_diff_key(Supplements::ARTS, ['choice' => 1]);
        $h = '<div class="ed-row cfield zf" data-key="' . e($key) . '"' . ($manual ? ' data-manual' : '') . '>'
            . '<input type="hidden" name="' . $nm('key') . '" value="' . e($f['key'] ?? '') . '">'
            . '<div class="cf-top"><input class="in" name="' . $nm('text') . '" value="' . e($f['label'] ?? '') . '" maxlength="80" placeholder="Bezeichnung" aria-label="Bezeichnung">'
            . ($manual ? '<button type="button" class="cf-x" data-remove-field aria-label="Feld entfernen" title="Feld entfernen">×</button>' : '') . '</div>'
            . '<div class="zf-grid"><label class="nf"><span class="cl">Art</span><select class="in" name="' . $nm('art') . '">' . $opts($arts, $f['art'] ?? 'text') . '</select></label>'
            . '<label class="nf"><span class="cl">Inhalt</span><select class="in" name="' . $nm('source') . '">' . $opts($sources, $f['source'] ?? 'fill') . '</select></label>'
            . $swCell('Pflicht', $nm('required'), !empty($f['required'])) . '</div>';
        if ($manual) {
            $h .= '<div class="cf-nums">';
            foreach (['page' => ['Seite', 1], 'x' => ['X mm', 20], 'y' => ['Y mm', 20], 'w' => ['Breite mm', 0], 'size' => ['Größe pt', 11]] as $k => [$l, $def]) {
                $h .= '<label class="nf"><span class="cl">' . $l . '</span><input class="in" type="number" inputmode="decimal" step="0.1" min="0" name="' . $nm($k) . '" value="' . e((string) ($f[$k] ?? $def)) . '"></label>';
            }
            $h .= '</div>';
        }
        if ($choice) {
            $h .= '<div class="zf-opts"><span class="cl">Möglichkeiten (von links nach rechts)</span>';
            foreach ($f['options'] as $o) {
                $h .= '<input class="in" name="' . $nm('opt') . '[' . (int) $o['el'] . ']" value="' . e($o['label']) . '" maxlength="60" aria-label="Bezeichnung der Möglichkeit">';
            }
            $h .= '</div>' . (count($f['options']) > 1 ? '<label class="check"><input type="checkbox" name="' . $nm('split') . '" value="1">Als einzelne Kästchen führen</label>' : '');
        }
        if (isset($f['values'])) {
            $h .= '<p class="hint">Auswahlliste im PDF: ' . e(mb_strimwidth(implode(', ', $f['values']), 0, 200, '…')) . '. Übernommen wird nur, was genau so in der Liste steht.</p>';
        }
        return $h . '<textarea class="in" data-fixed name="' . $nm('fixed') . '" rows="3" style="min-height:80px" placeholder="' . ($choice || isset($f['values']) ? 'Genau eine der Möglichkeiten' : 'Fester Text') . '" aria-label="Fester Text"' . (($f['source'] ?? '') === 'fixed' ? '' : ' hidden') . '>' . e($f['fixed'] ?? '') . '</textarea></div>';
    };
    ?>
      <?php if (count($tpls) > 1): ?>
      <div class="chips"><?php foreach ($tpls as $t): ?><a class="chip<?= $t['id'] === $cur['id'] ? ' on' : '' ?>" style="text-decoration:none" href="<?= e(base_url('settings/supplements?t=' . $t['id'])) ?>"><?= e($t['label']) ?></a><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if ($cur): ?>
      <form method="post" action="<?= $action('save') ?>" class="stack" data-editor data-supp="<?= e(json_encode(['pdf' => base_url('settings/supplements?pdf=' . $cur['id']), 'pages' => $cur['pages'], 'boxes' => Supplements::boxes($cur), 'manual' => []], JSON_UNESCAPED_UNICODE)) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($cur['id']) ?>">
        <section class="card stack">
          <h3 style="margin:0"><?= icon('file') ?>Vorlage</h3>
          <div class="row">
            <label class="f">Bezeichnung <input class="in" name="label" value="<?= e($cur['label']) ?>" maxlength="80" required></label>
            <label class="f">Verfügbar bei <select class="in" name="available"><?php foreach (Supplements::AVAILABLE as $k => $l): ?><option value="<?= $k ?>"<?= $k === $cur['available'] ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
          </div>
          <label class="f">Empfänger (Vorschlag beim Senden) <input class="in" name="recipient" value="<?= e($cur['recipient']) ?>" inputmode="email" autocapitalize="none"></label>
          <?php if (!$manual) { echo $toggle('flatten', !empty($cur['flatten']), 'Ausgefüllte Felder fest ins PDF übernehmen', 'Sie sind danach wie gedruckt und nicht mehr als Formularfeld änderbar. Leere Felder bleiben ausfüllbar.'); } ?>
          <?php $pre = count(array_filter($cur['elements'], static fn ($x) => $x['prefilled'])); if ($pre): ?>
          <div class="msg warn"><?= icon('alert') ?><span><?= $pre ?> <?= $pre === 1 ? 'Feld der Vorlage ist' : 'Felder der Vorlage sind' ?> bereits ausgefüllt. Diese Werte bleiben im fertigen PDF auslesbar, auch wenn sie überschrieben werden.</span></div>
          <?php endif; ?>
          <div class="tpl-act">
            <span class="muted small tpl-meta" style="flex:1;min-width:200px"><?= e($cur['name']) ?> · <?= count($cur['pages']) ?> <?= count($cur['pages']) === 1 ? 'Seite' : 'Seiten' ?> · <?= count($cur['elements']) ?> Felder erkannt</span>
            <input class="in" type="file" name="template" form="supp-swap" accept="application/pdf,.pdf" required aria-label="Neue PDF-Datei" style="max-width:280px">
            <button type="submit" form="supp-swap" class="btn sm"><?= icon('refresh') ?>PDF austauschen</button>
            <button type="submit" form="supp-del" class="btn sm danger" data-confirm="Vorlage „<?= e($cur['label']) ?>“ entfernen? Bereits erstellte Protokolle bleiben erhalten."><?= icon('trash') ?>Entfernen</button>
          </div>
        </section>
        <section class="card stack">
          <h3 style="margin:0"><?= icon('sliders') ?>Felder zuordnen</h3>
          <p class="hint"><?= $manual ? 'Die Vorlage hat keine Formularfelder. Felder von Hand anlegen: Position in mm ab der linken oberen Ecke, Breite 0 = bis zum Rand. Leere Bezeichnung = Feld entfernt.' : 'Kästchen in einer Zeile schlägt EÜDOK als eine Auswahl vor. Zeile antippen zeigt das Feld auf der Vorlage.' ?></p>
          <div class="zp-grid">
            <div>
              <div id="list-zfields" class="stack"><?php foreach ($cur['fields'] as $i => $f) { echo $fieldRow($i, $f); } ?></div>
              <?php if ($manual): ?>
              <template id="list-zfields-tpl"><?= $fieldRow('__i__', []) ?></template>
              <button type="button" class="btn sm" data-add-row="list-zfields" style="margin-top:10px"><?= icon('plus') ?>Feld hinzufügen</button>
              <?php endif; ?>
            </div>
            <div class="zp-side"><div class="pv zp-pv" data-preview></div></div>
          </div>
          <button class="btn pri"><?= icon('check') ?>Speichern</button>
        </section>
      </form>
      <form id="supp-del" method="post" action="<?= $action('supp-remove') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($cur['id']) ?>"></form>
      <form id="supp-swap" method="post" enctype="multipart/form-data" action="<?= $action('supp-upload') ?>"><?= csrf_field() ?><input type="hidden" name="MAX_FILE_SIZE" value="<?= Confirmations::MAX_UPLOAD ?>"><input type="hidden" name="id" value="<?= e($cur['id']) ?>"></form>
      <?php endif; ?>
      <form method="post" enctype="multipart/form-data" action="<?= $action('supp-upload') ?>" class="card stack">
        <?= csrf_field() ?><input type="hidden" name="MAX_FILE_SIZE" value="<?= Confirmations::MAX_UPLOAD ?>">
        <h3 style="margin:0"><?= icon('plus') ?><?= $cur ? 'Weitere Vorlage hochladen' : 'Vorlage hochladen' ?></h3>
        <?php if (!$cur): ?><p class="hint">Ein vorhandenes PDF-Formular (z. B. ein Einsatzprotokoll) wird aus dem abgeschlossenen Bericht ausgefüllt. Ohne Vorlage erscheint im Bericht nichts. Wer Protokolle erstellen darf, wird unter „Zugänge“ festgelegt.</p><?php endif; ?>
        <label class="f">Bezeichnung (optional, sonst Dateiname) <input class="in" name="label" maxlength="80"></label>
        <label class="f">Leere PDF-Datei, max. 5 MB <input class="in" type="file" name="template" accept="application/pdf,.pdf" required></label>
        <p class="hint">Vorher Änderungen speichern – Hochladen verwirft ungespeicherte Eingaben.</p>
        <div><button class="btn"><?= icon('plus') ?>Hochladen</button></div>
      </form>

<?php elseif ($section === 'divera'):
    $d = Settings::divera();
    $test = $_SESSION['divera_test'] ?? null;
    unset($_SESSION['divera_test']);
    $statusList = [];
    if (Divera::configured()) {
        $st = Divera::statuses();
        foreach ($st['items'] as $s) {
            $statusList[$s['id']] = $s['label'];
        }
    }
    if ($test && $test['ok']) {
        foreach ($test['data']['statuses'] as $s) {
            $statusList[$s['id']] = $s['label'];
        }
        foreach ($test['data']['answer_keys']['alarm'] as $k => $n) {
            $statusList[(string) $k] ??= 'Antwort-ID ' . $k;
        }
    }
    $chosen = [];
    foreach ($d['attendance_statuses'] as $s) {
        $chosen[(string) $s['id']] = $s['label'];
        $statusList[(string) $s['id']] ??= $s['label'];
    }
    $sources = $md['alert_sources'];
    ?>
      <?php if ($test): ?>
        <?php if ($test['ok']): $t = $test['data']; ?>
        <div class="msg ok"><?= icon('check') ?><span>Divera erreichbar<?= $t['unit'] !== '' ? ' – Einheit „' . e($t['unit']) . '“' : '' ?>: <?= (int) $t['personnel'] ?> Personen, <?= (int) $t['vehicles'] ?> Fahrzeuge, <?= count($t['statuses']) ?> Status, <?= (int) $t['alarms'] ?> Alarme, <?= (int) $t['events'] ?> Termine.
          <br>E-Mail-Adressen: <?= $t['emails_ok'] ? (int) $t['emails'] . ' von ' . (int) $t['personnel'] : 'kein Zugriff (Systembenutzer mit Recht „Personal“ nötig)' ?>.
          <?php foreach (['alarm' => 'Rückmeldungen in Alarmen', 'event' => 'Rückmeldungen in Terminen'] as $src => $l): if ($t['answer_keys'][$src]): ?><br><?= e($l) ?>: <?php foreach ($t['answer_keys'][$src] as $k => $n): ?><span class="mono">ID <?= e((string) $k) ?></span> (<?= (int) $n ?>) <?php endforeach; endif; endforeach; ?></span></div>
        <?php else: ?>
        <div class="msg err"><?= icon('alert') ?><span>Testabruf fehlgeschlagen: <?= e($test['error']) ?></span></div>
        <?php endif; ?>
      <?php endif; ?>
      <form method="post" action="<?= $action('save') ?>" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <section class="card stack">
          <h3><?= icon('radio') ?>Divera247 (nur lesend)</h3>
          <?= $toggle('enabled', (bool) $d['enabled'], 'Anbindung an', 'Abfrage nur serverseitig, der Schlüssel kommt nie in den Browser') ?>
          <div class="secret">
            <label class="f" style="flex:1;min-width:240px">API-Schlüssel (Accesskey) <input class="in" type="password" name="api_key" autocomplete="off" placeholder="<?= $d['api_key_enc'] ? 'hinterlegt ✓ – leer = behalten' : 'nicht hinterlegt' ?>"></label>
            <?php if ($d['api_key_enc']): ?><label class="check"><input type="checkbox" name="api_key_clear" value="1"> Schlüssel entfernen</label><?php endif; ?>
          </div>
          <p class="hint">Der Schlüssel muss zu einem Divera-<b>Systembenutzer mit Admin-Rechten</b> (inkl. „Verwaltung → Personal“) gehören, sonst können keine E-Mail-Adressen der Mitglieder abgerufen werden.</p>
          <div class="row">
            <label class="f">Zeitfenster (Stunden) <input class="in" type="number" min="1" max="168" name="window_hours" value="<?= (int) $d['window_hours'] ?>"></label>
            <label class="f">Zeitlimit (Sekunden) <input class="in" type="number" min="1" max="10" name="timeout_seconds" value="<?= (int) $d['timeout_seconds'] ?>"></label>
          </div>
          <?= $toggle('incident_enabled', (bool) $d['incident_enabled'], 'Für Einsätze: Alarme anbieten') ?>
          <?= $toggle('exercise_enabled', (bool) $d['exercise_enabled'], 'Für Übungen: Termine anbieten') ?>
          <?= $toggle('quick_entry_enabled', (bool) $d['quick_entry_enabled'], 'Auch über QR-Schnellerfassung abfragen') ?>
        </section>
        <section class="card stack">
          <h3><?= icon('users') ?>Personal &amp; Fahrzeuge</h3>
          <label class="f">Personalquelle <select class="in" name="personnel_source"><option value="local"<?= $d['personnel_source'] === 'local' ? ' selected' : '' ?>>EÜDOK-Liste</option><option value="divera"<?= $d['personnel_source'] === 'divera' ? ' selected' : '' ?>>Divera247 (live)</option></select></label>
          <?php $vs = Divera::vehicleSource(); ?>
          <label class="f">Fahrzeugquelle <select class="in" name="vehicle_source"><option value="local"<?= $vs === 'local' ? ' selected' : '' ?>>EÜDOK-Liste</option><option value="divera"<?= $vs === 'divera' ? ' selected' : '' ?>>Divera247 (live)</option></select></label>
          <p class="hint">Bei „EÜDOK-Liste“ werden Personen und Fahrzeuge aus einem Divera-Alarm über Name bzw. Funkrufname den eigenen Einträgen zugeordnet.</p>
        </section>
        <section class="card stack">
          <h3><?= icon('check') ?>Rückmeldestatus „war beim Einsatz dabei“</h3>
          <?php if (!$statusList): ?>
            <p class="hint">Liste erscheint nach Speichern des Schlüssels und einem Testabruf.</p>
          <?php else: ?>
            <div class="req-list">
            <?php foreach ($statusList as $sid => $label): ?>
              <label class="check"><input type="checkbox" name="attendance[]" value="<?= e((string) $sid) ?>"<?= isset($chosen[(string) $sid]) ? ' checked' : '' ?>> <?= e($label) ?></label>
              <input type="hidden" name="status_label[<?= e((string) $sid) ?>]" value="<?= e($label) ?>">
            <?php endforeach; ?>
            </div>
            <?php foreach ($chosen as $sid => $label): if (isset($statusList[$sid]) && $statusList[$sid] !== $label && Divera::configured()): ?>
              <div class="msg warn"><?= icon('alert') ?><span>Status „<?= e($label) ?>“ heißt in Divera jetzt „<?= e($statusList[$sid]) ?>“ – bitte prüfen und speichern.</span></div>
            <?php endif; endforeach; ?>
          <?php endif; ?>
          <p class="hint">Mehrfachauswahl, z. B. „5 Minuten“ und „10 Minuten“.</p>
          <label class="f">Weitere Antwort-IDs (mit Komma) <input class="in" name="attendance_extra" inputmode="numeric" placeholder="z. B. 123456, 123457"><span class="hint">Eigene Antwortoptionen am Alarm erscheinen erst, wenn jemand so geantwortet hat. Der Testabruf zeigt dann ihre IDs unter „Rückmeldungen in Alarmen“.</span></label>
          <?= $toggle('event_accept_counts', (bool) $d['event_accept_counts'], 'Übungen: Zusage zählt als eingesetzt') ?>
          <label class="f">Antwort-IDs für „Zusage“ bei Terminen (mit Komma) <input class="in" name="event_accept_ids" value="<?= e(implode(', ', $d['event_accept_ids'])) ?>"><span class="hint">Nach dem Testabruf oben ablesbar („Rückmeldungen in Terminen“).</span></label>
        </section>
        <section class="card stack">
          <h3><?= icon('radio') ?>Standard-Alarmierungsquelle bei Übernahme</h3>
          <div class="row">
            <?php foreach (['incident' => 'Einsätze (Alarme)', 'exercise' => 'Übungen (Termine)'] as $k => $l): ?>
            <label class="f"><?= e($l) ?> <select class="in" name="default_alert_<?= $k ?>"><option value="">– keine –</option><?php foreach ($sources as $s): ?><option value="<?= e($s['id']) ?>"<?= ($d['default_alert_source'][$k] ?? '') === $s['id'] ? ' selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?></select></label>
            <?php endforeach; ?>
          </div>
        </section>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>
      <form method="post" action="<?= $action('test-divera') ?>" data-busy="Divera247 wird abgefragt …" data-busy-text="Die Verbindung zu Divera247 wird geprüft."><?= csrf_field() ?><button class="btn"<?= $d['api_key_enc'] ? '' : ' disabled' ?>><?= icon('refresh') ?>Testabruf</button></form>

<?php elseif ($section === 'users'):
    $people = Settings::masterData()['personnel'];
    if (Divera::personnelFromDivera()) {
        $people = Divera::personnel()['items'];
    }
    $userRow = static function ($i, array $u) use ($cell, $sw, $people, $user): string {
        $opts = '<option value="">– keine Person –</option>';
        $personName = '';
        foreach ($people as $p) {
            $on = ($u['person_id'] ?? '') === $p['id'];
            $personName = $on ? $p['name'] : $personName;
            $opts .= '<option value="' . e($p['id']) . '"' . ($on ? ' selected' : '') . '>' . e($p['name']) . '</option>';
        }
        $isNew = !isset($u['id']);
        $self = !$isNew && $u['id'] === $user['id'];
        $tfa = !$isNew && Auth::twoFactorActive($u);
        $nm = static fn (string $k) => 'users[' . $i . '][' . $k . ']';
        $swRow = static fn (string $label, string $hint, string $k, bool $on) => '<label class="uc-sw">' . $sw($nm($k), $on, $self ? ' disabled' : '') . '<span><b>' . e($label) . '</b><span class="hint">' . e($hint) . '</span></span></label>';
        $tags = '';
        if (!$isNew) {
            $tags .= $self ? '<span class="ut">Du</span>' : '';
            $tags .= !empty($u['can_manage_settings']) ? '<span class="ut acc">Admin</span>' : '';
            $tags .= !empty($u['can_view_analysis']) && empty($u['can_manage_settings']) ? '<span class="ut acc">Auswertungen</span>' : '';
            $tags .= !empty($u['can_use_supplements']) && empty($u['can_manage_settings']) ? '<span class="ut acc">Zusatzprotokolle</span>' : '';
            $tags .= $tfa ? '<span class="ut ok">2FA an</span>' : (Auth::twoFactorRequired($u) ? '<span class="ut wa">2FA fehlt</span>' : '<span class="ut">2FA aus</span>');
            $tags .= !empty($u['must_change_password']) ? '<span class="ut wa">PW-Wechsel offen</span>' : '';
            $tags .= empty($u['active']) ? '<span class="ut er">inaktiv</span>' : '';
        }
        return '<details class="ucard' . (!$isNew && empty($u['active']) ? ' inactive' : '') . '"' . ($isNew ? ' open' : '') . '>'
            . '<summary><span class="uc-name"><b>' . e($isNew ? 'Neuer Zugang' : $u['username']) . '</b>'
            . ($isNew ? '' : '<span class="muted">' . e($u['display_name'] ?? '') . ($personName !== '' && $personName !== ($u['display_name'] ?? '') ? ' · ' . e($personName) : '') . '</span>') . '</span>'
            . '<span class="uc-tags">' . $tags . '</span>' . icon('cd', 'uc-chev') . '</summary>'
            . '<div class="uc-body">'
            . '<input type="hidden" name="' . $nm('id') . '" value="' . e($u['id'] ?? '') . '">'
            . '<div class="uc-fields">'
            . $cell('Benutzername', '<input class="in" name="' . $nm('username') . '" value="' . e($u['username'] ?? '') . '" maxlength="' . Auth::USERNAME_MAX . '" placeholder="z. B. name oder name@example.org" autocapitalize="none" autocomplete="off">', 'wide')
            . $cell('Anzeigename', '<input class="in" name="' . $nm('display_name') . '" value="' . e($u['display_name'] ?? '') . '">', 'wide')
            . $cell('Person im Personal', '<select class="in" name="' . $nm('person_id') . '">' . $opts . '</select>', 'wide')
            . $cell($isNew ? 'Passwort (mind. 10 Zeichen)' : 'Neues Passwort (leer = unverändert)', '<input class="in" type="password" name="' . $nm('password') . '" autocomplete="new-password">', 'wide')
            . '</div><div class="uc-sws">'
            . $swRow('Admin', 'Darf alles: Einstellungen, Auswertungen und Zusatzprotokolle', 'can_manage_settings', !empty($u['can_manage_settings']))
            // Admins haben das Recht immer: Schalter fest an
            . '<label class="uc-sw">' . $sw($nm('can_view_analysis'), !empty($u['can_manage_settings']) || !empty($u['can_view_analysis']), !empty($u['can_manage_settings']) ? ' disabled' : '') . '<span><b>Auswertungen</b><span class="hint">Bereich Auswertungen aufrufen</span></span></label>'
            . '<label class="uc-sw">' . $sw($nm('can_use_supplements'), !empty($u['can_manage_settings']) || !empty($u['can_use_supplements']), !empty($u['can_manage_settings']) ? ' disabled' : '') . '<span><b>Zusatzprotokolle</b><span class="hint">Protokolle erstellen und ansehen</span></span></label>'
            . $swRow('PW beim nächsten Login ändern', 'z. B. nach einem Startpasswort', 'must_change_password', !empty($u['must_change_password']))
            . '<label class="uc-sw">' . $sw($nm('tfa_required'), !empty($u['tfa_required'])) . '<span><b>2FA Pflicht</b><span class="hint">Muss die Zwei-Faktor-Anmeldung einrichten</span></span></label>'
            . $swRow('aktiv', 'Aus = alle Anmeldungen beendet', 'active', $isNew || !empty($u['active']))
            . '</div>'
            . ($isNew ? '' : '<div class="uc-tfa"><span class="hint">' . ($tfa ? 'Zwei-Faktor eingerichtet am ' . e(fmt_datetime((string) ($u['tfa_enabled_at'] ?? ''))) : 'Zwei-Faktor nicht eingerichtet') . ($self ? ' · Eigener Zugang: Admin und aktiv bleiben fest an.' : '') . '</span>'
                . ($tfa ? '<span class="uc-reset"><input class="in" type="password" name="confirm_password" form="tfa-reset-' . e($u['id']) . '" placeholder="Dein Passwort" aria-label="Dein Passwort zur Bestätigung" autocomplete="current-password">'
                    . '<button type="submit" form="tfa-reset-' . e($u['id']) . '" class="btn sm" data-confirm="Zwei-Faktor-Anmeldung für „' . e($u['username']) . '“ zurücksetzen? Gemerkte Geräte werden abgemeldet.">' . icon('refresh') . '2FA zurücksetzen</button></span>' : '')
                . '</div>')
            . '</div></details>';
    };
    $allUsers = Settings::get('users')['users'];
    uasort($allUsers, static fn ($a, $b) => empty($a['active']) <=> empty($b['active'])); // inaktive ans Ende, sonst Reihenfolge wie gespeichert
    ?>
      <form method="post" action="<?= $action('save') ?>" class="stack" autocomplete="off">
        <?= csrf_field() ?>
        <section class="card">
          <h3><?= icon('shield') ?>Sicherheit</h3>
          <?= $toggle('admins_require_tfa', !empty(Settings::get('users')['admins_require_tfa']), '2FA für alle Admins Pflicht', 'Jeder Zugang mit „Admin“ muss die Zwei-Faktor-Anmeldung (Authenticator-App) einrichten.') ?>
        </section>
        <section class="card">
          <h3><?= icon('user') ?>Zugänge</h3>
          <p class="hint" style="margin-bottom:10px">Zum Bearbeiten einen Zugang aufklappen. Jeder kann sein Passwort und die Zwei-Faktor-Anmeldung selbst unter „Mein Zugang“ ändern. Die zugeordnete Person ist in neuen Berichten automatisch eingetragen.</p>
          <div id="list-users" class="ucards"><?php foreach ($allUsers as $i => $u) { echo $userRow($i, $u); } ?></div>
          <template id="list-users-tpl"><?= $userRow('__i__', []) ?></template>
          <button type="button" class="btn sm" data-add-row="list-users" style="margin-top:10px"><?= icon('plus') ?>Zugang hinzufügen</button>
        </section>
        <section class="card">
          <label class="f" style="max-width:360px">Dein Passwort zur Bestätigung <input class="in" type="password" name="confirm_password" autocomplete="current-password"><span class="hint">Nur nötig, wenn ein Passwort gesetzt oder ein Zugang angelegt wird.</span></label>
        </section>
        <div><button class="btn pri"><?= icon('check') ?>Speichern</button></div>
      </form>
      <?php foreach (Settings::get('users')['users'] as $u): if (Auth::twoFactorActive($u)): ?>
      <form id="tfa-reset-<?= e($u['id']) ?>" method="post" action="<?= $action('tfa-reset') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($u['id']) ?>"></form>
      <?php endif; endforeach; ?>

<?php elseif ($section === 'qr'):
    $newId = is_string($_GET['new'] ?? null) ? $_GET['new'] : '';
    ?>
      <?php if ($newId !== '' && ($heldKey = QrAccess::heldKey($newId)) && ($ne = QrAccess::find($newId))): ?>
      <section class="card stack" style="border-color:var(--accent)">
        <h3><?= icon('qr') ?>Neuer Link für „<?= e($ne['label']) ?>“</h3>
        <div class="keybox"><?= e(absolute_url('q/' . $heldKey)) ?></div>
        <p class="hint warn">Der Link ist nur 30 Minuten sichtbar – gespeichert wird nur ein Hash. Jetzt die Druckvorlage öffnen und ausdrucken.</p>
        <a class="btn pri" href="<?= e(base_url('settings/qr?sticker=' . rawurlencode($newId))) ?>" target="_blank" data-pdf="QR-Aufkleber.pdf"><?= icon('printer') ?>Druckvorlage (PDF) öffnen</a>
      </section>
      <?php endif; ?>

      <?php foreach (QrAccess::entries() as $q): ?>
      <section class="card stack">
        <h3><?= icon('qr') ?><?= e($q['label']) ?> <span class="r"><?= $q['active'] ? '<span class="bd ok">aktiv</span>' : '<span class="bd er">gesperrt</span>' ?><?= ($pinLock = QrAccess::lockedUntil($q)) ? ' <span class="bd er">falsche PINs – gesperrt bis ' . e(date('H:i', $pinLock)) . ' Uhr</span>' : '' ?></span></h3>
        <p class="hint">Dienst-Zugang <span class="mono"><?= e($q['service_account']) ?></span> · Schlüssel beginnt mit <span class="mono"><?= e($q['key_hint']) ?>…</span> · angelegt <?= e(fmt_datetime($q['created_at'])) ?><?= $q['renewed_at'] ? ' · erneuert ' . e(fmt_datetime($q['renewed_at'])) : '' ?> · PIN <?= $q['pin_enabled'] ? 'an' : 'aus' ?></p>
        <form method="post" action="<?= $action('qr-update') ?>" class="stack">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($q['id']) ?>">
          <div class="row">
            <label class="f">Bezeichnung <input class="in" name="label" value="<?= e($q['label']) ?>"></label>
            <label class="f"><?= $q['pin_enabled'] ? 'Neue PIN (leer = unverändert)' : 'PIN setzen (4–6 Ziffern)' ?> <input class="in" name="pin" inputmode="numeric" pattern="\d{4,6}" autocomplete="off"></label>
            <label class="f">PIN merken (Tage, 0 = jedes Mal) <input class="in" type="number" min="0" max="365" name="pin_remember_days" value="<?= (int) $q['pin_remember_days'] ?>"></label>
          </div>
          <div class="row" style="align-items:center">
            <?= $toggle('divera', (bool) $q['divera_enabled'], 'Divera-Abfrage über diesen QR-Code') ?>
            <?php if ($q['pin_enabled']): ?><label class="check" style="flex:0 1 auto"><input type="checkbox" name="pin_off" value="1"> PIN ausschalten</label><?php endif; ?>
          </div>
          <div class="row" style="flex-wrap:wrap">
            <button class="btn pri" style="flex:0 1 auto"><?= icon('check') ?>Speichern</button>
          </div>
        </form>
        <div class="row" style="gap:8px">
          <form method="post" action="<?= $action('qr-toggle') ?>" style="flex:0 1 auto"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($q['id']) ?>"><button class="btn sm"><?= icon($q['active'] ? 'ban' : 'check') ?><?= $q['active'] ? 'Sperren' : 'Entsperren' ?></button></form>
          <form method="post" action="<?= $action('qr-renew') ?>" style="flex:0 1 auto"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($q['id']) ?>"><button class="btn sm" data-confirm="Neuen Schlüssel erzeugen? Der alte Aufkleber funktioniert dann sofort nicht mehr."><?= icon('refresh') ?>Schlüssel erneuern</button></form>
          <form method="post" action="<?= $action('qr-delete') ?>" style="flex:0 1 auto"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($q['id']) ?>"><button class="btn sm danger" data-confirm="QR-Zugang endgültig löschen? Der Link wird ungültig."><?= icon('x') ?>Löschen</button></form>
        </div>
      </section>
      <?php endforeach; ?>

      <form method="post" action="<?= $action('qr-create') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('plus') ?>QR-Zugang anlegen</h3>
        <label class="f">Bezeichnung (z. B. „MTW“, „Gerätehaus“) <input class="in" name="label" required></label>
        <?= $toggle('divera', Divera::configured(), 'Divera-Abfrage über diesen QR-Code') ?>
        <p class="hint">Über den QR-Code kann man nur neue Berichte erstellen und das eigene PDF 24 h abrufen. Höchstens <?= QrAccess::RATE_LIMIT_PER_HOUR ?> Berichte pro Stunde. Aufkleber nur innen anbringen.</p>
        <button class="btn pri"><?= icon('qr') ?>Anlegen</button>
      </form>

<?php elseif ($section === 'logs'):
    $ch = is_string($_GET['ch'] ?? null) && isset(Log::CHANNELS[$_GET['ch']]) ? $_GET['ch'] : 'error';
    $lv = in_array($_GET['lv'] ?? '', ['debug', 'info', 'warning', 'error'], true) ? $_GET['lv'] : 'debug';
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $rows = Log::tail($ch, 300, $lv, $q);
    $lvClass = ['debug' => 'dr', 'info' => 'ok', 'warning' => 'wa', 'error' => 'er'];
    $lvText = ['debug' => 'Debug', 'info' => 'Info', 'warning' => 'Warnung', 'error' => 'Fehler'];
    $sizes = [];
    foreach (Log::CHANNELS as $k => $l) {
        $f = \Euedok\Storage::path('logs/' . $k . '.log');
        $sizes[$k] = is_file($f) ? filesize($f) : 0;
    }
    ?>
      <section class="card stack">
        <h3><?= icon('server') ?>Protokolle <span class="r"><a class="btn sm" href="<?= e(base_url('settings/logs?logs-zip=1')) ?>"><?= icon('archive') ?>Alle als ZIP</a></span></h3>
        <form method="get" class="toolbar" data-autosubmit>
          <select class="in" name="ch" aria-label="Bereich">
            <?php foreach (Log::CHANNELS as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $ch ? ' selected' : '' ?>><?= e($l) ?> (<?= e(number_format($sizes[$k] / 1024, 0, ',', '.')) ?> KB)</option><?php endforeach; ?>
          </select>
          <select class="in" name="lv" aria-label="ab Stufe">
            <?php foreach ($lvText as $k => $l): ?><option value="<?= $k ?>"<?= $k === $lv ? ' selected' : '' ?>>ab <?= e($l) ?></option><?php endforeach; ?>
          </select>
          <input class="in" type="search" name="q" value="<?= e($q) ?>" placeholder="Text, Nummer, Anfrage-ID …">
          <button class="btn sm"><?= icon('search') ?>Anzeigen</button>
        </form>
        <?php if (!$rows): ?><p class="hint">Keine Einträge.</p><?php else: ?>
        <table class="tbl audit"><thead><tr><th>Zeit</th><th>Stufe</th><th>Ereignis</th><th>Meldung</th><th>Wer</th></tr></thead><tbody>
          <?php foreach ($rows as $row): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(substr(str_replace('T', ' ', (string) $row['at']), 0, 19)) ?><br><span class="muted mono small"><?= e($row['request'] ?? '') ?></span></td>
            <td><span class="bd <?= $lvClass[$row['level']] ?? 'dr' ?>"><?= e($lvText[$row['level']] ?? $row['level']) ?></span></td>
            <td class="mono small"><?= e(($row['channel'] !== $ch ? $row['channel'] . '.' : '') . $row['event']) ?></td>
            <td><?= e($row['message']) ?>
              <?php if (!empty($row['context'])): ?><details><summary class="muted small" style="cursor:pointer">Details</summary><pre class="mono small" style="white-space:pre-wrap;word-break:break-word;margin-top:4px"><?= e(json_encode($row['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre></details><?php endif; ?></td>
            <td class="small"><?= e((string) ($row['user'] ?? '')) ?><br><span class="muted"><?= e((string) ($row['ip'] ?? '')) ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
      </section>
      <form method="post" action="<?= $action('save') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('sliders') ?>Protokollstufe</h3>
        <label class="f">Was wird mitgeschrieben? <select class="in" name="log_level">
          <?php foreach (['debug' => 'Debug – alles inkl. jeder Anfrage (nur zur Fehlersuche)', 'info' => 'Info – normal (empfohlen)', 'warning' => 'nur Warnungen und Fehler', 'error' => 'nur Fehler'] as $k => $l): ?>
          <option value="<?= $k ?>"<?= ($unit['log_level'] ?? 'info') === $k ? ' selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?></select></label>
        <p class="hint">Je Datei höchstens <?= Log::MAX_BYTES / 1048576 ?> MB, danach wird umbenannt (<?= Log::KEEP ?> alte Dateien bleiben). Divera-Rohdaten bei Fehlern und Übernahmen werden nach <?= Log::RAW_DAYS ?> Tagen gelöscht. Passwörter, PINs und Schlüssel werden nie geschrieben.</p>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

<?php elseif ($section === 'audit'): $rows = Log::readAudit(300); ?>
      <section class="card">
        <h3><?= icon('list') ?>Änderungsprotokoll <span class="r muted small">letzte <?= count($rows) ?></span></h3>
        <?php if (!$rows): ?><p class="hint">Noch keine Einträge.</p><?php else: ?>
        <table class="tbl audit"><thead><tr><th>Wann</th><th>Wer</th><th>Bereich</th><th>Was</th></tr></thead><tbody>
          <?php foreach ($rows as $a): ?><tr><td><?= e(fmt_datetime($a['at'])) ?></td><td><?= e($a['by']) ?></td><td><?= e($a['area']) ?></td><td><?= e($a['change']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
      </section>
      <form method="post" action="<?= $action('rebuild-index') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('refresh') ?>Wartung</h3>
        <p class="hint">Übersicht aus den Berichtsdateien neu aufbauen (z. B. nach dem Zurückspielen einer Sicherung).</p>
        <button class="btn"><?= icon('refresh') ?>Übersicht neu aufbauen</button>
        <p class="hint">EÜDOK <?= e(EUEDOK_VERSION) ?> · PHP <?= e(PHP_VERSION) ?></p>
      </form>

<?php elseif ($section === 'update'):
    $chk = $_SESSION['update_check'] ?? null;
    $problems = Updater::preflight();
    $prev = Updater::previous();
    $hist = array_slice(Updater::history(), 0, 10);
    $pwField = '<label class="f">Dein Passwort zur Bestätigung <input class="in" type="password" name="password" autocomplete="current-password" required></label>';
    ?>
      <section class="card stack">
        <h3><?= icon('server') ?>Installierte Version</h3>
        <p><b>EÜDOK <?= e(EUEDOK_VERSION) ?></b> · PHP <?= e(PHP_VERSION) ?><?= $hist ? ' · zuletzt geändert ' . e(fmt_datetime($hist[0]['at'])) : '' ?></p>
        <?php foreach ($problems as $p): ?><div class="msg warn"><?= icon('alert') ?><span><?= e($p) ?></span></div><?php endforeach; ?>
      </section>

      <section class="card stack">
        <h3><?= icon('refresh') ?>Nach Updates suchen</h3>
        <p class="hint">EÜDOK fragt GitHub (<span class="mono"><?= e(Updater::REPO) ?></span>).</p>
        <form method="post" action="<?= $action('update-check') ?>" data-busy="Suche nach Updates …" data-busy-text="GitHub wird nach einer neuen Version gefragt."><?= csrf_field() ?><button class="btn"><?= icon('search') ?>Jetzt nach Updates suchen</button></form>
        <?php if ($chk && !$chk['ok']): ?>
        <div class="msg err"><?= icon('alert') ?><span><?= e($chk['error']) ?> (<?= e(fmt_datetime($chk['checked_at'])) ?>)</span></div>
        <?php elseif ($chk): ?>
        <div class="msg <?= $chk['newer'] ? 'info' : 'ok' ?>"><?= icon($chk['newer'] ? 'zap' : 'check') ?><span><?= $chk['newer']
            ? 'Neue Version <b>' . e($chk['version']) . '</b> verfügbar'
            : 'Du hast die neueste Version (' . e($chk['version']) . ')' ?><?= $chk['published_at'] ? ' · veröffentlicht ' . e(fmt_datetime(date('Y-m-d\TH:i:s', (int) strtotime($chk['published_at'])))) : '' ?> · geprüft <?= e(fmt_datetime($chk['checked_at'])) ?></span></div>
        <?php if ($chk['newer']): ?>
          <?php if (trim($chk['notes']) !== ''): ?><details open><summary class="muted small" style="cursor:pointer">Änderungen in <?= e($chk['name']) ?></summary><pre class="small" style="white-space:pre-wrap;word-break:break-word;margin-top:6px;font-family:inherit"><?= e($chk['notes']) ?></pre></details><?php endif; ?>
          <?php if ($chk['html_url']): ?><p class="small"><a href="<?= e($chk['html_url']) ?>" target="_blank" rel="noopener noreferrer">Release auf GitHub ansehen</a></p><?php endif; ?>
          <?php if (!$chk['zip_url'] || !$chk['sig_url']): ?>
          <div class="msg warn"><?= icon('alert') ?><span>Am Release fehlen die Dateien <span class="mono">euedok-<?= e($chk['version']) ?>.zip</span> und <span class="mono">.zip.sig</span> – so kann nicht installiert werden.</span></div>
          <?php elseif ($problems): ?>
          <div class="msg warn"><?= icon('alert') ?><span>Installation erst möglich, wenn die Hinweise oben behoben sind.</span></div>
          <?php else: ?>
          <form method="post" action="<?= $action('update-install') ?>" class="stack" data-busy="Update wird installiert …" data-busy-text="Das Paket wird geladen, geprüft und installiert.">
            <?= csrf_field() ?><input type="hidden" name="version" value="<?= e($chk['version']) ?>">
            <?= $pwField ?>
            <p class="hint">Das Paket wird von GitHub geladen und nur installiert, wenn seine Signatur stimmt. Berichte und Einstellungen (<span class="mono">data/</span>) bleiben unverändert. Während des Austauschs (wenige Sekunden) sehen andere kurz „Update läuft“. Startet EÜDOK danach nicht fehlerfrei, wird die bisherige Version automatisch wiederhergestellt.</p>
            <button class="btn pri" data-confirm="Update auf <?= e($chk['version']) ?> jetzt installieren?"><?= icon('zap') ?>Update auf <?= e($chk['version']) ?> installieren</button>
          </form>
          <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
      </section>

      <?php $skipOn = Updater::skipSelfTest(); ?>
      <form method="post" action="<?= $action('update-skip-selftest') ?>" class="card stack">
        <?= csrf_field() ?>
        <h3><?= icon('alert') ?>Selbstprüfung</h3>
        <?php if ($skipOn): ?><div class="msg warn"><?= icon('alert') ?><span>Aktiv: Das nächste Update wird ohne Selbstprüfung installiert (gilt nur einmal).</span></div><?php endif; ?>
        <label class="check"><input type="checkbox" name="skip_selftest" value="1"<?= $skipOn ? ' checked' : '' ?>> Nächstes Update ohne Selbstprüfung installieren</label>
        <p class="hint"><b>Achtung:</b> Startet die neue Version nicht, wird nicht automatisch zurückgesetzt – die Seite ist dann evtl. nur noch per FTP zu reparieren. Nur verwenden, wenn die Selbstprüfung auf diesem Server fälschlich fehlschlägt. Die Option gilt für genau ein Update.</p>
        <?= $pwField ?>
        <button class="btn pri"><?= icon('check') ?>Speichern</button>
      </form>

      <section class="card stack">
        <h3><?= icon('archive') ?>Vorherige Version</h3>
        <?php if ($prev): ?>
        <p>Version <b><?= e($prev['version']) ?></b> ist gesichert (ersetzt <?= e(fmt_datetime($prev['replaced_at'])) ?>).</p>
        <form method="post" action="<?= $action('update-rollback') ?>" class="stack" data-busy="Vorherige Version wird wiederhergestellt …">
          <?= csrf_field() ?>
          <?= $pwField ?>
          <button class="btn" data-confirm="Version <?= e($prev['version']) ?> wiederherstellen? Die aktuelle Version <?= e(EUEDOK_VERSION) ?> wird dafür zur „vorherigen“."><?= icon('refresh') ?>Version <?= e($prev['version']) ?> wiederherstellen</button>
        </form>
        <?php else: ?>
        <p class="hint">Noch keine – nach dem ersten Update liegt hier die Version davor (eine Generation).</p>
        <?php endif; ?>
        <p class="hint">Notfall, falls die Seite gar nicht mehr startet: Per FTP die Ordner <span class="mono">app</span>, <span class="mono">public</span> und <span class="mono">vendor</span> durch die aus <span class="mono">data/updates/previous/</span> ersetzen.</p>
      </section>

      <?php if ($hist): ?>
      <section class="card">
        <h3><?= icon('list') ?>Verlauf</h3>
        <table class="tbl audit"><thead><tr><th>Wann</th><th>Was</th><th>Wer</th></tr></thead><tbody>
          <?php foreach ($hist as $h): ?><tr><td><?= e(fmt_datetime($h['at'])) ?></td><td><?= e(($h['kind'] === 'update' ? 'Update ' : 'Zurück ') . $h['from'] . ' → ' . $h['to']) ?></td><td><?= e($h['by']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
      </section>
      <?php endif; ?>
<?php endif; ?>
    </div>
  </div>
</main>
