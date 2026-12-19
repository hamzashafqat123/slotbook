<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every API error as RFC 7807 problem details:
 * { type, title, status, detail, instance, errors? }.
 */
final class Problem
{
    public static function render(Throwable $e, Request $request): JsonResponse
    {
        $headers = [];
        $errors = null;

        if ($e instanceof ApiException) {
            [$status, $type, $title, $detail] = [$e->status(), $e->type(), $e->title(), $e->getMessage()];
        } elseif ($e instanceof ValidationException) {
            [$status, $type, $title, $detail] = [422, 'validation-failed', 'Validation failed', $e->getMessage()];
            $errors = $e->errors();
        } elseif ($e instanceof AuthenticationException) {
            $detail = $e->getMessage() === 'Unauthenticated.' ? 'A valid bearer token is required.' : $e->getMessage();
            [$status, $type, $title] = [401, 'unauthenticated', 'Unauthenticated'];
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            $title = Response::$statusTexts[$status] ?? 'Error';
            $type = str_replace(' ', '-', strtolower($title));
            $detail = match ($status) {
                404 => 'The requested resource was not found.',
                429 => 'Too many requests. Slow down and retry later.',
                default => $e->getMessage() !== '' ? $e->getMessage() : $title,
            };
        } else {
            [$status, $type, $title] = [500, 'server-error', 'Server error'];
            $detail = config('app.debug') ? $e->getMessage() : 'Something went wrong on our side.';
        }

        $body = [
            'type' => url('/problems/'.$type),
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => '/'.ltrim($request->path(), '/'),
        ];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, $headers + ['Content-Type' => 'application/problem+json']);
    }
}
