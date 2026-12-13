<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_and_role_are_related_in_both_directions(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        $user->roles()->attach($role);

        $this->assertTrue($user->roles->contains($role));
        $this->assertTrue($role->users->contains($user));
    }

    public function test_user_and_permission_are_related_in_both_directions(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create();

        $user->permissions()->attach($permission);

        $this->assertTrue($user->permissions->contains($permission));
        $this->assertTrue($permission->users->contains($user));
    }

    public function test_role_and_permission_are_related_in_both_directions(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();

        $role->permissions()->attach($permission);

        $this->assertTrue($role->permissions->contains($permission));
        $this->assertTrue($permission->roles->contains($role));
    }

    public function test_assignment_time_is_stored_on_the_pivot(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::factory()->create());

        $this->assertNotNull($user->roles->first()->pivot->created_at);
    }

    public function test_the_database_rejects_a_duplicate_assignment(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        $this->expectException(UniqueConstraintViolationException::class);

        $user->roles()->attach($role);
    }

    public function test_deleting_a_role_removes_its_assignments_but_not_users_or_permissions(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();
        $user->roles()->attach($role);
        $role->permissions()->attach($permission);

        $role->delete();

        $this->assertDatabaseEmpty('role_user');
        $this->assertDatabaseEmpty('permission_role');
        $this->assertModelExists($user);
        $this->assertModelExists($permission);
    }

    public function test_deleting_a_user_removes_their_assignments_but_not_roles_or_permissions(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();
        $user->roles()->attach($role);
        $user->permissions()->attach($permission);

        $user->delete();

        $this->assertDatabaseEmpty('role_user');
        $this->assertDatabaseEmpty('permission_user');
        $this->assertModelExists($role);
        $this->assertModelExists($permission);
    }
}
