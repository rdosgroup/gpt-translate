<?php

namespace Rdosgroup\GptTranslate;

use Illuminate\Support\ServiceProvider;
use Rdosgroup\GptTranslate\Console\TranslateLang;
use Rdosgroup\GptTranslate\Console\TranslateMake;

class TranslateProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/gpt-translate.php', 'gpt-translate');
        $this->mergeConfigFrom(__DIR__.'/../config/openai.php', 'openai');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/openai.php' => config_path('openai.php')], 'config');
            $this->publishes([
                __DIR__.'/../config/gpt-translate.php' => config_path('gpt-translate.php'),
            ], ['config', 'gpt-translate-config']);

            $this->commands([TranslateMake::class, TranslateLang::class]);
        }
    }
}
