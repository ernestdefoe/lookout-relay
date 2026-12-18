<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay;

use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The relay key the forum's admin pastes from Lookout: `lr1_<relay id>_<secret>`. Lookout signs
 * every job with the secret (HMAC-SHA256 over the raw body); only this forum and Lookout know it.
 */
final class RelayKey
{
    public function __construct(private readonly SettingsRepositoryInterface $settings)
    {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('ernestdefoe-lookout-relay.enabled') && $this->parts() !== null;
    }

    /** @return array{id: string, secret: string}|null */
    public function parts(): ?array
    {
        $value = $this->settings->get('ernestdefoe-lookout-relay.key');
        $key = is_string($value) ? trim($value) : '';
        if (preg_match('/^lr1_([a-z0-9]{8,32})_([A-Za-z0-9_-]{32,128})$/', $key, $m) !== 1) {
            return null;
        }

        return ['id' => $m[1], 'secret' => $m[2]];
    }

    /** Constant-time check of Lookout's signature over the exact bytes received. */
    public function verifies(string $body, string $signature): bool
    {
        $parts = $this->parts();
        // The HMAC is always computed, key or not, so a missing key takes as long as a wrong one.
        $expected = hash_hmac('sha256', $body, $parts['secret'] ?? 'lookout-relay-no-key-configured');
        $matches = hash_equals($expected, strtolower(str_pad($signature, 64, '0')));

        return $parts !== null && $signature !== '' && $matches;
    }
}
