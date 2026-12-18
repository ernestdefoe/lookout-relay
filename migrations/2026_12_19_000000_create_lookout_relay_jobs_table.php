<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

// What this forum fetched for Lookout, so its admin can see it: the last 50 jobs (host, time,
// result). Laravel names the index (with the table prefix): never name one by hand.
return Migration::createTable('lookout_relay_jobs', function (Blueprint $table): void {
    $table->increments('id');
    $table->string('op', 8);
    $table->string('host', 255)->default('');
    $table->string('result', 60);
    $table->dateTime('created_at')->index();
});
