<?php

namespace Rdosgroup\GptTranslate;

use Illuminate\Support\Facades\File;
use JsonException;
use UnexpectedValueException;

/** @internal */
final class TranslationFile
{
    public static function read(string $file): array
    {
        try {
            $strings = json_decode(File::get($file), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedValueException("Invalid JSON in {$file}: ".$e->getMessage(), previous: $e);
        }

        // Earlier releases encoded sequential numeric keys (and empty catalogs) as lists.
        if (!is_object($strings) && !is_array($strings)) {
            throw new UnexpectedValueException("Expected a JSON object in {$file}.");
        }
        foreach ($strings as $value) {
            if (!is_string($value)) {
                throw new UnexpectedValueException("Expected string translation values in {$file}.");
            }
        }

        return (array) $strings;
    }

    public static function write(string $file, array $strings): int
    {
        $json = json_encode((object) $strings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        File::ensureDirectoryExists(dirname($file));
        $mode = file_exists($file) ? (fileperms($file) & 0777) : (0666 & ~umask());
        File::replace($file, $json, $mode);

        return strlen($json);
    }
}
