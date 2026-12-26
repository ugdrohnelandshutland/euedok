<?php
use Euedok\Reports;
use Euedok\Supplements;

/** @var array $r @var array $tpl @var array $values @var array $errors @var ?string $message @var string $once */
$n = rawurlencode($r['report_number']);
$back = base_url('reports/' . $n);
$open = $auto = [];
$known = Supplements::initial($tpl, $r); // aus dem Bericht nicht ermittelbar → wie „Beim Ausfüllen“
foreach ($tpl['fields'] as $f) {
    if ($f['source'] === 'empty') {
        continue;
    }
    if ($f['source'] === 'fill' || ($known[$f['key']] ?? '') === '') {
        $open[] = $f;
    } else {
        $auto[] = $f;
    }
}
$maxOf = array_column($tpl['elements'], 'max', 'id');
$input = static function (array $f) use ($values, $errors, $maxOf): string {
    $k = $f['key'];
    $v = (string) ($values[$k] ?? '');
    $req = !empty($f['required']);
    $id = 'zp-' . $k;
    $max = (int) ($maxOf[$f['el'] ?? 0] ?? 0);
    $labels = $f['values'] ?? array_column($f['options'] ?? [], 'label');
    $label = e($f['label']) . ($max ? ' <span class="muted">(höchstens ' . $max . ' Zeichen)</span>' : '') . ($req ? ' <span class="req" aria-hidden="true">*</span>' : '');
    $attr = ' name="v[' . e($k) . ']" id="' . e($id) . '" aria-describedby="' . e($id) . '-e"' . ($req ? ' aria-required="true"' : '');
    $h = '<div class="zp-f' . (isset($errors[$k]) ? ' zp-miss' : '') . '" data-key="' . e($k) . '"' . ($req ? ' data-req' : '') . '>';
    if (count($labels) > 8) { // lange Auswahlliste
        $h .= '<label class="zp-l" for="' . e($id) . '">' . $label . '</label><select class="in"' . $attr . '><option value="">Bitte auswählen</option>';
        foreach ($labels as $o) {
            $h .= '<option value="' . e($o) . '"' . ($v === $o ? ' selected' : '') . '>' . e($o) . '</option>';
        }
        $h .= '</select>';
    } elseif ($f['art'] === 'choice') {
        $h .= '<div class="zp-l" id="' . e($id) . '-l">' . $label . '</div><div class="chips" role="group" aria-labelledby="' . e($id) . '-l">';
        foreach ($labels as $o) {
            $on = $v === $o;
            $h .= '<label class="chip zp-chip' . ($on ? ' on' : '') . '"><input type="checkbox" name="v[' . e($k) . ']" value="' . e($o) . '"' . ($on ? ' checked' : '') . '>' . e($o) . '</label>';
        }
        $h .= '</div>';
    } else {
        $h .= '<label class="zp-l" for="' . e($id) . '">' . $label . '</label>';
        $h .= $f['art'] === 'multi'
            ? '<textarea class="in" style="min-height:96px" maxlength="20000"' . $attr . '>' . e($v) . '</textarea>'
            : '<input class="in" type="' . ($f['art'] === 'date' || $f['art'] === 'time' ? $f['art'] : 'text" maxlength="500') . '"' . $attr . ' value="' . e($v) . '">';
    }
    return $h . '<div class="zp-e" id="' . e($id) . '-e">' . e($errors[$k] ?? ($f['art'] === 'choice' ? 'Bitte auswählen' : 'Bitte ausfüllen')) . '</div></div>';
};
$config = [
    'pdf' => base_url('reports/' . $n . '/supplements/template/' . $tpl['id'] . '.pdf'),
    'pages' => $tpl['pages'],
    'boxes' => Supplements::boxes($tpl),
    'manual' => array_values(array_filter($tpl['fields'], static fn ($f) => isset($f['page']) && $f['source'] !== 'empty')),
];
?>
<main class="wrap zp-fill" data-supp="<?= e(json_encode($config, JSON_UNESCAPED_UNICODE)) ?>">
  <div>
    <a class="kick" href="<?= e($back) ?>" style="text-decoration:none">‹ <?= e(Reports::documentTitle($r['type'])) ?> <?= e($r['report_number']) ?></a>
    <h1><?= e($tpl['label']) ?></h1>
    <p class="muted"><?= e($r['subject']) ?> · <?= e(fmt_datetime($r['start'])) ?> – <?= e(fmt_datetime($r['end'])) ?></p>
  </div>
  <div class="msg err" data-err role="alert"<?= $message === null ? ' hidden' : '' ?>><?= icon('alert') ?><span><?= e($message ?? '') ?></span></div>
  <div class="zp-grid">
    <form method="post" action="<?= e(base_url('reports/' . $n . '/supplements/' . $tpl['id'])) ?>" class="stack" novalidate data-busy="Protokoll wird erstellt …">
      <?= csrf_field() ?><input type="hidden" name="once" value="<?= e($once) ?>">
      <?php if ($open): ?>
      <section class="card stack">
        <h3 style="margin:0"><?= icon('edit') ?>Bitte ergänzen<span class="r" data-open aria-live="polite"></span></h3>
        <?php foreach ($open as $f) { echo $input($f); } ?>
      </section>
      <?php endif; ?>
      <?php if ($auto): ?>
      <section class="card stack">
        <h3 style="margin:0"><?= icon('check') ?>Aus dem Bericht übernommen</h3>
        <?php foreach ($auto as $f) { echo $input($f); } ?>
      </section>
      <?php endif; ?>
      <p class="hint">Änderungen gelten nur für das Protokoll – der Bericht bleibt unverändert.</p>
      <div class="zp-bar">
        <button type="button" class="btn zp-m" data-pv><?= icon('eye') ?>Vorschau</button>
        <button class="btn pri"><?= icon('check') ?>Protokoll erstellen</button>
        <a class="btn zp-d" href="<?= e($back) ?>"><?= icon('cl') ?>Zurück zum Bericht</a>
      </div>
    </form>
    <div class="zp-side stack">
      <div class="sec-t"><span>Vorschau</span><span>Feld antippen zum Bearbeiten</span></div>
      <div class="pv zp-pv" data-preview></div>
    </div>
  </div>
  <dialog class="pvd" data-pvd aria-label="Vorschau">
    <div class="tb"><div class="ttl"><b class="pv-name"><?= e($tpl['label']) ?></b></div><button type="button" class="ib" data-close aria-label="Schließen" title="Schließen"><?= icon('x') ?></button></div>
    <div class="pv pvd-body"></div>
  </dialog>
</main>
