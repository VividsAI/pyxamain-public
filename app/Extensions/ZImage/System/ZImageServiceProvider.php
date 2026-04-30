<?php

declare(strict_types=1);

namespace App\Extensions\ZImage\System;

use App\Extensions\ZImage\System\Http\Controllers\ZImageCheckStatusController;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ZImageServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(Kernel $kernel): void
    {
        $this->registerTranslations()
            ->registerViews()
            ->registerRoutes();
    }

    protected function registerTranslations(): static
    {
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'pyxal');

        return $this;
    }

    public function registerViews(): static
    {
        $this->loadViewsFrom([__DIR__ . '/../resources/views'], 'pyxal');

        return $this;
    }

    private function registerRoutes(): void
    {
        $this->router()
            ->group([
                'middleware' => ['web', 'auth'],
            ], function (Router $router) {
                $router
                    ->middleware(['auth'])
                    ->name('dashboard.pyxal.check-status')
                    ->get('dashboard/pyxal/check-status', ZImageCheckStatusController::class);
            });
    }

    private function router(): Router|Route
    {
        return $this->app['router'];
    }
}

