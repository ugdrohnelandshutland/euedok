<?php
declare(strict_types=1);

/* Einstellungsseite – einziger Weg, EÜDOK zu konfigurieren (Recht „Einstellungen ändern“). */

require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Auth;
use Euedok\Confirmations;
use Euedok\Divera;
use Euedok\Log;
use Euedok\Mailer;
use Euedok\Pdf;
use Euedok\QrAccess;
use Euedok\Reports;
use Euedok\Settings;
use Euedok\SettingsPage;
use Euedok\Storage;
use Euedok\Supplements;
use Euedok\Updater;

$user = Auth::requireSettingsRight();
$explicit = is_string($_GET['s'] ?? null) && isset(SettingsPage::SECTIONS[$_GET['s']]);
$section = $explicit ? $_GET['s'] : 'unit';
$action = (string) ($_GET['action'] ?? '');
$self = 'settings/' . $section;

/* QR-Aufkleber (nur direkt nach Anlegen/Erneuern – der Schlüssel liegt nur in dieser Sitzung) */
if (isset($_GET['sticker'])) {
    $id = (string) $_GET['sticker'];
    $key = QrAccess::heldKey($id);
    $entry = QrAccess::find($id);
    if (!$key || !$entry) {
        flash('Die Druckvorlage gibt es nur direkt nach dem Anlegen oder Erneuern des Schlüssels.', 'warn');
        redirect('settings/qr');
    }
    $pdf = Pdf::qrSticker(absolute_url('q/' . $key), $entry['label']);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="QR-Aufkleber_' . ascii_name($entry['slug']) . '.pdf"');
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
}

/* Vorschau der Einsatzbestätigung mit Beispieldaten (gespeicherter Stand), optional mit mm-Raster */
if ($section === 'confirmation' && isset($_GET['preview'])) {
    try {
        $pdf = Confirmations::preview(isset($_GET['grid']), is_string($_GET['t'] ?? null) ? $_GET['t'] : null, Confirmations::sender($user));
    } catch (\Throwable $e) {
        Log::error('pdf', 'confirmation_preview_failed', $e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine()]);
        flash('Vorschau fehlgeschlagen: ' . $e->getMessage(), 'err');
        redirect($self);
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Vorschau_Einsatzbestaetigung.pdf"');
    header('Cache-Control: private, no-store');
    echo $pdf;
    exit;
}

