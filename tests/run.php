<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

date_default_timezone_set('UTC');

$GLOBALS['passes'] = 0;
$GLOBALS['fails'] = 0;

function ok(string $name, bool $cond, $got = null): void
{
    if ($cond) {
        $GLOBALS['passes']++;
    } else {
        $GLOBALS['fails']++;
        echo "FAIL: $name";
        if ($got !== null) {
            echo ' got=' . var_export($got, true);
        }
        echo "\n";
    }
}

function eq(string $name, $exp, $got): void
{
    ok($name, $exp === $got, $got);
}

function memDb(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    Schema::migrate($pdo);
    BotGroups::seed($pdo);
    return $pdo;
}

$salt = 'test-salt-123';
$fxDir = __DIR__ . '/fixtures';

// ---------- LogParser ----------
$apache = (string)file_get_contents($fxDir . '/apache.log');
eq('detect apache', 'apache_combined', LogParser::detectFormat($apache));
$pa = LogParser::parse($apache, 'apache_combined', $salt);
eq('apache total', 7, $pa['total']);
eq('apache ok', 5, $pa['ok']);
eq('apache skipped', 2, $pa['skipped']);
eq('apache day', '2026-12-18', $pa['rows'][0]['day']);
eq('apache hash len', 64, strlen($pa['rows'][0]['ip_hash']));
eq('apache path', '/leistungen', $pa['rows'][0]['path']);
eq('apache status', 200, $pa['rows'][0]['status']);

$nginx = (string)file_get_contents($fxDir . '/nginx.log');
$pn = LogParser::parse($nginx, 'apache_combined', $salt);
eq('nginx ok', 5, $pn['ok']);
eq('nginx skipped', 0, $pn['skipped']);

$csv = (string)file_get_contents($fxDir . '/import.csv');
$pc = LogParser::parse($csv, 'csv', $salt);
eq('csv total', 6, $pc['total']);
eq('csv ok', 5, $pc['ok']);
eq('csv skipped', 1, $pc['skipped']);
eq('csv path', '/preise', $pc['rows'][0]['path']);
eq('csv ua leer', '', $pc['rows'][1]['ua']);
eq('csv day', '2026-12-18', $pc['rows'][0]['day']);

$hos = (string)file_get_contents($fxDir . '/hostinger.csv');
$ph = LogParser::parse($hos, 'csv', $salt);
eq('hostinger total', 6, $ph['total']);
eq('hostinger ok', 5, $ph['ok']);
eq('hostinger skipped', 1, $ph['skipped']);
eq('hostinger day', '2026-12-18', $ph['rows'][0]['day']);
eq('hostinger path', '/', $ph['rows'][0]['path']);
eq('hostinger status', 301, $ph['rows'][0]['status']);
eq('hostinger post path', '/wp-admin/admin-ajax.php', $ph['rows'][1]['path']);
ok('hostinger ua plus zu leerzeichen', strpos($ph['rows'][0]['ua'], '+') === false && strpos($ph['rows'][0]['ua'], ' ') !== false);

eq('canonical ipv4', '8.8.8.8', LogParser::canonicalIp('8.8.8.8'));
eq('canonical ipv6', '2606:4700:4700::1111', LogParser::canonicalIp('2606:4700:4700:0:0:0:0:1111'));
eq('private ip null', null, LogParser::canonicalIp('127.0.0.1'));
eq('kaputte ip null', null, LogParser::canonicalIp('nix'));

// ---------- Classifier ----------
$fx = json_decode((string)file_get_contents($fxDir . '/ipapi_responses.json'), true);
$map = BotGroups::SEED;

$c = Classifier::classify($fx['google_bot'], $map);
eq('google bot cat', 'bot', $c['category']);
eq('google bot name', 'GoogleBot', $c['entity_key']);
eq('google bot group', 'seo', $c['bot_group']);

$c = Classifier::classify($fx['claude_bot'], $map);
eq('claude bot group', 'ai', $c['bot_group']);

$c = Classifier::classify($fx['unknown_bot'], $map);
eq('unknown bot cat', 'bot', $c['category']);
eq('unknown bot group', 'other', $c['bot_group']);
eq('unknown bot name', 'SomeNewBot', $c['entity_key']);

