<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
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
    })->create();
