<?php
declare(strict_types=1);

final class Schema
{
    public const VERSION = 2;

    public static function migrate(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS imports (
            id INTEGER PRIMARY KEY AUTOINCREMENT, filename TEXT, format TEXT, imported_at TEXT,
            lines_total INTEGER, lines_ok INTEGER, lines_skipped INTEGER, unique_ips INTEGER
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS hits (
            id INTEGER PRIMARY KEY AUTOINCREMENT, import_id INTEGER, ts INTEGER, day TEXT,
            ip_hash TEXT, path TEXT, status INTEGER, ua TEXT, host TEXT, source TEXT DEFAULT 'import'
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS hits_day ON hits(day)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS hits_hash ON hits(ip_hash)");
        // Migration: aeltere Datenbanken ohne host-Spalte nachziehen
        $cols = array_column($pdo->query('PRAGMA table_info(hits)')->fetchAll(), 'name');
        if (!in_array('host', $cols, true)) {
            $pdo->exec('ALTER TABLE hits ADD COLUMN host TEXT');
        }
        if (!in_array('source', $cols, true)) {
            $pdo->exec("ALTER TABLE hits ADD COLUMN source TEXT DEFAULT 'import'");
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS hits_host ON hits(host)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS hits_import ON hits(import_id)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS lookup_queue (
            ip_hash TEXT PRIMARY KEY, ip TEXT NOT NULL, first_seen TEXT,
            attempts INTEGER DEFAULT 0, last_error TEXT
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ip_cache (
            ip_hash TEXT PRIMARY KEY, fetched_at TEXT, expires_at TEXT,
            company_name TEXT, company_domain TEXT, company_type TEXT,
            asn INTEGER, asn_org TEXT, hostname TEXT,
            city TEXT, country TEXT,
            bot_name TEXT, bot_group TEXT,
            category TEXT, reason TEXT, payload TEXT
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS bot_groups (name TEXT PRIMARY KEY, grp TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS agg_daily (
            day TEXT, category TEXT, entity_key TEXT, entity_label TEXT, path TEXT,
            hits INTEGER, PRIMARY KEY(day, category, entity_key, path)
        )");

        $st = $pdo->prepare("INSERT INTO settings(key, value) VALUES('schema_version', ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value");
        $st->execute([(string)self::VERSION]);
    }
}
