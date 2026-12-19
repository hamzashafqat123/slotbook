<?php

declare(strict_types=1);

namespace App\Exceptions;

final class IdempotencyException extends ApiException
{
    private function __construct(string $message, private readonly int $statusCode, private readonly string $problemType)
    {
        parent::__construct($message);
    }

    public static function payloadMismatch(): self
    {
        return new self('This Idempotency-Key was already used with a different request body.', 422, 'idempotency-key-reused');
    }

    public static function inProgress(): self
    {
        return new self('A request with this Idempotency-Key is still being processed. Retry shortly.', 409, 'idempotency-request-in-progress');
    }

    public static function invalidKey(): self
    {
        return new self('The Idempotency-Key header must be 1 to 255 printable ASCII characters.', 400, 'idempotency-key-invalid');
    }

    public function status(): int
    {
        return $this->statusCode;
    }

    public function title(): string
    {
        return 'Idempotency error';
    }

    public function type(): string
    {
        return $this->problemType;
    }
}
