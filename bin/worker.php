<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (!is_file(app_root() . '/config.local.php')) {
    fwrite(STDERR, "config.local.php fehlt - bitte bin/install.php ausfuehren.\n");
    exit(1);
}

$pdo = app_db();
$isCli = (PHP_SAPI === 'cli');

// Optionale Obergrenze: Webcron ?max=100, CLI --max=100 (0 = unbegrenzt bis Queue leer/Kontingent)
$max = 0;
if ($isCli) {
    foreach (array_slice($argv ?? [], 1) as $arg) {
        if (preg_match('~^--max=(\d+)$~', (string)$arg, $m)) {
            $max = (int)$m[1];
        }
    }
} else {
    $max = max(0, (int)($_GET['max'] ?? 0));
}

if (!$isCli) {
    // Webcron: nur mit gueltigem Token
    $token = (string)($_GET['token'] ?? '');
    $expected = (string)Db::get('worker_token', '');
    if ($expected === '' || !hash_equals($expected, $token)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$log = static function (string $msg) use ($isCli): void {
    echo ($isCli ? date('c') . ' ' : '') . $msg . "\n";
};

// Lock gegen Parallellaeufe
$lockFile = app_data_dir() . '/worker.lock';
$lock = @fopen($lockFile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    $log('worker: another instance is running, exit');
    exit(0);
}

$key = (string)Db::get('ipapi_key', '');
if ($key === '') {
    $log('worker: no ipapi_key set');
    exit(0);
}

$client = new IpapiClient($key);
$lookup = static fn(string $k, array $ips): array => $client->lookupBatch($ips);
$res = Worker::run($pdo, $key, $lookup, $log, $max);
$log('worker: done processed=' . $res['processed'] . ' queue=' . $res['queue']);

flock($lock, LOCK_UN);
fclose($lock);
exit(0);
