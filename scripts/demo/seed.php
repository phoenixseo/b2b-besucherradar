<?php
declare(strict_types=1);

/**
 * Demo-Seed: erzeugt einen erfundenen Datensatz fuer Screenshots und zum Ausprobieren.
 * Kein ipapi.is-Aufruf, keine echten Personen oder Firmen (Domains auf .example,
 * IP-Adressen aus den Dokumentationsbereichen und nur als HMAC-Hash gespeichert).
 *
 * Aufruf:  php scripts/demo/seed.php [--reset]
 * Voraussetzung: config.local.php existiert (z. B. aus bin/install.php oder von Hand).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../../src/bootstrap.php';

if (!is_file(app_root() . '/config.local.php')) {
    fwrite(STDERR, "config.local.php fehlt - bitte zuerst installieren.\n");
    exit(1);
}

$pdo = app_db();
if (in_array('--reset', $argv ?? [], true)) {
    foreach (['agg_daily', 'hits', 'ip_cache', 'lookup_queue', 'imports'] as $t) {
        $pdo->exec("DELETE FROM $t");
    }
}

Db::set('site_name', 'Demo Sicherheitsdienste');
Db::set('lang', 'de');
Db::set('ipapi_key', 'ro_demo_00000000000000000000000000000000');
Db::set('key_status', 'ok');
Db::set('quota_remaining', '730');
Db::set('quota_reset', (string)(time() + 9 * 3600));
Db::set('collector_daily_cap', '');

mt_srand(20261220);
$salt = (string)app_config()['salt'];
$now = time();
BotGroups::seed($pdo);
$botGroups = BotGroups::load($pdo);

$pdo->beginTransaction();
$pdo->prepare('INSERT INTO imports(filename, format, imported_at, lines_total, lines_ok, lines_skipped, unique_ips) VALUES(?,?,?,?,?,?,?)')
    ->execute(['demo-access-log.csv', 'csv', date('c', $now - 3600), 0, 0, 0, 0]);
$importId = (int)$pdo->lastInsertId();
$pdo->commit();

$host = 'www.demo-sicherheit.example';
$sitePages = ['/', '/leistungen', '/leistungen/unterweisung', '/leistungen/brandschutz', '/preise', '/ueber-uns', '/kontakt', '/blog/arbeitssicherheit-kmu'];

/** @return array{0:string,1:string,2:string} name, domain, city */
$firms = [
    ['Beispiel GmbH', 'beispiel-gmbh.example', 'Hamburg', 3320, 'Beispiel GmbH', 'business', 40, ['/', '/leistungen', '/preise', '/kontakt', '/ueber-uns']],
    ['Musterbau AG', 'musterbau.example', 'Lübeck', 3321, 'Musterbau AG', 'business', 30, ['/', '/leistungen', '/leistungen/unterweisung', '/kontakt']],
    ['Nordlicht Logistik GmbH', 'nordlicht-logistik.example', 'Kiel', 3322, 'Nordlicht Logistik GmbH', 'business', 26, ['/', '/leistungen', '/preise']],
    ['Elbe Maschinenbau GmbH', 'elbe-maschinenbau.example', 'Lüneburg', 3323, 'Elbe Maschinenbau GmbH', 'business', 22, ['/', '/leistungen/brandschutz', '/kontakt']],
    ['Alster Handel GmbH', 'alster-handel.example', 'Hamburg', 3324, 'Alster Handel GmbH', 'business', 18, ['/', '/preise', '/ueber-uns']],
    ['Kontor Nord GmbH', 'kontor-nord.example', 'Flensburg', 3325, 'Kontor Nord GmbH', 'business', 14, ['/', '/kontakt']],
    ['Digitalwerk Nord GmbH', 'digitalwerk-nord.example', 'Hamburg', 3326, 'Digitalwerk Nord GmbH', 'business', 11, ['/', '/blog/arbeitssicherheit-kmu', '/leistungen']],
    ['Hansa Elektrotechnik GmbH', 'hansa-elektro.example', 'Schwerin', 3327, 'Hansa Elektrotechnik GmbH', 'business', 9, ['/', '/leistungen/brandschutz']],
    ['Seeblick Immobilien GmbH', 'seeblick-immo.example', 'Travemünde', 3328, 'Seeblick Immobilien GmbH', 'business', 7, ['/', '/preise']],
    ['Institut für Musterforschung', 'institut-muster.example', 'Lübeck', 3329, 'Institut für Musterforschung', 'education', 6, ['/', '/ueber-uns']],
    ['Stadtwerke Musterstadt', 'stadtwerke-muster.example', 'Neumünster', 3330, 'Stadtwerke Musterstadt', 'government', 5, ['/', '/leistungen']],
    ['Nordbank Muster AG', 'nordbank-muster.example', 'Hamburg', 3331, 'Nordbank Muster AG', 'banking', 4, ['/', '/leistungen/unterweisung']],
];
$bots = [
    ['GoogleBot', 220], ['BingBot', 90], ['UptimeRobot', 130], ['AhrefsBot', 60],
    ['FacebookBot', 40], ['ClaudeBot', 34], ['GPTBot', 18], ['SemrushBot', 24],
];
$suspects = [['vpn', 24], ['proxy', 14], ['abuser', 9], ['tor', 6]];
$noise = [['mobile', 36], ['isp', 48], ['hosting', 42], ['unknown', 12]];

