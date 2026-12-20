<?php
declare(strict_types=1);

final class Importer
{
    /**
     * Importiert Log-Inhalt: hits + lookup_queue + imports-Metadaten.
     *
     * @return array{import_id:int, lines_total:int, lines_ok:int, lines_skipped:int, unique_ips:int}
     */
    public static function import(PDO $pdo, string $filename, string $content, string $format, string $salt): array
    {
        $parsed = LogParser::parse($content, $format, $salt);

        $unique = [];
        $uaByHash = [];
        foreach ($parsed['rows'] as $row) {
            $unique[$row['ip_hash']] = $row['ip'];
            $uaByHash[$row['ip_hash']][(string)$row['ua']] = true;
        }

        // bereits aufgeloeste Hashes nicht erneut in die Queue
        // abgelaufene Cache-Zeilen (30-Tage-Grenze) zaehlen nicht als aufgeloest -> neu in die Queue
        $cached = [];
        foreach ($pdo->query("SELECT ip_hash FROM ip_cache
                               WHERE expires_at IS NULL OR datetime(expires_at) > datetime('now')") as $r) {
            $cached[(string)$r['ip_hash']] = true;
        }

        // UA-Vorfilter: Hashes, deren saemtliche Zeilen einen bekannten Bot-UA tragen,
        // werden ohne ipapi.is-Abfrage als Bot abgelegt (Kontingent sparen).
        BotGroups::seed($pdo);
        $botMap = BotGroups::load($pdo);
        $prefilter = [];
        foreach ($uaByHash as $hash => $uas) {
            $botName = null;
            $allBots = true;
            foreach (array_keys($uas) as $ua) {
                $n = BotUa::detect((string)$ua);
                if ($n === null) {
                    $allBots = false;
                    break;
                }
                $botName = $botName ?? $n;
            }
            if ($allBots && $botName !== null) {
                $prefilter[$hash] = $botName;
            }
        }
        $prefilterCount = 0;
        $nowIso = date('c');
        $expIso = date('c', time() + 30 * 86400);

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT INTO imports(filename, format, imported_at, lines_total, lines_ok, lines_skipped, unique_ips)
                 VALUES(?,?,?,?,?,?,?)'
            );
            $st->execute([
                $filename,
                $format,
                date('c'),
                $parsed['total'],
                $parsed['ok'],
                $parsed['skipped'],
                count($unique),
            ]);
            $importId = (int)$pdo->lastInsertId();

            $insHit = $pdo->prepare(
                'INSERT INTO hits(import_id, ts, day, ip_hash, path, status, ua, host) VALUES(?,?,?,?,?,?,?,?)'
            );
            foreach ($parsed['rows'] as $row) {
                $insHit->execute([
                    $importId,
                    $row['ts'],
                    $row['day'],
                    $row['ip_hash'],
                    $row['path'],
                    $row['status'],
                    $row['ua'],
                    $row['host'] ?? '',
                ]);
            }

            $insQueue = $pdo->prepare(
                'INSERT OR IGNORE INTO lookup_queue(ip_hash, ip, first_seen) VALUES(?,?,?)'
            );
            $insCacheBot = $pdo->prepare(
                'INSERT OR IGNORE INTO ip_cache(ip_hash, fetched_at, expires_at, bot_name, bot_group, category, reason, payload)
                 VALUES(?,?,?,?,?,?,?,?)'
            );
            $now = date('c');
            foreach ($unique as $hash => $ip) {
                if (isset($cached[$hash])) {
                    continue;
                }
                if (isset($prefilter[$hash])) {
                    $bn = $prefilter[$hash];
                    if (!isset($botMap[$bn])) {
                        BotGroups::registerUnknown($pdo, $bn);
                        $botMap[$bn] = 'other';
                    }
                    $insCacheBot->execute([
                        $hash, $nowIso, $expIso, $bn, BotGroups::groupFor($botMap, $bn),
                        'bot', 'crawler_ua', json_encode(['ua_detected' => $bn]),
                    ]);
                    $prefilterCount++;
                    continue;
                }
                $insQueue->execute([$hash, $ip, $now]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        Aggregator::aggregateDays($pdo, array_values(array_unique(array_column($parsed['rows'], 'day'))));

        return [
            'import_id' => $importId,
            'lines_total' => $parsed['total'],
            'lines_ok' => $parsed['ok'],
            'lines_skipped' => $parsed['skipped'],
            'unique_ips' => count($unique),
            'prefiltered' => $prefilterCount,
        ];
    }
}
