<?php

namespace App\Providers;

use App\Services\Ai\DeepSeekClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DeepSeekClient::class, fn () => DeepSeekClient::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
