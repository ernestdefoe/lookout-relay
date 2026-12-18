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
 * with the same body, after the same signature work. Nobody can probe whether a forum runs the
 * relay, or why a request failed. The real reason goes to this forum's own log only.
 *
 * Outbound requests: a check fetches the one address it names (the point of the endpoint;
 * 8 s, guarded by Net\Guard, at most 2 at once). A hello also asks Cloudflare's public trace
 * page which country this server is in, at most once a day (cached). Each accepted job is kept
 * in the admin's last-50 list.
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
            $this->log->info('[lookout-relay] request refused: '.($why ?? 'malformed'));

            return self::refused();
        }

        if ($job['op'] === 'hello') {
            $this->remember('hello', '', 'ok');

            return new JsonResponse(['ok' => true, 'version' => self::VERSION, 'country' => $this->country()]);
        }

        $url = is_string($job['url'] ?? null) ? $job['url'] : '';
        // at most 2 fetches at once, so a burst can never tie up the forum's PHP workers
        if ($this->count('lookout-relay:in-flight', 30) > 2) {
            $this->cache->decrement('lookout-relay:in-flight');
            $this->log->info('[lookout-relay] request refused: 2 checks already running');

            return self::refused();
        }

        try {
            $result = $this->fetcher->fetch($url, ($job['method'] ?? 'GET') === 'HEAD' ? 'HEAD' : 'GET');
        } finally {
            $this->cache->decrement('lookout-relay:in-flight');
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

    /** Keep the job for the admin's list, and only the last 50. */
    private function remember(string $op, string $host, string $result): void
    {
        $job = new RelayJob();
        $job->op = $op;
        $job->host = mb_substr($host, 0, 255);
        $job->result = $result;
        $job->created_at = Carbon::now();
        $job->save();
        RelayJob::query()->where('id', '<=', $job->id - RelayJob::KEEP)->delete();
    }

    /** This server's country, as Cloudflare sees it (cached a day; '' when it can't tell). */
    private function country(): string
    {
        $cached = $this->cache->get('lookout-relay:country');
        if (is_string($cached)) {
            return $cached;
        }
        $c = curl_init('https://one.one.one.one/cdn-cgi/trace');
        curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($c, CURLOPT_TIMEOUT, 3);
        curl_setopt($c, CURLOPT_FOLLOWLOCATION, false);
        $trace = curl_exec($c);
        $country = is_string($trace) && preg_match('/^loc=([A-Z]{2})$/m', $trace, $m) === 1 ? $m[1] : '';
        $this->cache->put('lookout-relay:country', $country, $country === '' ? 600 : 86400);

        return $country;
    }
}
