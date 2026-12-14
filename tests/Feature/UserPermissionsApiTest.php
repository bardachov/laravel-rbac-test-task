<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use stdClass;
use Tests\TestCase;

class UserPermissionsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_all_permissions_of_the_user_with_their_origin(): void
    {
        [$view, $create, $delete] = Permission::factory()->count(4)->sequence(
            ['name' => 'orders.view', 'description' => 'View orders'],
            ['name' => 'orders.create'],
            ['name' => 'orders.delete'],
            ['name' => 'not.granted'],
        )->create();

        $manager = Role::factory()->create(['name' => 'manager']);
        $manager->permissions()->attach([$view->id, $create->id]);

        $user = User::factory()->create();
        $user->roles()->attach($manager);
        $user->permissions()->attach([$view->id, $delete->id]);

        $response = $this->getJson("/api/users/{$user->id}/permissions");

        $response->assertOk()->assertExactJson(['data' => [
            ['id' => $create->id, 'name' => 'orders.create', 'description' => $create->description, 'direct' => false, 'via_roles' => ['manager']],
            ['id' => $delete->id, 'name' => 'orders.delete', 'description' => $delete->description, 'direct' => true, 'via_roles' => []],
            ['id' => $view->id, 'name' => 'orders.view', 'description' => 'View orders', 'direct' => true, 'via_roles' => ['manager']],
        ]]);
    }

    public function test_listing_permissions_takes_a_fixed_number_of_queries(): void
    {
        $user = User::factory()->create();

        foreach (Role::factory()->count(4)->create() as $role) {
            $role->permissions()->attach(Permission::factory()->count(5)->create());
            $user->roles()->attach($role);
        }

        // 1 to find the user (route model binding) + 2 for the permissions.
        $queries = $this->countQueries(
            fn () => $this->getJson("/api/users/{$user->id}/permissions")->assertOk()->assertJsonCount(20, 'data'),
        );

        $this->assertSame(3, $queries);
    }

    public function test_listing_permissions_of_an_unknown_user_is_a_404(): void
    {
        $this->getJson('/api/users/999/permissions')->assertNotFound();
    }

    public function test_it_grants_direct_permissions_and_keeps_the_existing_ones(): void
    {
        $user = User::factory()->create();
        [$existing, $granted] = Permission::factory()->count(2)->create();
        $user->permissions()->attach($existing);

        $response = $this->postJson("/api/users/{$user->id}/permissions", ['permission_ids' => [$granted->id]]);

        $response->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing(
            [$existing->id, $granted->id],
            $user->permissions()->pluck('permissions.id')->all(),
        );
    }

    public function test_granting_a_permission_already_inherited_from_a_role_marks_it_as_direct_too(): void
    {
        $permission = Permission::factory()->create();
        $role = Role::factory()->create(['name' => 'manager']);
        $role->permissions()->attach($permission);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        $this->postJson("/api/users/{$user->id}/permissions", ['permission_ids' => [$permission->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.direct', true)
            ->assertJsonPath('data.0.via_roles', ['manager']);
    }

    public function test_replacing_direct_permissions_leaves_inherited_ones_alone(): void
    {
        [$inherited, $removed, $added] = Permission::factory()->count(3)->create();
        $role = Role::factory()->create();
        $role->permissions()->attach($inherited);
        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->permissions()->attach($removed);

        $this->putJson("/api/users/{$user->id}/permissions", ['permission_ids' => [$added->id]])->assertOk();

        $this->assertSame([$added->id], $user->permissions()->pluck('permissions.id')->all());
        $this->assertTrue($user->hasPermission($inherited->name));
        $this->assertFalse($user->hasPermission($removed->name));
    }

    public function test_it_revokes_a_direct_permission(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create();
        $user->permissions()->attach($permission);

        $this->deleteJson("/api/users/{$user->id}/permissions/{$permission->id}")->assertNoContent();

        $this->assertDatabaseEmpty('permission_user');
        $this->assertModelExists($permission);
    }

    public function test_an_inherited_permission_cannot_be_revoked_from_the_user_directly(): void
    {
        $permission = Permission::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach($permission);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        $this->deleteJson("/api/users/{$user->id}/permissions/{$permission->id}")->assertNotFound();

        $this->assertTrue($user->hasPermission($permission->name));
    }

    public function test_a_permission_that_a_concurrent_request_revoked_first_is_a_404(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create();
        $user->permissions()->attach($permission);

        // Like the test for roles (UserRolesApiTest): the binding finds the
        // permission, the other request removes it before this one gets the lock.
        Permission::retrieved(fn (Permission $found) => $user->permissions()->detach($found->id));

        $this->deleteJson("/api/users/{$user->id}/permissions/{$permission->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);

        $this->assertDatabaseCount('access_logs', 0);
    }

    public function test_it_rejects_invalid_permission_ids(): void
    {
        $user = User::factory()->create();
        $url = "/api/users/{$user->id}/permissions";

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('permission_ids');
        $this->postJson($url, ['permission_ids' => []])->assertUnprocessable()->assertJsonValidationErrors('permission_ids');
        $this->postJson($url, ['permission_ids' => [999]])->assertUnprocessable()->assertJsonValidationErrors('permission_ids.0');
        $this->putJson($url, ['permission_ids' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('permission_ids.0');

        $this->assertDatabaseEmpty('permission_user');
    }

    public function test_a_json_object_is_not_accepted_as_a_list_of_ids(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create();
        $user->permissions()->attach($permission);
        $url = "/api/users/{$user->id}/permissions";

        // {} must not be read as "an empty list", which on PUT means "revoke everything".
        $this->putJson($url, ['permission_ids' => new stdClass])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permission_ids');

        $this->postJson($url, ['permission_ids' => ['first' => $permission->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permission_ids');

        $this->assertDatabaseCount('permission_user', 1);
    }

    public function test_an_id_that_is_not_a_json_integer_is_rejected(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create();
        $user->permissions()->attach($permission);
        $url = "/api/users/{$user->id}/permissions";

        // The plain "integer" rule lets all of these through as id 1. Passed on
        // to sync(), "+1" detached permission 1 and never attached it again.
        foreach (['+'.$permission->id, (string) $permission->id, true] as $notAnInteger) {
            $this->putJson($url, ['permission_ids' => [$notAnInteger]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('permission_ids.0');
        }

        $this->assertDatabaseHas('permission_user', ['user_id' => $user->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseEmpty('access_logs');
    }
}
