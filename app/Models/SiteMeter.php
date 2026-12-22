<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The measurement of one website: its public key (printed on the site's pages), whether it is on, and when visits came.
 *
 * @property int $id
 * @property int $digital_asset_id
 * @property string $public_key
 * @property bool $is_enabled
 * @property list<array{e: string, q: string}>|null $rules extra click events: name and CSS selector
 * @property Carbon|null $first_visit_at
 * @property Carbon|null $last_visit_at
 */
class SiteMeter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'rules' => 'array', 'first_visit_at' => 'datetime', 'last_visit_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(DigitalAsset::class, 'digital_asset_id');
    }
}
