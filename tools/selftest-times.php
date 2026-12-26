<?php
/*
 * Selbstcheck abweichende Zeiten (Personen und Fahrzeuge): Reports::cleanTimes/timeIssue/timeText,
 * Aus-/Einrückzeiten aus dem Divera-Statusprotokoll: Divera::timesFromStatusLog (ohne Netz)
 *   php tools/selftest-times.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Divera;
use Euedok\Reports;

$s = '2026-12-03T18:30';
$e = '2026-12-03T23:10';
$veh = ['Ausgerückt', 'Eingerückt'];
$issue = static fn (array $x, array $lb = ['Gekommen', 'Gegangen']) => Reports::timeIssue($x, $s, $e, 'LF 10', $lb);

$cases = [
    'cleanTimes behält gültige Zeiten' => Reports::cleanTimes(['from' => '2026-12-03T19:00', 'to' => '2026-12-03T20:15', 'x' => 1]) === ['from' => '2026-12-03T19:00', 'to' => '2026-12-03T20:15'],
    'cleanTimes verwirft falsches Format' => Reports::cleanTimes(['from' => '2026-12-03 19:00', 'to' => '2026-02-30T10:00']) === [],
    'ohne Zeit kein Fehler' => $issue([]) === null,
    'innerhalb ok' => $issue(['from' => '2026-12-03T19:00', 'to' => '2026-12-03T20:15']) === null,
    'nur Ausgerückt ok' => $issue(['from' => '2026-12-03T19:00'], $veh) === null,
    'vor Beginn abgewiesen' => str_contains((string) $issue(['from' => '2026-12-03T18:00'], $veh), 'außerhalb'),
    'nach Ende abgewiesen' => str_contains((string) $issue(['to' => '2026-12-03T23:40'], $veh), 'außerhalb'),
    'Reihenfolge mit Fahrzeug-Bezeichnung' => $issue(['from' => '2026-12-03T21:00', 'to' => '2026-12-03T20:00'], $veh) === 'Abweichende Zeit bei LF 10: „Ausgerückt“ muss vor „Eingerückt“ liegen',
    'Reihenfolge mit Personen-Bezeichnung' => str_contains((string) $issue(['from' => '2026-12-03T21:00', 'to' => '2026-12-03T20:00']), '„Gekommen“'),
    'Text von–bis' => Reports::timeText(['from' => '2026-12-03T19:00', 'to' => '2026-12-03T20:15'], $s, $e) === '19:00–20:15',
    'Text ab' => Reports::timeText(['from' => '2026-12-03T19:00'], $s, $e) === '19:00–23:10',
    'Text leer ohne Zeit' => Reports::timeText(['label' => 'HLF'], $s, $e) === '',
];

// Divera-Statusprotokoll (neueste zuerst, wie Divera liefert): Status 3 = ausgerückt, erster Status 2 danach = eingerückt
$log = static fn (array $rows) => array_map(static fn ($r) => ['id' => 1, 'status_id' => $r[0], 'status_note' => '', 'ts' => strtotime('2026-12-03T' . $r[1])], $rows);
$raw = static fn (array $rows, ?string $end = '2026-12-03T23:10', bool $full = false, ?string $until = null) => Divera::timesFromStatusLog($log($rows), $s, $end, $full, $until ? strtotime('2026-12-03T' . $until) : null);
$sl = static fn (...$a) => array_diff_key($raw(...$a), ['status_times' => 1]);
// Statuszeiten im Hintergrund, verkürzt auf HH:MM
$st = static fn (...$a) => array_map(static fn ($t) => substr($t, 11), $raw(...$a)['status_times']);
$veh4 = static fn (array $t, array $v = []) => array_keys(Reports::plausibleStatusTimes($v + ['status_times' => array_map(static fn ($x) => '2026-12-03T' . $x, $t)], $s, $e));
$cases += [
    'Status: alle drei Zeiten' => $st([[2, '20:41'], [1, '20:38'], [4, '19:23'], [3, '18:52']]) === ['departed' => '18:52', 'arrived' => '19:23', 'clear' => '20:38'],
    'Status: Ausrücken in der Alarmminute und kurz davor = Beginn' => $st([[3, '18:30']]) === ['departed' => '18:30'] && $st([[3, '18:27']]) === ['departed' => '18:30'],
    'Status: ohne 4 kein einsatzklar' => $st([[2, '20:41'], [1, '20:38'], [3, '18:52']]) === ['departed' => '18:52'],
    'Status: nur 4 → kein Ausrücken erfunden' => $st([[2, '20:28'], [4, '19:35']]) === ['arrived' => '19:35'],
    'Status: erste Ankunft, letztes einsatzklar' => $st([[2, '21:00'], [1, '20:30'], [4, '20:00'], [1, '19:50'], [4, '19:20'], [3, '19:00']]) === ['departed' => '19:00', 'arrived' => '19:20', 'clear' => '20:30'],
    'Status: Folgeeinsatz ohne Einrücken zählt nicht' => $st([[2, '22:30'], [1, '22:00'], [4, '21:20'], [3, '21:00'], [1, '20:30'], [4, '19:20'], [3, '19:00']])['clear'] === '20:30',
    'Status: 3 und 4 in derselben Minute → Ankunft verworfen' => $st([[4, '19:00:40'], [3, '19:00:10']]) === ['departed' => '19:00'],
    'Status: nach Berichtsende verworfen' => $st([[1, '23:30'], [4, '19:20'], [3, '19:00']]) === ['departed' => '19:00', 'arrived' => '19:20'],
    'Status: kein Fahrzeug beteiligt → leer' => $st([[1, '20:20']]) === [],
    'Statuszeiten passen zu Handzeiten' => $veh4(['arrived' => '19:20', 'clear' => '20:30'], ['from' => '2026-12-03T19:30']) === ['clear'] && $veh4(['arrived' => '19:20', 'clear' => '20:30'], ['to' => '2026-12-03T20:00']) === ['arrived'],
    'Statuszeiten in falscher Folge verworfen' => $veh4(['arrived' => '20:30', 'clear' => '19:20']) === ['arrived'],
    'Divera: 3 → 4 → 1 → 2' => $sl([[2, '20:41:56'], [1, '20:38:30'], [4, '19:23:23'], [3, '18:52:48']]) === ['from' => '2026-12-03T18:52', 'to' => '2026-12-03T20:41', 'note' => null, 'involved' => true],
    'Divera: erster Status 2 zählt, späterer Einsatz nicht' => $sl([[2, '22:30'], [3, '22:00'], [2, '20:00'], [3, '19:00']])['to'] === '2026-12-03T20:00',
    'Divera: Ausrücken vor Beginn bleibt leer' => $sl([[2, '20:00'], [3, '18:27']]) === ['from' => null, 'to' => '2026-12-03T20:00', 'note' => null, 'involved' => true],
    'Divera: Status 3 lange vor Beginn ignoriert' => $sl([[3, '17:00']])['note'] === 'kein Ausrücken (Status 3/4) in Divera',
    'Divera: noch nicht eingerückt' => $sl([[4, '19:10'], [3, '19:00']]) === ['from' => '2026-12-03T19:00', 'to' => null, 'note' => 'noch nicht eingerückt (kein Status 2)', 'involved' => true],
    'Divera: Einrücken nach Ende nicht gesetzt' => $sl([[2, '23:30'], [3, '19:00']]) === ['from' => '2026-12-03T19:00', 'to' => null, 'note' => 'Einrücken liegt nach dem Berichtsende', 'involved' => true],
    'Divera: Ende offen → Einrücken gesetzt' => $sl([[2, '23:30'], [3, '19:00']], null)['to'] === '2026-12-03T23:30',
    'Divera: Ausrücken nach Ende' => $sl([[3, '23:20']])['note'] === 'Ausrücken liegt nach dem Berichtsende',
    'Divera: volle Liste ohne Status 3' => $sl([[1, '22:00'], [2, '21:00']], '2026-12-03T23:10', true)['note'] === 'Divera liefert für diesen Zeitraum keine vollständigen Daten mehr',
    'Divera: volle Liste mit beiden Zeiten ohne Hinweis' => $sl([[6, '22:00'], [2, '20:41'], [1, '20:38'], [4, '19:23'], [3, '18:52']], '2026-12-03T23:10', true)['note'] === null,
    'Divera: nur Status 4 → beteiligt, ausgerückt = Beginn' => $sl([[2, '20:28'], [1, '20:20'], [4, '19:35']]) === ['from' => null, 'to' => '2026-12-03T20:28', 'note' => 'kein Status 3, nur Status 4 – ausgerückt = Beginn', 'involved' => true],
    'Divera: nur 1/2 → nicht beteiligt' => $sl([[2, '20:28'], [1, '20:20']])['involved'] === false,
    'Divera: Status 3 ab nächstem Alarm zählt nicht' => $sl([[2, '22:30'], [3, '22:00']], null, false, '21:00')['involved'] === false,
    'Divera: Einrücken vor nächstem Alarm' => $sl([[2, '22:30'], [3, '21:30'], [2, '20:00'], [3, '19:00']], null, false, '21:00')['to'] === '2026-12-03T20:00',
    'nächster Alarm' => Divera::nextAlarmStart([['date' => 300], ['date' => 100], ['date' => 200], 'x', ['ts_create' => 150]], 120) === 150,
    'kein nächster Alarm' => Divera::nextAlarmStart([['date' => 100]], 100) === null,
    'Kandidaten: alarmiert, ohne Wechsel seit Alarm, ohne Zeitstempel' => array_column(Divera::statusCandidates(['cluster' => ['vehicle' => [
        11 => ['shortname' => '11/1', 'fmsstatus_ts' => 2000],
        12 => ['shortname' => '12/1', 'fmsstatus_ts' => 500],
        13 => ['shortname' => '13/1', 'fmsstatus_ts' => 1000 - 300],
        14 => ['shortname' => '14/1'],
        15 => ['shortname' => '15/1', 'fmsstatus_ts' => 1500],
    ]]], ['div-veh-15'], 1000), 'id') === ['div-veh-11', 'div-veh-13', 'div-veh-14'],
    'Kandidaten: höchstens 20' => count(Divera::statusCandidates(['cluster' => ['vehicle' => array_fill(1, 25, ['shortname' => 'x', 'fmsstatus_ts' => 2000])]], [], 1000)) === 20,
    'Divera: kaputte Einträge ignoriert' => Divera::timesFromStatusLog([['ts' => 'x'], 'y', ['status_id' => 3]], $s, $e)['from'] === null,
];
// Merker „lt. Divera Status“: bleibt nur, wenn er schon gespeichert war (vom Import) und das Formular ihn mitschickt
if (\Euedok\Settings::moduleOn('vehicles')) {
    $known = ['vehicles' => [['id' => 'x-test-a', 'label' => 'A', 'source' => 'divera', 'status_added' => true], ['id' => 'x-test-b', 'label' => 'B', 'source' => 'divera']]];
    $flag = static function (array $in) use ($known) {
        $out = Reports::applyInput($known, ['vehicles' => $in]);
        return array_column(array_filter($out['vehicles'], static fn ($v) => !empty($v['status_added'])), 'id');
    };
    $cases += [
        'Merker bleibt erhalten' => $flag([['id' => 'x-test-a', 'status_added' => true], ['id' => 'x-test-b']]) === ['x-test-a'],
        'Merker weg nach Abwählen/Anhaken' => $flag([['id' => 'x-test-a']]) === [],
        'Statuszeiten überstehen das Speichern, Unbekanntes nicht' => Reports::applyInput($known, ['vehicles' => [['id' => 'x-test-a', 'status_times' => ['arrived' => '2026-12-03T19:20', 'clear' => 'x', 'boese' => '2026-12-03T19:20']], ['id' => 'x-test-b', 'status_times' => 'x']]])['vehicles'][0]['status_times'] === ['arrived' => '2026-12-03T19:20'],
        'Merker nicht vom Formular erfindbar' => $flag([['id' => 'x-test-b', 'status_added' => true]]) === [],
    ];
}
$failed = 0;
foreach ($cases as $name => $ok) {
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FEHLER', ' ', $name, "\n";
}
exit($failed ? 1 : 0);
