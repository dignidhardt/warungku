<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\RateLimiter;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Percayai reverse proxy hanya bila daftarnya diisi lewat env
        // TRUSTED_PROXIES (dipisah koma). Tanpa isi, hasilnya array kosong =
        // tidak mempercayai proxy apa pun, sehingga request->ip() tetap
        // berasal dari koneksi langsung (aman untuk deploy tanpa proxy).
        $middleware->trustProxies(
            at: array_values(array_filter(
                array_map('trim', explode(',', (string) env('TRUSTED_PROXIES')))
            ))
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();

// Limiter per-IP untuk laman login. Lebih longgar dari kuota per-akun di
// controller (5/menit): ini menahan credential spraying lintas banyak
// nama/username dari satu alamat, bukan menggantikan kuota itu.
//
// Didaftarkan di callback `booted`: facade RateLimiter baru bisa di-resolve
// setelah service provider cache terdaftar.
//
// Dikunci ke `ip()` (bukan signature default yang memakai id user bila sudah
// login) supaya batasnya benar-benar per alamat, apa pun status sesinya.
$app->booted(function () {
    foreach (['login', 'warung-masuk', 'warung-user-login', 'pengguna-masuk', 'pengguna-daftar'] as $nama) {
        RateLimiter::for($nama, fn ($request) => Limit::perMinute(30)->by($request->ip()));
    }
});

return $app;
