<?php

namespace Rdosgroup\GptTranslate\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Rdosgroup\GptTranslate\OpenaiService;

class TranslateLang extends Command
{

    /**
     * The console command name.
     *
     * @var string
     */
    protected $signature = 'translate:lang {--origin=} {--lang=} {--context=} {--model=} {--exclude=} {--path=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Translate a json file with all strings to translate to a given language';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $this->info('Starting translation at ' . Carbon::now()->toDateTimeString());
        $this->info('Processing... Please wait.');
        try {
            $context = $this->option('context') ?? config('gpt-translate.default_context') ?? '';
            $model = $this->option('model');
            $exclude = $this->option('exclude') ?? config('gpt-translate.exclude_words', '');
            $exclude = is_array($exclude) ? $exclude : explode(',', (string) $exclude);
            $exclude = array_filter(array_map('trim', $exclude), fn ($word) => $word !== '');
            if (!empty($exclude)) {
                $excludeText = "IMPORTANT: Never translate the following words or phrases: '" . implode("', '", $exclude) . "'. These should always remain in their original form.";
                $context .= "\n\n" . $excludeText;
            }
            $path = $this->option('path') ?? lang_path();
            $service = new OpenaiService();
            $service->translate_file($path, $this->option('origin') ?? "en", $this->option('lang') ?? "es", $context, $model);
            $this->info('File translated successfully');
            $this->info('Translation finished at ' . Carbon::now()->toDateTimeString());
        } catch (\Throwable $th) {
            $this->error($th->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
