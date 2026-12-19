<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A domain error that maps onto an RFC 7807 problem response.
 */
abstract class ApiException extends RuntimeException
{
    abstract public function status(): int;

    abstract public function title(): string;

    /** Short machine-readable problem type, rendered as "/problems/{type}". */
    abstract public function type(): string;
}
