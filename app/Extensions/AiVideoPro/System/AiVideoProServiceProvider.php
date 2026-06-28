<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System;

use App\Extensions\AiVideoPro\System\Http\Controllers\AiVideoProController;
use App\Extensions\AiVideoPro\System\Http\Controllers\FalAISettingController;
use App\Extensions\AiVideoPro\System\Http\Controllers\GeminiOmniAudioController;
use App\Extensions\AiVideoPro\System\Http\Controllers\GeminiOmniCharacterController;
use App\Http\Middleware\CheckTemplateTypeAndPlan;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AiVideoProServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(Kernel $kernel): void
    {
        $this->registerTranslations()
            ->registerViews()
            ->registerRoutes()
            ->registerMigrations();
    }

    protected function registerTranslations(): static
    {
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'ai-video-pro');

        return $this;
    }

    public function registerViews(): static
    {
        $this->loadViewsFrom([__DIR__ . '/../resources/views'], 'ai-video-pro');

        return $this;
    }

    public function registerMigrations(): static
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        return $this;
    }

    private function registerRoutes(): static
    {
        $this->router()
            ->group([
                'middleware' => ['web', 'auth'],
            ], function (Router $router) {
                $router
                    ->prefix('dashboard')
                    ->name('dashboard.')
                    ->group(function (Router $router) {
                        $router->prefix('user')
                            ->name('user.')
                            ->group(function (Router $router) {
                                $router->get('ai-video-pro', [AiVideoProController::class, 'index'])
                                    ->name('ai-video-pro.index')
                                    ->middleware(CheckTemplateTypeAndPlan::class);
                                $router->post('ai-video-pro', [AiVideoProController::class, 'store'])->name('ai-video-pro.store');
                                $router->post('ai-video-pro/validate-audio', [AiVideoProController::class, 'validateAudioDuration'])->name('ai-video-pro.validate-audio');
                                $router->post('ai-video-pro/validate-kling-ai-avatar-audio', [AiVideoProController::class, 'validateKlingAiAvatarAudio'])->name('ai-video-pro.validate-kling-ai-avatar-audio');
                                $router->post('ai-video-pro/validate-video', [AiVideoProController::class, 'validateVideoDuration'])->name('ai-video-pro.validate-video');
                                $router->post('ai-video-pro/validate-kling-motion-ref-video', [AiVideoProController::class, 'validateKlingMotionRefVideo'])->name('ai-video-pro.validate-kling-motion-ref-video');
                                $router->get('ai-video-pro/create', [AiVideoProController::class, 'create'])->name('ai-video-pro.create');
                                $router->get('ai-video-pro/{ai_video_pro}/edit', [AiVideoProController::class, 'edit'])->name('ai-video-pro.edit');
                                $router->put('ai-video-pro/{ai_video_pro}', [AiVideoProController::class, 'update'])->name('ai-video-pro.update');
                                $router->get('ai-video-pro-delete/{id}', [AiVideoProController::class, 'delete'])->name('ai-video-pro.delete');
                                $router->get('ai-video-pro-check', [AiVideoProController::class, 'checkVideoStatus'])->name('ai-video-pro.check');
                                $router->get('ai-video-pro-download/{id}', [AiVideoProController::class, 'downloadVideo'])->name('ai-video-pro.download');
                                $router->get('ai-video-pro/gemini-omni-audio', [GeminiOmniAudioController::class, 'index'])->name('ai-video-pro.gemini-omni-audio.index');
                                $router->post('ai-video-pro/gemini-omni-audio', [GeminiOmniAudioController::class, 'store'])->name('ai-video-pro.gemini-omni-audio.store');
                                $router->delete('ai-video-pro/gemini-omni-audio/{id}', [GeminiOmniAudioController::class, 'destroy'])->name('ai-video-pro.gemini-omni-audio.destroy');
                                $router->get('ai-video-pro/gemini-omni-character', [GeminiOmniCharacterController::class, 'index'])->name('ai-video-pro.gemini-omni-character.index');
                                $router->post('ai-video-pro/gemini-omni-character', [GeminiOmniCharacterController::class, 'store'])->name('ai-video-pro.gemini-omni-character.store');
                                $router->delete('ai-video-pro/gemini-omni-character/{id}', [GeminiOmniCharacterController::class, 'destroy'])->name('ai-video-pro.gemini-omni-character.destroy');
                            });

                        $router->controller(FalAISettingController::class)
                            ->prefix('admin/settings')
                            ->middleware('admin')
                            ->name('admin.settings.')
                            ->group(function (Router $router) {
                                $router->get('fal-ai', 'index')->name('fal-ai');
                                $router->post('fal-ai', 'update')->name('fal-ai.update');
                            });
                    });
            });

        return $this;
    }

    private function router(): Router|Route
    {
        return $this->app['router'];
    }
}
