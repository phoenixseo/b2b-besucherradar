<?php
declare(strict_types=1);

final class Quota
{
    public const FLOOR = 10;

    /**
     * @return array{remaining:?int, reset:?int, backoff_until:?int}
     */
    public static function state(PDO $pdo): array
    {
        $get = static function (string $k) use ($pdo): ?string {
            $st = $pdo->prepare('SELECT value FROM settings WHERE key = ?');
            $st->execute([$k]);
            $v = $st->fetchColumn();
            return $v === false || $v === '' ? null : (string)$v;
        };
        $rem = $get('quota_remaining');
        $reset = $get('quota_reset');
        $backoff = $get('backoff_until');

        $remaining = $rem !== null ? (int)$rem : null;
        $resetTs = $reset !== null ? (int)$reset : null;
        if ($resetTs !== null && $resetTs <= time()) {
            // Tagesreset vorbei -> alter Stand ist ungueltig
            $remaining = null;
        }
        return [
            'remaining' => $remaining,
            'reset' => $resetTs,
            'backoff_until' => $backoff !== null ? (int)$backoff : null,
        ];
    }

    public static function canLookup(PDO $pdo): bool
    {
        $s = self::state($pdo);
        if ($s['backoff_until'] !== null && $s['backoff_until'] > time()) {
            return false;
        }
        if ($s['remaining'] !== null && $s['remaining'] <= self::FLOOR) {
            return false;
        }
        return true;
    }

    public static function record(PDO $pdo, ?int $remaining, ?int $reset): void
    {
        $set = static function (string $k, string $v) use ($pdo): void {
            $st = $pdo->prepare('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
            $st->execute([$k, $v]);
        };
        $set('quota_checked_at', (string)time());
        if ($remaining !== null) {
            $set('quota_remaining', (string)$remaining);
        }
        if ($reset !== null) {
            $set('quota_reset', (string)$reset);
        }
    }

    public static function backoff(PDO $pdo, int $seconds): void
    {
        $st = $pdo->prepare('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
        $st->execute(['backoff_until', (string)(time() + max(1, $seconds))]);
    }
}
