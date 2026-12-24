<?php

namespace Tests\Feature\Portfolio;

use App\Enums\CustomerStatus;
use App\Enums\DigitalAssetStatus;
use App\Livewire\Operator\Portfolio\BrandPagePanel;
use App\Livewire\Operator\Portfolio\BrandShow;
use App\Models\Agreement;
use App\Models\Brand;
use App\Models\BrandOffering;
use App\Models\CoreAssetBinding;
use App\Models\CoreExternalResource;
use App\Models\CoreIntegration;
use App\Models\CoreIntegrationCredential;
use App\Models\Customer;
use App\Models\DigitalAsset;
use App\Models\OfferingPage;
use App\Models\Page;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\BrandIntelligence\BrandOfferingService;
use App\Services\Gbp\GbpSuggestions;
use App\Services\GoogleAds\GoogleAdsSpecialistBindingResolver;
use App\Services\Operator\BrandOverviewReader;
use App\Services\Operator\BrandPageReader;
use App\Services\Site\Analysis\SiteRange;
use App\Support\Integrations\Google\GoogleResourceType;
use App\Support\Integrations\Google\GoogleScopes;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\InsertsFacts;
use Tests\TestCase;

/**
 * Brand page "Özet": period KPIs with change (and "veri yok" + the fix when a source is missing), one card per digital
 * asset with its data status and screen link, open suggestions, services with page mapping; channel tabs explain what
 * is missing instead of a bare "Hazırlanıyor"; the default tab and old tab links keep working.
 */
final class BrandOverviewTest extends TestCase
{
    use InsertsFacts;
    use RefreshDatabase;

    private User $admin;

    private Brand $brand;

