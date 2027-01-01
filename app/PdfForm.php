<?php
declare(strict_types=1);

namespace Euedok;

use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfBoolean;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfHexString;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObjectReference;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfNumeric;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfParser\Type\PdfType;

/**
 * PDF-Formulare lesen und ausfüllen. Das Original bleibt byteweise erhalten: geänderte Objekte werden
 * samt Querverweistabelle angehängt (inkrementelles Update). Felder werden über Objektnummern angesprochen.
 */
final class PdfForm
{
    private const TOO_COMPRESSED = 'Die PDF-Datei nutzt komprimierte Querverweise bzw. Objekt-Streams. Bitte in Word beim PDF-Export ‚PDF/A-kompatibel‘ aktivieren oder als PDF 1.4 speichern.';

    private string $raw;
    private PdfParser $parser;
    private PdfDictionary $trailer;
    private PdfDictionary $root;
    private ?PdfDictionary $acroForm = null;
    /** @var list<array{w: float, h: float, x0: float, y0: float, rot: int, obj: int, res: mixed}> */
    private array $pages = [];
    /** @var array<int,int> Objektnummer einer Anmerkung → Seitenindex */
    private array $annotPage = [];
    /** @var array<int,array> Feld-Objektnummer → Art, Name, geerbte Werte, Kästchen/Widgets */
    private array $fields = [];

    private function __construct(string $raw)
    {
        if (!str_starts_with($raw, '%PDF-')) {
            throw new PdfFormException('Die Datei ist kein PDF.');
        }
        $this->raw = $raw;
        $this->parser = new PdfParser(StreamReader::createByString($raw));
        $this->trailer = $this->parser->getCrossReference()->getTrailer();
        if (isset($this->trailer->value['Encrypt'])) {
            throw new PdfFormException('Verschlüsselte PDF-Dateien können nicht ausgefüllt werden. Bitte ohne Kennwortschutz speichern.');
        }
        if (isset($this->trailer->value['XRefStm'])) {
            throw new PdfFormException(self::TOO_COMPRESSED);
        }
        $this->root = $this->dict($this->trailer->value['Root'] ?? null) ?? throw new PdfFormException('Die PDF-Datei ist beschädigt (kein Katalog).');
        $this->walkPages($this->root->value['Pages'] ?? null, [], 0);
        if (!$this->pages) {
            throw new PdfFormException('Die PDF-Datei hat keine lesbaren Seiten.');
        }
        $this->acroForm = $this->dict($this->root->value['AcroForm'] ?? null);
        if ($this->acroForm) {
            if (isset($this->acroForm->value['XFA'])) {
                throw new PdfFormException('XFA-Formulare (Adobe LiveCycle) werden nicht unterstützt. Bitte als normales PDF-Formular speichern.');
            }
            foreach ($this->arr($this->acroForm->value['Fields'] ?? null) as $ref) {
                $this->walkField($ref, [], '', 0);
            }
        }
    }

    private static function open(string $raw): self
    {
        try {
            return new self($raw);
        } catch (PdfFormException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new PdfFormException(match (true) {
                $e instanceof CrossReferenceException && $e->getCode() === CrossReferenceException::ENCRYPTED => 'Verschlüsselte PDF-Dateien können nicht ausgefüllt werden. Bitte ohne Kennwortschutz speichern.',
                $e instanceof CrossReferenceException && $e->getCode() === CrossReferenceException::COMPRESSED_XREF => self::TOO_COMPRESSED,
                default => 'Die PDF-Datei kann nicht gelesen werden.',
            });
        }
    }

    /**
     * @return array{pages: list<array{0: float, 1: float}>, elements: list<array>} Seitengrößen (pt, wie angezeigt) und
     *   Elemente von oben nach unten: id, type (text|check), name, label, page (ab 1), boxes [[Seite, links, oben, Breite, Höhe] in Anteilen],
     *   multi, size (pt laut /DA, 0 = automatisch), prefilled, radio (Feld-Objektnummer bei Optionsfeldern)
     */
    public static function read(string $raw): array
    {
        $f = self::open($raw);
        $elements = [];
        foreach ($f->fields as $obj => $field) {
            if ($field['type'] !== 'check') {
                $filled = trim($f->text($field['v'])) !== '';
                $elements[] = $f->element($obj, $field, $field['widgets']) + [
                    'type' => $field['type'],
                    'multi' => $field['multi'],
                    'size' => self::daSize($field['da']),
                    // Vorgabe einer Auswahlliste („Bitte wählen“) ist kein alter Eintrag, muss in der Vorschau aber verdeckt werden
                    'prefilled' => $filled && $field['type'] === 'text',
                    'covered' => $field['type'] === 'list' && ($filled || !$field['combo']),
                    'radio' => null,
                    'max' => $field['max'],
                    'comb' => $field['comb'],
                ] + ($field['type'] === 'list' ? ['values' => array_column($field['opt'], 1)] : []);
                continue;
            }
            foreach ($field['boxes'] as $box) {
                $elements[] = $f->element($box['id'], $field, $box['widgets']) + [
                    'type' => 'check',
                    'multi' => false,
                    'size' => 0,
                    'prefilled' => $box['checked'],
                    'radio' => count($field['boxes']) > 1 ? $obj : null,
                ];
            }
        }
        usort($elements, static fn ($a, $b) => [$a['page'], round($a['boxes'][0][2] * 100), $a['boxes'][0][1]] <=> [$b['page'], round($b['boxes'][0][2] * 100), $b['boxes'][0][1]]);
        return ['pages' => array_map(static fn ($p) => [$p['w'], $p['h']], $f->pages), 'elements' => $elements];
    }

