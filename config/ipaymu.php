<?php

/*
|--------------------------------------------------------------------------
| iPaymu
|--------------------------------------------------------------------------
| Kredensial TIDAK PERNAH ditulis di sini. Semuanya dibaca dari environment
| supaya nilai asli tidak masuk git. Bila slot VA / API key kosong, service
| akan menolak dengan pesan "belum dikonfigurasi" (lihat IpaymuService).
|
| Bentuk API mengikuti backend Koperasi Subang Berdaya (KSB): direct payment
| dengan signature body SHA-256 hex lalu HMAC-SHA256 memakai API key.
*/

return [
    // Nomor Virtual Account iPaymu.
    'va' => env('IPAYMU_VA'),

    // API key iPaymu.
    'api_key' => env('IPAYMU_API_KEY'),

    // Base URL gateway. Dipakai apa adanya; jalur endpoint ditambahkan
    // oleh service (/api/v2/payment/direct, /api/v2/transaction).
    'base_url' => rtrim((string) env('IPAYMU_BASE_URL', 'https://my.ipaymu.com'), '/'),

    // Kanal QRIS yang dipakai (QRIS dinamis mode MPM).
    'qris_channel' => env('IPAYMU_QRIS_CHANNEL', 'mpm'),

    // Zona waktu timestamp signature; iPaymu memakai WIB (GMT+7).
    'timezone' => env('IPAYMU_TIMEZONE', 'Asia/Jakarta'),
];
