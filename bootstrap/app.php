<?php

use App\Exceptions\DomainException;
use App\Exceptions\InsufficientStockException;
use App\Http\Middleware\ApplyQaClock;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('web', ApplyQaClock::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // fetch() halaman (Accept: application/json) juga butuh error JSON, mis. 422 validasi di modal Analisa.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // CSRF Token Mismatch (HTTP 419)
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Sesi CSRF telah kedaluwarsa. Silakan refresh halaman atau login ulang.',
                    'code' => 'CSRF_EXPIRED',
                ], 419);
            }

            return redirect()->route('login')->with('warning', 'Sesi kerja Anda telah kedaluwarsa. Silakan login kembali.');
        });

        // Unauthenticated (HTTP 401)
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Sesi login telah berakhir. Silakan login kembali.',
                    'code' => 'UNAUTHENTICATED',
                ], 401);
            }

            return redirect()->guest(route('login'))->with('warning', 'Sesi login telah berakhir. Silakan login kembali.');
        });

        // Domain/business logic exceptions → redirect back with flash message
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->expectsJson()) {
                $data = ['message' => $e->getMessage()];
                if ($e instanceof InsufficientStockException) {
                    $data['errors'] = $e->getShortages();
                }

                return response()->json($data, 422);
            }

            // input() tidak memuat file unggahan; isian dikembalikan agar form dan modal tidak kosong.
            return back()
                ->withInput(Arr::except($request->input(), ['password', 'password_confirmation', 'current_password']))
                ->with($e->getFlashKey(), $e->getMessage());
        });

        // Model not found → user-friendly message
        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            $model = class_basename($e->getModel());

            if ($request->expectsJson()) {
                return response()->json(['message' => "{$model} tidak ditemukan."], 404);
            }

            return back()->with('error', "{$model} tidak ditemukan.");
        });

        // Generic 404
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Resource tidak ditemukan.'], 404);
            }

            return back()->with('error', 'Halaman atau resource tidak ditemukan.');
        });
    })->create();
