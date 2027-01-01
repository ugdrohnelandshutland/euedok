<?php
declare(strict_types=1);

namespace Euedok;

use Mpdf\Mpdf;

/**
 * Zusatzprotokolle: hinterlegte PDF-Formulare aus einem abgeschlossenen Bericht ausfüllen.
 * Ablage: data/reports/<Jahr>/<Berichtsdatei>_supplements/ mit log.json und den PDF-Fassungen – bewusst ein
 * Unterordner, den weder der ZIP-Export noch Reports::rebuildIndex() erfasst. Der Bericht bleibt unverändert.
 */
final class Supplements
{
    public const AVAILABLE = ['incident' => 'Einsätzen', 'exercise' => 'Übungen', 'both' => 'Einsätzen und Übungen'];
    public const ARTS = ['text' => 'Text', 'multi' => 'Mehrzeilig', 'date' => 'Datum', 'time' => 'Uhrzeit', 'choice' => 'Auswahl'];
    public const SOURCES = [
        'fill' => 'Beim Ausfüllen',
        'fixed' => 'Fester Text',
        'empty' => 'Leer lassen',
        'date' => 'Bericht: Datum',
        'start' => 'Bericht: Beginn',
        'end' => 'Bericht: Ende',
        'location' => 'Bericht: Ort',
        'place' => 'Bericht: Ort ohne Straße',
        'street' => 'Bericht: Straße',
        'subject' => 'Bericht: Thema',
        'number' => 'Bericht: Berichtsnummer',
        'lead' => 'Bericht: Einheitsführer',
        'narrative' => 'Bericht: Maßnahmen',
        'type' => 'Bericht: Berichtsart',
        'duration' => 'Bericht: Einsatzdauer',
        'alert' => 'Bericht: Alarmierung durch',
        'people_count' => 'Bericht: Anzahl Personal',
        'people' => 'Bericht: Personal (Namen)',
        'vehicles' => 'Bericht: Fahrzeuge',
        'equipment' => 'Bericht: Geräte',
        'clear' => 'Divera: Einsatzbereit über Funk', // Status 1
        'returned' => 'Divera: Einsatzbereit auf Wache', // Status 2
        'vehicle' => 'Divera: Einsatz übernommen', // Status 3
        'arrived' => 'Divera: Ankunft am Einsatzort', // Status 4
        'unit' => 'Allgemein: Name der Feuerwehr',
        'today' => 'Allgemein: Heutiges Datum',
        'filler' => 'Allgemein: Ausgefüllt von',
    ];
    private const CUSTOM = 'cf:'; // Vorsatz der Zusatzfelder des Berichts

    /** Wählbare Inhalte samt Zusatzfeldern des Berichts; abgeschaltete Felder nur, wenn schon zugeordnet ($current). */
    public static function sources(string $current = ''): array
    {
        $out = self::SOURCES;
        foreach (Settings::customFields()['report'] ?? [] as $f) {
            if (!empty($f['active']) || $current === self::CUSTOM . $f['id']) {
                $out[self::CUSTOM . $f['id']] = 'Feld: ' . $f['label'];
            }
        }
        return $out;
    }

    /* ---------- Vorlagen ---------- */

    /** @return list<array> */
    public static function templates(): array
    {
        return array_values(array_filter(Settings::get('supplements')['templates'], static fn ($t) => is_array($t) && isset($t['id'], $t['file'])));
    }

    public static function template(mixed $id): ?array
    {
        foreach (self::templates() as $t) {
            if ($t['id'] === $id) {
                return $t;
            }
        }
        return null;
    }

    public static function allows(array $tpl, string $typeId): bool
    {
        return ($tpl['available'] ?? 'both') === 'both' || $tpl['available'] === $typeId;
    }

    /** @return list<array> für diese Berichtsart freigegebene Vorlagen */
    public static function forType(string $typeId): array
    {
        return array_values(array_filter(self::templates(), static fn ($t) => self::allows($t, $typeId)));
    }

