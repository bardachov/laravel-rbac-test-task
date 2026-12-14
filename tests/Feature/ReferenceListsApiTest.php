<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferenceListsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bare_host_and_the_api_root_list_the_endpoints(): void
    {
        foreach (['/', '/api'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertJsonPath('name', 'Roles and permissions API')
                ->assertJsonCount(16, 'endpoints')
                ->assertJsonPath('endpoints.0', 'GET /api/users')
                ->assertJsonFragment(['DELETE /api/users/{user}/roles/{role}']);
        }
    }

    public function test_it_lists_users_with_their_roles(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::factory()->create(['name' => 'manager']));

        $this->getJson('/api/users')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', $user->email)
            ->assertJsonPath('data.0.roles.0.name', 'manager')
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'total']]);
    }

    public function test_listing_users_does_not_run_a_query_per_user(): void
    {
        $role = Role::factory()->create();
        User::factory()->count(2)->create()->each(fn (User $user) => $user->roles()->attach($role));
        $few = $this->countQueries(fn () => $this->getJson('/api/users')->assertOk());

        User::factory()->count(8)->create()->each(fn (User $user) => $user->roles()->attach($role));
        $many = $this->countQueries(fn () => $this->getJson('/api/users')->assertOk()->assertJsonCount(10, 'data'));

        $this->assertSame($few, $many);
    }

    public function test_it_lists_roles_with_their_permissions_and_user_counts(): void
    {
        $role = Role::factory()->create(['name' => 'manager']);
        $role->permissions()->attach(Permission::factory()->create(['name' => 'orders.view']));
        $role->users()->attach(User::factory()->count(2)->create());

        $this->getJson('/api/roles')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'manager')
            ->assertJsonPath('data.0.users_count', 2)
            ->assertJsonPath('data.0.permissions.0.name', 'orders.view');
    }

    public function test_it_lists_permissions(): void
    {
        Permission::factory()->create(['name' => 'orders.view']);
        Permission::factory()->create(['name' => 'orders.create']);

        $this->getJson('/api/permissions')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['orders.create', 'orders.view']);
    }
}
