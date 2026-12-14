<?php

use App\Http\Controllers\Api\IndexController;
use App\Http\Middleware\RefuseCrossOriginWrites;
use App\Http\Middleware\RefuseUnknownHosts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // There are no web pages. Somebody who opens the bare host in a browser
        // gets the list of endpoints instead of a 404.
        then: fn () => Route::get('/', IndexController::class),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every route, the health check included. Appended, so that it runs
        // after TrustProxies and sees the host name the client really asked for.
        $middleware->append(RefuseUnknownHosts::class);

        $middleware->api(prepend: [RefuseCrossOriginWrites::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The default 404 for a missing model reads "No query results for model
        // [App\Models\User] 42", which tells API clients about internal class names.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Resource not found.'], 404);
            }
        });
    })->create();
