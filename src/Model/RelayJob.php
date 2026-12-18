<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Model;

use Flarum\Database\AbstractModel;

/**
 * One job this forum did for Lookout (only signed, accepted ones: a refused request names nothing
 * we can trust). Kept to the last 50.
 *
 * @property int $id
 * @property string $op      hello | check
 * @property string $host    the site checked ('' for hello)
 * @property string $result  e.g. "200 in 412 ms", "no answer: timed out", "refused: private address"
 * @property \Carbon\CarbonInterface $created_at
 */
class RelayJob extends AbstractModel
{
    public const KEEP = 50;

    protected $table = 'lookout_relay_jobs';

    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime'];
}
