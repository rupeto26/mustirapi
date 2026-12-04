<?php

use App\Http\Middleware\ActiveUser;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['active' => ActiveUser::class]);
        $middleware->prependToPriorityList(\Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class, ActiveUser::class);
        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $r, Throwable $e) => $r->is('api', 'api/*', 'files/*') || $r->expectsJson());
        $exceptions->render(function (PostTooLargeException $e, Request $r) {
            return response()->json(['message' => 'Ukuran unggahan melebihi batas request server. Kurangi ukuran atau jumlah file.'], 413);
        });
    })->create();
