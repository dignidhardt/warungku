<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    /*
    | Google OAuth (Socialite) — "Login dengan Google".
    |
    | Kredensial diisi pemilik lewat .env.docker (GOOGLE_CLIENT_ID /
    | GOOGLE_CLIENT_SECRET). Redirect default menunjuk ke aplikasi dev
    | (http://127.0.0.1:8010) dan HARUS sama persis dengan Authorized
    | redirect URI yang didaftarkan di Google Console; bila berbeda Google
    | menolak dengan "redirect_uri_mismatch". Di produksi cukup set
    | GOOGLE_REDIRECT_URI=https://warungku.dignidhardt-node.com/auth/google/callback.
    */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'http://127.0.0.1:8010/auth/google/callback'),
    ],

    /*
    | Google Drive (backup per warung) — OAuth admin warung.
    |
    | Kredensial SENGAJA membaca nilai yang sama dengan blok `google` di
    | atas (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET / redirect yang sama,
    | yang sudah terdaftar di Google Console). Intent dibedakan hanya
    | lewat state berawalan `backup-drive:`; scope Drive diminta saat
    | redirect di BackupController, bukan login biasa.
    */
    'google_drive' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'http://127.0.0.1:8010/auth/google/callback'),
    ],

    /*
    | Fonnte (WhatsApp gateway) — OTP verifikasi nomor telepon.
    |
    | Dibaca lewat config('services.fonnte.token') di OtpService, bukan env()
    | runtime, supaya nilainya tetap benar setelah `config:cache` di produksi.
    | Token kosong HANYA mengaktifkan mode dev di local/testing; di produksi
    | layanan gagal-fast (RuntimeException) alih-alih diam-diam memakai dev.
    */
    'fonnte' => [
        'token' => env('FONNTE_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
