<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        Gate::define('reset-user-password', function (User $user) {
            $roles = $user->roles->pluck('name')->map(fn ($name) => strtolower($name));

            return $roles->contains('super')
                || ($roles->contains('admin') && $user->can('user_access'));
        });
    }
}
