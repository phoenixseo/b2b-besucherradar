<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$root = app_root();
$configFile = $root . '/config.local.php';
$installedFlag = $root . '/data/.installed';
$done = false;
$error = null;

$already = is_file($configFile) && is_file($installedFlag);

if (!$already && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $siteName = trim((string)($_POST['site_name'] ?? ''));
    $lang = (string)($_POST['lang'] ?? 'de');
    if (!in_array($lang, I18n::LANGS, true)) {
        $lang = 'de';
    }
    $key = trim((string)($_POST['api_key'] ?? ''));

    $dataDir = $root . '/data';
    if (!is_dir($dataDir) && !@mkdir($dataDir, 0775, true)) {
        $error = 'Ordner data/ konnte nicht angelegt werden.';
    }
    if ($error === null) {
        $salt = bin2hex(random_bytes(32));
        $workerToken = bin2hex(random_bytes(16));
        $cfg = "<?php\nreturn [\n"
            . "    'db' => __DIR__ . '/data/radar.sqlite',\n"
            . "    'salt' => " . var_export($salt, true) . ",\n"
            . "    'worker_token' => " . var_export($workerToken, true) . ",\n"
            . "];\n";
        if (@file_put_contents($configFile, $cfg) === false) {
            $error = 'config.local.php konnte nicht geschrieben werden (Schreibrechte prüfen).';
        } else {
            @chmod($configFile, 0640);
        }
    }
    if ($error === null) {
        $pdo = Db::init($dataDir . '/radar.sqlite');
        Schema::migrate($pdo);
        BotGroups::seed($pdo);
        Db::set('site_name', $siteName);
        Db::set('lang', $lang);
        if ($key !== '') {
            Db::set('ipapi_key', $key);
            Db::set('key_status', 'ok');
        }
        Db::set('worker_token', $workerToken);
        @file_put_contents($installedFlag, date('c'));
        $done = true;
    }
}
?><!doctype html>
<html lang="de">
<head><meta charset="utf-8"><title>Installation · B2B-Besucherradar</title>
<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;line-height:1.5;padding:0 1rem}
label{display:block;margin:.8rem 0 .2rem;font-size:.92rem}input[type=text],input[type=password],select{width:100%;padding:.45rem;font-size:.95rem}
button{margin-top:1rem;padding:.5rem 1rem;font-size:.95rem}.err{color:#8a1f14}.ok{color:#175c31}code{background:#eef2f7;padding:.1rem .3rem}</style>
</head>
<body>
<h1>B2B-Besucherradar – Installation</h1>
<?php if ($already): ?>
  <p class="ok">Bereits installiert. <code>bin/install.php</code> bitte löschen.</p>
  <p><a href="../index.php">Zum Radar</a></p>
<?php elseif ($done): ?>
  <p class="ok">Fertig. Datenbank angelegt, Bot-Gruppen gesetzt.</p>
  <ol>
    <li><strong>bin/install.php jetzt löschen.</strong></li>
    <li>Zugangsschutz setzen: <code>.htaccess</code> mit <code>AuthType Basic</code> und <code>.htpasswd</code> (siehe README).</li>
    <li>Cron einrichten: <code>*/10 * * * * php <?= htmlspecialchars($root, ENT_QUOTES) ?>/bin/worker.php</code> (oder Webcron mit dem Token aus den Einstellungen).</li>
  </ol>
  <p><a href="../index.php">Zum Radar</a></p>
<?php else: ?>
  <?php if ($error !== null): ?><p class="err"><?= htmlspecialchars($error, ENT_QUOTES) ?></p><?php endif; ?>
  <form method="post">
    <label>Website-Name</label>
    <input type="text" name="site_name" maxlength="120" value="<?= htmlspecialchars((string)($_POST['site_name'] ?? ''), ENT_QUOTES) ?>">
    <label>Standardsprache</label>
    <select name="lang"><option value="de">Deutsch</option><option value="en">English</option></select>
    <label>ipapi.is Lookup-Key (ro_…)</label>
    <input type="password" name="api_key" autocomplete="off" placeholder="ro_…">
    <p>Jeder Nutzer mit eigenem ipapi.is-Account und eigenem Lookup-Key.</p>
    <button type="submit">Installieren</button>
  </form>
<?php endif; ?>
</body>
</html>
