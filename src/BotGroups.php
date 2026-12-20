<?php
declare(strict_types=1);

final class BotGroups
{
    /** Startliste (Namen aus dem ipapi.is-Feld is_crawler, Doku nennt sie als häufig). */
    public const SEED = [
        'ClaudeBot' => 'ai',
        'ChatGPTUser' => 'ai',
        'ByteSpider' => 'ai',
        'GPTBot' => 'ai',
        'OAI-SearchBot' => 'ai',
        'PerplexityBot' => 'ai',
        'CCBot' => 'ai',
        'ExaSearchBot' => 'ai',
        'GoogleBot' => 'seo',
        'BingBot' => 'seo',
        'DuckDuckGoBot' => 'seo',
        'YandexBot' => 'seo',
        'BaiduSpider' => 'seo',
        'AhrefsBot' => 'seo',
        'AppleBot' => 'seo',
        'SemrushBot' => 'seo',
        'PetalBot' => 'seo',
        'SeznamBot' => 'seo',
        'QwantBot' => 'seo',
        'BraveBot' => 'seo',
        'MJ12Bot' => 'seo',
        'Barkrowler' => 'seo',
        'SERankingBacklinksBot' => 'seo',
        'SEBot' => 'seo',
        'SEOJuice-SearchBot' => 'seo',
        'FacebookBot' => 'other',
        'AmazonBot' => 'other',
        'UptimeRobot' => 'other',
        'StripeWebhook' => 'other',
        'ManageWP' => 'other',
        'AdsBot-Google' => 'other',
        'NumberCrawler' => 'other',
        'HubSpot Crawler' => 'other',
        'CoreAutoBot' => 'other',
        'OrcaduBot' => 'other',
        'IndudexBot' => 'other',
        'ShapBot' => 'other',
        'NVBot' => 'other',
        'wpbot' => 'other',
        'stepstoneCrawlBot' => 'other',
        'fyndbot' => 'other',
        'DesignJobCrawler' => 'other',
        'jobid-crawler' => 'other',
        'RecNG-Karrierebot' => 'other',
        'das-deutsche.net crawler' => 'other',
    ];

    public static function seed(PDO $pdo): void
    {
        $st = $pdo->prepare('INSERT OR IGNORE INTO bot_groups(name, grp) VALUES(?, ?)');
        foreach (self::SEED as $name => $grp) {
            $st->execute([$name, $grp]);
        }
    }

    /** @return array<string,string> name => grp */
    public static function load(PDO $pdo): array
    {
        $out = [];
        foreach ($pdo->query('SELECT name, grp FROM bot_groups') as $row) {
            $out[(string)$row['name']] = (string)$row['grp'];
        }
        return $out;
    }

    /** @param array<string,string> $map */
    public static function groupFor(array $map, string $name): string
    {
        if (isset($map[$name])) {
            return $map[$name];
        }
        foreach ($map as $k => $v) {
            if (strcasecmp((string)$k, $name) === 0) {
                return (string)$v;
            }
        }
        return 'other';
    }

    /** Unbekannten Botnamen als 'other' aufnehmen, damit er in der Liste pflegbar ist. */
    public static function registerUnknown(PDO $pdo, string $name): void
    {
        $st = $pdo->prepare('INSERT OR IGNORE INTO bot_groups(name, grp) VALUES(?, ?)');
        $st->execute([$name, 'other']);
    }
}
