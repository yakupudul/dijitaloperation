<?php

namespace Tests\Feature\Panel;

use App\Enums\DigitalAssetStatus;
use App\Livewire\Operator\Portfolio\BrandPanelTab;
use App\Models\Brand;
use App\Models\ConversionFeedback;
use App\Models\CoreAssetBinding;
use App\Models\CoreExternalResource;
use App\Models\CoreIntegration;
use App\Models\CoreIntegrationCredential;
use App\Models\DigitalAsset;
use App\Models\User;
use App\Panel\Models\AccessRole;
use App\Panel\Models\PanelBrandSetting;
use App\Panel\Models\PanelPerson;
use App\Panel\Services\PanelLeads;
use App\Panel\Support\PanelStages;
use App\Services\Integrations\Google\GoogleMeasurement;
use App\Services\Marketing\AdFeedback;
use App\Support\Integrations\Google\GoogleResourceType;
use App\Support\Integrations\Google\GoogleScopes;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Reklama geri bildirim: an appointment or an arrival of a person who came from an ad goes back to the click. */
final class AdFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    private array $writes = [];

    private bool $actionsExist = false;

    /** @var array<int, string> index => message Google answers for that conversion */
    private array $refuse = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        AccessRole::ensureDefaults();
        config(['moxdop.google.client_id' => 'cid', 'moxdop.google.client_secret' => 'csecret', 'moxdop.google.developer_token' => 'devtoken']);
        $scopes = [GoogleScopes::ADWORDS, ...GoogleMeasurement::SCOPES];
        $integration = CoreIntegration::factory()->google()->create(['status' => CoreIntegration::STATUS_ACTIVE, 'config' => ['granted_scopes' => $scopes]]);
        CoreIntegrationCredential::factory()->provider()->create(['integration_id' => $integration->id, 'encrypted_payload' => ['client_id' => 'cid', 'client_secret' => 'csecret', 'developer_token' => 'devtoken']]);
        CoreIntegrationCredential::factory()->authorization()->create(['integration_id' => $integration->id, 'encrypted_payload' => ['access_token' => 'a', 'refresh_token' => 'r', 'scope' => implode(' ', $scopes)], 'expires_at' => now()->addDays(30)]);
        $this->brand = Brand::factory()->create(['name' => 'Akasya']);
        $ads = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_ads', 'module_id' => 'google_ads', 'status' => DigitalAssetStatus::Active]);
        $resource = CoreExternalResource::factory()->create(['integration_id' => $integration->id, 'provider' => 'google', 'resource_type' => GoogleResourceType::GOOGLE_ADS_CUSTOMER,
            'external_id' => '1112223333', 'status' => CoreExternalResource::STATUS_AVAILABLE, 'metadata' => ['manager_customer_id' => '9998887777']]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $ads->id, 'external_resource_id' => $resource->id, 'capability' => 'google_ads', 'status' => CoreAssetBinding::STATUS_ACTIVE]);

        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'googleAds:search')) {
                return Http::response(['results' => $this->actionsExist ? [
                    ['conversionAction' => ['name' => 'MoxDOP · Randevu (panelden)', 'resourceName' => 'customers/1112223333/conversionActions/71']],
                    ['conversionAction' => ['name' => 'MoxDOP · Gelen kişi (panelden)', 'resourceName' => 'customers/1112223333/conversionActions/72']],
                ] : []]);
            }
            $this->writes[] = [$url, $request->data()];
            if (str_contains($url, 'conversionActions:mutate')) {
                $this->actionsExist = true;

                return Http::response(['results' => []]);
            }
            if (str_contains($url, ':uploadClickConversions')) {
                $errors = [];
                foreach ($this->refuse as $index => $message) {
                    $errors[] = ['message' => $message, 'location' => ['fieldPathElements' => [['fieldName' => 'conversions', 'index' => $index]]]];
                }

                return Http::response($errors === [] ? ['results' => [[]]] : ['partialFailureError' => ['details' => [['errors' => $errors]]], 'results' => []]);
            }

            return Http::response([]);
        });
    }

    /** @param array<string, mixed> $meta */
    private function person(string $name, string $phone, array $meta, string $source = 'web_form'): PanelPerson
    {
        return app(PanelLeads::class)->record($this->brand->id, ['name' => $name, 'phone' => $phone, 'meta' => $meta], $source);
    }

    public function test_an_appointment_of_an_ad_click_is_uploaded_a_day_later_and_only_once(): void
    {
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $leads = app(PanelLeads::class);
        $fromAd = $this->person('Ayşe Yılmaz', '05321112233', ['gclid' => 'Cj0KCQiA-test-click-000000001', 'page' => 'https://akasya.test/']);
        $organic = $this->person('Mehmet Kaya', '05321112244', ['page' => 'https://akasya.test/']);
        $whatsapp = $this->person('Zeynep Ak', '05321112255', ['channel' => 'whatsapp', 'ad' => ['id' => '12001', 'clid' => 'ctwa-abc']], 'meta_ads');

        $leads->setStage($fromAd, PanelStages::REACHED);
        $this->assertSame(0, ConversionFeedback::query()->count(), 'a call is not a result');
        $leads->setStage($fromAd, PanelStages::APPOINTMENT);
        $leads->setStage($organic, PanelStages::APPOINTMENT);
        $leads->setStage($whatsapp, PanelStages::APPOINTMENT);

        $rows = ConversionFeedback::query()->orderBy('id')->get();
        $this->assertSame([['google', 'appointment'], ['meta', 'appointment']], $rows->map(fn ($r) => [$r->network, $r->event])->all());

        $feedback = app(AdFeedback::class);
        $this->assertSame(['sent' => 0, 'failed' => 0, 'waiting' => 0], $feedback->send(), 'a click of today is not known to Google yet');
        $this->assertSame([], $this->writes);

        CarbonImmutable::setTestNow('2026-12-11 11:00:00');
        $r = $feedback->send();
        $this->assertSame(1, $r['sent'], (string) json_encode([$r, ConversionFeedback::query()->get(['status', 'detail', 'happened_at'])->toArray()]));
        $this->assertCount(2, $this->writes);
        $created = $this->writes[0][1]['operations'];
        $this->assertSame(['MoxDOP · Randevu (panelden)'], array_column(array_column($created, 'create'), 'name'));
        $this->assertFalse($created[0]['create']['primaryForGoal'], 'bidding is not changed');
        $upload = $this->writes[1][1];
        $this->assertTrue($upload['partialFailure']);
        $this->assertSame([['gclid' => 'Cj0KCQiA-test-click-000000001', 'conversionAction' => 'customers/1112223333/conversionActions/71', 'conversionDateTime' => '2026-12-10 13:00:00+03:00']], $upload['conversions']);
        $this->assertStringNotContainsString('Ayşe', (string) json_encode($this->writes));
        $this->assertStringNotContainsString('532111', (string) json_encode($this->writes));

        $feedback->send();
        $this->assertCount(2, $this->writes, 'nothing is sent twice, and nothing goes to Meta');
        $this->assertSame(ConversionFeedback::WAITING, $rows[1]->fresh()->status);

        $leads->setStage($fromAd, PanelStages::CAME);
        CarbonImmutable::setTestNow('2026-12-12 12:00:00');
        $this->assertSame(1, $feedback->send()['sent']);
        $this->assertSame('customers/1112223333/conversionActions/72', $this->writes[2][1]['conversions'][0]['conversionAction']);
    }

    public function test_a_refused_click_is_tried_again_and_a_closed_brand_sends_nothing(): void
    {
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->actionsExist = true;
        $person = $this->person('Ayşe Yılmaz', '05321112233', ['gclid' => 'Cj0KCQiA-test-click-000000002']);
        app(PanelLeads::class)->setStage($person, PanelStages::APPOINTMENT);
        CarbonImmutable::setTestNow('2026-12-11 11:00:00');
        $feedback = app(AdFeedback::class);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        $this->actingAs($admin);
        $tab = Livewire::test(BrandPanelTab::class, ['brandId' => $this->brand->id])->assertSee('bildiriliyor')->assertSee('0 bildirildi, 1 bekliyor');
        $tab->call('adFeedback', false)->assertSee('bildirim kapalı');
        $this->assertFalse(PanelBrandSetting::forBrand($this->brand->id)->ad_feedback);
        $this->assertSame(1, $feedback->send()['waiting']);
        $this->assertSame([], $this->writes);

        $tab->call('adFeedback', true);
        $this->refuse = [0 => 'The click is too recent.'];
        $this->assertSame(['sent' => 0, 'failed' => 0, 'waiting' => 1], $feedback->send());
        $row = ConversionFeedback::query()->firstOrFail();
        $this->assertSame(1, $row->attempts);
        $this->assertSame('The click is too recent.', $row->detail);

        $this->refuse = [];
        $this->assertSame(1, $feedback->send()['sent']);
        $this->assertSame(ConversionFeedback::SENT, $row->fresh()->status);
    }
}