    private function element(int $id, array $field, array $widgets): array
    {
        $boxes = array_map(fn ($w) => $this->box($w), $widgets);
        $name = $field['name'];
        return ['id' => $id, 'name' => $name, 'label' => $name !== '' ? $name : $field['tu'], 'page' => $boxes[0][0], 'boxes' => $boxes];
    }

    /** Lage eines Widgets als Anteil der sichtbaren Seite (Drehung berücksichtigt). */
    private function box(array $w): array
    {
        $p = $this->pages[$w['page']];
        [$x1, $y1, $x2, $y2] = [$w['rect'][0] - $p['x0'], $w['rect'][1] - $p['y0'], $w['rect'][2] - $p['x0'], $w['rect'][3] - $p['y0']];
        // ungedrehte Seitengröße
        [$uw, $uh] = $p['rot'] % 180 ? [$p['h'], $p['w']] : [$p['w'], $p['h']];
        [$l, $t, $bw, $bh] = match ($p['rot']) {
            90 => [$y1, $x1, $y2 - $y1, $x2 - $x1],
            180 => [$uw - $x2, $y1, $x2 - $x1, $y2 - $y1],
            270 => [$uh - $y2, $uw - $x2, $y2 - $y1, $x2 - $x1],
            default => [$x1, $uh - $y2, $x2 - $x1, $y2 - $y1],
        };
        return [$w['page'] + 1, round($l / $p['w'], 5), round($t / $p['h'], 5), round($bw / $p['w'], 5), round($bh / $p['h'], 5)];
    }

    /* ---------- Baum lesen ---------- */

    private function resolve(mixed $v): mixed
    {
        return $v === null ? null : PdfType::resolve($v, $this->parser);
    }

    private function dict(mixed $v): ?PdfDictionary
    {
        $v = $this->resolve($v);
        return $v instanceof PdfDictionary ? $v : null;
    }

    private function arr(mixed $v): array
    {
        $v = $this->resolve($v);
        return $v instanceof PdfArray ? $v->value : [];
    }

    private function num(mixed $v): float
    {
        $v = $this->resolve($v);
        return $v instanceof PdfNumeric ? (float) $v->value : 0.0;
    }

    private function name(mixed $v): string
    {
        $v = $this->resolve($v);
        return $v instanceof PdfName ? (string) $v->value : '';
    }

