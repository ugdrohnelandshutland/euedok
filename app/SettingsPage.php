<?php
declare(strict_types=1);

namespace Euedok;

/** Speichert die Bereiche der Einstellungsseite. Jede Änderung landet im Änderungsprotokoll. */
final class SettingsPage
{
    /** Schlüssel => [Bezeichnung, Symbol, Gruppe]; die Reihenfolge bestimmt die Navigation. */
    public const SECTIONS = [
        'unit' => ['Einheit', 'shield', 'Bericht'],
        'types' => ['Berichtsarten & Nummern', 'file', 'Bericht'],
        'modules' => ['Pflichtfelder & Module', 'check', 'Bericht'],
        'fields' => ['Zusatzfelder', 'sliders', 'Bericht'],
        'textblocks' => ['Textbausteine', 'file', 'Bericht'],
        'analysis' => ['Auswertungen', 'chart', 'Bericht'],
        'personnel' => ['Personal', 'users', 'Stammdaten'],
        'equipment' => ['Geräte', 'box', 'Stammdaten'],
        'vehicles' => ['Fahrzeuge', 'truck', 'Stammdaten'],
        'alerts' => ['Alarmierung', 'radio', 'Stammdaten'],
        'units' => ['Weitere Einheiten', 'users', 'Stammdaten'],
        'mail' => ['Mailversand', 'mail', 'Versand & Anbindung'],
        'confirmation' => ['Einsatzbestätigung', 'send', 'Versand & Anbindung'],
        'supplements' => ['Zusatzprotokolle', 'file', 'Versand & Anbindung'],
        'divera' => ['Divera247', 'radio', 'Versand & Anbindung'],
        'users' => ['Zugänge', 'user', 'Zugang & System'],
        'qr' => ['QR-Zugänge', 'qr', 'Zugang & System'],
        'logs' => ['Protokolle', 'server', 'Zugang & System'],
        'audit' => ['Änderungsprotokoll', 'list', 'Zugang & System'],
        'update' => ['Update', 'refresh', 'Zugang & System'],
    ];

