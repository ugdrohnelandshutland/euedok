<?php
/*
 * Selbstcheck Zusatzprotokolle: PdfForm und Supplements mit selbst erzeugtem Formular-PDF.
 * Arbeitet in einem temporären Datenordner – data/ wird nicht angefasst.
 *   php tools/selftest-supplements.php
 */
define('EUEDOK_ROOT', dirname(__DIR__));
define('EUEDOK_DATA', sys_get_temp_dir() . '/euedok-selftest-supp-' . bin2hex(random_bytes(4)));
define('EUEDOK_VERSION', 'selftest');
require EUEDOK_ROOT . '/vendor/autoload.php';
require EUEDOK_ROOT . '/app/helpers.php';
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Berlin');

use Euedok\Auth;
use Euedok\Pdf;
use Euedok\PdfForm;
use Euedok\PdfFormException;
use Euedok\Reports;
use Euedok\Settings;
use Euedok\Storage;
use Euedok\Supplements;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfType;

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

/** Kleines PDF aus Objekten (klassische Querverweistabelle). */
function make_pdf(array $objects, string $trailerExtra = ''): string
{
    $pdf = "%PDF-1.6\n";
    $xref = '';
    foreach ($objects as $n => $body) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= "$n 0 obj\n$body\nendobj\n";
    }
    $pos = strlen($pdf);
    $size = count($objects) + 1;
    return $pdf . "xref\n0 $size\n0000000000 65535 f \n" . $xref . "trailer\n<</Size $size/Root 1 0 R$trailerExtra>>\nstartxref\n$pos\n%%EOF\n";
}

function form_pdf(string $acro = '', string $nameDa = '/Helv 12 Tf 0 g', string $trailer = '', string $catalog = '', string $extraField = '', bool $annot14 = false): string
{
    $stream = static fn (string $c) => '<</Type/XObject/Subtype/Form/BBox[0 0 12 12]/Length ' . strlen($c) . ">>\nstream\n$c\nendstream";
    return make_pdf([
        1 => '<</Type/Catalog/Pages 2 0 R/AcroForm<</Fields[4 0 R 5 0 R 6 0 R 9 0 R ' . ($extraField !== '' ? '14 0 R' : '') . ']/DR<</Font<</Helv 3 0 R>>>>' . $acro . '>>' . $catalog . '>>',
        2 => '<</Type/Pages/Kids[13 0 R]/Count 1/MediaBox[0 0 595 842]>>',
        3 => '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
        4 => '<</Type/Annot/Subtype/Widget/FT/Tx/T(Ort)/DA(' . $nameDa . ')/Rect[100 700 400 720]/MK<</BG[1 1 0]/BC[0 0 1]>>>>',
        5 => '<</Type/Annot/Subtype/Widget/FT/Tx/Ff 4096/T(Text)/DA(/Helv 0 Tf 0 g)/Rect[100 550 400 680]>>',
        6 => '<</Type/Annot/Subtype/Widget/FT/Btn/T(Haken)/Rect[100 450 112 462]/AS/Off/AP<</N<</Jawohl 7 0 R/Off 8 0 R>>>>>>',
        7 => $stream('0 0 12 12 re f'),
        8 => $stream(''),
        9 => '<</FT/Btn/Ff 32768/T(Wahl)/Kids[10 0 R 11 0 R]>>',
        10 => '<</Type/Annot/Subtype/Widget/Parent 9 0 R/Rect[200 500 212 512]/AS/Off/AP<</N<</A 7 0 R/Off 8 0 R>>>>>>',
        11 => '<</Type/Annot/Subtype/Widget/Parent 9 0 R/Rect[300 500 312 512]/AS/Off/AP<</N<</B 7 0 R/Off 8 0 R>>>>>>',
        12 => '<</Producer(Selbsttest)>>',
        13 => '<</Type/Page/Parent 2 0 R/Annots[4 0 R 5 0 R 6 0 R 10 0 R 11 0 R' . ($annot14 ? ' 14 0 R' : '') . ']>>',
    ] + ($extraField !== '' ? [14 => $extraField] : []), $trailer);
}

/** Wert eines Eintrags im fertigen PDF, unabhängig von PdfForm gelesen. */
function value(string $pdf, int $obj, string $key): string
{
    $p = new PdfParser(StreamReader::createByString($pdf));
    $v = $p->getIndirectObject($obj)->value->value[$key] ?? null;
    $v = $v === null ? null : PdfType::resolve($v, $p);
    if ($v instanceof \setasign\Fpdi\PdfParser\Type\PdfHexString) {
        return mb_convert_encoding(substr((string) hex2bin($v->value), 2), 'UTF-8', 'UTF-16BE');
    }
    return $v === null ? '' : (string) $v->value;
}

function rejects(callable $fn, string $needle): bool
{
    try {
        $fn();
    } catch (PdfFormException $e) {
        return str_contains($e->getMessage(), $needle);
    }
    return false;
}

