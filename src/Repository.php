<?php
declare(strict_types=1);

final class Repository
{
    public static function fromDay(int $days): string
    {
        $days = max(1, $days);
        return date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    }

    public static function overview(PDO $pdo, int $days): array
    {
        $from = self::fromDay($days);

        $byCat = [];
        $st = $pdo->prepare(
            "SELECT category, SUM(hits) AS hits, COUNT(DISTINCT entity_key) AS entities
             FROM agg_daily WHERE day >= ? GROUP BY category"
        );
        $st->execute([$from]);
        foreach ($st as $r) {
            $byCat[(string)$r['category']] = ['hits' => (int)$r['hits'], 'entities' => (int)$r['entities']];
        }

        $st = $pdo->prepare('SELECT COUNT(*) FROM hits WHERE day >= ?');
        $st->execute([$from]);
        $totalHits = (int)$st->fetchColumn();

        $st = $pdo->prepare(
            "SELECT entity_key, entity_label, SUM(hits) AS hits FROM agg_daily
             WHERE category = 'firm' AND day >= ? GROUP BY entity_key, entity_label
             ORDER BY hits DESC LIMIT 5"
        );
        $st->execute([$from]);
        $topFirms = $st->fetchAll();

        $st = $pdo->prepare(
            "SELECT entity_key, SUM(hits) AS hits FROM agg_daily
             WHERE category = 'bot' AND day >= ? GROUP BY entity_key ORDER BY hits DESC"
        );
        $st->execute([$from]);
        $groups = ['ai' => 0, 'seo' => 0, 'other' => 0];
        $map = BotGroups::load($pdo);
        foreach ($st as $r) {
            $g = BotGroups::groupFor($map, (string)$r['entity_key']);
            $groups[$g] = ($groups[$g] ?? 0) + (int)$r['hits'];
        }

        $queue = (int)$pdo->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn();
        $imports = self::imports($pdo);
        $lastImport = $imports[0] ?? null;
        $importsCount = (int)$pdo->query('SELECT COUNT(*) FROM imports')->fetchColumn();

        $st = $pdo->query(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN c.ip_hash IS NOT NULL THEN 1 ELSE 0 END) AS done
             FROM hits h LEFT JOIN ip_cache c ON c.ip_hash = h.ip_hash'
        );
        $pr = $st->fetch();
        $pTotal = (int)($pr['total'] ?? 0);
        $pDone = (int)($pr['done'] ?? 0);

