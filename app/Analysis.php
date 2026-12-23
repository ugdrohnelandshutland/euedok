<?php
declare(strict_types=1);

namespace Euedok;

/**
 * Auswertungen (KONZEPT.md §6): eine Datengrundlage, eine Liste, je Auswertung eine Berechnung.
 *
 * Gezählt werden nur abgeschlossene Berichte (die JSON-Datei ist stets die neueste Revision), ein Bericht
 * zählt nach seinem Beginn. Gerechnet wird in Minuten, formatiert erst bei der Ausgabe.
 *
 * Jede Berechnung liefert ['tables' => [...], 'kpis' => [...], 'chart' => ?]. Tabelle:
 *   title, columns [[Bezeichnung, Typ]], rows [['c' => Werte, 'href' => ?]], foot [Werte-Zeilen]
 * Typen: text, int, number, duration (Minuten), date, datetime, percent (0–100).
 * Bildschirm, PDF und Excel stellen diese Tabellen dar, ohne die Auswertung zu kennen.
 *
 * Neue Auswertung: Eintrag in LIST, gleichnamige Methode, Test in tools/selftest-analysis.php.
 */
final class Analysis
{
    /**
     * filters: 'field' => 'person'|'vehicle' („nur mit Wert in …“), 'person' => Personenauswahl
     * sort: Tabelle sortierbar · formats: angebotene Exporte
     */
    public const LIST = [
        'overview' => ['title' => 'Jahresübersicht', 'text' => 'Kennzahlen, Verteilung nach Schlagwort, Verlauf über die Monate.'],
        'personnel' => ['title' => 'Personal', 'text' => 'Teilnahmen und Stunden je Person.', 'sort' => true, 'field' => 'person'],
        'vehicles' => ['title' => 'Fahrzeuge', 'text' => 'Einsätze, Dauer und Werte je Fahrzeug.', 'sort' => true, 'field' => 'vehicle'],
        'equipment' => ['title' => 'Geräte', 'text' => 'Wie oft und wann zuletzt ein Gerät eingesetzt war.', 'sort' => true],
        'person' => ['title' => 'Einzelnachweis', 'text' => 'Alle Berichte einer Person mit Zeiten und Werten.', 'sort' => true, 'person' => true],
        'raw' => ['title' => 'Rohdaten', 'text' => 'Drei Tabellenblätter (Berichte, Personal, Fahrzeuge) zum Weiterverarbeiten, z. B. mit Pivot-Tabellen.', 'formats' => ['xlsx']],
    ];

    /** Sammelgruppe für Themen ohne Treffer */
    public const OTHER = 'Sonstiges';

    public const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const PLURAL = ['incident' => 'Einsätze', 'exercise' => 'Übungen'];

    public static function formats(string $name): array
    {
        return self::LIST[$name]['formats'] ?? ['pdf', 'xlsx'];
    }

    /* ---------- Datengrundlage ---------- */

    /** Alle abgeschlossenen Berichte. shortcut: liest je Aufruf jede Datei; bei Tausenden Berichten einen Zwischenspeicher ergänzen. */
    public static function reports(): array
    {
        $out = [];
        foreach (array_keys(Reports::index()) as $number) {
            $r = Reports::load((string) $number);
            if ($r && ($r['status'] ?? '') === 'closed') {
                $out[] = $r;
            }
        }
        return $out;
    }

