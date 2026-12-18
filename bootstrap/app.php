<?php

use App\Http\Middleware\SetInterfaceLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetInterfaceLocale::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

if ($localData = ($_SERVER['FUNCTIONAL_BUILDER_DATA'] ?? getenv('FUNCTIONAL_BUILDER_DATA'))) {
    $app->useEnvironmentPath($localData.DIRECTORY_SEPARATOR.'config');
    $app->useStoragePath($localData.DIRECTORY_SEPARATOR.'storage');
}

return $app;
