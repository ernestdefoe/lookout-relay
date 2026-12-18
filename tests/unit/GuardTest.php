<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Tests\unit;

use ErnestDefoe\LookoutRelay\Net\Guard;
use ErnestDefoe\LookoutRelay\Net\Refused;
use ErnestDefoe\LookoutRelay\Net\Unresolved;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GuardTest extends TestCase
{
    /** @param array<string, list<string>> $dns */
    private function guard(array $dns = []): Guard
    {
        return new Guard(fn (string $host): array => $dns[$host] ?? (@inet_pton($host) !== false ? [$host] : []));
    }

    #[Test]
    public function a_public_site_passes_with_its_addresses_pinned(): void
    {
        $t = $this->guard(['forum.example.com' => ['93.184.216.34', '2606:2800:220:1::1']])->check('https://forum.example.com/api');
        $this->assertSame(['host' => 'forum.example.com', 'port' => 443, 'ips' => ['93.184.216.34', '2606:2800:220:1::1']], $t);
    }

    /** @return iterable<string, array{string, array<string, list<string>>}> */
    public static function refused(): iterable
    {
        yield 'ftp' => ['ftp://example.com/', []];
        yield 'credentials' => ['https://u:p@example.com/', []];
        yield 'odd port' => ['https://example.com:8080/', []];
        yield 'localhost' => ['http://localhost/', []];
        yield 'bare name' => ['http://intranet/', []];
        yield '.internal' => ['http://db.internal/', []];
        yield 'loopback literal' => ['http://127.0.0.1/', []];
        yield 'octal literal' => ['http://0177.0.0.1/', []];
        yield 'hex literal' => ['http://0x7f.0.0.1/', []];
        yield 'v6 loopback' => ['http://[::1]/', []];
        yield 'mapped v4 private' => ['http://[::ffff:10.0.0.1]/', []];
        yield 'NAT64 private' => ['http://[64:ff9b::a00:1]/', []];
        yield '6to4 private' => ['http://[2002:a00:1::]/', []];
        yield 'metadata' => ['http://169.254.169.254/', []];
        yield 'CGNAT' => ['http://100.64.0.1/', []];
        yield 'trailing dot (pin bypass)' => ['http://example.com./', []];
        yield 'escaped dot' => ['http://example.com%2e/', []];
        yield 'double dot' => ['http://example..com/', []];
        yield 'IPv4-compatible v6' => ['http://[::7f00:1]/', []];
        yield 'Teredo' => ['http://[2001:0:4136:e378:8000:63bf:3fff:fdd2]/', []];
        yield 'local NAT64' => ['http://[64:ff9b:1::a00:1]/', []];
        yield 'one private record among public' => ['https://mixed.example.com/', ['mixed.example.com' => ['93.184.216.34', '192.168.1.5']]];
    }

    /** @param array<string, list<string>> $dns */
    #[Test]
    #[DataProvider('refused')]
    public function unsafe_targets_are_refused(string $url, array $dns): void
    {
        $this->expectException(Refused::class);
        $this->guard($dns)->check($url);
    }

    #[Test]
    public function a_name_that_does_not_resolve_is_an_answer_not_a_refusal(): void
    {
        $this->expectException(Unresolved::class);
        $this->guard()->check('https://nowhere.example.com/');
    }
}