$c = Classifier::classify($fx['firm'], $map);
eq('firm cat', 'firm', $c['category']);
eq('firm key', 'muster-gmbh.de', $c['entity_key']);
eq('firm label', 'Muster GmbH', $c['entity_label']);

$c = Classifier::classify($fx['edu'], $map);
eq('edu cat', 'firm', $c['category']);
eq('edu key', 'uni-luebeck.de', $c['entity_key']);

$c = Classifier::classify($fx['tor'], $map);
eq('tor cat', 'suspect', $c['category']);
eq('tor reason', 'tor', $c['reason']);

eq('vpn reason', 'vpn', Classifier::classify($fx['vpn'], $map)['reason']);
eq('abuser reason', 'abuser', Classifier::classify($fx['abuser'], $map)['reason']);
eq('egress reason', 'egress', Classifier::classify($fx['egress'], $map)['reason']);

$c = Classifier::classify($fx['isp'], $map);
eq('isp cat', 'rest', $c['category']);
eq('isp type', 'isp', $c['entity_key']);
eq('mobile type', 'mobile', Classifier::classify($fx['mobile'], $map)['entity_key']);
eq('hosting business type', 'hosting', Classifier::classify($fx['hosting_business'], $map)['entity_key']);
eq('unknown rest', 'unknown', Classifier::classify($fx['unknown'], $map)['entity_key']);
eq('anycast rest', 'anycast', Classifier::classify($fx['anycast'], $map)['entity_key']);

// ---------- Importer + Aggregator + Repository ----------
$pdo = memDb();
$imp = Importer::import($pdo, 'apache.log', $apache, 'apache_combined', $salt);
eq('import ok', 5, $imp['lines_ok']);
eq('import unique', 5, $imp['unique_ips']);
eq('hits count', 5, (int)$pdo->query('SELECT COUNT(*) FROM hits')->fetchColumn());
eq('queue count', 5, (int)$pdo->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());
eq('imports count', 1, (int)$pdo->query('SELECT COUNT(*) FROM imports')->fetchColumn());

// Cache-Zeilen setzen (statt echtem API-Aufruf)
$rows = $pa['rows'];
$ins = $pdo->prepare(
    'INSERT INTO ip_cache(ip_hash, fetched_at, expires_at, company_name, company_domain, company_type,
        asn, asn_org, hostname, city, country, bot_name, bot_group, category, reason, payload)
     VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
);
$now = date('c');
$exp = date('c', time() + 30 * 86400);
$ins->execute([$rows[0]['ip_hash'], $now, $exp, 'Muster GmbH', 'muster-gmbh.de', 'business', 8560, 'IONOS SE', 'mail.muster-gmbh.de', 'Lübeck', 'DE', null, null, 'firm', null, '{}']);
$ins->execute([$rows[1]['ip_hash'], $now, $exp, 'Zweite GmbH', 'zweite.de', 'business', 8560, 'IONOS SE', null, 'Hamburg', 'DE', null, null, 'firm', null, '{}']);
$ins->execute([$rows[2]['ip_hash'], $now, $exp, null, null, null, null, null, null, null, null, 'AhrefsBot', 'seo', 'bot', 'crawler', '{}']);
$ins->execute([$rows[3]['ip_hash'], $now, $exp, null, null, null, null, null, null, null, null, null, null, 'suspect', 'tor', '{}']);
$ins->execute([$rows[4]['ip_hash'], $now, $exp, null, null, null, null, null, null, null, null, null, null, 'rest', 'isp', '{}']);

Aggregator::aggregateAll($pdo);
eq('agg sum', 5, (int)$pdo->query('SELECT SUM(hits) FROM agg_daily')->fetchColumn());
eq('agg firm', 2, (int)$pdo->query("SELECT SUM(hits) FROM agg_daily WHERE category='firm'")->fetchColumn());
eq('agg bot', 1, (int)$pdo->query("SELECT SUM(hits) FROM agg_daily WHERE category='bot'")->fetchColumn());
eq('agg suspect', 1, (int)$pdo->query("SELECT SUM(hits) FROM agg_daily WHERE category='suspect'")->fetchColumn());
eq('agg rest', 1, (int)$pdo->query("SELECT SUM(hits) FROM agg_daily WHERE category='rest'")->fetchColumn());

