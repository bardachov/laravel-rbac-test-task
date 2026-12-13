<?php

namespace App\Events;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Roles or permissions of a user (or permissions of a role) have changed.
 *
 * Dispatched once per operation and only when something really changed, so a
 * repeated request that changes nothing produces no event.
 */
final class AccessChanged
{
    use Dispatchable, SerializesModels;

    /**
     * @param  User|Role  $subject  who gained or lost access
     * @param  class-string<Role|Permission>  $targetType  what kind of thing was granted or revoked
     * @param  array<int>  $granted  ids of the roles/permissions that were added
     * @param  array<int>  $revoked  ids of the roles/permissions that were removed
     * @param  User|null  $actor  who made the change, when known
     */
    public function __construct(
        public readonly User|Role $subject,
        public readonly string $targetType,
        public readonly array $granted,
        public readonly array $revoked,
        public readonly ?User $actor = null,
    ) {}
}