    /** PDF-Textzeichenkette → UTF-8. */
    private function text(mixed $v): string
    {
        $v = $this->resolve($v);
        if ($v instanceof PdfString) {
            $s = PdfString::unescape($v->value);
        } elseif ($v instanceof PdfHexString) {
            $hex = (string) preg_replace('/[^0-9A-Fa-f]/', '', $v->value);
            $s = (string) hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
        } else {
            return '';
        }
        return str_starts_with($s, "\xFE\xFF")
            ? mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE')
            : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    private function walkPages(mixed $node, array $inherit, int $depth): void
    {
        $d = $this->dict($node);
        if (!$d || $depth > 40 || count($this->pages) > 200) {
            return;
        }
        foreach (['MediaBox', 'CropBox', 'Rotate', 'Resources'] as $k) {
            if (isset($d->value[$k])) {
                $inherit[$k] = $d->value[$k];
            }
        }
        if (isset($d->value['Kids'])) {
            foreach ($this->arr($d->value['Kids']) as $kid) {
                $this->walkPages($kid, $inherit, $depth + 1);
            }
            return;
        }
        $b = array_map(fn ($x) => $this->num($x), $this->arr($inherit['CropBox'] ?? $inherit['MediaBox'] ?? null));
        if (count($b) !== 4) {
            $b = [0, 0, 595.32, 841.92];
        }
        $rot = (((int) $this->num($inherit['Rotate'] ?? null)) % 360 + 360) % 360;
        [$w, $h] = [abs($b[2] - $b[0]), abs($b[3] - $b[1])];
        foreach ($this->arr($d->value['Annots'] ?? null) as $a) {
            if ($a instanceof PdfIndirectObjectReference) {
                $this->annotPage[$a->value] = count($this->pages);
            }
        }
        $this->pages[] = ['w' => $rot % 180 ? $h : $w, 'h' => $rot % 180 ? $w : $h, 'x0' => min($b[0], $b[2]), 'y0' => min($b[1], $b[3]), 'rot' => $rot,
            'obj' => $node instanceof PdfIndirectObjectReference ? $node->value : 0, 'res' => $inherit['Resources'] ?? null];
    }

    private function walkField(mixed $ref, array $inherit, string $parent, int $depth): void
    {
        if (!$ref instanceof PdfIndirectObjectReference || $depth > 20 || !($d = $this->dict($ref))) {
            return;
        }
        foreach (['FT', 'Ff', 'DA', 'V', 'Q', 'DR', 'MaxLen', 'Opt'] as $k) {
            if (isset($d->value[$k])) {
                $inherit[$k] = $d->value[$k];
            }
        }
        $part = $this->text($d->value['T'] ?? null);
        $name = $parent !== '' && $part !== '' ? $parent . '.' . $part : ($part !== '' ? $part : $parent);
        $own = [];
        if (isset($d->value['Kids'])) {
            foreach ($this->arr($d->value['Kids']) as $kid) {
                $k = $this->dict($kid);
                if (!$k) {
                    continue;
                }
                if (isset($k->value['T']) || isset($k->value['Kids'])) {
                    $this->walkField($kid, $inherit, $name, $depth + 1);
                } elseif ($kid instanceof PdfIndirectObjectReference) {
                    $own[] = [$kid->value, $k];
                }
            }
        } else {
            $own[] = [$ref->value, $d];
        }
        $type = $this->name($inherit['FT'] ?? null);
        if ($type === 'Sig') {
            if (isset($inherit['V'])) {
                throw new PdfFormException('Die PDF-Datei ist digital signiert. Ausfüllen würde die Signatur brechen. Bitte eine unsignierte Vorlage hochladen.');
            }
            return;
        }
        $ff = (int) $this->num($inherit['Ff'] ?? null);
        $opt = $type === 'Ch' ? $this->options($inherit['Opt'] ?? null) : [];
        // shortcut: Dropdown mit freier Eingabe gilt als Textfeld, bei Bedarf die Vorschläge zusätzlich anbieten
        $free = $type === 'Ch' && ($ff & 131072) && ($ff & 262144);
        if (!in_array($type, ['Tx', 'Btn', 'Ch'], true) || ($type === 'Btn' && ($ff & 65536)) || ($type === 'Ch' && !$opt && !$free)) {
            return; // Druckknöpfe und leere Listen bleiben unberührt
        }
        $widgets = [];
        foreach ($own as [$obj, $w]) {
            $page = $this->annotPage[$obj] ?? null;
            $rect = array_map(fn ($x) => $this->num($x), $this->arr($w->value['Rect'] ?? null));
            if ($page === null || count($rect) !== 4) {
                continue; // auf keiner Seite sichtbar
            }
            $widgets[] = ['obj' => $obj, 'page' => $page, 'rect' => [min($rect[0], $rect[2]), min($rect[1], $rect[3]), max($rect[0], $rect[2]), max($rect[1], $rect[3])]];
        }
        if (!$widgets) {
            return;
        }
        $da = $this->resolve($inherit['DA'] ?? $this->acroForm->value['DA'] ?? null);
        $multi = $type === 'Tx' && ($ff & 4096);
        $max = $type === 'Tx' ? max(0, (int) $this->num($inherit['MaxLen'] ?? null)) : 0;
        $field = [
            'type' => $type === 'Btn' ? 'check' : ($type === 'Tx' || $free ? 'text' : 'list'),
            'multi' => (bool) $multi,
            'max' => $max,
            'comb' => $max > 0 && !$multi && ($ff & 16777216) && !($ff & (8192 | 1048576)), // ein Zeichen je Kasten
            'combo' => ($ff & 131072) > 0,
            'opt' => $opt,
            'name' => $name,
            'tu' => $this->text($d->value['TU'] ?? null),
            'ff' => $ff,
            'da' => $da instanceof PdfString ? PdfString::unescape($da->value) : ($da instanceof PdfHexString ? $this->text($da) : ''),
            'q' => (int) $this->num($inherit['Q'] ?? $this->acroForm->value['Q'] ?? null),
            'rawOpt' => $inherit['Opt'] ?? null,
            'dr' => $inherit['DR'] ?? $this->acroForm->value['DR'] ?? null,
            'v' => $inherit['V'] ?? null,
            'widgets' => $widgets,
            'objs' => array_column($own, 0), // auch unsichtbare, zum Entfernen
            'boxes' => [],
        ];
        if ($type === 'Btn') {
            foreach ($widgets as $w) {
                $wd = $this->dict(PdfIndirectObjectReference::create($w['obj'], 0));
                $ap = $this->dict($wd->value['AP'] ?? null);
                $states = $this->dict($ap->value['N'] ?? null);
                $on = null;
                foreach (array_keys($states->value ?? []) as $s) {
                    if ((string) $s !== 'Off') {
                        $on = (string) $s;
                        break;
                    }
                }
                $hasAp = $on !== null;
                $on ??= 'Yes';
                $state = $this->name($wd->value['AS'] ?? null);
                $checked = $state !== '' ? $state !== 'Off' : $this->name($field['v']) === $on;
                if (!isset($field['boxes'][$on])) {
                    $field['boxes'][$on] = ['id' => $w['obj'], 'on' => $on, 'checked' => false, 'hasAp' => $hasAp, 'widgets' => []];
                }
                $field['boxes'][$on]['widgets'][] = $w;
                $field['boxes'][$on]['checked'] = $field['boxes'][$on]['checked'] || $checked;
            }
            $field['boxes'] = array_values($field['boxes']);
        }
        $this->fields[$ref->value] = $field;
    }

    /** @return list<array{0: string, 1: string}> Auswahlwerte: gespeicherter Wert und angezeigter Text */
    private function options(mixed $v): array
    {
        $out = [];
        foreach ($this->arr($v) as $o) {
            $pair = $this->arr($o);
            $label = trim($this->text($pair[1] ?? $o));
            if ($label !== '') {
                $out[] = [$pair ? $this->text($pair[0]) : $label, $label];
            }
        }
        return $out;
    }

    /** Datum bzw. Uhrzeit ohne Trennzeichen, wenn das Feld sonst zu kurz ist (z. B. 8 Kästchen für TTMMJJJJ). */
    private static function shorten(string $v, int $max, bool $comb): string
    {
        $try = [];
        if (preg_match('/^(\d\d)\.(\d\d)\.(\d\d)(\d\d)$/D', $v, $m)) {
            $try = [$comb ? '' : "$m[1].$m[2].$m[4]", "$m[1]$m[2]$m[3]$m[4]", "$m[1]$m[2]$m[4]"];
        } elseif (preg_match('/^(\d\d):(\d\d)$/D', $v, $m)) {
            $try = ["$m[1]$m[2]"];
        }
        foreach ($try as $t) {
            if ($t !== '' && strlen($t) <= $max) {
                return $t;
            }
        }
        return $v;
    }

    /* ---------- Ausfüllen ---------- */

    /**
     * @param array<int,string|bool> $values Element-id → Text bzw. Kästchen an/aus; fehlende Elemente bleiben unberührt
     * @param ?list<int> $flat null = alles bleibt Formular; sonst diese Element-ids fest in die Seite zeichnen und
     *   als Feld entfernen, der Rest bleibt ausfüllbar (kein Schreibschutz)
     * @return string neues PDF (Original + Anhang)
     */
    public static function fill(string $raw, array $values, ?array $flat = null): string
    {
        $f = self::open($raw);
        try {
            return $f->write($values, $flat);
        } catch (PdfFormException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new PdfFormException('Das PDF konnte nicht ausgefüllt werden.');
        }
    }

    private function write(array $values, ?array $flat): string
    {
        $next = (int) $this->num($this->trailer->value['Size'] ?? null);
        $out = [];   // Objektnummer → [Generation, Inhalt]
        $dicts = []; // geänderte Wörterbücher: Objektnummer → [Generation, PdfDictionary]
        $fonts = [];
        $draw = [];  // Seitenindex → [XObject-Referenz, cm]
        $gone = [];  // Feld- und Widget-Objektnummern, die entfallen
        $add = static function (string $body) use (&$out, &$next): int {
            $out[$next] = [0, $body];
            return $next++;
        };
        $edit = function (int $obj) use (&$dicts): PdfDictionary {
            if (!isset($dicts[$obj])) {
                $o = $this->parser->getIndirectObject($obj);
                $dicts[$obj] = [$o->generationNumber, PdfDictionary::create($o->value->value)];
            }
            return $dicts[$obj][1];
        };

        foreach ($this->fields as $obj => $field) {
            if ($field['type'] !== 'check') {
                if (!array_key_exists($obj, $values)) {
                    continue;
                }
                $value = str_replace(["\r\n", "\r"], "\n", trim((string) $values[$obj]));
                if (!$field['multi']) {
                    $value = trim((string) preg_replace('/\s*\n\s*/', ' ', $value));
                }
                if ($value === '' && trim($this->text($field['v'])) === '') {
                    continue;
                }
                $pick = null;
                if ($field['type'] === 'list' && $value !== '') {
                    $pick = array_search($value, array_column($field['opt'], 1), true);
                    if ($pick === false) {
                        throw new PdfFormException('Dieser Wert steht nicht in der Auswahlliste des Formulars.', $obj);
                    }
                }
                $ansi = self::ansi($value, $obj);
                if ($field['max'] && strlen($ansi) > $field['max']) {
                    $value = $ansi = self::shorten($ansi, $field['max'], $field['comb']);
                    if (strlen($ansi) > $field['max']) {
                        throw new PdfFormException('In dieses Feld passen höchstens ' . $field['max'] . ' Zeichen, es sind ' . strlen($ansi) . '. Bitte kürzen.', $obj);
                    }
                }
                if (in_array($obj, $flat ?? [], true)) {
                    foreach ($field['widgets'] as $w) {
                        $d = $this->dict(PdfIndirectObjectReference::create($w['obj'], 0));
                        if ($this->hidden($d)) {
                            continue;
                        }
                        // unser Erscheinungsbild füllt das Rechteck bereits passend, auch gedreht (/MK /R)
                        $ap = $this->textAppearance($field, $d, $w, $ansi, $pick, $obj, $fonts, $add);
                        $draw[$w['page']][] = [$ap, '1 0 0 1 ' . self::n($w['rect'][0]) . ' ' . self::n($w['rect'][1])];
                    }
                    $gone += array_fill_keys([$obj, ...$field['objs']], true);
                    continue;
                }
                foreach ($field['widgets'] as $w) {
                    $d = $edit($w['obj']);
                    $ap = $this->textAppearance($field, $d, $w, $ansi, $pick, $obj, $fonts, $add);
                    $d->value['AP'] = PdfDictionary::create(['N' => PdfIndirectObjectReference::create($ap, 0)]);
                    unset($d->value['AA']);
                }
                $d = $edit($obj);
                unset($d->value['DV'], $d->value['AA'], $d->value['RV'], $d->value['I']);
                if ($pick !== null) {
                    $value = $field['opt'][$pick][0];
                    // Index zählt im Original auch leere Einträge, daher nur ohne solche angeben
                    if (count($field['opt']) === count($this->arr($field['rawOpt']))) {
                        $d->value['I'] = PdfArray::create([PdfNumeric::create($pick)]);
                    }
                }
                $d->value['V'] = PdfHexString::create(strtoupper(bin2hex("\xFE\xFF" . mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))));
                if ($flat === null) {
                    $d->value['Ff'] = PdfNumeric::create($field['ff'] | 1);
                }
                continue;
            }
            $given = array_filter($field['boxes'], static fn ($b) => array_key_exists($b['id'], $values));
            if (!$given) {
                continue;
            }
            $onState = null;
            foreach ($given as $b) {
                if ($values[$b['id']]) {
                    $onState = $b['on'];
                }
            }
            // Kästchen eines Felds teilen sich den Wert, daher immer das ganze Feld
            $fixed = array_intersect(array_column($field['boxes'], 'id'), $flat ?? []) !== [];
            foreach ($field['boxes'] as $b) {
                // bei Optionsfeldern bleibt ein nicht angesprochenes Kästchen nur an, wenn kein anderes gewählt ist
                $on = $onState !== null ? $b['on'] === $onState : (!array_key_exists($b['id'], $values) && $b['checked']);
                foreach ($b['widgets'] as $w) {
                    if ($fixed) {
                        $this->drawCheck($w, $on ? $b['on'] : 'Off', $draw, $add);
                        continue;
                    }
                    $d = $edit($w['obj']);
                    $d->value['AS'] = PdfName::create($on ? $b['on'] : 'Off');
                    unset($d->value['AA']);
                    if (!$b['hasAp']) {
                        $d->value['AP'] = PdfDictionary::create(['N' => $this->checkAppearance($b['on'], $w, $add)]);
                    }
                }
                if (!array_key_exists($b['id'], $values) && $on) {
                    $onState = $b['on'];
                }
            }
            if ($fixed) {
                $gone += array_fill_keys([$obj, ...$field['objs']], true);
                continue;
            }
            $d = $edit($obj);
            unset($d->value['DV'], $d->value['AA']);
            $d->value['V'] = PdfName::create($onState ?? 'Off');
            if ($flat === null) {
                $d->value['Ff'] = PdfNumeric::create($field['ff'] | 1);
            }
        }

        if ($gone) {
            $this->flattenPages($draw, $gone, $edit, $add);
        }

        // Sonst zeichnen manche Anzeigen die Felder selbst neu
        $need = $this->resolve($this->acroForm->value['NeedAppearances'] ?? null);
        $need = $dicts && $need instanceof PdfBoolean && $need->value;
        if ($need || $gone) {
            // eine gemeinsame Kopie, sonst überschreibt eine Änderung die andere
            $ref = $this->root->value['AcroForm'];
            if ($ref instanceof PdfIndirectObjectReference) {
                $form = $edit($ref->value);
            } else {
                $form = PdfDictionary::create($this->acroForm->value);
                $edit($this->trailer->value['Root']->value)->value['AcroForm'] = $form;
            }
            if ($need) {
                unset($form->value['NeedAppearances']);
            }
            if ($gone) {
                $form->value['Fields'] = PdfArray::create($this->prune($this->arr($form->value['Fields'] ?? null), $gone, $edit, 0));
                if (isset($form->value['CO'])) {
                    $form->value['CO'] = PdfArray::create($this->without($this->arr($form->value['CO']), $gone));
                }
            }
        }

        foreach ($dicts as $id => [$gen, $d]) {
            $out[$id] = [$gen, self::ser($d)];
        }
        if (!$out) {
            return $this->raw;
        }
        if (!preg_match_all('/startxref\s+(\d+)/', $this->raw, $m)) {
            throw new PdfFormException('Die PDF-Datei ist beschädigt (kein Querverweis).');
        }
        $buf = $this->raw . (str_ends_with($this->raw, "\n") ? '' : "\n");
        ksort($out);
        $xref = "xref\n";
        foreach ($out as $id => [$gen, $body]) {
            $xref .= $id . " 1\n" . sprintf("%010d %05d n \n", strlen($buf), $gen);
            $buf .= "$id $gen obj\n$body\nendobj\n";
        }
        $pos = strlen($buf);
        $trailer = '/Size ' . $next;
        foreach (['Root', 'Info', 'ID'] as $k) {
            if (isset($this->trailer->value[$k])) {
                $trailer .= '/' . $k . ' ' . self::ser($this->trailer->value[$k]);
            }
        }
        return $buf . $xref . "trailer\n<<" . $trailer . '/Prev ' . end($m[1]) . ">>\nstartxref\n" . $pos . "\n%%EOF\n";
    }

