<?php

namespace Tests\Feature\Operator;

use App\Enums\DigitalAssetStatus;
use App\Models\Agreement;
use App\Models\AssetAlert;
use App\Models\Brand;
use App\Models\DigitalAsset;
use App\Services\Operator\PortfolioReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An ad channel outside what the brand pays for does not turn the brand red. */
final class PortfolioScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stopped_ad_account_is_a_loss_only_where_ads_are_sold(): void
    {
        $states = [];
        foreach (['sold' => ['seo_gbp', 'google_ads'], 'not_sold' => ['seo_gbp'], 'unknown' => []] as $key => $services) {
            $brand = Brand::factory()->create();
            Agreement::query()->create(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active', 'fee' => 14000,
                'due_day' => 5, 'starts_on' => '2026-09-01', 'services' => $services]);
            $ads = DigitalAsset::factory()->create(['brand_id' => $brand->id, 'type' => 'google_ads', 'status' => DigitalAssetStatus::Active]);
            AssetAlert::query()->create(['digital_asset_id' => $ads->id, 'brand_id' => $brand->id, 'alert_key' => hash('sha256', $key), 'kind' => 'budget_exhausted',
                'severity' => 'critical', 'title' => 'Google Ads bütçesi bitti', 'message' => 'Google Ads bütçesi bitti.', 'data' => [], 'first_detected_at' => now(), 'last_detected_at' => now()]);
            $states[$key] = $brand->id;
        }

        $health = app(PortfolioReader::class)->health(array_values($states));
        $this->assertSame('bad', $health[$states['sold']]['google_ads']);
        $this->assertSame('look', $health[$states['not_sold']]['google_ads']);
        $this->assertSame('bad', $health[$states['unknown']]['google_ads'], 'no written service list: nothing is assumed');
    }
}