    /** Welche Schlüssel haben sich geändert? (für das Protokoll, ohne Werte von Geheimnissen) */
    private static function diff(array $old, array $new): string
    {
        $changed = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
            if (json_encode($old[$k] ?? null) !== json_encode($new[$k] ?? null)) {
                $changed[] = $k;
            }
        }
        return $changed ? implode(', ', $changed) : 'keine Änderung';
    }

    private static function rows(string $name): array
    {
        $rows = $_POST[$name] ?? [];
        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    private static function s(array $row, string $k, int $max = 200): string
    {
        return mb_substr(trim((string) ($row[$k] ?? '')), 0, $max);
    }

    /** @return string Meldung */
    public static function save(string $section): string
    {
        return match ($section) {
            'unit' => self::saveUnit(),
            'types' => self::saveTypes(),
            'modules' => self::saveModules(),
            'fields' => self::saveFields(),
            'personnel' => self::saveList('personnel', 'name', ['lastname', 'firstname', 'email'], 'Personal'),
            'equipment' => self::saveList('equipment', 'label', [], 'Geräte'),
            'vehicles' => self::saveVehicles(),
            'textblocks' => self::saveTextBlocks(),
            'analysis' => self::saveList('subject_groups', 'label', ['keywords'], 'Schlagwort-Gruppen'),
            'alerts' => self::saveList('alert_sources', 'label', [], 'Alarmierungsquellen'),
            'units' => self::saveOtherUnits(),
            'mail' => self::saveMail(),
            'confirmation' => self::saveConfirmation(),
            'supplements' => self::saveSupplements(),
            'divera' => self::saveDivera(),
            'users' => self::saveUsers(),
            'logs' => self::saveLogLevel(),
            default => 'Unbekannter Bereich.',
        };
    }

    private static function saveUnit(): string
    {
        $old = Settings::unit();
        $u = $old;
        $u['name'] = post_str('name') ?: $old['name'];
        $u['subtitle'] = post_str('subtitle');
        $u['app_name'] = mb_substr(post_str('app_name'), 0, 30);
        $color = post_str('accent_color');
        $u['accent_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : $old['accent_color'];
        $url = post_str('public_url');
        $u['public_url'] = ($url === '' || filter_var($url, FILTER_VALIDATE_URL)) ? rtrim($url, '/') : $old['public_url'];
        $u['footer'] = [];
        foreach (array_keys(Footer::POSITIONS) as $pos) {
            $u['footer'][$pos] = Footer::clean((string) ($_POST['footer_' . $pos] ?? ''));
        }
        $u['remember_days'] = max(1, min(365, (int) post_str('remember_days', '30')));
        $u['defects_hint'] = post_str('defects_hint');
        $tz = post_str('timezone');
        $u['timezone'] = in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : $old['timezone'];
        Settings::save('unit', $u, 'Einheit: ' . self::diff($old, $u));
        return 'Einheit gespeichert.';
    }

    private static function saveLogLevel(): string
    {
        $u = Settings::unit();
        $level = in_array(post_str('log_level'), ['debug', 'info', 'warning', 'error'], true) ? post_str('log_level') : 'info';
        $old = $u['log_level'] ?? 'info';
        $u['log_level'] = $level;
        Settings::save('unit', $u, 'Protokollstufe: ' . $old . ' → ' . $level);
        return 'Protokollstufe gespeichert.';
    }

    private static function saveTypes(): string
    {
        $old = Settings::unit();
        $existing = [];
        foreach ($old['report_types'] as $t) {
            $existing[$t['id']] = $t;
        }
        $types = [];
        foreach (self::rows('types') as $row) {
            $label = self::s($row, 'label', 40);
            if ($label === '') {
                continue;
            }
            $id = self::s($row, 'id', 40);
            if (!isset($existing[$id])) {
                $id = unique_id(slugify(self::s($row, 'new_id', 40) ?: $label), array_merge(array_keys($existing), array_column($types, 'id')));
            }
            $fmt = self::s($row, 'number_format', 40);
            if (!preg_match('/\{N+\}/', $fmt)) {
                $fmt = strtoupper(mb_substr(ascii_name($label), 0, 1)) . '-{YYYY}-{NNN}';
            }
            $types[] = [
                'id' => $id,
                'label' => $label,
                'number_format' => $fmt,
                // Bezeichnung der Leitung ist einheitlich 
                'style' => ($row['style'] ?? '') === 'alert' ? 'alert' : 'calm',
                'divera_source' => in_array($row['divera_source'] ?? '', ['alarm', 'event'], true) ? $row['divera_source'] : null,
                'active' => !empty($row['active']),
            ];
        }
        if (!array_filter($types, static fn ($t) => $t['active'])) {
            return 'Mindestens eine Berichtsart muss aktiv sein – nicht gespeichert.';
        }
        // Berichtsarten werden nie gelöscht, damit alte Berichte lesbar bleiben
        foreach ($existing as $id => $t) {
            if (!in_array($id, array_column($types, 'id'), true)) {
                $t['active'] = false;
                $types[] = $t;
            }
        }
        $u = $old;
        $u['report_types'] = $types;
        Settings::save('unit', $u, 'Berichtsarten: ' . count($types) . ' (' . implode(', ', array_column($types, 'label')) . ')');
        return 'Berichtsarten gespeichert.';
    }

    private static function saveModules(): string
    {
        $old = Settings::unit();
        $u = $old;
        foreach (array_keys(Defaults::unit()['modules']) as $m) {
            $u['modules'][$m] = post_bool('mod_' . $m);
        }
        $req = [];
        foreach (array_keys(Reports::requiredLabels()) as $f) {
            if (post_bool('req_' . $f)) {
                $req[] = $f;
            }
        }
        $u['required_fields'] = $req;
        $min = (int) post_str('station_minutes');
        $u['station_minutes'] = $min > 0 ? min(Reports::STATION_MAX, $min) : $old['station_minutes'];
        $mods = [];
        foreach ($u['modules'] as $m => $on) {
            if (($old['modules'][$m] ?? null) !== $on) {
                $mods[] = $m . ': ' . ($on ? 'ein' : 'aus');
            }
        }
        if ($u['station_minutes'] !== $old['station_minutes']) {
            $mods[] = 'station_minutes: ' . $u['station_minutes'];
        }
        Settings::save('unit', $u, 'Module/Pflichtfelder: ' . ($mods ? implode(', ', $mods) : 'keine Änderung') . ' · Pflicht: ' . implode(', ', $req));
        return 'Module und Pflichtfelder gespeichert.';
    }

    private static function saveFields(): string
    {
        $old = Settings::customFields();
        $new = $old;
        $allIds = [];
        foreach (['report', 'person', 'vehicle'] as $kind) {
            foreach ($old[$kind] as $f) {
                $allIds[] = $f['id'];
            }
        }
        foreach (['report', 'person', 'vehicle'] as $kind) {
            $byId = [];
            foreach ($old[$kind] as $f) {
                $byId[$f['id']] = $f;
            }
            $list = [];
            foreach (self::rows('fields_' . $kind) as $row) {
                $label = self::s($row, 'label', 60);
                if ($label === '') {
                    continue;
                }
                $id = self::s($row, 'id', 40);
                if (!isset($byId[$id])) {
                    $base = strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', strtr(self::s($row, 'new_id', 40) ?: $label, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue'])));
                    $id = trim($base, '_') ?: 'field';
                    $n = 2;
                    $try = $id;
                    while (in_array($try, $allIds, true)) {
                        $try = $id . '_' . $n++;
                    }
                    $id = $try;
                    $allIds[] = $id;
                }
                $type = in_array($row['type'] ?? '', ['number', 'text', 'select', 'checkbox', 'date'], true) ? $row['type'] : 'text';
                $list[] = [
                    'id' => $id,
                    'label' => $label,
                    'type' => $type,
                    'unit' => self::s($row, 'unit', 12),
                    'options' => $type === 'select' ? array_values(array_filter(array_map('trim', explode(',', self::s($row, 'options', 1000))))) : [],
                    'required' => !empty($row['required']),
                    'show_total' => $type === 'number' && !empty($row['show_total']),
                    'active' => !empty($row['active']),
                ];
            }
            // nie löschen, nur deaktivieren
            foreach ($byId as $id => $f) {
                if (!in_array($id, array_column($list, 'id'), true)) {
                    $f['active'] = false;
                    $list[] = $f;
                }
            }
            $new[$kind] = $list;
        }
        Settings::save('custom-fields', $new, 'Zusatzfelder: ' . self::diff($old, $new));
        return 'Zusatzfelder gespeichert.';
    }

    private static function saveList(string $key, string $labelKey, array $extra, string $title): string
    {
        $old = Settings::masterData();
        $existingIds = array_column($old[$key], 'id');
        $list = [];
        $isPerson = $key === 'personnel';
        foreach (self::rows($key) as $row) {
            if ($isPerson) {
                $p = MasterData::normalizePerson(['lastname' => self::s($row, 'lastname', 60), 'firstname' => self::s($row, 'firstname', 60), 'email' => self::s($row, 'email', 120)]);
                $label = $p['name'];
                if ($label === '' && $p['email'] === '') {
                    continue;
                }
                if ($p['lastname'] === '') {
                    return 'Personal nicht gespeichert: Nachname fehlt.';
                }
                if ($p['email'] !== '' && !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
                    return 'Personal nicht gespeichert: Ungültige E-Mail-Adresse bei ' . $label . '.';
                }
            } else {
                $label = self::s($row, $labelKey, 120);
                if ($label === '') {
                    continue;
                }
            }
            $id = self::s($row, 'id', 60);
            if (!in_array($id, $existingIds, true)) {
                $id = unique_id(slugify($label), array_merge($existingIds, array_column($list, 'id')));
            }
            $item = ['id' => $id, $labelKey => $label];
            foreach ($extra as $x) {
                $item[$x] = $isPerson ? $p[$x] : self::s($row, $x, $x === 'keywords' ? 500 : 60);
            }
            $item['active'] = !empty($row['active']);
            $list[] = $item;
        }
        foreach ($old[$key] as $o) {
            if (!in_array($o['id'], array_column($list, 'id'), true)) {
                $o['active'] = false;
                $list[] = $o;
            }
        }
        $new = $old;
        $new[$key] = $list;
        $active = count(array_filter($list, static fn ($x) => $x['active']));
        Settings::save('master-data', $new, $title . ': ' . $active . ' aktiv, ' . (count($list) - $active) . ' inaktiv');
        return $title . ' gespeichert.';
    }

    /** Textbausteine: echtes Löschen (anders als saveList). */
    private static function saveTextBlocks(): string
    {
        $old = Settings::masterData();
        $list = [];
        $ids = [];
        foreach (self::rows('text_blocks') as $row) {
            $name = self::s($row, 'name', 80);
            $text = self::s(['t' => str_replace("\r\n", "\n", (string) ($row['text'] ?? ''))], 't', 2000);
            if ($name === '' || $text === '') {
                continue;
            }
            $id = self::s($row, 'id', 60);
            if ($id === '' || in_array($id, $ids, true)) {
                $id = unique_id('tb-' . slugify($name), $ids);
            }
            $ids[] = $id;
            $list[] = ['id' => $id, 'name' => $name, 'group' => self::s($row, 'group', 60) ?: 'Allgemein', 'text' => $text, 'active' => !empty($row['active'])];
        }
        $new = $old;
        $new['text_blocks'] = $list;
        Settings::save('master-data', $new, 'Textbausteine: ' . count($list) . ' Einträge');
        return 'Textbausteine gespeichert.';
    }

    /** Wie Textbausteine: was in der Liste fehlt, ist gelöscht (Berichte behalten ihre Bezeichnung). */
    private static function saveOtherUnits(): string
    {
        $list = [];
        $seen = [];
        foreach (self::rows('other_units') as $row) {
            $label = self::s($row, 'label', 80);
            $key = mb_strtolower($label);
            if ($label === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $ids = array_column($list, 'id');
            $id = self::s($row, 'id', 60);
            if ($id === '' || in_array($id, $ids, true)) {
                $id = unique_id(slugify($label), $ids);
            }
            $list[] = ['id' => $id, 'label' => $label];
        }
        Settings::save('master-data', ['other_units' => $list] + Settings::masterData(), 'Weitere Einheiten: ' . count($list) . ' Einträge');
        return 'Weitere Einheiten gespeichert.';
    }

    private static function saveVehicles(): string
    {
        return self::saveList('vehicles', 'label', ['radio_call_sign', 'license_plate'], 'Fahrzeuge');
    }

    private static function saveMail(): string
    {
        $old = Settings::mail();
        $m = $old;
        $m['enabled'] = post_bool('enabled');
        $m['transport'] = post_str('transport') === 'file' ? 'file' : 'smtp';
        $rcpt = preg_split('/[\s,;]+/', post_str('recipients')) ?: [];
        $m['recipients'] = array_values(array_filter($rcpt, static fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)));
        $from = post_str('from_address');
        $m['from_address'] = ($from === '' || filter_var($from, FILTER_VALIDATE_EMAIL)) ? $from : $old['from_address'];
        $m['from_name'] = post_str('from_name') ?: 'EÜDOK';
        $m['smtp_host'] = post_str('smtp_host');
        $m['smtp_port'] = max(1, min(65535, (int) post_str('smtp_port', '587')));
        $m['smtp_security'] = in_array(post_str('smtp_security'), ['tls', 'ssl', 'none'], true) ? post_str('smtp_security') : 'tls';
        $m['smtp_user'] = post_str('smtp_user');
        $pw = (string) ($_POST['smtp_password'] ?? '');
        if ($pw !== '') {
            $m['smtp_password_enc'] = Crypto::encrypt($pw);
        } elseif (post_bool('smtp_password_clear')) {
            $m['smtp_password_enc'] = '';
        }
        $m['subject_template'] = post_str('subject_template') ?: Defaults::mail()['subject_template'];
        $audit = self::diff(array_diff_key($old, ['smtp_password_enc' => 1]), array_diff_key($m, ['smtp_password_enc' => 1]));
        if ($m['smtp_password_enc'] !== $old['smtp_password_enc']) {
            $audit .= ', SMTP-Passwort ersetzt';
        }
        Settings::save('mail', $m, 'Mailversand: ' . $audit);
        $msg = 'Mailversand gespeichert.';
        if ($m['enabled'] && !$m['recipients']) {
            $msg .= ' Achtung: keine gültige Empfängeradresse – es wird nichts versendet.';
        }
        return $msg;
    }

    private static function saveConfirmation(): string
    {
        $old = Confirmations::config();
        $c = $old;
        $cc = preg_split('/[\s,;]+/', post_str('cc'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($cc as $addr) {
            if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                return 'Einsatzbestätigung nicht gespeichert: Ungültige CC-Adresse „' . mb_substr($addr, 0, 120) . '“.';
            }
        }
        $c['cc'] = array_values(array_unique($cc));
        $c['subject'] = mb_substr(post_str('subject'), 0, 200);
        $c['body'] = mb_substr(trim(str_replace("\r\n", "\n", is_string($_POST['body'] ?? null) ? $_POST['body'] : '')), 0, 5000);
        // Bezeichnung und Standard der Vorlagen (Dateien/Seitenzahl ändern sich nur über Upload/Entfernen)
        $in = is_array($_POST['tpl'] ?? null) ? $_POST['tpl'] : [];
        foreach ($c['templates'] as &$t) {
            $label = is_array($in[$t['id']] ?? null) && is_string($in[$t['id']]['label'] ?? null) ? trim($in[$t['id']]['label']) : '';
            $t['label'] = $label !== '' ? mb_substr($label, 0, 80) : $t['label'];
        }
        unset($t);
        $def = post_str('default_template');
        if ($def !== '' && in_array($def, array_column($c['templates'], 'id'), true)) {
            $c['default_template'] = $def;
        }
        $pages = max([1, ...array_map(static fn ($t) => (int) ($t['pages'] ?? 1), $c['templates'])]); // Array-Form: max(1) ohne Vorlagen wäre ein TypeError
        $fields = [];
        foreach (self::rows('fields') as $row) {
            $text = self::s($row, 'text', 300);
            if ($text === '') {
                continue; // leerer Text = Feld entfernt
            }
            $num = static function (string $k, float $min, float $max, float $def) use ($row): float {
                $v = str_replace(',', '.', trim((string) ($row[$k] ?? '')));
                return is_numeric($v) ? max($min, min($max, round((float) $v, 1))) : $def;
            };
            $fields[] = [
                'text' => $text,
                'page' => (int) $num('page', 1, $pages, 1),
                'x' => $num('x', 0, 1000, 20),
                'y' => $num('y', 0, 1000, 20),
                'w' => $num('w', 0, 1000, 0),
                'size' => $num('size', 4, 72, 11),
                'bold' => !empty($row['bold']),
                'align' => in_array($row['align'] ?? '', ['L', 'C', 'R'], true) ? $row['align'] : 'L',
                'lines' => (int) $num('lines', 1, 20, 1),
            ];
        }
        $c['fields'] = $fields;
        Settings::save('confirmation', $c, 'Einsatzbestätigung: ' . self::diff($old, $c));
        return 'Einsatzbestätigung gespeichert.';
    }

    /** Vorlage hochladen (zusätzlich zu den vorhandenen): max. 5 MB, beginnt mit %PDF, FPDI muss sie lesen können. */
    public static function uploadConfirmationTemplate(): string
    {
        $up = self::checkUpload();
        if (is_string($up)) {
            return $up;
        }
        [$tmp, $name] = $up;
        try {
            $pages = Confirmations::templatePages($tmp);
        } catch (\Throwable $e) {
            Log::warning('settings', 'template_rejected', 'Vorlage nicht lesbar: ' . $e->getMessage(), ['name' => $name]);
            return 'Vorlage nicht gespeichert: Vorlage kann nicht gelesen werden. Bitte in Word beim PDF-Export ‚PDF/A-kompatibel‘ aktivieren oder als PDF 1.4 speichern.';
        }
        $id = 'v' . bin2hex(random_bytes(4));
        $file = 'templates/einsatzbestaetigung_' . $id . '.pdf';
        $target = Storage::path($file);
        Storage::ensureDir(dirname($target));
        if (!move_uploaded_file($tmp, $target)) {
            return 'Vorlage nicht gespeichert: Datei konnte nicht abgelegt werden.';
        }
        $label = mb_substr(trim(post_str('label')) ?: (string) preg_replace('/\.pdf$/i', '', $name), 0, 80);
        $c = Confirmations::config();
        $c['templates'][] = ['id' => $id, 'label' => $label, 'file' => $file, 'name' => $name, 'pages' => $pages, 'uploaded_at' => now_iso()];
        $c['default_template'] = $c['default_template'] ?: $id;
        Settings::save('confirmation', $c, 'Einsatzbestätigung: Vorlage „' . $label . '“ hochgeladen (' . $name . ', ' . $pages . ' S.)');
        return 'Vorlage „' . $label . '“ gespeichert (' . $pages . ($pages === 1 ? ' Seite' : ' Seiten') . ').';
    }

    /**
     * Upload-Grenze und PDF-Prüfung für Vorlagen.
     * @return array{0: string, 1: string}|string [temporäre Datei, Originalname] oder Fehlermeldung
     */
    private static function checkUpload(): array|string
    {
        $f = $_FILES['template'] ?? null;
        $err = is_array($f) ? (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($err === UPLOAD_ERR_OK && (int) $f['size'] > Confirmations::MAX_UPLOAD)) {
            return 'Vorlage nicht gespeichert: Datei zu groß (max. 5 MB).';
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            return 'Vorlage nicht gespeichert: keine Datei empfangen.';
        }
        $tmp = (string) $f['tmp_name'];
        $mime = class_exists(\finfo::class) ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) : 'application/pdf';
        if (!str_starts_with((string) file_get_contents($tmp, false, null, 0, 5), '%PDF-') || $mime !== 'application/pdf') {
            return 'Vorlage nicht gespeichert: Die Datei ist kein PDF.';
        }
        return [$tmp, mb_substr(basename((string) $f['name']), 0, 120)];
    }

    /** Neue Vorlage oder (mit id) PDF austauschen; dabei Zuordnungen so weit wie eindeutig übernehmen. */
    public static function uploadSupplementTemplate(): string
    {
        $up = self::checkUpload();
        if (is_string($up)) {
            return $up;
        }
        [$tmp, $name] = $up;
        $raw = (string) file_get_contents($tmp);
        try {
            $info = PdfForm::read($raw);
            if (!$info['elements']) {
                Confirmations::templatePages($tmp); // ohne Formularfelder muss FPDI die Seiten importieren können
            }
        } catch (PdfFormException $e) {
            Log::warning('settings', 'template_rejected', 'Vorlage abgelehnt: ' . $e->getMessage(), ['name' => $name]);
            return 'Vorlage nicht gespeichert: ' . $e->getMessage();
        } catch (\Throwable $e) {
            Log::warning('settings', 'template_rejected', 'Vorlage nicht lesbar', ['name' => $name]);
            return 'Vorlage nicht gespeichert: Die PDF-Datei kann nicht gelesen werden.';
        }
        $c = Settings::get('supplements');
        $index = null;
        foreach ($c['templates'] as $i => $t) {
            if ($t['id'] === post_str('id')) {
                $index = $i;
            }
        }
        $old = $index === null ? null : $c['templates'][$index];
        $id = $old['id'] ?? 'z' . bin2hex(random_bytes(4));
        $file = 'templates/zusatzprotokoll_' . $id . '_' . bin2hex(random_bytes(3)) . '.pdf';
        Storage::ensureDir(dirname(Storage::path($file)));
        if (!move_uploaded_file($tmp, Storage::path($file))) {
            return 'Vorlage nicht gespeichert: Datei konnte nicht abgelegt werden.';
        }
        $label = $old['label'] ?? mb_substr(trim(post_str('label')) ?: (string) preg_replace('/\.pdf$/i', '', $name), 0, 80);
        $tpl = [
            'id' => $id,
            'label' => $label,
            'available' => $old['available'] ?? 'incident',
            'recipient' => $old['recipient'] ?? '',
            'file' => $file,
            'name' => $name,
            'uploaded_at' => now_iso(),
            'flatten' => !empty($old['flatten']),
            'pages' => $info['pages'],
            'elements' => $info['elements'],
            'fields' => $old ? Supplements::remapFields($old['elements'], $old['fields'], $info['elements']) : Supplements::suggestFields($info['elements']),
        ];
        $c['templates'][$index ?? count($c['templates'])] = $tpl;
        Settings::save('supplements', $c, 'Zusatzprotokolle: Vorlage „' . $label . '“ ' . ($old ? 'ausgetauscht' : 'hochgeladen') . ' (' . $name . ')');
        if ($old) {
            @unlink(Storage::path($old['file']));
        }
        $_SESSION['supp_template'] = $id;
        $n = count($info['elements']);
        $msg = 'Vorlage „' . $label . '“ gespeichert (' . ($n ? $n . ' Felder erkannt' : 'keine Formularfelder – bitte Felder von Hand anlegen') . ').';
        $pre = count(array_filter($info['elements'], static fn ($e) => $e['prefilled']));
        if ($pre) {
            $msg .= ' Achtung: ' . $pre . ($pre === 1 ? ' Feld ist' : ' Felder sind') . ' bereits ausgefüllt. Diese alten Werte bleiben im fertigen PDF auslesbar, auch wenn sie überschrieben werden. Am besten eine leere Vorlage hochladen.';
        }
        return $msg;
    }

    public static function removeSupplementTemplate(): string
    {
        $c = Settings::get('supplements');
        foreach ($c['templates'] as $i => $t) {
            if ($t['id'] === post_str('id')) {
                array_splice($c['templates'], $i, 1);
                @unlink(Storage::path($t['file']));
                Settings::save('supplements', $c, 'Zusatzprotokolle: Vorlage „' . $t['label'] . '“ entfernt');
                return 'Vorlage „' . $t['label'] . '“ entfernt. Bereits erstellte Protokolle bleiben erhalten.';
            }
        }
        return 'Vorlage nicht gefunden – nichts entfernt.';
    }

    private static function saveSupplements(): string
    {
        $c = Settings::get('supplements');
        $old = $c;
        foreach ($c['templates'] as $i => $t) {
            if ($t['id'] !== post_str('id')) {
                continue;
            }
            $rcpt = preg_split('/[\s,;]+/', post_str('recipient'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($rcpt as $a) {
                if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
                    return 'Zusatzprotokolle nicht gespeichert: Ungültige Empfängeradresse „' . mb_substr($a, 0, 120) . '“.';
                }
            }
            $t['label'] = mb_substr(post_str('label'), 0, 80) ?: $t['label'];
            $t['available'] = isset(Supplements::AVAILABLE[post_str('available')]) ? post_str('available') : $t['available'];
            $t['recipient'] = implode(', ', $rcpt);
            if ($t['elements']) {
                $t['flatten'] = !empty($_POST['flatten']);
            }
            [$t['fields'], $unsent] = self::supplementFields($t);
            $c['templates'][$i] = $t;
            $_SESSION['supp_template'] = $t['id'];
            Settings::save('supplements', $c, 'Zusatzprotokolle: ' . $t['label'] . ' – ' . self::diff($old['templates'][$i], $t));
            return $unsent ? 'Änderungen an ' . $unsent . ' Feldern nicht gespeichert, sie bleiben wie bisher: Der Server nimmt nur ' . ini_get('max_input_vars') . ' Angaben auf einmal an (PHP-Einstellung max_input_vars). Alles andere ist gespeichert.' : 'Zusatzprotokoll gespeichert.';
        }
        return 'Vorlage nicht gefunden – nicht gespeichert.';
    }

    /**
     * Zuordnung aus dem Formular. Welche PDF-Elemente zu einem Feld gehören, kommt nie aus dem Formular.
     * PHP schneidet Formulare ab max_input_vars still ab: nicht oder unvollständig Gesendetes bleibt unverändert.
     * @return array{0: list<array>, 1: int} [Felder, Anzahl nicht gesendeter]
     */
    private static function supplementFields(array $t): array
    {
        $byKey = array_column($t['fields'], null, 'key');
        $elements = array_column($t['elements'], null, 'id');
        $pages = count($t['pages']);
        $unsent = $byKey;
        $out = [];
        foreach (self::rows('fields') as $row) {
            $label = self::s($row, 'text', 80);
            $key = self::s($row, 'key', 40);
            $f = $byKey[$key] ?? null;
            if (!isset($row['fixed'])) {
                continue; // letzte Angabe je Feld fehlt = hier abgeschnitten
            }
            unset($unsent[$key]);
            if (!$elements) {
                if ($label === '') {
                    continue; // leere Bezeichnung = Feld entfernt
                }
                $num = static function (string $k, float $min, float $max, float $def) use ($row): float {
                    $v = str_replace(',', '.', trim((string) ($row[$k] ?? '')));
                    return is_numeric($v) ? max($min, min($max, round((float) $v, 1))) : $def;
                };
                $f = [
                    'key' => $f['key'] ?? 'm' . bin2hex(random_bytes(4)),
                    'page' => (int) $num('page', 1, $pages, 1),
                    'x' => $num('x', 0, 1000, 20),
                    'y' => $num('y', 0, 1000, 20),
                    'w' => $num('w', 0, 1000, 0),
                    'size' => $num('size', 6, 72, 11),
                    'art' => 'text',
                ];
            } elseif (!$f) {
                continue;
            }
            $choice = isset($f['options']);
            $f['label'] = $label !== '' ? $label : $f['label'];
            if (!$choice && !isset($f['values'])) {
                $f['art'] = in_array($row['art'] ?? '', ['text', 'multi', 'date', 'time'], true) ? $row['art'] : $f['art'];
            }
            $source = self::s($row, 'source', 80);
            $f['source'] = isset(Supplements::sources($source)[$source]) && (!$choice || in_array($source, ['fill', 'fixed', 'empty'], true)) ? $source : 'fill';
            $f['required'] = !empty($row['required']);
            $f['fixed'] = mb_substr(trim(str_replace("\r\n", "\n", (string) ($row['fixed'] ?? ''))), 0, 1000);
            if ($choice) {
                $names = [];
                foreach ($f['options'] as $i => $o) {
                    $name = mb_substr(trim((string) (is_array($row['opt'] ?? null) ? ($row['opt'][$o['el']] ?? '') : '')), 0, 60) ?: $o['label'];
                    while (in_array($name, $names, true)) {
                        $name .= ' (2)'; // Auswahltexte müssen sich unterscheiden
                    }
                    $names[] = $f['options'][$i]['label'] = $name;
                }
                // Vorschlag aufheben: jedes Kästchen als eigene Auswahl
                if (!empty($row['split']) && count($f['options']) > 1) {
                    foreach ($f['options'] as $o) {
                        $out[] = ['key' => $f['key'] . '-' . $o['el'], 'label' => $o['label'], 'options' => [['el' => $o['el'], 'label' => 'Ja']], 'fixed' => '', 'required' => false, 'source' => 'fill'] + $f;
                    }
                    continue;
                }
            }
            $out[] = $f;
        }
        return [array_merge($out, array_values($unsent)), count($unsent)];
    }

    public static function removeConfirmationTemplate(): string
    {
        $c = Confirmations::config();
        $id = post_str('id');
        foreach ($c['templates'] as $i => $t) {
            if ($t['id'] !== $id) {
                continue;
            }
            unset($c['templates'][$i]);
            $c['templates'] = array_values($c['templates']);
            if (!array_filter($c['templates'], static fn ($o) => $o['file'] === $t['file'])) {
                @unlink(Storage::path($t['file']));
            }
            if ($c['default_template'] === $id) {
                $c['default_template'] = $c['templates'][0]['id'] ?? null;
            }
            Settings::save('confirmation', $c, 'Einsatzbestätigung: Vorlage „' . $t['label'] . '“ entfernt');
            return 'Vorlage „' . $t['label'] . '“ entfernt' . ($c['templates'] ? '.' : ' – es gilt das eingebaute Layout.');
        }
        return 'Vorlage nicht gefunden – nichts entfernt.';
    }

    private static function saveDivera(): string
    {
        $old = Settings::divera();
        $d = $old;
        $d['enabled'] = post_bool('enabled');
        $key = trim((string) ($_POST['api_key'] ?? ''));
        if ($key !== '') {
            $d['api_key_enc'] = Crypto::encrypt($key);
        } elseif (post_bool('api_key_clear')) {
            $d['api_key_enc'] = '';
        }
        $d['window_hours'] = max(1, min(168, (int) post_str('window_hours', '24')));
        $d['incident_enabled'] = post_bool('incident_enabled');
        $d['exercise_enabled'] = post_bool('exercise_enabled');
        $d['quick_entry_enabled'] = post_bool('quick_entry_enabled');
        $d['personnel_source'] = post_str('personnel_source') === 'divera' ? 'divera' : 'local';
        $d['vehicle_source'] = post_str('vehicle_source') === 'divera' ? 'divera' : 'local';
        unset($d['vehicles_from_divera']);
        $d['event_accept_counts'] = post_bool('event_accept_counts');
        $d['event_accept_ids'] = array_values(array_filter(array_map('trim', explode(',', post_str('event_accept_ids')))));
        $d['timeout_seconds'] = max(1, min(10, (int) post_str('timeout_seconds', '3')));
        $d['default_alert_source'] = [
            'incident' => post_str('default_alert_incident'),
            'exercise' => post_str('default_alert_exercise'),
        ];
        // Rückmeldestatus „war dabei“: ID und Bezeichnung speichern
        $labels = $_POST['status_label'] ?? [];
        $statuses = [];
        foreach ((array) ($_POST['attendance'] ?? []) as $sid) {
            $sid = (string) $sid;
            $statuses[] = ['id' => $sid, 'label' => is_array($labels) ? mb_substr(trim((string) ($labels[$sid] ?? '')), 0, 80) : ''];
        }
        // Antwortoptionen am Alarm („JA zur Drohne“) haben eigene IDs – frei eintragbar
        foreach (preg_split('/[\s,;]+/', post_str('attendance_extra')) ?: [] as $extra) {
            if ($extra !== '' && preg_match('/^\d{1,12}$/', $extra) && !in_array($extra, array_column($statuses, 'id'), true)) {
                $statuses[] = ['id' => $extra, 'label' => 'Antwort-ID ' . $extra];
            }
        }
        $d['attendance_statuses'] = $statuses;
        $audit = self::diff(array_diff_key($old, ['api_key_enc' => 1]), array_diff_key($d, ['api_key_enc' => 1]));
        if ($d['api_key_enc'] !== $old['api_key_enc']) {
            $audit .= ', API-Schlüssel ' . ($d['api_key_enc'] === '' ? 'entfernt' : 'ersetzt');
            @unlink(Storage::path('cache/divera-pull.json'));
        }
        Settings::save('divera', $d, 'Divera247: ' . $audit);
        return 'Divera247 gespeichert.';
    }

    private static function saveUsers(): string
    {
        // ganze Änderung unter derselben Sperre wie Auth::updateUser, mit frisch gelesener users.json
        return Storage::locked('users', static function (): string {
            Settings::clearCache();
            return self::saveUsersLocked();
        });
    }

    private static function saveUsersLocked(): string
    {
        $me = Auth::user();
        $all = Settings::get('users');
        $byId = [];
        foreach ($all['users'] as $u) {
            $byId[$u['id']] = $u;
        }
        $out = [];
        $notes = [];
        $revoke = []; // Widerruf gemerkter Geräte erst nach allen Prüfungen, sonst wirkt er auch bei „Nichts gespeichert“
        $rows = self::rows('users');
        // Passwort setzen/anlegen nur mit eigenem Passwort – sonst übernimmt eine fremde Admin-Sitzung beliebige Konten
        $setsPassword = array_filter($rows, static fn ($r) => (string) ($r['password'] ?? '') !== '') !== [];
        if ($setsPassword && !Auth::confirmPasswordLimited((string) ($_POST['confirm_password'] ?? ''))) {
            return 'Zum Setzen von Passwörtern bitte unten dein eigenes Passwort zur Bestätigung eingeben. Nichts gespeichert.';
        }
        foreach ($rows as $row) {
            $id = self::s($row, 'id', 20);
            $username = strtolower(self::s($row, 'username', 500)); // nicht kürzen – zu lange Namen bekommen eine klare Meldung
            $display = self::s($row, 'display_name', 80);
            $pw = (string) ($row['password'] ?? '');
            if ($username === '' && $display === '' && !isset($byId[$id])) {
                continue;
            }
            if ($err = Auth::usernameError($username)) {
                return $err . ' Nichts gespeichert.';
            }
            if (in_array($username, array_column($out, 'username'), true)) {
                return 'Benutzername „' . $username . '“ doppelt. Nichts gespeichert.';
            }
            if ($pw !== '' && mb_strlen($pw) < 10) {
                return 'Passwort für „' . $username . '“ zu kurz (mind. 10 Zeichen). Nichts gespeichert.';
            }
            $u = $byId[$id] ?? [
                'id' => bin2hex(random_bytes(6)),
                'password_hash' => '',
                'created_at' => now_iso(),
            ];
            if (!isset($byId[$id]) && $pw === '') {
                return 'Neuer Zugang „' . $username . '“ braucht ein Passwort. Nichts gespeichert.';
            }
            $u['username'] = $username;
            $u['display_name'] = $display ?: $username;
            $u['person_id'] = self::s($row, 'person_id', 60) ?: null;
            $u['can_manage_settings'] = !empty($row['can_manage_settings']);
            $u['can_view_analysis'] = !empty($row['can_view_analysis']);
            $u['can_use_supplements'] = !empty($row['can_use_supplements']);
            $u['active'] = !empty($row['active']);
            $mustChange = !empty($row['must_change_password']);
            if ($mustChange && empty($u['must_change_password'])) {
                $notes[] = 'Passwortwechsel verlangt ' . $username;
            }
            $u['must_change_password'] = $mustChange;
            $tfaRequired = !empty($row['tfa_required']);
            if ($tfaRequired !== !empty($u['tfa_required'])) {
                $notes[] = '2FA-Pflicht ' . ($tfaRequired ? 'an' : 'aus') . ' ' . $username;
            }
            $u['tfa_required'] = $tfaRequired;
            if ($u['id'] === $me['id']) {
                // sich selbst nicht aussperren
                $u['can_manage_settings'] = true;
                $u['active'] = true;
                $u['must_change_password'] = false;
            }
            if ($pw !== '') {
                $u['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
                $u['password_changed_at'] = now_iso();
                $u['sessions_invalid_before'] = time();
                // alle gemerkten Geräte abmelden; andere laufende Sitzungen enden über password_changed_at
                $revoke[] = $u['id'];
                if ($u['id'] === $me['id']) {
                    $_SESSION['login_at'] = time(); // eigene, gerade aktive Sitzung bleibt bestehen
                }
                $notes[] = 'Passwort ' . $username;
            }
            if (!$u['active'] && ($byId[$u['id']]['active'] ?? false)) {
                $revoke[] = $u['id'];
            }
            $out[] = $u;
        }
        foreach ($byId as $id => $u) {
            if (!in_array($id, array_column($out, 'id'), true)) {
                $u['active'] = false;
                $out[] = $u;
            }
        }
        $adminsTfa = post_bool('admins_require_tfa');
        if ($adminsTfa !== !empty($all['admins_require_tfa'])) {
            $notes[] = '2FA für alle Admins Pflicht: ' . ($adminsTfa ? 'an' : 'aus');
        }
        foreach (array_unique($revoke) as $rid) {
            Auth::revokeRememberTokens($rid);
        }
        Settings::save('users', ['users' => $out, 'admins_require_tfa' => $adminsTfa], 'Zugänge: ' . implode(', ', array_map(static fn ($u) => $u['username'] . ($u['active'] ? '' : ' (inaktiv)') . ($u['can_manage_settings'] ? ' [Einstellungen]' : '') . (!empty($u['can_view_analysis']) ? ' [Auswertungen]' : '') . (!empty($u['can_use_supplements']) ? ' [Zusatzprotokolle]' : ''), $out)) . ($notes ? ' · ' . implode(', ', $notes) : ''));
        return 'Zugänge gespeichert.';
    }
}
