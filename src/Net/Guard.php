<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Net;

/**
 * Decides whether this forum may fetch a URL for Lookout, and which addresses to use.
 *
 * The same rules as Lookout's own checker: http/https on 80/443 only, no user names, no local
 * names, canonical IP literals only, and a host is refused when ANY of its addresses is private,
 * reserved or embeds one (mapped, NAT64, 6to4). The fetch is then pinned to the checked
 * addresses, so the name can't be re-resolved somewhere else between check and connect.
 */
final class Guard
{
    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/96', '::/128', '::1/128', '64:ff9b:1::/48', '100::/64', '2001::/32', '2001:db8::/32',
        'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** Seconds an A lookup may take before AAAA is skipped. */
    private const SLOW_DNS = 2.0;

    /** IPv6 ranges that carry an IPv4 address, and where it starts. */
    private const EMBEDS_V4 = [['::ffff:0:0/96', 12], ['64:ff9b::/96', 12], ['2002::/16', 2]];

    /** @var \Closure(string): list<string> */
    private \Closure $resolve;

    /** @param (\Closure(string): list<string>)|null $resolve host => IPs (tests pass a fake) */
    public function __construct(?\Closure $resolve = null)
    {
        $this->resolve = $resolve ?? self::systemResolve(...);
    }

    /**
     * @return array{host: string, port: int, ips: list<string>}
     *
     * @throws Refused    the address is not one this forum will fetch
     * @throws Unresolved the name has no address from here (a DNS outage counts as down)
     */
    public function check(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new Refused('not a valid address');
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new Refused('only http and https');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new Refused('no user names or passwords');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== 80 && $port !== 443) {
            throw new Refused('only ports 80 and 443');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        // 🚨 Strict names only: curl connects to the URL's OWN host, so "site.example." (trailing
        // dot) or an escaped name would skip the pinned address and be resolved by curl itself.
        if (! str_contains($host, ':') && preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host) !== 1) {
            throw new Refused('not a valid host name');
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || ! str_contains($host, '.') && ! str_contains($host, ':')) {
            throw new Refused('local names are not allowed');
        }
        if (preg_match('/^[0-9.]+$/', $host) === 1 || preg_match('/^0x|\.0x/i', $host) === 1 || str_contains($host, ':')) {
            $packed = @inet_pton($host);
            if ($packed === false || inet_ntop($packed) !== $host) {
                throw new Refused('IP addresses in their usual form only');
            }
        }
        $ips = ($this->resolve)($host);
        if ($ips === []) {
            throw new Unresolved('the name does not resolve');
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new Refused('the name points at a private or reserved address');
            }
        }

        return ['host' => $host, 'port' => $port, 'ips' => $ips];
    }

    public static function isPublic(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        foreach (self::BLOCKED as $cidr) {
            if (self::contains($cidr, $packed)) {
                return false;
            }
        }
        foreach (self::EMBEDS_V4 as [$cidr, $offset]) {
            if (self::contains($cidr, $packed)) {
                $inner = inet_ntop(substr($packed, $offset, 4));

                return $inner !== false && self::isPublic($inner);
            }
        }

        return true;
    }

    private static function contains(string $cidr, string $packed): bool
    {
        [$addr, $bits] = explode('/', $cidr, 2);
        $net = (string) inet_pton($addr);
        if (strlen($net) !== strlen($packed)) {
            return false;
        }
        $bits = (int) $bits;
        for ($i = 0, $len = strlen($packed); $i < $len && $bits > 0; $i++, $bits -= 8) {
            $mask = $bits >= 8 ? 0xFF : (0xFF << (8 - $bits)) & 0xFF;
            if ((ord($packed[$i]) & $mask) !== (ord($net[$i]) & $mask)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A then AAAA. When the A lookup was slow (the resolver is struggling), AAAA is skipped, so a
     * check never waits on two slow lookups: the A answer, or none, decides.
     *
     * @return list<string>
     */
    private static function systemResolve(string $host): array
    {
        if (@inet_pton($host) !== false) {
            return [$host];
        }
        $ips = [];
        $started = microtime(true);
        foreach ([DNS_A, DNS_AAAA] as $type) {
            if ($type === DNS_AAAA && microtime(true) - $started > self::SLOW_DNS) {
                break;
            }
            $records = @dns_get_record($host, $type);
            foreach (is_array($records) ? $records : [] as $r) {
                $ip = $r['ip'] ?? $r['ipv6'] ?? null;
                if (is_string($ip)) {
                    $ips[] = $ip;
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
