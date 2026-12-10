<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // Pengaturan proxy tepercaya (TRUSTED_PROXIES) dibaca di AppServiceProvider, bukan di sini,
        // karena .env belum dimuat pada tahap ini.

        $middleware->web(append: [
            // Sesi lama putus otomatis bila password akun berubah atau direset.
            AuthenticateSession::class,
            // Akun nonaktif dikeluarkan di semua halaman.
            EnsureAccountActive::class,
            // Paksa ganti password untuk akun yang ditandai must_change_password.
            EnsurePasswordChanged::class,
        ]);

        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
