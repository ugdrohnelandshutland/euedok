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
$sl = static fn (array $rows, ?string $end = '2026-12-03T23:10', bool $full = false) => Divera::timesFromStatusLog($log($rows), $s, $end, $full);
$cases += [
    'Divera: 3 → 4 → 1 → 2' => $sl([[2, '20:41:56'], [1, '20:38:30'], [4, '19:23:23'], [3, '18:52:48']]) === ['from' => '2026-12-03T18:52', 'to' => '2026-12-03T20:41', 'note' => null],
    'Divera: erster Status 2 zählt, späterer Einsatz nicht' => $sl([[2, '22:30'], [3, '22:00'], [2, '20:00'], [3, '19:00']])['to'] === '2026-12-03T20:00',
    'Divera: Ausrücken vor Beginn bleibt leer' => $sl([[2, '20:00'], [3, '18:27']]) === ['from' => null, 'to' => '2026-12-03T20:00', 'note' => null],
    'Divera: Status 3 lange vor Beginn ignoriert' => $sl([[3, '17:00']])['note'] === 'kein Ausrücken (Status 3) in Divera',
    'Divera: noch nicht eingerückt' => $sl([[4, '19:10'], [3, '19:00']]) === ['from' => '2026-12-03T19:00', 'to' => null, 'note' => 'noch nicht eingerückt (kein Status 2)'],
    'Divera: Einrücken nach Ende nicht gesetzt' => $sl([[2, '23:30'], [3, '19:00']]) === ['from' => '2026-12-03T19:00', 'to' => null, 'note' => 'Einrücken liegt nach dem Berichtsende'],
    'Divera: Ende offen → Einrücken gesetzt' => $sl([[2, '23:30'], [3, '19:00']], null)['to'] === '2026-12-03T23:30',
    'Divera: Ausrücken nach Ende' => $sl([[3, '23:20']])['note'] === 'Ausrücken liegt nach dem Berichtsende',
    'Divera: volle Liste ohne Status 3' => $sl([[1, '22:00'], [2, '21:00']], '2026-12-03T23:10', true)['note'] === 'Divera liefert für diesen Zeitraum keine vollständigen Daten mehr',
    'Divera: volle Liste mit beiden Zeiten ohne Hinweis' => $sl([[6, '22:00'], [2, '20:41'], [1, '20:38'], [4, '19:23'], [3, '18:52']], '2026-12-03T23:10', true)['note'] === null,
    'Divera: kaputte Einträge ignoriert' => Divera::timesFromStatusLog([['ts' => 'x'], 'y', ['status_id' => 3]], $s, $e)['from'] === null,
];
$failed = 0;
foreach ($cases as $name => $ok) {
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FEHLER', ' ', $name, "\n";
}
exit($failed ? 1 : 0);