$snapshot = $pdo->query('SELECT day, category, entity_key, entity_label, path, hits FROM agg_daily ORDER BY day, category, entity_key, path')->fetchAll();
Aggregator::aggregateDay($pdo, '2026-12-18');
$again = $pdo->query('SELECT day, category, entity_key, entity_label, path, hits FROM agg_daily ORDER BY day, category, entity_key, path')->fetchAll();
eq('agg idempotent', $snapshot, $again);

$ov = Repository::overview($pdo, 365 * 5);
eq('overview total', 5, $ov['total_hits']);
eq('overview progress done', 5, $ov['progress']['done']);
eq('overview progress pct', 100, $ov['progress']['percent']);
eq('overview imports_count', 1, $ov['imports_count']);
$imps = Repository::imports($pdo);
eq('imports percent', 100, $imps[0]['percent']);
eq('imports total', 5, $imps[0]['hits_total']);
eq('imports pending', 0, $imps[0]['hits_pending']);
eq('overview firms entities', 2, (int)($ov['categories']['firm']['entities'] ?? 0));
$firms = Repository::firms($pdo, 365 * 5);
eq('firms rows', 2, count($firms));
$detail = Repository::firmDetail($pdo, 'muster-gmbh.de', 365 * 5);
eq('detail pages', 1, count($detail['pages']));
$bots = Repository::bots($pdo, 365 * 5);
eq('bots seo', 1, count($bots['seo']));
$noise = Repository::noise($pdo, 365 * 5);
eq('noise rows', 1, count($noise['rows']));
$pages = Repository::pages($pdo, 365 * 5);
ok('pages rows', count($pages) > 0);
$sumTotal = array_sum(array_column($pages, 'total'));
$sumClassified = array_sum(array_column($pages, 'classified'));
$sumPending = array_sum(array_column($pages, 'pending'));
eq('pages total equals hits', 5, $sumTotal);
eq('pages classified', 5, $sumClassified);
eq('pages pending', 0, $sumPending);

// ---------- Quota ----------
$q = memDb();
Quota::record($q, 5, time() + 3600);
eq('quota floor stops', false, Quota::canLookup($q));
Quota::record($q, 50, time() + 3600);
eq('quota ok', true, Quota::canLookup($q));
Quota::backoff($q, 60);
eq('backoff stops', false, Quota::canLookup($q));
$h = IpapiClient::quotaFromHeaders(['x-quota-remaining' => '999', 'x-quota-reset' => '1797638400', 'retry-after' => '30']);
eq('header remaining', 999, $h['remaining']);
eq('header reset', 1797638400, $h['reset']);
eq('header retry', 30, $h['retry_after']);

