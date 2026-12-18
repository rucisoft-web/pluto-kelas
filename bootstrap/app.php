<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/masuk');
        $middleware->redirectUsersTo('/app');
        $middleware->trustProxies(at: '*');
        $middleware->alias(['kelas.token' => \App\Http\Middleware\ApiToken::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // API v1: semua galat memakai envelope {data, meta, errors} dengan code, message, field
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/v1/*')) {
                return null;
            }
            $meta = ['server_time' => now()->toIso8601String()];
            if ($e instanceof ValidationException) {
                $errs = [];
                foreach ($e->errors() as $field => $msgs) {
                    $errs[] = ['code' => 'VALIDASI', 'message' => $msgs[0], 'field' => $field];
                }
                return response()->json(['data' => null, 'meta' => $meta, 'errors' => $errs], 422);
            }
            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                return response()->json(['data' => null, 'meta' => $meta, 'errors' => [['code' => 'TIDAK_DITEMUKAN', 'message' => 'Data tidak ditemukan.']]], 404);
            }
            if ($e instanceof HttpExceptionInterface) {
                $st = $e->getStatusCode();
                $code = match ($st) { 403 => 'AKSES_DITOLAK', 404 => 'TIDAK_DITEMUKAN', 409 => 'KONFLIK', 429 => 'TERLALU_SERING', default => 'GALAT' };
                return response()->json(['data' => null, 'meta' => $meta, 'errors' => [['code' => $code, 'message' => $e->getMessage() ?: 'Permintaan tidak dapat diproses.']]], $st);
            }
            return null;
        });
    })->create();
