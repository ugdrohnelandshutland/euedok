<?php
/*
 * Selbstcheck Einmal-Token (once_issue/once_use) gegen doppelten Versand der Einsatzbestätigungen:
 *   php tools/selftest-once.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$_SESSION = [];
$a = once_issue('confirm');
$b = once_issue('confirm');
$tabs = [];
for ($i = 0; $i < 11; $i++) {
    $tabs[] = once_issue('x');
}

$cases = [
    'erstes Absenden gilt' => once_use('confirm', $a) === true,
    'zweites Absenden desselben Tokens abgewiesen' => once_use('confirm', $a) === false,
    'zweiter Tab mit eigenem Token gilt' => once_use('confirm', $b) === true,
    'ohne Token abgewiesen' => once_use('confirm', null) === false,
    'fremdes Token abgewiesen' => once_use('confirm', 'abc') === false,
    'Token gilt nur für seinen Bereich' => once_use('confirm', $tabs[10]) === false,
    'Liste behält die letzten 10' => count($_SESSION['once']['x']) === 10 && once_use('x', $tabs[0]) === false && once_use('x', $tabs[10]) === true,
];
$failed = 0;
foreach ($cases as $name => $ok) {
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FEHLER', ' ', $name, "\n";
}
exit($failed ? 1 : 0);
