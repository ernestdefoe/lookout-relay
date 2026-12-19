<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Console;

use ErnestDefoe\LookoutRelay\Model\RelayJob;
use Illuminate\Console\Command;

/**
 * Daily: keep only the last 50 jobs for the admin's list. Done here, not in the relay request, so
 * a check Lookout is waiting for never pays for housekeeping.
 */
class PruneJobsCommand extends Command
{
    protected $signature = 'lookout-relay:prune';

    protected $description = 'Keep only the last 50 Lookout Relay jobs.';

    public function handle(): int
    {
        $newest = RelayJob::query()->max('id');
        $deleted = is_numeric($newest) ? RelayJob::query()->where('id', '<=', (int) $newest - RelayJob::KEEP)->delete() : 0;
        $removed = is_int($deleted) ? $deleted : 0;
        $this->info("removed $removed");

        return self::SUCCESS;
    }
}
