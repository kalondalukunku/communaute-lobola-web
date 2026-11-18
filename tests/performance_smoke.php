<?php

$root = dirname(__DIR__);
$failures = [];

function assertContains(string $needle, string $contents, string $name, array &$failures): void
{
    if (strpos($contents, $needle) === false) {
        $failures[] = "$name: missing `$needle`";
    }
}

function readSource(string $path, array &$failures): string
{
    $contents = @file_get_contents($path);
    if ($contents === false) {
        $failures[] = "Unable to read $path";
        return '';
    }
    return $contents;
}

$player = readSource($root . '/assets/js/modules/player.js', $failures);
assertContains('countedTrackIndex', $player, 'player', $failures);
assertContains('viewRequest.abort()', $player, 'player', $failures);
assertContains('window.setTimeout(() => viewRequest?.abort(), 10000)', $player, 'player', $failures);

$onoff = readSource($root . '/assets/js/modules/onoff.js', $failures);
assertContains('checkbox.dataset.submitting === "true"', $onoff, 'onoff', $failures);
assertContains('new AbortController()', $onoff, 'onoff', $failures);
assertContains('window.setTimeout(() => controller.abort(), 10000)', $onoff, 'onoff', $failures);
assertContains('refreshCards.controller.abort()', $onoff, 'onoff', $failures);

$app = readSource($root . '/assets/js/app.js', $failures);
assertContains('window.clearTimeout(hideLoaderTimeout)', $app, 'app loader', $failures);
assertContains("window.addEventListener('pagehide'", $app, 'app loader', $failures);

foreach (['index.php', 'show.php', 'reponses.php'] as $view) {
    $source = readSource($root . '/app/views/pensees/' . $view, $failures);
    assertContains('const activeRequests = new Set()', $source, 'pensees/' . $view, $failures);
    assertContains('window.setTimeout(() => controller.abort(), 15000)', $source, 'pensees/' . $view, $failures);
    assertContains("window.addEventListener('pagehide'", $source, 'pensees/' . $view, $failures);
}

$model = readSource($root . '/app/models/Pensee.php', $failures);
assertContains('LIMIT 100', $model, 'Pensee model', $failures);

$api = readSource($root . '/app/controllers/ApiController.php', $failures);
assertContains('flock($lock, LOCK_EX | LOCK_NB)', $api, 'backup lock', $failures);
assertContains('flock($lock, LOCK_UN)', $api, 'backup unlock', $failures);

$views = readSource($root . '/app/models/Vues.php', $failures);
assertContains('INSERT INTO {$this->table}', $views, 'synchronous view insert', $failures);
assertContains('WHERE NOT EXISTS', $views, 'idempotent view insert', $failures);
if (strpos($views, 'enseignement_vues_queue') !== false) {
    $failures[] = 'web hosting fallback must not require a background queue';
}

$controller = readSource($root . '/app/controllers/EnseignementController.php', $failures);
assertContains('->enregistrerVueUnique(', $controller, 'view endpoint trigger', $failures);

$database = readSource($root . '/app/core/Database.php', $failures);
assertContains('PDO::ATTR_TIMEOUT => 10', $database, 'database timeout', $failures);

$phpFiles = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $path = str_replace('\\', '/', $file->getPathname());
    if (strpos($path, '/vendor/') !== false) {
        continue;
    }
    $phpFiles[] = $file->getPathname();
}

foreach ($phpFiles as $phpFile) {
    $phpBinary = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN'
        && is_file('C:/xampp/php/php.exe')
        ? 'C:/xampp/php/php.exe'
        : 'php';
    exec(escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($phpFile) . ' 2>&1', $output, $exitCode);
    if ($exitCode !== 0) {
        $failures[] = basename($phpFile) . ': ' . implode("\n", $output);
    }
    $output = [];
}

if ($failures) {
    fwrite(STDERR, "PERFORMANCE_SMOKE_FAILED\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo "PERFORMANCE_SMOKE_PASSED\n";
