<?php

namespace App\Services;

use App\Events\AccessChanged;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * The only place where roles and permissions are assigned or taken away.
 *
 * Every method takes the relation to change, which already knows both sides:
 *
 *     $access->grant($user->roles(), [1, 2]);        // roles of a user
 *     $access->grant($user->permissions(), [5]);     // direct permissions of a user
 *     $access->grant($role->permissions(), [5, 6]);  // permissions of a role
 *
 * Each change runs in a transaction and announces itself with an AccessChanged
 * event that carries exactly what was added and removed.
 */
final class AccessManager
{
    /**
     * Add roles/permissions and keep the ones already assigned.
     *
     * Idempotent: ids that are already assigned are skipped and not reported again.
     *
     * @param  BelongsToMany<Role, User>|BelongsToMany<Permission, User>|BelongsToMany<Permission, Role>  $relation
     * @param  array<int>  $ids
     */
    public function grant(BelongsToMany $relation, array $ids, ?User $actor = null): void
    {
        $this->change($relation, $actor, fn (): array => $relation->syncWithoutDetaching($ids));
    }

    /**
     * Remove roles/permissions. Ids that are not assigned are ignored.
     *
     * The answer is what this call really removed. It can be less than what was
     * asked for: a concurrent request may have removed an id between the moment
     * the caller looked and the moment this call got the lock.
     *
     * @param  BelongsToMany<Role, User>|BelongsToMany<Permission, User>|BelongsToMany<Permission, Role>  $relation
     * @param  array<int>  $ids
     * @return array<int> the ids that were assigned and are now removed
     */
    public function revoke(BelongsToMany $relation, array $ids, ?User $actor = null): array
    {
        return $this->change($relation, $actor, function () use ($relation, $ids): array {
            // detach() only returns a row count, so work out which of the ids
            // are really assigned before removing them. An id that was passed
            // twice is removed, reported and logged once.
            $assigned = array_values(array_intersect(array_unique($ids), $relation->allRelatedIds()->all()));

            $relation->detach($assigned);

            return ['attached' => [], 'detached' => $assigned];
        })['detached'];
    }

    /**
     * Make the assigned set exactly equal to the given ids: missing ones are
     * added, extra ones are removed, the rest stay untouched.
     *
     * @param  BelongsToMany<Role, User>|BelongsToMany<Permission, User>|BelongsToMany<Permission, Role>  $relation
     * @param  array<int>  $ids
     */
    public function replace(BelongsToMany $relation, array $ids, ?User $actor = null): void
    {
        $this->change($relation, $actor, fn (): array => $relation->sync($ids));
    }

    /**
     * @param  BelongsToMany<Role, User>|BelongsToMany<Permission, User>|BelongsToMany<Permission, Role>  $relation
     * @param  Closure(): array{attached: array<int>, detached: array<int>}  $operation
     * @return array{attached: array<int>, detached: array<int>} what the operation really changed
     */
    private function change(BelongsToMany $relation, ?User $actor, Closure $operation): array
    {
        $subject = $relation->getParent();

        return DB::transaction(function () use ($relation, $subject, $actor, $operation): array {
            // Lock the subject's row so that concurrent changes for the same user
            // or role run one after another. Without it two requests could both
            // read "not assigned yet" and both insert: one would fail on the
            // primary key, and the reported diffs would not match reality.
            // Fails with a 404 if the subject was deleted in the meantime.
            $subject->newQuery()->lockForUpdate()->findOrFail($subject->getKey());

            $changes = $operation();

            if ($changes['attached'] === [] && $changes['detached'] === []) {
                return $changes;
            }

            // Dispatched inside the transaction: synchronous listeners (the audit
            // log) commit or roll back together with the change itself.
            AccessChanged::dispatch(
                $subject,
                $relation->getRelated()::class,
                $changes['attached'],
                $changes['detached'],
                $actor,
            );

            return $changes;
        });
    }
}
