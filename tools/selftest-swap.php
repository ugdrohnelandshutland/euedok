<?php
/*
 * Selbstcheck des Ordnertauschs in public/ (Updater::swapContents), ohne Netz, in einem Temp-Ordner:
 *   php tools/selftest-swap.php
 */
namespace Euedok;

require dirname(__DIR__) . '/app/bootstrap.php';

/** Überdeckt rename() im Updater, um klemmende Dateien nachzustellen */
$block_rename = null;
function rename(string $from, string $to): bool
{
    global $block_rename;
    return !($block_rename && $block_rename($from, $to)) && \rename($from, $to);
}

/** Überdeckt copy() im Updater: nach so vielen Kopien ist der Speicherplatz voll */
$copies_left = PHP_INT_MAX;
function copy(string $from, string $to): bool
{
    global $copies_left;
    return $copies_left-- > 0 && \copy($from, $to);
}

$swap = new \ReflectionMethod(Updater::class, 'swapContents');
$tmp = sys_get_temp_dir() . '/euedok-swap-' . bin2hex(random_bytes(4));
$put = static function (string $dir, array $files) use ($tmp): void {
    foreach ($files as $f => $c) {
        @mkdir(dirname("$tmp/$dir/$f"), 0755, true);
        file_put_contents("$tmp/$dir/$f", $c);
    }
};
$get = static fn (string $f): ?string => is_file("$tmp/$f") ? file_get_contents("$tmp/$f") : null;
$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FEHLER', ' ', $name, "\n";
};
$block = "# php -- BEGIN cPanel-generated handler, do not edit\nAddHandler application/x-httpd-ea-php85 .php\n# php -- END cPanel-generated handler, do not edit\n";

$put('live', ['.htaccess' => "alt\n$block", 'index.php' => 'alt', 'weg.php' => 'alt', 'assets/a.js' => 'alt', '.well-known/x' => 'hoster', '.user.ini' => 'hoster']);
$put('in', ['.htaccess' => "neu\r\n", 'index.php' => 'neu', 'dazu.php' => 'neu', 'assets/a.js' => 'neu']);
$inode = fileinode("$tmp/live");
$swap->invoke(null, "$tmp/live", "$tmp/in", "$tmp/out");
clearstatcache();
$check('Dokumentstamm bleibt derselbe Ordner', fileinode("$tmp/live") === $inode);
$check('neuer Stand aktiv', $get('live/index.php') === 'neu' && $get('live/assets/a.js') === 'neu' && $get('live/dazu.php') === 'neu' && $get('live/weg.php') === null);
$check('alter Stand gesichert', $get('out/index.php') === 'alt' && $get('out/assets/a.js') === 'alt' && $get('out/weg.php') === 'alt');
$check('cPanel-Block übernommen', str_starts_with($get('live/.htaccess'), 'neu') && substr_count($get('live/.htaccess'), 'ea-php85') === 1);
$check('Dateien des Hosters bleiben', $get('live/.well-known/x') === 'hoster' && $get('live/.user.ini') === 'hoster');

$swap->invoke(null, "$tmp/live", "$tmp/out", "$tmp/back");
$check('Zurücktauschen', $get('live/index.php') === 'alt' && $get('live/weg.php') === 'alt' && $get('live/dazu.php') === null && $get('live/assets/a.js') === 'alt'
    && substr_count($get('live/.htaccess'), 'ea-php85') === 1);

// Fehler mitten im Tausch: Sicherungsziel für index.php ist durch einen Ordner blockiert
$put('out2', ['index.php/blockiert' => 'x']);
$threw = false;
try {
    $swap->invoke(null, "$tmp/live", "$tmp/back", "$tmp/out2");
} catch (\Throwable) {
    $threw = true;
}
$check('Fehler beim Tausch → alter Stand vollständig zurück', $threw && $get('live/index.php') === 'alt' && $get('live/assets/a.js') === 'alt' && $get('live/weg.php') === 'alt'
    && $get('live/dazu.php') === null && $get('back/index.php') === 'neu' && $get('back/assets/a.js') === 'neu' && $get('back/dazu.php') === 'neu');

// Tausch scheitert und das Zurücklegen von assets/ klemmt: Sicherung darf nicht gelöscht werden
$put('live3', ['assets/a.js' => 'alt', 'index.php' => 'alt']);
$put('in3', ['assets/a.js' => 'neu', 'index.php' => 'neu']);
$block_rename = static fn (string $from, string $to): bool => str_ends_with($from, 'in3/index.php') || str_ends_with($to, 'in3/assets');
$code = null;
try {
    $swap->invoke(null, "$tmp/live3", "$tmp/in3", "$tmp/out3");
} catch (\Throwable $e) {
    $code = $e->getCode();
}
$block_rename = null;
$check('Zurücklegen klemmt → Sicherung bleibt', $code === 1 && $get('out3/assets/a.js') === 'alt' && $get('live3/index.php') === 'alt');

// Speicherplatz läuft mitten im Tausch voll: auch ohne weitere Kopien muss der alte Stand zurück
$put('live4', ['api.php' => 'alt', 'index.php' => 'alt']);
$put('in4', ['api.php' => 'neu', 'index.php' => 'neu']);
$copies_left = 1;
$code = null;
try {
    $swap->invoke(null, "$tmp/live4", "$tmp/in4", "$tmp/out4");
} catch (\Throwable $e) {
    $code = $e->getCode();
}
$copies_left = PHP_INT_MAX;
$check('Speicherplatz voll → alter Stand vollständig zurück', $code === 0 && $get('live4/api.php') === 'alt' && $get('live4/index.php') === 'alt' && $get('in4/api.php') === 'neu');

Updater::removeTree($tmp);
exit($failed ? 1 : 0);
