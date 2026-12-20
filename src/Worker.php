<?php
declare(strict_types=1);

/**
 * Worker-Kern: arbeitet die Lookup-Queue in 100er-Batches ab.
 * HTTP-Aufruf ist als Callable injiziert, damit die Fehlerpfade (403/429/500/Quota) testbar sind.
 */
final class Worker
{
    public const QUEUE_TTL_DAYS = 14;
    public const MAX_ATTEMPTS = 3;
    public const BATCH = 100;

    private const KEEP_PAYLOAD = ['company', 'asn', 'hostname', 'location', 'abuser', 'datacenter', 'vpn', 'egress_service',
        'is_bogon', 'is_mobile', 'is_satellite', 'is_anycast', 'is_crawler', 'is_datacenter', 'is_tor',
        'is_proxy', 'is_vpn', 'is_abuser'];

    /**
     * @param callable(string, string[]):array $lookup fn($key, $ips) => ['http'=>int,'results'=>array,'headers'=>array,'error'=>?string]
     * @param callable(string):void $log
     * @return array{processed:int, queue:int}
     */
    public static function run(PDO $pdo, string $key, callable $lookup, callable $log, int $max = 0): array
    {
        // Roh-IPs in der Queue nicht unbegrenzt halten, wenn der Worker nie laeuft
        $pdo->prepare('DELETE FROM lookup_queue WHERE first_seen < ?')
            ->execute([date('c', time() - self::QUEUE_TTL_DAYS * 86400)]);

        $botGroups = BotGroups::load($pdo);
        $processed = 0;

        while (Quota::canLookup($pdo)) {
            if ($max > 0 && $processed >= $max) {
                break;
            }
            $chunk = $max > 0 ? min(self::BATCH, $max - $processed) : self::BATCH;
            $rows = $pdo->query(
                'SELECT ip_hash, ip, attempts FROM lookup_queue ORDER BY first_seen LIMIT ' . $chunk
            )->fetchAll();
            if (!$rows) {
                $log('worker: queue empty');
                break;
            }

            $ips = array_map(static fn(array $r): string => (string)$r['ip'], $rows);
            $res = $lookup($key, $ips);
            $q = IpapiClient::quotaFromHeaders($res['headers'] ?? []);
            Quota::record($pdo, $q['remaining'], $q['reset']);

            if (($res['http'] ?? 0) === 403) {
                Db::set('key_status', 'invalid');
                $log('worker: key rejected (403)');
                break;
            }
            if (($res['http'] ?? 0) === 429) {
                Quota::backoff($pdo, $q['retry_after'] ?? 300);
                $log('worker: quota exceeded (429), backoff ' . ($q['retry_after'] ?? 300) . 's');
                break;
            }
            if (($res['http'] ?? 0) !== 200 || ($res['error'] ?? null) !== null) {
                $log('worker: request failed http=' . (int)($res['http'] ?? 0) . ' err=' . (string)($res['error'] ?? ''));
                $fail = $pdo->prepare('UPDATE lookup_queue SET attempts = attempts + 1, last_error = ? WHERE ip_hash = ?');
                $drop = $pdo->prepare('DELETE FROM lookup_queue WHERE ip_hash = ?');
                foreach ($rows as $r) {
                    if ((int)$r['attempts'] + 1 >= self::MAX_ATTEMPTS) {
                        $drop->execute([(string)$r['ip_hash']]);
                    } else {
                        $fail->execute(['http ' . (int)($res['http'] ?? 0), (string)$r['ip_hash']]);
                    }
                }
                break;
            }

            $delQueue = $pdo->prepare('DELETE FROM lookup_queue WHERE ip_hash = ?');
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
            $touchDays = $pdo->prepare('SELECT DISTINCT day FROM hits WHERE ip_hash = ?');
            $failOrQueue = $pdo->prepare('UPDATE lookup_queue SET attempts = attempts + 1, last_error = ? WHERE ip_hash = ?');
            $affectedDays = [];

            foreach ($rows as $r) {
                $hash = (string)$r['ip_hash'];
                $ip = (string)$r['ip'];
                $entry = $res['results'][$ip] ?? null;

                if (!is_array($entry) || isset($entry['error'])) {
                    $err = is_array($entry) && isset($entry['error']) ? (string)$entry['error'] : 'no result';
                    if ((int)$r['attempts'] + 1 >= self::MAX_ATTEMPTS) {
                        $delQueue->execute([$hash]);
                    } else {
                        $failOrQueue->execute([$err, $hash]);
                    }
                    continue;
                }

                $c = Classifier::classify($entry, $botGroups);
                if ($c['category'] === 'bot' && $c['bot_name'] !== null && ($botGroups[$c['bot_name']] ?? null) === null) {
                    BotGroups::registerUnknown($pdo, $c['bot_name']);
                    $botGroups = BotGroups::load($pdo);
                }

                $payload = [];
                foreach (self::KEEP_PAYLOAD as $k) {
                    if (array_key_exists($k, $entry)) {
                        $payload[$k] = $entry[$k];
                    }
                }

                $fetched = date('c');
                $upCache->execute([
                    $hash,
                    $fetched,
                    date('c', time() + 30 * 86400),
                    isset($entry['company']['name']) ? (string)$entry['company']['name'] : null,
                    isset($entry['company']['domain']) ? (string)$entry['company']['domain'] : null,
                    isset($entry['company']['type']) ? (string)$entry['company']['type'] : null,
                    isset($entry['asn']['asn']) ? (int)$entry['asn']['asn'] : null,
                    isset($entry['asn']['org']) ? (string)$entry['asn']['org'] : null,
                    isset($entry['hostname']) ? (string)$entry['hostname'] : null,
                    isset($entry['location']['city']) ? (string)$entry['location']['city'] : null,
                    isset($entry['location']['country_code']) ? (string)$entry['location']['country_code'] : null,
                    $c['bot_name'],
                    $c['bot_group'],
                    $c['category'],
                    $c['reason'],
                    json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ]);
                $delQueue->execute([$hash]);

                $touchDays->execute([$hash]);
                foreach ($touchDays->fetchAll(PDO::FETCH_COLUMN) as $day) {
                    $affectedDays[(string)$day] = true;
                }
                $processed++;
            }

            Aggregator::aggregateDays($pdo, array_keys($affectedDays));
            $log('worker: batch=' . count($rows) . ' processed=' . $processed . ' remaining=' . (string)($q['remaining'] ?? '?'));
            if (count($rows) < $chunk) {
                break;
            }
        }

        return ['processed' => $processed, 'queue' => (int)$pdo->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn()];
    }
}
