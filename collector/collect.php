<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}
$len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($len > Collector::MAX_BODY) {
    http_response_code(413);
    exit;
}
$raw = (string)file_get_contents('php://input', false, null, 0, Collector::MAX_BODY);
$data = json_decode($raw, true);
$path = is_array($data) && isset($data['p']) ? (string)$data['p'] : '/';
$host = is_array($data) && isset($data['h']) ? (string)$data['h'] : (string)($_SERVER['HTTP_HOST'] ?? '');
$cfg = app_config();
Collector::record(
    app_db(),
    (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
    $path,
    $host,
    (string)($cfg['salt'] ?? '')
);
http_response_code(204);
