<?php

namespace Rdosgroup\GptTranslate;

use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\ServiceProvider;
use OpenAI;
use OpenAI\Client;
use OpenAI\Contracts\ClientContract;
use Rdosgroup\GptTranslate\Console\TranslateLang;
use Rdosgroup\GptTranslate\Console\TranslateMake;

class TranslateProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/gpt-translate.php', 'gpt-translate');
        $this->mergeConfigFrom(__DIR__.'/../config/openai.php', 'openai');

        $this->app->singletonIf(ClientContract::class, static function (): ClientContract {
            $apiKey = config('openai.api_key');
            if (!is_string($apiKey) || trim($apiKey) === '') {
                throw new \RuntimeException('Set OPENAI_API_KEY to translate language files.');
            }

            $factory = OpenAI::factory()
                ->withApiKey($apiKey)
                ->withOrganization(config('openai.organization'))
                ->withProject(config('openai.project'))
                ->withHttpClient(new GuzzleClient(['timeout' => config('openai.request_timeout', 30)]));

            $baseUri = config('openai.base_uri');
            if (is_string($baseUri)) {
                $factory->withBaseUri($baseUri);
            }

            return $factory->make();
        });

        foreach (['openai', Client::class] as $alias) {
            if (!$this->app->bound($alias)) {
                $this->app->alias(ClientContract::class, $alias);
            }
        }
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