$cases = [];
$pdf = form_pdf();
$info = PdfForm::read($pdf);
$byName = [];
foreach ($info['elements'] as $e) {
    $byName[$e['name']][] = $e;
}
$cases['Felder erkannt (2 Text, 3 Kästchen)'] = count($info['elements']) === 5;
$cases['Ein-Zustand aus /AP gelesen'] = value(PdfForm::fill($pdf, [6 => true]), 6, 'AS') === 'Jawohl';

$text = "Äußere Straße „5“ – 10 €";
$out = PdfForm::fill($pdf, [4 => $text, 5 => "Zeile eins\nZeile zwei", 6 => true, 10 => false, 11 => true]);
$cases['Original byteweise enthalten'] = str_starts_with($out, $pdf) && strlen($out) > strlen($pdf);
$cases['Umlaute und Sonderzeichen nach erneutem Lesen'] = value($out, 4, 'V') === $text && value($out, 5, 'V') === "Zeile eins\nZeile zwei";
$cases['Darstellung in Windows-1252'] = str_contains($out, mb_convert_encoding('Äußere Straße', 'Windows-1252', 'UTF-8'));
$cases['Hintergrund und Rahmen mitgezeichnet'] = str_contains($out, "1 1 0 rg 0 0 300 20 re f") && str_contains($out, '0 0 1 RG');
$cases['Optionsfeld: Wert am Elternfeld, nur ein Kästchen an'] = value($out, 9, 'V') === 'B' && value($out, 10, 'AS') === 'Off' && value($out, 11, 'AS') === 'B';
$cases['Ausgefüllt = schreibgeschützt'] = value($out, 4, 'Ff') === '1' && value($out, 6, 'Ff') === '1';
$cases['Ergebnis erneut lesbar, nun ausgefüllt'] = count(array_filter(PdfForm::read($out)['elements'], static fn ($e) => $e['prefilled'])) === 4;
$cases['ohne Info und ID im Trailer möglich'] = !str_contains(substr($out, strlen($pdf)), '/Info');
$cases['nichts auszufüllen: unverändert'] = PdfForm::fill($pdf, [4 => '']) === $pdf;

$cases['Ablehnung: kein PDF'] = rejects(static fn () => PdfForm::read('Hallo'), 'kein PDF');
$cases['Ablehnung: verschlüsselt'] = rejects(static fn () => PdfForm::read(form_pdf(trailer: '/Encrypt 12 0 R')), 'Verschlüsselt');
$cases['Ablehnung: XFA'] = rejects(static fn () => PdfForm::read(form_pdf(acro: '/XFA 12 0 R')), 'XFA');
$cases['Ablehnung: signiert'] = rejects(static fn () => PdfForm::read(form_pdf(extraField: '<</FT/Sig/T(S)/V 12 0 R>>')), 'signiert');
$cases['Ablehnung: komprimierte Querverweise'] = rejects(static fn () => PdfForm::read(form_pdf(trailer: '/XRefStm 9')), 'komprimierte');
$cases['fremdes Zeichen: klare Meldung am Feld'] = rejects(static fn () => PdfForm::fill($pdf, [4 => 'Ω']), '„Ω“');
$cases['Akzentbuchstabe wird umgesetzt, nie „?“'] = !str_contains(PdfForm::fill($pdf, [4 => 'Dvořák']), '(Dvo?');
$cases['zu langer Text: Meldung statt Abschneiden'] = rejects(static fn () => PdfForm::fill($pdf, [4 => str_repeat('Wort ', 60)]), 'zu lang');

