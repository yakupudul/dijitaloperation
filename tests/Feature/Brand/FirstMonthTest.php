<?php

namespace Tests\Feature\Brand;

use App\Livewire\Operator\Portfolio\BrandFindingsCard;
use App\Models\AgencySetting;
use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\BrandOffering;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Brand\FirstMonth;
use App\Services\Catalog\ServiceCatalogService;
use App\Services\Operator\Agenda;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** İlk 30 gün: a new customer's setup as one dated list, read from what is recorded. */
final class FirstMonthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        Http::fake();
        $this->actingAs($this->admin);
        $this->brand = Brand::factory()->create(['name' => 'Akasya Polikliniği']);
    }

    public function test_steps_are_read_from_the_records_and_a_late_one_reaches_the_day_list(): void
    {
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->assertNull(app(FirstMonth::class)->of($this->brand), 'no agreement, no list');

        $agreement = Agreement::query()->create(['brand_id' => $this->brand->id, 'customer_id' => $this->brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active',
            'fee' => 14000, 'due_day' => 5, 'starts_on' => '2026-11-30']);
        $plan = app(FirstMonth::class)->of($this->brand);
        $this->assertSame([1, 0, 10, 0], [$plan['day'], $plan['done'], $plan['total'], $plan['late']]);
        $this->assertSame('contract', $plan['next']['key']);
        $this->assertSame(0, app(FirstMonth::class)->late()->count());

        CarbonImmutable::setTestNow('2026-12-09 10:00:00');
        $agreement->update(['contract_on' => '2026-12-01']);
        AgreementPayment::query()->create(['agreement_id' => $agreement->id, 'period' => '2026-12', 'amount' => 14000, 'due_on' => '2026-12-05', 'paid_on' => '2026-12-02']);
        ServiceCategory::query()->firstOrCreate(['code' => 'dental'], ['name' => 'Diş sağlığı', 'normalized_key' => 'dis sagligi']);
        $service = app(ServiceCatalogService::class)->resolveOrCreate('Diş İmplantı', 'dental', actor: $this->admin)['service'];
        BrandOffering::query()->create(['brand_id' => $this->brand->id, 'service_catalog_item_id' => $service->id, 'status' => 'active', 'priority' => 'main', 'locked' => true]);
        $plan = app(FirstMonth::class)->of($this->brand);
        $steps = collect($plan['steps'])->keyBy('key');
        $this->assertTrue($steps['contract']['done'] && $steps['payment']['done'] && $steps['services']['done']);
        $this->assertTrue($steps['access']['late'] && $steps['site']['late'] && $steps['accounts']['late']);
        $this->assertFalse($steps['baseline']['late'], 'its day has not passed');
        $this->assertSame('Müşteri', $steps['access']['owner_label']);

        $late = app(FirstMonth::class)->late();
        $this->assertSame('İlk 30 günde gecikti: Erişimler (müşteri), Web sitesinin bağlanması (sen) ve 1 adım daha', $late->first()['line']);
        $row = collect(app(Agenda::class)->today($this->admin->id)['rows'])->firstWhere('key', 'first:'.$this->brand->id);
        $this->assertSame('Akasya Polikliniği', $row['title']);

        Livewire::test(BrandFindingsCard::class, ['brandId' => $this->brand->id])->assertSee('İlk 30 gün')->assertSee('3/10')->assertSee('9. gün, 3 adım gecikti')->assertSee('Erişim bağlantısı hazırlanmadı');

        CarbonImmutable::setTestNow('2027-01-20 10:00:00');
        $this->assertNull(app(FirstMonth::class)->of($this->brand), 'the list leaves the page by itself');
        Livewire::test(BrandFindingsCard::class, ['brandId' => $this->brand->id])->assertDontSee('İlk 30 gün');
    }
}
