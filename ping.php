<?php
declare(strict_types=1);
// Leichtgewichtiger Datenstand fuer das Live-Polling: kein Session-Start, keine Templates.
require __DIR__ . '/src/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!is_file(__DIR__ . '/config.local.php')) {
    http_response_code(500);
    exit;
}
echo json_encode(Repository::liveState(app_db()));
