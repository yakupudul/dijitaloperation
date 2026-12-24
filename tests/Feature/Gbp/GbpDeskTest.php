<?php

namespace Tests\Feature\Gbp;

use App\Ai\Agents\GbpBranchPageAgent;
use App\Enums\CustomerStatus;
use App\Http\Controllers\Operator\GbpReviewCardController;
use App\Jobs\Gbp\FillGbpPostQueueJob;
use App\Livewire\Demo\Gbp\OverviewPage;
use App\Livewire\Operator\Gbp\Desk\BranchPagesPage;
use App\Livewire\Operator\Gbp\Desk\DeskPage;
use App\Livewire\Operator\Gbp\Desk\PhotosPage;
use App\Livewire\Operator\Gbp\Desk\ProfileFieldsPage;
use App\Livewire\Operator\Gbp\Desk\ReviewsPage;
use App\Models\AiProduction;
use App\Models\Brand;
use App\Models\BrandOffering;
use App\Models\CoreAssetBinding;
use App\Models\CoreExternalResource;
use App\Models\CoreIntegration;
use App\Models\CoreIntegrationCredential;
use App\Models\Customer;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\GbpBranchPage;
use App\Models\GbpPhoto;
use App\Models\GbpReviewApproval;
use App\Models\GbpReviewFlag;
use App\Models\Page;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Catalog\ServiceCatalogService;
use App\Services\ExternalWrites\ExternalWriteService;
use App\Services\Gbp\Desk\BranchPages;
use App\Services\Gbp\Desk\DeskChecks;
use App\Services\Gbp\Desk\GbpDesk;
use App\Services\Gbp\Desk\GbpPerformance;
use App\Services\Gbp\Desk\PhotoPlan;
use App\Services\Gbp\Desk\ReviewApprovals;
use App\Services\Gbp\Desk\ReviewDesk;
use App\Services\Gbp\Desk\ReviewFlags;
use App\Services\Gbp\GbpDailyWorkspace;
use App\Services\Gbp\ReviewReplyCheck;
use App\Services\Work\DailySend;
use App\Support\LogoAccent;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * ADR-079 İşletme profilleri masası: description / holiday hours / website link written to Google and undone, photos
 * from the brand's site, the branch page (AI text + profile facts, linking the profile to it), the review list and kit,
 * the monthly report, and every tab renders.
 */
