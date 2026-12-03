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
        Gate::define('manage-library', fn (User $user) => in_array($user->role, User::MANAGEMENT_ROLES, true));
        Gate::define('view-member-portal', fn (User $user) => $user->role === 'member' && $user->member_id !== null);
        Gate::define('administer-library', fn (User $user) => $user->role === 'admin');
    }
}
