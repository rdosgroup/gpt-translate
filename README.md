# GPT-Translate for Laravel

Generate Laravel JSON language files from strings in PHP, Blade, Vue, JavaScript and TypeScript. Translate missing entries with the OpenAI Responses API while keeping existing keys and translations.

## Installation

Version 2 requires PHP 8.3 or later in the 8.x series and Laravel 12.70+ (12.x) or 13.x. Laravel discovers the service provider automatically.

```bash
composer require rdosgroup/gpt-translate:^2.0
```

Set `OPENAI_API_KEY` in the consuming application's environment to enable translation. Generating a base language file works offline. Applications that use `openai-php/laravel` directly must allow version `^0.22.0`.

## Generate and translate

```bash
php artisan translate:make --lang=en
php artisan translate:lang --origin=en --lang=es
```

The first command scans `app/` and `resources/` for literal strings in `__()`, `@lang()`, `$t()` and `trans()`. It adds new keys to `en.json` in Laravel's configured language directory. The second command reads that file and creates or extends `es.json`. Both commands accept `--path` to choose the directory holding the JSON files.

For example, given `{"welcome": "Hello :name"}` in `en.json`, the Spanish file can contain `{"welcome": "Hola :name"}`. Existing Spanish keys are skipped, including manual edits. To regenerate an individual translation, remove its key from the target file and rerun the command.

## Model and translation settings

The default model is `gpt-6-luna`. Choose another Responses-compatible text model with `GPT_TRANSLATE_MODEL` or with `--model` for one run. Command options take precedence over the corresponding configuration values.

```dotenv
GPT_TRANSLATE_MODEL=gpt-6-luna
GPT_TRANSLATE_DEFAULT_CONTEXT="School administration software"
GPT_TRANSLATE_EXCLUDE_WORDS="MindBox,Laravel"
```

```bash
php artisan translate:lang --origin=en --lang=fr --model=gpt-6-luna \
  --context="A school admissions form" --exclude="MindBox,Laravel" --path=./lang/vendor/admissions
```

Defaults work without publishing configuration. To customize the package configuration in PHP, run:

```bash
php artisan vendor:publish --tag=gpt-translate-config
```

## Upgrading from 1.x

- Update the Composer constraint to `^2.0`. The two Artisan commands, their options and previously published configuration files are supported.
- The default model changed from `gpt-4o` to `gpt-6-luna`. If you set a model explicitly, verify that it supports the Responses API.
- `translate:lang` sends one request per missing nonempty entry with `store: false`. It preserves the source JSON keys even when the text differs from the key.
- API errors, incomplete responses, altered placeholders and invalid JSON now fail the command. The destination file is written after all translations succeed. Direct callers of `OpenaiService` should handle exceptions.
