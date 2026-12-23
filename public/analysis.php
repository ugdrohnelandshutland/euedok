<?php
declare(strict_types=1);

/* Auswertungen und ihre Exporte (KONZEPT.md §6) – alles nur mit dem Recht „Auswertungen ansehen“. */

require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Analysis;
use Euedok\Auth;
use Euedok\Log;
use Euedok\MasterData;
use Euedok\Pdf;
use Euedok\Settings;
use Euedok\Storage;
use Euedok\Xlsx;

Auth::requireAnalysisRight();

$name = $_GET['a'] ?? 'overview';
$format = $_GET['f'] ?? '';
if (!is_string($name) || !isset(Analysis::LIST[$name]) || !is_string($format)
    || ($format !== '' && !in_array($format, Analysis::formats($name), true))) {
    http_response_code(404);
    exit('Auswertung nicht gefunden.');
}

$ctx = Analysis::context(Analysis::reports(), [
    'types' => Settings::unit()['report_types'],
    'fields' => Settings::customFields(),
    'groups' => MasterData::subjectGroups(),
    'names' => [
        'person' => static fn (string $id) => MasterData::findPerson($id)['name'] ?? null,
        'vehicle' => static fn (string $id) => MasterData::findVehicle($id)['label'] ?? null,
        'equipment' => static fn (string $id) => MasterData::findEquipment($id)['label'] ?? null,
    ],
], $_GET);
$result = Analysis::run($name, $ctx);

if ($format !== '') {
    if (!empty(Analysis::LIST[$name]['person']) && $ctx['person'] === '') {
        flash('Bitte zuerst eine Person wählen.', 'warn');
        redirect('analysis/' . $name);
    }
    $title = Analysis::LIST[$name]['title'];
    $dir = Storage::path('cache');
    Storage::ensureDir($dir);
    $tmp = $dir . '/analysis-' . bin2hex(random_bytes(6)) . '.' . $format;
    try {
        if ($format === 'pdf') {
            Pdf::writeAnalysis($tmp, $title, Analysis::periodText($ctx), Analysis::filterText($ctx, $name), $result);
        } else {
            // Excel braucht mindestens ein Blatt
            Xlsx::write($tmp, $result['tables'] ?: [['title' => $title, 'columns' => [['Keine Berichte im gewählten Zeitraum', 'text']], 'rows' => [], 'foot' => []]]);
        }
        // Protokoll: wer, welche Auswertung, welcher Zeitraum – keine Inhalte, keine Personennamen
        Log::audit('analysis', 'Export ' . $title . ' (' . strtoupper($format) . '), Zeitraum ' . Analysis::periodText($ctx));
        header('Content-Type: ' . ($format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
        header('Content-Length: ' . filesize($tmp));
        header('Content-Disposition: ' . ($format === 'pdf' ? 'inline' : 'attachment') . '; filename="' . Analysis::fileName($name, $ctx) . '.' . $format . '"');
        header('Cache-Control: private, no-store');
        readfile($tmp);
    } finally {
        @unlink($tmp);
    }
    exit;
}

render('partials/head', ['title' => Analysis::LIST[$name]['title'] . ' – Auswertungen', 'nav' => 'analysis']);
render('analysis', ['name' => $name, 'ctx' => $ctx, 'result' => $result]);
render('partials/foot', ['nav' => 'analysis']);
