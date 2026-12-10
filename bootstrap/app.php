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
    ->withMiddleware(function (Middleware $middleware): void {
        // [G9] Cloudflare / ters proxy arkasında gerçek istemci IP'si ve HTTPS şeması için.
        // [K1 · 10.12.2026] '*' yerine yalnız Cloudflare + yerel ağ: başka kaynaktan gelen
        // X-Forwarded-For / X-Forwarded-Proto başlıkları artık IP ve HTTPS tespitini sahteleyemez.
        $middleware->trustProxies(at: \App\Support\GercekIp::GUVENILIR_VEKILLER);
        $middleware->append(\App\Http\Middleware\GuvenlikBasliklariMiddleware::class);

        // 'auth' korumalı özel rotalar (tema kaydı, Saha Gözlem PDF'i) oturumsuz
        // istekte Laravel'in olmayan "login" rotasını arayıp 500 veriyordu.
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
        ]);
        // RoleMiddleware, oturum yüklendikten sonra ve Authenticate'ten ÖNCE çalışır;
        // böylece İşveren /admin/* URL'sine doğrudan girdiğinde 302 değil 403 Forbidden alır.
        $middleware->prependToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\RoleMiddleware::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
