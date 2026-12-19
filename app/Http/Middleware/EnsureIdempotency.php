<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe-style Idempotency-Key support for unsafe requests.
 *
 * - First request with a key: a placeholder row is inserted (unique key), the
 *   request runs, and its response (< 500) is stored.
 * - Repeat with the same body: the stored response is replayed verbatim with
 *   `Idempotent-Replayed: true`; the controller does not run again.
 * - Repeat with a different body: 422. Repeat while the first is in flight: 409.
 * - 5xx responses are not stored, so the client can retry.
 */
final class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null) {
            return $next($request);
        }
        if (! preg_match('/^[\x21-\x7E]{1,255}$/', $key)) {
            throw IdempotencyException::invalidKey();
        }

        $route = $request->method().' '.$request->route()?->uri();
        $hash = hash('sha256', json_encode(self::canonical($request->all()), JSON_THROW_ON_ERROR));

        $existing = IdempotencyKey::query()->where('key', $key)->where('route', $route)->first();
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        try {
            $record = IdempotencyKey::query()->create(['key' => $key, 'route' => $route, 'request_hash' => $hash]);
        } catch (UniqueConstraintViolationException) {
            // Lost a race with an identical request that arrived at the same moment.
            return $this->replay(IdempotencyKey::query()->where('key', $key)->where('route', $route)->firstOrFail(), $hash);
        }

        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            $record->delete();
        } else {
            $record->update(['status_code' => $response->getStatusCode(), 'response_body' => $response->getContent()]);
        }

        return $response;
    }

    private function replay(IdempotencyKey $record, string $hash): Response
    {
        if (! hash_equals($record->request_hash, $hash)) {
            throw IdempotencyException::payloadMismatch();
        }
        if ($record->status_code === null) {
            throw IdempotencyException::inProgress();
        }

        $contentType = $record->status_code >= 400 ? 'application/problem+json' : 'application/json';

        return new IlluminateResponse((string) $record->response_body, $record->status_code, [
            'Content-Type' => $contentType,
            'Idempotent-Replayed' => 'true',
        ]);
    }

    /** Key-order-independent representation of the input. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
