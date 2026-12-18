<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Api;

use ErnestDefoe\LookoutRelay\Model\RelayJob;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;

/**
 * `lookout-relay-jobs`: the forum admin's view of what this forum fetched for Lookout. Admins
 * only, read-only, newest first.
 *
 * @extends AbstractDatabaseResource<RelayJob>
 */
class RelayJobResource extends AbstractDatabaseResource
{
    public function type(): string
    {
        return 'lookout-relay-jobs';
    }

    public function model(): string
    {
        return RelayJob::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()->admin()->defaultSort('-createdAt')->paginate(50, 50),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('op'),
            Schema\Str::make('host'),
            Schema\Str::make('result'),
            Schema\DateTime::make('createdAt')->property('created_at'),
        ];
    }

    /** @return list<SortColumn> */
    public function sorts(): array
    {
        return [SortColumn::make('createdAt')];
    }
}
