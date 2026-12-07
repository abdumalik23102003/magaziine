<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * API xato formati: { "error": { "code": "...", "message": "...", "fields": { ... } } }.
 * Kodlar: validation_failed, unauthenticated, forbidden, not_found, too_many_requests, http_error, server_error.
 */
final class ApiError
{
    public static function handles(Request $request): bool
    {
        return $request->is('api/*');
    }

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => self::json(422, 'validation_failed', $e->getMessage(), $e->errors()),
            $e instanceof AuthenticationException => self::json(401, 'unauthenticated', __('Authentication is required.')),
            $e instanceof AuthorizationException => self::json(403, 'forbidden', $e->getMessage() ?: __('This action is not allowed.')),
            $e instanceof ModelNotFoundException => self::json(404, 'not_found', __('Resource not found.')),
            $e instanceof HttpExceptionInterface => self::http($e),
            default => self::json(500, 'server_error', config('app.debug') ? $e->getMessage() : __('Something went wrong.')),
        };
    }

    private static function http(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $code = match ($status) {
            403 => 'forbidden',
            404 => 'not_found',
            429 => 'too_many_requests',
            default => 'http_error',
        };
        $message = $e->getMessage() !== '' ? $e->getMessage() : ($status === 404 ? __('Resource not found.') : __('Request failed.'));

        return self::json($status, $code, $message, null, $e->getHeaders());
    }

    /**
     * @param  array<string, list<string>>|null  $fields
     * @param  array<string, string>  $headers
     */
    private static function json(int $status, string $code, string $message, ?array $fields = null, array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];

        if ($fields !== null) {
            $error['fields'] = $fields;
        }

        return response()->json(['error' => $error], $status, $headers);
    }
}
