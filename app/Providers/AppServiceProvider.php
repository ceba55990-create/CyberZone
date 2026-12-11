<?php

namespace App\Providers;

use App\Models\User;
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
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            if (in_array($ability, ['update', 'delete'], true) && ($arguments[0] ?? null) instanceof User) {
                return null;
            }

            return $user->hasRole('admin') ? true : null;
        });

        Gate::define('viewStats', fn (User $user): bool => $user->hasRole('admin'));
    }
}