$sources = [];
$firmN = 1;
foreach ($firms as $f) {
    [$name, $domain, $city, $asn, $org, $type, $weight, $pages] = $f;
    $entry = [
        'is_crawler' => false, 'is_datacenter' => false, 'is_tor' => false, 'is_proxy' => false,
        'is_vpn' => false, 'is_abuser' => false, 'is_mobile' => false,
        'company' => ['name' => $name, 'domain' => $domain, 'type' => $type],
        'asn' => ['asn' => $asn, 'org' => $org],
        'hostname' => 'mail.' . $domain,
        'location' => ['city' => $city, 'country_code' => 'DE'],
    ];
    $sources[] = ['ip' => '192.0.2.' . $firmN++, 'entry' => $entry, 'weight' => $weight, 'pages' => $pages];
}
$botN = 1;
foreach ($bots as [$bn, $weight]) {
    $entry = [
        'is_crawler' => $bn, 'is_datacenter' => true,
        'company' => ['name' => 'Hosting Provider', 'domain' => 'hosting.example', 'type' => 'hosting'],
        'asn' => ['asn' => 64500, 'org' => 'Hosting Provider'],
        'hostname' => 'crawl-' . $botN . '.crawler.example',
        'location' => ['city' => 'Frankfurt', 'country_code' => 'DE'],
    ];
    $sources[] = ['ip' => '198.51.100.' . $botN++, 'entry' => $entry, 'weight' => $weight, 'pages' => $sitePages];
}
$sN = 1;
foreach ($suspects as [$reason, $weight]) {
    $entry = [
        'is_crawler' => false, 'is_datacenter' => false,
        'is_tor' => $reason === 'tor', 'is_proxy' => $reason === 'proxy',
        'is_vpn' => $reason === 'vpn', 'is_abuser' => $reason === 'abuser',
        'company' => ['name' => '', 'domain' => '', 'type' => 'isp'],
        'asn' => ['asn' => 64510, 'org' => 'Network Provider'],
        'location' => ['city' => 'Berlin', 'country_code' => 'DE'],
    ];
    $sources[] = ['ip' => '203.0.113.' . $sN++, 'entry' => $entry, 'weight' => $weight, 'pages' => $sitePages];
}
$nN = 1;
foreach ($noise as [$sub, $weight]) {
    $entry = [
        'is_crawler' => false,
        'is_datacenter' => $sub === 'hosting',
        'is_mobile' => $sub === 'mobile',
        'company' => ['name' => $sub === 'hosting' ? 'Cloud Hosting' : 'Telekommunikation', 'domain' => $sub === 'hosting' ? 'cloud.example' : 'telco.example', 'type' => $sub === 'hosting' ? 'hosting' : 'isp'],
        'asn' => ['asn' => 64520 + $nN, 'org' => 'Network Provider'],
        'location' => ['city' => 'Hamburg', 'country_code' => 'DE'],
    ];
    $sources[] = ['ip' => '203.0.113.' . (50 + $nN++), 'entry' => $entry, 'weight' => $weight, 'pages' => $sitePages];
}

