<?php

namespace App\Providers;

use App\Events\AdminDataUpdated;
use App\Http\Responses\LoginResponse;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('manage-workspace', function (User $user, Workspace $workspace) {
            return $user->hasWorkspaceRole($workspace, 'owner') || $user->hasWorkspaceRole($workspace, 'admin');
        });

        Gate::define('delete-workspace', function (User $user, Workspace $workspace) {
            return $user->hasWorkspaceRole($workspace, 'owner');
        });

        Gate::define('view-workspace', function (User $user, Workspace $workspace) {
            return $user->workspaces->contains($workspace);
        });

        Gate::before(function ($user, $ability) {
            if ($user->isSuperAdmin()) {
                return true;
            }
        });

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            if (app()->runningInConsole()) {
                return;
            }

            if (is_string($event->message) && str_contains($event->message, 'Broadcasting [')) {
                return;
            }

            static $isBroadcasting = false;

            if ($isBroadcasting) {
                return;
            }

            $level = strtoupper($event->level);

            if (in_array($level, ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'])) {
                $isBroadcasting = true;

                try {
                    event(new AdminDataUpdated('log', ['level' => $level]));
                } catch (\Throwable) {
                    // Suppress broadcasting failures to prevent breaking core logging or request lifecycles
                } finally {
                    $isBroadcasting = false;
                }
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }
}
