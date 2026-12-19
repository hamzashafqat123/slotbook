<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $business_id
 * @property int $weekday ISO 8601 (1 = Monday)
 * @property string $opens_at 'H:i'
 * @property string $closes_at 'H:i'
 */
#[Fillable(['weekday', 'opens_at', 'closes_at'])]
class OpeningHour extends Model
{
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
