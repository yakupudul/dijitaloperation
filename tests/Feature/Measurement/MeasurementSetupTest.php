<?php

namespace Tests\Feature\Measurement;

use App\Enums\CustomerStatus;
use App\Enums\DigitalAssetStatus;
use App\Models\Brand;
use App\Models\CoreAssetBinding;
use App\Models\CoreExternalResource;
use App\Models\CoreIntegration;
use App\Models\CoreIntegrationCredential;
use App\Models\Customer;
use App\Models\DigitalAsset;
use App\Models\User;
use App\Services\Integrations\Google\GoogleApiClient;
use App\Services\Integrations\Google\GoogleMeasurement;
use App\Services\Measurement\MeasurementSetup;
use App\Support\Integrations\Google\GoogleResourceType;
use App\Support\Integrations\Google\GoogleScopes;
use App\Support\Roles;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

/**
 * Ölçüm kurulumu (yakup 2026-11-13): one standard per brand site; create-only writes, no double counting.
 */
final class MeasurementSetupTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private array $writes = [];

    /** @var list<array<string, mixed>>|null the account's conversion actions, when a test needs its own */
    private ?array $adsActions = null;

    /** @var list<string> */
    private array $keyEvents = [];

    private string $homeHtml = '<html><head></head><body>Merhaba</body></html>';

    /** @var list<array<string, mixed>> variables already in the GTM workspace */
    private array $existingVariables = [];

    /** @var list<array<string, mixed>> tags already in the GTM workspace */
    private array $existingTags = [];

    /** How many Tag Manager calls still answer 429 (quota exceeded). */
    private int $quotaHits = 0;

    /** @var list<string> Tag Manager read urls */
    private array $gtmReads = [];

    /** @var list<array<string, string>> */
    private array $accountProperties = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Sleep::fake();
        config(['moxdop.google.client_id' => 'cid', 'moxdop.google.client_secret' => 'csecret', 'moxdop.google.developer_token' => 'devtoken']);
        $scopes = [GoogleScopes::ADWORDS, GoogleScopes::ANALYTICS_READONLY, GoogleScopes::SEARCH_CONSOLE_READONLY, ...GoogleMeasurement::SCOPES];
        $integration = CoreIntegration::factory()->google()->create(['status' => CoreIntegration::STATUS_ACTIVE, 'config' => ['granted_scopes' => $scopes]]);
        CoreIntegrationCredential::factory()->provider()->create(['integration_id' => $integration->id, 'encrypted_payload' => ['client_id' => 'cid', 'client_secret' => 'csecret', 'developer_token' => 'devtoken']]);
        CoreIntegrationCredential::factory()->authorization()->create(['integration_id' => $integration->id, 'encrypted_payload' => ['access_token' => 'a', 'refresh_token' => 'r', 'scope' => implode(' ', $scopes)], 'expires_at' => now()->addHour()]);

        $this->brand = Brand::factory()->create(['customer_id' => Customer::factory()->create(['status' => CustomerStatus::Active])->id]);
        DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'domain' => 'ornekklinik.com', 'primary_url' => 'https://ornekklinik.com', 'status' => DigitalAssetStatus::Active]);
        $ads = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_ads', 'module_id' => 'google_ads', 'status' => DigitalAssetStatus::Active]);
        $resource = CoreExternalResource::factory()->create(['integration_id' => $integration->id, 'provider' => 'google', 'resource_type' => GoogleResourceType::GOOGLE_ADS_CUSTOMER,
            'external_id' => '1112223333', 'status' => CoreExternalResource::STATUS_AVAILABLE, 'metadata' => ['manager_customer_id' => '9998887777']]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $ads->id, 'external_resource_id' => $resource->id, 'capability' => 'google_ads', 'status' => CoreAssetBinding::STATUS_ACTIVE]);

        Http::fake(function (Request $request) {
            $url = $request->url();
            $method = strtolower($request->method());
            if (str_starts_with($url, 'https://ornekklinik.com')) {
                return Http::response($this->homeHtml);
            }
            if (str_contains($url, 'googleAds:search')) {
                $query = (string) ($request->data()['query'] ?? '');
                if (str_contains($query, 'customer_conversion_goal')) {
                    return Http::response(['results' => [['customerConversionGoal' => ['category' => 'GET_DIRECTIONS', 'origin' => 'GOOGLE_HOSTED', 'biddable' => true]]]]);
                }
                $existing = $this->adsActions ?? [['conversionAction' => ['name' => 'Eski WhatsApp (GA4)', 'category' => 'CONTACT', 'status' => 'ENABLED', 'primaryForGoal' => true, 'type' => 'GOOGLE_ANALYTICS_4_CUSTOM']]];
                if (str_contains($query, 'tag_snippets')) {
                    return Http::response(['results' => array_map(fn (string $label, string $code): array => ['conversionAction' => ['name' => 'MoxDOP · '.$label, 'primaryForGoal' => true,
                        'tagSnippets' => [['eventSnippet' => "gtag('event', 'conversion', {'send_to': 'AW-555/".$code."'});"]]]], ['Telefon tıklaması', 'WhatsApp tıklaması', 'Form gönderimi'], ['tel1', 'wa1', 'form1'])]);
                }

                return Http::response(['results' => $existing]);
            }
            if (str_starts_with($url, 'https://tagmanager.googleapis.com/') && $this->quotaHits > 0) {
                $this->quotaHits--;

                return Http::response(['error' => ['code' => 429, 'message' => "Quota exceeded for quota metric 'Queries' and limit 'Queries per minute per user'", 'status' => 'RESOURCE_EXHAUSTED']], 429);
            }
            if ($method === 'get' && str_starts_with($url, 'https://tagmanager.googleapis.com/')) {
                $this->gtmReads[] = strtok($url, '?');
            }
            if ($method !== 'get') {
                $this->writes[] = [$method, $url, $request->data()];
            }

            return Http::response($this->google($method, $url, $request->data()));
        });
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function google(string $method, string $url, array $body): array
    {
        $gtm = 'https://tagmanager.googleapis.com/tagmanager/v2/accounts/42/containers';

        return match (true) {
            $method === 'post' && str_ends_with($url, 'v1beta/properties') => ['name' => 'properties/777'],
            $method === 'get' && str_contains($url, 'v1beta/properties?') => ['properties' => $this->accountProperties],
            str_ends_with($url, '/dataStreams') => $method === 'post' ? ['webStreamData' => ['measurementId' => 'G-NEW12345', 'defaultUri' => 'https://ornekklinik.com']] : ['dataStreams' => []],
            str_ends_with($url, '/keyEvents') => $method === 'post' ? ['eventName' => $body['eventName']] : ['keyEvents' => array_map(fn (string $e): array => ['eventName' => $e], $this->keyEvents)],
            str_ends_with($url, '/googleAdsLinks') => $method === 'post' ? ['customerId' => '1112223333'] : ['googleAdsLinks' => []],
            str_contains($url, 'tagmanager/v2/accounts') && str_ends_with($url, '/v2/accounts') => ['account' => [['accountId' => '42', 'name' => 'Moximu']]],
            $url === $gtm => $method === 'post' ? ['accountId' => '42', 'containerId' => '9', 'publicId' => 'GTM-NEW1'] : ['container' => []],
            str_ends_with($url, '/workspaces') => ['workspace' => [['workspaceId' => '3', 'name' => 'Default Workspace']]],
            str_contains($url, '/built_in_variables') => $method === 'post' ? [] : ['builtInVariable' => [['type' => 'pageUrl']]],
            str_ends_with($url, '/triggers') => $method === 'post' ? ['triggerId' => (string) (100 + count($this->writes))] : ['trigger' => []],
            str_ends_with($url, '/tags') => $method === 'post' ? ['tagId' => '1'] : ['tag' => $this->existingTags],
            $method === 'put' && str_contains($url, '/tags/') => $body,
            $method === 'get' && str_ends_with($url, '/variables') => ['variable' => $this->existingVariables],
            str_ends_with($url, '/version_headers:latest') => ['containerVersionId' => '16', 'name' => 'MoxDOP dönüşüm kimliği düzeltmesi 2026-11-15 20:10'],
            str_ends_with($url, '/versions:live') => ['containerVersionId' => '15'],
            str_ends_with($url, ':create_version') => ['containerVersion' => ['containerVersionId' => '5']],
            str_ends_with($url, ':publish') => ['containerVersion' => ['containerVersionId' => '5']],
            str_contains($url, 'conversionActions:mutate') => ['results' => [['resourceName' => 'x']]],
            default => [],
        };
    }

    public function test_a_new_site_gets_the_whole_standard_with_create_only_writes(): void
    {
        $result = app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123', 'gtm_account' => '42']);

        $this->assertFalse($result['stopped']);
        $this->assertSame('G-NEW12345', $result['measurement_id']);
        $this->assertSame('GTM-NEW1', $result['container']);
        $this->assertSame('5', $result['published_version']);
        foreach ($this->writes as [$method, $url]) {
            $this->assertNotSame('delete', $method);
            $this->assertTrue(GoogleApiClient::measurementWriteAllowed($method, $url) || str_contains($url, 'conversionActions:mutate'), $method.' '.$url);
        }
        $keyEvents = collect($this->writes)->filter(fn ($w): bool => str_ends_with($w[1], '/keyEvents'))->pluck('2.eventName')->all();
        $this->assertSame(['phone_click', 'whatsapp_click', 'generate_lead'], $keyEvents);

        // Ads: three WEBPAGE creates; WhatsApp (CONTACT) already has a working primary action, so ours is secondary.
        $ads = collect($this->writes)->first(fn ($w): bool => str_contains($w[1], 'conversionActions:mutate'));
        $creates = collect($ads[2]['operations'])->pluck('create')->keyBy('name');
        $this->assertCount(3, $creates);
        $this->assertFalse($creates['MoxDOP · WhatsApp tıklaması']['primaryForGoal']);
        $this->assertTrue($creates['MoxDOP · Telefon tıklaması']['primaryForGoal']);
        $this->assertSame(['create'], array_unique(array_merge(...array_map('array_keys', $ads[2]['operations']))));

        $tags = collect($this->writes)->filter(fn ($w): bool => str_ends_with($w[1], '/tags'))->pluck('2.name')->all();
        $this->assertContains('MoxDOP · Google etiketi (GA4)', $tags);
        $this->assertContains('MoxDOP · Ads · WhatsApp tıklaması', $tags);
        $this->assertContains('MoxDOP · GA4 · Form gönderimi', $tags);
        $awct = collect($this->writes)->first(fn ($w): bool => ($w[2]['name'] ?? '') === 'MoxDOP · Ads · Telefon tıklaması');
        $this->assertSame('tel1', collect($awct[2]['parameter'])->firstWhere('key', 'conversionLabel')['value']);
        $this->assertTrue(collect($this->writes)->contains(fn ($w): bool => $w[0] === 'put' && str_contains($w[1], 'webmasters/v3/sites/https%3A%2F%2Fornekklinik.com%2F')));
        $this->assertFalse($result['site_has_container']);
    }

    public function test_a_repeated_run_reuses_the_property_it_opened_for_the_site_instead_of_a_second_one(): void
    {
        // yakup 2026-12-08 (Ali Akbulut): the paused call was repeated before the brand had a GA4 binding and a second,
        // empty property was created; page views went to one property and the events to the other.
        $this->accountProperties = [['name' => 'properties/555', 'displayName' => 'Başka site'], ['name' => 'properties/778', 'displayName' => 'www.ornekklinik.com']];

        $result = app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123', 'gtm_account' => '42', 'skip_ads' => true]);

        $this->assertSame('properties/778', $result['property']);
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => $w[0] === 'post' && str_ends_with($w[1], 'v1beta/properties')));
        $this->assertContains('GA4 mülkü properties/778 (bu site için açılmış olan kullanıldı)', $result['skipped']);
    }

    public function test_a_second_website_of_the_brand_gets_its_own_property_and_not_the_first_sites(): void
    {
        // yakup 2026-12-08: izmirdeperde.com belongs to the same brand as deccoperde.com.tr, whose GA4 property is bound.
        $integration = CoreIntegration::query()->firstOrFail();
        $first = DigitalAsset::query()->where('brand_id', $this->brand->id)->where('type', 'website')->firstOrFail();
        $ga4 = CoreExternalResource::factory()->create(['integration_id' => $integration->id, 'provider' => 'google', 'resource_type' => GoogleResourceType::GA4_PROPERTY,
            'external_id' => 'properties/440', 'status' => CoreExternalResource::STATUS_AVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $first->id, 'external_resource_id' => $ga4->id, 'capability' => 'ga4', 'status' => CoreAssetBinding::STATUS_ACTIVE]);
        $second = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'domain' => 'ikincisite.com', 'primary_url' => 'https://ikincisite.com', 'status' => DigitalAssetStatus::Active]);
        $setup = app(MeasurementSetup::class);

        $this->assertSame('properties/440', $setup->bindings($this->brand)['ga4']);
        $this->assertNull($setup->bindings($this->brand, $second->id)['ga4']);
        $this->assertSame('1112223333', $setup->bindings($this->brand, $second->id)['google_ads']['customer_id']);

        $result = $setup->apply($this->brand, ['site_id' => $second->id, 'ga4_account' => 'accounts/123', 'gtm_account' => '42', 'skip_ads' => true]);

        $this->assertFalse($result['stopped']);
        $this->assertSame('properties/777', $result['property']);
        $this->assertTrue(collect($this->writes)->contains(fn ($w): bool => $w[0] === 'post' && str_ends_with($w[1], 'v1beta/properties')));
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => str_contains($w[1], 'properties/440')));
    }

    public function test_a_site_id_of_another_brand_is_refused(): void
    {
        $other = DigitalAsset::factory()->create(['type' => 'website', 'domain' => 'baska.com', 'primary_url' => 'https://baska.com', 'status' => DigitalAssetStatus::Active]);

        $this->expectException(RuntimeException::class);
        app(MeasurementSetup::class)->status($this->brand, $other->id);
    }

    public function test_our_google_tag_pointing_at_another_property_is_reported(): void
    {
        $this->existingTags = [['name' => 'MoxDOP · Google etiketi (GA4)', 'type' => 'googtag', 'parameter' => [['type' => 'template', 'key' => 'tagId', 'value' => 'G-OLD99999']]]];

        $result = app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123', 'gtm_account' => '42', 'skip_ads' => true]);

        $this->assertTrue(collect($result['warnings'])->contains(fn (string $w): bool => str_contains($w, 'G-OLD99999') && str_contains($w, 'G-NEW12345')));
    }

    public function test_tag_manager_calls_are_paced_under_the_per_minute_quota(): void
    {
        $waits = [];
        Sleep::whenFakingSleep(function ($duration) use (&$waits): void {
            $waits[] = (int) $duration->totalMilliseconds;
        });

        app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123', 'gtm_account' => '42', 'skip_ads' => true]);

        // Back-to-back GTM calls wait up to ~4 s each (15 a minute), so the run never bursts past the quota.
        $this->assertGreaterThan(10, count($waits));
        $this->assertLessThanOrEqual(4100, max($waits));
        $this->assertGreaterThan(3000, max($waits));
    }

    public function test_a_run_out_of_time_pauses_and_the_same_call_goes_on_and_publishes(): void
    {
        $this->quotaHits = 1; // the first GTM call answers 429: waiting a minute would pass the call's ~60 s

        $first = app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123', 'gtm_account' => '42', 'skip_ads' => true]);
        $this->assertTrue($first['paused']);
        $this->assertStringContainsString('tekrarla', $first['reason']);
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => str_ends_with($w[1], ':publish')));

        $this->travel(62)->seconds();
        $second = app(MeasurementSetup::class)->apply($this->brand, ['property_id' => '777', 'gtm_account' => '42', 'skip_ads' => true]);
        $this->assertFalse($second['stopped']);
        $this->assertSame('5', $second['published_version']);
    }

    public function test_accounts_keeps_the_tag_manager_lists_and_can_skip_containers(): void
    {
        $setup = app(MeasurementSetup::class);

        $short = $setup->accounts(['containers' => false]);
        $this->assertSame([['account_id' => '42', 'name' => 'Moximu']], $short['gtm']);
        $this->assertSame(['https://tagmanager.googleapis.com/tagmanager/v2/accounts'], $this->gtmReads);

        $full = $setup->accounts();
        $setup->accounts(['gtm_account' => '42']);
        $this->assertSame([], $full['gtm'][0]['containers']);
        $this->assertSame(1, collect($this->gtmReads)->filter(fn (string $u): bool => str_ends_with($u, '/v2/accounts'))->count());
        $this->assertSame(1, collect($this->gtmReads)->filter(fn (string $u): bool => str_ends_with($u, '/accounts/42/containers'))->count());

        $this->quotaHits = 99;
        Cache::flush();
        $failed = $setup->accounts();
        $this->assertSame([], $failed['gtm']);
        $this->assertStringContainsString('1 dakika sonra', $failed['gtm_error']);
        $this->assertArrayHasKey('ga4', $failed);
    }

    public function test_a_property_that_already_counts_its_own_conversions_stops_before_tags_and_ads(): void
    {
        $this->keyEvents = ['whatsapp_tiklama'];

        $result = app(MeasurementSetup::class)->apply($this->brand, ['property_id' => '555', 'gtm_account' => '42']);

        $this->assertTrue($result['stopped']);
        $this->assertStringContainsString('whatsapp_tiklama', $result['reason']);
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => str_contains($w[1], 'conversionActions') || str_contains($w[1], 'tagmanager')));
    }

    public function test_a_google_tag_already_hard_coded_on_the_site_is_not_loaded_twice(): void
    {
        $this->homeHtml = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-NEW12345"></script>';

        app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123', 'gtm_account' => '42', 'skip_ads' => true]);

        $tags = collect($this->writes)->filter(fn ($w): bool => str_ends_with($w[1], '/tags'))->pluck('2.name')->all();
        $this->assertNotContains('MoxDOP · Google etiketi (GA4)', $tags);
        $this->assertContains('MoxDOP · GA4 · Telefon tıklaması', $tags);
    }

    public function test_without_the_measurement_permissions_nothing_runs_and_the_connect_link_is_given(): void
    {
        $integration = CoreIntegration::query()->first();
        $integration->forceFill(['config' => ['granted_scopes' => [GoogleScopes::ADWORDS]]])->save();

        try {
            app(MeasurementSetup::class)->apply($this->brand, ['ga4_account' => 'accounts/123']);
            $this->fail('should stop');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('measurement=1', $e->getMessage());
        }
        $this->assertSame([], $this->writes);
    }

    public function test_the_write_allow_list_refuses_deletes_and_other_endpoints(): void
    {
        $this->assertFalse(GoogleApiClient::measurementWriteAllowed('delete', 'https://analyticsadmin.googleapis.com/v1beta/properties/1'));
        $this->assertFalse(GoogleApiClient::measurementWriteAllowed('post', 'https://analyticsadmin.googleapis.com/v1beta/properties/1:delete'));
        $this->assertFalse(GoogleApiClient::measurementWriteAllowed('put', 'https://tagmanager.googleapis.com/tagmanager/v2/accounts/1/containers/2/workspaces/3/tags/4'));
        $this->assertTrue(GoogleApiClient::measurementWriteAllowed('post', 'https://tagmanager.googleapis.com/tagmanager/v2/accounts/1/containers/2/versions/5:publish'));
        $this->expectException(RuntimeException::class);
        app(GoogleApiClient::class)->createAdsConversionActions(CoreIntegration::query()->first(), '1112223333', [['name' => 'x', 'type' => 'UPLOAD_CLICKS']]);
    }

    public function test_primary_or_secondary_changes_only_that_setting_and_never_leaves_the_account_without_a_primary(): void
    {
        $setup = app(MeasurementSetup::class);
        $same = $setup->primaryForGoal($this->brand, ['names' => ['Eski WhatsApp (GA4)', 'Olmayan eylem'], 'primary' => true]);
        $this->assertSame([[], ['Eski WhatsApp (GA4)'], ['Olmayan eylem']], [$same['changed'], $same['unchanged'], $same['not_found']]);
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => str_contains($w[1], 'conversionActions')), 'nothing to change, nothing written');

        $client = app(GoogleApiClient::class);
        $client->setAdsConversionPrimary(CoreIntegration::query()->first(), '111-222-3333', ['customers/1112223333/conversionActions/77'], false, '9998887777');
        $write = collect($this->writes)->last();
        $this->assertStringContainsString('customers/1112223333/conversionActions:mutate', $write[1]);
        $this->assertSame([['update' => ['resourceName' => 'customers/1112223333/conversionActions/77', 'primaryForGoal' => false], 'updateMask' => 'primary_for_goal']], $write[2]['operations']);

        try {
            $client->setAdsConversionPrimary(CoreIntegration::query()->first(), '1112223333', ['customers/999/conversionActions/77'], false);
            $this->fail('another customer\'s action must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('izinli değil', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('birincil dönüşüm bırakmıyor');
        $setup->primaryForGoal($this->brand, ['names' => ['Eski WhatsApp (GA4)'], 'primary' => false]);
    }

    public function test_googles_own_action_leaves_bidding_through_its_goal_and_only_when_the_goal_holds_nothing_else(): void
    {
        $hosted = fn (string $name): array => ['conversionAction' => ['resourceName' => 'customers/1112223333/conversionActions/'.crc32($name), 'name' => $name, 'category' => 'GET_DIRECTIONS', 'origin' => 'GOOGLE_HOSTED', 'status' => 'ENABLED', 'primaryForGoal' => true, 'type' => 'GOOGLE_HOSTED']];
        $keep = ['conversionAction' => ['resourceName' => 'customers/1112223333/conversionActions/5', 'name' => 'WhatsApp', 'category' => 'CONTACT', 'origin' => 'WEBSITE', 'status' => 'ENABLED', 'primaryForGoal' => true, 'type' => 'WEBPAGE']];
        $setup = app(MeasurementSetup::class);

        $this->adsActions = [$hosted('Yerel işlemler - Yol tarifi'), $keep];
        $result = $setup->primaryForGoal($this->brand, ['names' => ['Yerel işlemler - Yol tarifi'], 'primary' => false]);
        $this->assertSame([['Yerel işlemler - Yol tarifi'], ['GET_DIRECTIONS~GOOGLE_HOSTED'], 1], [$result['changed'], $result['via_goal'], $result['primary_left']]);
        $write = collect($this->writes)->last();
        $this->assertStringContainsString('customers/1112223333/customerConversionGoals:mutate', $write[1]);
        $this->assertSame([['update' => ['resourceName' => 'customers/1112223333/customerConversionGoals/GET_DIRECTIONS~GOOGLE_HOSTED', 'biddable' => false], 'updateMask' => 'biddable']], $write[2]['operations']);
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => str_contains($w[1], 'conversionActions:mutate')), 'the action itself is never written');

        $this->adsActions = [$hosted('Yerel işlemler - Yol tarifi'), $hosted('Başka yol tarifi'), $keep];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Başka yol tarifi');
        $setup->primaryForGoal($this->brand, ['names' => ['Yerel işlemler - Yol tarifi'], 'primary' => false]);
    }

    public function test_the_connect_link_asks_for_the_measurement_permissions(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        CoreIntegration::query()->first()->forceFill(['config' => ['granted_scopes' => []]])->save();

        $location = (string) $this->actingAs($admin)->get(app(GoogleMeasurement::class)->connectUrl())->headers->get('Location');

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('tagmanager.publish', $query['scope']);
        $this->assertStringContainsString('analytics.edit', $query['scope']);
        $this->assertSame('consent', $query['prompt']);
    }

    public function test_conversion_tags_with_an_aw_prefixed_id_are_repaired_and_published(): void
    {
        $awct = fn (string $id, string $tagId): array => ['tagId' => $tagId, 'name' => 'Ads '.$tagId, 'type' => 'awct', 'fingerprint' => 'f'.$tagId, 'firingTriggerId' => ['7'],
            'parameter' => [['type' => 'template', 'key' => 'conversionId', 'value' => $id], ['type' => 'template', 'key' => 'conversionLabel', 'value' => 'lbl'.$tagId]]];
        $this->existingTags = [$awct('18427773438', '25'), $awct('AW-18427773438', '26'), $awct('AW-18427773438', '27'),
            ['tagId' => '8', 'name' => 'GA4', 'type' => 'gaawe', 'parameter' => [['type' => 'template', 'key' => 'conversionId', 'value' => 'AW-1']]]];
        $setup = app(MeasurementSetup::class);

        $dry = $setup->fixConversionIds(['gtm_account' => '42', 'container_id' => '9', 'dry_run' => true]);
        $this->assertSame(['26', '27'], array_column($dry['fixed'], 'tag_id'));
        $this->assertSame([], $this->writes);

        $result = $setup->fixConversionIds(['gtm_account' => '42', 'container_id' => '9']);

        $puts = collect($this->writes)->where(0, 'put')->values();
        $this->assertSame([
            'https://tagmanager.googleapis.com/tagmanager/v2/accounts/42/containers/9/workspaces/3/tags/26',
            'https://tagmanager.googleapis.com/tagmanager/v2/accounts/42/containers/9/workspaces/3/tags/27',
        ], $puts->pluck(1)->all());
        $body = $puts[0][2];
        $this->assertSame('18427773438', collect($body['parameter'])->firstWhere('key', 'conversionId')['value']);
        $this->assertSame('lbl26', collect($body['parameter'])->firstWhere('key', 'conversionLabel')['value']);
        $this->assertSame(['7'], $body['firingTriggerId']);
        $this->assertSame('5', $result['published_version']);
        $this->assertTrue(collect($this->writes)->contains(fn ($w): bool => str_ends_with($w[1], ':publish')));
    }

    public function test_the_tag_update_refuses_anything_but_a_numeric_conversion_id_on_an_ads_tag(): void
    {
        $url = 'https://tagmanager.googleapis.com/tagmanager/v2/accounts/1/containers/2/workspaces/3/tags/4';
        $this->expectException(RuntimeException::class);
        app(GoogleApiClient::class)->updateGtmConversionTag(CoreIntegration::query()->first(), $url, ['type' => 'html', 'parameter' => [['key' => 'conversionId', 'value' => '1']]]);
    }

    public function test_an_id_kept_in_a_constant_variable_points_the_tag_at_the_numeric_constant(): void
    {
        $const = fn (string $name, string $value): array => ['variableId' => $name, 'name' => $name, 'type' => 'c', 'parameter' => [['type' => 'template', 'key' => 'value', 'value' => $value]]];
        $this->existingVariables = [$const('AW tag', 'AW-18427773438'), $const('AW id', '18427773438'), $const('Other', 'AW-555')];
        $awct = fn (string $id, string $tagId): array => ['tagId' => $tagId, 'name' => 'Ads '.$tagId, 'type' => 'awct',
            'parameter' => [['type' => 'template', 'key' => 'conversionId', 'value' => $id], ['type' => 'template', 'key' => 'conversionLabel', 'value' => 'l']]];
        $this->existingTags = [$awct('{{AW id}}', '25'), $awct('{{AW tag}}', '26'), $awct('{{Other}}', '27')];

        $result = app(MeasurementSetup::class)->fixConversionIds(['gtm_account' => '42', 'container_id' => '9']);

        $puts = collect($this->writes)->where(0, 'put')->values();
        $this->assertSame(['26', '27'], array_column($result['fixed'], 'tag_id'));
        $this->assertSame('{{AW id}}', collect($puts[0][2]['parameter'])->firstWhere('key', 'conversionId')['value']);
        $this->assertSame('555', collect($puts[1][2]['parameter'])->firstWhere('key', 'conversionId')['value']);
        $this->assertFalse(collect($this->writes)->contains(fn ($w): bool => str_contains($w[1], '/variables')));
    }

    public function test_a_fix_whose_publication_failed_publishes_its_version_on_the_next_run_with_a_json_object_body(): void
    {
        $sent = [];
        Http::globalRequestMiddleware(function ($request) use (&$sent) {
            if (str_ends_with((string) $request->getUri(), ':publish')) {
                $sent[] = (string) $request->getBody();
            }

            return $request;
        });

        $result = app(MeasurementSetup::class)->fixConversionIds(['gtm_account' => '42', 'container_id' => '9']);

        $this->assertSame('16', $result['published_version']);
        $this->assertSame(['{}'], $sent);
    }
}
