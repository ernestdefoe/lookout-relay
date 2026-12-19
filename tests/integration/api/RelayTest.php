<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Tests\integration\api;

use Flarum\Testing\integration\ConsoleTestCase;
use Laminas\Diactoros\StreamFactory;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Lookout's signed jobs: only a valid, fresh, never-seen job from the right relay id is done, and
 * the guard still refuses unsafe targets. No test here reaches the network.
 */
class RelayTest extends ConsoleTestCase
{
    private const ID = 'abcd1234';
    // base64 of "fake-secret-for-tests-only-0123456789": a test fixture, not a real key
    private const SECRET = 'ZmFrZS1zZWNyZXQtZm9yLXRlc3RzLW9ubHktMDEyMzQ1Njc4OQ'; // gitleaks:allow

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('ernestdefoe-lookout-relay');
        $this->setting('ernestdefoe-lookout-relay.enabled', '1');
        $this->setting('ernestdefoe-lookout-relay.key', 'lr1_'.self::ID.'_'.self::SECRET);
    }

    /** @param array<string, mixed> $job */
    private function post(array $job, ?string $secret = self::SECRET): ResponseInterface
    {
        $body = (string) json_encode($job + ['relay' => self::ID, 'expires' => time() + 30, 'nonce' => bin2hex(random_bytes(8))]);
        $request = $this->request('POST', '/api/lookout-relay')
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('X-Lookout-Signature', $secret === null ? '' : hash_hmac('sha256', $body, $secret))
            ->withBody((new StreamFactory())->createStream($body));

        return $this->send($request);
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $r): array
    {
        return json_decode((string) $r->getBody(), true) ?? [];
    }

    /** Every refusal is the same 404, so a relay can't be probed. */
    private function assertRefused(ResponseInterface $r): void
    {
        $this->assertSame(404, $r->getStatusCode());
        $this->assertSame('{"errors":[{"status":"404","code":"not_found"}]}', (string) $r->getBody());
    }

    #[Test]
    public function a_signed_hello_answers_with_the_country(): void
    {
        $this->setting('ernestdefoe-lookout-relay.country', 'de');
        $r = $this->post(['op' => 'hello']);
        $this->assertSame(200, $r->getStatusCode(), (string) $r->getBody());
        $this->assertSame(['ok' => true, 'version' => '1.0', 'country' => 'DE'], $this->json($r));
    }

    #[Test]
    public function an_unsigned_or_wrongly_signed_job_is_refused(): void
    {
        $this->assertRefused($this->post(['op' => 'hello'], null));
        $this->assertRefused($this->post(['op' => 'hello'], 'not-the-secret'));
    }

    #[Test]
    public function a_job_for_another_relay_id_is_refused(): void
    {
        $this->assertRefused($this->post(['op' => 'hello', 'relay' => 'someone99']));
    }

    #[Test]
    public function an_expired_or_far_future_job_is_refused(): void
    {
        $this->assertRefused($this->post(['op' => 'hello', 'expires' => time() - 120]));
        $this->assertRefused($this->post(['op' => 'hello', 'expires' => time() + 3600]));
        $this->assertSame(200, $this->post(['op' => 'hello', 'expires' => time() - 30])->getStatusCode(), '60 s of clock skew is allowed');
    }

    #[Test]
    public function a_replayed_job_is_refused(): void
    {
        $this->setting('ernestdefoe-lookout-relay.country', 'de');
        $job = ['op' => 'hello', 'relay' => self::ID, 'expires' => time() + 30, 'nonce' => 'aaaaaaaaaaaaaaaa'];
        $this->assertSame(200, $this->post($job)->getStatusCode());
        $this->assertRefused($this->post($job));
    }

    #[Test]
    public function a_switched_off_relay_does_nothing(): void
    {
        $this->setting('ernestdefoe-lookout-relay.enabled', '0');
        $this->assertRefused($this->post(['op' => 'hello']));
    }

    #[Test]
    public function the_guard_refuses_private_targets_even_in_a_valid_job(): void
    {
        $r = $this->post(['op' => 'check', 'url' => 'http://127.0.0.1/admin']);
        $this->assertSame(200, $r->getStatusCode());
        $a = $this->json($r);
        $this->assertSame(0, $a['status']);
        $this->assertStringStartsWith('refused:', (string) $a['error']);
    }

    #[Test]
    public function the_per_minute_cap_holds(): void
    {
        $this->setting('ernestdefoe-lookout-relay.per_minute', '2');
        $this->setting('ernestdefoe-lookout-relay.per_day', '100');
        $this->setting('ernestdefoe-lookout-relay.country', 'de');
        $this->assertSame(200, $this->post(['op' => 'hello'])->getStatusCode());
        $this->assertSame(200, $this->post(['op' => 'hello'])->getStatusCode());
        $this->assertRefused($this->post(['op' => 'hello']));
    }

    #[Test]
    public function the_daily_cap_holds_too(): void
    {
        $this->setting('ernestdefoe-lookout-relay.per_day', '1');
        $this->setting('ernestdefoe-lookout-relay.country', 'de');
        $this->assertSame(200, $this->post(['op' => 'hello'])->getStatusCode());
        $this->assertRefused($this->post(['op' => 'hello']));
    }

    #[Test]
    public function the_admin_sees_what_was_checked_and_the_daily_prune_keeps_the_last_50(): void
    {
        $this->setting('ernestdefoe-lookout-relay.per_minute', '120');
        $this->setting('ernestdefoe-lookout-relay.per_day', '1000');
        for ($i = 0; $i < 52; $i++) {
            $this->post(['op' => 'check', 'url' => "http://10.0.0.$i/"]);
        }
        $this->assertSame(52, $this->database()->table('lookout_relay_jobs')->count(), 'the request never prunes');
        $this->assertSame('removed 2', $this->runCommand(['command' => 'lookout-relay:prune']));
        $this->assertSame(50, $this->database()->table('lookout_relay_jobs')->count(), 'the daily prune keeps the last 50');
        $r = $this->send($this->request('GET', '/api/lookout-relay-jobs', ['authenticatedAs' => 1]));
        $this->assertSame(200, $r->getStatusCode());
        $first = $this->json($r)['data'][0]['attributes'];
        $this->assertSame('10.0.0.51', $first['host'], 'newest first');
        $this->assertStringStartsWith('refused:', $first['result']);
        $this->assertContains($this->send($this->request('GET', '/api/lookout-relay-jobs'))->getStatusCode(), [401, 403], 'admins only');
    }

    #[Test]
    public function a_check_takes_a_free_slot_and_frees_only_its_own(): void
    {
        $this->setting('ernestdefoe-lookout-relay.per_minute', '60');
        $this->app();
        $cache = $this->app()->getContainer()->make(\Illuminate\Contracts\Cache\Repository::class);
        $cache->put('lookout-relay:slot:1', 'someone-else', 60);
        $cache->put('lookout-relay:slot:2', 'someone-else', 60);
        $this->assertRefused($this->post(['op' => 'check', 'url' => 'http://10.0.0.1/']), 'both slots taken');

        $cache->forget('lookout-relay:slot:2');
        $this->assertSame(200, $this->post(['op' => 'check', 'url' => 'http://10.0.0.1/'])->getStatusCode());
        $this->assertSame('someone-else', $cache->get('lookout-relay:slot:1'), 'another check\'s slot is left alone');
        $this->assertNull($cache->get('lookout-relay:slot:2'), 'its own slot is freed');
    }
}
