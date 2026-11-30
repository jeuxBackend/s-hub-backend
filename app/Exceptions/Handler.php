<?php

namespace App\Exceptions;

use Throwable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;

class Handler extends ExceptionHandler
{
    public function render($request, Throwable $e): JsonResponse
    {
        if ($request->expectsJson()) {
            if ($e instanceof ValidationException) {
                return response()->json([
                    'success' => false,
                    'message' => __('Validation failed'),
                    'errors'  => $e->errors(),
                ], 422);
            }

            if ($e instanceof AuthorizationException) {
                return response()->json([
                    'success' => false,
                    'message' => __($e->getMessage()),
                ], 403);
            }

            return response()->json([
                'success' => false,
                'message' => config('app.debug') ? $e->getMessage() : __('Server Error'),
            ], 500);
        }

        return parent::render($request, $e);
    }
}