/* Zeichenbegrenzung, ein Zeichen je Kasten, Auswahllisten */
$one = static fn (string $dict) => form_pdf(extraField: '<</Type/Annot/Subtype/Widget/T(Neu)/DA(/Helv 10 Tf 0 g)/Rect[100 300 260 320]' . $dict . '>>', annot14: true);
$el = static fn (string $pdf) => array_values(array_filter(PdfForm::read($pdf)['elements'], static fn ($e) => $e['id'] === 14))[0] ?? null;
$short = $one('/FT/Tx/MaxLen 4');
$cases['Begrenzung: passt genau, sonst Meldung'] = value(PdfForm::fill($short, [14 => 'ABCÄ']), 14, 'V') === 'ABCÄ' && rejects(static fn () => PdfForm::fill($short, [14 => 'ABCDE']), 'höchstens 4 Zeichen, es sind 5');
$cases['Begrenzung: Uhrzeit ohne Doppelpunkt'] = value(PdfForm::fill($short, [14 => '22:40']), 14, 'V') === '2240';
$comb = $one('/FT/Tx/MaxLen 8/Ff 16777216');
$cases['Kästchen: erkannt, Datum ohne Punkte'] = $el($comb)['comb'] && $el($comb)['max'] === 8 && value(PdfForm::fill($comb, [14 => '20.12.2026']), 14, 'V') === '20122026';
$cases['Kästchen: Zeichen einzeln gesetzt'] = preg_match_all('/ Tm \([A-Z]\) Tj/', PdfForm::fill($comb, [14 => 'ABC'])) === 3;
$cases['Begrenzung ohne Kästchen: Datum mit kurzem Jahr'] = value(PdfForm::fill($one('/FT/Tx/MaxLen 8'), [14 => '20.12.2026']), 14, 'V') === '20.12.26';
$drop = $one('/FT/Ch/Ff 131072/V(0)/Opt[[(0)(Bitte w\344hlen)][(a)(Alpha)][(b)(Bravo)]]');
$out = PdfForm::fill($drop, [14 => 'Bravo']);
$cases['Dropdown: Werte gelesen, Vorgabe gilt nicht als ausgefüllt'] = $el($drop)['type'] === 'list' && $el($drop)['values'] === ['Bitte wählen', 'Alpha', 'Bravo'] && !$el($drop)['prefilled'];
$cases['Dropdown: gespeicherter Wert und sichtbarer Text'] = value($out, 14, 'V') === 'b' && str_contains($out, '(Bravo) Tj');
$cases['Dropdown: Fremdes abgewiesen'] = rejects(static fn () => PdfForm::fill($drop, [14 => 'Zulu']), 'nicht in der Auswahlliste');
$cases['Dropdown mit freier Eingabe ist ein Textfeld'] = $el($one('/FT/Ch/Ff 393216/Opt[(A)]'))['type'] === 'text';
$out = PdfForm::fill($one('/FT/Ch/Opt[(Eins)(Zwei)(Drei)]'), [14 => 'Drei']);
$cases['Listenfeld: Wert gesetzt, Gewähltes sichtbar'] = value($out, 14, 'V') === 'Drei' && str_contains($out, '(Drei) Tj') && str_contains($out, '0.6 0.757 0.855 rg');
$lf = Supplements::suggestFields([$el($drop)]);
$lt = ['fields' => [['source' => 'type'] + $lf[0]]];
$cases['Dropdown als Auswahl vorgeschlagen'] = $lf[0]['art'] === 'choice' && $lf[0]['el'] === 14 && $lf[0]['source'] === 'fill';
$cases['Dropdown: nur Werte der Liste'] = Supplements::values($lt, ['f14' => 'Alpha']) === ['f14' => 'Alpha'] && Supplements::values($lt, ['f14' => 'x']) === ['f14' => ''];
$cases['Dropdown: PDF-Tausch übernimmt neue Werte'] = Supplements::remapFields([$el($drop)], $lf, [['values' => ['Neu']] + $el($drop)])[0]['values'] === ['Neu'];

$cases['Recht: Admin und Zugang mit Recht ja'] = Auth::mayUseSupplements(['can_manage_settings' => true]) && Auth::mayUseSupplements(['can_use_supplements' => true]);
$cases['Recht: ohne Recht und nicht angemeldet nein'] = !Auth::mayUseSupplements(['can_view_analysis' => true]) && !Auth::mayUseSupplements(null);

