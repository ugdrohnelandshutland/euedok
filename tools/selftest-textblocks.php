<?php
/*
 * Selbstcheck der Aussaat von Textbausteinen und Schlagwort-Gruppen (Settings::merge): nur bei fehlendem Schlüssel, nie bei leerer Liste.
 *   php tools/selftest-textblocks.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use Euedok\Defaults;
use Euedok\Settings;

$merge = new ReflectionMethod(Settings::class, 'merge');
$merge->setAccessible(true);
$d = Defaults::masterData();
$seeded = $merge->invoke(null, $d, ['personnel' => []]);
$own = [['id' => 'x', 'label' => 'Eigene', 'keywords' => '', 'active' => true]];
$kept = $merge->invoke(null, $d, ['text_blocks' => [], 'subject_groups' => $own]);
$ok = count($seeded['text_blocks']) === count(Defaults::textBlocks()) && $kept['text_blocks'] === []
    && array_column($seeded['subject_groups'], 'label') === ['BMA', 'Sicherheitswache', 'Verkehrssicherung', 'ABC', 'Brand', 'THL', 'Übung'] && $kept['subject_groups'] === $own;
echo $ok ? "OK\n" : "FEHLER\n";
exit($ok ? 0 : 1);