    /**
     * @param array $reports abgeschlossene oder beliebige Berichte (Entwürfe werden hier verworfen)
     * @param array $setup ['types' => Berichtsarten, 'fields' => custom-fields, 'groups' => aktive Schlagwort-Gruppen, 'names' => ['person'|'vehicle'|'equipment' => fn(id): ?string]]
     * @param array $query Anfrage-Parameter (ungeprüft)
     */
    public static function context(array $reports, array $setup, array $query): array
    {
        $str = static fn (string $k): string => is_string($query[$k] ?? null) ? $query[$k] : '';
        $reports = array_values(array_filter($reports, static fn ($r) => ($r['status'] ?? '') === 'closed' && !empty($r['start'])));
        usort($reports, static fn ($a, $b) => strcmp($a['start'], $b['start']) ?: strnatcmp($a['report_number'], $b['report_number']));

        $types = [];
        foreach ($setup['types'] as $t) {
            $types[$t['id']] = $t['label'];
        }
        $years = [];
        foreach ($reports as $r) {
            $types[$r['type']['id']] ??= $r['type']['label'];
            $years[(int) substr($r['start'], 0, 4)] = true;
        }
        $years[(int) date('Y')] = true;
        krsort($years);

        /* Filter */
        $date = static function (string $v): string {
            $d = \DateTime::createFromFormat('!Y-m-d', $v);
            return $d && $d->format('Y-m-d') === $v ? $v : '';
        };
        $custom = $str('year') === 'custom';
        $year = preg_match('/^(19|20)\d{2}$/', $str('year')) ? (int) $str('year') : (int) date('Y');
        // „Von – bis“ frisch gewählt: mit dem laufenden Jahr vorbelegen
        $given = $custom && (isset($query['from']) || isset($query['to']));
        $from = $given ? $date($str('from')) : $year . '-01-01';
        $to = $given ? $date($str('to')) : $year . '-12-31';
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $type = isset($types[$str('type')]) ? $str('type') : '';

        $selected = array_values(array_filter($reports, static function ($r) use ($from, $to, $type) {
            $day = substr($r['start'], 0, 10);
            return ($from === '' || $day >= $from) && ($to === '' || $day <= $to) && ($type === '' || $r['type']['id'] === $type);
        }));

        /* Neueste Namen: aus allen Berichten (aufsteigend, der letzte gewinnt), Stammdaten haben Vorrang */
        $names = ['person' => [], 'vehicle' => [], 'equipment' => []];
        foreach ($reports as $r) {
            foreach ($r['personnel'] ?? [] as $p) {
                $names['person'][self::personKey($p)] = $p['name'] . (!empty($p['guest']) ? ' (Gast)' : '');
            }
            foreach ($r['vehicles'] ?? [] as $v) {
                $names['vehicle'][$v['id']] = $v['label'];
            }
            foreach ($r['equipment'] ?? [] as $q) {
                $names['equipment'][$q['id']] = $q['label'];
            }
        }
        foreach ($names as $kind => $list) {
            $current = $setup['names'][$kind] ?? null;
            foreach ($current ? $list : [] as $id => $name) {
                if ($kind !== 'person' || !str_starts_with((string) $id, 'guest-')) {
                    $names[$kind][$id] = $current((string) $id) ?? $name;
                }
            }
            // gleiche Namen mit verschiedenen Kennungen unterscheidbar machen
            $count = array_count_values($names[$kind]);
            foreach ($names[$kind] as $id => $name) {
                if ($count[$name] > 1) {
                    $names[$kind][$id] = $name . ' (#' . $id . ')';
                }
            }
        }
        uasort($names['person'], [self::class, 'compareText']);

        $person = $str('person');

        return [
            'reports' => $selected,
            'types' => $types,
            'groups' => $setup['groups'] ?? [],
            'names' => $names,
            'years' => array_keys($years),
            'custom' => $custom,
            'year' => $year,
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'person' => isset($names['person'][$person]) ? $person : '',
            'field' => $str('field'),
            'sort' => $str('sort'), // Spaltenname: Nummern verschieben sich mit Art und Zeitraum
            'dir' => $str('dir') === 'desc' ? 'desc' : 'asc',
            'fields' => ['person' => self::fields('person', $selected, $setup), 'vehicle' => self::fields('vehicle', $selected, $setup)],
        ];
    }

    /** Kennung für die Zusammenfassung: Person-id; Gäste haben je Bericht eine neue Kennung → über den Namen (ohne Namen in der Adresse) */
    public static function personKey(array $p): string
    {
        return !empty($p['guest']) || Reports::isGuestId((string) $p['id'])
            ? 'guest-' . substr(sha1(mb_strtolower(trim($p['name']))), 0, 12)
            : (string) $p['id'];
    }

