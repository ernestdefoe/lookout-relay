<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Net;

/**
 * One guarded request: pinned to the addresses the Guard approved, no redirects followed (a
 * redirect is an answer: the site is up), 5 s to connect, 8 s in all, 64 KB read at most.
 */
final class Fetcher
{
    private const UA = 'LookoutRelay/1.0 (+https://uptime.ernestdefoe.online/lookout/bot)';

    public function __construct(private readonly Guard $guard)
    {
    }

    /**
     * @return array{status: int, ms: int, error: string|null}
     */
    public function fetch(string $url, string $method): array
    {
        try {
            $target = $this->guard->check($url);
        } catch (Refused $e) {
            return ['status' => 0, 'ms' => 0, 'error' => 'refused: '.$e->getMessage()];
        } catch (Unresolved $e) {
            return ['status' => 0, 'ms' => 0, 'error' => 'dns: '.$e->getMessage()];
        }

        $read = 0;
        $c = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method === 'HEAD' ? 'HEAD' : 'GET',
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.implode(',', array_map(
                fn (string $ip): string => str_contains($ip, ':') ? "[$ip]" : $ip,
                $target['ips']
            ))],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '', // never an environment proxy: it would bypass the pinned addresses
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => ['Accept: */*'],
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$read): int {
                $read += strlen($chunk);

                return $read > 65536 ? 0 : strlen($chunk); // stop reading: enough to know it answered
            },
        ];
        foreach ($options as $option => $value) {
            curl_setopt($c, $option, $value);
        }
        $ok = curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $ms = (int) round(((float) curl_getinfo($c, CURLINFO_TOTAL_TIME)) * 1000);
        $errno = curl_errno($c);
        $error = $ok === false && $status === 0 && $errno !== 23 ? curl_error($c) : null;

        return ['status' => $status, 'ms' => $ms, 'error' => $error];
    }
}
