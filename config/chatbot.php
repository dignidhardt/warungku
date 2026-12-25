<?php

return [
    'base_url'   => env('CHATBOT_BASE_URL', 'http://127.0.0.1:20128/v1'),
    'api_key'    => env('CHATBOT_API_KEY'),
    // CHATBOT_MODEL = nama combo khusus 9Router (wajib; hanya id ini yang dikirim).
    'model'      => env('CHATBOT_MODEL'),
    'timeout'    => 45,
    'max_putaran'=> 6,
    'riwayat'    => 20,
    'pesan_max'  => 2000,
    'tool_max'   => 8000,
];
