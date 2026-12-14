<?php

namespace Tests\Feature;

use App\Enums\AccessAction;
use App\Events\AccessChanged;
use App\Models\AccessLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class AccessLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigning_roles_through_the_api_is_logged(): void
    {
        $user = User::factory()->create();
        [$first, $second] = Role::factory()->count(2)->create();

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$first->id, $second->id]])->assertOk();

        $this->assertDatabaseCount('access_logs', 2);

        foreach ([$first, $second] as $role) {
            $this->assertDatabaseHas('access_logs', [
                'action' => 'granted',
                'subject_type' => 'user',
                'subject_id' => $user->id,
                'target_type' => 'role',
                'target_id' => $role->id,
                'actor_id' => null,
            ]);
        }
    }

    public function test_granting_and_revoking_a_direct_permission_is_logged(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create();

        $this->postJson("/api/users/{$user->id}/permissions", ['permission_ids' => [$permission->id]])->assertOk();
        $this->deleteJson("/api/users/{$user->id}/permissions/{$permission->id}")->assertNoContent();

        $this->assertSame(
            [AccessAction::Granted, AccessAction::Revoked],
            AccessLog::query()->orderBy('id')->get()->map->action->all(),
        );
        $this->assertDatabaseHas('access_logs', [
            'action' => 'revoked',
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'target_type' => 'permission',
            'target_id' => $permission->id,
        ]);
    }

    public function test_changing_the_permissions_of_a_role_is_logged_with_the_role_as_subject(): void
    {
        $role = Role::factory()->create();
        $permission = Permission::factory()->create();

        $this->postJson("/api/roles/{$role->id}/permissions", ['permission_ids' => [$permission->id]])->assertOk();

        $this->assertDatabaseHas('access_logs', [
            'action' => 'granted',
            'subject_type' => 'role',
            'subject_id' => $role->id,
            'target_type' => 'permission',
            'target_id' => $permission->id,
        ]);
    }

    public function test_replacing_logs_only_the_difference(): void
    {
        $user = User::factory()->create();
        [$removed, $kept, $added] = Role::factory()->count(3)->create();
        $user->roles()->attach([$removed->id, $kept->id]);

        $this->putJson("/api/users/{$user->id}/roles", ['role_ids' => [$kept->id, $added->id]])->assertOk();

        $this->assertDatabaseCount('access_logs', 2);
        $this->assertDatabaseHas('access_logs', ['action' => 'granted', 'target_id' => $added->id]);
        $this->assertDatabaseHas('access_logs', ['action' => 'revoked', 'target_id' => $removed->id]);
        $this->assertDatabaseMissing('access_logs', ['target_id' => $kept->id]);
    }

    public function test_a_request_that_changes_nothing_is_not_logged(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        Event::fake([AccessChanged::class]);

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]])->assertOk();
        $this->putJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]])->assertOk();

        Event::assertNotDispatched(AccessChanged::class);
    }

    public function test_the_event_carries_the_exact_change(): void
    {
        Event::fake([AccessChanged::class]);

        $actor = User::factory()->create();
        $user = User::factory()->create();
        [$already, $new] = Role::factory()->count(2)->create();
        $user->roles()->attach($already);

        app(AccessManager::class)->grant($user->roles(), [$already->id, $new->id], $actor);

        Event::assertDispatchedTimes(AccessChanged::class, 1);
        Event::assertDispatched(AccessChanged::class, fn (AccessChanged $event): bool => $event->subject->is($user)
            && $event->targetType === Role::class
            && $event->granted === [$new->id]
            && $event->revoked === []
            && $event->actor->is($actor));
    }

    public function test_an_id_passed_twice_is_revoked_and_logged_once(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        $removed = app(AccessManager::class)->revoke($user->roles(), [$role->id, $role->id]);

        $this->assertSame([$role->id], $removed);
        $this->assertDatabaseCount('access_logs', 1);
    }

    public function test_the_acting_user_is_recorded_when_known(): void
    {
        $actor = User::factory()->create();
        $user = User::factory()->create();
        $role = Role::factory()->create();

        app(AccessManager::class)->grant($user->roles(), [$role->id], $actor);

        $log = AccessLog::query()->sole();

        $this->assertTrue($log->actor->is($actor));
        $this->assertTrue($log->subject->is($user));
        $this->assertTrue($log->target->is($role));
        $this->assertNotNull($log->created_at);
    }

    public function test_the_change_is_rolled_back_when_a_listener_fails(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        // Registered after the audit listener, so the log row is already
        // written (inside the open transaction) when this one blows up.
        Event::listen(AccessChanged::class, function (): void {
            $this->assertDatabaseCount('access_logs', 1);

            throw new RuntimeException('Listener failed.');
        });

        try {
            app(AccessManager::class)->grant($user->roles(), [$role->id]);
            $this->fail('The exception should have been rethrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Listener failed.', $e->getMessage());
        }

        $this->assertDatabaseEmpty('role_user');
        $this->assertDatabaseEmpty('access_logs');
    }

    public function test_it_lists_the_log_newest_first(): void
    {
        $user = User::factory()->create(['name' => 'Taras']);
        $role = Role::factory()->create(['name' => 'manager']);

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]])->assertOk();
        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}")->assertNoContent();

        $this->getJson('/api/access-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'revoked')
            ->assertJsonPath('data.1.action', 'granted')
            ->assertJsonPath('data.0.subject', ['type' => 'user', 'id' => $user->id, 'name' => 'Taras'])
            ->assertJsonPath('data.0.target', ['type' => 'role', 'id' => $role->id, 'name' => 'manager'])
            ->assertJsonPath('data.0.actor', null)
            ->assertJsonStructure(['data' => [['id', 'created_at']], 'links', 'meta']);
    }

    public function test_listing_the_log_does_not_run_a_query_per_row(): void
    {
        $access = app(AccessManager::class);
        $roles = Role::factory()->count(6)->create();
        $permissions = Permission::factory()->count(6)->create();
        $user = User::factory()->create();

        $access->grant($user->roles(), [$roles[0]->id]);
        $access->grant($user->permissions(), [$permissions[0]->id]);
        $access->grant($roles[0]->permissions(), [$permissions[0]->id]);
        $few = $this->countQueries(fn () => $this->getJson('/api/access-logs')->assertOk()->assertJsonCount(3, 'data'));

        $access->grant($user->roles(), $roles->pluck('id')->all());
        $access->grant($user->permissions(), $permissions->pluck('id')->all());
        $many = $this->countQueries(fn () => $this->getJson('/api/access-logs')->assertOk()->assertJsonCount(13, 'data'));

        $this->assertSame($few, $many);
    }

    public function test_a_log_entry_outlives_the_records_it_describes(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        app(AccessManager::class)->grant($user->roles(), [$role->id]);

        $role->delete();
        $user->delete();

        $this->getJson('/api/access-logs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', ['type' => 'user', 'id' => $user->id, 'name' => null])
            ->assertJsonPath('data.0.target', ['type' => 'role', 'id' => $role->id, 'name' => null]);
    }
}
