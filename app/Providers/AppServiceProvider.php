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
        Gate::before(function (User $user, string $ability, array $arguments = []): ?bool {
            if (! $user->is_active) {
                return false;
            }

            $target = $arguments[0] ?? null;
            if ($target) {
                $policy = Gate::getPolicyFor($target);
                if ($policy && method_exists($policy, $ability)) {
                    return null;
                }
            }

            if (Gate::has($ability)) {
                return null;
            }

            if ($user->isAgremiado()) {
                return false;
            }

            return null;
        });
    }
}
