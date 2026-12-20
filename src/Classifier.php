<?php
declare(strict_types=1);

final class Classifier
{
    public const FIRM_TYPES = ['business', 'education', 'government', 'banking'];

    /**
     * Ordnet eine ipapi.is-Antwort genau einer Kategorie zu.
     * Reihenfolge: Bot -> Auffällig -> Firma -> Rauschen.
     *
     * @param array<string,mixed> $r
     * @param array<string,string> $botGroups name => grp
     * @return array{category:string, entity_key:string, entity_label:string, bot_name:?string, bot_group:?string, reason:?string}
     */
    public static function classify(array $r, array $botGroups = []): array
    {
        // 1. Bot
        $crawler = $r['is_crawler'] ?? false;
        if (is_string($crawler) && $crawler !== '' && $crawler !== 'false') {
            $grp = BotGroups::groupFor($botGroups, $crawler);
            return [
                'category' => 'bot',
                'entity_key' => $crawler,
                'entity_label' => $crawler,
                'bot_name' => $crawler,
                'bot_group' => $grp,
                'reason' => 'crawler',
            ];
        }

        // 2. Auffällig
        $suspect = null;
        if (!empty($r['is_tor'])) {
            $suspect = 'tor';
        } elseif (!empty($r['is_proxy'])) {
            $suspect = 'proxy';
        } elseif (!empty($r['is_vpn'])) {
            $suspect = 'vpn';
        } elseif (!empty($r['is_abuser'])) {
            $suspect = 'abuser';
        } elseif (!empty($r['egress_service'])) {
            $suspect = 'egress';
        }
        if ($suspect !== null) {
            return [
                'category' => 'suspect',
                'entity_key' => $suspect,
                'entity_label' => $suspect,
                'bot_name' => null,
                'bot_group' => null,
                'reason' => $suspect,
            ];
        }

        // 3. Firma
        $company = $r['company'] ?? null;
        $type = is_array($company) ? strtolower(trim((string)($company['type'] ?? ''))) : '';
        $blocked = !empty($r['is_datacenter']) || !empty($r['is_mobile']) || !empty($r['is_satellite']);
        if (is_array($company) && in_array($type, self::FIRM_TYPES, true) && !$blocked) {
            $domain = mb_strtolower(trim((string)($company['domain'] ?? '')));
            $name = trim((string)($company['name'] ?? ''));
            if ($name === '' && $domain === '') {
                // nichts, womit man die Firma benennen koennte -> Rauschen
            } else {
                if ($name === '') {
                    $name = $domain;
                }
                $key = $domain !== '' ? $domain : 'name:' . mb_strtolower($name);
                return [
                    'category' => 'firm',
                    'entity_key' => $key,
                    'entity_label' => $name,
                    'bot_name' => null,
                    'bot_group' => null,
                    'reason' => null,
                ];
            }
        }

        // 4. Rauschen
        $sub = 'unknown';
        if (!empty($r['is_bogon'])) {
            $sub = 'bogon';
        } elseif (!empty($r['is_anycast'])) {
            $sub = 'anycast';
        } elseif (!empty($r['is_satellite'])) {
            $sub = 'satellite';
        } elseif (!empty($r['is_mobile'])) {
            $sub = 'mobile';
        } elseif (!empty($r['is_datacenter']) || $type === 'hosting') {
            $sub = 'hosting';
        } elseif ($type === 'isp') {
            $sub = 'isp';
        }
        return [
            'category' => 'rest',
            'entity_key' => $sub,
            'entity_label' => $sub,
            'bot_name' => null,
            'bot_group' => null,
            'reason' => $sub,
        ];
    }
}
