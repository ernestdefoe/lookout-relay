<?php

declare(strict_types=1);

/*
 * Lookout Relay for Flarum 2: lets this forum help Lookout (uptime monitoring on
 * ernestdefoe.online) confirm that another site is really down, from a second place.
 *
 * Off until the admin switches it on and pastes a relay key from Lookout. Then Lookout may POST
 * a signed job to /api/lookout-relay; nothing else changes on the forum: no forum JavaScript,
 * no CSS, no tables, nothing added to normal pages.
 *
 * String literals only below, never one of our class constants read at load time.
 */

use ErnestDefoe\LookoutRelay\Http\RelayController;
use Flarum\Extend;

return [
    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Routes('api'))
        ->post('/lookout-relay', 'lookout-relay.job', RelayController::class),

    // Lookout's checker has no session or CSRF token: the HMAC signature is what authenticates it.
    (new Extend\Csrf())
        ->exemptRoute('lookout-relay.job'),

    (new Extend\Settings())
        ->default('ernestdefoe-lookout-relay.enabled', false)
        ->default('ernestdefoe-lookout-relay.per_minute', 30),
];
