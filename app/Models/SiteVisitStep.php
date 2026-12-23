<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing a visitor did during a visit: opened a page or pressed something.
 *
 * @property int $site_visit_id
 * @property string $kind
 * @property string $path
 * @property string|null $title
 * @property int $seconds
 * @property Carbon $happened_at
 */
class SiteVisitStep extends Model
{
    public const string PAGE = 'sayfa';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'seconds' => 'integer'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(SiteVisit::class, 'site_visit_id');
    }
}
