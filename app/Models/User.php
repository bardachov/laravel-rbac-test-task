<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Roles assigned to the user.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /**
     * Permissions granted to the user directly, bypassing roles.
     *
     * This is only a part of what the user may do: permissions inherited through
     * roles are not included. Use effectivePermissions() for the full picture.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    /**
     * Everything the user is allowed to do: direct permissions plus the ones
     * inherited through roles, without duplicates.
     *
     * Every returned permission explains where it comes from:
     *  - `is_direct` is true when it is granted to the user directly;
     *  - `roles` holds only those of the user's roles that include it.
     *
     * Runs two queries no matter how many roles and permissions are involved.
     * Both run in one transaction, so that they read the same snapshot (InnoDB's
     * default REPEATABLE READ). Otherwise a role revoked between the two queries
     * would leave a permission that is listed without any source.
     *
     * @return Collection<int, Permission>
     */
    public function effectivePermissions(): Collection
    {
        return DB::transaction(fn () => Permission::query()
            ->grantedTo($this)
            ->withExists(['users as is_direct' => fn (Builder $users) => $users->whereKey($this->getKey())])
            ->with(['roles' => fn (BelongsToMany $roles) => $roles->whereAttachedTo($this)->orderBy('name')])
            ->orderBy('name')
            ->get());
    }

    public function hasRole(string $name): bool
    {
        return $this->roles()->where('name', $name)->exists();
    }

    /**
     * Whether the user holds the permission, directly or through a role.
     */
    public function hasPermission(string $name): bool
    {
        return Permission::query()->grantedTo($this)->where('name', $name)->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
