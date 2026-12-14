<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EffectivePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_combines_direct_and_inherited_permissions_without_duplicates(): void
    {
        [$view, $create, $delete, $unrelated] = Permission::factory()->count(4)->sequence(
            ['name' => 'orders.view'],
            ['name' => 'orders.create'],
            ['name' => 'orders.delete'],
            ['name' => 'team.manage'],
        )->create();

        $manager = Role::factory()->create(['name' => 'manager']);
        $manager->permissions()->attach([$view->id, $create->id]);

        $user = User::factory()->create();
        $user->roles()->attach($manager);
        $user->permissions()->attach([$view->id, $delete->id]);

        $effective = $user->effectivePermissions();

        // Sorted by name; orders.view is held both ways but listed once.
        $this->assertSame(['orders.create', 'orders.delete', 'orders.view'], $effective->pluck('name')->all());

        $byName = $effective->keyBy('name');

        $this->assertFalse($byName['orders.create']->is_direct);
        $this->assertSame(['manager'], $byName['orders.create']->roles->pluck('name')->all());

        $this->assertTrue($byName['orders.delete']->is_direct);
        $this->assertSame([], $byName['orders.delete']->roles->pluck('name')->all());

        $this->assertTrue($byName['orders.view']->is_direct);
        $this->assertSame(['manager'], $byName['orders.view']->roles->pluck('name')->all());
    }

    public function test_it_reports_every_role_of_the_user_that_grants_a_permission(): void
    {
        $permission = Permission::factory()->create();
        $manager = Role::factory()->create(['name' => 'manager']);
        $operator = Role::factory()->create(['name' => 'operator']);
        $manager->permissions()->attach($permission);
        $operator->permissions()->attach($permission);

        $user = User::factory()->create();
        $user->roles()->attach([$manager->id, $operator->id]);

        $this->assertSame(
            ['manager', 'operator'],
            $user->effectivePermissions()->sole()->roles->pluck('name')->all(),
        );
    }

    public function test_it_does_not_leak_other_users_roles_or_permissions(): void
    {
        $permission = Permission::factory()->create();
        $mine = Role::factory()->create(['name' => 'mine']);
        $theirs = Role::factory()->create(['name' => 'theirs']);
        $mine->permissions()->attach($permission);
        $theirs->permissions()->attach($permission);

        $me = User::factory()->create();
        $me->roles()->attach($mine);

        $other = User::factory()->create();
        $other->roles()->attach($theirs);
        $other->permissions()->attach($permission);

        $effective = $me->effectivePermissions()->sole();

        // "theirs" also includes the permission, but I do not hold that role,
        // and the other user's direct grant is not mine either.
        $this->assertSame(['mine'], $effective->roles->pluck('name')->all());
        $this->assertFalse($effective->is_direct);
    }

    public function test_a_user_without_roles_and_permissions_has_no_effective_permissions(): void
    {
        Role::factory()->create()->permissions()->attach(Permission::factory()->create());

        $this->assertCount(0, User::factory()->create()->effectivePermissions());
    }

    public function test_it_runs_two_queries_regardless_of_the_number_of_roles(): void
    {
        $user = User::factory()->create();

        foreach (Role::factory()->count(5)->create() as $role) {
            $role->permissions()->attach(Permission::factory()->count(3)->create());
            $user->roles()->attach($role);
        }

        $queries = $this->countQueries(fn () => $this->assertCount(15, $user->effectivePermissions()));

        $this->assertSame(2, $queries);
    }

    public function test_has_permission_covers_direct_and_inherited_permissions(): void
    {
        [$direct, $inherited] = Permission::factory()->count(3)->sequence(
            ['name' => 'orders.delete'],
            ['name' => 'orders.view'],
            ['name' => 'team.manage'],
        )->create();

        $role = Role::factory()->create();
        $role->permissions()->attach($inherited);

        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->permissions()->attach($direct);

        $this->assertTrue($user->hasPermission('orders.delete'));
        $this->assertTrue($user->hasPermission('orders.view'));
        $this->assertFalse($user->hasPermission('team.manage'));
        $this->assertFalse($user->hasPermission('no.such.permission'));
    }

    public function test_has_role(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::factory()->create(['name' => 'manager']));
        Role::factory()->create(['name' => 'admin']);

        $this->assertTrue($user->hasRole('manager'));
        $this->assertFalse($user->hasRole('admin'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namesThatOnlyLookAlike(): array
    {
        return [
            'another case' => ['ORDERS.VIEW'],
            'an accent' => ["orders.vi\u{00E9}w"],
            'a trailing space' => ['orders.view '],
        ];
    }

    #[DataProvider('namesThatOnlyLookAlike')]
    public function test_a_name_that_only_looks_alike_is_not_the_permission(string $lookalike): void
    {
        // MySQL's default collation calls these equal to "orders.view", and
        // SQLite does not. A check for access has to give one answer on both.
        $user = User::factory()->create();
        $user->permissions()->attach(Permission::factory()->create(['name' => 'orders.view']));

        $this->assertTrue($user->hasPermission('orders.view'));
        $this->assertFalse($user->hasPermission($lookalike));
        $this->assertFalse($user->can($lookalike));
    }

    public function test_a_name_that_only_looks_alike_is_not_the_role(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::factory()->create(['name' => 'manager']));

        $this->assertTrue($user->hasRole('manager'));
        $this->assertFalse($user->hasRole('Manager'));
        $this->assertFalse($user->hasRole('manager '));
    }

    public function test_permissions_work_with_laravel_authorization(): void
    {
        $permission = Permission::factory()->create(['name' => 'orders.view']);
        $user = User::factory()->create();

        $this->assertFalse($user->can('orders.view'));

        $user->permissions()->attach($permission);

        $this->assertTrue($user->can('orders.view'));
        $this->assertFalse($user->can('orders.delete'));
    }
}
