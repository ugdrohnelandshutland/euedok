<?php
/*
 * Selbstcheck Sortierung von Personal und Geräten im Bericht (Reports::sortLists, PDF).
 *   php tools/selftest-sort.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Pdf;
use Euedok\Reports;

$out = Reports::sortLists([
    'personnel' => array_map(static fn ($n) => ['id' => $n, 'name' => $n], ['Zander, Max', 'Huber-Meier, Anna', 'Özer, Ali', 'Huber, Zoe', 'Huber, Anna', 'Paul, Eva']),
    'equipment' => array_map(static fn ($l) => ['id' => $l, 'label' => $l], ['Tauchpumpe 10', 'Tauchpumpe 2', 'Beleuchtungssatz']),
]);
$ok = array_column($out['personnel'], 'name') === ['Huber, Anna', 'Huber, Zoe', 'Huber-Meier, Anna', 'Özer, Ali', 'Paul, Eva', 'Zander, Max']
    && array_column($out['equipment'], 'label') === ['Beleuchtungssatz', 'Tauchpumpe 2', 'Tauchpumpe 10']
    && Reports::sortLists(['personnel' => []]) === ['personnel' => []];

// PDF: unsortiert gespeicherter Bericht kommt sortiert heraus
$html = Pdf::reportHtml([
    'report_number' => 'E-TEST', 'type' => ['id' => 'einsatz', 'label' => 'Einsatz'], 'status' => 'closed', 'history' => [],
    'start' => '2026-01-01T10:00', 'end' => '2026-01-01T11:00', 'duration_min' => 60, 'location' => '', 'subject' => '',
    'narrative' => '', 'defects' => '', 'lead' => null, 'vehicles' => [],
    'personnel' => [['id' => 'p1', 'name' => 'Zander, Max'], ['id' => 'p2', 'name' => 'Abel, Tom']],
    'equipment' => [['id' => 'g1', 'label' => 'Tauchpumpe'], ['id' => 'g2', 'label' => 'Beleuchtungssatz']],
]);
$ok = $ok && preg_match('/Abel, Tom.*Zander, Max.*Beleuchtungssatz.*Tauchpumpe/s', $html) === 1;
echo $ok ? "OK\n" : "FEHLER\n";
exit($ok ? 0 : 1);
