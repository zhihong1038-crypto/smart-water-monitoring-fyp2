<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Flow sensor calibration
    |--------------------------------------------------------------------------
    | YF-S401 stock calibration is 5,880 pulses per litre (±10%). Each device
    | can override this in the `devices.pulses_per_litre` column after a
    | volumetric calibration run (see docs/CALIBRATION.md).
    */
    'pulses_per_litre' => (int) env('WATER_PULSES_PER_LITRE', 5880),

    'tariff_per_m3' => (float) env('WATER_TARIFF_PER_M3', 2.16),

    /*
    |--------------------------------------------------------------------------
    | AI layer (DeepSeek)
    |--------------------------------------------------------------------------
    | Numbers (forecast, z-scores, leak rates) are computed deterministically
    | in PHP. DeepSeek is used for interpretation, diagnosis and the assistant
    | so the system keeps working when the API is unreachable.
    */
    'ai' => [
        'enabled' => (bool) env('AI_ENABLED', true),
        'key' => env('DEEPSEEK_API_KEY'),
        'base_url' => rtrim(env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'), '/'),
        'model' => env('DEEPSEEK_MODEL', 'deepseek-chat'),
        'timeout' => (int) env('DEEPSEEK_TIMEOUT', 45),
        'max_tokens' => (int) env('DEEPSEEK_MAX_TOKENS', 900),
        'temperature' => (float) env('DEEPSEEK_TEMPERATURE', 0.2),
    ],
];