/* Zuordnung, Werte, Pflicht */
$fields = Supplements::suggestFields($info['elements']);
$choice = array_values(array_filter($fields, static fn ($f) => $f['art'] === 'choice'));
$cases['Optionsfeld als eine Auswahl, Einzelkästchen für sich'] = count($fields) === 4 && count($choice) === 2 && count($choice[0]['options']) === 2 && count($choice[1]['options']) === 1;
$row = $info['elements'];
$check = array_values(array_filter($row, static fn ($e) => $e['type'] === 'check'));
$cases['Kästchen einer Zeile als eine Auswahl'] = count(Supplements::suggestFields(array_map(static fn ($e) => ['radio' => null] + $e, $check))) === 2;
foreach ($fields as &$f) {
    $f['required'] = true;
    $f['source'] = ($f['el'] ?? 0) === 4 ? 'location' : $f['source'];
}
unset($f);
$tpl = ['id' => 'zaaaa', 'label' => 'Test Protokoll', 'available' => 'incident', 'file' => 'templates/t.pdf', 'pages' => $info['pages'], 'elements' => $info['elements'], 'fields' => $fields];
Storage::writeRaw('templates/t.pdf', $pdf);
$report = ['report_number' => 'E-2026-900', 'type' => ['id' => 'incident', 'label' => 'Einsatz'], 'status' => 'closed', 'start' => '2026-03-01T14:07', 'end' => '2026-03-01T15:20', 'location' => 'Ort A', 'subject' => 'x', 'narrative' => '', 'personnel' => [], 'vehicles' => [], 'history' => []];
$init = Supplements::initial($tpl, $report);
$cases['Vorbelegung aus dem Bericht'] = in_array('Ort A', $init, true);
$addr = [
    'Bismarckplatz 14, 84034 Landshut' => ['84034 Landshut', 'Bismarckplatz 14'],
    'Bismarckplatz 14 84034 Landshut' => ['84034 Landshut', 'Bismarckplatz 14'],
    '84034 Landshut, Hauptstr. 5a, Deutschland' => ['84034 Landshut', 'Hauptstr. 5a'],
    'Musterstadt, Hauptstraße 5-7' => ['Musterstadt', 'Hauptstraße 5-7'],
    'Musterstadt, Ortsteil Mühlau, Lindenweg' => ['Musterstadt, Ortsteil Mühlau', 'Lindenweg'],
    'Musterstadt, Badesee' => ['Musterstadt, Badesee', ''],
    'Musterstadt, Ortsdurchfahrt B 299' => ['Musterstadt, Ortsdurchfahrt B 299', ''],
    'Musterstadt, Sportplatz' => ['Musterstadt, Sportplatz', ''],
    'Hauptstraße 5, Lindenweg 3, 84034 Landshut' => ['Hauptstraße 5, Lindenweg 3, 84034 Landshut', ''],
    '84034 Landshut' => ['84034 Landshut', ''],
    '' => ['', ''],
];
foreach ($addr as $text => $want) {
    $cases['Adresse: ' . ($text ?: '(leer)')] = Supplements::splitAddress((string) $text) === $want;
}
$timeOf = static function (array $vehicles, string $source) use ($report): string {
    $f = ['key' => 't', 'label' => 'T', 'art' => 'time', 'source' => $source];
    return Supplements::initial(['fields' => [$f]], ['vehicles' => $vehicles] + $report)['t'];
};
$d = '2026-03-01T';
$v1 = ['status_times' => ['departed' => $d . '14:10', 'arrived' => $d . '14:20', 'clear' => $d . '15:00']];
$v2 = ['status_times' => ['departed' => $d . '14:09', 'arrived' => $d . '14:25', 'clear' => $d . '15:05']];
$cases['Zeiten: früheste Ankunft, letztes einsatzklar'] = [$timeOf([$v1, $v2], 'vehicle'), $timeOf([$v1, $v2], 'arrived'), $timeOf([$v1, $v2], 'clear')] === ['14:09', '14:20', '15:05'];
$cases['Zeiten: Handzeit hat Vorrang'] = $timeOf([['from' => $d . '14:12'] + $v1], 'vehicle') === '14:12';
$cases['Zeiten: ein einsatzklar fehlt → offen'] = $timeOf([$v1, ['status_times' => ['arrived' => $d . '14:25']]], 'clear') === '';
$cases['Zeiten: letztes Einrücken'] = $timeOf([['to' => $d . '15:10'] + $v1, ['to' => $d . '15:15'] + $v2, ['label' => 'X']], 'returned') === '15:15';
$cases['Zeiten: ein Einrücken fehlt → offen'] = $timeOf([['to' => $d . '15:10'] + $v1, $v2], 'returned') === '';
$cases['Zeiten: ohne Divera leer'] = $timeOf([['label' => 'X']], 'vehicle') . $timeOf([], 'arrived') . $timeOf([['label' => 'X']], 'clear') === '';
$cases['Zeiten: außerhalb des Berichts nicht verwendet'] = $timeOf([['status_times' => ['arrived' => $d . '16:00']]], 'arrived') === '';
Settings::save('unit', ['name' => 'FF Test'] + Settings::unit());
Settings::save('custom-fields', ['report' => [
    ['id' => 'km', 'label' => 'Strecke', 'type' => 'number', 'unit' => 'km', 'active' => true],
    ['id' => 'tag', 'label' => 'Tag', 'type' => 'date', 'active' => true],
    ['id' => 'alt', 'label' => 'Alt', 'type' => 'text', 'active' => false],
]] + Settings::customFields());
$full = [
    'personnel' => [['id' => 'b', 'name' => 'Muster, Max'], ['id' => 'a', 'name' => 'Bauer, Eva']],
    'vehicles' => [['id' => 'v', 'label' => 'LF 10']], 'equipment' => [['id' => 'y', 'label' => 'Säge'], ['id' => 'x', 'label' => 'Leiter']],
    'duration_min' => 73, 'alert_source' => ['id' => null, 'label' => 'Leitstelle'],
    'custom_fields' => ['km' => 12.5, 'tag' => '2026-02-28', 'alt' => 'früher'],
] + $report;
$val = static fn (string $source, string $art = 'text', ?array $r = null) => Supplements::initial(['fields' => [['key' => 't', 'label' => 'T', 'art' => $art, 'source' => $source]]], $r ?? $full)['t'];
$cases['Personal alphabetisch, ein- und mehrzeilig'] = $val('people') === 'Bauer, Eva; Muster, Max' && $val('people', 'multi') === "Bauer, Eva\nMuster, Max" && $val('people_count') === '2';
$cases['Fahrzeuge, Geräte, Art, Alarmierung, Feuerwehr'] = [$val('vehicles'), $val('equipment'), $val('type'), $val('alert'), $val('unit')] === ['LF 10', 'Leiter; Säge', 'Einsatz', 'Leitstelle', 'FF Test'];
$cases['Einsatzdauer als Text und Uhrzeit'] = $val('duration') === '1:13 h' && $val('duration', 'time') === '01:13';
$cases['Heutiges Datum'] = $val('today') === date('d.m.Y') && $val('today', 'date') === date('Y-m-d');
$cases['Zusatzfelder mit Einheit und Datum'] = [$val('cf:km'), $val('cf:tag'), $val('cf:tag', 'date'), $val('cf:alt')] === ['12,5 km', '28.02.2026', '2026-02-28', 'früher'];
$cases['fehlende Angaben bleiben leer'] = implode('', array_map(static fn ($s) => $val($s, 'text', $report), ['people', 'people_count', 'vehicles', 'equipment', 'duration', 'alert', 'filler', 'cf:km', 'cf:weg'])) === '';
$cases['abgeschaltetes Zusatzfeld nur bei bestehender Zuordnung'] = isset(Supplements::sources()['cf:km']) && !isset(Supplements::sources()['cf:alt']) && isset(Supplements::sources('cf:alt')['cf:alt']) && !isset(Supplements::sources('cf:x')['cf:x']);
$cases['lange Maßnahmen ungekürzt'] = mb_strlen($val('narrative', 'multi', ['narrative' => str_repeat('x', 20000)] + $report)) === 20000;
$save = static function (int $sent, array $extra = []): array {
    $many = array_map(static fn ($i) => ['key' => 'f' . $i, 'el' => $i, 'label' => 'F' . $i, 'art' => 'text', 'source' => 'date', 'required' => false, 'fixed' => ''], range(1, 5));
    $_POST = ['fields' => [...array_map(static fn ($f) => ['key' => $f['key'], 'text' => 'Neu', 'art' => 'text', 'source' => 'fill', 'fixed' => ''], array_slice($many, 0, $sent)), ...$extra]];
    $r = (new ReflectionMethod(\Euedok\SettingsPage::class, 'supplementFields'))->invoke(null, ['fields' => $many, 'elements' => array_map(static fn ($i) => ['id' => $i], range(1, 5)), 'pages' => [[1, 1]]]);
    $_POST = [];
    return [implode(',', array_column($r[0], 'label')), implode(',', array_column($r[0], 'source')), $r[1]];
};
$cases['Zuordnung: vollständig gesendet'] = $save(5) === ['Neu,Neu,Neu,Neu,Neu', 'fill,fill,fill,fill,fill', 0];
$cases['Zuordnung: abgeschnittenes Formular behält den Rest'] = $save(3, [['key' => 'f4', 'text' => 'Neu']]) === ['Neu,Neu,Neu,F4,F5', 'fill,fill,fill,date,date', 2];
$cases['Vorlage nur für freigegebene Berichtsart'] = Supplements::allows($tpl, 'incident') && !Supplements::allows($tpl, 'exercise');
$cases['Pflichtfelder fehlen'] = count(Supplements::missing($tpl, Supplements::values($tpl, []))) === 4;
$in = ['f4' => 'Ort B', 'f5' => 'Text', $choice[0]['key'] => 'Möglichkeit 2', $choice[1]['key'] => 'Ja'];
$values = Supplements::values($tpl, $in);
$cases['Pflichtfelder vollständig'] = Supplements::missing($tpl, $values) === [];
$cases['erfundene Auswahl wird verworfen'] = Supplements::values($tpl, [$choice[0]['key'] => 'x'])[$choice[0]['key']] === '';
$cases['PDF aus Werten'] = value(Supplements::render($tpl, $values), 4, 'V') === 'Ort B';
$cases['PDF-Tausch übernimmt Zuordnung'] = Supplements::remapFields($info['elements'], $fields, $info['elements']) === $fields;