    private DigitalAsset $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00:00', 'Europe/Istanbul'));
        $this->seed(RoleAndPermissionSeeder::class);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole(Roles::ADMIN);
        $this->actingAs($this->admin);
        $customer = Customer::factory()->create(['name' => 'Panorama Sağlık A.Ş.', 'status' => CustomerStatus::Active]);
        $this->brand = Brand::factory()->create(['customer_id' => $customer->id, 'name' => 'Panorama Ankara']);
        $this->site = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'status' => 'active', 'module_id' => 'website',
            'name' => 'panorama.example', 'domain' => 'panorama.example', 'primary_url' => 'https://panorama.example/']);
    }

    public function test_ozet_is_the_default_tab_and_old_tab_links_still_work(): void
    {
        $this->get(route('operator.brand', ['brand' => $this->brand->id]))->assertOk()
            ->assertSee('data-brand-overview', false)
            ->assertSee('data-period-selector', false)
            ->assertDontSee('Panorama Sağlık A.Ş.')
            ->assertSee('data-brand-state="active"', false)
            ->assertSee('data-open-website="'.$this->site->id.'"', false)
            ->assertDontSee('Bu hafta yapılacaklar');

        // Admin audit 2026-11-07 (T1): one flat tab row; placeholder channel tabs are not in it.
        $page = Livewire::test(BrandShow::class, ['brand' => (string) $this->brand->id])->assertSet('tab', 'ozet')
            ->assertSee('role="tablist"', false)->assertSeeHtml('data-brand-settings-link')->assertDontSeeHtml('data-brand-more')
            ->assertSee('data-tab="varliklar"', false)->assertSee('data-tab="dosya"', false)
            ->assertSee('Epikriz')
            ->assertDontSee('data-tab="arama"', false)->assertDontSee('data-tab="harita"', false)->assertDontSee('Dikkat gerektirenler');
        $this->assertSame(['ozet', 'analiz', 'panel', 'talepler', 'rapor', 'finans', 'dosyalar', 'varliklar', 'karne', 'strateji', 'dosya', 'ayarlar'], array_keys($page->viewData('tabs')));

        $page->call('setTab', 'bogus')->assertSet('tab', 'ozet')
            ->call('setTab', 'arama')->assertSet('tab', 'ozet')->assertSet('kanal', 'arama')
            ->call('setTab', 'ayarlar')->assertSet('tab', 'ayarlar')->assertSet('sub', 'marka')->assertSet('kanal', '')
            ->call('setTab', 'work')->assertSet('tab', 'ozet')
            ->call('setTab', 'estate')->assertSet('tab', 'varliklar')
            ->call('setTab', 'overview')->assertSet('tab', 'varliklar')
            ->call('setTab', 'discovery')->assertSet('tab', 'ayarlar')->assertSet('sub', 'marka')
            ->call('setTab', 'files')->assertSet('tab', 'ayarlar')->assertSet('sub', 'dosyalar')
            ->call('setSub', 'olmayan')->assertSet('sub', 'marka')
            ->call('setTab', 'ozet')->assertSeeHtml('operator.portfolio.brand-page-panel')->assertDontSeeHtml('data-brand-back');

        // Old ?tab= links land on their new place.
        $legacy = ['google_ads' => ['ozet', '', 'google_ads'], 'meta' => ['ozet', '', 'meta'], 'harita' => ['ozet', '', 'harita'], 'arama' => ['ozet', '', 'arama'],
            'files' => ['ayarlar', 'dosyalar', ''], 'settings' => ['ayarlar', 'marka', ''], 'business' => ['ayarlar', 'marka', ''], 'assets' => ['varliklar', '', ''],
            'overview' => ['varliklar', '', ''], 'operations' => ['ozet', '', ''], 'dosya' => ['dosya', '', ''], 'bilinmeyen' => ['ozet', '', '']];
        foreach ($legacy as $old => [$tab, $sub, $channel]) {
            Livewire::withQueryParams(['tab' => $old])->test(BrandShow::class, ['brand' => (string) $this->brand->id])
                ->assertSet('tab', $tab)->assertSet('sub', $sub)->assertSet('kanal', $channel);
            $this->get(route('operator.brand', ['brand' => $this->brand->id, 'tab' => $old]))->assertOk();
        }
        $this->assertSame(['ayarlar', 'dosyalar', null], BrandShow::resolve('ayarlar', 'dosyalar'));
        $this->get(route('operator.brand', ['brand' => $this->brand->id, 'tab' => 'bilinmeyen']))->assertOk()->assertSee('data-brand-overview', false);
    }

    public function test_kpis_without_bound_sources_say_veri_yok_with_the_fix(): void
    {
        $kpis = $this->kpis();

        $this->assertSame(['organic_clicks', 'sessions', 'web_conversions', 'ad_spend', 'ad_conversions', 'gbp_actions'], $kpis->keys()->all());
        $this->assertSame(['not_bound'], $kpis->pluck('state')->unique()->values()->all(), 'nothing bound: never 0, always veri yok');
        $this->assertNull($kpis['organic_clicks']['value']);
        $this->assertSame(route('operator.brand', ['brand' => $this->brand->id, 'tab' => 'varliklar']), $kpis['ad_spend']['action']['url']);

        // Search Console bound but nothing collected yet: "veri henüz gelmedi", not a zero.
        $gsc = CoreExternalResource::factory()->searchConsole()->create(['display_name' => 'sc-domain:panorama.example']);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $this->site->id, 'external_resource_id' => $gsc->id, 'capability' => 'search_console']);
        Cache::flush();
        $kpis = $this->kpis();
        $this->assertSame('no_data', $kpis['organic_clicks']['state']);
        $this->assertSame('Bağlı · veri henüz gelmedi', $kpis['organic_clicks']['note']);
        $this->assertSame('not_bound', $kpis['sessions']['state']);
    }

    public function test_kpis_with_data_show_the_period_value_and_the_change(): void
    {
        $gsc = CoreExternalResource::factory()->searchConsole()->create();
        $ga4 = CoreExternalResource::factory()->create();
        CoreAssetBinding::factory()->create(['digital_asset_id' => $this->site->id, 'external_resource_id' => $gsc->id, 'capability' => 'search_console']);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $this->site->id, 'external_resource_id' => $ga4->id, 'capability' => 'ga4']);
        // Last Search Console day 2026-10-12: current 28 days 09-15 … 10-12, previous 08-18 … 09-14.
        foreach ([['2026-10-12', 30], ['2026-10-01', 20], ['2026-09-10', 25], ['2026-03-01', 99]] as [$date, $clicks]) {
            $this->insertFacts('gsc_query_page_daily', ['digital_asset_id' => null, 'external_resource_id' => $gsc->id, 'site_url' => 'sc-domain:panorama.example',
                'search_type' => 'web', 'reporting_date' => $date, 'query' => 'implant ankara', 'page' => 'https://panorama.example/implant/', 'clicks' => $clicks,
                'impressions' => $clicks * 10, 'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(), 'record_fingerprint' => Str::random(20),
                'metadata' => json_encode(['provider_average_position' => 4.0])]);
        }
        foreach ([['2026-10-05', 200, 10], ['2026-09-01', 100, 5]] as [$date, $sessions, $keyEvents]) {
            $this->insertFacts('ga4_landing_source_daily', ['digital_asset_id' => null, 'external_resource_id' => $ga4->id, 'property_id' => 'properties/1',
                'reporting_date' => $date, 'landingPage' => '/implant/', 'sessionSource' => 'google', 'sessionMedium' => 'organic', 'sessions' => $sessions,
                'keyEvents' => $keyEvents, 'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(), 'record_fingerprint' => Str::random(20)]);
            // Conversions come from the key events the dictionary counts: page views marked as key events are left out.
            foreach (['generate_lead' => $keyEvents, 'page_view' => $sessions * 3] as $event => $value) {
                $this->insertFacts('ga4_key_event_daily', ['digital_asset_id' => null, 'external_resource_id' => $ga4->id, 'property_id' => 'properties/1',
                    'reporting_date' => $date, 'eventName' => $event, 'keyEvents' => $value, 'contract_version' => 1, 'first_collected_at' => now(),
                    'last_collected_at' => now(), 'record_fingerprint' => Str::random(20)]);
            }
        }
        $this->googleAds(40);
        $gbp = $this->gbp();
        for ($day = -3; $day < 56; $day++) { // the newest three days are not finished by Google yet
            // Last finished profile day 10-10: 2 calls a day in the current 28 days, 1 a day before.
            $this->insertFacts('gbp_performance_daily', ['external_resource_id' => $gbp['resource']->id, 'digital_asset_id' => $gbp['asset']->id,
                'reporting_date' => CarbonImmutable::parse('2026-10-10')->subDays($day)->toDateString(), 'metric' => 'CALL_CLICKS', 'run_id' => 1,
                'location_name' => 'locations/22', 'value' => $day < 0 ? 0 : ($day < 28 ? 2 : 1), 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        $kpis = $this->kpis();

        $this->assertSame(['ok'], $kpis->pluck('state')->unique()->values()->all());
        $this->assertSame(['50', 100], [$kpis['organic_clicks']['value'], $kpis['organic_clicks']['delta']]);
        $this->assertSame(['200', 100], [$kpis['sessions']['value'], $kpis['sessions']['delta']]);
        $this->assertSame(['10', 100], [$kpis['web_conversions']['value'], $kpis['web_conversions']['delta']]);
        // Google Ads: 30 a day for 40 days before today → 28 days = 840, the 28 before = 12 days = 360.
        $this->assertSame(['₺840', 133], [$kpis['ad_spend']['value'], $kpis['ad_spend']['delta']]);
        $this->assertSame('önceki 28 gün: ₺360', $kpis['ad_spend']['note']);
        $this->assertSame(['28', 133], [$kpis['ad_conversions']['value'], $kpis['ad_conversions']['delta']]);
        $this->assertSame(['56', 100], [$kpis['gbp_actions']['value'], $kpis['gbp_actions']['delta']]);
        // Aşama 6: the channel cards carry the numbers with their change as a chip.
        $cards = collect(Livewire::test(BrandPagePanel::class, ['brandId' => $this->brand->id])->assertSee('₺840')->assertSee('+100%')->viewData('cards'))->keyBy('key');
        $this->assertSame(['Harcama', '₺840', 133], [$cards['google_ads']['metrics'][0]['label'], $cards['google_ads']['metrics'][0]['value'], $cards['google_ads']['metrics'][0]['delta']]);
        $this->assertSame(['Tık', '50'], [$cards['web']['metrics'][0]['label'], $cards['web']['metrics'][0]['value']]);

        // 90 days: the compact selector reuses the shared period preset.
        Livewire::test(BrandShow::class, ['brand' => (string) $this->brand->id])->call('setPeriod', 'last_90')->assertSet('period', 'last_90')
            ->assertSeeHtml('brand-page-'.$this->brand->id.'-90');
        $kpis90 = $this->kpis(90);
        $this->assertSame('₺1.200', $kpis90['ad_spend']['value']);
        $this->assertNull($kpis90['ad_spend']['delta'], 'no previous 90 days of data: no made-up change');
        $this->assertSame(['75', null], [$kpis90['organic_clicks']['value'], $kpis90['organic_clicks']['delta']]);

        // The date picker (yakup 2026-11-13): a custom start–end goes to the channel cards, and "geçen yıl aynı dönem" is named.
        Livewire::test(BrandShow::class, ['brand' => (string) $this->brand->id])->call('setRange', 28, '2026-09-01', '2026-09-30', 'year')
            ->assertSeeHtml('data-date-picker')->assertSeeHtml('brand-page-'.$this->brand->id.'-30-2026-09-01-2026-09-30-year');
        $year = collect(app(BrandOverviewReader::class)->kpis($this->brand, app(BrandOverviewReader::class)->assetModels($this->brand),
            app(BrandOverviewReader::class)->assetCards(app(BrandOverviewReader::class)->assetModels($this->brand)), SiteRange::from(28, null, null, 'year')))->keyBy('key');
        $this->assertSame('₺840', $year['ad_spend']['value']);
        $this->assertStringStartsWith('geçen yıl aynı dönem: ', $year['ad_spend']['note']);
    }

    public function test_profile_interactions_use_each_profiles_own_last_day(): void
    {
        $first = $this->gbp();
        $second = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Kızılay']);
        $secondResource = CoreExternalResource::factory()->create(['provider' => 'google', 'resource_type' => 'google_business_profile', 'external_id' => 'locations/23',
            'status' => CoreExternalResource::STATUS_AVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $second->id, 'external_resource_id' => $secondResource->id, 'capability' => 'google_business_profile']);
        // Bound but nothing collected yet, and one profile without a binding: neither adds to the numbers.
        $empty = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Yeni']);
        $emptyResource = CoreExternalResource::factory()->create(['provider' => 'google', 'resource_type' => 'google_business_profile', 'external_id' => 'locations/24']);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $empty->id, 'external_resource_id' => $emptyResource->id, 'capability' => 'google_business_profile']);
        DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Bağsız']);
        // First profile: last day 10-10, 1 call a day for 56 days. Second: last day 10-01, 3 directions a day for 28 days
        // and 1 website click a day the 28 before; its window ends on its own last day (ending it on 10-10 would give 85
        // now). The views metric is not an interaction.
        for ($day = -3; $day < 56; $day++) {
            $this->insertFacts('gbp_performance_daily', ['external_resource_id' => $first['resource']->id, 'digital_asset_id' => $first['asset']->id,
                'reporting_date' => CarbonImmutable::parse('2026-10-10')->subDays($day)->toDateString(), 'metric' => 'CALL_CLICKS', 'run_id' => 1,
                'location_name' => 'locations/22', 'value' => $day < 0 ? 0 : 1, 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $this->insertFacts('gbp_performance_daily', ['external_resource_id' => $secondResource->id, 'digital_asset_id' => $second->id,
                'reporting_date' => CarbonImmutable::parse('2026-10-01')->subDays($day)->toDateString(), 'metric' => $day < 28 ? 'BUSINESS_DIRECTION_REQUESTS' : 'WEBSITE_CLICKS',
                'run_id' => 2, 'location_name' => 'locations/23', 'value' => $day < 0 ? 0 : ($day < 28 ? 3 : 1), 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $this->insertFacts('gbp_performance_daily', ['external_resource_id' => $secondResource->id, 'digital_asset_id' => $second->id,
                'reporting_date' => CarbonImmutable::parse('2026-10-01')->subDays($day)->toDateString(), 'metric' => 'BUSINESS_IMPRESSIONS_MOBILE_MAPS',
                'run_id' => 2, 'location_name' => 'locations/23', 'value' => $day < 0 ? 0 : 50, 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        $kpis = $this->kpis();

        // Current: 28 calls + 84 directions = 112; previous: 28 calls + 28 website clicks = 56.
        $this->assertSame(['ok', '112', 100], [$kpis['gbp_actions']['state'], $kpis['gbp_actions']['value'], $kpis['gbp_actions']['delta']]);
        $this->assertSame('önceki 28 gün: 56 · arama, yol tarifi, site tıklaması', $kpis['gbp_actions']['note']);
    }

    public function test_a_bound_profile_without_rows_says_veri_henuz_gelmedi(): void
    {
        $this->gbp();

        $kpis = $this->kpis();

        $this->assertSame(['no_data', null], [$kpis['gbp_actions']['state'], $kpis['gbp_actions']['value']]);
    }

    public function test_asset_cards_show_type_status_and_link_to_their_screens(): void
    {
        $gsc = CoreExternalResource::factory()->searchConsole()->create(['display_name' => 'sc-domain:panorama.example']);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $this->site->id, 'external_resource_id' => $gsc->id, 'capability' => 'search_console']);
        $ads = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_ads', 'module_id' => 'google_ads', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Ads']);
        $gbpAsset = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Çankaya']);
        $lost = CoreExternalResource::factory()->create(['resource_type' => 'google_business_profile', 'external_id' => 'locations/9', 'status' => CoreExternalResource::STATUS_UNAVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $gbpAsset->id, 'external_resource_id' => $lost->id, 'capability' => 'google_business_profile']);
        DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'domain', 'name' => 'panorama-domain']);

        // Aşama 6: the asset cards live under Diğer › Dijital varlıklar.
        $page = Livewire::withQueryParams(['tab' => 'varliklar'])->test(BrandShow::class, ['brand' => (string) $this->brand->id])
            ->assertSee('data-asset-card="'.$this->site->id.'"', false)
            ->assertSee('data-asset-card="'.$ads->id.'"', false)
            ->assertSee(route('operator.website', ['assetId' => $this->site->id]), false)
            ->assertSee(route('operator.google-ads.overview', ['assetId' => $ads->id]), false)
            ->assertSee(route('operator.gbp', ['assetId' => $gbpAsset->id]), false)
            ->assertSee(route('operator.asset.sources', ['assetId' => $ads->id]), false)
            ->assertSee('İlk veri yükleniyor')
            ->assertSee('Erişim sorunu')
            ->assertSee('Kaynağı bağla')
            ->assertSee('Varlık ekle');
        $cards = collect($page->viewData('assetCards'))->keyBy('id');

        $site = collect($cards[$this->site->id]['sources'])->keyBy('capability');
        $this->assertSame('Web sitesi', $cards[$this->site->id]['type_label']);
        $this->assertSame('first_load', $site['search_console']['state']);
        $this->assertSame('sc-domain:panorama.example', $site['search_console']['resource']);
        $this->assertSame('not_bound', $site['ga4']['state']);
        $this->assertSame(route('operator.asset.sources', ['assetId' => $this->site->id]), $site['ga4']['action_url']);
        $this->assertSame('warn', $cards[$this->site->id]['tone']);
        $this->assertSame('bad', $cards[$gbpAsset->id]['tone']);
        $this->assertSame('muted', $cards[$ads->id]['tone']);
        $this->assertSame('Google Ads: Bağlı değil', $cards[$ads->id]['summary']);
    }

    public function test_open_work_lists_actionable_suggestions_with_where_to_act(): void
    {
        Livewire::test(BrandPagePanel::class, ['brandId' => $this->brand->id])->assertSee('Hesap bağlanınca tespitler burada görünür.');

        $gbp = $this->gbp()['asset'];
        app(GbpSuggestions::class)->replaceGroup($gbp, 'standard', [
            ['key' => 'standard:hours', 'title' => 'Çalışma saatlerini ekle', 'reason' => 'Profilde saat yok; aramaların %30\'u saat soruyor.', 'priority' => 1,
                'evidence' => [], 'action_type' => 'gbp_standard', 'action' => ['standard_id' => 'hours']],
            ['key' => 'standard:photos', 'title' => 'Fotoğraf ekle', 'reason' => 'Son 90 günde fotoğraf yok.', 'priority' => 2,
                'evidence' => [], 'action_type' => 'gbp_standard', 'action' => ['standard_id' => 'photos']],
            ['key' => 'standard:posts', 'title' => 'Gönderi paylaş', 'reason' => 'Son gönderi 60 gün önce.', 'priority' => 3,
                'evidence' => [], 'action_type' => 'gbp_standard', 'action' => ['standard_id' => 'posts']],
        ], sweep: false);
        Suggestion::query()->where('title', 'Fotoğraf ekle')->update(['status' => Suggestion::DISMISSED]);
        Suggestion::query()->where('title', 'Gönderi paylaş')->update(['status' => Suggestion::SNOOZED, 'snoozed_until' => now()->subDay()]);

        // Aşama 6: the profile card lists the channel's open work, the most urgent first, each with where to act.
        $page = Livewire::test(BrandPagePanel::class, ['brandId' => $this->brand->id])
            ->assertSee('Çalışma saatlerini ekle')
            ->assertSee('Gönderi paylaş')
            ->assertDontSee('Fotoğraf ekle')
            ->assertSee(route('operator.gbp', ['assetId' => $gbp->id]), false);
        $gbpCard = collect($page->viewData('cards'))->firstWhere('key', 'gbp');
        $this->assertCount(2, $gbpCard['findings']);
        $this->assertSame('Çalışma saatlerini ekle', $gbpCard['findings'][0]['title'], 'most urgent first');
        $this->assertSame('1 profil', $gbpCard['line']);
    }

    public function test_services_show_count_priority_and_page_mapping(): void
    {
        Livewire::test(BrandShow::class, ['brand' => (string) $this->brand->id])->assertSee('Markaya hizmet eklenmedi.');

        $service = app(BrandOfferingService::class);
        $implant = $service->resolveOrCreate($this->brand, 'İmplant Tedavisi', actor: $this->admin)['offering'];
        $service->resolveOrCreate($this->brand, 'Diş Beyazlatma', actor: $this->admin);
        BrandOffering::query()->whereKey($implant->id)->update(['is_priority' => true]);
        $page = Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.example/implant/', 'url_hash' => hash('sha256', 'implant'), 'path' => '/implant/']);
        OfferingPage::query()->create(['brand_offering_id' => $implant->id, 'page_id' => $page->id, 'source' => 'rule']);

        $view = Livewire::test(BrandShow::class, ['brand' => (string) $this->brand->id])
            ->assertSee('İmplant Tedavisi')->assertSee('1 sayfa')->assertSee('Sayfa eşlenmedi')
            ->assertSee('1 ana (★) · 1/2 hizmetin sitede sayfası eşlendi')->assertSee('data-service-hub', false);
        $summary = $view->viewData('serviceSummary');
        $this->assertSame([2, 1, 1], [$summary['total'], $summary['priority'], $summary['mapped']]);
        $this->assertSame('İmplant Tedavisi', $summary['rows'][0]['name'], 'priority services first');
        $this->assertSame('/implant/', $summary['rows'][0]['hub']['path'], 'the hub page is shown on the service row');
        $view->call('setTab', 'business')->assertSet('tab', 'ayarlar');
    }

    public function test_old_channel_tabs_open_the_brand_page_and_the_cards_say_what_is_missing(): void
    {
        Livewire::withQueryParams(['tab' => 'harita'])->test(BrandShow::class, ['brand' => (string) $this->brand->id])->assertSet('tab', 'ozet')->assertSet('kanal', 'harita')
            ->assertSeeHtml('operator.portfolio.brand-page-panel')->assertDontSee('Hazırlanıyor');

        $this->googleAds(10);
        $cards = collect(Livewire::test(BrandPagePanel::class, ['brandId' => $this->brand->id])
            ->assertSee('Bu kanalda bağlı hesap yok.')->assertSee('panorama.example')->viewData('cards'))->keyBy('key');
        $this->assertSame(['web', 'google_ads', 'gbp', 'meta'], $cards->keys()->all());
        $this->assertSame(['none', 'Bağlı değil'], [$cards['gbp']['state'], $cards['gbp']['state_label']]);
        $this->assertSame('none', $cards['meta']['state']);
        $this->assertSame('ok', $cards['google_ads']['state']);
        $this->assertSame('1 hesap', $cards['google_ads']['line']);
        $this->assertSame(route('operator.google-ads-desk', ['marka' => $this->brand->id]), $cards['google_ads']['desk_url']);
    }

    public function test_a_card_lists_its_three_best_findings_and_the_desk_holds_the_rest(): void
    {
        $gbp = $this->gbp()['asset'];
        $rows = [];
        for ($i = 1; $i <= 7; $i++) {
            $rows[] = ['key' => 'standard:s'.$i, 'title' => 'Harita işi '.$i, 'reason' => 'Neden '.$i, 'priority' => $i,
                'evidence' => [], 'action_type' => 'gbp_standard', 'action' => ['standard_id' => 's'.$i]];
        }
        app(GbpSuggestions::class)->replaceGroup($gbp, 'standard', $rows, sweep: false);

        $page = Livewire::test(BrandPagePanel::class, ['brandId' => $this->brand->id])
            ->assertSee('Harita işi 1')->assertDontSee('Harita işi 7')->assertSee('Profil masası');
        $this->assertCount(BrandPageReader::FINDINGS, collect($page->viewData('cards'))->firstWhere('key', 'gbp')['findings']);
    }

    public function test_passive_brand_is_marked_and_says_it_is_not_served(): void
    {
        $this->brand->customer->update(['status' => CustomerStatus::Inactive]);

        $this->get(route('operator.brand', ['brand' => $this->brand->id]))->assertOk()
            ->assertSee('data-brand-state="passive"', false)
            ->assertSee('Pasif')
            ->assertSee('data-brand-not-served', false);
    }

    /** @return Collection<string, array<string, mixed>> the period numbers the channel cards show */
    public function test_musteri_ayrildi_stops_the_work_ends_the_agreement_and_lists_the_accesses_to_give_back(): void
    {
        DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_ads']);
        $agreement = Agreement::query()->create(['brand_id' => $this->brand->id, 'customer_id' => $this->brand->customer_id, 'kind' => 'monthly', 'status' => 'active', 'fee' => 14000, 'starts_on' => now()->subMonths(3)->toDateString()]);

        $page = Livewire::withQueryParams(['tab' => 'ayarlar'])->test(BrandShow::class, ['brand' => (string) $this->brand->id])
            ->assertSeeHtml('data-brand-leave-button')->assertSee('1 anlaşma bugün biter')->assertDontSeeHtml('data-brand-release');

        $page->call('customerLeft')->assertSeeHtml('data-brand-back-button')->assertSeeHtml('data-brand-release')->assertSee('Google Ads')
            ->assertDontSeeHtml('data-brand-stop-button')->assertSee('Ayrıldı');
        $this->assertSame(CustomerStatus::Archived, $this->brand->customer->fresh()->status);
        $this->assertFalse($this->brand->fresh()->isOperational());
        $this->assertSame(0, Brand::query()->operational()->whereKey($this->brand->id)->count(), 'no scheduled work finds a departed brand');
        $this->assertSame('ended', $agreement->fresh()->status);
        $this->assertSame(now('Europe/Istanbul')->toDateString(), $agreement->fresh()->ends_on->toDateString());

        $page->call('customerBack')->assertSeeHtml('data-brand-stop-button');
        $this->assertSame(CustomerStatus::Active, $this->brand->customer->fresh()->status);
        $this->assertSame('ended', $agreement->fresh()->status);
    }

    public function test_marka_ayarlari_is_one_page_and_markayi_durdur_stops_and_starts_the_service(): void
    {
        Brand::factory()->create(['customer_id' => $this->brand->customer_id, 'name' => 'Panorama Kızılay']);

        $page = Livewire::withQueryParams(['tab' => 'ayarlar'])->test(BrandShow::class, ['brand' => (string) $this->brand->id])
            ->assertSeeHtml('data-brand-info')->assertSeeHtml('data-brand-files')->assertSeeHtml('data-brand-stop-button')
            ->assertDontSeeHtml('data-settings-nav')
            ->assertSee('Aynı müşterinin markaları da birlikte durur: Panorama Kızılay.');

        $page->call('toggleService')->assertSeeHtml('data-brand-start-button')->assertSee('Marka durduruldu');
        $this->assertSame(CustomerStatus::Inactive, $this->brand->customer->fresh()->status);
        $this->assertFalse($this->brand->fresh()->isOperational());

        $page->call('toggleService')->assertSeeHtml('data-brand-stop-button');
        $this->assertSame(CustomerStatus::Active, $this->brand->customer->fresh()->status);
    }

    private function kpis(int $days = 28): Collection
    {
        $reader = app(BrandOverviewReader::class);
        $models = $reader->assetModels($this->brand);

        return collect($reader->kpis($this->brand, $models, $reader->assetCards($models), $days))->keyBy('key');
    }

    /** A bound Google Ads account with $days days (before today) of 2 campaigns: 30 cost and 1 conversion a day. */
    private function googleAds(int $days): DigitalAsset
    {
        config(['moxdop.google.client_id' => 'cid', 'moxdop.google.client_secret' => 'csecret', 'moxdop.google.developer_token' => 'devtoken']);
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_ads', 'module_id' => 'google_ads', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Ads']);
        $integration = CoreIntegration::query()->where('provider', 'google')->first() ?? CoreIntegration::factory()->google()->create(['status' => CoreIntegration::STATUS_ACTIVE]);
        $integration->update(['status' => CoreIntegration::STATUS_ACTIVE, 'config' => ['granted_scopes' => [GoogleScopes::ADWORDS]]]);
        CoreIntegrationCredential::factory()->provider()->create(['integration_id' => $integration->id, 'encrypted_payload' => ['client_id' => 'cid', 'client_secret' => 'csecret', 'developer_token' => 'devtoken']]);
        CoreIntegrationCredential::factory()->authorization()->create(['integration_id' => $integration->id, 'encrypted_payload' => ['access_token' => 'a', 'refresh_token' => 'r', 'scope' => GoogleScopes::ADWORDS], 'expires_at' => now()->addHour()]);
        $resource = CoreExternalResource::factory()->create(['integration_id' => $integration->id, 'provider' => 'google', 'resource_type' => GoogleResourceType::GOOGLE_ADS_CUSTOMER,
            'external_id' => '1112223333', 'status' => CoreExternalResource::STATUS_AVAILABLE, 'metadata' => ['timezone' => 'Europe/Istanbul', 'currency' => 'TRY']]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $asset->id, 'external_resource_id' => $resource->id, 'capability' => GoogleAdsSpecialistBindingResolver::CAPABILITY, 'status' => CoreAssetBinding::STATUS_ACTIVE]);
        for ($day = 1; $day <= $days; $day++) {
            foreach ([['101', 20, 1], ['102', 10, 0]] as [$campaign, $cost, $conversions]) {
                $this->insertFacts('google_ads_campaign_daily', ['campaign_id' => $campaign, 'reporting_date' => now('Europe/Istanbul')->subDays($day)->toDateString(),
                    'impressions' => 100, 'clicks' => 5, 'cost_micros' => 0, 'cost_amount' => $cost, 'conversions' => $conversions, 'currency' => 'TRY', 'metadata' => '{}',
                    'digital_asset_id' => null, 'external_resource_id' => $resource->id, 'customer_id' => '1112223333', 'source_timezone' => 'Europe/Istanbul',
                    'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(), 'record_fingerprint' => bin2hex(random_bytes(32)),
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return $asset;
    }

    /** @return array{asset: DigitalAsset, resource: CoreExternalResource} a bound İşletme Profili */
    private function gbp(): array
    {
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => DigitalAssetStatus::Active, 'name' => 'Panorama Çankaya']);
        $resource = CoreExternalResource::factory()->create(['provider' => 'google', 'resource_type' => 'google_business_profile', 'external_id' => 'locations/22',
            'status' => CoreExternalResource::STATUS_AVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $asset->id, 'external_resource_id' => $resource->id, 'capability' => 'google_business_profile', 'status' => CoreAssetBinding::STATUS_ACTIVE]);

        return ['asset' => $asset, 'resource' => $resource];
    }
}