final class GbpDeskTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Brand $brand;

    private DigitalAsset $location;

    private DigitalAsset $site;

    private int $resourceId;

    /** Google's live copy of the location (what GET returns; PATCH changes it). */
    private array $live = ['profile' => ['description' => 'Eski açıklama'], 'websiteUri' => 'https://panorama.test/', 'specialHours' => ['specialHourPeriods' => []]];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-06 08:00', 'Europe/Istanbul'));
        $this->seed(RoleAndPermissionSeeder::class);
        config(['moxdop.anthropic.api_key' => 'test-anthropic-value', 'moxdop.google.client_id' => 'cid', 'moxdop.google.client_secret' => 'csecret']);
        CoreIntegration::factory()->anthropic()->create(['status' => CoreIntegration::STATUS_ACTIVE]);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole(Roles::ADMIN);
        $dental = ServiceCategory::query()->firstOrCreate(['code' => 'dental'], ['name' => 'Diş sağlığı', 'normalized_key' => 'dis sagligi']);
        $this->brand = Brand::factory()->create(['customer_id' => Customer::factory()->create(['status' => CustomerStatus::Active])->id, 'name' => 'Panorama', 'sector_id' => $dental->id]);
        $this->site = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'name' => 'panorama.test', 'domain' => 'panorama.test', 'primary_url' => 'https://panorama.test/']);
        $this->location = $this->profile('İşletme Profili · Panorama Çankaya', 'accounts/11/locations/22');
        DB::table('gbp_location_snapshots')->insert(['run_id' => 1, 'external_resource_id' => $this->resourceId, 'location_name' => 'locations/22', 'title' => 'Panorama Çankaya',
            'place_id' => 'ChIJtest123', 'maps_uri' => 'https://maps.google.com/?cid=1', 'website_uri' => 'https://panorama.test/', 'primary_category' => 'Diş kliniği',
            'storefront_address' => json_encode(['addressLines' => ['Atatürk Bulvarı 10'], 'sublocality' => 'Çankaya', 'locality' => 'Ankara', 'administrativeArea' => 'Ankara', 'regionCode' => 'TR']),
            'phone_numbers' => json_encode(['primaryPhone' => '0312 555 55 55']), 'profile' => json_encode(['description' => 'Kısa açıklama']),
            'regular_hours' => json_encode(['periods' => [['openDay' => 'MONDAY', 'openTime' => ['hours' => 9], 'closeTime' => ['hours' => 18], 'closeDay' => 'MONDAY']]]),
            'captured_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        Http::fake(function (Request $request) {
            $this->calls[] = [$request->method(), $request->url(), $request->data()];
            if ($request->method() === 'GET' && str_contains($request->url(), 'mybusinessbusinessinformation')) {
                return Http::response($this->live);
            }
            if ($request->method() === 'PATCH') {
                $body = $request->data();
                if (isset($body['profile']['description'])) {
                    $this->live['profile']['description'] = $body['profile']['description'];
                }
                if (array_key_exists('websiteUri', $body)) {
                    $this->live['websiteUri'] = $body['websiteUri'];
                }
                if (isset($body['specialHours'])) {
                    $this->live['specialHours'] = $body['specialHours'];
                }

                return Http::response($this->live);
            }
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/media')) {
                return Http::response(['name' => 'accounts/11/locations/22/media/m1', 'googleUrl' => 'https://lh3.googleusercontent.com/m1']);
            }

            return Http::response([]);
        });
    }

    private function profile(string $name, string $externalId): DigitalAsset
    {
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => 'active', 'name' => $name]);
        $google = CoreIntegration::query()->where('provider', 'google')->first() ?? tap(CoreIntegration::factory()->google()->create(['status' => CoreIntegration::STATUS_ACTIVE]), function (CoreIntegration $google): void {
            CoreIntegrationCredential::factory()->provider()->create(['integration_id' => $google->id, 'encrypted_payload' => ['client_id' => 'cid', 'client_secret' => 'csecret']]);
            CoreIntegrationCredential::factory()->authorization()->create(['integration_id' => $google->id, 'encrypted_payload' => ['access_token' => 'a', 'refresh_token' => 'r'], 'expires_at' => now()->addYear()]);
        });
        $resource = CoreExternalResource::factory()->create(['integration_id' => $google->id, 'provider' => 'google', 'resource_type' => 'google_business_profile',
            'external_id' => $externalId, 'status' => CoreExternalResource::STATUS_AVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $asset->id, 'external_resource_id' => $resource->id, 'capability' => 'google_business_profile', 'status' => CoreAssetBinding::STATUS_ACTIVE]);
        $this->resourceId = (int) $resource->id;

        return $asset;
    }

    /** A second profile of the brand without collected data (the brand becomes multi-branch). */
    private function secondBranch(): DigitalAsset
    {
        $resourceId = $this->resourceId;
        $second = $this->profile('İşletme Profili · Panorama Kızılay', 'accounts/11/locations/'.(33 + DigitalAsset::query()->count()));
        $this->resourceId = $resourceId;

        return $second;
    }

    /** @return list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private function writes(): array
    {
        return array_values(array_filter($this->calls, fn (array $c): bool => $c[0] !== 'GET' && str_contains($c[1], 'googleapis.com')));
    }

    private function description(): string
    {
        return 'Panorama Çankaya, Ankara Çankaya’da implant, zirkonyum kaplama ve ortodonti tedavileri sunan bir diş kliniğidir. Muayenede ağız ve diş sağlığı ayrıntılı değerlendirilir, tedavi seçenekleri birlikte planlanır.';
    }

    public function test_description_goes_to_google_and_undo_restores_the_previous_text(): void
    {
        $action = app(ExternalWriteService::class)->requestProfileFields($this->admin, $this->location, ['description' => $this->description()], 'Açıklama');

        $this->assertSame('succeeded', $action->refresh()->status);
        $this->assertSame($this->description(), $this->live['profile']['description']);
        $this->assertStringContainsString('locations/22?updateMask=profile.description', $this->writes()[0][1]);
        $this->assertSame('Eski açıklama', $action->result['before']['description']);

        app(ExternalWriteService::class)->requestUndo($this->admin, $action);

        $this->assertSame('undone', $action->refresh()->status);
        $this->assertSame('Eski açıklama', $this->live['profile']['description']);
    }

    public function test_holiday_hours_change_only_the_sent_dates_and_undo_puts_those_dates_back(): void
    {
        $other = ['startDate' => ['year' => 2026, 'month' => 10, 'day' => 29], 'endDate' => ['year' => 2026, 'month' => 10, 'day' => 29], 'closed' => true];
        $before = ['startDate' => ['year' => 2027, 'month' => 1, 'day' => 1], 'endDate' => ['year' => 2027, 'month' => 1, 'day' => 1], 'openTime' => ['hours' => 10], 'closeTime' => ['hours' => 14]];
        $this->live['specialHours']['specialHourPeriods'] = [$other, $before];

        $action = app(ExternalWriteService::class)->requestProfileFields($this->admin, $this->location, ['special_hours' => [['date' => '2027-01-01', 'closed' => true]]], 'Özel gün saatleri · Yılbaşı');

        $this->assertSame('succeeded', $action->refresh()->status);
        $periods = $this->live['specialHours']['specialHourPeriods'];
        $this->assertCount(2, $periods);
        $this->assertSame($other, $periods[0]);
        $this->assertTrue($periods[1]['closed']);

        app(ExternalWriteService::class)->requestUndo($this->admin, $action);

        $this->assertSame([$other, $before], $this->live['specialHours']['specialHourPeriods']);
    }

    public function test_profile_fields_refuse_contact_data_past_dates_foreign_links_and_non_admins(): void
    {
        $writes = app(ExternalWriteService::class);
        $refused = function (callable $call): string {
            try {
                $call();
            } catch (ValidationException $exception) {
                return (string) collect($exception->errors())->flatten()->first();
            }
            $this->fail('Expected a refusal.');
        };

        $this->assertStringContainsString('telefon', $refused(fn () => $writes->requestProfileFields($this->admin, $this->location, ['description' => $this->description().' Bilgi için 0312 555 55 55'], 'Açıklama')));
        $this->assertStringContainsString('100', $refused(fn () => $writes->requestProfileFields($this->admin, $this->location, ['description' => 'Kısa'], 'Açıklama')));
        $this->assertStringContainsString('2026-10-01', $refused(fn () => $writes->requestProfileFields($this->admin, $this->location, ['special_hours' => [['date' => '2026-10-01', 'closed' => true]]], 'x')));
        $this->assertStringContainsString('2026-12-31', $refused(fn () => $writes->requestProfileFields($this->admin, $this->location, ['special_hours' => [['date' => '2026-12-31', 'open' => '18:00', 'close' => '09:00']]], 'x')));
        $this->assertStringContainsString('kendi sitesinde', $refused(fn () => $writes->requestProfileFields($this->admin, $this->location, ['website_uri' => 'https://baska.test/cankaya/'], 'x')));
        $this->assertSame(0, ExternalWriteAction::query()->count());

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole(Roles::TEAM_MEMBER);
        $this->expectException(HttpException::class);
        $writes->requestProfileFields($operator, $this->location, ['description' => $this->description()], 'Açıklama');
    }

    public function test_photos_come_from_the_brands_site_go_once_per_profile_and_can_be_removed(): void
    {
        $attachment = fn (string $id, string $url, array $meta): bool => DB::table('website_cms_object_snapshot')->insert([
            'digital_asset_id' => $this->site->id, 'cms' => 'wordpress', 'object_type' => 'attachment', 'object_id' => $id, 'permalink' => $url, 'title' => basename($url), 'metadata' => json_encode($meta),
            'observed_at' => now(), 'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(), 'record_fingerprint' => hash('sha256', $id),
        ]);
        $attachment('1', 'https://panorama.test/wp-content/uploads/klinik-ic-mekan.jpg', ['mime_type' => 'image/jpeg', 'width' => 1600, 'height' => 1067, 'file_size' => 240000]);
        $attachment('2', 'https://panorama.test/wp-content/uploads/ikon.png', ['mime_type' => 'image/png', 'width' => 64, 'height' => 64, 'file_size' => 12000]);
        $attachment('3', 'https://panorama.test/wp-content/uploads/brosur.pdf', ['mime_type' => 'application/pdf']);

        $plan = app(PhotoPlan::class);
        $candidates = $plan->candidates($this->location);
        $this->assertSame(['https://panorama.test/wp-content/uploads/klinik-ic-mekan.jpg'], array_column($candidates, 'url'));
        $this->assertSame('INTERIOR', $candidates[0]['category']);
        $this->assertTrue($plan->status([$this->location->id => $this->resourceId])[$this->location->id]['stale']);

        $this->assertSame(1, $plan->send($this->admin, $this->location, [['url' => $candidates[0]['url'], 'category' => 'INTERIOR']]));

        $media = collect($this->writes())->first(fn (array $c): bool => str_ends_with($c[1], '/media'));
        $this->assertSame(['mediaFormat' => 'PHOTO', 'locationAssociation' => ['category' => 'INTERIOR'], 'sourceUrl' => 'https://panorama.test/wp-content/uploads/klinik-ic-mekan.jpg'], $media[2]);
        $photo = GbpPhoto::query()->sole();
        $this->assertSame(GbpPhoto::UPLOADED, $photo->status);
        $this->assertSame([], $plan->candidates($this->location));
        $this->assertFalse($plan->status([$this->location->id => $this->resourceId])[$this->location->id]['stale']);
        $this->assertSame(0, $plan->send($this->admin, $this->location, [['url' => $candidates[0]['url']]]));

        app(ExternalWriteService::class)->requestUndo($this->admin, $photo->writeAction);

        $this->assertSame(GbpPhoto::REMOVED, $photo->refresh()->status);
        $this->assertSame(['DELETE', 'https://mybusiness.googleapis.com/v4/accounts/11/locations/22/media/m1'], array_slice(collect($this->writes())->last(), 0, 2));
    }

    public function test_uploaded_branch_photos_and_videos_wait_for_their_day_and_go_out_by_themselves(): void
    {
        Storage::fake('public');
        config(['app.url' => 'https://app.test']);
        $plan = app(PhotoPlan::class);
        $day = CarbonImmutable::parse('2026-10-09 10:30', 'Europe/Istanbul');
        $media = fn (): array => array_values(array_filter($this->writes(), fn (array $c): bool => str_ends_with($c[1], '/media')));

        $plan->upload($this->admin, $this->location, UploadedFile::fake()->image('cephe.jpg', 800, 600)->size(200), 'EXTERIOR', $day);
        $plan->upload($this->admin, $this->location, UploadedFile::fake()->create('giris.mp4', 900, 'video/mp4'), 'INTERIOR', $day->addDay());

        $this->assertSame(['cephe.jpg', 'giris.mp4'], $plan->scheduled($this->location)->pluck('title')->all());
        $this->assertSame(2, $plan->plannedCounts([$this->location->id])[$this->location->id]['count']);
        $this->assertTrue($plan->history($this->location)->isEmpty());
        $this->assertSame(0, $plan->releaseDue());
        $this->assertSame([], $media());

        $this->travelTo($day->addMinute());
        $this->assertSame(1, $plan->releaseDue());
        $photo = GbpPhoto::query()->where('title', 'cephe.jpg')->sole();
        $this->assertSame(GbpPhoto::UPLOADED, $photo->status);
        $this->assertSame(['mediaFormat' => 'PHOTO', 'locationAssociation' => ['category' => 'EXTERIOR'], 'sourceUrl' => $photo->source_url], $media()[0][2]);
        $this->assertStringStartsWith('https://app.test/storage/gbp-photos/'.$this->location->id.'/', $photo->source_url);
        $this->assertSame(0, $plan->releaseDue());

        $video = GbpPhoto::query()->where('title', 'giris.mp4')->sole();
        $this->assertTrue($video->isVideo());
        $plan->cancelScheduled($this->admin, $this->location, (int) $video->id);
        $this->assertTrue($plan->scheduled($this->location)->isEmpty());
        $this->assertCount(1, Storage::disk('public')->allFiles('gbp-photos'));

        $plan->upload($this->admin, $this->location, UploadedFile::fake()->create('koridor.mp4', 900, 'video/mp4'), 'INTERIOR');
        $sent = GbpPhoto::query()->where('title', 'koridor.mp4')->sole();
        $this->assertSame(GbpPhoto::UPLOADED, $sent->status);
        $this->assertSame(['mediaFormat' => 'VIDEO', 'locationAssociation' => ['category' => 'ADDITIONAL'], 'sourceUrl' => $sent->source_url], $media()[1][2]);
        $this->assertStringEndsWith('.mp4', $sent->source_url);

        $this->actingAs($this->admin);
        $page = Livewire::test(PhotosPage::class)->call('toggle', $this->location->id)
            ->set('photo', UploadedFile::fake()->image('bekleme.jpg', 800, 600)->size(200))->set('photoCategory', 'INTERIOR')->set('photoDate', '2026-10-20')
            ->call('uploadPhoto')->assertHasNoErrors()->assertSee('Takvimde bekleyenler')->assertSee('bekleme.jpg')->assertSee('1 planlı paylaşım');
        $planned = GbpPhoto::query()->where('status', GbpPhoto::SCHEDULED)->sole();
        $this->assertSame('2026-10-20 10:30', $planned->publish_at->timezone('Europe/Istanbul')->format('Y-m-d H:i'));
        $page->call('cancelPlanned', $planned->id)->assertDontSee('Takvimde bekleyenler');
        $this->assertSame(0, GbpPhoto::query()->where('status', GbpPhoto::SCHEDULED)->count());
    }

    public function test_branch_page_is_written_from_the_profile_and_the_profile_is_linked_to_the_page_with_utm(): void
    {
        Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test/implant/', 'url_hash' => hash('sha256', '/implant/'), 'path' => '/implant/',
            'title' => 'Diş İmplantı', 'category' => 'hizmet', 'language' => 'tr', 'is_indexable' => true, 'word_count' => 300]);
        $this->secondBranch();
        $desk = app(GbpDesk::class);
        $pages = app(BranchPages::class);
        $locations = $desk->locations();
        $this->assertSame('missing', $pages->states($locations, $desk->snapshots([$this->location->id]))[$this->location->id]['state']);

        GbpBranchPageAgent::fake([[
            'title' => 'Panorama Çankaya Diş Kliniği', 'slug' => 'cankaya-dis-klinigi', 'meta_title' => 'Çankaya Diş Kliniği | Panorama', 'meta_description' => 'Çankaya şubemizde implant ve diğer tedaviler.',
            'focus_keyword' => 'çankaya diş kliniği', 'intro' => ['Çankaya şubemiz Atatürk Bulvarı üzerindedir. <b>Randevu</b> için 0312 555 55 55.', 'Şubemizde implant tedavisi yapılır.'],
            'services' => [['name' => 'İmplant', 'text' => 'Eksik dişler için implant tedavisi.', 'page_url' => 'https://panorama.test/implant/'], ['name' => 'Beyazlatma', 'text' => 'Ofis tipi beyazlatma.', 'page_url' => 'https://evil.test/x']],
            'access' => 'Kızılay metro durağına yürüme mesafesindedir.', 'faq' => [['question' => 'Otopark var mı?', 'answer' => 'Binanın önünde ücretli otopark vardır.']],
        ]]);
        $this->assertNotNull($pages->prepare($this->location));

        $row = GbpBranchPage::query()->sole();
        $content = (array) $row->content;
        $this->assertSame(GbpBranchPage::READY, $row->status);
        $this->assertSame(['Şubemizde implant tedavisi yapılır.'], $content['intro']);
        $this->assertSame(['https://panorama.test/implant/', ''], array_column($content['services'], 'page_url'));
        $this->assertSame('0312 555 55 55', $content['facts']['phone']);
        $this->assertSame('09:00–18:00', $content['facts']['hours']['Pazartesi']);
        $html = BranchPages::html($content);
        $this->assertStringContainsString('Atatürk Bulvarı 10', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertSame('ready', $pages->states($locations, $desk->snapshots([$this->location->id]))[$this->location->id]['state']);
        $schema = BranchPages::schema($this->location, $desk->snapshots([$this->location->id])[$this->location->id], 'https://panorama.test/cankaya-dis-klinigi/');
        $this->assertSame('Dentist', $schema['@type']);
        $this->assertSame('Monday', $schema['openingHoursSpecification'][0]['dayOfWeek']);

        Livewire::actingAs($this->admin)->test(BranchPagesPage::class)->call('toggle', $this->location->id)
            ->assertSee('Sayfa önizlemesi')->assertSee('Atatürk Bulvarı 10')->assertSet('form.slug', 'cankaya-dis-klinigi');

        $branchPage = Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test/cankaya-subesi/', 'url_hash' => hash('sha256', '/cankaya-subesi/'),
            'path' => '/cankaya-subesi/', 'title' => 'Çankaya Şubesi', 'category' => 'lokasyon', 'language' => 'tr', 'is_indexable' => true, 'word_count' => 400]);
        $state = $pages->states($locations, $desk->snapshots([$this->location->id]))[$this->location->id];
        $this->assertSame('unlinked', $state['state']);
        $this->assertSame($branchPage->id, $state['page']->id);

        $pages->link($this->admin, $this->location, $branchPage);

        $this->assertSame('https://panorama.test/cankaya-subesi/?'.BranchPages::UTM, $this->live['websiteUri']);
        DB::table('gbp_location_snapshots')->update(['website_uri' => $this->live['websiteUri']]);
        $this->assertSame('linked', $pages->states($locations, $desk->snapshots([$this->location->id]))[$this->location->id]['state']);
    }

    public function test_review_list_drafts_and_sends_and_the_kit_has_googles_review_link(): void
    {
        $review = fn (string $id, string $stars, ?array $reply, string $created): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1,
            'location_name' => 'locations/22', 'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ayşe '.$id]), 'star_rating' => $stars, 'comment' => 'Yorum '.$id,
            'create_time' => $created, 'review_reply' => $reply !== null ? json_encode($reply) : null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $old = $review('r1', 'TWO', null, '2026-10-01 10:00:00');
        $review('r2', 'FIVE', null, '2026-10-05 20:00:00');
        $review('r3', 'FIVE', ['comment' => 'Teşekkürler'], '2026-09-20 10:00:00');

        $desk = app(ReviewDesk::class);
        $stats = $desk->stats([$this->location->id => $this->resourceId])[$this->location->id];
        $this->assertSame(['total' => 3, 'recent' => 3, 'average' => 4.0, 'previous_average' => null, 'unanswered' => 2, 'older' => 0, 'reply_rate' => 33, 'reply_hours' => null, 'late' => 1, 'low_open' => 1], $stats);
        $list = $desk->unanswered([$this->location->id => $this->resourceId]);
        $this->assertSame([$old], array_slice(array_column($list, 'id'), 0, 1));
        $this->assertTrue($list[0]['late']);
        $this->assertSame('4 gün', $list[0]['waiting']);
        $this->assertSame([$old], array_column($desk->unanswered([$this->location->id => $this->resourceId], 'low'), 'id'));

        Livewire::actingAs($this->admin)->test(ReviewsPage::class)
            ->set('replies.r'.$old, 'Geri bildiriminiz için teşekkür ederiz, yaşadığınız sorunu çözmek isteriz.')
            ->call('send', $old)
            ->assertSet('message', 'Yanıt Google’a gönderiliyor.');

        $put = collect($this->writes())->first(fn (array $c): bool => $c[0] === 'PUT');
        $this->assertStringEndsWith('/reviews/r1/reply', $put[1]);
        $this->assertCount(1, $desk->unanswered([$this->location->id => $this->resourceId]));

        $kit = $desk->kit($this->location);
        $this->assertSame('https://search.google.com/local/writereview?placeid=ChIJtest123', $kit['link']);
        $this->assertStringContainsString($kit['link'], ReviewDesk::requestMessage('Panorama', $kit['link']));
        $this->actingAs($this->admin)->get(route('operator.gbp-review-card', ['assetId' => $this->location->id]))
            ->assertOk()->assertSee('Panorama Çankaya')->assertSee('Google’da', false)->assertSee('data-review-card', false)->assertDontSee('tema=koyu', false);
        $this->assertSame('Ankara Gülüş Tasarımı, Çankaya', GbpReviewCardController::place('Dr. Dt. Burçin ÖNCÜL', 'Dr. Dt. Burçin Öncül - Ankara Gülüş Tasarımı', 'Çankaya, Ankara'));
        $this->assertSame('Buca, İzmir', GbpReviewCardController::place('Avrupadent', 'Avrupadent Buca', 'Buca, İzmir'));
        $this->assertSame('', GbpReviewCardController::place('Panorama', 'Panorama', ''));

        // Antet design (2026-11-19): Google G + stars, a signed link the business opens without login.
        $this->actingAs($this->admin)->get(route('operator.gbp-review-card', ['assetId' => $this->location->id]))
            ->assertSee('class="strip"', false)->assertSee('#FBBC04', false)->assertSee('yol gösterir', false);
        auth()->logout();
        $share = GbpReviewCardController::shareUrl((int) $this->location->id);
        $this->get($share)->assertOk()->assertSee('data-review-card', false)->assertSee('PDF indir', false);
        $this->get(route('gbp-review-card.public', ['assetId' => $this->location->id]))->assertForbidden();
        $this->get(route('operator.gbp-review-card', ['assetId' => $this->location->id]))->assertStatus(302);
        $this->assertSame('Pendik, İstanbul', GbpReviewCardController::footArea('Pendik, İstanbul, İstanbul'));

        // Four designs side by side, each with its own PDF download (no choosing).
        $this->get($share)->assertSee('data-design="sakin"', false)->assertSee('data-design="antet"', false)->assertSee('data-design="renk"', false)
            ->assertSee('data-design="cerceve"', false)->assertSee('data-download="renk"', false)->assertSee('PDF indir')->assertDontSee('Bu tasarımı seç');
    }

    public function test_logo_accent_reads_the_brand_colour_from_the_logo(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><path fill="#f39200" d=""/><path fill="#ec6707" d=""/><path fill="#ec6707" d=""/><text fill="#15171a">Ad</text><rect fill="#fff"/></svg>';
        $this->assertSame('#ec6707', LogoAccent::fromImage($svg));
        $this->assertNull(LogoAccent::fromSvg('<svg><path fill="#000"/><path fill="#ffffff"/><path fill="#777777"/></svg>'));
        $this->assertSame(LogoAccent::FALLBACK, LogoAccent::for(null));

        $img = imagecreatetruecolor(20, 20);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledrectangle($img, 0, 0, 19, 9, imagecolorallocate($img, 15, 95, 91));
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        $this->assertSame('#0f5f5b', LogoAccent::fromImage($png));
    }

    public function test_review_grid_picks_fills_a_shared_reply_previews_and_publishes_in_bulk(): void
    {
        $review = fn (string $id, string $stars, string $comment, ?array $reply, string $created, string $name): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId,
            'run_id' => 1, 'location_name' => 'locations/22', 'review_id' => $id, 'reviewer' => json_encode(['displayName' => $name]), 'star_rating' => $stars, 'comment' => $comment,
            'create_time' => $created, 'review_reply' => $reply !== null ? json_encode($reply) : null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $silent = $review('r1', 'FIVE', '', null, '2026-10-02 10:00:00', 'Ayşe Yılmaz');
        $review('r2', 'TWO', 'Çok beklettiler.', null, '2026-10-03 10:00:00', 'Mehmet K');
        $review('r3', 'FIVE', 'Harika', ['comment' => 'Teşekkürler'], '2026-10-04 10:00:00', 'Can');

        $desk = app(ReviewDesk::class);
        $all = $desk->reviews([$this->location->id => $this->resourceId], 'tumu');
        $this->assertSame(3, $all['total']);
        $this->assertSame(['Teşekkürler'], array_values(array_filter(array_column($all['rows'], 'reply'))));
        $this->assertSame(1, $desk->reviews([$this->location->id => $this->resourceId], 'yanitli')['total']);
        $this->assertSame('Teşekkür ederiz!', ReviewDesk::personalize('Teşekkür ederiz {ad}!', 'Bir Google kullanıcısı'));
        $this->assertSame('Teşekkür ederiz Ayşe!', ReviewDesk::personalize('Teşekkür ederiz {ad}!', 'Ayşe Yılmaz'));

        Livewire::actingAs($this->admin)->test(ReviewsPage::class)
            ->assertSee('Çok beklettiler.')
            ->call('setStatus', 'tumu')
            ->assertSee('Yanıtlandı')
            ->call('pick', 'silent')
            ->assertSet('selected', [$silent])
            ->set('bulkText', 'Teşekkür ederiz {ad}, yine bekleriz!')
            ->call('fillSelected')
            ->assertSet('replies.r'.$silent, 'Teşekkür ederiz Ayşe, yine bekleriz!')
            ->call('openPreview')
            ->assertSee('Yayımlamadan önce oku')
            ->call('publishSelected')
            ->assertSet('message', '1 yanıt Google’a gönderiliyor.')
            ->assertSet('selected', []);

        $put = collect($this->writes())->first(fn (array $c): bool => $c[0] === 'PUT');
        $this->assertStringEndsWith('/reviews/r1/reply', $put[1]);
        $this->assertSame('Teşekkür ederiz Ayşe, yine bekleriz!', $put[2]['comment']);
    }

    public function test_edited_replies_are_kept_and_download_as_a_pdf_for_the_brand(): void
    {
        $id = DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22', 'review_id' => 'r9',
            'reviewer' => json_encode(['displayName' => 'Zeynep A']), 'star_rating' => 'FOUR', 'comment' => 'Güler yüzlü ekip.', 'create_time' => '2026-10-04 10:00:00',
            'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin)->get(route('operator.gbp-review-replies-pdf'))->assertNotFound();

        Livewire::actingAs($this->admin)->test(ReviewsPage::class)->set('replies.r'.$id, 'Güzel sözleriniz için teşekkür ederiz Zeynep Hanım.');
        $this->assertSame('Güzel sözleriniz için teşekkür ederiz Zeynep Hanım.', app(ReviewDesk::class)->unanswered([$this->location->id => $this->resourceId])[0]['draft'], 'the edit is kept');

        $response = $this->actingAs($this->admin)->get(route('operator.gbp-review-replies-pdf', ['marka' => $this->brand->id, 'yorumlar' => (string) $id]));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('yorum-yanitlari-panorama-', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_reply_drafts_can_be_deleted_one_by_one_or_for_the_picked_reviews(): void
    {
        $review = fn (string $id, string $name): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1,
            'location_name' => 'locations/22', 'review_id' => $id, 'reviewer' => json_encode(['displayName' => $name]), 'star_rating' => 'FIVE', 'comment' => 'İyi.',
            'create_time' => '2026-10-04 10:00:00', 'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $one = $review('d1', 'Ali V');
        $two = $review('d2', 'Can B');
        $three = $review('d3', 'Ece C');
        $desk = app(ReviewDesk::class);
        foreach ([$one, $two, $three] as $id) {
            $desk->saveDraft($this->admin, $id, 'Teşekkür ederiz.');
        }
        $desk->saveDraft($this->admin, $one, 'Teşekkür ederiz, yine bekleriz.'); // a second version is deleted too
        $drafts = fn (): array => array_column($desk->unanswered([$this->location->id => $this->resourceId]), 'draft', 'id');

        $page = Livewire::actingAs($this->admin)->test(ReviewsPage::class)
            ->assertSee('Taslağı sil')
            ->call('deleteDraft', $one)
            ->assertSet('message', 'Taslak silindi.');
        $this->assertSame([$one => null, $two => 'Teşekkür ederiz.', $three => 'Teşekkür ederiz.'], $drafts());

        $page->set('selected', [$two, $three])->assertSee('Taslakları sil (2)')->call('deleteSelectedDrafts')->assertSet('message', '2 yorumun taslağı silindi.');
        $this->assertSame([$one => null, $two => null, $three => null], $drafts());
        $this->assertSame(4, AiProduction::query()->where('status', AiProduction::STATUS_DISCARDED)->count(), 'kept in the archive, set aside');

        Livewire::actingAs(User::factory()->create(['is_active' => true]))->test(ReviewsPage::class)->call('deleteDraft', $two)->assertForbidden();
    }

    public function test_review_topics_read_service_names_without_a_query_per_offering(): void
    {
        foreach (['İmplant Tedavisi', 'Diş Beyazlatma', 'Kanal Tedavisi', 'Ortodonti', 'Gülüş Tasarımı'] as $name) {
            $service = app(ServiceCatalogService::class)->resolveOrCreate($name, 'dental', actor: $this->admin)['service'];
            BrandOffering::query()->create(['brand_id' => $this->brand->id, 'service_catalog_item_id' => $service->id, 'status' => 'active', 'priority' => 'main', 'locked' => true]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ReviewDesk::class)->topics([$this->resourceId], [$this->brand->id]);
        $nameQueries = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'brand_offering_names'))->count();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(2, $nameQueries, 'names are eager-loaded, not read per offering');
    }

    public function test_review_grid_hides_googles_translation_searches_tags_scores_warns_on_copies_and_edits_a_published_reply(): void
    {
        $review = fn (string $id, string $stars, string $comment, ?array $reply, string $created, string $name = 'Ali V'): int => DB::table('gbp_reviews')->insertGetId([
            'external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22', 'review_id' => $id, 'reviewer' => json_encode(['displayName' => $name]),
            'star_rating' => $stars, 'comment' => $comment, 'create_time' => $created, 'review_reply' => $reply !== null ? json_encode($reply) : null, 'raw_payload' => '{}',
            'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $translated = $review('t1', 'FIVE', "Zeliha hocam çok ilgili, implant tedavim harika geçti.\n\n(Translated by Google) Dr. Zeliha was very attentive.", null, '2026-10-04 10:00:00', 'Ece Akgül');
        $review('t2', 'FOUR', '(Translated by Google) Great clinic (Original) Zeliha Hoca ile implant yaptırdık.', null, '2026-10-03 10:00:00', 'Can B');
        $old = $review('t3', 'ONE', 'Çok beklettiler.', null, '2025-01-10 10:00:00', 'Mehmet K');
        $answered = $review('t4', 'FIVE', 'Teşekkürler', ['comment' => 'Bizi tercih ettiğiniz için teşekkür ederiz, sağlıklı günler dileriz.', 'updateTime' => '2026-10-02T10:00:00Z'], '2026-10-01 10:00:00', 'Zeynep A');
        $service = app(ServiceCatalogService::class)->resolveOrCreate('İmplant Tedavisi', 'dental', actor: $this->admin)['service'];
        BrandOffering::query()->create(['brand_id' => $this->brand->id, 'service_catalog_item_id' => $service->id, 'status' => 'active', 'priority' => 'main', 'locked' => true]);

        $desk = app(ReviewDesk::class);
        $resources = [$this->location->id => $this->resourceId];
        $rows = array_column($desk->reviews($resources, 'tumu')['rows'], null, 'id');
        $this->assertSame('Zeliha hocam çok ilgili, implant tedavim harika geçti.', $rows[$translated]['comment'], 'Google’s translation is hidden');
        $this->assertSame([$translated], array_column($desk->reviews($resources, 'tumu', search: 'ECE')['rows'], 'id'), 'reviewer name');
        $this->assertCount(2, $desk->reviews($resources, 'tumu', search: 'implant')['rows']);
        $this->assertNotContains($old, array_column($desk->reviews($resources, 'tumu', recentOnly: true)['rows'], 'id'));
        $stats = $desk->stats($resources)[$this->location->id];
        $this->assertSame([4, 0, 1, 25, 24], [$stats['total'], $stats['low_open'], $stats['older'], $stats['reply_rate'], $stats['reply_hours']], 'the 2025 one-star review is Geçmiş, not a bad review waiting');
        $topics = $desk->topics([$this->resourceId], [$this->brand->id]);
        $this->assertSame([['name' => 'Zeliha', 'count' => 2, 'average' => 4.5]], $topics['doctors']);
        $this->assertSame(['implant', 2], [$topics['services'][0]['word'], $topics['services'][0]['count']]);

        // The desk opens on the window's work; the 2025 one-star review is Geçmiş, one click away (V7).
        $page = Livewire::actingAs($this->admin)->test(ReviewsPage::class)->assertSet('recentOnly', true)
            ->assertSee('Geçmiş: 1 eski yanıtsız yorum.')->assertDontSee('kötü yorum (1–2 ★) yanıt bekliyor')->assertDontSee('Çok beklettiler.')
            ->assertSee('Zeliha · 2 yorum')->assertDontSee('Dr. Zeliha was very attentive')
            ->call('showOlder')->assertSet('recentOnly', false)->assertSet('sort', 'eski')->assertSee('Çok beklettiler.')
            ->call('showLowOpen')->assertSet('rating', 'low')->assertSee('Çok beklettiler.')->assertDontSee('kötü yorum (1–2 ★) yanıt bekliyor')
            ->call('searchFor', 'Zeliha')->assertSet('status', 'tumu')->assertSee('Ece Akgül')->assertDontSee('Mehmet K');

        // Near copies are flagged before publishing, also against replies already on Google.
        $page->set('rating', '')->set('search', '')->set('status', 'bekleyen')
            ->set('replies.r'.$translated, 'Bizi tercih ettiğiniz için teşekkür ederiz Ece Hanım, sağlıklı günler dileriz.')
            ->set('replies.r'.$old, 'Yaşadığınız bekleme için özür dileriz Mehmet Bey, sizi arayıp konuyu çözmek isteriz.')
            ->set('selected', [$translated, $old])->call('openPreview')
            ->assertSee('Bu şubede Google’da daha önce verilmiş bir yanıtla neredeyse aynı.');

        Livewire::actingAs($this->admin)->test(ReviewsPage::class)->call('setStatus', 'yanitli')
            ->call('startEdit', $answered)->assertSet('editText', 'Bizi tercih ettiğiniz için teşekkür ederiz, sağlıklı günler dileriz.')
            ->set('editText', 'Güzel sözleriniz için teşekkür ederiz Zeynep Hanım.')->call('saveEdit')
            ->assertSet('message', 'Yanıtın yeni metni Google’a gönderiliyor; “Geri al” eski metni geri koyar.')->assertSet('editing', null);
        $put = collect($this->writes())->first(fn (array $c): bool => $c[0] === 'PUT');
        $this->assertStringEndsWith('/reviews/t4/reply', $put[1]);
        $this->assertSame('Güzel sözleriniz için teşekkür ederiz Zeynep Hanım.', $put[2]['comment']);
        $this->assertSame('Bizi tercih ettiğiniz için teşekkür ederiz, sağlıklı günler dileriz.', ExternalWriteAction::query()->sole()->result['previous_reply'], 'undo puts the old text back');
    }

    public function test_a_bad_review_is_prepared_for_googles_removal_tool_and_followed_until_removed(): void
    {
        $id = DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22', 'review_id' => 'r7',
            'reviewer' => json_encode(['displayName' => 'Rakip K']), 'star_rating' => 'ONE', 'comment' => 'Berbat bir yer.', 'create_time' => '2026-10-04 10:00:00',
            'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now()->subDays(2), 'created_at' => now(), 'updated_at' => now()]);

        $page = Livewire::actingAs($this->admin)->test(ReviewsPage::class)
            ->assertSee('Kaldırılmasını iste')
            ->call('startFlag', $id)
            ->set('flagReason', 'nonsense')
            ->call('saveFlag')
            ->assertSet('flagging', $id)
            ->set('flagReason', 'spam')
            ->set('flagNote', 'Kayıtlarımızda bu isimde hasta yok.')
            ->call('saveFlag')
            ->assertSet('flagging', null)
            ->assertSee('Bildirilecek')
            ->assertSee('Kayıtlarımızda bu isimde hasta yok.')
            ->assertSee('place_id:ChIJtest123', false)
            ->call('markReported', $id)
            ->assertSee('Google’a bildirildi');
        $this->assertSame(GbpReviewFlag::REPORTED, GbpReviewFlag::query()->sole()->status);
        $page->call('setStatus', 'bildirim')->assertSee('Berbat bir yer.');

        $flags = app(ReviewFlags::class);
        $this->assertSame(GbpReviewFlag::REPORTED, $flags->forReviews([$id])[$id]['status'], 'no full collection since the report yet');

        $this->travel(3)->days();
        CoreExternalResource::query()->whereKey($this->resourceId)->update(['metadata' => ['gbp_reviews_full_sync_at' => now()->toIso8601String()]]);
        $this->assertSame('removed', $flags->forReviews([$id])[$id]['status'], 'the full collection no longer returned it');
        $this->assertSame('Kaldırıldı', GbpReviewFlag::STATUS_LABELS[GbpReviewFlag::query()->sole()->status]);

        $flags->close($id, 'cancel');
        $this->assertSame(0, GbpReviewFlag::query()->count());
    }

    public function test_reviews_can_be_narrowed_to_one_business_location(): void
    {
        $second = $this->secondBranch();
        $secondResource = (int) CoreAssetBinding::query()->where('digital_asset_id', $second->id)->value('external_resource_id');
        foreach ([[$this->resourceId, 'r1', 'Çankaya yorumu'], [$secondResource, 'r2', 'Kızılay yorumu']] as [$resource, $rid, $comment]) {
            DB::table('gbp_reviews')->insert(['external_resource_id' => $resource, 'run_id' => 1, 'location_name' => 'locations/x', 'review_id' => $rid,
                'reviewer' => json_encode(['displayName' => 'Ali']), 'star_rating' => 'FOUR', 'comment' => $comment, 'create_time' => '2026-10-04 10:00:00',
                'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        Livewire::actingAs($this->admin)->test(ReviewsPage::class)
            ->assertSeeHtml('data-testid="gbp-review-locations"')
            ->assertSee('Çankaya yorumu')
            ->assertSee('Kızılay yorumu')
            ->call('setLocation', $second->id)
            ->assertSet('location', $second->id)
            ->assertSee('Kızılay yorumu')
            ->assertDontSee('Çankaya yorumu')
            ->set('brand', $this->brand->id)
            ->assertSet('location', null)
            ->assertSee('Çankaya yorumu');
    }

    public function test_the_brand_approves_edits_or_declines_replies_from_a_link_and_approved_ones_go_to_google(): void
    {
        $review = fn (string $id, string $stars, string $comment): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1,
            'location_name' => 'locations/22', 'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ayşe Yılmaz']), 'star_rating' => $stars, 'comment' => $comment,
            'create_time' => '2026-10-04 10:00:00', 'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $good = $review('r1', 'FIVE', 'Çok memnun kaldım.');
        $bad = $review('r2', 'ONE', 'Çok beklettiler.');
        $odd = $review('r3', 'THREE', 'Fena değil.');

        $page = Livewire::actingAs($this->admin)->test(ReviewsPage::class)
            ->set('replies.r'.$good, 'Teşekkür ederiz Ayşe Hanım!')
            ->set('replies.r'.$bad, 'Yaşadığınız bekleme için özür dileriz.')
            ->set('replies.r'.$odd, 'Teşekkürler.')
            ->call('pick', 'ready')
            ->call('sendToBrand');
        $approval = GbpReviewApproval::query()->sole();
        $page->assertSet('approvalUrl', ReviewApprovals::url($approval))->assertSee('Markada bekliyor')->assertSee('Markada onay bekliyor');
        $this->assertEqualsCanonicalizing([$good, $bad, $odd], array_map('intval', array_column($approval->items, 'review_id')));
        $this->assertSame('Ayşe', $approval->items[0]['reviewer'], 'only the first name goes to the link');

        auth()->logout();
        $this->get(route('gbp-review-approval', ['token' => $approval->token]))->assertOk()
            ->assertSee('Panorama · Google yorum yanıtları', false)->assertSee('Yaşadığınız bekleme için özür dileriz.')->assertSee('noindex', false);
        $this->get('/onay/yorum-yanitlari/'.str_repeat('x', 48))->assertNotFound();
        $this->post(route('gbp-review-approval.store', ['token' => $approval->token]), [
            'decision' => [$good => 'ok', $bad => 'edit', $odd => 'skip'],
            'text' => [$good => 'Teşekkür ederiz Ayşe Hanım!', $bad => 'Beklettiğimiz için çok özür dileriz, sizi arayacağız.', $odd => 'Teşekkürler.'],
            'note' => 'Düşük puanlara telefon numarası vermeyin.',
        ])->assertRedirect(route('gbp-review-approval', ['token' => $approval->token]));

        $approval->refresh();
        $this->assertSame(['ok', 'edit', 'skip'], array_column($approval->items, 'decision'));
        $this->assertNotNull($approval->answered_at);
        $sent = ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_REVIEW_REPLY)->get()->keyBy(fn (ExternalWriteAction $a): int => (int) $a->request_payload['review_id']);
        $this->assertEqualsCanonicalizing([$good, $bad], $sent->keys()->all(), 'what the brand approved goes to Google, the declined one does not');
        $this->assertSame('Beklettiğimiz için çok özür dileriz, sizi arayacağız.', $sent[$bad]->request_payload['comment'], 'the brand’s edit is what goes');
        $this->assertSame($this->admin->id, (int) $sent[$good]->requested_by, 'sent as the link maker');

        Livewire::actingAs($this->admin)->test(ReviewsPage::class, ['brand' => $this->brand->id])
            ->set('brand', $this->brand->id)
            ->set('status', 'tumu')
            ->assertSee('Marka istemedi')->assertSee('Düşük puanlara telefon numarası vermeyin.')
            ->call('closeApproval', $approval->id);
        $this->assertFalse($approval->fresh()->isUsable());
        $this->post(route('gbp-review-approval.store', ['token' => $approval->token]), ['decision' => [$good => 'skip']])->assertSessionHasErrors('approval');
    }

    public function test_the_profiles_asset_page_shows_the_desk_checks_and_what_was_sent(): void
    {
        app(ExternalWriteService::class)->requestProfileFields($this->admin, $this->location, ['description' => $this->description()], 'Açıklama');

        Livewire::actingAs($this->admin)->test(OverviewPage::class, ['assetId' => (string) $this->location->id])
            ->assertSee('/6 tamam')
            ->assertSee('Şube sayfası')
            ->assertSee('MoxDOP’un bu profilde yaptıkları')
            ->assertSee('Açıklama')
            ->assertSee('Uygulandı');
    }

    public function test_monthly_report_compares_the_last_full_month_with_the_one_before(): void
    {
        $row = fn (string $date, string $metric, int $value): bool => DB::table('gbp_performance_daily')->insert(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22',
            'reporting_date' => $date, 'metric' => $metric, 'value' => $value, 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        foreach (range(1, 30) as $day) {
            $row(sprintf('2026-09-%02d', $day), 'BUSINESS_IMPRESSIONS_MOBILE_MAPS', 10);
            $row(sprintf('2026-09-%02d', $day), 'CALL_CLICKS', 1);
        }
        foreach (range(1, 31) as $day) {
            $row(sprintf('2026-08-%02d', $day), 'BUSINESS_IMPRESSIONS_MOBILE_MAPS', 8);
        }
        $row('2026-08-01', 'CALL_CLICKS', 20);

        $this->assertSame('2026-09', GbpPerformance::reportMonth());
        $report = app(GbpPerformance::class)->report([$this->resourceId])[$this->resourceId];

        $this->assertSame(300, $report['current']['views']);
        $this->assertSame(30, $report['current']['calls']);
        $this->assertSame(248, $report['previous']['views']);
        $this->assertSame(21, $report['change']['views']);
        $this->assertSame(50, $report['change']['calls']);
        $this->assertTrue($report['complete']);
        $this->assertNull($report['last_year']);

        $this->travelTo(CarbonImmutable::parse('2027-01-04 12:00', 'Europe/Istanbul'));
        $this->assertSame('2026-11', GbpPerformance::reportMonth(), 'Google has not finished the last days of December yet');
        $this->travelTo(CarbonImmutable::parse('2027-01-05 12:00', 'Europe/Istanbul'));
        $this->assertSame('2026-12', GbpPerformance::reportMonth());
    }

    public function test_gaps_shared_by_most_branches_are_shown_once_and_rows_keep_only_their_own(): void
    {
        $check = fn (bool $ok, bool $unknown = false): array => ['ok' => $ok, 'unknown' => $unknown, 'label' => 'x', 'hint' => '', 'route' => 'operator.gbp-desk'];
        $row = fn (bool $hours, bool $page): array => ['checks' => ['page' => $check($page), 'description' => $check(true), 'hours' => $check($hours),
            'photos' => $check(false, true), 'reviews' => $check(true), 'posts' => $check(true)]];

        $shared = DeskPage::sharedGaps([$row(false, true), $row(false, true), $row(false, true), $row(false, true), $row(true, false)]);
        $this->assertSame(['hours'], array_keys($shared));
        $this->assertSame(4, $shared['hours']['missing']);
        $this->assertSame(['bolum' => 'saatler'], $shared['hours']['query']);
        $this->assertSame([], DeskPage::sharedGaps([$row(false, false), $row(false, false)]), 'Two branches keep their own chips.');
        $majority = DeskPage::sharedGaps([$row(true, false), $row(true, false), $row(true, false), $row(true, true), $row(true, true)]);
        $this->assertSame(['page'], array_keys($majority), 'A gap most branches share is shown once, not as the same marker on every row.');
        $this->assertSame(3, $majority['page']['missing']);

        foreach (range(1, 3) as $i) {
            $this->secondBranch();
        }
        $desk = $this->actingAs($this->admin)->get(route('operator.gbp-desk'))->assertOk()
            ->assertSeeHtml('data-testid="gbp-shared-gaps"')
            ->assertSee('Hepsini düzenle')
            ->assertSee('Bu şubeye özel eksikler')
            ->assertSeeHtml('data-testid="gbp-brand-group"');
        // A gap card reads "N işletmede eksik", never "N/N" (which read as if every profile were done).
        $this->assertMatchesRegularExpression('/data-gbp-condition-missing>\d+ <span[^>]*>işletmede eksik<\/span>/u', $desk->getContent());
        $this->assertDoesNotMatchRegularExpression('/data-gbp-condition-missing>[^<]*\/\d/u', $desk->getContent());
    }

    public function test_every_tab_renders_for_an_admin(): void
    {
        $this->actingAs($this->admin);
        foreach (['operator.gbp-desk', 'operator.gbp-posts', 'operator.gbp-branch-pages', 'operator.gbp-profile-fields', 'operator.gbp-photos'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('İşletme profilleri')->assertSee('Panorama Çankaya');
        }
        $this->get(route('operator.gbp-reviews'))->assertOk()->assertSee('günde yanıt bekleyen yorum yok.');
        $this->get(route('operator.gbp-profile-fields', ['bolum' => 'saatler']))->assertOk()->assertSee('Cumhuriyet Bayramı');
        $this->get(route('operator.gbp-reviews', ['bolum' => 'iste']))->assertOk()->assertSee('writereview?placeid=ChIJtest123', false);
        $this->get(route('operator.gbp-desk', ['isletme' => $this->location->id]))->assertOk();

        Livewire::test(PhotosPage::class)->call('toggle', $this->location->id)->assertSee('Sitedeki fotoğraflar')->assertSee('Şube fotoğrafı ya da videosu yükle')->assertSee('Paylaşım günü');

        Livewire::test(ProfileFieldsPage::class)
            ->call('startEdit', $this->location->id)
            ->assertSet('editText', 'Kısa açıklama')
            ->set('editText', $this->description())
            ->call('sendDescription')
            ->assertSet('message', 'Açıklama Google’a gönderiliyor.');
        $this->assertSame($this->description(), $this->live['profile']['description']);
    }

    public function test_branch_states_say_what_each_profile_needs_and_existing_pages_can_be_chosen(): void
    {
        $desk = app(GbpDesk::class);
        $pages = app(BranchPages::class);
        $state = fn (DigitalAsset $l): array => $pages->states($desk->locations(), $desk->snapshots($desk->locations()->pluck('id')->all()))[$l->id];
        $home = Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test/', 'url_hash' => hash('sha256', '/'), 'path' => '/',
            'title' => 'Panorama', 'category' => 'anasayfa', 'language' => 'tr', 'is_indexable' => true, 'word_count' => 400]);

        $single = $state($this->location);
        $this->assertSame('single', $single['state']);
        $this->assertSame($home->id, $single['page']->id);
        $this->assertTrue($single['link']['on_site']);
        $this->assertTrue($single['link']['home']);

        $second = $this->secondBranch();
        $this->assertSame('missing', $state($this->location)['state']);
        $this->assertSame('no_data', $state($second)['state']);

        $contact = Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test/iletisim/cankaya/', 'url_hash' => hash('sha256', '/iletisim/cankaya/'),
            'path' => '/iletisim/cankaya/', 'title' => 'Çankaya İletişim', 'category' => 'iletisim', 'language' => 'tr', 'is_indexable' => true, 'word_count' => 200]);
        $this->assertSame([$contact->id], $pages->searchPages($this->location, '')->pluck('id')->all());
        $this->assertSame([$contact->id], $pages->searchPages($this->location, 'Çankaya')->pluck('id')->all());

        $pages->choose($this->admin, $this->location, $contact);
        $chosen = $state($this->location);
        $this->assertSame('unlinked', $chosen['state']);
        $this->assertTrue($chosen['chosen']);
        $this->assertSame(3, $chosen['step']);

        $pages->unchoose($this->admin, $this->location);
        $this->assertSame('missing', $state($this->location)['state']);
        $this->assertSame(0, GbpBranchPage::query()->count());

        $other = DigitalAsset::factory()->create(['type' => 'website', 'domain' => 'baska.test']);
        $foreign = Page::query()->create(['website_asset_id' => $other->id, 'url' => 'https://baska.test/x/', 'url_hash' => hash('sha256', 'x'), 'path' => '/x/', 'title' => 'X', 'is_indexable' => true, 'word_count' => 10]);
        $this->expectException(ValidationException::class);
        $pages->choose($this->admin, $this->location, $foreign);
    }

    public function test_branch_page_is_found_by_district_once_and_only_among_the_brands_own_pages(): void
    {
        $desk = app(GbpDesk::class);
        $pages = app(BranchPages::class);
        $second = $this->secondBranch();
        $states = fn (): array => $pages->states($desk->locations(), $desk->snapshots($desk->locations()->pluck('id')->all()));
        $page = fn (int $siteId, string $path, string $title, string $category, ?string $language = 'tr'): Page => Page::query()->create(['website_asset_id' => $siteId,
            'url' => 'https://panorama.test'.$path, 'url_hash' => hash('sha256', $siteId.$path), 'path' => $path, 'title' => $title, 'category' => $category, 'language' => $language, 'is_indexable' => true, 'word_count' => 200]);

        $page($this->site->id, '/hakkimizda/', 'Çankaya hakkında', 'kurumsal');
        $this->assertSame('missing', $states()[$this->location->id]['state']);

        $other = DigitalAsset::factory()->create(['type' => 'website', 'domain' => 'baska.test']);
        $page($other->id, '/cankaya-subesi/', 'Çankaya Şubesi', 'lokasyon');
        $page($this->site->id, '/en/cankaya-branch/', 'Çankaya Şubesi', 'lokasyon', 'en');
        $this->assertSame('missing', $states()[$this->location->id]['state']);

        $branch = $page($this->site->id, '/cankaya-subesi/', 'Çankaya Şubesi', 'lokasyon');
        $found = $states();
        $this->assertSame('unlinked', $found[$this->location->id]['state']);
        $this->assertSame($branch->id, $found[$this->location->id]['page']->id);
        $this->assertNotSame('unlinked', $found[$second->id]['state']);
    }

    public function test_hub_page_lists_every_branch_from_the_profiles(): void
    {
        $pages = app(BranchPages::class);
        $this->secondBranch();
        $this->secondBranch();
        $hub = $pages->hub((int) $this->brand->id);
        $this->assertTrue($hub['needed']);
        $this->assertNull($hub['page']);
        $this->assertSame(3, $hub['count']);
        $this->assertSame(1, $hub['ready']);

        $content = $pages->hubContent((int) $this->brand->id);
        $this->assertSame('Panorama Şubeleri', $content['title']);
        $this->assertSame(1, $content['branches']);
        $this->assertStringContainsString('<h2>Panorama Çankaya</h2>', $content['html']);
        $this->assertStringContainsString('Atatürk Bulvarı 10', $content['html']);
        $this->assertStringContainsString('Yol tarifi al', $content['html']);

        $this->expectException(ValidationException::class);
        $pages->sendHub($this->admin, (int) $this->brand->id);
    }

    public function test_branch_screen_filters_by_work_and_offers_the_next_step(): void
    {
        $this->secondBranch();
        Livewire::actingAs($this->admin)->test(BranchPagesPage::class)
            ->assertSee('Hazırlanacak')->assertSee('Profil verisi bekleyen')->assertSee('1 sayfayı hazırla')->assertSee('Sayfayı hazırla')
            ->call('setFilter', 'veri')
            ->assertSee('Panorama Kızılay')->assertDontSee('Sitedeki sayfayı seç')
            ->call('setFilter', 'hazirla')
            ->assertSee('Panorama Çankaya')->assertDontSee('Panorama Kızılay')
            ->call('startPicking', $this->location->id)
            ->assertSee('Sayfa başlığı ya da adresinde ara');
    }

    public function test_a_profile_linked_to_another_branchs_page_still_needs_its_own(): void
    {
        $desk = app(GbpDesk::class);
        $pages = app(BranchPages::class);
        $this->secondBranch();
        $page = fn (string $path, string $title, string $category): Page => Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test'.$path,
            'url_hash' => hash('sha256', $path), 'path' => $path, 'title' => $title, 'category' => $category, 'language' => 'tr', 'is_indexable' => true, 'word_count' => 300]);
        $other = $page('/kizilay-subesi/', 'Kızılay Şubesi', 'lokasyon');
        $own = $page('/cankaya-subesi/', 'Çankaya Şubesi', 'lokasyon');
        $service = $page('/implant/', 'Diş İmplantı', 'hizmet');
        $state = function (string $link) use ($desk, $pages): array {
            DB::table('gbp_location_snapshots')->where('external_resource_id', $this->resourceId)->update(['website_uri' => $link]);

            return $pages->states($desk->locations(), $desk->snapshots($desk->locations()->pluck('id')->all()))[$this->location->id];
        };

        $wrong = $state((string) $other->url);
        $this->assertSame('unlinked', $wrong['state'], 'another branch’s page is not this profile’s page');
        $this->assertSame($own->id, $wrong['page']->id);
        $this->assertSame('linked', $state((string) $own->url)['state']);
        $this->assertSame('linked', $state((string) $service->url)['state'], 'a non-branch page of the site is not judged here');
    }

    public function test_bulk_publishing_skips_replies_the_brand_declined_and_reviews_flagged_for_removal(): void
    {
        $review = fn (string $id): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22',
            'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ali']), 'star_rating' => 'THREE', 'comment' => 'Yorum '.$id, 'create_time' => '2026-10-04 10:00:00',
            'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        [$declined, $flagged, $plain] = [$review('r1'), $review('r2'), $review('r3')];
        GbpReviewApproval::query()->create(['token' => str_repeat('a', 48), 'brand_id' => $this->brand->id, 'status' => GbpReviewApproval::OPEN, 'expires_at' => now()->addDays(14),
            'created_by' => $this->admin->id, 'items' => [['review_id' => $declined, 'asset_id' => $this->location->id, 'text' => 'Teşekkürler.', 'decision' => 'skip']]]);
        app(ReviewFlags::class)->save($this->admin, $flagged, $this->location->id, 'spam', '');
        $rows = array_map(fn (int $id): array => ['id' => $id, 'draft' => 'Teşekkür ederiz.', 'answered' => false, 'action' => null], [$declined, $flagged, $plain]);

        $result = app(ReviewDesk::class)->sendDrafts($this->admin, $rows);

        $this->assertSame(['sent' => 1, 'failed' => 0], $result);
        $puts = collect($this->writes())->filter(fn (array $c): bool => $c[0] === 'PUT')->values();
        $this->assertCount(1, $puts);
        $this->assertStringEndsWith('/reviews/r3/reply', $puts[0][1]);
    }

    public function test_reply_drafts_are_checked_but_no_longer_go_with_the_daily_send(): void
    {
        $review = fn (string $id, string $stars): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22',
            'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ayşe '.$id]), 'star_rating' => $stars, 'comment' => 'Yorum '.$id, 'create_time' => '2026-10-04 10:00:00',
            'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $good = $review('g1', 'FIVE');
        $bad = $review('b1', 'ONE');
        $phone = $review('p1', 'FOUR');
        $none = $review('n1', 'FIVE');
        $desk = app(ReviewDesk::class);
        $desk->saveDraft($this->admin, $good, 'Güzel yorumunuz için çok teşekkür ederiz, sizi yeniden ağırlamaktan mutluluk duyarız.');
        $desk->saveDraft($this->admin, $bad, 'Yaşadığınız durum için üzgünüz, konuyu ekibimizle konuşacağız.');
        $desk->saveDraft($this->admin, $phone, 'Teşekkür ederiz, randevu için 0312 555 55 55 numarasından bize ulaşabilirsiniz.');

        $checked = app(ReviewReplyCheck::class)->checked()->keyBy(fn (array $r): int => (int) $r['review']['id']);
        $this->assertNull($checked[$good]['reason']);
        $this->assertSame('Kötü yorum: yanıtı sen gözden geçir.', $checked[$bad]['reason']);
        $this->assertSame('Yanıtta telefon ya da bağlantı var.', $checked[$phone]['reason']);
        $this->assertFalse($checked->has($none), 'no draft yet: the night asks one');

        $summary = app(DailySend::class)->summary();
        $this->assertArrayNotHasKey('replies', $summary);
        $this->assertSame(0, collect($summary['held'])->where('area', 'Yorum yanıtı')->count());
        $result = app(DailySend::class)->send($this->admin);
        $this->assertArrayNotHasKey('replies', $result);
        $this->assertSame(0, ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_REVIEW_REPLY)->count(), 'replies wait for the client’s approval');
    }

    public function test_the_standing_client_link_lists_current_drafts_and_sends_what_the_client_approves(): void
    {
        $review = fn (string $id, string $stars): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22',
            'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ayşe '.$id]), 'star_rating' => $stars, 'comment' => 'Yorum '.$id, 'create_time' => '2026-10-04 10:00:00',
            'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $good = $review('g1', 'FIVE');
        $low = $review('b1', 'ONE');
        $later = $review('l1', 'FOUR');
        $desk = app(ReviewDesk::class);
        $desk->saveDraft($this->admin, $good, 'Güzel yorumunuz için çok teşekkür ederiz.');
        $desk->saveDraft($this->admin, $low, 'Yaşadığınız durum için üzgünüz, sizi arayacağız.');

        $page = Livewire::actingAs($this->admin)->test(ReviewsPage::class)->set('brand', $this->brand->id)->call('liveLink');
        $link = GbpReviewApproval::query()->sole();
        $this->assertTrue($link->live);
        $page->assertSet('approvalUrl', ReviewApprovals::url($link))->assertSee('Kalıcı link');
        Livewire::actingAs($this->admin)->test(ReviewsPage::class)->set('brand', $this->brand->id)->call('liveLink');
        $this->assertSame(1, GbpReviewApproval::query()->count(), 'the open standing link is reused');

        auth()->logout();
        $this->get(ReviewApprovals::url($link))->assertOk()->assertSee('Güzel yorumunuz için çok teşekkür ederiz.')->assertSee('sizi arayacağız')->assertSee('Onayla ve yayınla');
        $this->post(route('gbp-review-approval.store', ['token' => $link->token]), [])->assertSessionHasErrors('approval');
        $this->post(route('gbp-review-approval.store', ['token' => $link->token]), ['decision' => [$good => 'ok', $low => 'skip'], 'text' => [$good => 'Güzel yorumunuz için çok teşekkür ederiz.']])
            ->assertRedirect(ReviewApprovals::url($link));

        $sent = ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_REVIEW_REPLY)->get();
        $this->assertSame([$good], $sent->map(fn (ExternalWriteAction $a): int => (int) $a->request_payload['review_id'])->all());
        $this->assertSame(GbpReviewApproval::OPEN, $link->fresh()->status, 'a standing link stays open');

        $desk->saveDraft($this->admin, $later, 'Teşekkürler, yine bekleriz.');
        $this->get(ReviewApprovals::url($link))->assertOk()->assertSee('Teşekkürler, yine bekleriz.')
            ->assertDontSee('Güzel yorumunuz için çok teşekkür ederiz.')->assertDontSee('sizi arayacağız');
        $this->post(route('gbp-review-approval.store', ['token' => $link->token]), ['decision' => [$later => 'ok', $good => 'ok']]);
        $this->assertSame(2, ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_REVIEW_REPLY)->count(), 'only shown drafts are answered; nothing goes twice');
        $this->assertSame(['ok', 'skip', 'ok'], array_column($link->fresh()->items, 'decision'));
    }

    public function test_old_unanswered_reviews_get_night_drafts_and_the_link_shows_drafted_ones_of_any_age(): void
    {
        $review = fn (string $id, string $at): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22',
            'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ayşe '.$id]), 'star_rating' => 'FIVE', 'comment' => 'Yorum '.$id, 'create_time' => $at,
            'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $old = $review('o1', now()->subYears(2)->toDateTimeString());
        $drafted = $review('d1', now()->subYear()->toDateTimeString());
        $recent = $review('r1', now()->subDays(3)->toDateTimeString());
        $desk = app(ReviewDesk::class);
        $desk->saveDraft($this->admin, $drafted, 'Bir yıl önceki yorumunuz için de teşekkür ederiz.');

        $rows = $desk->reviews([$this->resourceId => $this->resourceId], 'bekleyen', '', 50, 'yeni', false, '', false)['rows'];
        $this->assertSame([$recent, $old], array_column($rows, 'id'), 'the night reads every age, only reviews without a draft');

        $link = app(ReviewApprovals::class)->live($this->admin, $this->brand);
        $this->assertSame([$drafted], array_column(app(ReviewApprovals::class)->items($link), 'review_id'), 'a year-old drafted review is on the client link');

        Livewire::actingAs($this->admin)->test(ReviewsPage::class)->assertSee('Müşteri onay linki')->call('liveLink', $this->brand->id)
            ->assertSet('approvalUrl', ReviewApprovals::url($link));
    }

    public function test_photos_named_after_another_branch_are_not_offered_and_kinds_match_whole_words(): void
    {
        $second = $this->secondBranch();
        DB::table('gbp_location_snapshots')->insert(['run_id' => 2, 'external_resource_id' => (int) CoreAssetBinding::query()->where('digital_asset_id', $second->id)->value('external_resource_id'),
            'location_name' => 'locations/33', 'title' => 'Panorama Kızılay', 'storefront_address' => json_encode(['sublocality' => 'Kızılay', 'locality' => 'Ankara']),
            'captured_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['1' => 'kizilay-subesi-bekleme-salonu.jpg', '2' => 'cankaya-bekleme-salonu.jpg'] as $id => $file) {
            DB::table('website_cms_object_snapshot')->insert(['digital_asset_id' => $this->site->id, 'cms' => 'wordpress', 'object_type' => 'attachment', 'object_id' => $id,
                'permalink' => 'https://panorama.test/wp-content/uploads/'.$file, 'title' => $file, 'metadata' => json_encode(['mime_type' => 'image/jpeg', 'width' => 1600, 'height' => 1067, 'file_size' => 240000]),
                'observed_at' => now(), 'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(), 'record_fingerprint' => hash('sha256', $id)]);
        }

        $this->assertSame(['https://panorama.test/wp-content/uploads/cankaya-bekleme-salonu.jpg'], array_column(app(PhotoPlan::class)->candidates($this->location), 'url'));
        $this->assertSame('ADDITIONAL', PhotoPlan::guessCategory('dis-ekipmanlari.jpg'));
        $this->assertSame('ADDITIONAL', PhotoPlan::guessCategory('renk-kombinasyonu.jpg'));
        $this->assertSame('TEAMS', PhotoPlan::guessCategory('ekip-fotografi.jpg'));
        $this->assertSame('EXTERIOR', PhotoPlan::guessCategory('klinik-binasi.jpg'));
        $this->assertSame('INTERIOR', PhotoPlan::guessCategory('klinik-ic-mekan.jpg'));
    }

    public function test_post_plan_check_closes_when_the_site_has_nothing_more_to_post(): void
    {
        $posts = fn (): array => app(DeskChecks::class)->rows(app(GbpDesk::class)->locations())['rows'][$this->location->id]['checks']['posts'];

        $this->assertFalse($posts()['ok']);

        Cache::put(FillGbpPostQueueJob::stateKey($this->location->id), ['status' => 'ready', 'message' => 'x', 'result' => 'no_content', 'empty' => 30], now()->addDay());
        $this->assertTrue($posts()['ok']);
        $this->assertStringContainsString('sitede yeni içerik yok', $posts()['hint']);
    }

    public function test_desk_screens_read_a_fixed_number_of_queries_however_many_brands_profiles_and_reviews(): void
    {
        // Job and draft states live in the cache; with the database store each read used to be a query.
        config(['cache.default' => 'database']);
        $this->actingAs($this->admin);
        $google = CoreIntegration::query()->where('provider', 'google')->firstOrFail();
        $n = 100;
        $addBrand = function () use ($google, &$n): Brand {
            $brand = Brand::factory()->create(['customer_id' => $this->brand->customer_id, 'name' => 'Marka '.$n, 'sector_id' => $this->brand->sector_id]);
            $site = DigitalAsset::factory()->create(['brand_id' => $brand->id, 'type' => 'website', 'name' => 'marka'.$n.'.test', 'domain' => 'marka'.$n.'.test', 'primary_url' => 'https://marka'.$n.'.test/']);
            foreach (['/', '/implant/', '/subelerimiz/'] as $path) {
                Page::query()->create(['website_asset_id' => $site->id, 'url' => 'https://marka'.$n.'.test'.$path, 'url_hash' => hash('sha256', $n.$path), 'path' => $path,
                    'title' => $path === '/subelerimiz/' ? 'Şubelerimiz' : 'Sayfa', 'language' => 'tr', 'is_indexable' => true, 'content_text' => 'Metin.']);
            }
            for ($i = 0; $i < 3; $i++) {
                $asset = DigitalAsset::factory()->create(['brand_id' => $brand->id, 'type' => 'google_business_profile', 'status' => 'active', 'name' => 'İşletme Profili · Marka '.$n.' Şube '.$i]);
                $resource = CoreExternalResource::factory()->create(['integration_id' => $google->id, 'provider' => 'google', 'resource_type' => 'google_business_profile',
                    'external_id' => 'accounts/11/locations/'.(++$n), 'status' => CoreExternalResource::STATUS_AVAILABLE]);
                CoreAssetBinding::factory()->create(['digital_asset_id' => $asset->id, 'external_resource_id' => $resource->id, 'capability' => 'google_business_profile', 'status' => CoreAssetBinding::STATUS_ACTIVE]);
                foreach (range(1, 5) as $r) {
                    DB::table('gbp_reviews')->insert(['external_resource_id' => $resource->id, 'run_id' => 1, 'location_name' => 'l', 'review_id' => 'r'.$n.'-'.$r,
                        'reviewer' => json_encode(['displayName' => 'Ayşe']), 'star_rating' => 'FIVE', 'comment' => 'Çok iyi', 'create_time' => now()->subDays($r),
                        'review_reply' => null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }

            return $brand;
        };
        $routes = ['operator.gbp-desk', 'operator.gbp-branch-pages', 'operator.gbp-reviews'];
        $queries = function () use ($routes): array {
            $out = [];
            foreach ($routes as $route) {
                $this->get(route($route))->assertOk();
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get(route($route))->assertOk();
                DB::disableQueryLog();
                $out[$route] = count(DB::getQueryLog());
            }

            return $out;
        };
        $hubBrand = $addBrand();
        $few = $queries();
        foreach (range(1, 4) as $ignored) {
            $addBrand();
        }

        $this->assertSame($few, $queries(), 'more brands, profiles and reviews do not add queries');
        $hub = app(BranchPages::class)->hubs([(int) $hubBrand->id, (int) $this->brand->id]);
        $this->assertSame('/subelerimiz/', $hub[$hubBrand->id]['page']?->path, 'the brand’s branch hub page is found');
        $this->assertSame(3, $hub[$hubBrand->id]['count']);
        $this->assertNull($hub[$this->brand->id]['page']);
        $this->assertEquals(app(BranchPages::class)->hub((int) $hubBrand->id), $hub[$hubBrand->id]);
    }

    public function test_review_numbers_count_reply_time_and_the_previous_window_and_follow_new_reviews(): void
    {
        $review = fn (string $id, string $stars, ?array $reply, string $created): int => DB::table('gbp_reviews')->insertGetId(['external_resource_id' => $this->resourceId, 'run_id' => 1,
            'location_name' => 'locations/22', 'review_id' => $id, 'reviewer' => json_encode(['displayName' => 'Ayşe']), 'star_rating' => $stars, 'comment' => 'Yorum',
            'create_time' => $created, 'review_reply' => $reply !== null ? json_encode($reply) : null, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $review('a', 'FOUR', ['comment' => 'Teşekkürler', 'updateTime' => '2026-09-20T15:30:00.123456Z'], '2026-09-20 10:00:00');
        $review('b', 'TWO', ['comment' => 'Teşekkürler', 'updateTime' => '2026-09-01T10:00:00Z'], '2026-09-02 10:00:00');
        $review('c', 'ONE', null, '2026-06-01 10:00:00');
        $review('d', 'FIVE', null, '2025-01-01 10:00:00');
        $desk = app(ReviewDesk::class);
        $resources = [$this->location->id => $this->resourceId];

        // c (June) and d (2025) are open but older than the window: Geçmiş, not work the desk is late on (V7).
        $this->assertSame(['total' => 4, 'recent' => 2, 'average' => 3.0, 'previous_average' => 1.0, 'unanswered' => 0, 'older' => 2, 'reply_rate' => 50, 'reply_hours' => 6, 'late' => 0, 'low_open' => 0],
            $desk->stats($resources)[$this->location->id]);
        $this->assertSame([], $desk->stats([]));

        $review('e', 'ONE', null, now()->subHour()->toDateTimeString());
        $stats = $desk->stats($resources)[$this->location->id];
        $this->assertSame([5, 1, 1, 2], [$stats['total'], $stats['unanswered'], $stats['low_open'], $stats['older']], 'a new review shows at once, not after the cached minute');
    }

    public function test_photo_numbers_are_counted_in_the_database(): void
    {
        $media = fn (string $name, ?string $format, ?string $category, string $created): bool => DB::table('gbp_media')->insert(['digital_asset_id' => $this->location->id,
            'external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22', 'media_name' => $name, 'media_format' => $format, 'category' => $category,
            'create_time' => $created, 'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $media('m1', 'PHOTO', 'logo', '2026-09-01 10:00:00');
        $media('m2', null, 'ADDITIONAL', '2026-09-26 10:00:00');
        $media('m3', 'VIDEO', 'COVER', '2026-10-05 10:00:00');
        $second = $this->secondBranch();
        $resources = app(GbpDailyWorkspace::class)->resourceIds([$this->location->id, $second->id]);

        $status = app(PhotoPlan::class)->status($resources);

        $this->assertSame(['photos' => 2, 'last' => '2026-09-26', 'days' => 10, 'logo' => true, 'cover' => false, 'stale' => false], $status[$this->location->id]);
        $this->assertSame(['photos' => 0, 'last' => null, 'days' => null, 'logo' => false, 'cover' => false, 'stale' => true], $status[$second->id]);
    }

    public function test_review_topics_name_doctors_and_services_and_follow_new_reviews(): void
    {
        $service = app(ServiceCatalogService::class)->resolveOrCreate('İmplant Tedavisi', 'dental', actor: $this->admin)['service'];
        BrandOffering::query()->create(['brand_id' => $this->brand->id, 'service_catalog_item_id' => $service->id, 'status' => 'active', 'priority' => 'main', 'locked' => true]);
        $n = 0;
        $review = function (string $stars, string $comment) use (&$n): void {
            DB::table('gbp_reviews')->insert(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22', 'review_id' => 'r'.(++$n),
                'reviewer' => json_encode(['displayName' => 'Ali']), 'star_rating' => $stars, 'comment' => $comment, 'create_time' => '2026-10-01 10:00:00', 'review_reply' => null,
                'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        };
        $review('FIVE', 'Dr. Elif çok ilgiliydi, İmplant işlemim harika geçti. Diş hocam teşekkürler.');
        $review('FOUR', 'Elif Hanım ve ekip süper. (Translated by Google) Elif Hanim and team great.');
        $review('ONE', 'Ayşe Hanım geç kaldı, implantım ağrıdı.');
        $review('THREE', '(Translated by Google) Doctor Zeynep (Original) Dr. Ayşe ile görüştüm, sonra Dr. Ayşe yine aradı.');
        $desk = app(ReviewDesk::class);

        $expected = ['doctors' => [['name' => 'Elif', 'count' => 2, 'average' => 4.5], ['name' => 'Ayşe', 'count' => 2, 'average' => 2.0]],
            'services' => [['name' => 'İmplant Tedavisi', 'word' => 'implant', 'count' => 2, 'average' => 3.0]]];
        $this->assertSame($expected, $desk->topics([$this->resourceId], [$this->brand->id]));
        $this->assertSame($expected, $desk->cachedTopics([$this->resourceId], [$this->brand->id]));

        $review('FIVE', 'İmplant için Mert Bey ve Mert Bey’in ekibine teşekkürler.');
        $topics = $desk->cachedTopics([$this->resourceId], [$this->brand->id]);
        $this->assertSame(3, $topics['services'][0]['count'], 'a new review shows at once, not after the cached time');
        $this->assertSame(['Elif', 'Ayşe'], array_column($topics['doctors'], 'name'), 'one review naming a doctor twice counts once');
    }

    public function test_review_numbers_of_a_new_minute_are_counted_without_reading_review_rows(): void
    {
        foreach (range(1, 60) as $i) {
            DB::table('gbp_reviews')->insert(['external_resource_id' => $this->resourceId, 'run_id' => 1, 'location_name' => 'locations/22', 'review_id' => 'r'.$i,
                'reviewer' => json_encode(['displayName' => 'Ali']), 'star_rating' => 'FIVE', 'comment' => 'Yorum '.$i, 'create_time' => now()->subDays($i)->toDateTimeString(),
                'review_reply' => $i % 2 === 0 ? json_encode(['comment' => 'Teşekkürler', 'updateTime' => now()->subDays($i)->addHours(4)->toIso8601ZuluString()]) : null,
                'raw_payload' => '{}', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $desk = app(ReviewDesk::class);
        $resources = [$this->location->id => $this->resourceId];
        $first = $desk->stats($resources)[$this->location->id];
        $this->travel(1)->minutes();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $next = $desk->stats($resources)[$this->location->id];
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertSame($first, $next);
        $this->assertSame(['total' => 60, 'recent' => 60, 'average' => 5.0, 'previous_average' => null, 'unanswered' => 30, 'older' => 0, 'reply_rate' => 50, 'reply_hours' => 4, 'late' => 29, 'low_open' => 0], $next);
        $this->assertCount(2, $queries, 'the version and one grouped count; reply times stay cached until a review changes');
        $this->assertStringContainsString('group by', $queries[1]);
        $page = $desk->reviews($resources, 'tumu');
        $this->assertSame([60, ReviewDesk::PAGE], [$page['total'], count($page['rows'])], 'the grid gets one page of rows, not every review');
    }
}
