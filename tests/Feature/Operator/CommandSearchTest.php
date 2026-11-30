<?php

namespace Tests\Feature\Operator;

use App\Livewire\Demo\GlobalSearch;
use App\Models\AgencySetting;
use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\BrandFinding;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Arama: screens and actions first, a brand with what waits on it, and the next step beside it. */
final class CommandSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_brand_is_found_with_its_numbers_and_actions_come_by_their_own_words(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        Http::fake();
        $this->actingAs($admin);
        $brand = Brand::factory()->create(['name' => 'Akasya Polikliniği']);
        $agreement = Agreement::query()->create(['brand_id' => $brand->id, 'customer_id' => $brand->customer_id, 'kind' => 'monthly', 'plan' => 'auto', 'status' => 'active', 'fee' => 14000, 'due_day' => 5, 'starts_on' => '2026-09-01']);
        AgreementPayment::query()->create(['agreement_id' => $agreement->id, 'period' => '2026-11', 'amount' => 14000, 'due_on' => '2026-11-05']);
        BrandFinding::query()->create(['brand_id' => $brand->id, 'kind' => 'finding', 'area' => 'Web sitesi', 'title' => 'Form çalışmıyor', 'evidence' => 'k', 'status' => 'open']);

        Livewire::test(GlobalSearch::class)->set('q', 'akasya')
            ->assertSee('14.000 TL gecikmiş · 1 bulgu bekliyor')->assertSee('Akasya Polikliniği: ödeme hatırlatması hazırla');
        Livewire::test(GlobalSearch::class)->set('q', 'tahsilat')->assertSee('Geciken ödemeleri hatırlat');
        Livewire::test(GlobalSearch::class)->set('q', 'teslim')->assertSee('Bu ayın teslimine bak');
    }
}
