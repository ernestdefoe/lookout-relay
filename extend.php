<?php

declare(strict_types=1);

/*
 * Lookout Relay for Flarum 2: lets this forum help Lookout (uptime monitoring on
 * ernestdefoe.online) confirm that another site is really down, from a second place.
 *
 * Off until the admin switches it on and pastes a relay key from Lookout. Then Lookout may POST
 * a signed job to /api/lookout-relay; nothing else changes on the forum: no forum JavaScript
 * or CSS and nothing added to normal pages; one small table keeps the last 50 jobs for the admin.
 *
 * String literals only below, never one of our class constants read at load time.
 */

use ErnestDefoe\LookoutRelay\Api\RelayJobResource;
use ErnestDefoe\LookoutRelay\Console\PruneJobsCommand;
use ErnestDefoe\LookoutRelay\Http\RelayController;
use Flarum\Extend;
use Illuminate\Console\Scheduling\Event;

return [
    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    new Extend\ApiResource(RelayJobResource::class),

    (new Extend\Routes('api'))
        ->post('/lookout-relay', 'lookout-relay.job', RelayController::class),

    // Lookout's checker has no session or CSRF token: the HMAC signature is what authenticates it.
    (new Extend\Csrf())
        ->exemptRoute('lookout-relay.job'),

    // keeps the admin's list to the last 50 jobs, outside any request
    (new Extend\Console())
        ->command(PruneJobsCommand::class)
        ->schedule(PruneJobsCommand::class, function (Event $event): void {
            $event->daily();
        }),

    (new Extend\Settings())
        ->default('ernestdefoe-lookout-relay.enabled', false)
        ->default('ernestdefoe-lookout-relay.per_minute', 10)
        ->default('ernestdefoe-lookout-relay.per_day', 200),
];