    /**
     * Vorschlag für die Zuordnung: Textfelder einzeln, Kästchen einer Zeile (bzw. eines Optionsfelds) als eine Auswahl.
     * Bereits ausgefüllte Textfelder bleiben unangetastet („Leer lassen“).
     * @param list<array> $elements aus PdfForm::read
     * @return list<array>
     */
    public static function suggestFields(array $elements): array
    {
        $groups = [];
        foreach ($elements as $e) {
            if ($e['type'] === 'check') {
                foreach ($groups as $i => $g) {
                    $a = $g[0];
                    if ($a['type'] === 'check' && $a['page'] === $e['page']
                        && ($e['radio'] !== null ? $a['radio'] === $e['radio']
                            : $a['radio'] === null && abs(self::middle($a) - self::middle($e)) < 0.007)) {
                        $groups[$i][] = $e;
                        continue 2;
                    }
                }
            }
            $groups[] = [$e];
        }
        return array_map(static function (array $g): array {
            $e = $g[0];
            $field = ['key' => 'f' . $e['id'], 'label' => mb_substr($e['label'], 0, 80), 'art' => $e['multi'] ? 'multi' : 'text', 'source' => $e['prefilled'] ? 'empty' : 'fill', 'required' => false, 'fixed' => ''];
            if ($e['type'] === 'list') {
                return ['art' => 'choice', 'values' => $e['values']] + $field + ['el' => $e['id']];
            }
            if ($e['type'] === 'text') {
                return $field + ['el' => $e['id']];
            }
            usort($g, static fn ($a, $b) => $a['boxes'][0][1] <=> $b['boxes'][0][1]);
            $options = [];
            foreach ($g as $i => $o) {
                $options[] = ['el' => $o['id'], 'label' => count($g) === 1 ? 'Ja' : 'Möglichkeit ' . ($i + 1)];
            }
            return ['art' => 'choice', 'source' => 'fill'] + $field + ['options' => $options];
        }, $groups);
    }

    private static function middle(array $e): float
    {
        return $e['boxes'][0][2] + $e['boxes'][0][4] / 2;
    }

    /**
     * PDF ausgetauscht: Zuordnungen über Name plus Lage übernehmen, soweit eindeutig; Neues wird vorgeschlagen.
     * @return list<array>
     */
    public static function remapFields(array $oldElements, array $fields, array $newElements): array
    {
        if (!$newElements) {
            return array_values(array_filter($fields, static fn ($f) => isset($f['page']))); // nur von Hand angelegte
        }
        $map = [];
        $near = static fn (array $a, array $b, float $d) => $a['page'] === $b['page'] && abs($a['boxes'][0][1] - $b['boxes'][0][1]) < $d && abs($a['boxes'][0][2] - $b['boxes'][0][2]) < $d;
        foreach ($oldElements as $o) {
            $free = array_filter($newElements, static fn ($n) => $n['type'] === $o['type'] && !in_array($n['id'], $map, true));
            $hit = array_filter($free, static fn ($n) => $n['name'] === $o['name'] && $n['page'] === $o['page']);
            if (count($hit) !== 1) {
                $hit = array_filter($hit ?: $free, static fn ($n) => $near($o, $n, 0.008));
            }
            if (count($hit) === 1) {
                $map[$o['id']] = reset($hit)['id'];
            }
        }
        $out = [];
        foreach ($fields as $f) {
            if (isset($f['el'])) {
                if (!isset($map[$f['el']])) {
                    continue;
                }
                $f['el'] = $map[$f['el']];
                if (isset($f['values'])) {
                    $f['values'] = array_column($newElements, 'values', 'id')[$f['el']];
                }
            } else {
                $f['options'] = array_values(array_map(
                    static fn ($o) => ['el' => $map[$o['el']]] + $o,
                    array_filter($f['options'] ?? [], static fn ($o) => isset($map[$o['el']]))
                ));
                if (!$f['options']) {
                    continue;
                }
            }
            $out[] = $f;
        }
        $used = array_values($map);
        $rest = array_values(array_filter($newElements, static fn ($n) => !in_array($n['id'], $used, true)));
        foreach (self::suggestFields($rest) as $f) {
            $f['key'] .= 'n' . bin2hex(random_bytes(2)); // Schlüssel darf keinen übernommenen treffen
            $out[] = $f;
        }
        return $out;
    }

    /** Rahmen auf der Vorschau je Element: Seite und Anteile links/oben/Breite/Höhe (von Hand angelegte rechnet das Skript). */
    public static function boxes(array $tpl): array
    {
        $byId = array_column($tpl['elements'] ?? [], null, 'id');
        $out = [];
        foreach ($tpl['fields'] as $f) {
            if (isset($f['page'])) {
                continue;
            }
            foreach (isset($f['el']) ? [['el' => $f['el'], 'label' => null]] : $f['options'] as $o) {
                $e = $byId[$o['el']] ?? null;
                foreach ($e['boxes'] ?? [] as $b) {
                    $out[] = ['key' => $f['key'], 'opt' => $o['label'], 'page' => $b[0], 'box' => array_slice($b, 1), 'multi' => $e['multi'], 'size' => $e['size'] ?: 12, 'pre' => $e['prefilled'] || !empty($e['covered']), 'comb' => !empty($e['comb']) ? $e['max'] : 0];
                }
            }
        }
        return $out;
    }

