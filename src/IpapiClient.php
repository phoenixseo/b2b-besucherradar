<?php
declare(strict_types=1);

final class IpapiClient
{
    public function __construct(
        private string $key,
        private string $baseUrl = 'https://api.ipapi.is'
    ) {
    }

    /**
     * Bulk-Lookup bis 1000 IPs (jede IP zaehlt als eine Abfrage).
     *
     * @param string[] $ips
     * @return array{http:int, results:array<string,mixed>, headers:array<string,string>, error:?string}
     */
    public function lookupBatch(array $ips): array
    {
        $payload = json_encode(['ips' => array_values($ips)], JSON_UNESCAPED_SLASHES);
        $reqHeaders = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $this->key,
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($this->baseUrl);
            $respHeaders = [];
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => $reqHeaders,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
                    $parts = explode(':', $line, 2);
                    if (count($parts) === 2) {
                        $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                    }
                    return strlen($line);
                },
            ]);
            $body = curl_exec($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch) ?: null;
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $reqHeaders),
                'content' => $payload,
                'timeout' => 30,
                'ignore_errors' => true,
            ]]);
            $body = @file_get_contents($this->baseUrl, false, $ctx);
            $respHeaders = [];
            foreach (($http_response_header ?? []) as $line) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
            }
            $http = 0;
            if (isset($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $mm)) {
                $http = (int)$mm[1];
            }
            $err = $body === false ? 'request failed' : null;
        }

        $decoded = is_string($body) ? json_decode($body, true) : null;
        $error = null;
        if (!is_array($decoded)) {
            $error = $err ?? ('invalid JSON response (HTTP ' . $http . ')');
            $decoded = [];
        } elseif (isset($decoded['error']) && is_string($decoded['error'])) {
            $error = $decoded['error'];
        }

        $results = [];
        foreach ($decoded as $k => $v) {
            if (is_string($k) && (filter_var($k, FILTER_VALIDATE_IP) !== false || str_starts_with($k, 'AS'))) {
                $results[$k] = $v;
            }
        }

        return ['http' => $http, 'results' => $results, 'headers' => $respHeaders, 'error' => $error];
    }

    /** @param array<string,string> $headers */
    public static function quotaFromHeaders(array $headers): array
    {
        return [
            'remaining' => isset($headers['x-quota-remaining']) && is_numeric($headers['x-quota-remaining'])
                ? (int)$headers['x-quota-remaining'] : null,
            'reset' => isset($headers['x-quota-reset']) && is_numeric($headers['x-quota-reset'])
                ? (int)$headers['x-quota-reset'] : null,
            'retry_after' => isset($headers['retry-after']) && is_numeric($headers['retry-after'])
                ? (int)$headers['retry-after'] : null,
        ];
    }
}