        return [
            'from' => $from,
            'total_hits' => $totalHits,
            'categories' => $byCat,
            'top_firms' => $topFirms,
            'bot_groups' => $groups,
            'queue' => $queue,
            'imports_count' => $importsCount,
            'progress' => [
                'total' => $pTotal,
                'done' => $pDone,
                'percent' => $pTotal > 0 ? (int)round($pDone * 100 / $pTotal) : 0,
            ],
            'last_import' => $lastImport,
        ];
    }

    public static function firms(PDO $pdo, int $days): array
    {
        $from = self::fromDay($days);
        $st = $pdo->prepare(
            "SELECT entity_key, entity_label, SUM(hits) AS hits, COUNT(DISTINCT path) AS pages,
                    MAX(day) AS last_day
             FROM agg_daily WHERE category = 'firm' AND day >= ?
             GROUP BY entity_key, entity_label ORDER BY hits DESC"
        );
        $st->execute([$from]);
        $rows = $st->fetchAll();

        // Hauptort je Firma (aus hits + cache)
        $citySt = $pdo->prepare(
            "SELECT lower(coalesce(c.company_domain, 'name:' || lower(c.company_name))) AS k,
                    c.city, c.country, COUNT(*) AS n
             FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE c.category = 'firm' AND h.day >= ?
             GROUP BY k, c.city, c.country ORDER BY n DESC"
        );
        $citySt->execute([$from]);
        $city = [];
        foreach ($citySt as $r) {
            $k = (string)$r['k'];
            if (!isset($city[$k])) {
                $city[$k] = trim(((string)$r['city']) . ', ' . (string)$r['country'], ', ');
            }
        }
        foreach ($rows as &$row) {
            $row['city'] = $city[(string)$row['entity_key']] ?? '';
        }
        return $rows;
    }

    public static function firmDetail(PDO $pdo, string $key, int $days): array
    {
        $from = self::fromDay($days);

        $st = $pdo->prepare(
            "SELECT path, SUM(hits) AS hits FROM agg_daily
             WHERE category = 'firm' AND entity_key = ? AND day >= ?
             GROUP BY path ORDER BY hits DESC LIMIT 50"
        );
        $st->execute([$key, $from]);
        $pages = $st->fetchAll();

        $st = $pdo->prepare(
            "SELECT day, SUM(hits) AS hits FROM agg_daily
             WHERE category = 'firm' AND entity_key = ? AND day >= ?
             GROUP BY day ORDER BY day"
        );
        $st->execute([$key, $from]);
        $byDay = $st->fetchAll();

        if (str_starts_with($key, 'name:')) {
            $cond = "lower(c.company_name) = ?";
            $val = substr($key, 5);
        } else {
            $cond = "lower(c.company_domain) = ?";
            $val = $key;
        }

        $st = $pdo->prepare(
            "SELECT c.city, c.country, COUNT(*) AS hits
             FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE c.category = 'firm' AND h.day >= ? AND $cond
             GROUP BY c.city, c.country ORDER BY hits DESC LIMIT 10"
        );
        $st->execute([$from, $val]);
        $cities = $st->fetchAll();

        $st = $pdo->prepare(
            "SELECT c.asn, c.asn_org, c.hostname, COUNT(*) AS hits
             FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE c.category = 'firm' AND h.day >= ? AND $cond
             GROUP BY c.asn, c.asn_org, c.hostname ORDER BY hits DESC LIMIT 10"
        );
        $st->execute([$from, $val]);
        $networks = $st->fetchAll();

        return ['pages' => $pages, 'days' => $byDay, 'cities' => $cities, 'networks' => $networks];
    }

    public static function bots(PDO $pdo, int $days): array
    {
        $from = self::fromDay($days);
        $st = $pdo->prepare(
            "SELECT entity_key, SUM(hits) AS hits, MAX(day) AS last_day
             FROM agg_daily WHERE category = 'bot' AND day >= ?
             GROUP BY entity_key ORDER BY hits DESC"
        );
        $st->execute([$from]);
        $map = BotGroups::load($pdo);
        $out = ['ai' => [], 'seo' => [], 'other' => []];
        foreach ($st as $r) {
            $g = BotGroups::groupFor($map, (string)$r['entity_key']);
            $r['group'] = $g;
            $out[$g][] = $r;
        }
        return $out;
    }

    public static function suspects(PDO $pdo, int $days): array
    {
        $from = self::fromDay($days);
        $st = $pdo->prepare(
            "SELECT entity_key, SUM(hits) AS hits, MAX(day) AS last_day
             FROM agg_daily WHERE category = 'suspect' AND day >= ?
             GROUP BY entity_key ORDER BY hits DESC"
        );
        $st->execute([$from]);
        $rows = $st->fetchAll();

        $st = $pdo->prepare(
            "SELECT c.asn_org, COUNT(*) AS hits
             FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE c.category = 'suspect' AND h.day >= ?
             GROUP BY c.asn_org ORDER BY hits DESC LIMIT 10"
        );
        $st->execute([$from]);
        return ['rows' => $rows, 'orgs' => $st->fetchAll()];
    }

    public static function noise(PDO $pdo, int $days): array
    {
        $from = self::fromDay($days);
        $st = $pdo->prepare(
            "SELECT entity_key, SUM(hits) AS hits FROM agg_daily
             WHERE category = 'rest' AND day >= ? GROUP BY entity_key ORDER BY hits DESC"
        );
        $st->execute([$from]);
        $rows = $st->fetchAll();
        $st = $pdo->prepare('SELECT COUNT(*) FROM hits WHERE day >= ?');
        $st->execute([$from]);
        $total = max(1, (int)$st->fetchColumn());
        foreach ($rows as &$r) {
            $r['share'] = round(100.0 * (int)$r['hits'] / $total, 1);
        }
        return ['rows' => $rows, 'total' => $total];
    }

    public static function pages(PDO $pdo, int $days, ?int $importId = null, string $host = ''): array
    {
        $from = self::fromDay($days);
        $where = 'h.day >= ?';
        $args = [$from];
        if ($importId !== null && $importId > 0) {
            $where .= ' AND h.import_id = ?';
            $args[] = $importId;
        }
        if ($host !== '') {
            $where .= ' AND h.host = ?';
            $args[] = $host;
        }
        $st = $pdo->prepare(
            "SELECT h.host, h.path,
                    COUNT(*) AS total,
                    SUM(CASE WHEN c.category = 'firm' THEN 1 ELSE 0 END) AS firm,
                    SUM(CASE WHEN c.category = 'bot' THEN 1 ELSE 0 END) AS bot,
                    SUM(CASE WHEN c.category = 'suspect' THEN 1 ELSE 0 END) AS suspect,
                    SUM(CASE WHEN c.category = 'rest' THEN 1 ELSE 0 END) AS rest,
                    SUM(CASE WHEN c.ip_hash IS NOT NULL THEN 1 ELSE 0 END) AS classified
             FROM hits h LEFT JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE $where
             GROUP BY h.host, h.path
             ORDER BY total DESC LIMIT 50"
        );
        $st->execute($args);
        $rows = [];
        foreach ($st as $r) {
            $total = (int)$r['total'];
            $classified = (int)$r['classified'];
            $rows[] = [
                'host' => (string)($r['host'] ?? ''),
                'path' => (string)$r['path'],
                'total' => $total,
                'firm' => (int)$r['firm'],
                'bot' => (int)$r['bot'],
                'suspect' => (int)$r['suspect'],
                'rest' => (int)$r['rest'],
                'classified' => $classified,
                'pending' => max(0, $total - $classified),
            ];
        }
        return $rows;
    }

    /** Kompakter Datenstand fuer das Live-Polling im Dashboard. */
    public static function liveState(PDO $pdo): array
    {
        $row = $pdo->query('SELECT COUNT(*) AS hits, COALESCE(MAX(id), 0) AS max_hit FROM hits')->fetch();
        return [
            'hits' => (int)$row['hits'],
            'max_hit' => (int)$row['max_hit'],
            'cache' => (int)$pdo->query('SELECT COUNT(*) FROM ip_cache')->fetchColumn(),
            'queue' => (int)$pdo->query('SELECT COUNT(*) FROM lookup_queue')->fetchColumn(),
            'imports' => (int)$pdo->query('SELECT COUNT(*) FROM imports')->fetchColumn(),
            'agg' => (int)$pdo->query('SELECT COALESCE(SUM(hits), 0) FROM agg_daily')->fetchColumn(),
        ];
    }

    /** @return array<int, array{host:string, hits:int}> */
    public static function hosts(PDO $pdo): array
    {
        $rows = $pdo->query(
            "SELECT host, COUNT(*) AS hits FROM hits
             WHERE host IS NOT NULL AND host <> '' GROUP BY host ORDER BY hits DESC"
        )->fetchAll();
        return array_map(static fn($r) => ['host' => (string)$r['host'], 'hits' => (int)$r['hits']], $rows);
    }

    public static function locations(PDO $pdo, int $days): array
    {
        $from = self::fromDay($days);
        $st = $pdo->prepare(
            "SELECT c.city, c.country, COUNT(*) AS hits
             FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
             WHERE c.category = 'firm' AND h.day >= ?
             GROUP BY c.city, c.country ORDER BY hits DESC LIMIT 15"
        );
        $st->execute([$from]);
        return $st->fetchAll();
    }

    public static function imports(PDO $pdo): array
    {
        $rows = $pdo->query(
            'SELECT i.*,
                    (SELECT COUNT(*) FROM hits h WHERE h.import_id = i.id) AS hits_total,
                    (SELECT COUNT(*) FROM hits h JOIN ip_cache c ON c.ip_hash = h.ip_hash
                     WHERE h.import_id = i.id) AS hits_done
             FROM imports i ORDER BY i.id DESC LIMIT 50'
        )->fetchAll();
        foreach ($rows as &$r) {
            $total = (int)$r['hits_total'];
            $done = (int)$r['hits_done'];
            $r['hits_total'] = $total;
            $r['hits_done'] = $done;
            $r['hits_pending'] = max(0, $total - $done);
            $r['percent'] = $total > 0 ? (int)round($done * 100 / $total) : 0;
        }
        return $rows;
    }
}