/* Fassungen und Dateizugriff */
$meta = ['file' => '2026/Einsatzbericht_E-2026-900'];
Storage::write('reports/' . $meta['file'] . '.json', $report);
$actor = ['by' => 'u1', 'by_name' => 'Test'];
$a = Supplements::store('E-2026-900', $meta, $tpl, $values, 'eins', $actor);
$b = Supplements::store('E-2026-900', $meta, $tpl, $values, 'zwei', $actor);
$cases['Fassungen 1 und 2, nichts überschrieben'] = $a['version'] === 1 && $b['version'] === 2 && $a['file'] !== $b['file'] && file_get_contents(Supplements::filePath($meta, $a['file'])) === 'eins';
$cases['neueste Fassung'] = Supplements::latest($meta, 'zaaaa')['file'] === $b['file'];
$dir = 'reports/' . $meta['file'] . '_supplements/';
Storage::writeRaw($dir . 'fremd.pdf', 'x');
$cases['Zugriff nur über das Protokoll'] = Supplements::filePath($meta, 'fremd.pdf') === null && Supplements::filePath($meta, '../' . $a['file']) === null && Supplements::filePath($meta, 'log.json') === null;
$zip = glob(Storage::path('reports/*/*.{json,pdf}'), GLOB_BRACE);
$cases['ZIP-Muster trifft den Ordner nicht'] = count($zip) === 1 && !str_contains($zip[0], '_supplements');
$cases['rebuildIndex liest nur den Bericht'] = Reports::rebuildIndex() === 1;
$cases['Bericht unverändert'] = Storage::read('reports/' . $meta['file'] . '.json') === $report;

