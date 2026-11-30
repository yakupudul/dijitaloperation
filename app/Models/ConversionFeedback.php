<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One step of one ad click told back to the ad network: the click id, what happened and when.
 *
 * @property int $id
 * @property int $brand_id
 * @property string $network
 * @property string $click_id
 * @property string $event
 * @property Carbon $happened_at
 * @property string $status
 * @property int $attempts
 * @property string|null $detail
 */
class ConversionFeedback extends Model
{
    public const string WAITING = 'waiting';

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    protected $table = 'conversion_feedbacks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'sent_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
