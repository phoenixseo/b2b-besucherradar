<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

if (!is_file(__DIR__ . '/config.local.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Nicht installiert - bitte bin/install.php aufrufen.";
    exit;
}

$pdo = app_db();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$lang = $_GET['lang'] ?? $_COOKIE['radar_lang'] ?? (string)Db::get('lang', 'de');
if (!in_array($lang, I18n::LANGS, true)) {
    $lang = 'de';
}
if (isset($_GET['lang'])) {
    setcookie('radar_lang', (string)$lang, ['expires' => time() + 86400 * 365, 'path' => '/', 'samesite' => 'Lax']);
}
I18n::init((string)$lang);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = (string)$_SESSION['csrf'];

$view = (string)($_GET['view'] ?? 'overview');
$days = (int)($_GET['days'] ?? 30);
if (!in_array($days, [7, 30, 90], true)) {
    $days = 30;
}
$salt = (string)app_config()['salt'];

// Live-Polling: Datenstand als JSON (gleicher Passwortschutz wie das Dashboard)
if ($view === 'ping') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(Repository::liveState($pdo));
    exit;
}

$flash = null;
$flashErr = null;
if (isset($_GET['imported'])) {
    $flash = t('imports.done', ['n' => (int)$_GET['imported']]);
}
if (isset($_GET['saved'])) {
    $flash = t('settings.saved');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Zu grosser Request: PHP leert $_POST/$_FILES, wenn CONTENT_LENGTH > post_max_size
    $postMax = ini_bytes((string)ini_get('post_max_size'));
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($postMax > 0 && $contentLength > $postMax && empty($_POST) && empty($_FILES)) {
        $flashErr = t('imports.error_post_max', ['max' => round($postMax / 1048576, 1)]);
        $view = 'imports';
    } elseif (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('CSRF');
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'settings') {
            Db::set('site_name', trim((string)($_POST['site_name'] ?? '')));
            $newLang = (string)($_POST['lang'] ?? 'de');
            if (in_array($newLang, I18n::LANGS, true)) {
                Db::set('lang', $newLang);
            }
            $key = trim((string)($_POST['api_key'] ?? ''));
            if ($key !== '') {
                Db::set('ipapi_key', $key);
                Db::set('key_status', 'ok');
            }
            $cap = (int)($_POST['collector_daily_cap'] ?? 0);
            Db::set('collector_daily_cap', $cap > 0 ? (string)$cap : '');
            header('Location: ?view=settings&saved=1');
            exit;
        }

        if ($action === 'import') {
            $file = $_FILES['logfile'] ?? null;
            $errCode = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
                $flashErr = t('imports.error_upload_limit', ['max' => round(ini_bytes((string)ini_get('upload_max_filesize')) / 1048576, 1)]);
            } elseif ($errCode !== UPLOAD_ERR_OK) {
                $flashErr = t('imports.error_upload');
            } elseif ((int)$file['size'] > 20 * 1024 * 1024) {
                $flashErr = t('imports.error_size');
            } else {
                $content = (string)file_get_contents((string)$file['tmp_name']);
                @unlink((string)$file['tmp_name']);
                if (trim($content) === '') {
                    $flashErr = t('imports.error_empty');
                } else {
                    $format = LogParser::detectFormat($content);
                    $res = Importer::import($pdo, basename((string)$file['name']), $content, $format, $salt);
                    if ($res['lines_ok'] === 0) {
                        $flashErr = t('imports.error_empty');
                    } else {
                        header('Location: ?view=imports&imported=' . $res['lines_ok'] . '&autowork=1');
                        exit;
                    }
                }
            }
            $view = 'imports';
        }
    }
}

$siteName = (string)Db::get('site_name', '');
$quota = Quota::state($pdo);
$data = ['days' => $days];
$data['live_state'] = json_encode(Repository::liveState($pdo));