/* Versand (Transport „Datei“, nur im temporären Ordner) */
Settings::save('mail', ['enabled' => true, 'transport' => 'file', 'from_address' => 'test@example.org'] + Settings::mail());
[$to, $subject, $err] = Supplements::checkMail('a@example.org', "Betreff\r\nBcc: b@example.org");
$cases['Betreff ohne Zeilenumbruch'] = $err === null && !preg_match('/[\r\n]/', $subject);
$cases['ungültige Adresse abgewiesen'] = Supplements::checkMail("a@example.org\r\nBcc: x", 'B')[2] !== null;
$res = Supplements::send('E-2026-900', $meta, $b['file'], $to, $subject, $actor);
$cases['Versand vermerkt'] = $res['success'] && count(Supplements::entry($meta, $b['file'])['sent']) === 1;
$logs = implode('', array_map('file_get_contents', array_filter(glob(Storage::path('logs/*')) ?: [], 'is_file')));
$cases['Systemprotokolle ohne Eingaben und Betreff'] = $logs !== '' && !str_contains($logs, 'Ort B') && !str_contains($logs, 'Bcc: b@');

/* PDF ohne Formularfelder: von Hand angelegte Positionen */
$m = Pdf::make();
$m->WriteHTML('<p>Leer</p>');
Storage::writeRaw('templates/flat.pdf', $m->Output('', \Mpdf\Output\Destination::STRING_RETURN));
$flat = ['label' => 'Flach', 'file' => 'templates/flat.pdf', 'elements' => [], 'fields' => [['key' => 'm1', 'label' => 'A', 'art' => 'text', 'source' => 'fill', 'page' => 1, 'x' => 20, 'y' => 40, 'w' => 30, 'size' => 11]]];
$cases['ohne Formularfelder: PDF erzeugt'] = str_starts_with(Supplements::render($flat, ['m1' => 'Hallo']), '%PDF');
$cases['ohne Formularfelder: zu lang wird gemeldet'] = rejects(static fn () => Supplements::render($flat, ['m1' => str_repeat('lang ', 40)]), 'zu lang');

/* Fest ins PDF übernehmen */
/** Aufgelöster Wert eines PDF-Eintrags als einfache PHP-Struktur (Verweise bleiben „n R“). */
function plain(mixed $v): mixed
{
    return match (true) {
        $v instanceof \setasign\Fpdi\PdfParser\Type\PdfIndirectObjectReference => $v->value . ' R',
        $v instanceof \setasign\Fpdi\PdfParser\Type\PdfDictionary, $v instanceof \setasign\Fpdi\PdfParser\Type\PdfArray => array_map(plain(...), $v->value),
        default => $v?->value,
    };
}
function obj(string $pdf, int $n): mixed
{
    $v = (new PdfParser(StreamReader::createByString($pdf)))->getIndirectObject($n)->value;
    return plain($v instanceof \setasign\Fpdi\PdfParser\Type\PdfStream ? $v->value : $v);
}
/** Rohtext des zuletzt geschriebenen Objekts. */
function body(string $pdf, string|int $ref): string
{
    preg_match_all('/(?<![0-9])' . (int) $ref . ' 0 obj\n(.*?)\nendobj/s', $pdf, $m);
    return (string) end($m[1]);
}
/** Gezeichnetes auf der Seite: Inhalt des letzten Teils und die Inhalte der dort benutzten XObjects. */
function drawn(string $pdf, int $page): array
{
    $p = obj($pdf, $page);
    $code = body($pdf, end($p['Contents']));
    preg_match_all('~q ([^\n]+) cm /(\w+) Do Q~', $code, $m);
    return ['cm' => $m[1], 'parts' => $p['Contents'], 'annots' => $p['Annots'], 'xo' => array_map(static fn ($n) => body($pdf, $p['Resources']['XObject'][$n]), $m[2]), 'res' => $p['Resources']];
}
$ids = static fn (string $pdf) => array_column(PdfForm::read($pdf)['elements'], 'id');
$editable = static fn (string $pdf, int $n) => !((int) (obj($pdf, $n)['Ff'] ?? 0) & 1);
$added = static fn (string $out, string $in) => substr($out, strlen($in));

