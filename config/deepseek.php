<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Gemini API Key
    |--------------------------------------------------------------------------
    |
    | Here you may specify your Gemini API Key and organization. This will be
    | used to authenticate with the Gemini API - you can find your API key
    | on Google AI Studio, at https://makersuite.google.com.
    */

    'api_key' => env('DEEPSEEK_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Request Timeout
    |--------------------------------------------------------------------------
    |
    | Non-streaming DeepSeek requests (completions, model list, etc.).
    */

    'request_timeout' => env('DEEPSEEK_REQUEST_TIMEOUT', 300),

    /*
    |--------------------------------------------------------------------------
    | Stream Timeout
    |--------------------------------------------------------------------------
    |
    | SSE chat/completions streams. 0 = no read cap (only connect_timeout applies).
    | Long reasoning replies can exceed 30–120s; keep at 0 unless you need a hard cap.
    */

    'stream_timeout' => env('DEEPSEEK_STREAM_TIMEOUT', 0),
];
