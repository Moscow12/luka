<?php

namespace App\Providers;

use App\Models\departments;
use App\Models\Employee;
use App\Models\User;
use App\Observers\DepartmentChatObserver;
use App\Observers\EmployeeChatObserver;
use App\Services\Leave\LeaveApprovalChain;
use App\Support\RecordUsage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One leave approval chain per request: its level and approver lookups are cached
        $this->app->scoped(LeaveApprovalChain::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Department chat channels follow HR records
        Employee::observe(EmployeeChatObserver::class);
        departments::observe(DepartmentChatObserver::class);

        // Employee of the Year ballot submissions: 5 a minute per user (per IP if signed out).
        // Ballots are submitted through a Livewire action, which applies this limiter itself.
        RateLimiter::for('staff-award-vote', function (Request $request) {
            $userId = $request->user()?->id;

            return Limit::perMinute(5)->by($userId ? 'user:'.$userId : 'ip:'.$request->ip());
        });

        // Super admin bypasses all authorization checks
        Gate::before(function (User $user, string $ability) {
            if ($user->isSuperAdmin()) {
                return true;
            }

            return null; // Fall through to normal permission checks
        });

        // The "is this record in use" map is built from foreign keys, which migrations change
        Event::listen(MigrationsEnded::class, fn () => RecordUsage::flush());

        // Without this gate the log viewer is open to everyone outside production
        Gate::define('viewLogViewer', fn (User $user) => $user->can('manage-error-logs'));

        // Deleting log files destroys evidence: super admins only (allowed by Gate::before above)
        Gate::define('deleteLogFile', fn (User $user) => false);
        Gate::define('deleteLogFolder', fn (User $user) => false);
    }
}
