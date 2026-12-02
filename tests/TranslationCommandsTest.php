<?php

namespace Rdosgroup\GptTranslate\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\File;
use OpenAI\Contracts\ClientContract;
use OpenAI\Responses\Responses\CreateResponse;
use OpenAI\Testing\ClientFake;
use OpenAI\Testing\Enums\OverrideStrategy;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Rdosgroup\GptTranslate\TranslateProvider;

class TranslationCommandsTest extends TestCase
{
    private string $directory;

    protected function getPackageProviders($app): array
    {
        return [TranslateProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/gpt-translate-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->directory);
        $this->app->useLangPath($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_provider_builds_the_sdk_client_from_laravel_config(): void
    {
        config(['openai.api_key' => 'test']);
        self::assertInstanceOf(\OpenAI\Client::class, $this->app->make('openai'));
    }

    public function test_provider_reuses_a_client_supplied_by_the_application(): void
    {
        $client = new ClientFake();
        $this->app->instance(ClientContract::class, $client);

        self::assertSame($client, $this->app->make('openai'));
    }

    public function test_translate_uses_responses_and_preserves_existing_catalog_keys(): void
    {
        file_put_contents(lang_path('fr.json'), '{"greeting":"Bonjour :name","edited":"Édité","other":"Oui"}');
        file_put_contents(lang_path('en.json'), '{"edited":"Manual","other":"Yes"}');
        config(['gpt-translate.default_context' => 'Storefront', 'gpt-translate.exclude_words' => ['Acme']]);

        $response = CreateResponse::fake(['output' => [[
            'type' => 'message', 'id' => 'msg_progress', 'status' => 'completed', 'role' => 'assistant', 'phase' => 'commentary',
            'content' => [['type' => 'output_text', 'text' => 'Translating...', 'annotations' => []]],
        ], [
            'phase' => 'final_answer', 'type' => 'message', 'id' => 'msg_test', 'status' => 'completed', 'role' => 'assistant',
            'content' => [['type' => 'output_text', 'text' => 'Hello :name', 'annotations' => []]],
        ]]], strategy: OverrideStrategy::Replace);
        $history = [];
        $handler = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($response->toArray(), JSON_THROW_ON_ERROR)),
        ]));
        $handler->push(Middleware::history($history));
        $this->app->instance('openai', \OpenAI::factory()->withApiKey('test')->withHttpClient(new Client(['handler' => $handler]))->make());

        $options = ['--origin' => 'fr', '--lang' => 'en', '--model' => 'selected-model'];
        $this->artisan('translate:lang', $options)->assertSuccessful();
        $this->artisan('translate:lang', $options)->assertSuccessful();

        self::assertCount(1, $history);
        $request = $history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/v1/responses', $request->getUri()->getPath());
        $body = json_decode($request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Bonjour :name', $body['input']);
        self::assertSame('selected-model', $body['model']);
        self::assertFalse($body['store']);
        self::assertStringContainsString('from french to english', $body['instructions']);
        self::assertStringContainsString('Storefront', $body['instructions']);
        self::assertStringContainsString("'Acme'", $body['instructions']);
        self::assertSame(['edited' => 'Manual', 'other' => 'Yes', 'greeting' => 'Hello :name'], json_decode(file_get_contents(lang_path('en.json')), true));
    }

    public function test_model_configuration_without_publishing_and_path_override(): void
    {
        self::assertSame('gpt-6-luna', config('gpt-translate.model'));
        config(['gpt-translate.model' => 'configured-model']);
        $subdir = lang_path('vendor');
        File::makeDirectory($subdir);
        file_put_contents($subdir.'/en.json', '{"Hello":"Hello"}');
        $fake = $this->app->instance('openai', new ClientFake([CreateResponse::fake()]));

        $this->artisan('translate:lang', ['--path' => $subdir])->assertSuccessful();
        $fake->responses()->assertSent(fn ($method, $args) => $method === 'create' && $args['model'] === 'configured-model');
        self::assertFileExists($subdir.'/es.json');
        self::assertFileDoesNotExist(lang_path('es.json'));
    }

    public static function failedResponses(): array
    {
        return [
            'incomplete' => [CreateResponse::fake(['status' => 'incomplete'])],
            'no output text' => [CreateResponse::fake(['output' => []], strategy: OverrideStrategy::Replace)],
            'changed placeholder' => [CreateResponse::fake()],
            'client exception' => [new \RuntimeException('Rate limit exceeded')],
        ];
    }

    #[DataProvider('failedResponses')]
    public function test_failed_translation_leaves_destination_intact($response): void
    {
        file_put_contents(lang_path('en.json'), '{"Hello":"Hello :name"}');
        $original = '{"Edited":"Manual"}';
        file_put_contents(lang_path('es.json'), $original);
        $this->app->instance('openai', new ClientFake([$response]));

        $this->artisan('translate:lang')->assertFailed();
        self::assertSame($original, file_get_contents(lang_path('es.json')));
    }

    public function test_invalid_json_fails_before_requesting_translations(): void
    {
        file_put_contents(lang_path('en.json'), '{"new":"New"}');
        file_put_contents(lang_path('es.json'), '{broken');
        $fake = $this->app->instance('openai', new ClientFake());

        $this->artisan('translate:lang')->assertFailed();
        $fake->assertNothingSent();
        self::assertSame('{broken', file_get_contents(lang_path('es.json')));
    }

    public function test_make_adds_discovered_keys_and_preserves_manual_values(): void
    {
        $this->app->useAppPath($this->directory);
        file_put_contents(app_path('Example.php'), "<?php __('Save'); __('New'); __('0');");
        file_put_contents(lang_path('en.json'), '{"Save":"Save changes","Other":"New"}');

        $this->artisan('translate:make')->assertSuccessful();
        $strings = json_decode(file_get_contents(lang_path('en.json')), true);
        self::assertSame('Save changes', $strings['Save']);
        self::assertSame('New', $strings['New']);
        self::assertSame('0', $strings['0']);
    }
}
