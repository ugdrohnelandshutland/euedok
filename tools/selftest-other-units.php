<?php
/*
 * Selbstcheck „Weitere Einheiten“: Reports::applyInput, Aussaat (Settings::merge), Speichern der Vorgaben, PDF (Maskierung, Nummerierung).
 * Arbeitet in einem temporären Datenordner – data/ wird nicht angefasst.
 *   php tools/selftest-other-units.php
 */
define('EUEDOK_ROOT', dirname(__DIR__));
define('EUEDOK_DATA', sys_get_temp_dir() . '/euedok-selftest-units-' . bin2hex(random_bytes(4)));
define('EUEDOK_VERSION', 'selftest');
require EUEDOK_ROOT . '/vendor/autoload.php';
require EUEDOK_ROOT . '/app/helpers.php';
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Berlin');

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
$setup = static function (bool $on, ?array $units = null) use ($cache): void {
    $unit = Defaults::unit();
    $unit['modules']['other_units'] = $on;
    $md = Defaults::masterData();
    if ($units !== null) {
        $md['other_units'] = $units;
    }
    $cache->setValue(null, ['unit' => $unit, 'master-data' => $md, 'custom-fields' => Defaults::customFields(), 'divera' => Defaults::divera()]);
};
$u = static fn (?string $id, $label = null) => ['id' => $id, 'label' => $label];
$apply = static fn (array $in, array $stored = []) => Reports::applyInput(['type' => ['id' => 'incident'], 'personnel' => []] + ($stored ? ['other_units' => $stored] : []), ['other_units' => $in])['other_units'];
$labels = static fn (array $l) => array_column($l, 'label');

$setup(true);
$cases = [
    'Reihenfolge: Vorauswahl wie Einstellungen, dann frei' => $apply([$u(null, 'Zoll'), $u('thw'), $u(null, 'Tierarzt'), $u('police')])
        === [$u('police', 'Polizei'), $u('thw', 'THW'), $u(null, 'Zoll'), $u(null, 'Tierarzt')],
    'Trimmen, Leerraum, leer, 80 Zeichen' => $labels($apply([$u(null, "  FF \n\t Musterdorf "), $u(null, '   '), $u(null, str_repeat('ä', 100))])) === ['FF Musterdorf', str_repeat('ä', 80)],
    'Dubletten ohne Groß/Klein' => $labels($apply([$u(null, 'Zoll'), $u(null, 'ZOLL'), $u(null, 'polizei'), $u('police')])) === ['Polizei', 'Zoll'],
    'freier Name einer vordefinierten Einheit wird diese' => $apply([$u(null, 'thw')]) === [$u('thw', 'THW')],
    'höchstens 50' => count($apply(array_map(static fn ($i) => $u(null, "E$i"), range(1, 60)))) === 50,
    'Unsinn ignoriert' => $apply(['x', 5, null, [], $u(null, ['a']), $u('nix'), $u('nix', ['a'])]) === [],
    'bei offener Maske gelöschte Einheit bleibt mit Namen' => $apply([$u('police', 'Polizei'), $u('weg', 'Bergwacht')]) === [$u('police', 'Polizei'), $u(null, 'Bergwacht')],
    'Label des Clients zählt bei Kennung nicht' => $apply([$u('police', 'Fake')]) === [$u('police', 'Polizei')],
    'leere Liste leert' => $apply([], [$u('police', 'Polizei')]) === [],
    'Schlüssel fehlt: bleibt' => Reports::applyInput(['type' => ['id' => 'incident'], 'personnel' => [], 'other_units' => [$u(null, 'Zoll')]], [])['other_units'] === [$u(null, 'Zoll')],
    'kein Array: bleibt' => Reports::applyInput(['type' => ['id' => 'incident'], 'personnel' => [], 'other_units' => [$u(null, 'Zoll')]], ['other_units' => 'x'])['other_units'] === [$u(null, 'Zoll')],
    'alter Bericht ohne Schlüssel' => !array_key_exists('other_units', Reports::applyInput(['type' => ['id' => 'incident'], 'personnel' => []], [])),
];

$setup(true, [['id' => 'police', 'label' => 'Polizeiinspektion']]);
$stored = [$u('police', 'Polizei'), $u('weg', 'Bergwacht')];
$cases['Umbenennen ändert alte Berichte nicht'] = $apply([$u('police'), $u(null, 'Polizeiinspektion')], $stored) === [$u('police', 'Polizei')];
$cases['gelöschte, gespeicherte Kennung bleibt'] = $apply([$u('weg'), $u('police')], $stored) === [$u('police', 'Polizei'), $u('weg', 'Bergwacht')];
$cases['Übung: nicht erfassbar, Gespeichertes bleibt'] = !array_key_exists('other_units', Reports::applyInput(['type' => ['id' => 'exercise'], 'personnel' => []], ['other_units' => [$u('police')]]))
    && Reports::applyInput(['type' => ['id' => 'exercise'], 'personnel' => [], 'other_units' => $stored], ['other_units' => []])['other_units'] === $stored;

