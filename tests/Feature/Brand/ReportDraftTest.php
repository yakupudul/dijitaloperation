<?php

namespace Tests\Feature\Brand;

use App\Livewire\Operator\Portfolio\BrandFindingsCard;
use App\Models\AgencySetting;
use App\Models\Agreement;
use App\Models\Brand;
use App\Models\BrandFinding;
use App\Models\BrandSession;
use App\Models\User;
use App\Services\Brand\MonthlySession;
use App\Services\Brand\ReportDraft;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Rapor taslağı: last month's report waits as a draft from the first days of the month. */
final class ReportDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-01 06:20:00');
        Http::fake();
        $this->actingAs($admin);
    }

    private function brand(string $name, string $since): Brand
    {
        $brand = Brand::factory()->create(['name' => $name]);
        Agreement::query()->create(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active', 'fee' => 14000, 'due_day' => 5, 'starts_on' => $since]);

        return $brand;
    }

    private function done(Brand $brand, string $title, string $result, string $at, ?string $effect = null): void
    {
        BrandFinding::query()->create(['brand_id' => $brand->id, 'kind' => 'finding', 'area' => 'Web sitesi', 'title' => $title, 'evidence' => 'k', 'status' => 'done',
            'result' => $result, 'effect' => $effect, 'resolved_at' => $at]);
    }

    public function test_a_paying_brand_gets_last_months_report_as_a_draft_that_can_be_rewritten(): void
    {
        $brand = $this->brand('Akasya Polikliniği', '2026-09-01');
        $young = $this->brand('Yeni Klinik', '2026-11-20');
        $quiet = $this->brand('Sessiz Klinik', '2026-09-01');
        $this->done($brand, 'Kopya üç sayfa tek sayfada birleştirildi', 'Üç sayfa birleştirildi.', '2026-11-12 10:00:00', 'Aylık tık 100 → 140');
        $this->done($brand, 'Randevu formu ölçüme bağlandı', 'Form gönderimleri sayılıyor.', '2026-11-20 10:00:00');
        $this->done($brand, 'Ekim işi', 'Eski.', '2026-10-20 10:00:00');
        $this->done($young, 'Yeni iş', 'Yapıldı.', '2026-11-25 10:00:00');

        $run = app(ReportDraft::class)->run();
        $this->assertSame(['written' => 1, 'brands' => ['Akasya Polikliniği']], $run, 'a brand that started late or has nothing to say gets no draft');
        $session = BrandSession::query()->where('brand_id', $brand->id)->firstOrFail();
        $this->assertSame(['2026-12', 'draft', true], [$session->month, $session->status, $session->auto]);
        $this->assertSame([['what' => 'Kopya üç sayfa tek sayfada birleştirildi', 'result' => 'Aylık tık 100 → 140'], ['what' => 'Randevu formu ölçüme bağlandı', 'result' => 'Form gönderimleri sayılıyor.']], $session->report_lines);
        $this->assertStringContainsString('Kasım ayının taslağı', $session->summary);
        $this->assertSame(0, BrandSession::query()->where('brand_id', $quiet->id)->count());

        $this->assertSame(0, app(ReportDraft::class)->run()['written'], 'not written twice');
        Livewire::test(BrandFindingsCard::class, ['brandId' => $brand->id])->assertSee('Aralık 2026 rapor taslağı')->assertSee('Aylık tık 100 → 140');

        app(MonthlySession::class)->write($brand, ['summary' => 'Kasım: tık 100 → 140.', 'report_lines' => [['what' => 'Sayfalar birleştirildi', 'result' => 'Tık arttı']]]);
        $session->refresh();
        $this->assertFalse($session->auto);
        $this->assertSame('Kasım: tık 100 → 140.', $session->summary);
        Livewire::test(BrandFindingsCard::class, ['brandId' => $brand->id])->assertSee('Aralık 2026 oturumu');

        $this->get(route('brand-report.quarter', ['token' => $session->token]))->assertNotFound();
        $older = BrandSession::query()->create(['brand_id' => $brand->id, 'month' => '2026-11', 'summary' => 'Ekim', 'jobs' => [], 'report_lines' => [['what' => 'Site hızlandırıldı', 'result' => 'Mobil hız 30 → 55']],
            'status' => 'approved', 'approved_at' => '2026-11-03 10:00:00', 'token' => str_repeat('a', 48)]);
        app(MonthlySession::class)->approve($session);
        $this->get(route('brand-report.quarter', ['token' => $session->token]))->assertOk()->assertSee('son 2 ayda yapılanlar')->assertSeeInOrder(['Kasım 2026', 'Site hızlandırıldı', 'Aralık 2026', 'Sayfalar birleştirildi']);
        $this->get(route('brand-report', ['token' => $older->token]))->assertOk()->assertSee('Site hızlandırıldı')->assertDontSee('Sayfalar birleştirildi');
        Livewire::test(BrandFindingsCard::class, ['brandId' => $brand->id])->assertSee('Son 3 ay sayfası');
    }
}
