<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Tests\integration\api;

use Flarum\Testing\integration\TestCase;
use Illuminate\Contracts\Cache\Repository as Cache;
use Laminas\Diactoros\StreamFactory;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Lookout's signed jobs: only a valid, fresh, never-seen job from the right relay id is done, and
 * the guard still refuses unsafe targets. No test here reaches the network.
 */
class RelayTest extends TestCase
{
    private const ID = 'abcd1234';
    private const SECRET = 'ZmFrZS1zZWNyZXQtZm9yLXRlc3RzLW9ubHktMDEyMzQ1Njc4OQ';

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

    #[Test]
    public function a_signed_hello_answers_with_the_country(): void
    {
        $this->app()->getContainer()->make(Cache::class)->put('lookout-relay:country', 'DE', 60);
        $r = $this->post(['op' => 'hello']);
        $this->assertSame(200, $r->getStatusCode(), (string) $r->getBody());
        $this->assertSame(['ok' => true, 'version' => '1.0', 'country' => 'DE'], $this->json($r));
    }

    #[Test]
    public function an_unsigned_or_wrongly_signed_job_is_refused(): void
    {
        $this->assertSame(401, $this->post(['op' => 'hello'], null)->getStatusCode());
        $this->assertSame(401, $this->post(['op' => 'hello'], 'not-the-secret')->getStatusCode());
    }

    #[Test]
    public function a_job_for_another_relay_id_is_refused(): void
    {
        $this->assertSame(401, $this->post(['op' => 'hello', 'relay' => 'someone99'])->getStatusCode());
    }

    #[Test]
    public function an_expired_or_far_future_job_is_refused(): void
    {
        $this->assertSame('expired', $this->json($this->post(['op' => 'hello', 'expires' => time() - 1]))['error']);
        $this->assertSame('expired', $this->json($this->post(['op' => 'hello', 'expires' => time() + 3600]))['error']);
    }

    #[Test]
    public function a_replayed_job_is_refused(): void
    {
        $this->app()->getContainer()->make(Cache::class)->put('lookout-relay:country', 'DE', 60);
        $job = ['op' => 'hello', 'relay' => self::ID, 'expires' => time() + 30, 'nonce' => 'aaaaaaaaaaaaaaaa'];
        $this->assertSame(200, $this->post($job)->getStatusCode());
        $this->assertSame('replayed', $this->json($this->post($job))['error']);
    }

    #[Test]
    public function a_switched_off_relay_does_nothing(): void
    {
        $this->setting('ernestdefoe-lookout-relay.enabled', '0');
        $this->assertSame(403, $this->post(['op' => 'hello'])->getStatusCode());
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
        $this->app()->getContainer()->make(Cache::class)->put('lookout-relay:country', 'DE', 60);
        $this->assertSame(200, $this->post(['op' => 'hello'])->getStatusCode());
        $this->assertSame(200, $this->post(['op' => 'hello'])->getStatusCode());
        $this->assertSame(429, $this->post(['op' => 'hello'])->getStatusCode());
    }
}
