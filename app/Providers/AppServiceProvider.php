<?php

namespace App\Providers;

use App\Enums\UserRole;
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
        // Templates, function weights and standards.
        Gate::define('administer', fn (User $user) => $user->isAdmin());

        // The office-wide views: every form, in every unit.
        Gate::define('monitor', fn (User $user) => $user->atLeast(UserRole::Management) || $user->isPmt());

        // The Performance Management Team: reads every form and rating, changes nothing.
        Gate::define('pmt', fn (User $user) => $user->isPmt());

        // The Summary List of Individual Performance Ratings: whoever reviews a unit, and the PMT.
        Gate::define('ratings', fn (User $user) => $user->atLeast(UserRole::UnitHead) || $user->isPmt());

        // Reviewing the forms of the people who report to you.
        Gate::define('review', fn (User $user) => $user->atLeast(UserRole::UnitHead));
    }
}
