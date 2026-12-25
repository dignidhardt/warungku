<?php

return [
    'base_url'   => env('CHATBOT_BASE_URL', 'http://127.0.0.1:20128/v1'),
    'api_key'    => env('CHATBOT_API_KEY'),
    // Legacy, tidak dipakai lagi; pilihan model diatur lewat model_pilihan.
    'model'      => env('CHATBOT_MODEL'),
    'model_pilihan' => [
        'super-vl'  => 'openrouter/nvidia/nemotron-3.5-super-vl:free',
        'lightning' => 'openrouter/nvidia/nemotron-3.5-lightning:free',
        'ultra'     => 'openrouter/nvidia/nemotron-3-ultra-550b-a55b:free',
    ],
    'model_label' => [
        'super-vl'  => 'NVIDIA Nemotron Super 3.5 VL (Free)',
        'lightning' => 'NVIDIA Nemotron Lightning 3.5 (Free)',
        'ultra'     => 'NVIDIA Nemotron Ultra 3 (Free)',
    ],
    'model_default' => 'super-vl',
    'draf_menit' => 10,
    'timeout'    => 45,
    'max_putaran'=> 6,
    'riwayat'    => 20,
    'pesan_max'  => 2000,
    'tool_max'   => 8000,
];
