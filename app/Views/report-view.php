<?php
use Euedok\Pdf;
use Euedok\Settings;

/** @var array $r @var array $meta */
// Bestätigungen vorerst nur für Einsätze; für Übungen (Uebungsbestaetigung) später freischalten.
$cenabled = $r['type']['id'] === 'incident';
$ctitle = \Euedok\Confirmations::title($r['type']);
$centries = \Euedok\Confirmations::entries($r, $meta);
// Zusatzprotokolle: Knopf und Karte nur mit dem Recht und nur bei abgeschlossenen Berichten
$zRight = $r['status'] === 'closed' && \Euedok\Auth::canUseSupplements();
$zTemplates = $zRight ? \Euedok\Supplements::forType($r['type']['id']) : [];
$zEntries = $zRight ? \Euedok\Supplements::entries($meta) : [];
$zBase = base_url('reports/' . rawurlencode($r['report_number']) . '/supplements');

$type = Settings::reportType($r['type']['id']) ?? ['style' => 'calm', 'lead_label' => 'Leitung'];
$alert = ($type['style'] ?? '') === 'alert';
$defs = $r['field_definitions'] ?? [];
$lead = '';
foreach ($r['personnel'] as $p) {
    if ($p['id'] === $r['lead']) {
        $lead = $p['name'];
    }
}
$fv = static function (array $d, $v): string {
    if ($v === null || $v === '') {
        return '–';
    }
    if (($d['type'] ?? '') === 'checkbox') {
        return $v ? 'ja' : 'nein';
    }
    return (string) $v . (!empty($d['unit']) ? ' ' . $d['unit'] : '');
};
$actions = [
    'created' => 'angelegt', 'closed' => 'abgeschlossen', 'corrected' => 'korrigiert', 'mail_sent' => 'Mail versendet',
    'mail_failed' => 'Mailversand fehlgeschlagen', 'divera_imported' => 'Divera-Daten übernommen',
];
?>
<main class="wrap">
  <div class="row" style="align-items:center">
    <div style="flex:1;min-width:240px">
      <div class="kick"><?= e(\Euedok\Reports::documentTitle($r['type'])) ?></div>
      <h1 style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><span class="bd <?= $alert ? 'e' : 'u' ?>"><?= e($r['type']['label']) ?></span><?= e($r['report_number']) ?>
        <?php if (!empty($meta['qr_access_id'])): ?><span class="bd qr">QR</span><?php endif; ?></h1>
      <p class="muted"><?= e($r['subject']) ?> · <span style="white-space:nowrap"><?= e(fmt_datetime($r['start'])) ?></span></p>
    </div>
    <div style="flex:0 1 auto;display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn" href="<?= e(base_url('reports/' . rawurlencode($r['report_number']) . '/pdf')) ?>" target="_blank" data-pdf="<?= e($r['report_number']) ?>.pdf"><?= icon('file') ?>PDF</a>
      <a class="btn" href="<?= e(base_url('reports/' . rawurlencode($r['report_number']) . '/json')) ?>"><?= icon('json') ?>JSON</a>
      <?php if ($cenabled): ?><a class="btn" href="<?= e(base_url('reports/' . rawurlencode($r['report_number']) . '/confirmations')) ?>"><?= icon('send') ?><?= e($ctitle) ?>en</a><?php endif; ?>
      <?php if ($zTemplates): ?><button type="button" class="btn" data-pick><?= icon('plus') ?>Protokoll erstellen</button><?php endif; ?>
      <a class="btn pri" href="<?= e(base_url('reports/' . rawurlencode($r['report_number']) . '/edit')) ?>"><?= icon('edit') ?>Korrigieren</a>
    </div>
  </div>

  <?php if (($meta['mail']['status'] ?? '') === 'failed'): ?>
  <div class="msg warn"><?= icon('alert') ?><span style="flex:1">Mailversand fehlgeschlagen: <?= e($meta['mail']['error'] ?? '') ?></span>
    <form method="post" action="<?= e(base_url('actions/resend')) ?>" data-busy="Bericht wird erneut versendet …" data-busy-text="PDF und JSON gehen per Mail an die Empfänger."><?= csrf_field() ?><input type="hidden" name="n" value="<?= e($r['report_number']) ?>"><button class="btn sm"><?= icon('send') ?>Erneut senden</button></form></div>
  <?php endif; ?>

  <?php if ($zTemplates): ?>
  <div class="dlg-bg" id="supp-pick" hidden>
    <div class="dlg" role="dialog" aria-modal="true" aria-labelledby="supp-pick-t">
      <h2 id="supp-pick-t"><?= icon('file') ?>Protokoll erstellen</h2>
      <?php foreach ($zTemplates as $t): ?><a class="btn zp-tpl" href="<?= e($zBase . '/' . $t['id']) ?>"><?= icon('file') ?><?= e($t['label']) ?></a><?php endforeach; ?>
      <div class="acts"><button type="button" class="btn" data-x>Abbrechen</button></div>
    </div>
  </div>
  <?php endif; ?>

  <div class="grid2">
    <section class="card">
      <h3><?= icon('clock') ?>Basisdaten</h3>
      <dl class="facts">
        <dt>Beginn</dt><dd><?= e(fmt_datetime($r['start'])) ?></dd>
        <dt>Ende</dt><dd><?= e(fmt_datetime($r['end'])) ?></dd>
        <dt>Dauer</dt><dd><?= e(fmt_duration($r['duration_min'])) ?></dd>
        <dt>Ort</dt><dd><?= e($r['location']) ?></dd>
        <dt>Thema</dt><dd><?= e($r['subject']) ?></dd>
        <?php if (!empty($r['alert_source'])): ?><dt>Alarmierung</dt><dd><?= e($r['alert_source']['label']) ?></dd><?php endif; ?>
        <dt>Einheitsführer</dt><dd><?= e($lead) ?></dd>
        <?php foreach ($r['custom_fields'] ?? [] as $fid => $v): ?><dt><?= e($defs[$fid]['label'] ?? $fid) ?></dt><dd><?= e($fv($defs[$fid] ?? [], $v)) ?></dd><?php endforeach; ?>
      </dl>
    </section>
    <section class="card">
      <h3><?= icon('users') ?>Personal (<?= count($r['personnel']) ?>)</h3>
      <div class="stack" style="gap:6px">
        <?php foreach ($r['personnel'] as $p): ?>
        <div class="row" style="align-items:center;gap:8px;flex-wrap:nowrap">
          <span style="flex:1;min-width:0"><b><?= e($p['name']) ?></b><?= !empty($p['guest']) ? ' <span class="src">Gast</span>' : '' ?><?php if (($pt = \Euedok\Reports::timeText($p, $r['start'], $r['end'])) !== ''): ?> <span class="muted small"><?= e($pt) ?></span><?php endif; ?><?= $p['id'] === $r['lead'] ? ' <span class="src">Einheitsführer</span>' : '' ?></span>
          <?php foreach ($p['fields'] ?? [] as $fid => $v): ?><span class="muted small" style="flex:none;min-width:0"><?= e(($defs[$fid]['label'] ?? $fid) . ': ' . $fv($defs[$fid] ?? [], $v)) ?></span><?php endforeach; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>

  <section class="card"><h3><?= icon('file') ?>Bericht / getroffene Maßnahmen</h3><div class="prose"><?= e($r['narrative'] ?: '–') ?></div></section>
  <?php if (!empty($r['other_units'])): ?><section class="card"><h3><?= icon('users') ?>Weitere Einheiten</h3><div class="chips"><?php foreach ($r['other_units'] as $u): ?><span class="chip" style="cursor:default"><?= e($u['label']) ?></span><?php endforeach; ?></div></section><?php endif; ?>
  <?php if (trim($r['defects']) !== ''): ?><section class="card"><h3><?= icon('alert') ?>Defekte / Vorfälle</h3><div class="prose"><?= e($r['defects']) ?></div></section><?php endif; ?>

  <?php if (!empty($r['attachments'])): ?>
  <section class="card"><h3><?= icon('file') ?>Anhänge (<?= count($r['attachments']) ?>)</h3>
    <div class="att-grid">
      <?php foreach ($r['attachments'] as $i => $a): $url = base_url('reports/' . rawurlencode($r['report_number']) . '/attachments/' . rawurlencode($a['file'])); ?>
      <figure class="att-view"><a href="<?= e($url) ?>" target="_blank" rel="noopener" data-img="<?= e('Anlage ' . ($i + 1) . ($a['caption'] !== '' ? ': ' . $a['caption'] : '')) ?>"><img src="<?= e($url) ?>" alt="<?= e('Anlage ' . ($i + 1) . ': ' . $a['caption']) ?>" loading="lazy"></a><figcaption><b>Anlage <?= $i + 1 ?></b><?= $a['caption'] !== '' ? ': ' . e($a['caption']) : '' ?></figcaption></figure>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <div class="grid2">
    <?php if (!empty($r['equipment'])): ?>
    <section class="card"><h3><?= icon('box') ?>Geräte</h3><div class="chips"><?php foreach ($r['equipment'] as $q): ?><span class="chip" style="cursor:default"><?= e($q['label']) ?></span><?php endforeach; ?></div></section>
    <?php endif; ?>
    <?php if (!empty($r['vehicles'])): ?>
    <section class="card"><h3><?= icon('truck') ?>Fahrzeuge</h3>
      <?php foreach ($r['vehicles'] as $v): ?><div><b><?= e($v['label']) ?></b><?php if (($vt = \Euedok\Reports::timeText($v, $r['start'], $r['end'])) !== ''): ?> <span class="muted small"><?= e($vt) ?></span><?php endif; ?> <span class="muted small"><?php foreach ($v['fields'] ?? [] as $fid => $val): ?><?= e(($defs[$fid]['label'] ?? $fid) . ': ' . $fv($defs[$fid] ?? [], $val)) ?> <?php endforeach; ?></span></div><?php endforeach; ?>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($cenabled && $centries): ?>
  <section class="card">
    <h3><?= icon('send') ?><?= e($ctitle) ?>en (<?= count($centries) ?>)</h3>
    <div class="stack" style="gap:10px">
      <?php foreach (array_reverse($centries, true) as $i => $c): ?>
      <div class="row" style="align-items:center;gap:8px">
        <span style="flex:1;min-width:200px;overflow-wrap:anywhere"><b><?= e($c['name']) ?></b> <span class="bd <?= $c['success'] ? 'ok' : 'er' ?>"><?= $c['success'] ? 'versendet' : 'fehlgeschlagen' ?></span> <span class="muted small"><?= e(\Euedok\Reports::timeText($c, $c['from'], $c['to'])) ?></span><br>
          <span class="muted small"><?= e(fmt_datetime($c['sent_at'])) ?> · <?= e($c['email']) ?><?= !empty($c['error']) ? ' – ' . e($c['error']) : '' ?></span></span>
        <?php // zwei gleich breite Spalten; ohne PDF bleibt „Erneut senden“ am PC rechts, am Handy links (app.css) ?>
        <span class="cf-acts">
          <?php if (!empty($c['file'])): ?><a class="btn sm" target="_blank" data-pdf="<?= e($c['file']) ?>" href="<?= e(base_url('reports/' . rawurlencode($r['report_number']) . '/confirmations/' . rawurlencode($c['file']))) ?>"><?= icon('file') ?>PDF</a><?php endif; ?>
          <a class="btn sm" href="<?= e(base_url('reports/' . rawurlencode($r['report_number']) . '/confirmations?e=' . $i)) ?>"><?= icon('refresh') ?>Erneut senden</a>
        </span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($zEntries):
      $zMail = !empty(Settings::mail()['enabled']);
      $zById = array_column($zTemplates, null, 'id');
      $zLatest = [];
      foreach ($zEntries as $z) {
          $zLatest[$z['template_id']] = $z['file'];
      }
  ?>
  <section class="card">
    <h3><?= icon('file') ?>Zusatzprotokolle (<?= count($zEntries) ?>)</h3>
    <div class="stack" style="gap:10px">
      <?php foreach (array_reverse($zEntries) as $z):
          $latest = $zLatest[$z['template_id']] === $z['file'];
          $ok = array_filter($z['sent'] ?? [], static fn ($s) => $s['success']);
          $lastSent = $z['sent'] ? end($z['sent']) : null;
          $tplNow = \Euedok\Supplements::template($z['template_id']);
      ?>
      <div class="row" style="align-items:center;gap:8px">
        <span style="flex:1;min-width:200px"><b><?= e($z['template_label']) ?></b> <span class="muted small">Fassung <?= (int) $z['version'] ?></span>
          <?php if ($ok): ?><span class="bd ok">versendet</span><?php elseif ($lastSent): ?><span class="bd er">Versand fehlgeschlagen</span><?php endif; ?><br>
          <span class="muted small"><?= e(fmt_datetime($z['created_at'])) ?> · <?= e($z['by_name']) ?><?php if ($lastSent): ?> · <?= e(fmt_datetime($lastSent['at'])) ?> an <?= e(implode(', ', $lastSent['to'])) ?><?php endif; ?></span></span>
        <span class="zp-acts">
          <a class="btn sm" target="_blank" data-pdf="<?= e($z['file']) ?>" href="<?= e($zBase . '/' . rawurlencode($z['file'])) ?>">PDF</a>
          <?php if ($latest && $zMail): ?><button type="button" class="btn sm" style="grid-column:2" data-send data-file="<?= e($z['file']) ?>" data-to="<?= e($tplNow['recipient'] ?? '') ?>" data-subject="<?= e($z['template_label'] . ' vom ' . fmt_date($r['start'])) ?>">Senden</button><?php endif; ?>
          <?php if ($latest && isset($zById[$z['template_id']])): ?><a class="btn sm" style="grid-column:3" href="<?= e($zBase . '/' . $z['template_id'] . '?correct=1') ?>">Korrigieren</a><?php endif; ?>
        </span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <div class="dlg-bg" id="supp-send" hidden>
    <form class="dlg" method="post" action="<?= e($zBase) ?>" role="dialog" aria-modal="true" aria-labelledby="supp-send-t" data-busy="Protokoll wird versendet …">
      <?= csrf_field() ?><input type="hidden" name="once" value="<?= e(once_issue('supplement')) ?>"><input type="hidden" name="file">
      <h2 id="supp-send-t"><?= icon('send') ?>Protokoll senden</h2>
      <label class="f">Empfänger <input class="in" name="to" inputmode="email" autocapitalize="none" required></label>
      <label class="f">Betreff <input class="in" name="subject" maxlength="200" required></label>
      <p class="hint">Anhang: <span data-att></span>. Enthält möglicherweise Gesundheitsangaben, bitte Empfänger prüfen.</p>
      <div class="acts"><button class="btn pri"><?= icon('send') ?>Senden</button><button type="button" class="btn" data-x>Abbrechen</button></div>
    </form>
  </div>
  <?php endif; ?>

  <section class="card">
    <h3><?= icon('list') ?>Verlauf</h3>
    <div class="hist">
      <?php foreach ($r['history'] as $h): ?>
      <div><?= e(fmt_datetime($h['at'])) ?> · <?= e($actions[$h['action']] ?? $h['action']) ?><?= isset($h['correction']) ? ' ' . (int) $h['correction'] : '' ?> · <?= e($h['by_name'] ?? $h['by']) ?><?= !empty($h['source']) ? ' (QR ' . e($h['qr_label'] ?? '') . ')' : '' ?><?= !empty($h['to']) ? ' → ' . e(implode(', ', (array) $h['to'])) : '' ?><?= !empty($h['error']) ? ' – ' . e($h['error']) : '' ?></div>
      <?php endforeach; ?>
    </div>
    <p class="muted small" style="margin-top:8px">Abgeschlossen durch <?= e(Pdf::closedByText($r)) ?></p>
  </section>
</main>