    /* ---------- Werte ---------- */

    /** Vorbelegung aus dem Bericht bzw. fester Text. Felder mit „Leer lassen“ fehlen. */
    public static function initial(array $tpl, array $r): array
    {
        $r = Reports::sortLists($r);
        $lead = '';
        foreach ($r['personnel'] as $p) {
            if ($p['id'] === ($r['lead'] ?? null)) {
                $lead = $p['name'];
            }
        }
        $times = ['date' => (string) $r['start'], 'start' => (string) $r['start'], 'end' => (string) $r['end'], 'today' => date('Y-m-d')] + self::vehicleTimes($r);
        $days = ['date', 'today']; // Quellen, die ein Datum statt einer Uhrzeit meinen
        [$place, $street] = self::splitAddress((string) $r['location']);
        $texts = [
            'location' => (string) $r['location'],
            'place' => $place,
            'street' => $street,
            'subject' => (string) $r['subject'],
            'number' => (string) $r['report_number'],
            'lead' => $lead,
            'narrative' => (string) $r['narrative'],
            'type' => (string) $r['type']['label'],
            'alert' => (string) ($r['alert_source']['label'] ?? ''),
            'people_count' => (string) (count($r['personnel']) ?: ''),
            'unit' => (string) Settings::unit()['name'],
            'filler' => (string) (Auth::user()['display_name'] ?? ''),
        ];
        $lists = [
            'people' => array_column($r['personnel'], 'name'),
            'vehicles' => array_column($r['vehicles'] ?? [], 'label'),
            'equipment' => array_column($r['equipment'] ?? [], 'label'),
        ];
        $defs = ($r['field_definitions'] ?? []) + array_column(Settings::customFields()['report'] ?? [], null, 'id');
        foreach ((array) ($r['custom_fields'] ?? []) as $id => $v) {
            $src = self::CUSTOM . $id;
            if ($v && ($defs[$id]['type'] ?? '') === 'date') {
                $times[$src] = (string) $v;
                $days[] = $src;
            } else {
                $texts[$src] = Pdf::fieldText($defs[$id] ?? [], $v);
            }
        }
        $minutes = $r['duration_min'] ?? null;
        $out = [];
        foreach ($tpl['fields'] as $f) {
            $src = $f['source'];
            if ($src === 'empty') {
                continue;
            }
            $v = $src === 'fixed' ? (string) $f['fixed'] : ($texts[$src] ?? '');
            if (!empty($times[$src])) {
                $format = match ($f['art']) { 'date' => 'Y-m-d', 'time' => 'H:i', default => in_array($src, $days, true) ? 'd.m.Y' : 'H:i' };
                $v = date($format, (int) strtotime($times[$src]));
            }
            if (isset($lists[$src])) {
                $v = implode($f['art'] === 'multi' ? "\n" : '; ', $lists[$src]); // Namen enthalten Kommas
            } elseif ($src === 'duration' && $minutes !== null) {
                $v = $f['art'] === 'time' ? sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60) : fmt_duration($minutes);
            }
            $out[$f['key']] = self::clean($f, $v);
        }
        return $out;
    }

    /**
     * Zeiten über alle Fahrzeuge: frühestes Ausrücken, früheste Ankunft, letztes „einsatzklar“ und Einrücken. '' = nicht bekannt.
     * @return array{vehicle: string, arrived: string, clear: string, returned: string}
     */
    private static function vehicleTimes(array $r): array
    {
        $departed = $arrived = $clear = $returned = [];
        $known = false;
        foreach ($r['vehicles'] ?? [] as $v) {
            $t = Reports::plausibleStatusTimes($v, $r['start'], $r['end']);
            $out = $v['from'] ?? $t['departed'] ?? null;
            $known = $known || $out !== null;
            // ohne eigene Zeit gilt der Beginn – außer Divera kennt das Fahrzeug, aber nicht sein Ausrücken
            if ($out !== null || empty($v['status_times'])) {
                $departed[] = $out ?? (string) $r['start'];
            }
            if (isset($v['from']) || isset($v['to']) || !empty($v['status_times'])) {
                $returned[] = $v['to'] ?? null;
            }
            if (isset($t['arrived'])) {
                $arrived[] = $t['arrived'];
                $clear[] = $t['clear'] ?? null;
            }
        }
        return [
            'vehicle' => $known ? min($departed) : '',
            'arrived' => $arrived ? min($arrived) : '',
            // fehlt einem Fahrzeug vor Ort die Zeit, ist die letzte nicht bekannt
            'clear' => $clear && !in_array(null, $clear, true) ? max($clear) : '',
            'returned' => $returned && !in_array(null, $returned, true) ? max($returned) : '',
        ];
    }

    /**
     * „Ort“ des Berichts in Ort und Straße teilen. Nur eindeutige Fälle, sonst steht alles im Ort.
     * @return array{0: string, 1: string}
     */
    public static function splitAddress(string $location): array
    {
        $location = trim((string) preg_replace('/\s+/u', ' ', $location));
        $zip = '(?:D-)?\d{5} \p{L}';
        // „Hauptstraße 5 12345 Ort“ ohne Komma
        $parts = preg_split('/ ?[,;] ?/u', (string) preg_replace('/^([^,;]*\S) (?=' . $zip . ')/u', '$1, ', $location), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $street = array_filter($parts, static fn ($p) => !preg_match('/^' . $zip . '/u', $p) && self::isStreet($p));
        if (count($street) !== 1) {
            return [$location, ''];
        }
        $rest = array_diff_key($parts, $street);
        return [implode(', ', array_filter($rest, static fn ($p) => !in_array($p, ['Deutschland', 'Germany'], true))), (string) reset($street)];
    }

    private static function isStreet(string $p): bool
    {
        // Straßennummern, Kilometer und Gebäudeteile sind keine Hausnummern, Sport-/Parkplatz keine Straße
        if (preg_match('/\b(?:A|B|St|K|LA|BAB) ?\d+|\bkm\b|\b(?:Halle|Tor|Gebäude|Abschnitt|Ausfahrt|Gleis|Station) \d+|(?:sport|park|spiel|fest|rast|zelt|camping|golf|bolz)platz\b/iu', $p)) {
            return false;
        }
        return (bool) preg_match('/\p{L}.* \d{1,4} ?[a-z]?(?: ?[-\/+] ?\d{1,4} ?[a-z]?)?$|(?:straße|strasse|str\.?|weg|gasse|platz|allee)$/iu', $p);
    }

    /** Werte auf die Art des Felds bringen; Unpassendes (z. B. gestrichene Auswahl) wird leer. */
    private static function clean(array $f, mixed $v): string
    {
        $v = is_string($v) ? str_replace(["\r\n", "\r"], "\n", $v) : '';
        $v = trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $v));
        $date = static function (string $format) use ($v): string {
            $d = \DateTime::createFromFormat('!' . $format, $v);
            return $d && $d->format($format) === $v ? $v : '';
        };
        return match ($f['art']) {
            'date' => $date('Y-m-d'),
            'time' => $date('H:i'),
            'choice' => in_array($v, $f['values'] ?? array_column($f['options'] ?? [], 'label'), true) ? $v : '',
            'multi' => mb_substr($v, 0, 20000),
            default => mb_substr((string) preg_replace('/\s+/u', ' ', $v), 0, 500),
        };
    }

    /** Formulardaten → Werte aller sichtbaren Felder (auch zum Vorbelegen beim Korrigieren). */
    public static function values(array $tpl, mixed $in): array
    {
        $out = [];
        foreach ($tpl['fields'] as $f) {
            if ($f['source'] !== 'empty') {
                $out[$f['key']] = self::clean($f, is_array($in) ? ($in[$f['key']] ?? '') : '');
            }
        }
        return $out;
    }

    /** @return array<string,string> Feldschlüssel → Meldung */
    public static function missing(array $tpl, array $values): array
    {
        $errors = [];
        foreach ($tpl['fields'] as $f) {
            if ($f['source'] !== 'empty' && !empty($f['required']) && ($values[$f['key']] ?? '') === '') {
                $errors[$f['key']] = $f['art'] === 'choice' ? 'Bitte auswählen' : 'Bitte ausfüllen';
            }
        }
        return $errors;
    }

    private static function printed(array $f, string $v): string
    {
        return $f['art'] === 'date' && $v !== '' ? fmt_date($v) : $v;
    }

    /* ---------- PDF ---------- */

    /** @throws PdfFormException mit verständlicher Meldung; ->element = Element-id bzw. Index des Felds (von Hand) */
    public static function render(array $tpl, array $values): string
    {
        $path = Storage::path($tpl['file']);
        if (!is_file($path)) {
            throw new PdfFormException('Die Vorlage fehlt auf dem Server. Bitte in den Einstellungen neu hochladen.');
        }
        if (empty($tpl['elements'])) {
            return self::renderManual($path, $tpl, $values);
        }
        $pre = array_column($tpl['elements'], 'prefilled', 'id');
        $set = [];
        $flat = empty($tpl['flatten']) ? null : []; // nur was hier befüllt wird, wird fest übernommen
        foreach ($tpl['fields'] as $f) {
            if ($f['source'] === 'empty') {
                continue;
            }
            $v = (string) ($values[$f['key']] ?? '');
            if (isset($f['el'])) {
                $set[$f['el']] = self::printed($f, $v);
                if ($flat !== null && trim($set[$f['el']]) !== '') {
                    $flat[] = $f['el'];
                }
                continue;
            }
            // eine Auswahl kann aus mehreren PDF-Feldern bestehen
            if ($flat !== null && $v !== '') {
                array_push($flat, ...array_column($f['options'], 'el'));
            }
            foreach ($f['options'] as $o) {
                if ($v !== '' || !empty($pre[$o['el']])) {
                    $set[$o['el']] = $v === $o['label'];
                }
            }
        }
        return PdfForm::fill((string) file_get_contents($path), $set, $flat);
    }

    /** PDF ohne Formularfelder: Text an die hinterlegten Positionen (wie Einsatzbestätigungen). */
    private static function renderManual(string $path, array $tpl, array $values): string
    {
        return Confirmations::stamp($path, (string) $tpl['label'], static function (Mpdf $m, int $page, array $size) use ($tpl, $values): void {
            foreach ($tpl['fields'] as $i => $f) {
                $text = $f['source'] === 'empty' ? '' : self::printed($f, (string) ($values[$f['key']] ?? ''));
                if ((int) ($f['page'] ?? 0) !== $page || $text === '') {
                    continue;
                }
                $multi = $f['art'] === 'multi';
                $w = (float) $f['w'] > 0 ? (float) $f['w'] : max(5.0, (float) $size['width'] - (float) $f['x'] - 5);
                $pt = (float) $f['size'];
                while (true) {
                    $lines = $multi ? max(2, (int) (((float) $size['height'] - (float) $f['y']) / ($pt * 0.3528 * 1.25))) : 1;
                    $m->SetFont('dejavusans', '', $pt);
                    if (Confirmations::fits($m, $text, $w, $lines)) {
                        break;
                    }
                    if ($pt <= 6) {
                        throw new PdfFormException('Der Text ist auch in kleinster Schrift zu lang für dieses Feld. Bitte kürzen.', $i);
                    }
                    $pt = max(6.0, $pt - 0.5);
                }
                Confirmations::field($m, ['x' => $f['x'], 'y' => $f['y'], 'w' => $w, 'size' => $pt, 'lines' => $lines, 'bold' => false, 'align' => 'L'], $text);
            }
        });
    }

    /** Fehler beim Erzeugen dem Feld zuordnen. */
    public static function errorKey(array $tpl, ?int $element): ?string
    {
        if ($element === null) {
            return null;
        }
        if (empty($tpl['elements'])) {
            return $tpl['fields'][$element]['key'] ?? null;
        }
        foreach ($tpl['fields'] as $f) {
            if (($f['el'] ?? null) === $element) {
                return $f['key'];
            }
        }
        return null;
    }

    /* ---------- Fassungen ---------- */

    private static function dir(array $meta): string
    {
        return 'reports/' . $meta['file'] . '_supplements';
    }

    /** @return list<array> alle Fassungen (älteste zuerst) */
    public static function entries(array $meta): array
    {
        $log = Storage::read(self::dir($meta) . '/log.json', []);
        return is_array($log) ? array_values(array_filter($log, 'is_array')) : [];
    }

    /** Neueste Fassung einer Vorlage oder null. */
    public static function latest(array $meta, string $templateId): ?array
    {
        $hit = array_filter(self::entries($meta), static fn ($e) => $e['template_id'] === $templateId);
        return $hit ? end($hit) : null;
    }

    public static function entry(array $meta, string $file): ?array
    {
        foreach (self::entries($meta) as $e) {
            if ($e['file'] === $file) {
                return $e;
            }
        }
        return null;
    }

    /** Vollständiger Pfad – nur für Dateien, die im Protokoll dieses Berichts stehen; sonst null. */
    public static function filePath(array $meta, string $file): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+\.pdf$/', $file) || !self::entry($meta, $file)) {
            return null;
        }
        $path = Storage::path(self::dir($meta) . '/' . $file);
        return is_file($path) ? $path : null;
    }

    /** Neue Fassung ablegen; vorhandene Dateien werden nie überschrieben. */
    public static function store(string $number, array $meta, array $tpl, array $values, string $pdf, array $actor): array
    {
        $entry = Storage::locked('supp-' . $number, static function () use ($number, $meta, $tpl, $values, $pdf, $actor) {
            $log = self::entries($meta);
            $versions = array_column(array_filter($log, static fn ($e) => $e['template_id'] === $tpl['id']), 'version');
            $base = (ascii_name(str_replace(' ', '_', (string) $tpl['label'])) ?: 'Protokoll') . '_' . ascii_name($number);
            $n = 1;
            do {
                $file = $base . ($n > 1 ? '_' . $n : '') . '.pdf';
                $n++;
            } while (is_file(Storage::path(self::dir($meta) . '/' . $file)));
            Storage::writeRaw(self::dir($meta) . '/' . $file, $pdf);
            $entry = [
                'version' => 1 + max([0, ...$versions]),
                'template_id' => $tpl['id'],
                'template_label' => $tpl['label'],
                'values' => $values,
                'file' => $file,
                'created_at' => now_iso(),
                'by' => $actor['by'],
                'by_name' => $actor['by_name'] ?? $actor['by'],
                'sent' => [],
            ];
            $log[] = $entry;
            Storage::write(self::dir($meta) . '/log.json', $log);
            return $entry;
        });
        // Systemprotokoll: nie Eingaben
        Log::info('report', 'supplement_created', $number . ': ' . $tpl['label'] . ', Fassung ' . $entry['version'], ['by' => $actor['by']]);
        return $entry;
    }

    /* ---------- Versand ---------- */

    /** @return array{0: list<string>, 1: string, 2: ?string} [Empfänger, Betreff, Fehler] */
    public static function checkMail(mixed $to, mixed $subject): array
    {
        $list = preg_split('/[\s,;]+/', is_string($to) ? $to : '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $subject = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', is_string($subject) ? $subject : '')), 0, 200);
        $bad = array_filter($list, static fn ($a) => !filter_var($a, FILTER_VALIDATE_EMAIL));
        $error = !$list || $bad || count($list) > 5 ? 'Bitte eine gültige Empfängeradresse angeben (höchstens 5).' : ($subject === '' ? 'Bitte einen Betreff angeben.' : null);
        return [$list, $subject, $error];
    }

    /** Eine Fassung aus dem Protokoll per Mail senden. @return array{success: bool, error?: string} */
    public static function send(string $number, array $meta, string $file, array $to, string $subject, array $actor): array
    {
        $entry = self::entry($meta, $file);
        $path = self::filePath($meta, $file);
        if (!$entry || $path === null) {
            return ['success' => false, 'error' => 'Protokoll nicht gefunden.'];
        }
        if (empty(Settings::mail()['enabled'])) {
            return ['success' => false, 'error' => 'Der Mailversand ist ausgeschaltet.'];
        }
        $body = "Hallo,\n\nanbei das Dokument „" . $entry['template_label'] . '“ zum Bericht ' . $number . ".\n\n" . (string) Settings::unit()['name'];
        $res = Mailer::sendText($to, $subject, $body, [], [$path => $file], true);
        Storage::locked('supp-' . $number, static function () use ($meta, $file, $to, $res, $actor) {
            $log = self::entries($meta);
            foreach ($log as &$e) {
                if ($e['file'] === $file) {
                    $e['sent'][] = ['at' => now_iso(), 'to' => $to, 'success' => $res['success'], 'by' => $actor['by']];
                }
            }
            unset($e);
            Storage::write(self::dir($meta) . '/log.json', $log);
        });
        Log::info('report', 'supplement_sent', $number . ': ' . $entry['template_label'] . ', Fassung ' . $entry['version'] . ' an ' . implode(', ', $to), ['ok' => $res['success'], 'by' => $actor['by']]);
        return $res;
    }
}