$out = PdfForm::fill($pdf, [4 => 'Ort X'], [4]);
$d = drawn($out, 13);
$cases['fest: Textfeld weg, Text als Seiteninhalt'] = !in_array(4, $ids($out), true) && count($ids($out)) === 4 && count($d['parts']) === 2 && $d['cm'] === ['1 0 0 1 100 700'] && str_contains($d['xo'][0], '(Ort X) Tj') && !in_array('4 R', $d['annots'], true) && !in_array('4 R', obj($out, 1)['AcroForm']['Fields'], true);
$cases['fest: kein /V im Anhang'] = !str_contains($added($out, $pdf), '/V ') && str_starts_with($out, $pdf);
$out = PdfForm::fill($pdf, [4 => 'Ort X', 5 => ''], [4]);
$cases['fest: leeres Feld bleibt ausfüllbar'] = in_array(5, $ids($out), true) && $editable($out, 5);
$out = PdfForm::fill($one('/FT/Tx/V(alt)'), [14 => ''], []);
$cases['fest: geleerte Vorgabe bleibt ausfüllbar'] = in_array(14, $ids($out), true) && $editable($out, 14) && value($out, 14, 'V') === '';
$out = PdfForm::fill($pdf, [4 => ''], []);
$cases['fest: nichts befüllt, nichts entfernt'] = $out === $pdf;
$out = PdfForm::fill($pdf, [10 => true, 11 => false], [10]);
$d = drawn($out, 13);
$cases['fest: Optionsfeld als Ganzes'] = $ids($out) === array_values(array_diff($ids($pdf), [10, 11])) && count($d['cm']) === 2 && !in_array('9 R', obj($out, 1)['AcroForm']['Fields'], true) && !str_contains($added($out, $pdf), '/V ');

/* Auswahl aus getrennten PDF-Feldern über render() */
$two = form_pdf(extraField: '<</Type/Annot/Subtype/Widget/FT/Btn/T(Haken2)/Rect[120 450 132 462]/V/Ja/AS/Ja/AP<</N<</Ja 7 0 R/Off 8 0 R>>>>>>', annot14: true);
Storage::writeRaw('templates/two.pdf', $two);
$ct = ['file' => 'templates/two.pdf', 'elements' => PdfForm::read($two)['elements'], 'flatten' => true, 'fields' => [
    ['key' => 'c', 'art' => 'choice', 'source' => 'fill', 'options' => [['el' => 6, 'label' => 'A'], ['el' => 14, 'label' => 'B']]],
    ['key' => 't', 'art' => 'text', 'source' => 'fill', 'el' => 4],
    ['key' => 'l', 'art' => 'text', 'source' => 'empty', 'el' => 5],
]];
$out = Supplements::render($ct, ['c' => 'A', 't' => '']);
$cases['fest: beantwortete Auswahl ganz, leerer Text offen'] = !array_intersect([6, 14], $ids($out)) && in_array(4, $ids($out), true) && in_array(5, $ids($out), true);
$out = Supplements::render($ct, ['c' => '', 't' => 'x']);
$cases['fest: offene und geleerte Auswahl bleibt ausfüllbar'] = !array_diff([6, 14, 5], $ids($out)) && !in_array(4, $ids($out), true) && $editable($out, 6) && $editable($out, 14) && obj($out, 14)['AS'] === 'Off';
$out = Supplements::render(['flatten' => false] + $ct, ['c' => 'A', 't' => 'x']);
$cases['fest aus in render: alles bleibt Feld, schreibgeschützt'] = count($ids($out)) === count($ids($two)) && !$editable($out, 4) && !$editable($out, 14);

/* Aufbau-Varianten: Seite ist Objekt 3, eigene Objekte ab 4 */
function doc(array $objects, string $acro, string $page = '', string $pages = '', string $catalog = ''): string
{
    return make_pdf([
        1 => '<</Type/Catalog/Pages 2 0 R/AcroForm ' . $acro . $catalog . '>>',
        2 => '<</Type/Pages/Kids[3 0 R]/Count 1/MediaBox[0 0 595 842]' . $pages . '>>',
        3 => '<</Type/Page/Parent 2 0 R' . $page . '>>',
    ] + $objects);
}
$tx = static fn (string $extra) => '<</Type/Annot/Subtype/Widget/DA(/Helv 10 Tf 0 g)/Rect[100 300 200 320]' . $extra . '>>';
$st = static fn (string $c, string $dict = '') => '<<' . $dict . '/Length ' . strlen($c) . ">>\nstream\n$c\nendstream";

$nest = doc([
    4 => '<</FT/Tx/T(a)/Kids[5 0 R]>>',
    5 => '<</T(b)/Parent 4 0 R/Kids[6 0 R]>>',
    6 => $tx('/T(c)/Parent 5 0 R'),
    7 => '<</FT/Tx/T(p)/Kids[8 0 R 9 0 R]>>',
    8 => $tx('/T(x)/Parent 7 0 R'),
    9 => $tx('/T(y)/Parent 7 0 R'),
    10 => '[6 0 R 8 0 R 9 0 R]',
], '<</Fields[4 0 R 7 0 R]/CO[6 0 R 9 0 R]>>', '/Annots 10 0 R');
$out = PdfForm::fill($nest, [6 => 'eins', 8 => 'zwei'], [6, 8]);
$form = obj($out, 1)['AcroForm'];
$cases['fest: verschachtelte Kids, leere Eltern weg'] = $form['Fields'] === ['7 R'] && $form['CO'] === ['9 R'] && obj($out, 7)['Kids'] === ['9 R'] && drawn($out, 3)['annots'] === ['9 R'] && $ids($out) === [9];