    /**
     * Felder, die im Zeitraum in mindestens einem Bericht vorkommen. Bezeichnung aus den aktuellen
     * Einstellungen, bei gelöschten Feldern aus field_definitions des (neuesten) Berichts.
     * @return array<string, array{label: string, type: string}>
     */
    private static function fields(string $kind, array $reports, array $setup): array
    {
        $current = [];
        foreach ($setup['fields'][$kind] ?? [] as $f) {
            $current[$f['id']] = $f;
        }
        $found = [];
        $old = [];
        $numeric = [];
        foreach ($reports as $r) {
            foreach ($r[$kind === 'person' ? 'personnel' : 'vehicles'] ?? [] as $x) {
                foreach ($x['fields'] ?? [] as $id => $v) {
                    $found[$id] = true;
                    $old[$id] = $r['field_definitions'][$id] ?? $old[$id] ?? [];
                    $numeric[$id] = ($numeric[$id] ?? false) || is_int($v) || is_float($v);
                }
            }
        }
        $out = [];
        // Reihenfolge wie in den Einstellungen, gelöschte Felder hinten
        foreach (array_keys(array_intersect_key($current, $found) + $found) as $id) {
            $d = $current[$id] ?? $old[$id];
            $unit = (string) ($d['unit'] ?? '');
            $out[(string) $id] = [
                'label' => (string) ($d['label'] ?? $id) . ($unit !== '' ? ' (' . $unit . ')' : ''),
                'type' => (string) ($d['type'] ?? ($numeric[$id] ? 'number' : 'text')),
            ];
        }
        return $out;
    }

    public static function numberFields(array $ctx, string $kind): array
    {
        return array_filter($ctx['fields'][$kind], static fn ($f) => $f['type'] === 'number');
    }

    /** Minuten zwischen zwei Zeitpunkten (lokale Zeit, Zeitumstellung berücksichtigt); 0 ohne Angabe */
    public static function minutes(?string $from, ?string $to): int
    {
        return $from && $to ? max(0, (int) round((strtotime($to) - strtotime($from)) / 60)) : 0;
    }

    /** Stunden einer Person bzw. eines Fahrzeugs: abweichende Zeit, fehlende Seite = Beginn/Ende des Berichts */
    private static function own(array $x, array $r): int
    {
        return self::minutes($x['from'] ?? $r['start'], $x['to'] ?? $r['end'] ?? null);
    }

    private static function duration(array $r): int
    {
        return self::minutes($r['start'], $r['end'] ?? null);
    }

    /* ---------- Ausführen ---------- */

    public static function run(string $name, array $ctx): array
    {
        $result = [self::class, $name]($ctx) + ['tables' => [], 'kpis' => [], 'chart' => null];
        if (!empty(self::LIST[$name]['sort'])) {
            foreach ($result['tables'] as &$t) {
                $col = array_search($ctx['sort'], array_column($t['columns'], 0), true);
                if ($col !== false) {
                    $t['rows'] = self::sortRows($t['rows'], $col, $ctx['dir']);
                }
            }
        }
        return $result;
    }

