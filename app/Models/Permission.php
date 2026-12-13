<?php

namespace App\Models;

use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'description'])]
class Permission extends Model
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;

    /**
     * Roles that include the permission.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /**
     * Users holding the permission directly, not through a role.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Only permissions the user effectively holds: granted directly or
     * inherited through at least one of the user's roles.
     *
     * This scope is the single definition of "effective permission". Both the
     * listing (User::effectivePermissions) and the check (User::hasPermission)
     * are built on it, so they cannot drift apart.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function grantedTo(Builder $query, User $user): void
    {
        $query->where(function (Builder $query) use ($user): void {
            $query
                ->whereAttachedTo($user)
                ->orWhereHas('roles', fn (Builder $roles) => $roles->whereAttachedTo($user));
        });
    }
}
