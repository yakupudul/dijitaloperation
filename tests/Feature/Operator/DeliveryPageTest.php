<?php

namespace Tests\Feature\Operator;

use App\Livewire\Operator\Delivery\DeliveryPage;
use App\Models\AgencySetting;
use App\Models\Agreement;
use App\Models\Brand;
use App\Models\BrandReport;
use App\Models\ContentSiteState;
use App\Models\DigitalAsset;
use App\Models\GbpQueuedPost;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\Operator\Agenda;
use App\Services\Operator\Deliveries;
use App\Services\Site\SiteSuggestionTypes;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Teslim: what a paying brand was due this month against what it got. */
final class DeliveryPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-16 10:00:00');
        Http::fake();
        $this->actingAs($this->admin);
    }

    private function brand(string $name, string $since = '2026-09-01'): Brand
    {
        $brand = Brand::factory()->create(['name' => $name]);
        Agreement::query()->create(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active', 'fee' => 14000, 'due_day' => 5, 'starts_on' => $since]);

        return $brand;
    }

    private function article(Brand $brand, string $at): void
    {
        Suggestion::query()->create(['brand_id' => $brand->id, 'channel' => 'search', 'decision_key' => 'content.x', 'fingerprint' => Str::random(20),
            'material_hash' => 'x', 'title' => 'Yazı', 'reason' => 'r', 'priority' => 1, 'action_type' => SiteSuggestionTypes::CONTENT, 'target_type' => 'brand',
            'target_id' => $brand->id, 'status' => Suggestion::APPLIED, 'applied_at' => $at, 'action' => [], 'evidence' => []]);
    }

    public function test_a_brand_behind_its_plan_is_listed_first_and_reaches_the_day_list(): void
    {
        $behind = $this->brand('Zambak Kliniği');
        $fine = $this->brand('Akasya Polikliniği');
        Brand::factory()->create(['name' => 'Anlaşmasız Marka']);
        foreach ([$behind, $fine] as $brand) {
            $site = DigitalAsset::factory()->create(['brand_id' => $brand->id, 'type' => 'website']);
            ContentSiteState::for($site)->forceFill(['new_per_week' => 2])->save();
            $place = DigitalAsset::factory()->create(['brand_id' => $brand->id, 'type' => 'google_business_profile']);
            foreach (['2026-12-03', '2026-12-10', '2026-12-20'] as $day) {
                GbpQueuedPost::query()->create(['digital_asset_id' => $place->id, 'brand_id' => $brand->id, 'angle' => 'service', 'publish_on' => $day, 'summary' => 'Metin',
                    'status' => $brand->is($fine) || $day === '2026-12-03' ? GbpQueuedPost::PUBLISHED : GbpQueuedPost::FAILED]);
            }
        }
        foreach (range(1, 4) as $i) {
            $this->article($fine, '2026-12-0'.$i.' 09:00:00');
        }
        $this->article($behind, '2026-11-28 09:00:00');
        BrandReport::query()->create(['brand_id' => $fine->id, 'month' => '2026-11', 'sent_at' => '2026-12-02 10:00:00']);

        $board = app(Deliveries::class)->month();
        $this->assertSame([2, 1], [$board['total'], $board['short']]);
        $first = $board['rows'][0];
        $this->assertSame('Zambak Kliniği', $first['brand']);
        $this->assertSame(['articles', 'posts', 'report'], $first['short']);
        $this->assertSame(['0 / 4', '1 / 2', 'Gönderilmedi'], [$first['lines']['articles']['text'], $first['lines']['posts']['text'], $first['lines']['report']['text']]);
        $this->assertSame([], $board['rows'][1]['short']);
        $this->assertSame('4 / 4', $board['rows'][1]['lines']['articles']['text']);

        Livewire::test(DeliveryPage::class)->assertSee('1 markada Aralık teslimi geride')->assertSee('Zambak Kliniği')->assertSee('0 / 4')->assertDontSee('Anlaşmasız Marka');
        $row = collect(app(Agenda::class)->today($this->admin->id)['rows'])->firstWhere('key', 'delivery');
        $this->assertSame('Zambak Kliniği', $row['line']);
    }

    public function test_a_brand_that_started_this_month_owes_only_its_own_weeks(): void
    {
        $new = $this->brand('Yeni Klinik', '2026-12-08');
        $site = DigitalAsset::factory()->create(['brand_id' => $new->id, 'type' => 'website']);
        ContentSiteState::for($site)->forceFill(['new_per_week' => 3])->save();

        $row = app(Deliveries::class)->month()['rows'][0];
        $this->assertSame('0 / 3', $row['lines']['articles']['text']);
        $this->assertSame('Sırası gelmedi', $row['lines']['report']['text']);

        $this->actingAs(User::factory()->create(['is_active' => true]));
        Livewire::test(DeliveryPage::class)->assertForbidden();
    }
}
