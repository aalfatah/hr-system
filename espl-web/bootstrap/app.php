<?php

use App\Exceptions\RustEngineUnavailableException;
use App\Exceptions\RustEngineValidationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (RustEngineValidationException $e, Request $request) {
            if ($request->expectsJson() || $request->header('HX-Request')) {
                return response()->json([
                    'valid' => false,
                    'error_code' => $e->errorCode,
                    'message' => $e->getMessage(),
                    'ui_error_popup' => $e->uiErrorPopup,
                    'errors' => $e->errors,
                ], 422);
            }

            return back()
                ->withInput()
                ->withErrors(['overtime' => $e->getMessage()])
                ->with('popup_error', $e->getMessage());
        });

        $exceptions->render(function (RustEngineUnavailableException $e, Request $request) {
            if ($request->expectsJson() || $request->header('HX-Request')) {
                return response()->json([
                    'valid' => false,
                    'error_code' => 'RUST_ENGINE_UNAVAILABLE',
                    'message' => $e->getMessage(),
                    'ui_error_popup' => true,
                ], 503);
            }

            return back()
                ->withInput()
                ->withErrors(['engine' => $e->getMessage()])
                ->with('popup_error', $e->getMessage());
        });
    })->create();
