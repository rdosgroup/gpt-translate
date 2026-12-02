<?php

namespace Rdosgroup\GptTranslate;

use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Responses\Output\OutputMessage;
use OpenAI\Responses\Responses\Output\OutputMessageContentOutputText;
use RuntimeException;

class OpenaiService
{
    public function translate_file($path = null, $origin = 'en', $lang = 'es', $context = '', $model = null)
    {
        $path ??= lang_path();
        $source = TranslationFile::read("$path/$origin.json");
        $destination = "$path/$lang.json";
        $existing = is_file($destination) ? TranslationFile::read($destination) : [];
        $translations = [];
        foreach (array_diff_key($source, $existing) as $key => $string) {
            $translations[$key] = $string === '' ? '' : $this->translate_string($string, $origin, $lang, $context, $model);
        }

        return TranslationFile::write($destination, $existing + $translations);
    }

    public function translate_string($string = '', $origin = 'en', $lang = 'es', $context = '', $model = null)
    {
        $result = OpenAI::responses()->create([
            'model' => $model ?? config('gpt-translate.model'),
            'instructions' => $this->prompt_system($context)."\n".$this->prompt_header($origin, $lang),
            'input' => $string,
            'store' => false,
        ]);

        if ($result->status !== 'completed') {
            throw new RuntimeException("OpenAI translation did not complete (status: {$result->status}).");
        }

        $translation = '';
        foreach ($result->output as $message) {
            if (!$message instanceof OutputMessage || $message->phase === 'commentary') {
                continue;
            }
            foreach ($message->content as $part) {
                if (!$part instanceof OutputMessageContentOutputText || $message->status !== 'completed') {
                    throw new RuntimeException('OpenAI returned no complete translation.');
                }
                $translation .= $part->text;
            }
        }
        if (trim($translation) === '') {
            throw new RuntimeException('OpenAI returned no translation text.');
        }

        return $this->sync_vars($string, $translation);
    }

    public function prompt_system($context = '')
    {
        if($context != '') {
            return "You are a translator. Your job is to translate the following text into the specified language, using the given context: $context. \nPlease ensure that the case (upper/lower), spaces, and special characters remain unchanged during the translation.";
        } else {
            return "You are a translator. Your job is to translate the following text to the language specified in the prompt. \nPlease ensure that the case (upper/lower), spaces, and special characters remain unchanged during the translation.";
        }
    }

    public function prompt_header($origin = 'en', $lang = 'es')
    {
        $languages = ['en' => 'english', 'es' => 'spanish', 'fr' => 'french', 'de' => 'german', 'it' => 'italian', 'pt' => 'portuguese'];
        $str_origin = $languages[$origin] ?? $origin;
        $str_lang = $languages[$lang] ?? $lang;

        return "Translate the following text from $str_origin to $str_lang, ensuring you return only the translated content without added quotes or any other extraneous details. Importantly, any word prefixed with the symbol ':' should remain unchanged";
    }

    public function sync_vars($str1, $str2)
    {
        preg_match_all('/:\w+/u', $str1, $source);
        preg_match_all('/:\w+/u', $str2, $translated);
        sort($source[0]);
        sort($translated[0]);

        if ($source[0] !== $translated[0]) {
            throw new RuntimeException('OpenAI changed a translation placeholder.');
        }

        return $str2;
    }
}
