<?php
/*
 * Selbstcheck Auswertungen: Analysis (Stunden, Summen, Zahlenfelder, Filter) und Xlsx mit künstlichen
 * Berichten im Speicher – data/ wird nicht verändert.
 *   php tools/selftest-analysis.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Analysis;
use Euedok\Auth;
use Euedok\Reports;
use Euedok\Xlsx;

date_default_timezone_set('Europe/Berlin');

$report = static fn (string $nr, string $type, string $start, string $end, array $people, array $extra = []) => $extra + [
    'report_number' => $nr, 'type' => ['id' => $type, 'label' => $type === 'incident' ? 'Einsatz' : 'Übung'],
    'start' => $start, 'end' => $end, 'status' => 'closed', 'subject' => '=1+1', 'location' => "Ort\x01<&>",
    'personnel' => $people, 'vehicles' => [], 'equipment' => [],
    'field_definitions' => ['old_field' => ['label' => 'Altfeld', 'unit' => 'l', 'type' => 'number']],
];
$p = static fn (string $id, string $name, array $fields = [], array $extra = []) => ['id' => $id, 'name' => $name, 'fields' => $fields] + $extra;

$reports = [
    // über Mitternacht (3 h); B geht 1 h früher, Gast nur 1 h; Fahrzeug rückt 30 min später aus
    $report('E-1', 'incident', '2026-03-10T23:00', '2026-03-11T02:00', [
        $p('a', 'Alt, Anna', ['own_field' => 30, 'old_field' => 2]),
        $p('b', 'Berg, Ben', ['own_field' => 0, 'old_field' => null], ['to' => '2026-03-11T01:00']),
        $p('g-aaaa1111', 'Gast, Gustav', [], ['guest' => true, 'from' => '2026-03-11T01:00']),
    ], ['vehicles' => [['id' => 'v1', 'label' => 'MTW', 'fields' => ['km' => 12.5], 'from' => '2026-03-10T23:30']], 'equipment' => [['id' => 'q', 'label' => 'Pumpe']]]),
    $report('U-1', 'exercise', '2026-05-01T18:00', '2026-05-01T20:00', [$p('a', 'Neu, Anna', ['own_field' => 15])]),
    $report('U-2', 'exercise', '2026-05-08T18:00', '2026-05-08T20:00', [$p('g-bbbb2222', 'Gast, Gustav', [], ['guest' => true])]),
    // Jahreswechsel: zählt nach dem Beginn zu 2025
    $report('E-0', 'incident', '2025-12-31T23:00', '2026-01-01T01:00', [$p('a', 'Alt, Anna')]),
    $report('E-9', 'incident', '2026-04-01T10:00', '2026-04-01T12:00', [$p('a', 'Alt, Anna', ['own_field' => 999])], ['status' => 'draft']),
];
$setup = [
    'types' => [['id' => 'incident', 'label' => 'Einsatz'], ['id' => 'exercise', 'label' => 'Übung']],
    'fields' => ['person' => [['id' => 'own_field', 'label' => 'Eigenes', 'type' => 'number', 'unit' => 'min']], 'vehicle' => [['id' => 'km', 'label' => 'Kilometer', 'type' => 'number', 'unit' => 'km']]],
    'names' => [],
];
$run = static function (string $name, array $query = []) use ($reports, $setup) {
    $ctx = Analysis::context($reports, $setup, $query + ['year' => '2026']);
    return [Analysis::run($name, $ctx), $ctx];
};
$col = static fn (array $t, string $label) => array_search($label, array_column($t['columns'], 0), true);
$row = static function (array $t, string $first) {
    foreach ($t['rows'] as $r) {
        if ($r['c'][0] === $first) {
            return $r['c'];
        }
    }
    return null;
};

[$pers] = $run('personnel');
$t = $pers['tables'][0];
$a = $row($t, 'Neu, Anna');
$b = $row($t, 'Berg, Ben');
$g = $row($t, 'Gast, Gustav (Gast)');
$sum = $t['foot'][0];
[$filtered] = $run('personnel', ['field' => 'own_field']);
[$sorted] = $run('personnel', ['sort' => 'Stunden', 'dir' => 'desc']);
[$veh] = $run('vehicles');
[$eq] = $run('equipment');
[$over, $ctx] = $run('overview');
[$single] = $run('person', ['person' => 'a']);
[$none] = $run('person');
[$last] = $run('personnel', ['year' => '2025']);
[$empty] = $run('overview', ['year' => '1999']);
[$raw] = $run('raw');
[$sortedType] = $run('personnel', ['type' => 'incident', 'sort' => 'Stunden', 'dir' => 'desc']);
[$years] = $run('overview', ['year' => 'custom', 'from' => '', 'to' => '']);
$long = [];
foreach ([2025, 2026] as $y) {
    for ($m = 1; $m <= 12; $m++) {
        $long[] = $report("L-$y-$m", 'incident', sprintf('%d-%02d-05T10:00', $y, $m), sprintf('%d-%02d-05T11:00', $y, $m), []);
    }
}
$longChart = Analysis::run('overview', Analysis::context($long, $setup, ['year' => 'custom', 'from' => '', 'to' => '']))['chart'];
$cleanDate = static fn (string $v) => (new ReflectionMethod(Reports::class, 'cleanFields'))->invoke(null, [['id' => 'd', 'type' => 'date']], ['d' => $v])['d'];

$cases = [
    'Stunden über Mitternacht, neuester Name' => $a[$col($t, 'Stunden')] === 300,
    'abweichende Zeit: fehlende Seite = Beginn' => $b[$col($t, 'Stunden')] === 120,
    'Gäste über den Namen zusammengefasst' => $g[$col($t, 'Stunden')] === 180 && $g[$col($t, 'Übungen')] === 1,
    'Übungsbeteiligung' => $a[$col($t, 'Übungsbeteiligung')] == 50,
    'selbst angelegtes Zahlenfeld: Summe' => $a[$col($t, 'Eigenes (min) Summe')] === 45,
    'Anzahl zählt nur Werte > 0' => $a[$col($t, 'Eigenes (min) Anzahl')] === 2 && $b[$col($t, 'Eigenes (min) Anzahl')] === 0,
    'gelöschtes Feld mit Namen aus dem Bericht' => $col($t, 'Altfeld (l) Summe') !== false && $a[$col($t, 'Altfeld (l) Summe')] === 2,
    'Entwürfe ausgeschlossen' => $sum[$col($t, 'Einsätze')] === 3 && $sum[$col($t, 'Eigenes (min) Summe')] === 45,
    'Summenzeile' => $sum[0] === 'Summe (3 Personen)' && $sum[$col($t, 'Stunden')] === 600,
    'Ø je Person' => $t['foot'][1][$col($t, 'Stunden')] === 200,
    'nur mit Wert in …' => count($filtered['tables'][0]['rows']) === 1 && $filtered['tables'][0]['foot'][0][0] === 'Summe (1 Personen)',
    'Sortierung' => $sorted['tables'][0]['rows'][0]['c'][0] === 'Neu, Anna',
    'Sortierung bleibt beim Wechsel der Art auf derselben Spalte' => array_column(array_column($sortedType['tables'][0]['rows'], 'c'), 2) === [180, 120, 60],
    'Kommazahlen: Rundungsreste ohne loses Komma' => Analysis::text(array_sum(array_fill(0, 10, 0.1)), 'number') === '1'
        && Analysis::text(5.001, 'number') === '5' && Analysis::text(12.5, 'number') === '12,5' && Analysis::text(1200, 'int') === '1.200' && Analysis::text(0, 'int') === '0' && Analysis::text(10.05, 'number') === '10,05',
    'Von/Bis leer = alle Jahre' => $years['kpis'][0][1] === 4 && array_column($years['chart']['points'], 'label') === ['12/25', '03/26', '05/26'],
    'über zwölf Monate: ein Balken je Jahr' => array_column($longChart['points'], 'label') === ['2025', '2026'] && array_sum($longChart['points'][0]['values']) === 12,
    'Datumsfeld: nur echte Kalendertage' => $cleanDate('2026-13-45') === null && $cleanDate('2026-02-30') === null && $cleanDate('2028-02-29') === '2028-02-29',
    'Recht: Admin und Zugang mit Recht ja' => Auth::mayViewAnalysis(['can_manage_settings' => true]) && Auth::mayViewAnalysis(['can_manage_settings' => false, 'can_view_analysis' => true]),
    'Recht: ohne Recht und nicht angemeldet nein' => !Auth::mayViewAnalysis(['can_manage_settings' => false]) && !Auth::mayViewAnalysis(['can_view_analysis' => false]) && !Auth::mayViewAnalysis(null),
    'Fahrzeug: abweichende Dauer und Feld' => $veh['tables'][0]['foot'][0][$col($veh['tables'][0], 'Dauer')] === 150 && $veh['tables'][0]['foot'][0][$col($veh['tables'][0], 'Kilometer (km) Summe')] === 12.5,
    'Geräte' => $eq['tables'][0]['rows'][0]['c'] === ['Pumpe', 1, 1, 0, '2026-03-10'],
    'Jahresübersicht: Einsatzdauer und Personalstunden getrennt' => array_column($over['kpis'], 1, 0) === ['Berichte' => 3, 'Einsätze' => 1, 'Übungen' => 2, 'Einsatzdauer gesamt' => 420, 'Personalstunden gesamt' => 600],
    'Monate Januar–Dezember, ausgeschrieben' => count($over['tables'][1]['rows']) === 12 && $over['tables'][1]['rows'][2]['c'][0] === 'März' && $over['tables'][1]['rows'][4]['c'][2] === 2,
    'Jahreswechsel zählt nach Beginn' => $last['tables'][0]['foot'][0][$col($last['tables'][0], 'Stunden')] === 120,
    'Zeitumstellung: 01:00–04:00 im März sind 2 h' => Analysis::minutes('2026-03-29T01:00', '2026-03-29T04:00') === 120,
    'Einzelnachweis' => count($single['tables'][0]['rows']) === 2 && $single['tables'][0]['foot'][0][5] === 300,
    'Einzelnachweis ohne Person leer' => $none['tables'] === [],
    'leerer Zeitraum' => $empty['tables'] === [],
    'ungültige Parameter' => Analysis::context($reports, $setup, ['year' => ['x'], 'type' => 'nope', 'person' => '../x', 'sort' => '-1'])['type'] === '',
    'Dateiname ohne Personenname' => Analysis::fileName('person', Analysis::context($reports, $setup, ['year' => '2026', 'person' => 'a'])) === 'EUEDOK_Einzelnachweis_2026',
    'Blattname' => Xlsx::sheetName('A/B:[C]?*' . str_repeat('x', 40)) === 'A B C ' . str_repeat('x', 25),
];

$file = tempnam(sys_get_temp_dir(), 'eud');
Xlsx::write($file, [...$raw['tables'], ...$single['tables'], ['title' => 'Datum', 'columns' => [['D', 'date']], 'rows' => [['c' => ['2026-13-45']]], 'foot' => []]]);
$zip = new ZipArchive();
$zip->open($file);
$valid = true;
$all = '';
for ($i = 0; $i < $zip->numFiles; $i++) {
    $xml = (string) $zip->getFromIndex($i);
    $all .= $xml;
    $valid = $valid && @simplexml_load_string($xml) !== false;
}
$zip->close();
unlink($file);
$cases += [
    'xlsx: gültiges XML' => $valid,
    'xlsx: keine Formeln, kein Autofilter' => !preg_match('/<f[ >\/]|<autoFilter/', $all),
    'xlsx: „=1+1“ ist Text, Steuerzeichen entfernt' => str_contains($all, 'preserve">=1+1</t>') && str_contains($all, 'preserve">Ort&lt;&amp;&gt;</t>'),
    'xlsx: drei Blätter, Summe über der Kopfzeile' => substr_count($all, '<pane ySplit="2"') === 3,
    'xlsx: Summenbeschriftung in Datumsspalte bleibt Text' => str_contains($all, '>Summe (2 Berichte)</t>') && Analysis::text('Summe', 'date') === 'Summe',
    'xlsx: ungültiges Datum bleibt Text' => str_contains($all, '>2026-13-45</t>'),
    'xlsx: Dauer als Text und Zahl' => str_contains($all, '>3:00</t>') && str_contains($all, '<v>3</v>'),
];

$groups = [['label' => 'BMA', 'keywords' => 'Brandmelde, BMA'], ['label' => 'Brand', 'keywords' => 'Brand'], ['label' => 'THL', 'keywords' => ' ,'], ['label' => 'Übung', 'keywords' => 'ÜBUNG']];
$grp = static fn (string $s) => Analysis::subjectGroup($s, $groups);
$subjects = array_map(static fn ($r, $s) => ['subject' => $s] + $r, $reports, ['Weihnachtsfeier', 'Funkübung mit Leitung', 'Funkübung', 'Brand 4 im Gebäude', 'Brand (Entwurf)']);
$over = Analysis::run('overview', Analysis::context($subjects, ['groups' => $groups] + $setup, ['year' => 'custom', 'from' => '', 'to' => '']))['tables'][0];
$cases += [
    'Schlagwort: erster Treffer von oben zählt' => $grp('Brandmeldealarm') === 'BMA' && $grp('Brand 4 im Gebäude') === 'Brand',
    'Schlagwort: Startwerte trennen BMA von Brand' => Analysis::subjectGroup('Brandmeldeanlage Gewerbebetrieb', \Euedok\Defaults::subjectGroups()) === 'BMA' && Analysis::subjectGroup('Kellerbrand', \Euedok\Defaults::subjectGroups()) === 'Brand',
    'Schlagwort: Startwerte – spezielle Gruppen vor Brand und THL' => array_map(static fn ($s) => Analysis::subjectGroup($s, \Euedok\Defaults::subjectGroups()), ['Brandsicherheitswache Theater', 'THL Verkehrssicherung', 'ABC 2 Gefahrstoff', 'THL 1']) === ['Sicherheitswache', 'Verkehrssicherung', 'ABC', 'THL'],
    'Schlagwort: Groß-/Kleinschreibung und Wortteile' => $grp('Funkübung mit Leitung') === 'Übung',
    'Schlagwort: ohne Suchwort gilt der Gruppenname' => $grp('THL 1 klein') === 'THL',
    'Schlagwort: ohne Treffer und leer = Sonstiges' => $grp('Weihnachtsfeier') === 'Sonstiges' && $grp('') === 'Sonstiges',
    'Nach Schlagwort: Reihenfolge der Einstellungen, Sonstiges zuletzt, Summe über alle' => array_map(static fn ($r) => [$r['c'][0], $r['c'][1]], $over['rows']) === [['Brand', 1], ['Übung', 2], ['Sonstiges', 1]]
        && $over['foot'][0][1] === 4 && array_sum(array_map(static fn ($r) => $r['c'][3], $over['rows'])) === $over['foot'][0][3],
];

$failed = 0;
foreach ($cases as $name => $ok) {
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FEHLER', ' ', $name, "\n";
}
exit($failed ? 1 : 0);
