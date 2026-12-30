<?php
/*
 * Selbstcheck „Am Gerätehaus verblieben“: Zeitberechnung, Reports::applyInput/validate, Einstellung, PDF, Bestätigung.
 * Arbeitet in einem temporären Datenordner – data/ wird nicht angefasst.
 *   php tools/selftest-at-station.php
 */
define('EUEDOK_ROOT', dirname(__DIR__));
define('EUEDOK_DATA', sys_get_temp_dir() . '/euedok-selftest-station-' . bin2hex(random_bytes(4)));
define('EUEDOK_VERSION', 'selftest');
require EUEDOK_ROOT . '/vendor/autoload.php';
require EUEDOK_ROOT . '/app/helpers.php';
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Berlin');

use Euedok\Confirmations;
use Euedok\Defaults;
use Euedok\Pdf;
use Euedok\Reports;
use Euedok\Settings;
use Euedok\SettingsPage;

register_shutdown_function(static function (): void {
    if (!is_dir(EUEDOK_DATA)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(EUEDOK_DATA, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir(EUEDOK_DATA);
});

$cache = new ReflectionProperty(Settings::class, 'cache');
$cache->setAccessible(true);
$setup = static function (bool $on) use ($cache): void {
    $unit = Defaults::unit();
    $unit['modules']['at_station'] = $on;
    $fields = Defaults::customFields();
    $fields['person'] = [['id' => 'scba', 'label' => 'Atemschutz', 'type' => 'number', 'unit' => 'min', 'required' => true, 'active' => true]];
    $cache->setValue(null, ['unit' => $unit, 'master-data' => Defaults::masterData(), 'custom-fields' => $fields, 'divera' => Defaults::divera()]);
};
$p = static fn (string $id, array $x = []) => ['id' => $id, 'name' => ucfirst($id) . ', Test', 'fields' => ['scba' => 20]] + $x;
$S = '2026-01-01T10:00';
$E = '2026-01-01T11:00';
$apply = static fn (array $people, array $in = [], string $type = 'incident', array $stored = []) => Reports::applyInput(
    ['type' => ['id' => $type, 'label' => 'Einsatz'], 'personnel' => $stored],
    $in + ['start' => $S, 'end' => $E, 'personnel' => $people]
);
$to = static fn (?string $s, ?string $e, int $m = 10) => Reports::stationTime(['at_station' => $m, 'to' => 'alt', 'from' => 'alt'], $s, $e)['to'] ?? null;

$setup(true);
$one = $apply([$p('a', ['at_station' => 10]), $p('b')], ['lead' => 'a']);
$cases = [
    'Beginn + Minuten' => $to($S, $E) === '2026-01-01T10:10',
    'ohne Ende' => $to($S, null) === '2026-01-01T10:10',
    'höchstens bis Ende' => $to($S, '2026-01-01T10:05') === '2026-01-01T10:05',
    'über Mitternacht' => $to('2026-01-01T23:55', '2026-01-02T01:00') === '2026-01-02T00:05',
    'Zeitumstellung: Ende nie vor Beginn' => $to('2026-10-25T02:55', '2026-10-25T04:00') === '2026-10-25T03:05' && $to('2026-03-29T01:55', '2026-03-29T04:00') === '2026-03-29T03:05',
    'ohne Beginn bzw. Ende nicht nach Beginn: keine Zeit' => $to(null, $E) === null && $to($S, $S) === null,
    'gespeichert mit Zeit, ohne Personenfelder' => $one['personnel'][0]['at_station'] === 10 && $one['personnel'][0]['to'] === '2026-01-01T10:10'
        && !isset($one['personnel'][0]['from']) && $one['personnel'][0]['fields'] === ['scba' => null],
    'andere Person unverändert' => !isset($one['personnel'][1]['at_station']) && !isset($one['personnel'][1]['to']) && $one['personnel'][1]['fields'] === ['scba' => 20],
    'nicht Einheitsführer' => $one['lead'] === null && $apply([$p('a', ['at_station' => 10]), $p('b')], ['lead' => 'b'])['lead'] === 'b',
    '0 = eigene Zeit bleibt' => ($x = $apply([$p('a', ['at_station' => 0, 'from' => '2026-01-01T10:20'])])['personnel'][0])['from'] === '2026-01-01T10:20' && $x['at_station'] === 0 && !isset($x['to']),
    'Grenzen und Unsinn' => $apply([$p('a', ['at_station' => 9999])])['personnel'][0]['at_station'] === Reports::STATION_MAX
        && $apply([$p('a', ['at_station' => -5])])['personnel'][0]['at_station'] === 0
        && !isset($apply([$p('a', ['at_station' => 'x'])])['personnel'][0]['at_station']),
    'Übung: nicht erfassbar' => !isset($apply([$p('a', ['at_station' => 10])], [], 'exercise')['personnel'][0]['at_station']),
    'Pflichtfeld entfällt nur für Markierte' => !isset(Reports::validate($one)['pf_scba'])
        && isset(Reports::validate($apply([$p('a', ['at_station' => 10]), ['fields' => []] + $p('b')]))['pf_scba']),
    'mindestens eine ausgerückte Person' => (Reports::validate($apply([$p('a', ['at_station' => 10])]))['personnel'] ?? '') === 'mindestens eine ausgerückte Person'
        && (Reports::validate($apply([]))['personnel'] ?? '') === 'mindestens eine Person' && !isset(Reports::validate($one)['personnel']),
    'keine Zeit-Beanstandung' => !isset(Reports::validate($one)['ptime']),
];
$html = preg_replace('/\s+/', ' ', strip_tags(Pdf::reportHtml(['report_number' => 'E-TEST', 'status' => 'closed', 'history' => [], 'equipment' => []] + $one)));
$cases['PDF: Zeit ohne Text-Kennzeichnung, zählt als eingesetzt'] = str_contains($html, '10:00–10:10') && !str_contains($html, 'Gerätehaus') && str_contains($html, 'Eingesetztes Personal (2)');
$mixed = ['vehicles' => [['id' => 'v', 'label' => 'LF', 'fields' => [], 'to' => '2026-01-01T10:30']]] + $apply([$p('a', ['at_station' => 10]), $p('b', ['from' => '2026-01-01T10:20']), $p('c')]);
preg_match_all('/svg\+xml;base64,([^"]+)"/', Pdf::reportHtml(['report_number' => 'E-TEST', 'status' => 'closed', 'history' => [], 'equipment' => []] + $mixed), $m);
$cases['PDF: Haus bei Markierten, Uhr bei anderer Zeit (auch Fahrzeug), sonst nichts'] = array_map(static fn ($x) => str_contains(base64_decode($x), '<circle') ? 'Uhr' : 'Haus', $m[1]) === ['Haus', 'Uhr', 'Uhr'];
$c = Confirmations::people(['report_number' => 'E-TEST'] + $one)['a'];
$cases['Bestätigung nutzt die gewertete Zeit'] = $c['from'] === $S && $c['to'] === '2026-01-01T10:10';

// Divera-Übernahme mit neuem Beginn/Ende rechnet markierte Personen neu
$actor = ['by' => 'test', 'by_name' => 'Test'];
$n = Reports::create('incident', $actor)['report_number'];
$path = (new ReflectionMethod(Reports::class, 'jsonPath'))->invoke(null, Reports::meta($n));
(new ReflectionMethod(Reports::class, 'persist'))->invoke(null, $path, Reports::applyInput(Reports::load($n), ['start' => $S, 'end' => $E, 'personnel' => [
    $p('a', ['at_station' => 10]), $p('b', ['at_station' => 0, 'to' => '2026-01-01T10:30']),
]]));
Reports::applyDivera($n, ['start' => '2026-01-01T09:30', 'personnel' => [], 'vehicles' => [], 'divera' => ['type' => 'alarm', 'id' => 1]], $actor);
$cases['Divera-Übernahme: Pauschale neu gerechnet, eigene Zeit bleibt'] = array_column(Reports::load($n)['personnel'], 'to', 'id') === ['a' => '2026-01-01T09:40', 'b' => '2026-01-01T10:30'];

$setup(false);
$cases['Modul aus: nichts Neues, Gespeichertes bleibt'] = !isset($apply([$p('a', ['at_station' => 10])])['personnel'][0]['at_station'])
    && $apply([$p('a', ['at_station' => 10])], [], 'incident', $one['personnel'])['personnel'][0]['at_station'] === 10;

$save = static function (array $post): array {
    $_POST = $post;
    (new ReflectionMethod(SettingsPage::class, 'saveModules'))->invoke(null);
    $_POST = [];
    Settings::clearCache();
    return Settings::unit();
};
Settings::save('unit', Defaults::unit());
Settings::clearCache();
$cases['Startwerte: aus, 10 Minuten'] = Settings::unit()['modules']['at_station'] === false && Settings::unit()['station_minutes'] === 10;
$u = $save(['mod_at_station' => '1', 'station_minutes' => '7']);
$cases['Einstellung speichern'] = $u['modules']['at_station'] === true && $u['station_minutes'] === 7;
$cases['Einstellung: leer oder 0 behält, zu groß wird begrenzt'] = $save(['station_minutes' => ''])['station_minutes'] === 7
    && $save(['station_minutes' => '0'])['station_minutes'] === 7 && $save(['station_minutes' => '999'])['station_minutes'] === Reports::STATION_MAX;

$failed = array_keys(array_filter($cases, static fn ($ok) => !$ok));
echo $failed ? 'FEHLER: ' . implode(', ', $failed) . "\n" : 'OK (' . count($cases) . " Fälle)\n";
exit($failed ? 1 : 0);
