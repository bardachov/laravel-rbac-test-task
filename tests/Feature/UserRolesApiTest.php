<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use stdClass;
use Tests\TestCase;

class UserRolesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_all_roles_of_the_user(): void
    {
        $user = User::factory()->create();
        $manager = Role::factory()->create(['name' => 'manager', 'description' => 'Takes orders']);
        $admin = Role::factory()->create(['name' => 'admin']);
        Role::factory()->create(['name' => 'not-assigned']);
        $user->roles()->attach([$manager->id, $admin->id]);

        $response = $this->getJson("/api/users/{$user->id}/roles");

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'admin')
            ->assertJsonPath('data.1.id', $manager->id)
            ->assertJsonPath('data.1.name', 'manager')
            ->assertJsonPath('data.1.description', 'Takes orders');
    }

    public function test_listing_roles_of_an_unknown_user_is_a_404(): void
    {
        $this->getJson('/api/users/999/roles')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);
    }

    public function test_it_assigns_roles_and_keeps_the_existing_ones(): void
    {
        $user = User::factory()->create();
        [$existing, $first, $second] = Role::factory()->count(3)->create();
        $user->roles()->attach($existing);

        $response = $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$first->id, $second->id]]);

        $response->assertOk()->assertJsonCount(3, 'data');
        $this->assertEqualsCanonicalizing(
            [$existing->id, $first->id, $second->id],
            $user->roles()->pluck('roles.id')->all(),
        );
    }

    public function test_assigning_a_role_twice_is_harmless(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]])->assertOk();
        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]])->assertOk();

        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_it_replaces_the_roles_of_the_user(): void
    {
        $user = User::factory()->create();
        [$removed, $kept, $added] = Role::factory()->count(3)->create();
        $user->roles()->attach([$removed->id, $kept->id]);

        $response = $this->putJson("/api/users/{$user->id}/roles", ['role_ids' => [$kept->id, $added->id]]);

        $response->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing(
            [$kept->id, $added->id],
            $user->roles()->pluck('roles.id')->all(),
        );
    }

    public function test_replacing_with_an_empty_list_removes_every_role(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::factory()->count(2)->create());

        $this->putJson("/api/users/{$user->id}/roles", ['role_ids' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseEmpty('role_user');
    }

    public function test_it_revokes_a_role(): void
    {
        $user = User::factory()->create();
        [$revoked, $kept] = Role::factory()->count(2)->create();
        $user->roles()->attach([$revoked->id, $kept->id]);

        $this->deleteJson("/api/users/{$user->id}/roles/{$revoked->id}")->assertNoContent();

        $this->assertSame([$kept->id], $user->roles()->pluck('roles.id')->all());
        $this->assertModelExists($revoked);
    }

    public function test_revoking_a_role_the_user_does_not_have_is_a_404(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        User::factory()->create()->roles()->attach($role);

        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}")->assertNotFound();

        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_a_role_that_a_concurrent_request_took_away_first_is_a_404(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        // The losing side of two simultaneous DELETEs: the route binding finds
        // the role, and by the time the controller holds the lock the other
        // request has already taken it away.
        Role::retrieved(fn (Role $found) => $user->roles()->detach($found->id));

        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);

        $this->assertDatabaseCount('access_logs', 0);
    }

    public function test_it_rejects_invalid_role_ids(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $url = "/api/users/{$user->id}/roles";

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('role_ids');
        $this->postJson($url, ['role_ids' => []])->assertUnprocessable()->assertJsonValidationErrors('role_ids');
        $this->postJson($url, ['role_ids' => 'admin'])->assertUnprocessable()->assertJsonValidationErrors('role_ids');
        $this->postJson($url, ['role_ids' => [999]])->assertUnprocessable()->assertJsonValidationErrors('role_ids.0');
        $this->postJson($url, ['role_ids' => ['admin']])->assertUnprocessable()->assertJsonValidationErrors('role_ids.0');
        $this->postJson($url, ['role_ids' => [$role->id, $role->id]])->assertUnprocessable()->assertJsonValidationErrors('role_ids.0');
        $this->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('role_ids');

        $this->assertDatabaseEmpty('role_user');
    }

    public function test_one_unknown_id_rejects_the_whole_request(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id, 999]])
            ->assertUnprocessable();

        $this->assertDatabaseEmpty('role_user');
    }

    public function test_a_json_object_is_not_accepted_as_a_list_of_ids(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        // PHP decodes {} and [] to the same empty array, so without a look at
        // the raw payload this PUT would silently remove every role.
        $this->putJson("/api/users/{$user->id}/roles", ['role_ids' => new stdClass])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role_ids');

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => ['first' => $role->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role_ids');

        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_a_body_that_php_reads_in_two_ways_is_not_accepted(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        // A key that starts with a NUL byte decodes as an array (how Laravel
        // reads the body) and fails as an object (how the list rule looks at
        // it). The rule used to take that failure for "not an object" and let
        // {} through as an empty list, which on a PUT removes every role.
        $body = '{"\u0000a": 1, "role_ids": {}}';
        $this->assertNull(json_decode($body));
        $this->assertSame([], json_decode($body, true)['role_ids']);

        $this->call('PUT', "/api/users/{$user->id}/roles", server: ['CONTENT_TYPE' => 'application/json'], content: $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role_ids');

        $this->assertDatabaseCount('role_user', 1);
    }

    public function test_an_id_that_is_not_a_json_integer_is_rejected(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);
        $url = "/api/users/{$user->id}/roles";

        // The plain "integer" rule lets all of these through as id 1. Passed on
        // to sync(), "+1" detached role 1 and never attached it again.
        foreach (['+'.$role->id, (string) $role->id, true] as $notAnInteger) {
            $this->putJson($url, ['role_ids' => [$notAnInteger]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('role_ids.0');
            $this->postJson($url, ['role_ids' => [$notAnInteger]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('role_ids.0');
        }

        // A float needs a raw body: PHP's json_encode() would write 1.0 as 1.
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        $this->call('PUT', $url, server: $headers, content: '{"role_ids": ['.$role->id.'.0]}')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role_ids.0');

        $this->assertDatabaseHas('role_user', ['user_id' => $user->id, 'role_id' => $role->id]);
        $this->assertDatabaseEmpty('access_logs');
    }

    public function test_an_id_in_the_url_that_is_not_a_number_is_a_404(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        // MySQL compares "1abc" with an integer column as 1, so without the
        // numeric route patterns these would act on user 1 and role 1.
        $this->getJson("/api/users/{$user->id}abc/roles")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Resource not found.']);

        $this->putJson("/api/users/{$user->id}abc/roles", ['role_ids' => []])->assertNotFound();
        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}abc")->assertNotFound();

        $this->assertDatabaseCount('role_user', 1);
    }
}
