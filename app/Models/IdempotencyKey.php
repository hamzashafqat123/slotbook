<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Stored response for a POST made with an Idempotency-Key header.
 *
 * @property int $id
 * @property string $key
 * @property string $route
 * @property string $request_hash
 * @property int|null $status_code null while the first request is still running
 * @property string|null $response_body
 */
#[Fillable(['key', 'route', 'request_hash', 'status_code', 'response_body'])]
class IdempotencyKey extends Model
{
    use MassPrunable;

    protected function casts(): array
    {
        return ['status_code' => 'integer'];
    }

    /** Keys are kept for 24 hours (`php artisan model:prune`). */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDay());
    }
}
