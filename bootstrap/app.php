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