/* Vorlage eines Zusatzprotokolls für die Vorschau beim Zuordnen */
if ($section === 'supplements' && isset($_GET['pdf'])) {
    $t = Supplements::template($_GET['pdf']);
    if (!$t || !is_file($path = Storage::path($t['file']))) {
        http_response_code(404);
        exit('Datei nicht gefunden.');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Vorlage.pdf"');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* Alle Protokolle als ZIP (zur Analyse oder Weitergabe) */
if (isset($_GET['logs-zip'])) {
    $tmp = tempnam(sys_get_temp_dir(), 'eul');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    foreach (Log::files() as $f) {
        $zip->addFile($f, (str_contains(str_replace('\\', '/', $f), '/divera-raw/') ? 'divera-raw/' : '') . basename($f));
    }
    $zip->addFromString('info.txt', 'EÜDOK ' . EUEDOK_VERSION . "\nPHP " . PHP_VERSION . "\nErstellt " . date('c') . ' von ' . $user['username'] . "\n");
    $zip->close();
    Log::audit('logs', 'Protokolle heruntergeladen');
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($tmp));
    header('Content-Disposition: attachment; filename="EUEDOK_Protokolle_' . date('Y-m-d_His') . '.zip"');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

$testResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    switch ($action) {
        case 'save':
            $msg = SettingsPage::save($section);
            flash($msg, str_contains($msg, 'Nichts gespeichert') || str_contains($msg, 'nicht gespeichert') ? 'err' : 'ok');
            redirect($self . ($section === 'supplements' && isset($_SESSION['supp_template']) ? '?t=' . $_SESSION['supp_template'] : ''));

        case 'confirm-upload':
        case 'confirm-remove':
            $msg = $action === 'confirm-upload' ? SettingsPage::uploadConfirmationTemplate() : SettingsPage::removeConfirmationTemplate();
            flash($msg, str_contains($msg, 'nicht gespeichert') ? 'err' : 'ok');
            redirect($self);

        case 'supp-upload':
        case 'supp-remove':
            $msg = $action === 'supp-upload' ? SettingsPage::uploadSupplementTemplate() : SettingsPage::removeSupplementTemplate();
            flash($msg, str_contains($msg, 'nicht gespeichert') ? 'err' : (str_contains($msg, 'Achtung') ? 'warn' : 'ok'));
            redirect($self . (isset($_SESSION['supp_template']) && $action === 'supp-upload' ? '?t=' . $_SESSION['supp_template'] : ''));

        case 'test-mail':
            $m = Settings::mail();
            if (!$m['recipients']) {
                flash('Keine Empfängeradresse hinterlegt.', 'err');
                redirect($self);
            }
            $res = Mailer::sendText($m['recipients'], '[EÜDOK] Testmail', "Diese Testmail wurde aus EÜDOK (" . Settings::unit()['name'] . ") von " . $user['display_name'] . " am " . date('d.m.Y H:i') . " gesendet.\n\nDer Mailversand funktioniert.");
            Log::audit('mail', 'Testmail ' . ($res['success'] ? 'erfolgreich' : 'fehlgeschlagen'));
            flash($res['success'] ? 'Testmail versendet an ' . implode(', ', $res['to']) . ($m['transport'] === 'file' ? ' (als Datei in data/mail-outbox/)' : '') : 'Testmail fehlgeschlagen: ' . $res['error'], $res['success'] ? 'ok' : 'err');
            redirect($self);

        case 'test-divera':
            try {
                $_SESSION['divera_test'] = ['ok' => true, 'data' => Divera::test(), 'at' => now_iso()];
            } catch (\Throwable $e) {
                $_SESSION['divera_test'] = ['ok' => false, 'error' => $e->getMessage(), 'at' => now_iso()];
            }
            redirect($self);

        case 'qr-create':
            $label = post_str('label');
            if ($label === '') {
                flash('Bitte eine Bezeichnung eintragen.', 'err');
                redirect($self);
            }
            [$entry, $key] = QrAccess::create($label, post_bool('divera'));
            QrAccess::holdNewKey($entry['id'], $key);
            flash('QR-Zugang „' . $label . '“ angelegt. Link und Druckvorlage sind nur jetzt verfügbar.');
            redirect($self . '?new=' . $entry['id']);

        case 'qr-renew':
            $id = post_str('id');
            $key = QrAccess::renew($id);
            if ($key) {
                QrAccess::holdNewKey($id, $key);
                flash('Neuer Schlüssel erzeugt – der alte Link und Aufkleber sind ab sofort ungültig.');
            }
            redirect($self . '?new=' . $id);

        case 'qr-toggle':
            $e = QrAccess::find(post_str('id'));
            if ($e) {
                QrAccess::update($e['id'], ['active' => !$e['active']], 'QR-Zugang ' . ($e['active'] ? 'gesperrt' : 'entsperrt') . ': ' . $e['label']);
                flash('QR-Zugang „' . $e['label'] . '“ ' . ($e['active'] ? 'gesperrt.' : 'entsperrt.'));
            }
            redirect($self);

        case 'qr-update':
            $e = QrAccess::find(post_str('id'));
            if ($e) {
                $label = post_str('label') ?: $e['label'];
                QrAccess::update($e['id'], ['label' => $label, 'divera_enabled' => post_bool('divera')], 'QR-Zugang geändert: ' . $label);
                $pin = post_str('pin');
                $days = (int) post_str('pin_remember_days', '30');
                if (post_bool('pin_off')) {
                    QrAccess::setPin($e['id'], null, $days);
                } elseif ($pin !== '') {
                    if (!preg_match('/^\d{4,6}$/', $pin)) {
                        flash('Die PIN muss aus 4 bis 6 Ziffern bestehen.', 'err');
                        redirect($self);
                    }
                    QrAccess::setPin($e['id'], $pin, $days);
                } elseif ((int) $e['pin_remember_days'] !== $days) {
                    QrAccess::update($e['id'], ['pin_remember_days' => max(0, $days)], 'PIN-Merkdauer geändert: ' . $label);
                }
                flash('QR-Zugang „' . $label . '“ gespeichert.');
            }
            redirect($self);

        case 'qr-delete':
            QrAccess::delete(post_str('id'));
            flash('QR-Zugang gelöscht – der Link ist ungültig.');
            redirect($self);

        case 'update-check':
            // nur auf Klick – EÜDOK sucht nie von selbst nach Updates
            try {
                $_SESSION['update_check'] = ['ok' => true] + Updater::check();
            } catch (\Throwable $e) {
                $_SESSION['update_check'] = ['ok' => false, 'error' => $e->getMessage(), 'checked_at' => now_iso()];
            }
            redirect($self);

        case 'update-skip-selftest':
            if (!Auth::confirmPassword((string) ($_POST['password'] ?? ''))) {
                flash('Passwort falsch – nichts geändert.', 'err');
                redirect($self);
            }
            $on = post_bool('skip_selftest');
            Updater::setSkipSelfTest($on);
            Log::audit('update', $on ? 'Nächstes Update ohne Selbstprüfung aktiviert' : 'Update ohne Selbstprüfung deaktiviert');
            flash($on ? 'Das nächste Update wird ohne Selbstprüfung installiert.' : 'Selbstprüfung ist wieder aktiv.');
            redirect($self);

        case 'update-install':
        case 'update-rollback':
            if (!Auth::confirmPassword((string) ($_POST['password'] ?? ''))) {
                flash('Passwort falsch – nichts geändert.', 'err');
                redirect($self);
            }
            try {
                if ($action === 'update-install') {
                    $rel = $_SESSION['update_check'] ?? null;
                    if (empty($rel['ok']) || empty($rel['newer']) || ($rel['version'] ?? '') !== post_str('version')) {
                        throw new \RuntimeException('Bitte zuerst erneut nach Updates suchen.');
                    }
                    $msg = Updater::install($rel, $user);
                    unset($_SESSION['update_check']);
                } else {
                    $msg = Updater::rollback($user);
                }
                flash($msg);
            } catch (\Throwable $e) {
                Log::error('update', $action === 'update-install' ? 'install_failed' : 'rollback_failed', $e->getMessage());
                flash($e->getMessage(), 'err');
            }
            redirect($self);

        case 'tfa-reset':
            if (!Auth::confirmPasswordLimited((string) ($_POST['confirm_password'] ?? ''))) {
                flash('Dein Passwort ist falsch – 2FA nicht zurückgesetzt.', 'err');
                redirect($self);
            }
            $u = Auth::resetTwoFactor(post_str('id'));
            flash($u ? 'Zwei-Faktor-Anmeldung für „' . $u['username'] . '“ zurückgesetzt.' : 'Zugang nicht gefunden.', $u ? 'ok' : 'err');
            redirect($self);

        case 'rebuild-index':
            $n = Reports::rebuildIndex();
            Log::audit('reports', 'Index neu aufgebaut (' . $n . ' Berichte)');
            flash('Übersicht neu aufgebaut: ' . $n . ' Berichte.');
            redirect($self);
    }
}

render('partials/head', ['title' => 'Einstellungen', 'nav' => 'settings', 'scripts' => $section === 'supplements' ? ['js/supplements.js'] : []]);
render('settings', ['section' => $section, 'explicit' => $explicit, 'user' => $user]);
render('partials/foot', ['nav' => 'settings']);