$one6 = [4 => $tx('/FT/Tx/T(a)'), 5 => $tx('/FT/Tx/T(b)')];
foreach (['direkt' => [$one6, '<</NeedAppearances true/Fields[4 0 R 5 0 R]>>'], 'indirekt' => [$one6 + [6 => '<</NeedAppearances true/Fields[4 0 R 5 0 R]>>'], '6 0 R']] as $art => [$objects, $acro]) {
    $in = doc($objects, $acro, '/Annots[4 0 R 5 0 R]');
    $out = PdfForm::fill($in, [4 => 'x'], [4]);
    $form = $art === 'direkt' ? obj($out, 1)['AcroForm'] : obj($out, 6);
    $cases["fest: AcroForm $art mit NeedAppearances"] = $form === ['Fields' => ['5 R']] && $ids($out) === [5];
}

$res = '/Resources<</ProcSet[/PDF]/XObject 5 0 R>>';
foreach (['ohne' => '', 'Strom' => '/Contents 6 0 R', 'Feld' => '/Contents[6 0 R 7 0 R]', 'Verweis auf Feld' => '/Contents 8 0 R'] as $art => $contents) {
    $in = doc([4 => $tx('/FT/Tx/T(a)'), 5 => '<</Fm1 9 0 R>>', 6 => $st('0 0 1 1 re f'), 7 => $st(''), 8 => '[6 0 R 7 0 R]', 9 => $st('', '/Subtype/Form/BBox[0 0 1 1]')], '<</Fields[4 0 R]>>', '/Annots[4 0 R]' . $contents, $res);
    $out = PdfForm::fill($in, [4 => 'x'], [4]);
    $d = drawn($out, 3);
    $want = ['ohne' => [], 'Strom' => ['6 R'], 'Feld' => ['6 R', '7 R'], 'Verweis auf Feld' => ['6 R', '7 R']][$art];
    $cases["fest: Contents $art, geerbte Resources"] = array_slice($d['parts'], 1, -1) === $want && $d['res']['ProcSet'] === ['PDF'] && $d['res']['XObject']['Fm1'] === '9 R' && isset($d['res']['XObject']['Fm2']) && str_contains($d['xo'][0], '(x) Tj') && $d['annots'] === [];
}

$box = static fn (string $form, string $f = '') => doc([4 => '<</Type/Annot/Subtype/Widget/FT/Btn/T(h)/Rect[100 200 130 220]' . $f . '/AP<</N<</Ja 5 0 R>>>>>>', 5 => $st('0 0 m 1 1 l S', '/Subtype/Form' . $form)], '<</Fields[4 0 R]>>', '/Annots[4 0 R]');
$cases['fest: Kästchen mit anderer BBox skaliert'] = drawn(PdfForm::fill($box('/BBox[5 5 15 15]'), [4 => true], [4]), 3)['cm'] === ['3 0 0 2 85 190'];
$cases['fest: Matrix der Darstellung berücksichtigt'] = drawn(PdfForm::fill($box('/BBox[0 0 10 20]/Matrix[0 1 -1 0 0 0]'), [4 => true], [4]), 3)['cm'] === ['1.5 0 0 2 130 200'];
foreach (['/Subtype' => str_replace('/Subtype/Form', '/Unknown/Form', $box('/BBox[0 0 10 10]')), '/BBox' => $box('')] as $art => $in) {
    $d = drawn(PdfForm::fill($in, [4 => true], [4]), 3);
    $cases["fest: Darstellung ohne $art, eigener Haken statt verlorenem Kreuz"] = $d['cm'] === ['1 0 0 1 100 200'] && str_contains($d['xo'][0], '/Subtype/Form') && str_contains($d['xo'][0], ' l S');
}
$off = PdfForm::fill($box('/BBox[0 0 10 10]'), [4 => false], [4]);
$cases['fest: ohne Off-Darstellung nichts gezeichnet, Feld weg'] = $ids($off) === [] && obj($off, 3)['Annots'] === [] && !isset(obj($off, 3)['Contents']);
$hid = PdfForm::fill($box('/BBox[0 0 10 10]', '/F 2'), [4 => true], [4]);
$cases['fest: verstecktes Widget nicht gezeichnet'] = $ids($hid) === [] && !isset(obj($hid, 3)['Contents']);
$rot = static fn (string $page) => drawn(PdfForm::fill(doc([4 => $tx('/FT/Tx/T(a)/MK<</R 90>>')], '<</Fields[4 0 R]>>', '/Annots[4 0 R]' . $page), [4 => 'x'], [4]), 3);
$d = $rot('');
$cases['fest: gedrehtes Widget und gedrehte Seite'] = $d['cm'] === ['1 0 0 1 100 300'] && str_contains($d['xo'][0], '/BBox[0 0 20 100]/Matrix[0 1 -1 0 100 0]') && $rot('/Rotate 90')['cm'] === $d['cm'];

$failed = 0;
foreach ($cases as $name => $ok) {
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FEHLER', ' ', $name, "\n";
}
exit($failed ? 1 : 0);
