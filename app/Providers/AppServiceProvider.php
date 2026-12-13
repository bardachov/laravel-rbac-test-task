<?php

namespace App\Providers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Outside production, turn silent Eloquent mistakes into exceptions:
        // lazy loading a relation (the N+1 problem), mass-assigning an attribute
        // that is not fillable, reading an attribute that was not selected.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Store short aliases instead of class names in polymorphic *_type
        // columns (access_logs), so the data survives renaming or moving a model.
        Relation::enforceMorphMap([
            'user' => User::class,
            'role' => Role::class,
            'permission' => Permission::class,
        ]);

        // Plug our permissions into Laravel's own authorization layer, so that
        // $user->can('orders.view'), the `can:orders.view` route middleware and
        // policies all understand them. Returning null (not false) lets regular
        // gates and policies still have their say.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ?: null);
    }
}
