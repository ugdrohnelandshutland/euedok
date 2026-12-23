<?php
declare(strict_types=1);

namespace Euedok;

/**
 * Kleine .xlsx-Ausgabe über ZipArchive für die Tabellen der Auswertungen (Aufbau siehe Analysis).
 * Keine Formeln, feste Werte; Texte immer als String-Zelle („=1+1“ bleibt Text); Zahlen und Datumswerte echt.
 * Dauer-Spalten erscheinen zweimal: als Text „142:15“ und als Stunden dezimal. Kopfzeile fixiert, kein Autofilter.
 */
final class Xlsx
{
    /* Stil-Nummern wie in styles.xml: +1 je Format = fett (Kopf, Summe) */
    private const STYLE = ['text' => 0, 'decimal' => 2, 'date' => 4, 'datetime' => 6, 'percent' => 8];

    public static function write(string $file, array $tables): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Excel-Datei konnte nicht angelegt werden.');
        }
        $names = [];
        $sheets = $types = $rels = '';
        foreach (array_values($tables) as $i => $t) {
            $n = $i + 1;
            $names[] = $name = self::sheetName($t['title'], $names);
            $zip->addFromString('xl/worksheets/sheet' . $n . '.xml', self::sheet($t));
            $sheets .= '<sheet name="' . self::x($name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $doc = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
        $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="' . $rel . '"><Relationship Id="rId1" Type="' . $doc . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="' . $main . '" xmlns:r="' . $doc . '"><sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="' . $rel . '">' . $rels
            . '<Relationship Id="rIdS" Type="' . $doc . '/styles" Target="styles.xml"/></Relationships>');
        $xf = '';
        foreach ([0, 2, 14, 22, 9] as $fmt) {
            foreach ([0, 1] as $font) {
                $xf .= '<xf numFmtId="' . $fmt . '" fontId="' . $font . '" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>';
            }
        }
        $zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="' . $main . '">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="10">' . $xf . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Standard" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->close();
    }

    private static function sheet(array $t): string
    {
        // Dauer-Spalten verdoppeln
        $columns = [];
        foreach ($t['columns'] as $i => [$label, $type]) {
            if ($type === 'duration') {
                $columns[] = [$label, 'hm', $i];
                $columns[] = [$label . ' (dezimal)', 'decimal', $i];
            } else {
                $columns[] = [$label, $type, $i];
            }
        }
        $widths = [];
        $row = static function (int $r, array $cells, bool $bold, bool $header = false) use ($columns, &$widths): string {
            $out = '';
            foreach ($columns as $c => [$label, $type, $i]) {
                $v = $header ? $label : ($cells[$i] ?? null);
                $type = $header ? 'text' : $type;
                if ($v === null || $v === '') {
                    continue;
                }
                $ref = self::column($c) . $r;
                $widths[$c] = max($widths[$c] ?? 8, min(40, mb_strlen($type === 'hm' ? '00000:00' : (string) $v) + 3), $type === 'datetime' ? 18 : 8);
                if ($type === 'hm') {
                    $out .= self::text($ref, Analysis::text($v, 'duration'), $bold);
                    continue;
                }
                // Summenbeschriftung in einer Zahlenspalte und ungültige Datumswerte bleiben Text
                if ($type === 'text' || (is_string($v) && (!preg_match('/^\d{4}-/', $v) || strtotime($v) === false))) {
                    $out .= self::text($ref, (string) $v, $bold);
                    continue;
                }
                [$num, $style] = match ($type) {
                    'decimal' => [round($v / 60, 2), self::STYLE['decimal']],
                    'date' => [self::serial((string) $v), self::STYLE['date']],
                    'datetime' => [self::serial((string) $v), self::STYLE['datetime']],
                    'percent' => [$v / 100, self::STYLE['percent']],
                    default => [$v, 0],
                };
                $out .= '<c r="' . $ref . '" s="' . ($style + (int) $bold) . '"><v>' . $num . '</v></c>';
            }
            return '<row r="' . $r . '">' . $out . '</row>';
        };

        $rows = '';
        $n = 1;
        $top = !empty($t['footOnTop']);
        foreach ($top ? $t['foot'] : [] as $f) {
            $rows .= $row($n++, $f, true);
        }
        $headerRow = $n;
        $rows .= $row($n++, [], true, true);
        foreach ($t['rows'] as $r) {
            $rows .= $row($n++, $r['c'], false);
        }
        foreach ($top ? [] : $t['foot'] as $f) {
            $rows .= $row($n++, $f, true);
        }
        $cols = '';
        foreach ($columns as $c => $_) {
            $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . ($widths[$c] ?? 12) . '" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/><cols>' . $cols . '</cols><sheetData>' . $rows . '</sheetData></worksheet>';
    }

    private static function text(string $ref, string $v, bool $bold): string
    {
        return '<c r="' . $ref . '" s="' . (int) $bold . '" t="inlineStr"><is><t xml:space="preserve">' . self::x($v) . '</t></is></c>';
    }

    /** XML-Escaping; in XML 1.0 verbotene Zeichen entfallen */
    private static function x(string $v): string
    {
        $v = mb_substr(mb_scrub($v, 'UTF-8'), 0, 32767); // Zellgrenze von Excel
        $v = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $v);
        return htmlspecialchars($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Excel-Datumswert: Tage seit 30.12.1899, Uhrzeit wie angezeigt (ohne Zeitzone) */
    private static function serial(string $iso): float
    {
        $d = new \DateTimeImmutable($iso, new \DateTimeZone('UTC'));
        return round($d->getTimestamp() / 86400 + 25569, 8);
    }

    private static function column(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /** Höchstens 31 Zeichen, ohne : \ / ? * [ ], eindeutig */
    public static function sheetName(string $title, array $used = []): string
    {
        $base = trim((string) preg_replace('/[\\\\\/?*\[\]:\x00-\x1F]+/u', ' ', $title), " '") ?: 'Tabelle';
        $name = mb_substr($base, 0, 31);
        for ($n = 2; in_array(mb_strtolower($name), array_map('mb_strtolower', $used), true); $n++) {
            $name = mb_substr($base, 0, 31 - strlen(' ' . $n)) . ' ' . $n;
        }
        return $name;
    }
}