    private static function sortRows(array $rows, int $col, string $dir): array
    {
        usort($rows, static function ($a, $b) use ($col, $dir) {
            $x = $a['c'][$col];
            $y = $b['c'][$col];
            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null); // leere Werte immer unten
            }
            $c = is_string($x) && is_string($y) ? self::compareText($x, $y) : $x <=> $y;
            return $dir === 'desc' ? -$c : $c;
        });
        return $rows;
    }

    public static function compareText(string $a, string $b): int
    {
        static $coll = null;
        $coll ??= class_exists('\Collator') ? new \Collator('de_DE') : false;
        if ($coll) {
            $coll->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
            return (int) $coll->compare($a, $b);
        }
        $fold = static fn (string $s): string => strtr(mb_strtolower($s), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']);
        return strnatcmp($fold($a), $fold($b));
    }

    private static function rows(array $cells, array $hrefs = []): array
    {
        return array_map(static fn ($k, $c) => ['c' => $c, 'href' => $hrefs[$k] ?? null], array_keys($cells), array_values($cells));
    }

    private static function table(string $title, array $columns, array $rows, array $foot = [], array $extra = []): array
    {
        return ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'foot' => $rows ? $foot : []] + $extra;
    }

    /** Spalten je Berichtsart: Einsatz und Übung immer, weitere nur mit Berichten */
    private static function typeColumns(array $ctx): array
    {
        $used = array_column(array_column($ctx['reports'], 'type'), 'id', 'id');
        $out = [];
        foreach ($ctx['types'] as $id => $label) {
            if ($ctx['type'] !== '' ? $id === $ctx['type'] : (isset(self::PLURAL[$id]) || isset($used[$id]))) {
                $out[$id] = self::PLURAL[$id] ?? $label;
            }
        }
        return $out;
    }

    private static function sum(array $rows, int $col): int|float
    {
        return array_sum(array_map(static fn ($r) => $r[$col] ?? 0, $rows));
    }

    private static function avg(int|float $sum, int $n): ?float
    {
        return $n ? round($sum / $n, 1) : null;
    }

    /** Spalte für ein eigenes Feld */
    private static function fieldColumn(array $f): array
    {
        return [$f['label'], in_array($f['type'], ['number', 'date'], true) ? $f['type'] : 'text'];
    }

    private static function fieldValue(array $f, mixed $v): string|int|float|null
    {
        return $v === null || $v === '' ? null : match ($f['type']) {
            'number' => is_numeric($v) ? $v + 0 : null,
            'checkbox' => $v ? 'ja' : 'nein',
            default => is_scalar($v) ? (string) $v : null,
        };
    }

    /** Name der ersten Gruppe, deren Suchwort im Thema vorkommt (Groß-/Kleinschreibung egal), sonst OTHER */
    public static function subjectGroup(string $subject, array $groups): string
    {
        $subject = mb_strtolower($subject);
        foreach ($groups as $g) {
            $words = trim($g['keywords'] ?? '', ' ,') !== '' ? $g['keywords'] : $g['label'];
            foreach (explode(',', mb_strtolower($words)) as $w) {
                if (trim($w) !== '' && str_contains($subject, trim($w))) {
                    return $g['label'];
                }
            }
        }
        return self::OTHER;
    }

    /* ---------- A1 Jahresübersicht ---------- */

    private static function overview(array $ctx): array
    {
        $reports = $ctx['reports'];
        if (!$reports) {
            return [];
        }
        $typeCols = self::typeColumns($ctx);
        $hours = static fn (array $r): int => array_sum(array_map(static fn ($p) => self::own($p, $r), $r['personnel'] ?? []));
        $count = count($reports);
        $duration = array_sum(array_map([self::class, 'duration'], $reports));
        $personMinutes = array_sum(array_map($hours, $reports));

        // Reihenfolge wie in den Einstellungen, Sammelgruppe zuletzt
        $groups = array_fill_keys([...array_column($ctx['groups'], 'label'), self::OTHER], null);
        // „2026-03“ bei mehreren Jahren im Zeitraum, sonst nur der Monat
        $months = [];
        $multiYear = substr($reports[0]['start'], 0, 4) !== substr($reports[$count - 1]['start'], 0, 4);
        if (!$multiYear) {
            foreach (self::MONTHS as $i => $m) {
                $months[$i] = ['label' => $m, 'short' => $m, 'types' => [], 'duration' => 0, 'minutes' => 0];
            }
        }
        foreach ($reports as $r) {
            $type = $r['type']['id'];
            $key = self::subjectGroup((string) ($r['subject'] ?? ''), $ctx['groups']);
            $g = $groups[$key] ?? ['count' => 0, 'duration' => 0, 'minutes' => 0, 'people' => 0];
            $g['count']++;
            $g['duration'] += self::duration($r);
            $g['minutes'] += $hours($r);
            $g['people'] += count($r['personnel'] ?? []);
            $groups[$key] = $g;

            $m = (int) substr($r['start'], 5, 2) - 1;
            $mk = $multiYear ? substr($r['start'], 0, 7) : $m;
            $months[$mk] ??= ['label' => self::MONTHS[$m] . ' ' . substr($r['start'], 0, 4), 'short' => sprintf('%02d/%s', $m + 1, substr($r['start'], 2, 2)), 'types' => [], 'duration' => 0, 'minutes' => 0];
            $months[$mk]['types'][$type] = ($months[$mk]['types'][$type] ?? 0) + 1;
            $months[$mk]['duration'] += self::duration($r);
            $months[$mk]['minutes'] += $hours($r);
        }
        $groups = array_filter($groups);
        $people = array_sum(array_column($groups, 'people'));

        $byGroup = array_map(static fn ($name, $g) => [(string) $name, $g['count'], $g['duration'], $g['minutes'], self::avg($g['people'], $g['count'])], array_keys($groups), $groups);
        $byMonth = [];
        foreach ($months as $m) {
            $row = [$m['label']];
            foreach (array_keys($typeCols) as $id) {
                $row[] = $m['types'][$id] ?? 0;
            }
            $byMonth[] = [...$row, $m['duration'], $m['minutes']];
        }
        $typeSums = [];
        foreach (array_keys($typeCols) as $i => $id) {
            $typeSums[$id] = (int) self::sum($byMonth, 1 + $i);
        }

        // Diagramm: über zwölf Monate wären die Beschriftungen nicht mehr lesbar → ein Balken je Jahr
        $perYear = count($months) > 12;
        $bars = [];
        foreach ($months as $mk => $m) {
            $label = $perYear ? substr((string) $mk, 0, 4) : $m['short'];
            foreach (array_keys($typeCols) as $i => $id) {
                $bars[$label][$i] = ($bars[$label][$i] ?? 0) + ($m['types'][$id] ?? 0);
            }
        }

        $kpis = [['Berichte', $count, 'int']];
        foreach ($typeCols as $id => $label) {
            $kpis[] = [$label, $typeSums[$id], 'int'];
        }
        $kpis[] = ['Einsatzdauer gesamt', $duration, 'duration'];
        $kpis[] = ['Personalstunden gesamt', $personMinutes, 'duration'];

        return [
            'kpis' => $kpis,
            'tables' => [
                self::table(
                    'Nach Schlagwort',
                    [['Schlagwort', 'text'], ['Anzahl', 'int'], ['Einsatzdauer', 'duration'], ['Personalstunden', 'duration'], ['Ø Personen', 'number']],
                    self::rows($byGroup),
                    [['Summe', $count, $duration, $personMinutes, self::avg($people, $count)]]
                ),
                self::table(
                    'Nach Monat',
                    [['Monat', 'text'], ...array_map(static fn ($l) => [$l, 'int'], array_values($typeCols)), ['Einsatzdauer', 'duration'], ['Personalstunden', 'duration']],
                    self::rows($byMonth),
                    [['Summe', ...array_values($typeSums), $duration, $personMinutes]]
                ),
            ],
            'chart' => [
                'title' => $perYear ? 'Berichte je Jahr' : 'Berichte je Monat',
                'series' => array_values($typeCols),
                'ids' => array_keys($typeCols),
                'points' => array_map(static fn ($label, $values) => ['label' => (string) $label, 'values' => $values], array_keys($bars), $bars),
            ],
        ];
    }

    /* ---------- A2 Personal, A3 Fahrzeuge ---------- */

    private static function personnel(array $ctx): array
    {
        return self::grouped($ctx, 'person', 'personnel', 'Person', 'Stunden');
    }

    private static function vehicles(array $ctx): array
    {
        return self::grouped($ctx, 'vehicle', 'vehicles', 'Fahrzeug', 'Dauer');
    }

    /** Eine Zeile je Person bzw. Fahrzeug: Berichte je Art, Zeit, je Zahlenfeld Summe und Anzahl (> 0) */
    private static function grouped(array $ctx, string $kind, string $list, string $title, string $timeLabel): array
    {
        $typeCols = self::typeColumns($ctx);
        $fields = self::numberFields($ctx, $kind);
        $exercises = count(array_filter($ctx['reports'], static fn ($r) => $r['type']['id'] === 'exercise'));
        $participation = $kind === 'person' && isset($typeCols['exercise']);

        $items = [];
        foreach ($ctx['reports'] as $r) {
            foreach ($r[$list] ?? [] as $x) {
                $key = $kind === 'person' ? self::personKey($x) : (string) $x['id'];
                $it = $items[$key] ?? ['types' => [], 'minutes' => 0, 'sum' => [], 'n' => [], 'reports' => []];
                $type = $r['type']['id'];
                if (!isset($it['reports'][$r['report_number']])) {
                    $it['reports'][$r['report_number']] = true;
                    $it['types'][$type] = ($it['types'][$type] ?? 0) + 1;
                }
                $it['minutes'] += self::own($x, $r);
                foreach ($fields as $id => $f) {
                    $v = $x['fields'][$id] ?? null;
                    if (is_numeric($v)) {
                        $it['sum'][$id] = ($it['sum'][$id] ?? 0) + $v;
                        $it['n'][$id] = ($it['n'][$id] ?? 0) + ($v > 0 ? 1 : 0);
                    }
                }
                $items[$key] = $it;
            }
        }
        if (isset($fields[$ctx['field']])) {
            $items = array_filter($items, static fn ($it) => ($it['n'][$ctx['field']] ?? 0) > 0);
        }
        $names = $ctx['names'][$kind];
        uksort($items, static fn ($a, $b) => self::compareText($names[$a], $names[$b]));

        $columns = [[$title, 'text']];
        foreach ($typeCols as $label) {
            $columns[] = [$label, 'int'];
        }
        $columns[] = [$timeLabel, 'duration'];
        if ($participation) {
            $columns[] = ['Übungsbeteiligung', 'percent'];
        }
        foreach ($fields as $f) {
            $columns[] = [$f['label'] . ' Summe', 'number'];
            $columns[] = [$f['label'] . ' Anzahl', 'int'];
        }

        $rows = [];
        $hrefs = [];
        foreach ($items as $key => $it) {
            $row = [$names[$key]];
            foreach (array_keys($typeCols) as $id) {
                $row[] = $it['types'][$id] ?? 0;
            }
            $row[] = $it['minutes'];
            if ($participation) {
                $row[] = $exercises ? round(100 * ($it['types']['exercise'] ?? 0) / $exercises) : null;
            }
            foreach (array_keys($fields) as $id) {
                $row[] = $it['sum'][$id] ?? 0;
                $row[] = $it['n'][$id] ?? 0;
            }
            $rows[] = $row;
            $hrefs[] = $kind === 'person' ? ['person', (string) $key] : null;
        }

        $sum = ['Summe (' . count($rows) . ' ' . ($kind === 'person' ? 'Personen' : 'Fahrzeuge') . ')'];
        $avg = ['Ø je Person'];
        for ($i = 1; $i < count($columns); $i++) {
            $total = self::sum($rows, $i);
            $percent = $columns[$i][1] === 'percent';
            $sum[] = $percent ? null : $total;
            // Ø: Minuten ganzzahlig, alles andere mit einer Nachkommastelle
            $mean = self::avg($total, count($rows));
            $avg[] = $columns[$i][1] === 'duration' && $mean !== null ? (int) round($mean) : ($percent && !$exercises ? null : $mean);
        }
        // Ø-Spalten mit Nachkommastelle sind keine ganzen Zahlen mehr → Ausgabe richtet sich nach dem Wert
        $foot = $kind === 'person' ? [$sum, $avg] : [$sum];

        return ['tables' => [self::table($kind === 'person' ? 'Personal' : 'Fahrzeuge', $columns, self::rows($rows, $hrefs), $foot)]];
    }

    /* ---------- A4 Geräte ---------- */

    private static function equipment(array $ctx): array
    {
        $typeCols = self::typeColumns($ctx);
        $items = [];
        foreach ($ctx['reports'] as $r) {
            foreach (array_column($r['equipment'] ?? [], 'id', 'id') as $id) {
                $items[$id]['types'][$r['type']['id']] = ($items[$id]['types'][$r['type']['id']] ?? 0) + 1;
                $items[$id]['n'] = ($items[$id]['n'] ?? 0) + 1;
                $items[$id]['last'] = substr($r['start'], 0, 10); // aufsteigend → zuletzt
            }
        }
        $names = $ctx['names']['equipment'];
        uksort($items, static fn ($a, $b) => self::compareText($names[$a], $names[$b]));

        $rows = [];
        foreach ($items as $id => $it) {
            $rows[] = [$names[$id], $it['n'], ...array_map(static fn ($t) => $it['types'][$t] ?? 0, array_keys($typeCols)), $it['last']];
        }
        $sum = ['Summe (' . count($rows) . ' Geräte)'];
        for ($i = 1; $i <= 1 + count($typeCols); $i++) {
            $sum[] = (int) self::sum($rows, $i);
        }
        $sum[] = $rows ? max(array_column($rows, 2 + count($typeCols))) : null;
        $columns = [['Gerät', 'text'], ['Berichte', 'int'], ...array_map(static fn ($l) => [$l, 'int'], array_values($typeCols)), ['Letzter Einsatz', 'date']];

        return ['tables' => [self::table('Geräte', $columns, self::rows($rows), [$sum])]];
    }

    /* ---------- A5 Einzelnachweis ---------- */

    private static function person(array $ctx): array
    {
        if ($ctx['person'] === '') {
            return [];
        }
        $fields = $ctx['fields']['person'];
        $columns = [['Datum', 'date'], ['Nummer', 'text'], ['Art', 'text'], ['Stichwort', 'text'], ['Zeit', 'text'], ['Stunden', 'duration']];
        foreach ($fields as $f) {
            $columns[] = self::fieldColumn($f);
        }

        $rows = [];
        $hrefs = [];
        foreach ($ctx['reports'] as $r) {
            foreach ($r['personnel'] ?? [] as $p) {
                if (self::personKey($p) !== $ctx['person']) {
                    continue;
                }
                $time = Reports::timeText($p, $r['start'], $r['end'] ?? null)
                    ?: Reports::timeText(['from' => $r['start']], $r['start'], $r['end'] ?? null);
                $row = [substr($r['start'], 0, 10), $r['report_number'], $ctx['types'][$r['type']['id']], $r['subject'] ?? '', $time, self::own($p, $r)];
                foreach ($fields as $id => $f) {
                    $row[] = self::fieldValue($f, $p['fields'][$id] ?? null);
                }
                $rows[] = $row;
                $hrefs[] = ['report', (string) $r['report_number']];
            }
        }
        $sum = ['Summe (' . count($rows) . ' Berichte)', null, null, null, null, self::sum($rows, 5)];
        foreach (array_values($fields) as $i => $f) {
            $sum[] = $f['type'] === 'number' ? self::sum($rows, 6 + $i) : null;
        }

        return ['tables' => [self::table($ctx['names']['person'][$ctx['person']], $columns, self::rows($rows, $hrefs), [$sum])]];
    }

    /* ---------- A6 Rohdaten ---------- */

    private static function raw(array $ctx): array
    {
        if (!$ctx['reports']) {
            return [];
        }
        // Berichtsfelder: Bezeichnung aus dem Bericht (field_definitions enthält auch die aktuellen)
        $reportFields = [];
        foreach ($ctx['reports'] as $r) {
            foreach (array_keys((array) ($r['custom_fields'] ?? [])) as $id) {
                $d = $r['field_definitions'][$id] ?? [];
                $reportFields[$id] = ['label' => (string) ($d['label'] ?? $id), 'type' => (string) ($d['type'] ?? 'text')];
            }
        }
        $pf = $ctx['fields']['person'];
        $vf = $ctx['fields']['vehicle'];
        $at = static fn (array $x, string $k, ?string $fallback) => $x[$k] ?? $fallback;

        $reports = $people = $vehicles = [];
        foreach ($ctx['reports'] as $r) {
            $lead = '';
            foreach ($r['personnel'] ?? [] as $p) {
                if ($p['id'] === ($r['lead'] ?? null)) {
                    $lead = $ctx['names']['person'][self::personKey($p)];
                }
                $row = [$r['report_number'], substr($r['start'], 0, 10), $ctx['names']['person'][self::personKey($p)], $at($p, 'from', $r['start']), $at($p, 'to', $r['end'] ?? null), self::own($p, $r)];
                foreach ($pf as $id => $f) {
                    $row[] = self::fieldValue($f, $p['fields'][$id] ?? null);
                }
                $people[] = $row;
            }
            foreach ($r['vehicles'] ?? [] as $v) {
                $row = [$r['report_number'], substr($r['start'], 0, 10), $ctx['names']['vehicle'][$v['id']], $at($v, 'from', $r['start']), $at($v, 'to', $r['end'] ?? null), self::own($v, $r)];
                foreach ($vf as $id => $f) {
                    $row[] = self::fieldValue($f, $v['fields'][$id] ?? null);
                }
                $vehicles[] = $row;
            }
            $row = [$r['report_number'], $ctx['types'][$r['type']['id']], $r['alert_source']['label'] ?? null, $r['start'], $r['end'] ?? null, self::duration($r), $r['location'] ?? '', $r['subject'] ?? '', $lead, count($r['personnel'] ?? []), count($r['vehicles'] ?? [])];
            foreach ($reportFields as $id => $f) {
                $row[] = self::fieldValue($f, ((array) ($r['custom_fields'] ?? []))[$id] ?? null);
            }
            $reports[] = $row;
        }

        // Summenzeile über der Kopfzeile, damit die Tabelle für Pivot-Tabellen sauber bleibt
        $make = static function (string $title, array $columns, array $rows, array $sumCols) {
            $sum = array_fill(0, count($columns), null);
            $sum[0] = 'Summe (' . count($rows) . ' Zeilen)';
            foreach ($sumCols as $i) {
                $sum[$i] = self::sum($rows, $i);
            }
            foreach ($columns as $i => $c) {
                if ($c[1] === 'number') {
                    $sum[$i] = self::sum($rows, $i);
                }
            }
            return self::table($title, $columns, self::rows($rows), [$sum], ['footOnTop' => true]);
        };

        return ['tables' => [
            $make('Berichte', [['Nummer', 'text'], ['Art', 'text'], ['Alarmquelle', 'text'], ['Beginn', 'datetime'], ['Ende', 'datetime'], ['Dauer', 'duration'], ['Ort', 'text'], ['Stichwort', 'text'], ['Einsatzleiter', 'text'], ['Anzahl Personen', 'int'], ['Anzahl Fahrzeuge', 'int'], ...array_map([self::class, 'fieldColumn'], array_values($reportFields))], $reports, [5, 9, 10]),
            $make('Personal', [['Nummer', 'text'], ['Datum', 'date'], ['Person', 'text'], ['Gekommen', 'datetime'], ['Gegangen', 'datetime'], ['Stunden', 'duration'], ...array_map([self::class, 'fieldColumn'], array_values($pf))], $people, [5]),
            $make('Fahrzeuge', [['Nummer', 'text'], ['Datum', 'date'], ['Fahrzeug', 'text'], ['Ausgerückt', 'datetime'], ['Eingerückt', 'datetime'], ['Dauer', 'duration'], ...array_map([self::class, 'fieldColumn'], array_values($vf))], $vehicles, [5]),
        ]];
    }

    /* ---------- Ausgabe ---------- */

    /** Anzeigetext eines Werts (Bildschirm und PDF) */
    public static function text(mixed $v, string $type): string
    {
        if ($v === null) {
            return '–';
        }
        // Summenzeile: Beschriftung kann in einer Datumsspalte stehen
        if (($type === 'date' || $type === 'datetime') && !preg_match('/^\d{4}-/', (string) $v)) {
            return (string) $v;
        }
        return match (true) {
            $type === 'duration' => sprintf('%d:%02d', intdiv((int) $v, 60), (int) $v % 60),
            $type === 'date' => fmt_date((string) $v),
            $type === 'datetime' => fmt_datetime((string) $v),
            is_string($v) => $v,
            // erst runden: 0,1 zehnmal addiert ergibt 0,999…
            default => preg_replace('/,?0+$/', '', number_format((float) $v, 2, ',', '.'))
                . ($type === 'percent' ? ' %' : ''),
        };
    }

    public static function periodText(array $ctx): string
    {
        if (!$ctx['custom']) {
            return (string) $ctx['year'];
        }
        if ($ctx['from'] === '' && $ctx['to'] === '') {
            return 'alle Jahre';
        }
        return $ctx['from'] === '' ? 'bis ' . fmt_date($ctx['to'])
            : ($ctx['to'] === '' ? 'ab ' . fmt_date($ctx['from']) : fmt_date($ctx['from']) . ' – ' . fmt_date($ctx['to']));
    }

    /** Eingestellte Filter als Zeile für PDF und Protokoll (ohne Personennamen) */
    public static function filterText(array $ctx, string $name): string
    {
        $parts = ['Zeitraum: ' . self::periodText($ctx), 'Art: ' . ($ctx['type'] === '' ? 'alle' : $ctx['types'][$ctx['type']])];
        $kind = self::LIST[$name]['field'] ?? null;
        if ($kind && isset(self::numberFields($ctx, $kind)[$ctx['field']])) {
            $parts[] = 'nur mit Wert in ' . $ctx['fields'][$kind][$ctx['field']]['label'];
        }
        return implode(' · ', $parts);
    }

    /** Dateiname ohne Endung – nie mit Personennamen */
    public static function fileName(string $name, array $ctx): string
    {
        $period = !$ctx['custom'] ? (string) $ctx['year'] : trim($ctx['from'] . '_' . $ctx['to'], '_');
        return 'EUEDOK_' . ascii_name(self::LIST[$name]['title']) . ($period !== '' ? '_' . $period : '');
    }
}
