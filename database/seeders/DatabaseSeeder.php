<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Demo data: a small print-shop team.
 *
 * Assignments go through AccessManager, exactly like API requests do, so the
 * audit log is filled from the very first run.
 */
class DatabaseSeeder extends Seeder
{
    private const PERMISSIONS = [
        'orders.view' => 'View orders',
        'orders.create' => 'Create orders',
        'orders.update' => 'Edit orders and change their status',
        'orders.delete' => 'Delete orders',
        'products.manage' => 'Configure products and price calculation',
        'warehouse.view' => 'View stock levels',
        'warehouse.manage' => 'Adjust stock levels',
        'team.manage' => 'Invite team members and manage their access',
    ];

    private const ROLES = [
        'admin' => [
            'description' => 'Full access',
            'permissions' => ['orders.view', 'orders.create', 'orders.update', 'orders.delete', 'products.manage', 'warehouse.view', 'warehouse.manage', 'team.manage'],
        ],
        'manager' => [
            'description' => 'Takes orders and maintains the product catalogue',
            'permissions' => ['orders.view', 'orders.create', 'orders.update', 'products.manage', 'warehouse.view'],
        ],
        'operator' => [
            'description' => 'Fulfils orders on the production floor',
            'permissions' => ['orders.view', 'orders.update', 'warehouse.view', 'warehouse.manage'],
        ],
    ];

    /**
     * Each user illustrates a different case of how permissions add up.
     */
    private const USERS = [
        // Everything through a single role.
        ['name' => 'Olena Admin', 'email' => 'admin@example.com', 'roles' => ['admin'], 'permissions' => []],
        // A role plus one extra permission granted directly.
        ['name' => 'Taras Manager', 'email' => 'manager@example.com', 'roles' => ['manager'], 'permissions' => ['team.manage']],
        // The same permission both directly and through a role.
        ['name' => 'Iryna Operator', 'email' => 'operator@example.com', 'roles' => ['operator'], 'permissions' => ['orders.view']],
        // Two roles that overlap.
        ['name' => 'Andrii Lead', 'email' => 'lead@example.com', 'roles' => ['manager', 'operator'], 'permissions' => []],
        // No roles, direct permissions only.
        ['name' => 'Sofiia Freelancer', 'email' => 'freelancer@example.com', 'roles' => [], 'permissions' => ['orders.view', 'orders.create']],
        // Neither roles nor permissions.
        ['name' => 'Maksym Newcomer', 'email' => 'newcomer@example.com', 'roles' => [], 'permissions' => []],
    ];

    public function run(AccessManager $access): void
    {
        // All or nothing. Without the transaction a seed that is interrupted
        // halfway would leave a database that either fails on the next start
        // (roles exist, users do not) or looks seeded and never gets the rest.
        DB::transaction(function () use ($access): void {
            // Seed an empty database only. Running the seeder again must not bring
            // back demo assignments that were deliberately revoked through the API.
            if (User::query()->exists()) {
                $this->command?->warn('The database already has users, demo data was not seeded again. Run "php artisan migrate:fresh --seed" to start over.');

                return;
            }

            /** @var Collection<string, int> $permissionIds permission name => id */
            $permissionIds = collect(self::PERMISSIONS)->map(
                fn (string $description, string $name): int => Permission::query()
                    ->create(['name' => $name, 'description' => $description])->id,
            );

            /** @var Collection<string, int> $roleIds role name => id */
            $roleIds = collect(self::ROLES)->map(function (array $definition, string $name) use ($access, $permissionIds): int {
                $role = Role::query()->create(['name' => $name, 'description' => $definition['description']]);

                $access->grant($role->permissions(), $permissionIds->only($definition['permissions'])->values()->all());

                return $role->id;
            });

            foreach (self::USERS as $definition) {
                $user = User::query()->create([
                    'name' => $definition['name'],
                    'email' => $definition['email'],
                    'password' => 'password',
                ]);

                $access->grant($user->roles(), $roleIds->only($definition['roles'])->values()->all());
                $access->grant($user->permissions(), $permissionIds->only($definition['permissions'])->values()->all());
            }
        });
    }
}
