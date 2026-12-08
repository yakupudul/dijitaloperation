<?php

namespace Tests\Feature\Gbp;

use App\Ai\Agents\GbpPostQueueAgent;
use App\Enums\CustomerStatus;
use App\Jobs\Gbp\FillGbpPostQueueJob;
use App\Livewire\Operator\Gbp\PostPlanPage;
use App\Models\AiTask;
use App\Models\Brand;
use App\Models\CoreAssetBinding;
use App\Models\CoreExternalResource;
use App\Models\CoreIntegration;
use App\Models\CoreIntegrationCredential;
use App\Models\Customer;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\GbpBranchPage;
use App\Models\GbpQueuedPost;
use App\Models\Page;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\AiTasks\AiTaskQueue;
use App\Services\ExternalWrites\ExternalWriteService;
use App\Services\Gbp\GbpPostQueue;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ADR-078 otomatik İşletme Profili gönderileri: rules pick page × angle slots from the brand's site (no repeats, other
 * languages and noindex pages left out), AI texts are checked (contact data, similarity), the Admin approves in bulk
 * and each post goes out on its day through the ADR-073 write with the page's image, after a last check.
 */
final class GbpPostQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Brand $brand;

    private DigitalAsset $location;

    private DigitalAsset $site;

    /** @var array<string, Page> */
    private array $pages = [];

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
        $this->brand = Brand::factory()->create(['customer_id' => Customer::factory()->create(['status' => CustomerStatus::Active])->id, 'name' => 'Panorama Ankara', 'sector_id' => $dental->id]);
        $this->location = $this->profile('Panorama Çankaya', 'accounts/11/locations/22');
        DB::table('gbp_location_snapshots')->insert(['run_id' => 1, 'external_resource_id' => CoreAssetBinding::query()->where('digital_asset_id', $this->location->id)->value('external_resource_id'),
            'location_name' => 'locations/22', 'storefront_address' => json_encode(['sublocality' => 'Çankaya', 'administrativeArea' => 'Ankara']), 'captured_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->site = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'website', 'name' => 'panorama.test', 'domain' => 'panorama.test', 'primary_url' => 'https://panorama.test/']);
        $text = str_repeat('İmplant tedavisinde önce muayene ve görüntüleme yapılır, kemik yapısı değerlendirilir ve tedavi planı oluşturulur. ', 12);
        foreach ([
            'implant' => ['/implant/', 'Diş İmplantı', 'hizmet', 'tr', true, 101],
            'zirkonyum' => ['/zirkonyum/', 'Zirkonyum Kaplama', 'hizmet', 'tr', true, 102],
            'ortodonti' => ['/ortodonti/', 'Ortodonti', 'hizmet', null, true, null],
            'blog' => ['/blog/implant-sonrasi/', 'İmplant sonrası bakım', 'blog', 'tr', true, null],
            'english' => ['/en/implant/', 'Dental Implant', 'hizmet', null, true, null],
            'noindex' => ['/kampanya/', 'Kampanya', 'hizmet', 'tr', false, null],
        ] as $key => [$path, $title, $category, $language, $indexable, $wpId]) {
            $this->pages[$key] = Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test'.$path, 'url_hash' => hash('sha256', $path),
                'path' => $path, 'title' => $title, 'category' => $category, 'language' => $language, 'is_indexable' => $indexable, 'content_text' => $text,
                'word_count' => 300, 'wp_post_id' => $wpId, 'changed_at' => now()->subMonths(3), 'created_at' => now()->subMonths(6)]);
        }
        $snapshot = fn (string $type, string $id, ?string $featured, ?string $permalink): bool => DB::table('website_cms_object_snapshot')->insert([
            'digital_asset_id' => $this->site->id, 'cms' => 'wordpress', 'object_type' => $type, 'object_id' => $id, 'featured_media_id' => $featured, 'permalink' => $permalink,
            'observed_at' => now(), 'contract_version' => 1, 'first_collected_at' => now(), 'last_collected_at' => now(), 'record_fingerprint' => hash('sha256', $type.$id),
        ]);
        $snapshot('page', '101', '900', 'https://panorama.test/implant/');
        $snapshot('attachment', '900', null, 'https://panorama.test/wp-content/uploads/implant.jpg');

        Http::fake(function (Request $request) {
            $this->calls[] = [$request->method(), $request->url(), $request->data()];

            return Http::response(['name' => 'accounts/11/locations/22/localPosts/'.count($this->calls)]);
        });
    }

    private function profile(string $name, string $externalId): DigitalAsset
    {
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brand->id, 'type' => 'google_business_profile', 'status' => 'active', 'name' => $name]);
        $integration = CoreIntegration::query()->where('provider', 'google')->first() ?? tap(CoreIntegration::factory()->google()->create(['status' => CoreIntegration::STATUS_ACTIVE]), function (CoreIntegration $google): void {
            CoreIntegrationCredential::factory()->provider()->create(['integration_id' => $google->id, 'encrypted_payload' => ['client_id' => 'cid', 'client_secret' => 'csecret']]);
            CoreIntegrationCredential::factory()->authorization()->create(['integration_id' => $google->id, 'encrypted_payload' => ['access_token' => 'a', 'refresh_token' => 'r'], 'expires_at' => now()->addYear()]);
        });
        $resource = CoreExternalResource::factory()->create(['integration_id' => $integration->id, 'provider' => 'google', 'resource_type' => 'google_business_profile',
            'external_id' => $externalId, 'status' => CoreExternalResource::STATUS_AVAILABLE]);
        CoreAssetBinding::factory()->create(['digital_asset_id' => $asset->id, 'external_resource_id' => $resource->id, 'capability' => 'google_business_profile', 'status' => CoreAssetBinding::STATUS_ACTIVE]);

        return $asset;
    }

    /** @param  array<int, string>  $texts  slot => text */
    private function fakeTexts(array $texts): void
    {
        GbpPostQueueAgent::fake([['posts' => array_map(fn (int $slot, string $text): array => ['slot' => $slot, 'text' => $text, 'action_type' => 'BOOK'], array_keys($texts), $texts)]]);
    }

    private static function text(string $topic): string
    {
        return $topic.' '.str_repeat('Kliniğimizde '.$topic.' öncesinde ayrıntılı muayene yapılır, uygun yöntem birlikte planlanır ve süreç adım adım anlatılır. ', 3);
    }

    public function test_slots_use_each_page_once_in_rule_order_and_leave_out_other_languages_and_noindex_pages(): void
    {
        $slots = app(GbpPostQueue::class)->slots($this->location, app(GbpPostQueue::class)->emptyDays($this->location));

        $this->assertSame([$this->pages['implant']->id, $this->pages['zirkonyum']->id, $this->pages['blog']->id, $this->pages['ortodonti']->id], array_map(fn (array $s): int => $s['page']->id, $slots));
        $this->assertSame(['tanim', 'tanim', 'ozet', 'tanim'], array_column($slots, 'angle'));
        $this->assertSame(['2026-10-07', '2026-10-08', '2026-10-09', '2026-10-10'], array_column($slots, 'day'));
    }

    public function test_slots_carry_the_page_text_and_skip_pages_with_no_stored_text(): void
    {
        $this->pages['zirkonyum']->update(['content_text' => null, 'content_outline' => null]);

        $slots = app(GbpPostQueue::class)->slots($this->location, app(GbpPostQueue::class)->emptyDays($this->location));

        $this->assertSame([$this->pages['implant']->id, $this->pages['blog']->id, $this->pages['ortodonti']->id], array_map(fn (array $s): int => $s['page']->id, $slots));
        foreach ($slots as $slot) {
            $this->assertStringContainsString('İmplant tedavisinde', $slot['page']->aiText(3500));
        }
    }

    public function test_fill_keeps_valid_texts_with_the_page_image_and_drops_contact_data_and_near_copies(): void
    {
        $this->fakeTexts([
            1 => self::text('implant'),
            2 => 'Zirkonyum kaplama için hemen arayın: 0312 555 55 55. '.self::text('zirkonyum'),
            3 => self::text('implant'),
            4 => 'Ortodonti tedavisi çapraşık dişleri ve kapanış bozukluklarını düzeltir. Şeffaf plak ya da braket seçeneği yaşa, dişlerin durumuna ve günlük alışkanlıklara göre belirlenir. Tedavi boyunca düzenli kontroller yapılır, ağız hijyeni için fırçalama ve ara yüz temizliği gösterilir. Bitişte kalıcı pekiştirme aparatı ile sonuç korunur.',
        ]);

        $result = app(GbpPostQueue::class)->fill($this->location->fresh());

        $this->assertSame(['status' => 'ready', 'added' => 2, 'empty' => 28], $result);
        $rows = GbpQueuedPost::query()->orderBy('publish_on')->get();
        $this->assertSame(['2026-10-07', '2026-10-10'], $rows->pluck('publish_on')->map(fn ($d): string => substr((string) $d, 0, 10))->all());
        $this->assertSame('https://panorama.test/wp-content/uploads/implant.jpg', $rows[0]->image_url);
        $this->assertNull($rows[1]->image_url);
        $this->assertSame([GbpQueuedPost::DRAFT, GbpQueuedPost::DRAFT], $rows->pluck('status')->all());
        $this->assertSame('BOOK', $rows[0]->action_type);

        // Used pages wait 21 days (dropped texts leave their page free); the other location takes a different angle.
        $this->assertSame([$this->pages['zirkonyum']->id, $this->pages['blog']->id], array_map(fn (array $s): int => $s['page']->id, app(GbpPostQueue::class)->slots($this->location, app(GbpPostQueue::class)->emptyDays($this->location))));
        $sibling = $this->profile('Panorama Keçiören', 'accounts/11/locations/33');
        $slots = app(GbpPostQueue::class)->slots($sibling, app(GbpPostQueue::class)->emptyDays($sibling));
        $this->assertSame('kimler', collect($slots)->firstWhere('page.id', $this->pages['implant']->id)['angle']);
    }

    public function test_profiles_of_one_brand_do_not_ask_for_the_same_pages_in_the_same_order(): void
    {
        $sibling = $this->profile('Panorama Keçiören', 'accounts/11/locations/33');
        foreach (range(1, 8) as $n) {
            Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test/hizmet-'.$n.'/', 'url_hash' => hash('sha256', '/hizmet-'.$n.'/'),
                'path' => '/hizmet-'.$n.'/', 'title' => 'Hizmet '.$n, 'category' => 'hizmet', 'language' => 'tr', 'is_indexable' => true,
                'content_text' => $this->pages['implant']->content_text, 'word_count' => 300, 'changed_at' => now()->subMonths(3), 'created_at' => now()->subMonths(6)]);
        }
        $queue = app(GbpPostQueue::class);
        $order = fn (DigitalAsset $l): array => array_map(fn (array $s): int => (int) $s['page']->id, $queue->slots($l, $queue->emptyDays($l)));
        [$own, $other] = [$order($this->location), $order($sibling)];

        $this->assertNotSame([], $own);
        $this->assertEqualsCanonicalizing($own, $other, 'both profiles still use the same pages');
        $this->assertNotSame($own, $other, 'each profile has its own order, so the packs do not collide when saved');
    }

    public function test_a_pack_waiting_for_claude_is_asked_once_although_sibling_profiles_fill_their_days_meanwhile(): void
    {
        config(['moxdop-mcp.token' => 'test-mcp-token', 'moxdop-mcp.takes_all' => true]);
        $run = fn () => (new FillGbpPostQueueJob($this->location->id))->handle(app(GbpPostQueue::class), app(AiTaskQueue::class));
        $run();
        $task = AiTask::query()->where('operation', 'gbp.post_queue')->sole();
        $sibling = $this->profile('Panorama Keçiören', 'accounts/11/locations/33');
        GbpQueuedPost::query()->create(['digital_asset_id' => $sibling->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages['zirkonyum']->id, 'angle' => 'tanim',
            'publish_on' => '2026-10-08', 'summary' => self::text('zirkonyum'), 'url' => (string) $this->pages['zirkonyum']->url, 'action_type' => 'BOOK', 'status' => GbpQueuedPost::DRAFT]);

        $run();

        $this->assertSame([$task->id], AiTask::query()->where('operation', 'gbp.post_queue')->where('status', AiTask::PENDING)->pluck('id')->all(), 'no new task for the same days');
        $slots = json_decode(substr((string) $task->input, strpos((string) $task->input, '{')), true)['slots'];
        $this->assertContains([(string) $this->pages['zirkonyum']->url, 'tanim'], array_map(fn (array $s): array => [$s['page']['url'], $s['angle']], $slots));
        $task->forceFill(['status' => AiTask::DONE, 'completed_at' => now(), 'output' => ['posts' => array_map(fn (array $s): array => ['slot' => $s['slot'],
            'text' => self::text($s['page']['title'].' '.$s['angle'].' '.$s['slot']), 'action_type' => 'BOOK'], $slots)]])->save();
        $run();
        $this->assertNull(Cache::get(GbpPostQueue::planKey($this->location)));
        $taken = GbpQueuedPost::query()->where('digital_asset_id', $this->location->id)->get(['page_id', 'angle'])->map(fn ($r): string => $r->page_id.':'.$r->angle)->all();
        $this->assertNotContains($this->pages['zirkonyum']->id.':tanim', $taken, 'a page and angle the sibling took meanwhile is left out');

        // A pack rebuilt (a new day, a filled day) drops the questions it replaces.
        Cache::put(GbpPostQueue::planKey($this->location), ['date' => '2026-10-01', 'slots' => [], 'context' => []]);
        GbpQueuedPost::query()->where('digital_asset_id', $this->location->id)->delete();
        $run();
        $first = AiTask::query()->where('operation', 'gbp.post_queue')->where('status', AiTask::PENDING)->sole();
        Cache::forget(GbpPostQueue::planKey($this->location));
        $run();
        $this->assertSame(AiTask::CONSUMED, $first->fresh()->status);
        $this->assertSame(1, AiTask::query()->where('operation', 'gbp.post_queue')->where('status', AiTask::PENDING)->count());
    }

    public function test_bulk_approval_publishes_each_post_on_its_day_after_a_last_check(): void
    {
        $queue = app(GbpPostQueue::class);
        $make = fn (string $day, string $page, string $status = GbpQueuedPost::DRAFT): GbpQueuedPost => GbpQueuedPost::query()->create([
            'digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages[$page]->id, 'angle' => 'tanim',
            'publish_on' => $day, 'summary' => self::text($page), 'url' => $this->pages[$page]->url, 'action_type' => 'BOOK',
            'image_url' => $page === 'implant' ? 'https://panorama.test/wp-content/uploads/implant.jpg' : null, 'status' => $status]);
        $first = $make('2026-10-07', 'implant');
        $second = $make('2026-10-08', 'zirkonyum');
        $unapproved = $make('2026-10-05', 'blog');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole(Roles::TEAM_MEMBER);
        Livewire::actingAs($operator)->test(PostPlanPage::class)->call('approveAll')->assertForbidden();
        Livewire::actingAs($this->admin)->test(PostPlanPage::class)->assertSee('Tümünü onayla (2)')->call('approveAll')->assertSee('2 gönderi onaylandı');
        $this->assertSame(GbpQueuedPost::APPROVED, $first->fresh()->status);

        $this->travelTo(CarbonImmutable::parse('2026-10-07 09:00', 'Europe/Istanbul'));
        $this->assertSame(['published' => 0, 'skipped' => 0, 'failed' => 0, 'expired' => 1], $queue->publishDue(), 'not before 10:00; yesterday’s unapproved draft expires');
        $this->assertSame(GbpQueuedPost::EXPIRED, $unapproved->fresh()->status);

        $this->travelTo(CarbonImmutable::parse('2026-10-07 11:00', 'Europe/Istanbul'));
        $this->assertSame(1, $queue->publishDue()['published']);
        $this->assertSame(0, $queue->publishDue()['published'], 'a post is sent once');
        $action = ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_LOCAL_POST)->sole();
        $this->assertSame('succeeded', $action->status, (string) $action->error);
        $this->assertSame($first->id, (int) $action->request_payload['queue_id']);
        $post = collect($this->calls)->first(fn (array $c): bool => $c[0] === 'POST' && str_contains($c[1], 'localPosts'));
        $this->assertSame([['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://panorama.test/wp-content/uploads/implant.jpg']], $post[2]['media']);
        $this->assertSame(['actionType' => 'BOOK', 'url' => 'https://panorama.test/implant/'], $post[2]['callToAction']);
        $this->assertSame($action->id, (int) $first->fresh()->external_write_action_id);

        // Next day: the page went noindex → skipped, nothing sent.
        $this->pages['zirkonyum']->forceFill(['is_indexable' => false])->save();
        $this->travelTo(CarbonImmutable::parse('2026-10-08 11:00', 'Europe/Istanbul'));
        $this->assertSame(1, $queue->publishDue()['skipped']);
        $this->assertSame('Sayfa sitede yok ya da dizine kapalı.', $second->fresh()->note);
        $this->assertSame(1, ExternalWriteAction::query()->count());
    }

    public function test_a_post_drafted_before_the_site_media_was_read_still_goes_out_with_the_page_image(): void
    {
        $post = GbpQueuedPost::query()->create([
            'digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages['implant']->id, 'angle' => 'tanim',
            'publish_on' => '2026-10-07', 'summary' => self::text('implant'), 'url' => $this->pages['implant']->url, 'action_type' => 'BOOK',
            'image_url' => null, 'status' => GbpQueuedPost::APPROVED, 'approved_by' => $this->admin->id]);

        $this->travelTo(CarbonImmutable::parse('2026-10-07 11:00', 'Europe/Istanbul'));
        $this->assertSame(1, app(GbpPostQueue::class)->publishDue()['published']);

        $sent = collect($this->calls)->first(fn (array $c): bool => $c[0] === 'POST' && str_contains($c[1], 'localPosts'));
        $this->assertSame([['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://panorama.test/wp-content/uploads/implant.jpg']], $sent[2]['media']);
        $this->assertSame('https://panorama.test/wp-content/uploads/implant.jpg', $post->fresh()->image_url);
    }

    public function test_a_manual_post_that_day_wins_and_a_failed_post_can_be_retried(): void
    {
        $queue = app(GbpPostQueue::class);
        $post = GbpQueuedPost::query()->create(['digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages['implant']->id,
            'angle' => 'tanim', 'publish_on' => '2026-10-06', 'summary' => self::text('implant'), 'url' => $this->pages['implant']->url, 'status' => GbpQueuedPost::APPROVED, 'approved_by' => $this->admin->id]);
        app(ExternalWriteService::class)->requestLocalPost($this->admin, $this->location, ['summary' => 'Elle yazılan bugünkü gönderi metni.']);

        $this->travelTo(CarbonImmutable::parse('2026-10-06 11:00', 'Europe/Istanbul'));
        $this->assertSame(1, $queue->publishDue()['skipped']);
        $this->assertSame('Bugün elle gönderi var.', $post->fresh()->note);

        $failed = GbpQueuedPost::query()->create(['digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages['blog']->id,
            'angle' => 'ozet', 'publish_on' => '2026-10-05', 'summary' => self::text('blog'), 'url' => $this->pages['blog']->url, 'status' => GbpQueuedPost::FAILED, 'note' => 'API kapalı']);
        Livewire::actingAs($this->admin)->test(PostPlanPage::class, ['location' => $this->location->id])->assertSee('Tekrar dene')->call('retry', $failed->id);
        $this->assertSame([GbpQueuedPost::APPROVED, '2026-10-06'], [$failed->fresh()->status, substr((string) $failed->fresh()->publish_on, 0, 10)]);
    }

    public function test_share_today_takes_the_next_pool_post_shows_it_first_and_allows_one_post_a_day(): void
    {
        $make = fn (string $day, string $page): GbpQueuedPost => GbpQueuedPost::query()->create(['digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id,
            'page_id' => $this->pages[$page]->id, 'angle' => 'tanim', 'publish_on' => $day, 'summary' => self::text($page), 'url' => $this->pages[$page]->url,
            'action_type' => 'BOOK', 'status' => GbpQueuedPost::DRAFT]);
        $implant = $make('2026-10-09', 'implant');
        $zirkon = $make('2026-10-12', 'zirkonyum');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole(Roles::TEAM_MEMBER);
        Livewire::actingAs($operator)->test(PostPlanPage::class)->call('startShare', $this->location->id)->assertForbidden();

        $page = Livewire::actingAs($this->admin)->test(PostPlanPage::class)
            ->call('openBrand', $this->brand->id)
            ->assertSee('Bugün paylaş')
            ->call('startShare', $this->location->id)
            ->assertSee('havuzdaki 2 gönderiden 1.')
            ->assertSee('09 Ekim gününden alınır')
            ->assertSee('taslak (bu tıklama onaydır)')
            ->call('nextShare')
            ->assertSee('12 Ekim gününden alınır')
            ->call('nextShare')
            ->call('confirmShare', $implant->id)
            ->assertSee('Gönderi Google’a gönderiliyor.')
            ->assertSee('09 Ekim günü boşaldı')
            ->assertSet('sharing', null)
            ->assertSee('Bugün paylaşıldı');

        $implant->refresh();
        $this->assertSame([GbpQueuedPost::PUBLISHED, '2026-10-06', $this->admin->id], [$implant->status, substr((string) $implant->publish_on, 0, 10), (int) $implant->approved_by]);
        $action = ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_LOCAL_POST)->sole();
        $this->assertSame([$implant->id, 'succeeded'], [(int) $action->request_payload['queue_id'], $action->status]);
        $this->assertContains('2026-10-09', app(GbpPostQueue::class)->emptyDays($this->location), 'the day it came from is planned again');

        $this->expectException(ValidationException::class);
        app(GbpPostQueue::class)->publishToday($this->admin, $this->location, $zirkon->id);
    }

    public function test_share_today_with_an_empty_pool_says_so(): void
    {
        Livewire::actingAs($this->admin)->test(PostPlanPage::class)
            ->call('openBrand', $this->brand->id)
            ->call('startShare', $this->location->id)
            ->assertSee('Havuzda bu işletme için hazır gönderi yok');
        $this->assertSame(0, ExternalWriteAction::query()->count());
    }

    public function test_the_screen_groups_by_brand_filters_shows_why_days_are_empty_and_reads_a_brand_before_approving(): void
    {
        $this->location->forceFill(['name' => 'İşletme Profili · Panorama Çankaya Diş | İmplant | Zirkonyum'])->save();
        $sibling = $this->profile('Panorama Keçiören', 'accounts/11/locations/33');
        $other = Brand::factory()->create(['customer_id' => $this->brand->customer_id, 'name' => 'Decco Perde']);
        $lonely = DigitalAsset::factory()->create(['brand_id' => $other->id, 'type' => 'google_business_profile', 'status' => 'active', 'name' => 'Decco Perde Manisa']);
        foreach (['2026-10-07' => 'implant', '2026-10-08' => 'zirkonyum'] as $day => $page) {
            GbpQueuedPost::query()->create(['digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages[$page]->id, 'angle' => 'tanim',
                'publish_on' => $day, 'summary' => self::text($page), 'url' => $this->pages[$page]->url, 'status' => GbpQueuedPost::DRAFT]);
        }
        GbpQueuedPost::query()->create(['digital_asset_id' => $sibling->id, 'brand_id' => $this->brand->id, 'page_id' => $this->pages['blog']->id, 'angle' => 'ozet',
            'publish_on' => '2026-10-09', 'summary' => self::text('blog'), 'url' => $this->pages['blog']->url, 'status' => GbpQueuedPost::DRAFT]);

        $this->assertSame('Panorama Çankaya Diş', PostPlanPage::shortName('İşletme Profili · Panorama Çankaya Diş | İmplant | Zirkonyum'));
        Livewire::actingAs($this->admin)->test(PostPlanPage::class)
            ->assertSee('Panorama Ankara')->assertSee('2 işletme')->assertSee('Decco Perde')->assertSee('Markaya web sitesi bağlı değil')
            ->assertDontSee('Panorama Keçiören')
            ->call('openBrand', $this->brand->id)->assertSee('Panorama Çankaya Diş')->assertSee('Panorama Keçiören')->assertSee('Henüz hazırlanmadı')
            ->call('setFilter', 'draft')->assertDontSee('Decco Perde')->assertSee('Panorama Keçiören')
            // Sade panel (2026-10-20): the page link lost its "↗" text (now an icon), so the check reads the link's title attribute (decoration only).
            ->call('openDay', $this->location->id, '2026-10-08')->assertSee('Zirkonyum Kaplama')->assertDontSee('title="Diş İmplantı"', false)
            ->call('startReading', $this->brand->id)->assertSee('onay bekleyen 3 gönderi')->assertSee('Panorama Keçiören')
            ->call('approveAll', null, $this->brand->id)->assertSee('3 gönderi onaylandı');

        $this->assertSame(0, GbpQueuedPost::query()->where('status', GbpQueuedPost::DRAFT)->count());
        $this->assertSame(1, GbpQueuedPost::query()->where('digital_asset_id', $sibling->id)->where('status', GbpQueuedPost::APPROVED)->count());
        $this->assertNotNull($lonely->id);
    }

    public function test_a_location_page_goes_out_only_from_its_own_branch_and_unlabelled_pages_wait(): void
    {
        $text = str_repeat('Şubemizde implant ve zirkonyum tedavileri, muayene ve kontrol randevuları verilir. ', 20);
        $page = fn (string $path, string $title, ?string $category): Page => Page::query()->create(['website_asset_id' => $this->site->id, 'url' => 'https://panorama.test'.$path,
            'url_hash' => hash('sha256', $path), 'path' => $path, 'title' => $title, 'category' => $category, 'language' => 'tr', 'is_indexable' => true, 'content_text' => $text,
            'word_count' => 300, 'changed_at' => now()->subMonths(3), 'created_at' => now()->subMonths(6)]);
        $own = $page('/cankaya-subesi/', 'Çankaya Şubesi', 'lokasyon');
        $other = $page('/kizilay-subesi/', 'Kızılay Şubesi', 'lokasyon');
        $chosen = $page('/subelerimiz/merkez/', 'Merkez şube', 'lokasyon');
        $unlabelled = $page('/hakkimizda/', 'Hakkımızda', null);
        $queue = app(GbpPostQueue::class);
        $used = fn (): array => array_map(fn (array $s): int => $s['page']->id, $queue->slots($this->location, $queue->emptyDays($this->location)));

        $this->assertContains($own->id, $used());
        $this->assertNotContains($other->id, $used(), 'another branch’s page is not posted from this profile');
        $this->assertNotContains($chosen->id, $used());
        $this->assertNotContains($unlabelled->id, $used(), 'a page without a category waits for its label');

        GbpBranchPage::query()->create(['digital_asset_id' => $this->location->id, 'brand_id' => $this->brand->id, 'website_asset_id' => $this->site->id,
            'page_id' => $chosen->id, 'status' => GbpBranchPage::CHOSEN]);
        $this->assertContains($chosen->id, $used(), 'the page the operator chose as this branch’s page');
    }
}
