<?php

namespace App\Providers;

use App\DevSeed\SyntheticDataGuard;
use App\Models\Model;
use App\Services\Slack\KosBot;
use App\Services\Slack\Slack;
use GuzzleHttp\Client;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use JeroenNoten\LaravelAdminLte\Events\BuildingMenu;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    public function boot(): void
    {
        $this->app->singleton(Slack::class, function () {
            return new Slack(
                config('services.slack.oauth_token'),
                new Client(['base_uri' => 'https://slack.com/api/']),
            );
        });

        $this->app->singleton(KosBot::class, function () {
            return new KosBot(app(Slack::class));
        });

        // The API allows 60 requests a minute per token user, or per IP address
        // (bootstrap/app.php applies it with throttleApi()).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Record ids in URLs are numbers: /users/abc is "not found", before any controller runs.
        Route::patterns(array_fill_keys([
            'auth_id', 'form', 'form_submission', 'form_submission_outbox', 'gatekeeper', 'id', 'key',
            'member', 'request_id', 'role', 'skill_id', 'team', 'team_id', 'user', 'user_id',
        ], '[0-9]+'));

        $this->bootAuth();
        $this->bootDevelopmentMenu();
    }

    // The synthetic data tools join the DEVELOPMENT menu section (config/adminlte.php) only where
    // the synthetic data guard's environment checks pass, so production never lists them.
    public function bootDevelopmentMenu(): void
    {
        if (! SyntheticDataGuard::environmentAllows()) {
            return;
        }
        Event::listen(BuildingMenu::class, function (BuildingMenu $event) {
            $event->menu->add(
                ['text' => 'Generate data', 'url' => '/dev/generate', 'icon' => 'fas fa-seedling fa-fw', 'can' => 'dev-tools'],
                ['text' => 'Roll back data', 'url' => '/dev/rollback', 'icon' => 'fas fa-history fa-fw', 'can' => 'dev-tools'],
            );
        });
    }

    public function register(): void
    {
        //
    }

    public function bootAuth(): void
    {
        Gate::policy(Model::class, 'App\Policies\ModelPolicy');

        // if superuser, disregard all other gates
        // Superusers pass every check, except the watchdog's: a watchdog-protected report or the
        // watchdog itself needs the permission through a role, like everyone else (superusers who
        // aren't on the Board don't get more than the Board).
        Gate::before(function ($user, $ability) {
            if ($user->is_superuser() && ! str_starts_with($ability, 'watchdog-')) {
                return true;
            }
        });

        Gate::define('manage-roles', function ($user) {
            return Auth::user()->is_allowed('roles', 'manage');
        });

        Gate::define('manage-keys', function ($user) {
            return Auth::user()->is_allowed('keys', 'manage');
        });

        Gate::define('manage-users', function ($user) {
            return Auth::user()->is_allowed('users', 'manage');
        });

        Gate::define('manage-teams', function ($user) {
            return Auth::user()->is_allowed('teams', 'manage');
        });

        Gate::define('manage-gatekeepers', function ($user) {
            return Auth::user()->is_allowed('gatekeepers', 'manage');
        });

        Gate::define('manage-reports', function ($user) {
            return Auth::user()->is_allowed('reports', 'manage');
        });

        // reports:all gives every report
        Gate::define('view-user-reports', function ($user) {
            return $user->can_view_report('users');
        });

        Gate::define('view-gatekeeper-reports', function ($user) {
            return $user->can_view_report('gatekeepers');
        });

        // Watchdog-protected: every run is logged in the watchdog (no superuser shortcut, above)
        Gate::define('watchdog-member-activity-report', function ($user) {
            return $user->can_view_report('member-activity');
        });

        Gate::define('watchdog-view-log', function ($user) {
            return $user->is_allowed('watchdog', 'view');
        });

        Gate::define('manage-users-keys', function ($user) {
            if (Auth::user()->is_allowed('users', 'manage')) {
                return true;
            }
            if (Auth::user()->is_allowed('keys', 'manage')) {
                return true;
            }
        });

        // Returns true if user holds any of the manage- roles
        // Developer tools (the DEVELOPMENT menu, /devinfo): a role permission, so developers can be
        // given them without being made superusers.
        Gate::define('dev-tools', function ($user) {
            return $user->is_allowed('dev', 'tools');
        });

        Gate::define('does-admin', function ($user) {
            if (Auth::user()->is_allowed('roles', 'manage')) {
                return true;
            }
            if (Auth::user()->is_allowed('keys', 'manage')) {
                return true;
            }
            if (Auth::user()->is_allowed('users', 'manage')) {
                return true;
            }
            if (Auth::user()->is_allowed('teams', 'manage')) {
                return true;
            }
            if (Auth::user()->is_allowed('gatekeepers', 'manage')) {
                return true;
            }
            if (Auth::user()->is_allowed('reports', 'manage')) {
                return true;
            }

            return false;
        });

        //
    }
}