    /* ---------- Fest übernehmen ---------- */

    private function hidden(PdfDictionary $widget): bool
    {
        return ((int) $this->num($widget->value['F'] ?? null) & (2 | 32)) !== 0; // Hidden, NoView
    }

    /** Kästchen-Darstellung des Zustands vormerken; ist sie unbrauchbar, den eigenen Haken, damit kein Kreuz verloren geht. */
    private function drawCheck(array $w, string $state, array &$draw, \Closure $add): void
    {
        $d = $this->dict(PdfIndirectObjectReference::create($w['obj'], 0));
        if ($this->hidden($d)) {
            return;
        }
        $ap = $this->dict($d->value['AP'] ?? null);
        $ref = $this->dict($ap->value['N'] ?? null)?->value[$state] ?? null;
        $form = $this->resolve($ref);
        $dict = $form instanceof PdfStream ? $form->value->value : [];
        // PDF-Regel für Darstellungen: BBox samt Matrix (die „Do“ selbst anwendet) auf das Rechteck abbilden
        $b = array_map(fn ($x) => $this->num($x), $this->arr($dict['BBox'] ?? null));
        $m = array_map(fn ($x) => $this->num($x), $this->arr($dict['Matrix'] ?? null));
        [$a, $bb, $c, $dd, $e, $f] = count($m) === 6 ? $m : [1, 0, 0, 1, 0, 0];
        $xs = $ys = [0];
        if (count($b) === 4) {
            $xs = $ys = [];
            foreach ([[$b[0], $b[1]], [$b[0], $b[3]], [$b[2], $b[1]], [$b[2], $b[3]]] as [$x, $y]) {
                $xs[] = $a * $x + $c * $y + $e;
                $ys[] = $bb * $x + $dd * $y + $f;
            }
        }
        [$qw, $qh] = [max($xs) - min($xs), max($ys) - min($ys)];
        // Als Feld zeigen Anzeigen auch Darstellungen ohne /Subtype oder /BBox, im Seiteninhalt nicht
        if (!$ref instanceof PdfIndirectObjectReference || $this->name($dict['Subtype'] ?? null) !== 'Form' || $qw <= 0 || $qh <= 0) {
            if ($state !== 'Off') {
                $own = $this->checkAppearance($state, $w, $add)->value[$state];
                $draw[$w['page']][] = [$own->value, '1 0 0 1 ' . self::n($w['rect'][0]) . ' ' . self::n($w['rect'][1])];
            }
            return;
        }
        [$sx, $sy] = [($w['rect'][2] - $w['rect'][0]) / $qw, ($w['rect'][3] - $w['rect'][1]) / $qh];
        $draw[$w['page']][] = [$ref->value, self::n($sx) . ' 0 0 ' . self::n($sy) . ' ' . self::n($w['rect'][0] - $sx * min($xs)) . ' ' . self::n($w['rect'][1] - $sy * min($ys))];
    }

