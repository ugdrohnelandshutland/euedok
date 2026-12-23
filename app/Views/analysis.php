<?php
use Euedok\Analysis;

/** @var string $name @var array $ctx @var array $result */
$def = Analysis::LIST[$name];
$fieldKind = $def['field'] ?? null;
$fieldOptions = $fieldKind ? Analysis::numberFields($ctx, $fieldKind) : [];

/* Filter als Adresse; $change überschreibt einzelne Werte. Von/Bis auch leer mitgeben: fehlend heißt „laufendes Jahr“ */
$params = static fn (array $change = []): array => array_filter($change + [
    'year' => $ctx['custom'] ? 'custom' : (string) $ctx['year'],
    'type' => $ctx['type'],
    'field' => isset($fieldOptions[$ctx['field']]) ? $ctx['field'] : '',
    'person' => !empty($def['person']) ? $ctx['person'] : '',
    'sort' => $ctx['sort'],
    'dir' => $ctx['sort'] === '' ? '' : $ctx['dir'],
], static fn ($v) => $v !== '') + ($ctx['custom'] ? ['from' => $ctx['from'], 'to' => $ctx['to']] : []);
$url = static fn (string $path, array $query): string => base_url($path) . ($query ? '?' . http_build_query($query) : '');
$isNum = static fn (string $type): bool => in_array($type, ['int', 'number', 'duration', 'percent'], true);
$exportable = empty($def['person']) || $ctx['person'] !== '';
?>
<main class="wrap">
  <h1>Auswertungen</h1>
  <nav class="chips an-nav" aria-label="Auswertung wählen">
    <?php foreach (Analysis::LIST as $key => $a): ?>
    <a class="chip<?= $key === $name ? ' on' : '' ?>"<?= $key === $name ? ' aria-current="page"' : '' ?> href="<?= e($url('analysis/' . $key, $params(['sort' => '', 'dir' => '', 'field' => '']))) ?>"><?= e($a['title']) ?></a>
    <?php endforeach; ?>
  </nav>
  <p class="hint"><?= e($def['text']) ?></p>

  <form class="an-bar" method="get" action="<?= e(base_url('analysis/' . $name)) ?>" data-autosubmit>
    <nav class="seg" aria-label="Berichtsart">
      <?php foreach (['' => 'Alle'] + $ctx['types'] as $id => $label): $id = (string) $id; ?>
      <a class="<?= $id === $ctx['type'] ? 'on' : '' ?>"<?= $id === $ctx['type'] ? ' aria-current="true"' : '' ?> href="<?= e($url('analysis/' . $name, $params(['type' => $id]))) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <input type="hidden" name="type" value="<?= e($ctx['type']) ?>">
    <label class="f">Zeitraum
      <select class="in" name="year">
        <?php foreach ($ctx['years'] as $y): ?><option value="<?= $y ?>"<?= !$ctx['custom'] && $y === $ctx['year'] ? ' selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
        <option value="custom"<?= $ctx['custom'] ? ' selected' : '' ?>>Von – bis …</option>
      </select>
    </label>
    <?php if ($ctx['custom']): ?>
    <label class="f">Von <input class="in" type="date" name="from" value="<?= e($ctx['from']) ?>"></label>
    <label class="f">Bis <input class="in" type="date" name="to" value="<?= e($ctx['to']) ?>"></label>
    <?php endif; ?>
    <?php if (!empty($def['person'])): ?>
    <label class="f">Person
      <select class="in" name="person">
        <option value="">– bitte wählen –</option>
        <?php foreach ($ctx['names']['person'] as $id => $label): ?><option value="<?= e((string) $id) ?>"<?= (string) $id === $ctx['person'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <?php if ($fieldOptions): ?>
    <label class="f">Nur mit Wert in
      <select class="in" name="field">
        <option value="">– alle anzeigen –</option>
        <?php foreach ($fieldOptions as $id => $f): ?><option value="<?= e((string) $id) ?>"<?= (string) $id === $ctx['field'] ? ' selected' : '' ?>><?= e($f['label']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <?php if (!empty($def['sort']) && !empty($result['tables'][0]['rows'])): ?>
    <label class="f">Sortieren nach
      <select class="in" name="sort">
        <option value="">Standard</option>
        <?php foreach ($result['tables'][0]['columns'] as [$label]): ?><option value="<?= e($label) ?>"<?= $label === $ctx['sort'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label class="f">Reihenfolge
      <select class="in" name="dir">
        <option value="asc">aufsteigend</option>
        <option value="desc"<?= $ctx['dir'] === 'desc' ? ' selected' : '' ?>>absteigend</option>
      </select>
    </label>
    <?php endif; ?>
    <button class="btn"><?= icon('refresh') ?>Anzeigen</button>
    <?php if ($exportable): ?>
    <div class="an-exp">
      <?php foreach (Analysis::formats($name) as $f): $label = $f === 'pdf' ? 'PDF' : 'Excel'; ?>
      <a class="btn" href="<?= e($url('analysis/' . $name . '.' . $f, $params())) ?>" title="<?= $label ?> herunterladen" aria-label="<?= $label ?> herunterladen"<?= $f === 'pdf' ? ' data-pdf="' . e(Analysis::fileName($name, $ctx) . '.pdf') . '"' : '' ?>><?= icon($f === 'pdf' ? 'file' : 'download') ?><span><?= $label ?></span></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </form>

  <?php if (!$exportable): ?>
    <div class="empty">Bitte eine Person wählen.</div>
  <?php elseif (!$ctx['reports']): ?>
    <div class="empty">Keine abgeschlossenen Berichte im Zeitraum <?= e(Analysis::periodText($ctx)) ?>.</div>
  <?php elseif (Analysis::formats($name) === ['xlsx']): ?>
    <div class="card">
      <?php foreach ($result['tables'] as $t): ?><p><b><?= e($t['title']) ?>:</b> <?= count($t['rows']) ?> Zeilen</p><?php endforeach; ?>
      <p class="hint">Nur als Excel-Datei.</p>
    </div>
  <?php else: ?>
    <?php if ($result['kpis']): ?>
    <div class="kpis">
      <?php foreach ($result['kpis'] as [$label, $value, $type]): ?><div class="kpi"><span><?= e($label) ?></span><b><?= e(Analysis::text($value, $type)) ?></b></div><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($chart = $result['chart']):
        $max = max(1, ...array_map(static fn ($p) => array_sum($p['values']), $chart['points']));
        $class = static fn (int $i): string => in_array($chart['ids'][$i], ['incident', 'exercise'], true) ? $chart['ids'][$i] : 's0'; ?>
    <section class="card">
      <h3><?= icon('chart') ?><?= e($chart['title']) ?></h3>
      <?php /* Zahlen stehen zusätzlich in den Tabellen */ ?>
      <ul class="chart" aria-hidden="true">
        <?php foreach ($chart['points'] as $p): $total = array_sum($p['values']); ?>
        <li title="<?= e($p['label'] . ': ' . implode(', ', array_map(static fn ($s, $v) => $v . ' ' . $s, $chart['series'], $p['values']))) ?>">
          <b><?= $total ?: '' ?></b>
          <div class="col" style="height:<?= round(120 * $total / $max) ?>px">
            <?php foreach ($p['values'] as $i => $v): if ($v): ?><i class="<?= e($class($i)) ?>" style="height:<?= round(100 * $v / $total, 2) ?>%"></i><?php endif; endforeach; ?>
          </div>
          <span><?= e($p['label']) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <div class="legend"><?php foreach ($chart['series'] as $i => $s): ?><span><i class="<?= e($class($i)) ?>"></i><?= e($s) ?></span><?php endforeach; ?></div>
    </section>
    <?php endif; ?>

    <?php foreach ($result['tables'] as $t): ?>
    <section class="stack">
      <h2><?= e($t['title']) ?></h2>
      <?php if (!$t['rows']): ?>
        <div class="empty">Keine Einträge im Zeitraum.</div>
      <?php else: ?>
      <div class="atbl-wrap">
        <table class="atbl">
          <thead><tr>
            <?php foreach ($t['columns'] as $i => [$label, $type]): $on = !empty($def['sort']) && $ctx['sort'] === $label; ?>
            <th scope="col"<?= $isNum($type) ? ' class="n"' : '' ?><?= $on ? ' aria-sort="' . ($ctx['dir'] === 'desc' ? 'descending' : 'ascending') . '"' : '' ?>>
              <?php if (!empty($def['sort'])): ?><a href="<?= e($url('analysis/' . $name, $params(['sort' => $label, 'dir' => $on && $ctx['dir'] === 'asc' ? 'desc' : 'asc']))) ?>"><?= e($label) ?><?= $on ? ($ctx['dir'] === 'desc' ? ' ▼' : ' ▲') : '' ?></a><?php else: ?><?= e($label) ?><?php endif; ?>
            </th>
            <?php endforeach; ?>
          </tr></thead>
          <tbody>
            <?php foreach ($t['rows'] as $r): ?>
            <tr>
              <?php foreach ($t['columns'] as $i => [$label, $type]):
                  $text = e(Analysis::text($r['c'][$i], $type));
                  // Verweis in der ersten Textspalte: Person → Einzelnachweis, Bericht → Ansicht
                  if ($r['href'] && $i === ($r['href'][0] === 'person' ? 0 : 1)) {
                      $to = $r['href'][0] === 'person'
                          ? $url('analysis/person', $params(['person' => $r['href'][1], 'sort' => '', 'dir' => '', 'field' => '']))
                          : base_url('reports/' . rawurlencode($r['href'][1]));
                      $text = '<a href="' . e($to) . '">' . $text . '</a>';
                  } ?>
              <td class="<?= $isNum($type) ? 'n' : '' ?>" data-label="<?= e($label) ?>"><?= $text ?></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <?php foreach ($t['foot'] as $f): ?>
            <tr>
              <?php foreach ($t['columns'] as $i => [$label, $type]): ?>
              <td class="<?= $isNum($type) ? 'n' : '' ?><?= $f[$i] === null ? ' nil' : '' ?>" data-label="<?= e($label) ?>"><?= $f[$i] === null ? '' : e(Analysis::text($f[$i], $type)) ?></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </section>
    <?php endforeach; ?>
  <?php endif; ?>
</main>
