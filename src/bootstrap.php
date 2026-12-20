<?php
declare(strict_types=1);

require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/BotGroups.php';
require_once __DIR__ . '/BotUa.php';
require_once __DIR__ . '/Classifier.php';
require_once __DIR__ . '/LogParser.php';
require_once __DIR__ . '/IpapiClient.php';
require_once __DIR__ . '/Quota.php';
require_once __DIR__ . '/Aggregator.php';
require_once __DIR__ . '/Importer.php';
require_once __DIR__ . '/Collector.php';
require_once __DIR__ . '/Worker.php';
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/I18n.php';

function app_root(): string
{
    return dirname(__DIR__);
}

/** @return array{db:string, salt:string, worker_token:string} */
function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = app_root() . '/config.local.php';
        if (!is_file($file)) {
            throw new RuntimeException('config.local.php fehlt - bitte bin/install.php ausfuehren.');
        }
        $cfg = require $file;
    }
    return $cfg;
}

function ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    $unit = strtolower(substr($v, -1));
    $n = (int)$v;
    return match ($unit) {
        'g' => $n * 1024 * 1024 * 1024,
        'm' => $n * 1024 * 1024,
        'k' => $n * 1024,
        default => (int)$v,
    };
}

function app_data_dir(): string
{
    return app_root() . '/data';
}

function app_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $cfg = app_config();
        $pdo = Db::init($cfg['db']);
        // Migration nur, wenn sich das Schema geaendert hat (spart Arbeit je Request)
        $ver = false;
        try {
            $st = $pdo->query("SELECT value FROM settings WHERE key = 'schema_version'");
            $ver = $st !== false ? $st->fetchColumn() : false;
        } catch (Throwable $e) {
            $ver = false;
        }
        if ((string)$ver !== (string)Schema::VERSION) {
            Schema::migrate($pdo);
        }
    }
    return $pdo;
}
