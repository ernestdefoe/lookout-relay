<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Http;

use ErnestDefoe\LookoutRelay\Net\Fetcher;
use ErnestDefoe\LookoutRelay\RelayKey;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * POST /api/lookout-relay: Lookout asks this forum to check one site that looks down.
 *
 * A plain PSR-15 handler, not a JSON:API resource: the caller is Lookout's checker, not a
 * member; nothing is stored; and the body must be read raw, exactly as signed. Every request:
 * relay switched on, signature valid (HMAC-SHA256 with this forum's relay key), not expired
 * (60 s), never seen before (nonce), and under the per-minute cap. Otherwise 4xx and nothing is
 * fetched. The one outbound request it makes is the point of the endpoint; it is short (8 s)
 * and guarded (Net\Guard).
 */
final class RelayController implements RequestHandlerInterface
{
    public const VERSION = '1.0';

    public function __construct(
        private readonly RelayKey $key,
        private readonly Fetcher $fetcher,
        private readonly Cache $cache,
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (! $this->key->enabled()) {
            return $this->no(403, 'relay_off');
        }
        $body = (string) $request->getBody();
        if (strlen($body) > 4096 || ! $this->key->verifies($body, $request->getHeaderLine('X-Lookout-Signature'))) {
            return $this->no(401, 'bad_signature');
        }
        $job = json_decode($body, true);
        $parts = $this->key->parts();
        if (! is_array($job) || $parts === null || ($job['relay'] ?? null) !== $parts['id']) {
            return $this->no(401, 'bad_signature');
        }
        $expires = is_int($job['expires'] ?? null) ? $job['expires'] : 0;
        $now = time();
        if ($expires < $now || $expires > $now + 60) {
            return $this->no(401, 'expired');
        }
        $nonce = is_string($job['nonce'] ?? null) ? $job['nonce'] : '';
        if (preg_match('/^[a-f0-9]{16,64}$/', $nonce) !== 1 || ! $this->cache->add('lookout-relay:nonce:'.$nonce, 1, 120)) {
            return $this->no(401, 'replayed');
        }
        if (! $this->underCap()) {
            return $this->no(429, 'busy');
        }

        $op = $job['op'] ?? null;
        if ($op === 'hello') {
            return new JsonResponse(['ok' => true, 'version' => self::VERSION, 'country' => $this->country()]);
        }
        if ($op === 'check' && is_string($job['url'] ?? null) && strlen($job['url']) <= 2000) {
            $method = ($job['method'] ?? 'GET') === 'HEAD' ? 'HEAD' : 'GET';

            return new JsonResponse(['ok' => true] + $this->fetcher->fetch($job['url'], $method));
        }

        return $this->no(422, 'bad_job');
    }

    /** At most `per_minute` jobs a minute (default 30), so Lookout can never lean on one forum. */
    private function underCap(): bool
    {
        $setting = $this->settings->get('ernestdefoe-lookout-relay.per_minute');
        $cap = max(1, min(120, is_numeric($setting) ? (int) $setting : 30));
        $bucket = 'lookout-relay:minute:'.intdiv(time(), 60);
        $this->cache->add($bucket, 0, 120);

        $count = $this->cache->increment($bucket);

        return is_int($count) && $count <= $cap;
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

    private function no(int $status, string $error): JsonResponse
    {
        return new JsonResponse(['ok' => false, 'error' => $error], $status);
    }
}
