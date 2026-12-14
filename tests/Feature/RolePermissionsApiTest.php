<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_the_permissions_of_the_role(): void
    {
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['name' => 'orders.view']));
        Permission::factory()->create(['name' => 'not.included']);

        $this->getJson("/api/roles/{$role->id}/permissions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'orders.view');
    }

    public function test_a_permission_added_to_a_role_reaches_every_holder_of_the_role(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();
        $user = User::factory()->create();
        $user->roles()->attach($role);

        $this->assertFalse($user->hasPermission($permission->name));

        $this->postJson("/api/roles/{$role->id}/permissions", ['permission_ids' => [$permission->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertTrue($user->hasPermission($permission->name));
    }

    public function test_it_replaces_the_permissions_of_the_role(): void
    {
        $role = Role::factory()->create();
        [$removed, $kept, $added] = Permission::factory()->count(3)->create();
        $role->permissions()->attach([$removed->id, $kept->id]);

        $this->putJson("/api/roles/{$role->id}/permissions", ['permission_ids' => [$kept->id, $added->id]])
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertEqualsCanonicalizing(
            [$kept->id, $added->id],
            $role->permissions()->pluck('permissions.id')->all(),
        );
    }

    public function test_it_removes_a_permission_from_the_role(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();
        $role->permissions()->attach($permission);

        $this->deleteJson("/api/roles/{$role->id}/permissions/{$permission->id}")->assertNoContent();

        $this->assertDatabaseEmpty('permission_role');
    }

    public function test_removing_a_permission_the_role_does_not_have_is_a_404(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();

        $this->deleteJson("/api/roles/{$role->id}/permissions/{$permission->id}")->assertNotFound();
    }

    public function test_a_permission_that_a_concurrent_request_removed_first_is_a_404(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();
        $role->permissions()->attach($permission);

        // Like the test for the roles of a user (UserRolesApiTest): the binding
        // finds the permission, the other request removes it before this one
        // gets the lock.
        Permission::retrieved(fn (Permission $found) => $role->permissions()->detach($found->id));

        $this->deleteJson("/api/roles/{$role->id}/permissions/{$permission->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);

        $this->assertDatabaseCount('access_logs', 0);
    }

    public function test_it_rejects_invalid_permission_ids(): void
    {
        $role = Role::factory()->create();

        $this->postJson("/api/roles/{$role->id}/permissions", ['permission_ids' => [999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permission_ids.0');
    }
}
