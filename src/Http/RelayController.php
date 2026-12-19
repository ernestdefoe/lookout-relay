<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Http;

use Carbon\Carbon;
use ErnestDefoe\LookoutRelay\Model\RelayJob;
use ErnestDefoe\LookoutRelay\Net\Fetcher;
use ErnestDefoe\LookoutRelay\RelayKey;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * POST /api/lookout-relay: Lookout asks this forum to check one site that looks down.
 *
 * A plain PSR-15 handler, not a JSON:API resource: the caller is Lookout's checker, not a
 * member, and the body must be read raw, exactly as it was signed.
 *
 * 🚨 Every refusal looks the same: switched off, bad signature, wrong relay id, expired (60 s),
 * replayed nonce, over the per-minute or per-day cap, or a malformed job all get the same 404
 * with the same body (a body over 4 KB is refused before any work). Nobody can probe whether a forum runs the
 * relay, or why a request failed. The real reason goes to this forum's own log only.
 *
 * The one outbound request: a check fetches the address it names (the point of the endpoint;
 * 8 s, guarded by Net\Guard, at most 2 at once). Each accepted job is kept for the admin's
 * list; the daily lookout-relay:prune keeps the last 50.
 */
final class RelayController implements RequestHandlerInterface
{
    public const VERSION = '1.0';

    public function __construct(
        private readonly RelayKey $key,
        private readonly Fetcher $fetcher,
        private readonly Cache $cache,
        private readonly SettingsRepositoryInterface $settings,
        private readonly LoggerInterface $log,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $body = (string) $request->getBody();
        $signed = strlen($body) <= 4096 && $this->key->verifies($body, $request->getHeaderLine('X-Lookout-Signature'));
        $job = $signed ? json_decode($body, true) : null;
        $why = $this->refusal($signed, $job);
        if ($why !== null || ! is_array($job)) {
            // a refusal of a SIGNED job is worth the admin's attention; anonymous noise is debug only
            $signed ? $this->log->info('[lookout-relay] job refused: '.($why ?? 'malformed')) : $this->log->debug('[lookout-relay] unsigned request refused: '.($why ?? 'bad signature'));

            return self::refused();
        }

        if ($job['op'] === 'hello') {
            $this->remember('hello', '', 'ok');

            return new JsonResponse(['ok' => true, 'version' => self::VERSION, 'country' => $this->country()]);
        }

        $url = is_string($job['url'] ?? null) ? $job['url'] : '';
        // at most 2 fetches at once, so a burst can never tie up the forum's PHP workers
        $token = bin2hex(random_bytes(8));
        $slot = $this->takeSlot($token);
        if ($slot === null) {
            $this->log->info('[lookout-relay] job refused: 2 checks already running');

            return self::refused();
        }

        try {
            $result = $this->fetcher->fetch($url, ($job['method'] ?? 'GET') === 'HEAD' ? 'HEAD' : 'GET');
        } finally {
            // free it only if it is still ours: had it expired, another check may hold it by now
            if ($this->cache->get($slot) === $token) {
                $this->cache->forget($slot);
            }
        }
        $this->remember('check', strtolower((string) parse_url($url, PHP_URL_HOST)), match (true) {
            $result['error'] !== null => mb_substr($result['error'], 0, 60),
            default => $result['status'].' in '.$result['ms'].' ms',
        });

        return new JsonResponse(['ok' => true] + $result);
    }

    /** The same answer for every refusal (see the class comment). */
    public static function refused(): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => '404', 'code' => 'not_found']]], 404);
    }

    /** Why this request is refused, or null to do it. Checked in this order, all of them cheap. */
    private function refusal(bool $signed, mixed $job): ?string
    {
        $parts = $this->key->parts();
        $now = time();
        $expires = is_array($job) && is_int($job['expires'] ?? null) ? $job['expires'] : 0;
        $nonce = is_array($job) && is_string($job['nonce'] ?? null) ? $job['nonce'] : '';
        $op = is_array($job) ? ($job['op'] ?? null) : null;

        return match (true) {
            ! $this->key->enabled() => 'switched off',
            ! $signed || $parts === null => 'bad signature',
            ! is_array($job) || ($job['relay'] ?? null) !== $parts['id'] => 'wrong relay id',
            $expires < $now - 60 || $expires > $now + 60 => 'expired',
            ! in_array($op, ['hello', 'check'], true),
            $op === 'check' && (! is_string($job['url'] ?? null) || strlen($job['url']) > 2000) => 'malformed job',
            preg_match('/^[a-f0-9]{16,64}$/', $nonce) !== 1 || ! $this->cache->add('lookout-relay:nonce:'.$nonce, 1, 180) => 'replayed',
            ! $this->underCaps() => 'over the cap',
            default => null,
        };
    }

    /** At most per_minute (default 10) and per_day (default 200) jobs, whatever Lookout sends. */
    private function underCaps(): bool
    {
        $minute = $this->cap('ernestdefoe-lookout-relay.per_minute', 60);
        $day = $this->cap('ernestdefoe-lookout-relay.per_day', 2000);

        return $this->count('lookout-relay:minute:'.intdiv(time(), 60), 120) <= $minute
            && $this->count('lookout-relay:day:'.gmdate('Ymd'), 172800) <= $day;
    }

    /** The admin's cap (defaults in extend.php), kept between 1 and $max. */
    private function cap(string $key, int $max): int
    {
        $value = $this->settings->get($key);

        return max(1, min($max, is_numeric($value) ? (int) $value : 1));
    }

    private function count(string $bucket, int $ttl): int
    {
        $this->cache->add($bucket, 0, $ttl);
        $n = $this->cache->increment($bucket);

        return is_int($n) ? $n : PHP_INT_MAX;
    }

    /** Keep the job for the admin's list. */
    private function remember(string $op, string $host, string $result): void
    {
        $job = new RelayJob();
        $job->op = $op;
        $job->host = mb_substr($host, 0, 255);
        $job->result = $result;
        $job->created_at = Carbon::now();
        $job->save(); // the daily lookout-relay:prune keeps the last 50
    }

    /**
     * One of two slots, held by this request's token, or null when both are taken. add() is atomic
     * on every cache store. A slot expires on its own after 60 s, longer than the worst check (the
     * A lookup, then AAAA only when A answered within 2 s; then at most 8 s of fetch), so a dead
     * worker never blocks it for long.
     */
    private function takeSlot(string $token): ?string
    {
        foreach (['lookout-relay:slot:1', 'lookout-relay:slot:2'] as $slot) {
            if ($this->cache->add($slot, $token, 60)) {
                return $slot;
            }
        }

        return null;
    }

    /** The country the admin gave for this server (optional, two letters), shown in incidents. */
    private function country(): string
    {
        $value = $this->settings->get('ernestdefoe-lookout-relay.country');
        $country = is_string($value) ? strtoupper(trim($value)) : '';

        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : '';
    }
}