    /** Widgets aus den Seiten nehmen und ihre Darstellungen an den Seiteninhalt anhängen. */
    private function flattenPages(array $draw, array $gone, \Closure $edit, \Closure $add): void
    {
        $stream = static fn (string $c) => PdfIndirectObjectReference::create($add('<</Length ' . strlen($c) . ">>\nstream\n" . $c . "\nendstream"), 0);
        foreach ($this->pages as $i => $page) {
            $annots = $this->arr($this->dict(PdfIndirectObjectReference::create($page['obj'], 0))->value['Annots'] ?? null);
            $keep = $this->without($annots, $gone);
            if (count($keep) === count($annots)) {
                continue;
            }
            $p = $edit($page['obj']);
            $p->value['Annots'] = PdfArray::create($keep);
            if (empty($draw[$i])) {
                continue;
            }
            // geerbte oder geteilte Resources: als eigene Kopie an die Seite
            $res = PdfDictionary::create($this->dict($page['res'])->value ?? []);
            $xo = PdfDictionary::create($this->dict($res->value['XObject'] ?? null)->value ?? []);
            $code = "Q\n";
            $n = 0;
            foreach ($draw[$i] as [$obj, $cm]) {
                do {
                    $name = 'Fm' . ++$n;
                } while (isset($xo->value[$name]));
                $xo->value[$name] = PdfIndirectObjectReference::create($obj, 0);
                $code .= 'q ' . $cm . ' cm /' . $name . " Do Q\n";
            }
            $res->value['XObject'] = $xo;
            $p->value['Resources'] = $res;
            $c = $p->value['Contents'] ?? null;
            $r = $this->resolve($c);
            $old = $r instanceof PdfArray ? $r->value : ($c instanceof PdfIndirectObjectReference ? [$c] : []);
            // q … Q: Zustand des Originals darf die Lage nicht verschieben
            $p->value['Contents'] = PdfArray::create([$stream('q'), ...$old, $stream($code)]);
        }
    }

