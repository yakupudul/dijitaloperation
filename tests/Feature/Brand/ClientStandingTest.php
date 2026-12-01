<?php

namespace Tests\Feature\Brand;

use App\Livewire\Operator\Portfolio\PortfolioPage;
use App\Models\AgencySetting;
use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Brand\ClientStanding;
use App\Services\Operator\Agenda;
use App\Services\Operator\PortfolioReader;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Müşteri durumu: fee, month, late money and one number per paying brand. */
final class ClientStandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_late_money_and_a_missing_report_together_mark_a_brand_that_may_leave(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-16 10:00:00');
        Http::fake();
        $this->actingAs($admin);

        $clinic = ServiceCategory::query()->create(['code' => 'dis_klinigi', 'name' => 'Diş kliniği', 'normalized_key' => 'dis klinigi']);
        $scrap = ServiceCategory::query()->create(['code' => 'hurda', 'name' => 'Hurda', 'normalized_key' => 'hurda']);
        $weak = Brand::factory()->create(['name' => 'Zambak Kliniği', 'sector_id' => $clinic->id]);
        $firm = Brand::factory()->create(['name' => 'Akasya Polikliniği', 'sector_id' => $scrap->id]);
        Brand::factory()->create(['name' => 'Anlaşmasız Marka']);
        $agreements = [];
        foreach ([[$weak, '2026-10-01', 5], [$firm, '2026-12-01', 25]] as [$brand, $since, $dueDay]) {
            $agreements[$brand->id] = Agreement::query()->create(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active',
                'fee' => 14000, 'due_day' => $dueDay, 'starts_on' => $since]);
        }
        AgreementPayment::query()->create(['agreement_id' => $agreements[$weak->id]->id, 'period' => '2026-10', 'amount' => 14000, 'due_on' => '2026-10-05']);
        AgreementPayment::query()->create(['agreement_id' => $agreements[$weak->id]->id, 'period' => '2026-11', 'amount' => 14000, 'paid_amount' => 4000, 'due_on' => '2026-11-05']);
        // The day list writes the payment rows of a running agreement; the first read happens after it.
        $row = collect(app(Agenda::class)->today($admin->id)['rows'])->firstWhere('key', 'standing');
        $all = app(ClientStanding::class)->all();
        $this->assertSame([$weak->id, $firm->id], array_keys($all));
        $this->assertSame([14000, 3, 38000, 72], [$all[$weak->id]['fee'], $all[$weak->id]['months'], $all[$weak->id]['late'], $all[$weak->id]['late_days']]);
        $this->assertSame(52, $all[$weak->id]['score'], 'late for more than 45 days (40) and last month\'s report not sent (8)');
        $this->assertSame([1, 0, 100], [$all[$firm->id]['months'], $all[$firm->id]['late'], $all[$firm->id]['score']]);
        $this->assertSame([$weak->id], array_column(app(ClientStanding::class)->atRisk(), 'brand_id'));
        $this->assertSame('Zambak Kliniği ayrılabilir', $row['title']);
        $this->assertStringContainsString('38.000 TL 72 gündür gecikmede', $row['line']);
        $this->assertStringContainsString('hatırlat', $row['line']);

        Livewire::withQueryParams(['sira' => 'risk'])->test(PortfolioPage::class)
            ->assertSeeInOrder(['Zambak Kliniği', '3. ay', '38.000 TL 72 gün gecikti', 'durum 52', 'Akasya Polikliniği', 'ödeme zamanında', 'durum 100', 'Anlaşmasız Marka'])
            ->assertSeeHtml('data-portfolio-sectors')->assertSee('Türe göre gelir')->assertSee('Türü yazılmamış');
        $sectors = collect(app(PortfolioReader::class)->bySector(app(PortfolioReader::class)->rows()))->keyBy('sector');
        $this->assertSame([1, 1, 14000, 14000], array_values(array_slice($sectors['Hurda'], 1)));
        $this->assertSame([1, 0, 0, 0], array_values(array_slice($sectors['Türü yazılmamış'], 1)));
    }
}
