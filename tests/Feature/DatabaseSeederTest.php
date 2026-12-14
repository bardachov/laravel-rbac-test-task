<?php

namespace Tests\Feature;

use App\Events\AccessChanged;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_demo_data_and_logs_every_assignment(): void
    {
        $this->seed();

        $this->assertDatabaseCount('permissions', 8);
        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('access_logs', 26);
    }

    public function test_seeding_again_changes_nothing(): void
    {
        $this->seed();
        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $role = $admin->roles()->firstOrFail();
        $this->deleteJson("/api/users/{$admin->id}/roles/{$role->id}")->assertNoContent();

        $this->seed();

        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseMissing('role_user', ['user_id' => $admin->id, 'role_id' => $role->id]);
    }

    public function test_a_seed_that_fails_halfway_leaves_nothing_behind(): void
    {
        // Fails on the first assignment: by then all permissions and the first
        // role are already inserted.
        Event::listen(AccessChanged::class, function (): void {
            $this->assertDatabaseCount('permissions', 8);

            throw new RuntimeException('Interrupted.');
        });

        try {
            $this->seed();
            $this->fail('The exception should have been rethrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Interrupted.', $e->getMessage());
        }

        $this->assertDatabaseEmpty('permissions');
        $this->assertDatabaseEmpty('roles');
        $this->assertDatabaseEmpty('access_logs');
    }
}