$upCache = $pdo->prepare(
    'INSERT INTO ip_cache(ip_hash, fetched_at, expires_at, company_name, company_domain, company_type,
        asn, asn_org, hostname, city, country, bot_name, bot_group, category, reason, payload)
     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
     ON CONFLICT(ip_hash) DO UPDATE SET
        fetched_at = excluded.fetched_at, expires_at = excluded.expires_at,
        company_name = excluded.company_name, company_domain = excluded.company_domain,
        company_type = excluded.company_type, asn = excluded.asn, asn_org = excluded.asn_org,
        hostname = excluded.hostname, city = excluded.city, country = excluded.country,
        bot_name = excluded.bot_name, bot_group = excluded.bot_group,
        category = excluded.category, reason = excluded.reason, payload = excluded.payload'
);
$pdo->beginTransaction();
$coded = [];
foreach ($sources as &$src) {
    $hash = LogParser::ipHash($src['ip'], $salt);
    $src['hash'] = $hash;
    $c = Classifier::classify($src['entry'], $botGroups);
    $e = $src['entry'];
    $upCache->execute([
        $hash, date('c', $now - 7200), date('c', $now + 28 * 86400),
        $e['company']['name'] ?? null, $e['company']['domain'] ?? null, $e['company']['type'] ?? null,
        (int)($e['asn']['asn'] ?? 0), (string)($e['asn']['org'] ?? ''), (string)($e['hostname'] ?? ''),
        (string)($e['location']['city'] ?? ''), (string)($e['location']['country_code'] ?? ''),
        $c['bot_name'], $c['bot_group'], $c['category'], $c['reason'],
        json_encode($e, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ]);
    $coded[] = $src;
}
unset($src);
$pdo->commit();

$totalWeight = array_sum(array_column($coded, 'weight'));
$insHit = $pdo->prepare(
    "INSERT INTO hits(import_id, ts, day, ip_hash, path, status, ua, host, source) VALUES(?,?,?,?,?,?,?,?,'import')"
);

$totalHits = 0;
$ipsSeen = [];
$pdo->beginTransaction();
for ($d = 11; $d >= 0; $d--) {
    $dayStart = strtotime(date('Y-m-d', $now - $d * 86400) . ' 00:00:00');
    $maxSec = ($d === 0) ? max(60, $now - $dayStart - 60) : 86340;
    $count = 460 + mt_rand(-60, 60);
    for ($i = 0; $i < $count; $i++) {
        $pick = mt_rand(1, $totalWeight);
        $acc = 0;
        $chosen = $coded[0];
        foreach ($coded as $src) {
            $acc += $src['weight'];
            if ($pick <= $acc) {
                $chosen = $src;
                break;
            }
        }
        $pages = $chosen['pages'];
        $path = $pages[mt_rand(0, count($pages) - 1)];
        $roll = mt_rand(1, 100);
        $status = $roll <= 90 ? 200 : ($roll <= 96 ? 301 : 404);
        $ts = $dayStart + mt_rand(0, $maxSec);
        $insHit->execute([
            $importId, $ts, date('Y-m-d', $ts), $chosen['hash'], $path, $status,
            'Mozilla/5.0 (demo seed)', $host,
        ]);
        $totalHits++;
        $ipsSeen[$chosen['hash']] = true;
    }
}
$pdo->prepare('UPDATE imports SET lines_total = ?, lines_ok = ?, lines_skipped = ?, unique_ips = ? WHERE id = (SELECT MAX(id) FROM imports)')
    ->execute([$totalHits + 3, $totalHits, 3, count($ipsSeen)]);
$pdo->commit();

Aggregator::aggregateAll($pdo);
echo "demo seed ok: hits={$totalHits} sources=" . count($coded) . " days=12\n";
