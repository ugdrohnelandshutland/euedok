<?php
declare(strict_types=1);

/* Zusatzprotokolle eines abgeschlossenen Berichts ausfüllen und senden – nur mit dem Recht „Zusatzprotokolle“. */

require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Actor;
use Euedok\Auth;
use Euedok\Log;
use Euedok\PdfFormException;
use Euedok\Reports;
use Euedok\Supplements;

$user = Auth::requireSupplementsRight();
$number = is_string($_GET['n'] ?? null) ? $_GET['n'] : '';
$r = Reports::load($number);
$meta = Reports::meta($number);
if (!$r || !$meta) {
    http_response_code(404);
    flash('Bericht ' . $number . ' nicht gefunden.', 'err');
    redirect('reports');
}
$back = 'reports/' . rawurlencode($number);
if ($r['status'] !== 'closed') {
    flash('Zusatzprotokolle gibt es erst für abgeschlossene Berichte.', 'err');
    redirect($back);
}
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) {
    csrf_check();
    // Einmal-Token gegen Doppelklick und Neuladen
    if (!once_use('supplement', $_POST['once'] ?? null)) {
        flash('Dieses Formular wurde bereits abgeschickt. Es wurde nichts doppelt ausgeführt.', 'warn');
        redirect($back);
    }
}
$tid = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';

/* Senden */
if ($tid === '') {
    if (!$post) {
        redirect($back);
    }
    [$to, $subject, $error] = Supplements::checkMail($_POST['to'] ?? null, $_POST['subject'] ?? null);
    if ($error === null) {
        $res = Supplements::send($number, $meta, post_str('file'), $to, $subject, Actor::fromUser($user));
        $error = $res['success'] ? null : 'Versand fehlgeschlagen: ' . ($res['error'] ?? '');
    }
    flash($error ?? 'Protokoll an ' . implode(', ', $to) . ' versendet.', $error === null ? 'ok' : 'err');
    redirect($back);
}

$tpl = Supplements::template($tid);
if (!$tpl || !Supplements::allows($tpl, $r['type']['id'])) {
    http_response_code(404);
    flash('Diese Vorlage steht für den Bericht nicht zur Verfügung.', 'err');
    redirect($back);
}

$errors = [];
$message = null;
if ($post) {
    $values = Supplements::values($tpl, $_POST['v'] ?? []);
    $errors = Supplements::missing($tpl, $values);
    if ($errors) {
        $message = 'Es ' . (count($errors) === 1 ? 'fehlt noch 1 Angabe.' : 'fehlen noch ' . count($errors) . ' Angaben.');
    } else {
        try {
            $entry = Supplements::store($number, $meta, $tpl, $values, Supplements::render($tpl, $values), Actor::fromUser($user));
            flash($tpl['label'] . ' erstellt (Fassung ' . $entry['version'] . ').');
            redirect($back);
        } catch (PdfFormException $e) {
            $key = Supplements::errorKey($tpl, $e->element);
            if ($key !== null) {
                $errors[$key] = $e->getMessage();
            }
            $message = $e->getMessage();
        } catch (\Throwable $e) {
            // bewusst ohne Meldungstext: er könnte Eingaben enthalten
            Log::error('pdf', 'supplement_failed', get_class($e), ['report' => $number, 'file' => $e->getFile() . ':' . $e->getLine()]);
            $message = 'Das Protokoll konnte nicht erzeugt werden.';
        }
    }
} else {
    // Korrigieren: Werte der neuesten Fassung; neu hinzugekommene Felder kommen aus dem Bericht
    $values = Supplements::initial($tpl, $r);
    if (isset($_GET['correct']) && ($last = Supplements::latest($meta, $tid))) {
        $values = Supplements::values($tpl, $last['values'] + $values);
    }
}

header('Cache-Control: private, no-store');
render('partials/head', ['title' => $tpl['label'] . ' ' . $number, 'nav' => 'reports', 'scripts' => ['js/supplements.js']]);
render('supplement-form', ['r' => $r, 'tpl' => $tpl, 'values' => $values, 'errors' => $errors, 'message' => $message, 'once' => once_issue('supplement')]);
render('partials/foot', ['nav' => 'reports']);
