<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * One visit to a customer's website: where it came from, the first page and how the visitor reached the business.
 *
 * @property int $id
 * @property int $digital_asset_id
 * @property string $visit_key
 * @property string $source
 * @property string $entry_path
 * @property string|null $contact_kind
 * @property string|null $contact_status
 * @property string|null $contact_target
 * @property Carbon|null $contacted_at
 * @property Carbon|null $confirmed_at
 * @property string|null $click_id
 * @property string|null $ip
 * @property Carbon $started_at
 * @property Carbon $last_at
 */
class SiteVisit extends Model
{
    /** The button was pressed; nothing else is known. */
    public const string TAPPED = 'tapped';

    /** The message or the form reached the business. */
    public const string ARRIVED = 'arrived';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['ip', 'click_id'];

    protected function casts(): array
    {
        return [
            'source_carried' => 'boolean', 'is_human' => 'boolean', 'is_automated' => 'boolean', 'is_cellular' => 'boolean', 'is_returning' => 'boolean',
            'page_count' => 'integer', 'seconds' => 'integer',
            'contacted_at' => 'datetime', 'confirmed_at' => 'datetime', 'match_closed_at' => 'datetime', 'started_at' => 'datetime', 'last_at' => 'datetime',
        ];
    }

    /**
     * The visits every screen counts. Robots with a real browser open page after page, some with Google written as
     * their source, and never move a finger or the mouse: a visit counts once somebody touched the page or reached the
     * business. A paid click counts as it is, because it was paid for.
     *
     * @param  list<int>  $siteIds
     */
    public static function counted(array $siteIds): Builder
    {
        return self::query()->toBase()->whereIn('digital_asset_id', $siteIds)->where('is_automated', false)
            ->where(fn (Builder $visit): Builder => $visit->where('is_human', true)->orWhereNotNull('ad_network')->orWhereNotNull('contact_kind'));
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(DigitalAsset::class, 'digital_asset_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(SiteVisitStep::class)->orderBy('happened_at')->orderBy('id');
    }
}
