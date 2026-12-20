<?php
declare(strict_types=1);

/**
 * Collector: leichter, cookieloser Erst-Party-Empfang (sendBeacon aus dem Website-Script).
 * Speichert nur Pfad + Host + UA + gehashte IP; unbekannte IPs kommen in die Lookup-Queue.
 */
final class Collector
{
    public const MAX_BODY = 2048;
    public const MAX_HITS_PER_HOUR = 120;
    public const DEFAULT_DAILY_CAP = 5000;

    /** Tageslimit aus den Einstellungen (leer/ungueltig = Standard) */
    private static function dailyCap(PDO $pdo): int
    {
        try {
            $st = $pdo->query("SELECT value FROM settings WHERE key = 'collector_daily_cap'");
            $v = $st !== false ? $st->fetchColumn() : false;
        } catch (Throwable $e) {
            $v = false;
        }
        if ($v === false || $v === null || trim((string)$v) === '') {
            return self::DEFAULT_DAILY_CAP;
        }
        $n = (int)$v;
        return $n > 0 ? $n : self::DEFAULT_DAILY_CAP;
    }

    public static function normalizePath(string $raw): string
    {
        $p = trim($raw);
        if (preg_match('~^https?://~i', $p)) {
            $u = parse_url($p);
            $p = (string)($u['path'] ?? '/');
        }
        $q = strpos($p, '?');
        if ($q !== false) {
            $p = substr($p, 0, $q);
        }
        $h = strpos($p, '#');
        if ($h !== false) {
            $p = substr($p, 0, $h);
        }
        if ($p === '' || $p[0] !== '/') {
            $p = '/' . $p;
        }
        if (strlen($p) > 300) {
            $p = substr($p, 0, 300);
        }
        return $p;
    }

    /** @return array{ok:bool, reason?:string, bot?:?string} */
    public static function record(PDO $pdo, string $ip, string $ua, string $pathRaw, string $hostRaw, string $salt): array
    {
        $canonical = LogParser::canonicalIp($ip);
        if ($canonical === null) {
            return ['ok' => false, 'reason' => 'ip'];
        }
        $hash = LogParser::ipHash($canonical, $salt);
        $path = self::normalizePath($pathRaw);
        $host = strtolower(trim($hostRaw));
        $colon = strpos($host, ':');
        if ($colon !== false) {
            $host = substr($host, 0, $colon);
        }
        if (strlen($host) > 190) {
            $host = substr($host, 0, 190);
        }
        $ua = substr($ua, 0, 500);
        $now = time();

        // Missbrauchsbremse fuer den offenen Endpoint: max. 120 Treffer je IP und Stunde
        $recent = $pdo->prepare('SELECT COUNT(*) FROM hits WHERE ip_hash = ? AND ts >= ?');
        $recent->execute([$hash, $now - 3600]);
        if ((int)$recent->fetchColumn() >= self::MAX_HITS_PER_HOUR) {
            return ['ok' => false, 'reason' => 'rate_limit'];
        }
        $day = date('Y-m-d', $now);
        // Gesamtbremse fuer den offenen Endpoint: max. N Collector-Treffer je Kalendertag (Serverzeit)
        $capSt = $pdo->prepare("SELECT COUNT(*) FROM hits WHERE source = 'collector' AND day = ?");
        $capSt->execute([$day]);
        if ((int)$capSt->fetchColumn() >= self::dailyCap($pdo)) {
            return ['ok' => false, 'reason' => 'daily_cap'];
        }
        $iso = date('c', $now);

        $botName = BotUa::detect($ua);
        $cached = false;

        $pdo->beginTransaction();
        if ($botName !== null) {
            BotGroups::seed($pdo);
            $map = BotGroups::load($pdo);
            if (!isset($map[$botName])) {
                BotGroups::registerUnknown($pdo, $botName);
                $map[$botName] = 'other';
            }
            $pdo->prepare(
                'INSERT OR IGNORE INTO ip_cache(ip_hash, fetched_at, expires_at, bot_name, bot_group, category, reason, payload)
                 VALUES(?,?,?,?,?,?,?,?)'
            )->execute([
                $hash, $iso, date('c', $now + 30 * 86400), $botName,
                BotGroups::groupFor($map, $botName), 'bot', 'crawler_ua',
                json_encode(['ua_detected' => $botName]),
            ]);
            $cached = true;
        } else {
            $st = $pdo->prepare("SELECT 1 FROM ip_cache
                                  WHERE ip_hash = ? AND (expires_at IS NULL OR datetime(expires_at) > datetime('now'))");
            $st->execute([$hash]);
            $cached = $st->fetchColumn() !== false;
            if (!$cached) {
                $pdo->prepare('INSERT OR IGNORE INTO lookup_queue(ip_hash, ip, first_seen) VALUES(?,?,?)')
                    ->execute([$hash, $canonical, $iso]);
            }
        }
        $pdo->prepare(
            "INSERT INTO hits(import_id, ts, day, ip_hash, path, status, ua, host, source) VALUES(NULL,?,?,?,?,NULL,?,?,'collector')"
        )->execute([$now, $day, $hash, $path, $ua, $host]);
        $pdo->commit();

        if ($cached) {
            Aggregator::increment($pdo, $day, $path, $hash);
        }
        return ['ok' => true, 'bot' => $botName];
    }
}
