<?php

return [
    'demo_enabled' => (bool) env('SIGNATURE_DEMO_ENABLED', false),
    'demo_users' => array_values(array_filter(array_map('intval', explode(',', (string) env('SIGNATURE_DEMO_USER_IDS', ''))))),
    'enabled' => (bool) env('PDF_SIGNATURE_ENABLED', false),
    'python' => env('PDF_SIGNATURE_PYTHON', base_path('.venv-signing/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python'))),
    'trust_roots' => env('PDF_SIGNATURE_TRUST_ROOTS', ''),
    'crls' => env('PDF_SIGNATURE_CRLS', ''),
    'timeout' => 60,
    'firmaec' => [
        'enabled' => (bool) env('FIRMAEC_ENABLED', false),
        'mode' => env('FIRMAEC_MODE', 'descentralizada'),
        'environment' => env('FIRMAEC_ENVIRONMENT', 'pruebas'),
        'service_url' => env('FIRMAEC_SERVICE_URL', ''),
        'api_url' => env('FIRMAEC_API_URL', ''),
        'system' => env('FIRMAEC_SYSTEM', ''),
        'api_key' => env('FIRMAEC_API_KEY', ''),
        'callback_key' => env('FIRMAEC_CALLBACK_KEY', ''),
    ],
    // Web SAPIs can omit SystemRoot from the environment inherited by Python.
    'process_environment' => PHP_OS_FAMILY === 'Windows'
        ? array_filter(['SystemRoot' => getenv('SystemRoot') ?: getenv('SYSTEMROOT')])
        : [],
];