$setup(false);
$cases['Modul aus: Gespeichertes unberührt'] = $apply([], [$u(null, 'Zoll')]) === [$u(null, 'Zoll')]
    && !array_key_exists('other_units', Reports::applyInput(['type' => ['id' => 'incident'], 'personnel' => []], ['other_units' => [$u('police')]]));

$merge = new ReflectionMethod(Settings::class, 'merge');
$merge->setAccessible(true);
$d = Defaults::masterData();
$cases['Aussaat nur bei fehlendem Schlüssel'] = array_column($merge->invoke(null, $d, ['personnel' => []])['other_units'], 'id') === ['police', 'rescue-service', 'thw']
    && $merge->invoke(null, $d, ['other_units' => []])['other_units'] === []
    && Defaults::unit()['modules']['other_units'] === false;

// Einstellungen speichern: löschen, Dubletten, Kennungen, übrige Stammdaten
$post = static function (array $rows): array {
    $_POST = ['other_units' => $rows];
    (new ReflectionMethod(SettingsPage::class, 'saveOtherUnits'))->invoke(null);
    $_POST = [];
    Settings::clearCache();
    return Settings::masterData();
};
$equipment = [['id' => 'pumpe', 'label' => 'Pumpe', 'active' => true]];
Settings::save('master-data', ['equipment' => $equipment] + Defaults::masterData());
$saved = $post([$u('police', 'Polizeiinspektion'), $u('rescue-service', ''), $u('', 'FF Süd'), $u('', 'ff süd'), $u('police', 'Zoll')]);
$cases['Einstellungen: leer = gelöscht, Umbenennen behält die Kennung, Dubletten weg'] = $saved['other_units'] === [$u('police', 'Polizeiinspektion'), $u('ff-sued', 'FF Süd'), $u('zoll', 'Zoll')];
$cases['Einstellungen: übrige Stammdaten unverändert'] = $saved['equipment'] === $equipment && $saved['text_blocks'] === Defaults::masterData()['text_blocks'];
$cases['Einstellungen: alles gelöscht bleibt leer'] = $post([])['other_units'] === [];
$setup(false);

$report = [
    'report_number' => 'E-TEST', 'type' => ['id' => 'incident', 'label' => 'Einsatz'], 'status' => 'closed', 'history' => [],
    'start' => '2026-01-01T10:00', 'end' => '2026-01-01T11:00', 'duration_min' => 60, 'location' => '', 'subject' => '',
    'narrative' => '', 'defects' => 'Schlauch', 'lead' => null, 'personnel' => [], 'equipment' => [],
];
$plain = static fn (array $r) => preg_replace('/\s+/', ' ', strip_tags(Pdf::reportHtml($r)));
$no = static fn (string $text, string $title) => preg_match('/(\d+)\W{0,8}' . preg_quote($title, '/') . '/u', $text, $m) ? (int) $m[1] : 0;
$without = $plain($report);
$withUnits = ['other_units' => [$u('police', 'Polizei'), $u(null, '<b>"X"&')]] + $report;
$with = $plain($withUnits); // Modul ist aus: Gespeichertes steht trotzdem im PDF
$html = Pdf::reportHtml($withUnits);
$cases['PDF ohne Einheiten ohne Abschnitt'] = !str_contains($without, 'Weitere Einheiten') && !str_contains($plain(['other_units' => []] + $report), 'Weitere Einheiten');
$cases['PDF mit Einheiten, maskiert und alphabetisch'] = preg_match('/☒ &lt;b&gt;&quot;X&quot;&amp;[^<]*<\/td><td[^>]*>☒ Polizei<\/td>/u', $html) === 1 && !str_contains($html, '<b>"X"');
$cases['PDF Nummerierung'] = $no($with, 'Weitere Einheiten') === $no($with, 'Bericht / getroffene') + 1
    && $no($with, 'Defekte / Vorfälle') === $no($with, 'Weitere Einheiten') + 1
    && $no($without, 'Defekte / Vorfälle') === $no($without, 'Bericht / getroffene') + 1;

$failed = array_keys(array_filter($cases, static fn ($ok) => !$ok));
echo $failed ? 'FEHLER: ' . implode(', ', $failed) . "\n" : 'OK (' . count($cases) . " Fälle)\n";
exit($failed ? 1 : 0);
