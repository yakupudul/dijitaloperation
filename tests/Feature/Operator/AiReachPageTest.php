<?php

namespace Tests\Feature\Operator;

use App\Livewire\Operator\AiReach\AiReachPage;
use App\Models\AgencySetting;
use App\Models\Brand;
use App\Models\CoreAssetBinding;
use App\Models\CoreExternalResource;
use App\Models\DigitalAsset;
use App\Models\User;
use App\Services\Marketing\AiReach;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Yapay zekâ görünürlüğü: the visits AI assistants really sent, read from the stored Analytics rows. */
final class AiReachPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_visits_from_assistants_are_counted_per_brand_against_the_period_before(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        Http::fake();
        $this->actingAs($admin);

        $brand = Brand::factory()->create(['name' => 'Akasya Polikliniği']);
        $site = DigitalAsset::factory()->create(['brand_id' => $brand->id, 'type' => 'website']);
        $property = CoreExternalResource::factory()->create(['provider' => 'google', 'resource_type' => 'ga4_property']);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $site->id, 'external_resource_id' => $property->id, 'capability' => 'ga4', 'status' => CoreAssetBinding::STATUS_ACTIVE]);
        $other = Brand::factory()->create(['name' => 'Ölçümsüz Marka']);
        DigitalAsset::factory()->create(['brand_id' => $other->id, 'type' => 'website']);
        foreach ([['2026-11-20', '/implant/', 'chatgpt.com', 12, 2], ['2026-11-21', '/implant/?utm_source=chatgpt.com', 'chatgpt.com', 3, 0], ['2026-11-22', '/', 'perplexity.ai', 4, 1], ['2026-11-22', '/', 'google', 500, 20],
            ['2026-10-20', '/', 'chat.openai.com', 5, 0], ['2026-09-01', '/', 'chatgpt.com', 99, 0]] as $i => [$date, $page, $source, $sessions, $events]) {
            DB::table('ga4_landing_source_daily')->insert(['digital_asset_id' => $site->id, 'external_resource_id' => $property->id, 'property_id' => 'properties/1', 'reporting_date' => $date, 'landingPage' => $page,
                'sessionSource' => $source, 'sessionMedium' => 'referral', 'sessions' => $sessions, 'keyEvents' => $events, 'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(),
                'record_fingerprint' => str_pad((string) $i, 64, '0'), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('bing_sites')->insert(['digital_asset_id' => $site->id, 'site_url' => 'https://akasya.test/', 'verified' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('bing_query_stats')->insert(['digital_asset_id' => $site->id, 'query' => 'implant', 'query_hash' => str_repeat('a', 64), 'week' => '2026-11-16', 'impressions' => 300, 'clicks' => 9, 'created_at' => now(), 'updated_at' => now()]);

        $row = app(AiReach::class)->of($brand);
        $this->assertSame([19, 5, 3.0], [$row['sessions'], $row['previous'], $row['actions']]);
        $this->assertSame(['ChatGPT' => 15, 'Perplexity' => 4], $row['by']);
        $this->assertSame('/implant/', array_key_first($row['pages']));
        $this->assertSame([true, 9], [$row['bing'], $row['bing_clicks']]);

        Livewire::test(AiReachPage::class)->assertSee('Yapay zekâ asistanlarından 19 ziyaret')->assertSee('ChatGPT 15, Perplexity 4')->assertSee('Akasya Polikliniği')->assertDontSee('Ölçümsüz Marka');
        $this->get(route('operator.ai-reach'))->assertOk();
        $this->actingAs(User::factory()->create(['is_active' => true]));
        Livewire::test(AiReachPage::class)->assertForbidden();
    }
}