    /** Verweise auf entfallene Objekte streichen. */
    private function without(array $refs, array $gone): array
    {
        return array_values(array_filter($refs, static fn ($r) => !($r instanceof PdfIndirectObjectReference && isset($gone[$r->value]))));
    }

    /** Entfallene Felder aus dem Baum nehmen, leer gewordene Eltern mit. */
    private function prune(array $refs, array &$gone, \Closure $edit, int $depth): array
    {
        $keep = [];
        foreach ($refs as $ref) {
            $d = $ref instanceof PdfIndirectObjectReference && $depth <= 20 ? $this->dict($ref) : null;
            $kids = $d ? $this->arr($d->value['Kids'] ?? null) : [];
            if ($kids) {
                $left = $this->prune($kids, $gone, $edit, $depth + 1);
                if (!$left) {
                    $gone[$ref->value] = true;
                    continue;
                }
                if (count($left) < count($kids)) {
                    $edit($ref->value)->value['Kids'] = PdfArray::create($left);
                }
            } elseif ($d && isset($gone[$ref->value])) {
                continue;
            }
            $keep[] = $ref;
        }
        return $keep;
    }

    /** Text nach Windows-1252; Sonderformen werden ersetzt, alles andere ergibt eine klare Meldung. */
    private static function ansi(string $value, int $element): string
    {
        $value = strtr($value, ["\t" => ' ', "\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '-', "\u{2212}" => '-', "\u{202F}" => ' ', "\u{2009}" => ' ', "\u{2007}" => ' ', "\u{200B}" => '', "\u{FEFF}" => '', "\u{2192}" => '->', "\u{2190}" => '<-', "\u{2264}" => '<=', "\u{2265}" => '>=', "\u{2032}" => "'", "\u{2033}" => '"', 'ł' => 'l', 'Ł' => 'L', 'đ' => 'd', 'Đ' => 'D', 'ı' => 'i']);
        $out = '';
        foreach (mb_str_split($value) as $c) {
            $try = [$c];
            if (class_exists(\Normalizer::class)) {
                $try[] = (string) \Normalizer::normalize($c, \Normalizer::FORM_C);
                $try[] = (string) preg_replace('/\p{Mn}+/u', '', (string) \Normalizer::normalize($c, \Normalizer::FORM_D)); // č → c
            }
            foreach ($try as $t) {
                $a = mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
                if ($t !== '' && mb_convert_encoding($a, 'UTF-8', 'Windows-1252') === $t) {
                    $out .= $a;
                    continue 2;
                }
            }
            throw new PdfFormException('Das Zeichen „' . $c . '“ kann nicht in das Formular geschrieben werden. Bitte ersetzen.', $element);
        }
        return $out;
    }

    private static function daSize(string $da): float
    {
        return preg_match('/([\d.]+)\s+Tf\b/', $da, $m) ? (float) $m[1] : 0.0;
    }

    /** Standardschrift passend zur Schrift aus /DA (Name im /DR des Formulars): [BaseFont, Metrikdatei] */
    private function font(array $field): array
    {
        $base = '';
        if (preg_match('/\/([^\s\/]+)\s+[\d.]+\s+Tf\b/', $field['da'], $m)) {
            $dr = $this->dict($field['dr']);
            $fonts = $this->dict($dr->value['Font'] ?? null);
            $font = $this->dict($fonts->value[$m[1]] ?? null);
            $base = $this->name($font->value['BaseFont'] ?? null) ?: $m[1];
        }
        $bold = (bool) preg_match('/bold|,b|HeBo|TiBo|CoBo/i', $base);
        $italic = (bool) preg_match('/italic|oblique/i', $base);
        $i = (int) $bold + 2 * (int) $italic;
        return match (true) {
            (bool) preg_match('/courier|mono|^Cou/i', $base) => [['Courier', 'Courier-Bold', 'Courier-Oblique', 'Courier-BoldOblique'][$i], ['ccourier', 'ccourierb', 'ccourieri', 'ccourierbi'][$i]],
            (bool) preg_match('/times|^TiRo|^TiBo/i', $base) => [['Times-Roman', 'Times-Bold', 'Times-Italic', 'Times-BoldItalic'][$i], ['ctimes', 'ctimesb', 'ctimesi', 'ctimesbi'][$i]],
            default => [['Helvetica', 'Helvetica-Bold', 'Helvetica-Oblique', 'Helvetica-BoldOblique'][$i], ['chelvetica', 'chelveticab', 'chelveticai', 'chelveticabi'][$i]],
        };
    }

    private static function widths(string $file): array
    {
        static $cache = [];
        if (!isset($cache[$file])) {
            $cw = [];
            require EUEDOK_ROOT . '/vendor/mpdf/mpdf/data/font/' . $file . '.php';
            $cache[$file] = $cw;
        }
        return $cache[$file];
    }

    /** Drehung des Widgets (/MK /R): [Breite, Höhe im Inhalt, Matrix] */
    private function geometry(array $w, ?PdfDictionary $mk): array
    {
        [$bw, $bh] = [$w['rect'][2] - $w['rect'][0], $w['rect'][3] - $w['rect'][1]];
        $r = (((int) $this->num($mk->value['R'] ?? null)) % 360 + 360) % 360;
        return match ($r) {
            90 => [$bh, $bw, [0, 1, -1, 0, $bw, 0]],
            180 => [$bw, $bh, [-1, 0, 0, -1, $bw, $bh]],
            270 => [$bh, $bw, [0, -1, 1, 0, 0, $bh]],
            default => [$bw, $bh, null],
        };
    }

    private static function stream(float $w, float $h, ?array $matrix, string $resources, string $content): string
    {
        return '<</Type/XObject/Subtype/Form/BBox[0 0 ' . self::n($w) . ' ' . self::n($h) . ']'
            . ($matrix ? '/Matrix[' . implode(' ', array_map(self::n(...), $matrix)) . ']' : '')
            . '/Resources<<' . $resources . '>>/Length ' . strlen($content) . ">>\nstream\n" . $content . "\nendstream";
    }

    private static function n(float|int $v): string
    {
        return rtrim(rtrim(sprintf('%.4F', $v), '0'), '.');
    }

    private function color(mixed $v, bool $stroke): string
    {
        $c = array_map(fn ($x) => self::n($this->num($x)), $this->arr($v));
        $op = [1 => 'g', 3 => 'rg', 4 => 'k'][count($c)] ?? null;
        return $op === null ? '' : implode(' ', $c) . ' ' . ($stroke ? strtoupper($op) : $op);
    }

    private function textAppearance(array $field, PdfDictionary $widget, array $w, string $ansi, ?int $pick, int $element, array &$fonts, \Closure $add): int
    {
        $mk = $this->dict($widget->value['MK'] ?? null);
        [$bw, $bh, $matrix] = $this->geometry($w, $mk);
        [$base, $metric] = $this->font($field);
        $fonts[$base] ??= $add('<</Type/Font/Subtype/Type1/BaseFont/' . $base . '/Encoding/WinAnsiEncoding>>');
        $cw = self::widths($metric);
        $width = static function (string $s, float $size) use ($cw): float {
            $sum = 0;
            for ($i = 0, $n = strlen($s); $i < $n; $i++) {
                $sum += $cw[$s[$i]] ?? 600;
            }
            return $sum * $size / 1000;
        };

        // Rahmen und Hintergrund des Felds (/MK) mitzeichnen
        $bs = $this->dict($widget->value['BS'] ?? null);
        $border = isset($bs->value['W']) ? $this->num($bs->value['W']) : 1.0;
        $deco = '';
        if ($mk && ($bg = $this->color($mk->value['BG'] ?? null, false)) !== '') {
            $deco .= $bg . ' 0 0 ' . self::n($bw) . ' ' . self::n($bh) . " re f\n";
        }
        if ($mk && $border > 0 && ($bc = $this->color($mk->value['BC'] ?? null, true)) !== '') {
            $deco .= $bc . ' ' . self::n($border) . ' w ' . self::n($border / 2) . ' ' . self::n($border / 2) . ' ' . self::n($bw - $border) . ' ' . self::n($bh - $border) . " re s\n";
        }

        $multi = $field['multi'];
        $list = $field['type'] === 'list' && !$field['combo'];
        $cell = $field['comb'] ? $bw / $field['max'] : 0;
        $pad = max(2.0, 2 * $border);
        $avail = $bw - 2 * $pad;
        $size = self::daSize($field['da']) ?: ($multi || $list ? 12.0 : max(6.0, min(12.0, ($bh - 2) / 1.16)));
        $min = min(6.0, $size);
        while (!$list) {
            $lines = [];
            foreach (explode("\n", $ansi) as $para) {
                if (!$multi) {
                    $lines[] = $para;
                    continue;
                }
                $cur = '';
                foreach (explode(' ', $para) as $word) {
                    $try = $cur === '' ? $word : $cur . ' ' . $word;
                    if ($cur !== '' && $width($try, $size) > $avail) {
                        $lines[] = $cur;
                        $cur = $word;
                    } else {
                        $cur = $try;
                    }
                }
                $lines[] = $cur;
            }
            $fits = ($cell ? max([0, ...array_map(static fn ($c) => $width($c, $size), str_split($ansi))]) <= $cell : max(array_map(static fn ($l) => $width($l, $size), $lines)) <= $avail)
                && (!$multi || $size * (0.93 + 1.16 * (count($lines) - 1) + 0.25) <= $bh - 2);
            if ($fits) {
                break;
            }
            if ($size <= $min) {
                throw new PdfFormException('Der Text ist auch in kleinster Schrift zu lang für dieses Feld. Bitte kürzen.', $element);
            }
            $size = max($min, $size - 0.5);
        }

        $color = preg_match('/((?:[\d.]+\s+){1}g|(?:[\d.]+\s+){3}rg|(?:[\d.]+\s+){4}k)(?![A-Za-z])/', $field['da'], $m) ? $m[1] : '0 g';
        $lead = $size * 1.16;
        if ($list) { // alle Einträge wie im Original, Gewähltes hinterlegt und sichtbar
            $rows = max(1, (int) (($bh - 2 * $pad) / $lead));
            $first = max(0, (int) $pick - $rows + 1);
            $lines = array_map(static fn ($o) => self::ansi($o[1], $element), array_slice($field['opt'], $first, $rows));
            if ($pick !== null) {
                $deco .= '0.6 0.757 0.855 rg ' . self::n($border) . ' ' . self::n($bh - $pad - ($pick - $first + 1) * $lead) . ' ' . self::n($bw - 2 * $border) . ' ' . self::n($lead) . " re f\n";
            }
        }
        if ($cell && $mk && $border > 0 && ($bc = $this->color($mk->value['BC'] ?? null, true)) !== '') {
            for ($i = 1; $i < $field['max']; $i++) {
                $deco .= $bc . ' ' . self::n($border) . ' w ' . self::n($i * $cell) . ' 0 m ' . self::n($i * $cell) . ' ' . self::n($bh) . " l S\n";
            }
        }
        $y = $multi || $list ? $bh - max(2.0, $pad) - $size * 0.83 : ($bh - $size * 0.72) / 2;
        $s = $deco . "/Tx BMC\nq\n1 1 " . self::n($bw - 2) . ' ' . self::n($bh - 2) . " re W n\nBT\n/F1 " . self::n($size) . ' Tf ' . $color . "\n";
        if ($cell) {
            $free = $field['max'] - strlen($ansi);
            $from = match ($field['q']) { 1 => intdiv($free, 2), 2 => $free, default => 0 };
            foreach ($ansi === '' ? [] : str_split($ansi) as $i => $c) {
                $s .= '1 0 0 1 ' . self::n(($from + $i + 0.5) * $cell - $width($c, $size) / 2) . ' ' . self::n($y) . ' Tm (' . PdfString::escape($c) . ") Tj\n";
            }
            $lines = [];
        }
        foreach ($lines as $i => $line) {
            $x = match ($field['q']) { 1 => ($bw - $width($line, $size)) / 2, 2 => $bw - $pad - $width($line, $size), default => $pad };
            $s .= '1 0 0 1 ' . self::n($x) . ' ' . self::n($y - $i * $lead) . ' Tm (' . PdfString::escape($line) . ") Tj\n";
        }
        return $add(self::stream($bw, $bh, $matrix, '/Font<</F1 ' . $fonts[$base] . ' 0 R>>', $s . "ET\nQ\nEMC"));
    }

    /** Nur für Kästchen ohne eigene Darstellung: schlichter Haken. */
    private function checkAppearance(string $on, array $w, \Closure $add): PdfDictionary
    {
        [$bw, $bh] = [$w['rect'][2] - $w['rect'][0], $w['rect'][3] - $w['rect'][1]];
        $tick = '0 G ' . self::n(min($bw, $bh) / 8) . ' w ' . self::n($bw * 0.2) . ' ' . self::n($bh * 0.5) . ' m ' . self::n($bw * 0.42) . ' ' . self::n($bh * 0.25) . ' l ' . self::n($bw * 0.8) . ' ' . self::n($bh * 0.75) . ' l S';
        return PdfDictionary::create([
            $on => PdfIndirectObjectReference::create($add(self::stream($bw, $bh, null, '', $tick)), 0),
            'Off' => PdfIndirectObjectReference::create($add(self::stream($bw, $bh, null, '', '')), 0),
        ]);
    }

    private static function ser(mixed $v): string
    {
        return match (true) {
            $v instanceof PdfIndirectObjectReference => $v->value . ' ' . $v->generationNumber . ' R',
            $v instanceof PdfDictionary => '<<' . implode('', array_map(static fn ($k, $x) => '/' . $k . ' ' . self::ser($x) . "\n", array_keys($v->value), $v->value)) . '>>',
            $v instanceof PdfArray => '[' . implode(' ', array_map(self::ser(...), $v->value)) . ']',
            $v instanceof PdfHexString => '<' . $v->value . '>',
            $v instanceof PdfString => '(' . $v->value . ')',
            $v instanceof PdfName => '/' . $v->value,
            $v instanceof PdfBoolean => $v->value ? 'true' : 'false',
            $v instanceof PdfNull => 'null',
            $v instanceof PdfNumeric => self::n($v->value),
            default => throw new PdfFormException('Die PDF-Datei enthält nicht unterstützte Objekte.'),
        };
    }
}