// ---------- BotUa-Vorfilter ----------
eq('ua googlebot', 'GoogleBot', BotUa::detect('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
eq('ua facebook', 'FacebookBot', BotUa::detect('facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'));
eq('ua claude', 'ClaudeBot', BotUa::detect('ClaudeBot/1.0'));
eq('ua gpt', 'GPTBot', BotUa::detect('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.4; +https://openai.com/gptbot)'));
eq('ua chrome null', null, BotUa::detect('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'));
eq('ua cubot null', null, BotUa::detect('Mozilla/5.0 (Linux; Android 10; CUBOT X30) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36'));
eq('ua generic bot', 'SomeCrawler', BotUa::detect('Mozilla/5.0 (compatible; SomeCrawler/1.0; +http://example.com/bot)'));
eq('ua sebot', 'SEBot', BotUa::detect('SEBot-WA'));

// Import mit UA-Vorfilter: Bot-IP ohne API-Abfrage, Mensch-IP in der Queue
$pdoPf = memDb();
$csvPf = "ip;ts;path;ua\n"
    . "217.160.0.5;2026-12-18 10:00:00;/;\"Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)\"\n"
    . "217.160.0.5;2026-12-18 10:01:00;/preise;\"Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)\"\n"
    . "217.160.0.6;2026-12-18 10:02:00;/;\"Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120 Safari/537.36\"\n";
$resPf = Importer::import($pdoPf, 'pf.csv', $csvPf, 'csv', $salt);
eq('pf prefiltered', 1, $resPf['prefiltered']);
eq('pf queue', 1, (int)$pdoPf->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());
$rowPf = $pdoPf->query('SELECT bot_name, bot_group, category, reason FROM ip_cache')->fetch();
eq('pf bot name', 'GoogleBot', $rowPf['bot_name']);
eq('pf bot group', 'seo', $rowPf['bot_group']);
eq('pf cat', 'bot', $rowPf['category']);
eq('pf agg bot hits', 2, (int)$pdoPf->query("SELECT SUM(hits) FROM agg_daily WHERE category='bot'")->fetchColumn());

// ---------- Seiten-Filter nach Import und Host ----------
$pdoH = memDb();
$csvH = "host;ip;ts;path;ua\n"
    . "www.a.test;217.160.0.10;2026-12-18 10:00:00;/;Browser\n"
    . "www.b.test;217.160.0.11;2026-12-18 10:01:00;/;Browser\n"
    . "www.a.test;217.160.0.10;2026-12-18 10:02:00;/preise;Browser\n";
Importer::import($pdoH, 'h1.csv', $csvH, 'csv', $salt);
$csvH2 = "host;ip;ts;path;ua\n"
    . "www.b.test;217.160.0.12;2026-12-18 10:03:00;/kontakt;Browser\n";
$resH2 = Importer::import($pdoH, 'h2.csv', $csvH2, 'csv', $salt);
$pagesH = Repository::pages($pdoH, 365 * 5);
eq('host pages rows', 4, count($pagesH));
eq('host pages total', 4, array_sum(array_column($pagesH, 'total')));
$hostsH = Repository::hosts($pdoH);
eq('hosts count', 2, count($hostsH));
$pagesA = Repository::pages($pdoH, 365 * 5, null, 'www.a.test');
eq('host filter rows', 2, count($pagesA));
eq('host filter total', 2, array_sum(array_column($pagesA, 'total')));
$pagesI2 = Repository::pages($pdoH, 365 * 5, (int)$resH2['import_id']);
eq('import filter rows', 1, count($pagesI2));
eq('import filter path', '/kontakt', $pagesI2[0]['path']);
eq('import filter host', 'www.b.test', $pagesI2[0]['host']);

// ---------- Collector ----------
$pdoC = memDb();
$r1 = Collector::record($pdoC, '217.160.0.30', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120 Safari/537.36', '/preise?x=1', 'www.kunde.de:443', $salt);
ok('collector ok', $r1['ok'] === true);
eq('collector hit source', 'collector', (string)$pdoC->query('SELECT source FROM hits')->fetchColumn());
eq('collector path', '/preise', (string)$pdoC->query('SELECT path FROM hits')->fetchColumn());
eq('collector host', 'www.kunde.de', (string)$pdoC->query('SELECT host FROM hits')->fetchColumn());
eq('collector queue', 1, (int)$pdoC->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());
eq('collector agg empty until resolved', 0, (int)$pdoC->query('SELECT COUNT(*) FROM agg_daily')->fetchColumn());
$r2 = Collector::record($pdoC, '217.160.0.31', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '/', 'www.kunde.de', $salt);
eq('collector bot', 'GoogleBot', $r2['bot']);
eq('collector cache bot', 'bot', (string)$pdoC->query("SELECT category FROM ip_cache WHERE bot_name='GoogleBot'")->fetchColumn());
eq('collector agg bot hits', 1, (int)$pdoC->query("SELECT hits FROM agg_daily WHERE category='bot'")->fetchColumn());
$r3 = Collector::record($pdoC, '10.0.0.1', 'Mozilla/5.0', '/', 'h', $salt);
ok('collector rejects private ip', $r3['ok'] === false);
// aufgeloeste Firma: naechster Treffer wird inkrementell aggregiert
$hash30 = LogParser::ipHash('217.160.0.30', $salt);
$pdoC->prepare("INSERT OR IGNORE INTO ip_cache(ip_hash, fetched_at, expires_at, company_name, company_domain, company_type, category, reason) VALUES(?,?,?,?,?,?,?,?)")
     ->execute([$hash30, date('c'), date('c', time() + 3600), 'ACME GmbH', 'acme.test', 'business', 'firm', 'company']);
$r4 = Collector::record($pdoC, '217.160.0.30', 'Mozilla/5.0 Chrome/120', '/preise', 'www.kunde.de', $salt);
eq('collector agg firm hits', 1, (int)$pdoC->query("SELECT hits FROM agg_daily WHERE category='firm'")->fetchColumn());
eq('collector firm agg key', 'acme.test', (string)$pdoC->query("SELECT entity_key FROM agg_daily WHERE category='firm'")->fetchColumn());

// ---------- Cache-Ablauf (30 Tage) ----------
$pdoX = memDb();
$hxOld = LogParser::ipHash('217.160.0.40', $salt);
$hxNew = LogParser::ipHash('217.160.0.41', $salt);
$insX = $pdoX->prepare("INSERT INTO ip_cache(ip_hash, fetched_at, expires_at, company_name, company_domain, category, reason) VALUES(?,?,?,?,?,?,?)");
$insX->execute([$hxOld, date('c'), date('c', time() - 3600), 'Alt GmbH', 'alt.test', 'firm', 'company']);
$insX->execute([$hxNew, date('c'), date('c', time() + 3600), 'Neu GmbH', 'neu.test', 'firm', 'company']);
$csvX = "host;ip;ts;path;ua\n"
    . "x.test;217.160.0.40;2026-12-18 10:00:00;/;Browser alt\n"
    . "x.test;217.160.0.41;2026-12-18 10:01:00;/;Browser neu\n";
Importer::import($pdoX, 'x.csv', $csvX, 'csv', $salt);
eq('expired cache -> requeue', 1, (int)$pdoX->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());
eq('valid cache -> not queued', '217.160.0.40', (string)$pdoX->query('SELECT ip FROM lookup_queue')->fetchColumn());
Collector::record($pdoX, '217.160.0.42', 'Mozilla/5.0 Chrome/120', '/', 'x.test', $salt);
$insX->execute([LogParser::ipHash('217.160.0.42', $salt), date('c'), date('c', time() - 60), 'Abgelaufen', 'abg.test', 'firm', 'company']);
$upd = $pdoX->prepare('UPDATE ip_cache SET expires_at = ? WHERE company_domain = ?');
$upd->execute([date('c', time() - 60), 'abg.test']);
$pdoX->exec('DELETE FROM lookup_queue');
Collector::record($pdoX, '217.160.0.42', 'Mozilla/5.0 Chrome/120', '/', 'x.test', $salt);
eq('collector expired cache -> requeue', 1, (int)$pdoX->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());

// ---------- Aggregat: inkrementell == Neuaufbau ----------
$pdoA = memDb();
$pdoA->prepare("INSERT INTO ip_cache(ip_hash, fetched_at, expires_at, company_name, company_domain, category, reason) VALUES(?,?,?,?,?,?,?)")
     ->execute([LogParser::ipHash('217.160.0.50', $salt), date('c'), date('c', time() + 3600), 'Klar GmbH', 'klar.test', 'firm', 'company']);
Collector::record($pdoA, '217.160.0.50', 'Mozilla/5.0 Chrome/120', '/a', 'y.test', $salt);
Collector::record($pdoA, '217.160.0.50', 'Mozilla/5.0 Chrome/120', '/a', 'y.test', $salt);
$sumBefore = (int)$pdoA->query('SELECT COALESCE(SUM(hits),0) FROM agg_daily')->fetchColumn();
Aggregator::aggregateDay($pdoA, date('Y-m-d'));
$sumAfter = (int)$pdoA->query('SELECT COALESCE(SUM(hits),0) FROM agg_daily')->fetchColumn();
eq('agg before', 2, $sumBefore);
eq('agg incremental equals rebuild', $sumBefore, $sumAfter);

// ---------- Live-State ----------
$ls = Repository::liveState($pdo);
ok('live state keys', isset($ls['hits'], $ls['max_hit'], $ls['cache'], $ls['queue'], $ls['imports'], $ls['agg']));
eq('live state hits', 5, $ls['hits']);
$lsJson = json_encode($ls);
ok('live state json', str_contains((string)$lsJson, '"hits":5'));

// ---------- Worker-Fehlerpfade (gestubbter Lookup) ----------
$mkWorkerDb = static function (string $salt): PDO {
    $p = Db::init(':memory:');
    Schema::migrate($p);
    BotGroups::seed($p);
    Db::set('ipapi_key', 'ro_test');
    foreach (['217.160.0.60', '217.160.0.61'] as $ip) {
        $p->prepare('INSERT INTO lookup_queue(ip_hash, ip, first_seen) VALUES(?,?,?)')
          ->execute([LogParser::ipHash($ip, $salt), $ip, date('c')]);
    }
    return $p;
};
$noop = static function (string $m): void {};
$firmEntry = ['company' => ['name' => 'Alpha GmbH', 'domain' => 'alpha.test', 'type' => 'business']];

$pdoW = $mkWorkerDb($salt);
$resW = Worker::run($pdoW, 'ro_test', static fn(string $k, array $ips): array => [
    'http' => 200,
    'headers' => ['x-quota-remaining' => '900', 'x-quota-reset' => (string)(time() + 3600)],
    'results' => ['217.160.0.60' => $firmEntry, '217.160.0.61' => ['company' => ['name' => 'Beta AG', 'domain' => 'beta.test', 'type' => 'business']]],
    'error' => null,
], $noop);
eq('worker 200 processed', 2, $resW['processed']);
eq('worker 200 queue', 0, $resW['queue']);
eq('worker 200 cache firm', 'alpha.test', (string)$pdoW->query("SELECT company_domain FROM ip_cache WHERE company_domain='alpha.test'")->fetchColumn());
eq('worker quota header', 900, (int)Db::get('quota_remaining'));

$pdoW = $mkWorkerDb($salt);
Worker::run($pdoW, 'ro_test', static fn(string $k, array $ips): array => ['http' => 403, 'headers' => [], 'results' => [], 'error' => null], $noop);
eq('worker 403 key invalid', 'invalid', (string)Db::get('key_status'));
eq('worker 403 queue bleibt', 2, (int)$pdoW->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());

$pdoW = $mkWorkerDb($salt);
Worker::run($pdoW, 'ro_test', static fn(string $k, array $ips): array => ['http' => 429, 'headers' => ['retry-after' => '120'], 'results' => [], 'error' => null], $noop);
ok('worker 429 backoff', (int)Db::get('backoff_until') > time());
eq('worker 429 queue bleibt', 2, (int)$pdoW->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());
$called = 0;
Worker::run($pdoW, 'ro_test', static function (string $k, array $ips) use (&$called): array {
    $called++;
    return ['http' => 200, 'headers' => [], 'results' => [], 'error' => null];
}, $noop);
eq('worker backoff blockiert', 0, $called);

$pdoW = $mkWorkerDb($salt);
$fail500 = static fn(string $k, array $ips): array => ['http' => 500, 'headers' => [], 'results' => [], 'error' => 'boom'];
Worker::run($pdoW, 'ro_test', $fail500, $noop);
eq('worker 500 versuch 1', 2, (int)$pdoW->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());
Worker::run($pdoW, 'ro_test', $fail500, $noop);
Worker::run($pdoW, 'ro_test', $fail500, $noop);
eq('worker 500 nach 3 versuchen raus', 0, (int)$pdoW->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn());

$pdoW = $mkWorkerDb($salt);
Db::set('quota_remaining', '5');
Db::set('quota_reset', (string)(time() + 3600));
$calls = 0;
$resW = Worker::run($pdoW, 'ro_test', static function (string $k, array $ips) use (&$calls): array {
    $calls++;
    return ['http' => 200, 'headers' => [], 'results' => [], 'error' => null];
}, $noop);
eq('worker quota floor no call', 0, $calls);
eq('worker quota floor processed', 0, $resW['processed']);

$pdoW = $mkWorkerDb($salt);
$resW = Worker::run($pdoW, 'ro_test', static fn(string $k, array $ips): array => [
    'http' => 200, 'headers' => [], 'results' => ['217.160.0.60' => $firmEntry, '217.160.0.61' => $firmEntry], 'error' => null,
], $noop, 1);
eq('worker max=1 processed', 1, $resW['processed']);
eq('worker max=1 queue', 1, $resW['queue']);

// ---------- Collector-Rate-Limit ----------
$pdoR = memDb();
for ($i = 0; $i < Collector::MAX_HITS_PER_HOUR; $i++) {
    Collector::record($pdoR, '217.160.0.70', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '/r', 'r.test', $salt);
}
$rLim = Collector::record($pdoR, '217.160.0.70', 'Mozilla/5.0 Chrome/120', '/r', 'r.test', $salt);
eq('collector rate limit reason', 'rate_limit', $rLim['reason'] ?? '');
eq('collector rate limit hits', Collector::MAX_HITS_PER_HOUR, (int)$pdoR->query('SELECT COUNT(*) FROM hits')->fetchColumn());

// Collector-Tageslimit: nach N Treffern wird abgelehnt (settings collector_daily_cap)
$pdoC = memDb();
$pdoC->exec("INSERT INTO settings(key,value) VALUES('collector_daily_cap','2') ON CONFLICT(key) DO UPDATE SET value='2'");
$c1 = Collector::record($pdoC, '93.184.216.40', 'Mozilla/5.0 Chrome/120', '/a', 'x.test', $salt);
$c2 = Collector::record($pdoC, '93.184.216.41', 'Mozilla/5.0 Chrome/120', '/a', 'x.test', $salt);
$c3 = Collector::record($pdoC, '93.184.216.42', 'Mozilla/5.0 Chrome/120', '/a', 'x.test', $salt);
eq('collector daily cap first ok', true, $c1['ok'] ?? false);
eq('collector daily cap second ok', true, $c2['ok'] ?? false);
eq('collector daily cap reason', 'daily_cap', $c3['reason'] ?? '');
eq('collector daily cap hits', 2, (int)$pdoC->query('SELECT COUNT(*) FROM hits')->fetchColumn());
$pdoC2 = memDb();
eq('collector default cap active', true, Collector::DEFAULT_DAILY_CAP > 0);
$cOk = Collector::record($pdoC2, '93.184.216.43', 'Mozilla/5.0 Chrome/120', '/a', 'x.test', $salt);
eq('collector without setting ok', true, $cOk['ok'] ?? false);

// ---------- I18n ----------
I18n::init('de');
eq('i18n de', 'Firmen', t('nav.firms'));
I18n::init('en');
eq('i18n en', 'Companies', t('nav.firms'));
eq('i18n vars', '5 lines imported.', t('imports.done', ['n' => 5]));
I18n::init('de');
$deKeys = array_keys((array)require __DIR__ . '/../lang/de.php');
$enKeys = array_keys((array)require __DIR__ . '/../lang/en.php');
eq('i18n de/en same keys', [], array_values(array_diff($deKeys, $enKeys)));
eq('i18n de/en same keys reverse', [], array_values(array_diff($enKeys, $deKeys)));
eq('i18n help keys present', true, count(array_filter($deKeys, static fn($k) => str_starts_with((string)$k, 'help.'))) >= 40);
eq('i18n nav help de', 'Hilfe', t('nav.help'));
eq('layout source link', true, str_contains((string)file_get_contents(__DIR__ . '/../templates/layout.php'), 'https://github.com/phoenixseo/b2b-besucherradar'));
eq('layout kofi link', true, str_contains((string)file_get_contents(__DIR__ . '/../templates/layout.php'), 'https://ko-fi.com/phoenixseo'));

echo "passes={$GLOBALS['passes']} fails={$GLOBALS['fails']}\n";
exit($GLOBALS['fails'] > 0 ? 1 : 0);
