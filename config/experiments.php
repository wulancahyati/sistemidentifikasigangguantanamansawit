<?php

return [
    'root' => storage_path('app/private/experiments'),
    'python' => env('ML_PYTHON', base_path('ml-service/.venv/Scripts/python.exe')),
    'activation_token' => env('ML_ACTIVATION_TOKEN'),
    'demo' => env('ML_DEMO', false),
];
