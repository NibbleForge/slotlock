<?php

namespace App\Providers;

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
        foreach (['DB_CONNECTION', 'MONGODB_URI', 'MONGODB_DATABASE', 'REDIS_HOST', 'CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER'] as $var) {
            if (empty($_ENV[$var] ?? getenv($var))) {
                fwrite(STDERR, "Missing required variable: {$var}\n");
                exit(1);
            }
        }
    }
}
