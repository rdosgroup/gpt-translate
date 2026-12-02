<?php

return [
    'model' => env('GPT_TRANSLATE_MODEL', 'gpt-6-luna'),
    'default_context' => env('GPT_TRANSLATE_DEFAULT_CONTEXT', ''),
    'exclude_words' => env('GPT_TRANSLATE_EXCLUDE_WORDS', ''),
];