// Worker-Aufruf fuer Webcron/Button (Token nur im bereits geschuetzten UI sichtbar)
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$hostName = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$baseUrl = ($isHttps ? 'https' : 'http') . '://' . $hostName . $basePath;
$workerTokenDb = (string)Db::get('worker_token', '');
if ($workerTokenDb === '') {
    $workerTokenDb = (string)(app_config()['worker_token'] ?? '');
}
$data['worker_url'] = $workerTokenDb !== '' ? $baseUrl . '/bin/worker.php?token=' . rawurlencode($workerTokenDb) : '';
$data['autowork'] = !empty($_GET['autowork']);
$data['cron_cmd'] = '*/10 * * * * ' . PHP_BINDIR . '/php ' . app_root() . '/bin/worker.php >> ' . app_data_dir() . '/worker.log 2>&1';
$data['php_bin'] = PHP_BINDIR . '/php';
$collectUrl = $baseUrl . '/collector/collect.php';
$data['collect_url'] = $collectUrl;
$data['collector_snippet'] = "<script>\n(function(){try{\n  var b=JSON.stringify({p:location.pathname,h:location.host});\n"
    . "  if(navigator.sendBeacon){navigator.sendBeacon('" . $collectUrl . "',b);}\n"
    . "  else{var x=new XMLHttpRequest();x.open('POST','" . $collectUrl . "',true);x.setRequestHeader('Content-Type','text/plain');x.send(b);}\n"
    . "}catch(e){}})();\n</script>";

switch ($view) {
    case 'firms':
        $data['firms'] = Repository::firms($pdo, $days);
        $data['page_title'] = t('firms.title');
        $template = __DIR__ . '/templates/firms.php';
        break;

    case 'firm':
        $key = (string)($_GET['key'] ?? '');
        $st = $pdo->prepare("SELECT entity_label FROM agg_daily WHERE category = 'firm' AND entity_key = ? LIMIT 1");
        $st->execute([$key]);
        $label = (string)($st->fetchColumn() ?: $key);
        $data['key'] = $key;
        $data['label'] = $label;
        $data['detail'] = Repository::firmDetail($pdo, $key, $days);
        $data['page_title'] = $label;
        $template = __DIR__ . '/templates/firm.php';
        break;

    case 'bots':
        $data['bots'] = Repository::bots($pdo, $days);
        $data['page_title'] = t('bots.title');
        $template = __DIR__ . '/templates/bots.php';
        break;

    case 'suspects':
        $data['suspects'] = Repository::suspects($pdo, $days);
        $data['page_title'] = t('suspects.title');
        $template = __DIR__ . '/templates/suspects.php';
        break;

    case 'noise':
        $data['noise'] = Repository::noise($pdo, $days);
        $data['page_title'] = t('noise.title');
        $template = __DIR__ . '/templates/noise.php';
        break;

    case 'pages':
        $filterImport = isset($_GET['import']) ? max(0, (int)$_GET['import']) : 0;
        $filterHost = trim((string)($_GET['host'] ?? ''));
        $data['pages'] = Repository::pages($pdo, $days, $filterImport ?: null, $filterHost);
        $data['imports'] = Repository::imports($pdo);
        $data['hosts'] = Repository::hosts($pdo);
        $data['filter_import'] = $filterImport;
        $data['filter_host'] = $filterHost;
        $data['page_title'] = t('pages.title');
        $template = __DIR__ . '/templates/pages.php';
        break;

    case 'imports':
        $data['imports'] = Repository::imports($pdo);
        $data['csrf'] = $csrf;
        $data['page_title'] = t('imports.title');
        $template = __DIR__ . '/templates/imports.php';
        break;

    case 'settings':
        $data['settings'] = [
            'site_name' => (string)Db::get('site_name', ''),
            'lang' => (string)Db::get('lang', 'de'),
            'ipapi_key' => (string)Db::get('ipapi_key', ''),
            'collector_daily_cap' => (string)Db::get('collector_daily_cap', ''),
        ];
        $data['quota'] = $quota;
        $data['worker_token'] = $workerTokenDb;
        $data['csrf'] = $csrf;
        $data['page_title'] = t('settings.title');
        $template = __DIR__ . '/templates/settings.php';
        break;

    case 'help':
        $data['page_title'] = t('help.title');
        $template = __DIR__ . '/templates/help.php';
        break;

    case 'overview':
    default:
        $view = 'overview';
        $data['ov'] = Repository::overview($pdo, $days);
        $data['locations'] = Repository::locations($pdo, $days);
        $data['mixed_sources'] = (int)$pdo->query('SELECT COUNT(DISTINCT source) FROM hits')->fetchColumn() > 1;
        $data['quota'] = $quota;
        $data['page_title'] = t('overview.title');
        $template = __DIR__ . '/templates/overview.php';
        break;
}

include __DIR__ . '/templates/layout.php';
