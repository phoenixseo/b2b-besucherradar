<?php
declare(strict_types=1);

final class Aggregator
{
    /** Tagesaggregat idempotent neu rechnen; liefert Zahl der aggregierten Treffer. */
    public static function aggregateDay(PDO $pdo, string $day): int
    {
        $pdo->prepare('DELETE FROM agg_daily WHERE day = ?')->execute([$day]);

        $st = $pdo->prepare(
            'SELECT h.path, c.category, c.company_name, c.company_domain, c.bot_name, c.reason
             FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE h.day = ?'
        );
        $st->execute([$day]);

        $agg = [];
        foreach ($st as $row) {
            [$cat, $key, $label] = self::derive($row);
            $k = $cat . "\x1f" . $key . "\x1f" . $label . "\x1f" . (string)$row['path'];
            if (!isset($agg[$k])) {
                $agg[$k] = ['day' => $day, 'category' => $cat, 'key' => $key, 'label' => $label, 'path' => (string)$row['path'], 'hits' => 0];
            }
            $agg[$k]['hits']++;
        }

        $ins = $pdo->prepare(
            'INSERT INTO agg_daily(day, category, entity_key, entity_label, path, hits) VALUES(?,?,?,?,?,?)'
        );
        $n = 0;
        foreach ($agg as $a) {
            $ins->execute([$a['day'], $a['category'], $a['key'], $a['label'], $a['path'], $a['hits']]);
            $n += $a['hits'];
        }
        return $n;
    }

    /** @return array{0:string,1:string,2:string} [category, key, label] */
    private static function derive(array $row): array
    {
        $cat = (string)$row['category'];
        if ($cat === 'firm') {
            $domain = mb_strtolower(trim((string)($row['company_domain'] ?? '')));
            $name = trim((string)($row['company_name'] ?? ''));
            if ($name === '' && $domain === '') {
                return ['rest', 'unknown', 'unknown'];
            }
            $key = $domain !== '' ? $domain : 'name:' . mb_strtolower($name);
            $label = $name !== '' ? $name : $domain;
            return ['firm', $key, $label];
        }
        if ($cat === 'bot') {
            $b = (string)($row['bot_name'] ?? 'unknown');
            return ['bot', $b, $b];
        }
        $r = (string)($row['reason'] ?? 'unknown');
        return [$cat, $r, $r];
    }

    /** Einzelnen, bereits klassifizierten Treffer inkrementell ins Tagesaggregat schreiben. */
    public static function increment(PDO $pdo, string $day, string $path, string $ipHash): bool
    {
        $st = $pdo->prepare(
            'SELECT category, company_name, company_domain, bot_name, reason FROM ip_cache WHERE ip_hash = ?'
        );
        $st->execute([$ipHash]);
        $row = $st->fetch();
        if (!$row) {
            return false;
        }
        [$cat, $key, $label] = self::derive($row);
        $ins = $pdo->prepare(
            'INSERT INTO agg_daily(day, category, entity_key, entity_label, path, hits) VALUES(?,?,?,?,?,1)
             ON CONFLICT(day, category, entity_key, path) DO UPDATE SET hits = hits + 1'
        );
        $ins->execute([$day, $cat, $key, $label, $path]);
        return true;
    }

    /** @param string[] $days */
    public static function aggregateDays(PDO $pdo, array $days): void
    {
        $days = array_values(array_unique(array_filter($days)));
        foreach ($days as $day) {
            self::aggregateDay($pdo, (string)$day);
        }
    }

    public static function aggregateAll(PDO $pdo): int
    {
        $days = $pdo->query('SELECT DISTINCT day FROM hits ORDER BY day')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($days as $day) {
            self::aggregateDay($pdo, (string)$day);
        }
        return count($days);
    }
}
