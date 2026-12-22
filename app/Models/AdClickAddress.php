<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The operator's decision on an address that keeps clicking a brand's ads. "Block" only puts it on the list to exclude;
 * nothing is written to Google Ads from here.
 *
 * @property int $brand_id
 * @property string $ip
 * @property string $decision
 */
class AdClickAddress extends Model
{
    public const string BLOCK = 'block';

    public const string LEAVE = 'leave';

    protected $guarded = ['id'];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
