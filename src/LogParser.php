<?php
declare(strict_types=1);

final class LogParser
{
    public const FORMATS = ['apache_combined', 'csv'];

    public static function detectFormat(string $sample): string
    {
        $first = self::firstNonEmptyLine($sample);
        if (preg_match('~^\S+ \S+ \S+ \[[^\]]+\] "~', $first)) {
            return 'apache_combined';
        }
        return 'csv';
    }

    /** Kanonische IP (IPv4/IPv6 normalisiert) oder null fuer privat/reserviert/kaputt. */
    public static function canonicalIp(string $ip): ?string
    {
        $ip = trim($ip);
        if ($ip === '') {
            return null;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }
        $bin = @inet_pton($ip);
        return $bin === false ? null : inet_ntop($bin);
    }

    public static function ipHash(string $canonicalIp, string $salt): string
    {
        return hash_hmac('sha256', $canonicalIp, $salt);
    }

    /**
     * @return array{rows: array<int, array{ts:int, day:string, ip:string, ip_hash:string, path:string, status:?int, ua:string}>, total:int, ok:int, skipped:int}
     */
    public static function parse(string $content, string $format, string $salt): array
    {
        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $rows = [];
        $total = 0;
        $skipped = 0;

        $index = null;
        $delim = ';';
        $startAt = 0;

        if ($format === 'csv') {
            [$index, $delim, $startAt] = self::csvLayout($lines);
        }

        foreach ($lines as $i => $line) {
            if ($i < $startAt) {
                continue;
            }
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }
            $total++;
            $rec = $format === 'csv'
                ? self::parseCsvLine($line, $delim, $index)
                : self::parseCombinedLine($line);
            if ($rec === null) {
                $skipped++;
                continue;
            }
            $canonical = self::canonicalIp($rec['ip']);
            if ($canonical === null) {
                $skipped++;
                continue;
            }
            $rows[] = [
                'ts' => $rec['ts'],
                'day' => date('Y-m-d', $rec['ts']),
                'ip' => $canonical,
                'ip_hash' => self::ipHash($canonical, $salt),
                'path' => $rec['path'],
                'status' => $rec['status'],
                'ua' => $rec['ua'],
                'host' => $rec['host'] ?? '',
            ];
        }

        return ['rows' => $rows, 'total' => $total, 'ok' => count($rows), 'skipped' => $skipped];
    }

    private static function firstNonEmptyLine(string $sample): string
    {
        foreach (preg_split('/\r\n|\n|\r/', $sample) ?: [] as $line) {
            $line = trim((string)$line);
            if ($line !== '') {
                return $line;
            }
        }
        return '';
    }

    /** @return array{0: array<string,int>, 1: string, 2: int} */
    private static function csvLayout(array $lines): array
    {
        $first = '';
        $firstIdx = 0;
        foreach ($lines as $i => $line) {
            if (trim((string)$line) !== '') {
                $first = (string)$line;
                $firstIdx = $i;
                break;
            }
        }
        $delim = ';';
        $best = 0;
        foreach ([';', ',', "\t"] as $d) {
            $n = substr_count($first, $d);
            if ($n > $best) {
                $best = $n;
                $delim = $d;
            }
        }

        $header = array_map(static fn($c) => strtolower(trim((string)$c)), str_getcsv($first, $delim, '"', '\\'));
        $aliases = [
            'ip' => ['ip', 'ip-address', 'ip_address', 'ipaddress', 'remote_addr', 'client_ip'],
            'ts' => ['ts', 'time', 'timestamp', 'zeit', 'datum', 'date', 'datetime'],
            'path' => ['path', 'uri', 'url', 'pfad', 'request', 'request_uri'],
            'ua' => ['ua', 'user-agent', 'user_agent', 'agent', 'useragent'],
            'status' => ['status', 'status_code', 'statuscode'],
            'host' => ['host', 'hostname', 'vhost', 'domain', 'site'],
        ];
        $index = [];
        foreach ($aliases as $field => $names) {
            foreach ($header as $col => $cell) {
                if (in_array($cell, $names, true)) {
                    $index[$field] = $col;
                    break;
                }
            }
        }
        if (isset($index['ip'], $index['ts'])) {
            // Kopfzeile erkannt: erste Zeile ueberspringen (Spaltenreihenfolge beliebig)
            return [$index, $delim, $firstIdx + 1];
        }
        // Kein Kopf: Positionen ip,ts,path,ua[,status]
        return [['ip' => 0, 'ts' => 1, 'path' => 2, 'ua' => 3], $delim, $firstIdx];
    }

    /** @param array<string,int> $index */
    private static function parseCsvLine(string $line, string $delim, array $index): ?array
    {
        $c = str_getcsv($line, $delim, '"', '\\');
        $get = static fn(string $f): string => isset($index[$f], $c[$index[$f]]) ? trim((string)$c[$index[$f]]) : '';

        $ip = $get('ip');
        $tsRaw = $get('ts');
        if ($ip === '' || $tsRaw === '') {
            return null;
        }
        $ts = self::parseTs($tsRaw);
        if ($ts === null) {
            return null;
        }
        $path = self::normalizePath(self::pathFromRequest($get('path')));
        $ua = str_replace('+', ' ', $get('ua'));
        $status = $get('status') !== '' && ctype_digit($get('status')) ? (int)$get('status') : null;
        $host = strtolower($get('host'));
        return ['ip' => $ip, 'ts' => $ts, 'path' => $path, 'status' => $status, 'ua' => $ua, 'host' => $host];
    }

    private static function parseCombinedLine(string $line): ?array
    {
        $re = '~^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)(?: [^"]*)?" (\d{3}) \S+(?: "[^"]*" "([^"]*)")?~';
        if (!preg_match($re, $line, $m)) {
            return null;
        }
        $dt = DateTime::createFromFormat('d/M/Y:H:i:s O', $m[2]);
        if ($dt === false) {
            return null;
        }
        $path = self::normalizePath($m[4]);
        return [
            'ip' => $m[1],
            'ts' => $dt->getTimestamp(),
            'path' => $path,
            'status' => (int)$m[5],
            'ua' => isset($m[6]) ? $m[6] : '',
            'host' => '',
        ];
    }

    /** Aus "GET /pfad HTTP/1.1" den Pfad holen; unveraendert lassen, wenn kein Request-String. */
    private static function pathFromRequest(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || $raw === '-') {
            return '/';
        }
        if (preg_match('~^[A-Z]+\s+(\S+)(?:\s+\S+)?$~', $raw, $m)) {
            return $m[1];
        }
        return $raw;
    }

    private static function parseTs(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (ctype_digit($raw)) {
            return (int)$raw;
        }
        try {
            $dt = new DateTime($raw);
            return $dt->getTimestamp();
        } catch (Throwable $e) {
            return null;
        }
    }

    private static function normalizePath(string $path): string
    {
        $path = trim($path);
        if (preg_match('~^https?://~i', $path)) {
            $p = parse_url($path, PHP_URL_PATH);
            $path = is_string($p) ? $p : '/';
        }
        $q = strpos($path, '?');
        if ($q !== false) {
            $path = substr($path, 0, $q);
        }
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        if (strlen($path) > 300) {
            $path = substr($path, 0, 300);
        }
        return $path;
    }
}
