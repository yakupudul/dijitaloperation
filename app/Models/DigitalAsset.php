<?php

namespace App\Models;

use App\Enums\CustomerStatus;
use App\Enums\DigitalAssetStatus;
use App\Models\IntelligenceCore\IntelligencePageIdentity;
use App\Models\IntelligenceProjection\WebsiteEntityProfile;
use App\Models\IntelligenceProjection\WebsiteIntelligenceProjectionRun;
use App\Models\IntelligenceProjection\WebsiteOutcomeProfile;
use App\Models\IntelligenceProjection\WebsitePageProfile;
use App\Models\IntelligenceProjection\WebsiteSearchTermProfile;
use App\Services\Ownership\OwnershipGuard;
use Database\Factories\DigitalAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'brand_id',
    'name',
    'type',
    'status',
    'module_id',
    'domain',
    'primary_url',
    'cms',
    'languages',
    'target_countries',
    'seo_market_location_code',
    'seo_market_location_name',
    'seo_market_language_code',
    'seo_market_language_name',
    'site_type',
    'hosting_context',
    'intent',
    'intent_note',
    'intent_at',
    'sector_id',
])]
class DigitalAsset extends Model
{
    /** Operator's own knowledge about the asset (arayüz kararı 2026-11-17): stopped on purpose / an old account no longer used. */
    public const string INTENT_PAUSED = 'paused';

    public const string INTENT_RETIRED = 'retired';

    /** A site no content or SEO work is done for (a booking page, an account page): only "is it open" is watched. */
    public const string INTENT_WATCH = 'watch';

    public const array INTENTS = [self::INTENT_PAUSED => 'Bilerek durduruldu', self::INTENT_RETIRED => 'Eski hesap, kullanılmıyor', self::INTENT_WATCH => 'Yalnız açık mı diye bakılır'];

    /** @use HasFactory<DigitalAssetFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * The asset's own sector override (`digital_assets.sector_id`); null = inherits the brand's.
     *
     * @return BelongsTo<ServiceCategory, $this>
     */
    public function ownSector(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'sector_id');
    }

    /** Effective sector: the asset's own override, else its brand's (`brands.sector_id`). */
    public function sector(): ?ServiceCategory
    {
        return ($this->sector_id !== null ? $this->ownSector : null) ?? $this->brand?->sectorCategory;
    }

    public function sectorId(): ?int
    {
        $id = $this->sector()?->id;

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return HasMany<CoreConnection, $this>
     */
    public function connections(): HasMany
    {
        return $this->hasMany(CoreConnection::class);
    }

    /**
     * Provider External Resource bindings (agency Integration credentials are not stored here).
     *
     * @return HasMany<CoreAssetBinding, $this>
     */
    public function assetBindings(): HasMany
    {
        return $this->hasMany(CoreAssetBinding::class);
    }

    /**
     * @return HasMany<Run, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    /**
     * @return HasMany<Finding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /**
     * Provider-neutral Page identities resolved for this Website asset.
     *
     * @return HasMany<IntelligencePageIdentity, $this>
     */
    public function intelligencePageIdentities(): HasMany
    {
        return $this->hasMany(IntelligencePageIdentity::class, 'website_asset_id');
    }

    /** @return HasMany<WebsiteIntelligenceProjectionRun, $this> */
    public function websiteProjectionRuns(): HasMany
    {
        return $this->hasMany(WebsiteIntelligenceProjectionRun::class, 'website_asset_id');
    }

    /** @return HasMany<WebsitePageProfile, $this> */
    public function websitePageProfiles(): HasMany
    {
        return $this->hasMany(WebsitePageProfile::class, 'website_asset_id');
    }

    /** @return HasMany<WebsiteSearchTermProfile, $this> */
    public function websiteSearchTermProfiles(): HasMany
    {
        return $this->hasMany(WebsiteSearchTermProfile::class, 'website_asset_id');
    }

    /** @return HasMany<WebsiteEntityProfile, $this> */
    public function websiteEntityProfiles(): HasMany
    {
        return $this->hasMany(WebsiteEntityProfile::class, 'website_asset_id');
    }

    /** @return HasMany<WebsiteOutcomeProfile, $this> */
    public function websiteOutcomeProfiles(): HasMany
    {
        return $this->hasMany(WebsiteOutcomeProfile::class, 'website_asset_id');
    }

    /**
     * @return HasMany<Recommendation, $this>
     */
    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DigitalAssetStatus::class,
            'intent_at' => 'datetime',
            'languages' => 'array',
            'target_countries' => 'array',
            'seo_market_location_code' => 'integer',
        ];
    }

    /**
     * Assets whose flows may run: the asset and its customer are both active. A passive customer
     * (inactive / archived) stops every collection, plan, scan and tick for all of its assets.
     *
     * @param  Builder<DigitalAsset>  $query
     * @return Builder<DigitalAsset>
     */
    protected static function booted(): void
    {
        // Only a website may exist before its brand (added under Integrations, picked when the brand is created).
        static::saving(function (DigitalAsset $asset): void {
            if ($asset->brand_id === null && $asset->type !== 'website') {
                throw new \LogicException('Only a website can exist without a brand.');
            }
            // One website asset per domain, whatever path saves it (forms, Filament, imports).
            if ($asset->type === 'website' && (! $asset->exists || $asset->isDirty(['domain', 'primary_url', 'type']))) {
                $guard = app(OwnershipGuard::class);
                $existing = $guard->duplicateWebsite($asset);
                if ($existing !== null) {
                    throw ValidationException::withMessages([
                        'domain' => $guard->duplicateWebsiteMessage($existing, $asset->brand_id !== null ? (int) $asset->brand_id : null),
                    ]);
                }
            }
        });
    }

    public function scopeOperational(Builder $query): Builder
    {
        return $query
            ->where('digital_assets.status', DigitalAssetStatus::Active->value)
            ->whereHas('brand.customer', fn (Builder $customer): Builder => $customer->where('status', CustomerStatus::Active->value));
    }

    public function isOperational(): bool
    {
        if ($this->status !== DigitalAssetStatus::Active) {
            return false;
        }

        return $this->brand?->customer?->status === CustomerStatus::Active;
    }

    public function hasSeoMarketConfigured(): bool
    {
        return $this->seo_market_location_code !== null
            && filled($this->seo_market_language_code);
    }
}
