<?php

namespace App\Listeners;

use App\Enums\AccessAction;
use App\Events\AccessChanged;
use App\Models\AccessLog;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Writes every granted or revoked role/permission to the access_logs table.
 *
 * The listener is synchronous on purpose. AccessManager dispatches the event
 * inside its database transaction, so the change and its log rows are committed
 * together or not at all: there is never a change without a trace, nor a trace
 * of a change that was rolled back.
 *
 * Laravel discovers the listener automatically from the type of handle()'s
 * argument, so it is not registered anywhere by hand.
 */
final class RecordAccessChange
{
    public function handle(AccessChanged $event): void
    {
        $common = [
            'subject_type' => $event->subject->getMorphClass(),
            'subject_id' => $event->subject->getKey(),
            'target_type' => Relation::getMorphAlias($event->targetType),
            'actor_id' => $event->actor?->getKey(),
        ];

        $rows = [
            ...$this->rows(AccessAction::Granted, $event->granted, $common),
            ...$this->rows(AccessAction::Revoked, $event->revoked, $common),
        ];

        // One multi-row INSERT instead of a query per row. Unlike a plain insert(),
        // fillAndInsert() still applies the model's casts and timestamps.
        AccessLog::query()->fillAndInsert($rows);
    }

    /**
     * @param  array<int>  $targetIds
     * @param  array<string, mixed>  $common
     * @return array<int, array<string, mixed>>
     */
    private function rows(AccessAction $action, array $targetIds, array $common): array
    {
        return array_map(
            fn (int $targetId): array => [...$common, 'action' => $action, 'target_id' => $targetId],
            $targetIds,
        );
    }
}
