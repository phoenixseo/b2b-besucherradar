<?php
declare(strict_types=1);

/**
 * Erkennt eindeutige Bot-User-Agents, damit bekannte Bots ohne ipapi.is-Abfrage
 * klassifiziert werden koennen (Kontingent sparen). Unbekanntes -> null -> API.
 */
final class BotUa
{
    private const KNOWN = [
        'googlebot' => 'GoogleBot',
        'google-inspectiontool' => 'GoogleBot',
        'mediapartners-google' => 'GoogleBot',
        'adsbot-google' => 'AdsBot-Google',
        'bingbot' => 'BingBot',
        'bingpreview' => 'BingBot',
        'ahrefsbot' => 'AhrefsBot',
        'semrushbot' => 'SemrushBot',
        'yandexbot' => 'YandexBot',
        'baiduspider' => 'BaiduSpider',
        'duckduckbot' => 'DuckDuckGoBot',
        'applebot' => 'AppleBot',
        'claudebot' => 'ClaudeBot',
        'chatgpt-user' => 'ChatGPTUser',
        'chatgptuser' => 'ChatGPTUser',
        'gptbot' => 'GPTBot',
        'oai-searchbot' => 'OAI-SearchBot',
        'perplexitybot' => 'PerplexityBot',
        'ccbot' => 'CCBot',
        'bytespider' => 'ByteSpider',
        'facebookexternalhit' => 'FacebookBot',
        'facebookbot' => 'FacebookBot',
        'amazonbot' => 'AmazonBot',
        'uptimerobot' => 'UptimeRobot',
        'managewp' => 'ManageWP',
        'petalbot' => 'PetalBot',
        'serankingbacklinksbot' => 'SERankingBacklinksBot',
        'sebot-wa' => 'SEBot',
        'coreautobot' => 'CoreAutoBot',
        'qwantbot' => 'QwantBot',
        'numbercrawler' => 'NumberCrawler',
        'orcadubot' => 'OrcaduBot',
        'indudexbot' => 'IndudexBot',
        'barkrowler' => 'Barkrowler',
        'seojuice-searchbot' => 'SEOJuice-SearchBot',
        'shapbot' => 'ShapBot',
        'nvbot' => 'NVBot',
        'seznambot' => 'SeznamBot',
        'exasearchbot' => 'ExaSearchBot',
        'wpbot' => 'wpbot',
        'stepstonecrawlbot' => 'stepstoneCrawlBot',
        'bravebot' => 'BraveBot',
        'mj12bot' => 'MJ12bot',
        'fyndbot' => 'fyndbot',
        'hubspot crawler' => 'HubSpot Crawler',
        'designjobcrawler' => 'DesignJobCrawler',
        'jobid-crawler' => 'jobid-crawler',
        'recng-karrierebot' => 'RecNG-Karrierebot',
        'das-deutsche.net crawler' => 'das-deutsche.net crawler',
    ];

    public static function detect(string $ua): ?string
    {
        $raw = trim($ua);
        if ($raw === '') {
            return null;
        }
        $l = strtolower($raw);
        foreach (self::KNOWN as $needle => $name) {
            if (str_contains($l, $needle)) {
                return $name;
            }
        }
        // "(compatible; Token/Version; ...)" -> Token pruefen
        if (preg_match('~compatible[;,]?\s*([a-z0-9_.-]{2,40})~i', $raw, $m)) {
            $tok = (string)preg_replace('~/.*$~', '', $m[1]);
            if (preg_match('~(bot|crawler|spider|crawl|krawler)~i', $tok)) {
                return ucfirst($tok);
            }
        }
        // UA beginnt mit einem Bot-Token (kein Mozilla-Browser-String)
        if (!str_starts_with($l, 'mozilla')) {
            $first = preg_split('~[\s;]~', $raw)[0] ?? '';
            $tok = (string)preg_replace('~/.*$~', '', $first);
            if ($tok !== '' && preg_match('~(bot|crawler|spider|crawl|krawler)~i', $tok)) {
                return $tok;
            }
        }
        return null;
    }
}
