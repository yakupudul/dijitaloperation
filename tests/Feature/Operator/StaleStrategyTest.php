<?php

namespace Tests\Feature\Operator;

use App\Models\AgencySetting;
use App\Models\Brand;
use App\Models\Strategy;
use App\Models\User;
use App\Services\Operator\Agenda;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A draft strategy nobody decided on comes to the day list. */
final class StaleStrategyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_draft_older_than_two_weeks_asks_for_a_decision(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        Http::fake();
        $this->actingAs($admin);
        $brand = Brand::factory()->create(['name' => 'Akasya']);
        CarbonImmutable::setTestNow('2026-11-01 10:00:00');
        $old = Strategy::query()->create(['brand_id' => $brand->id, 'title' => 'Arama ağı planı', 'channel' => 'google_ads', 'status' => 'draft']);
        CarbonImmutable::setTestNow('2026-11-25 10:00:00');
        Strategy::query()->create(['brand_id' => $brand->id, 'title' => 'Yeni taslak', 'channel' => 'meta', 'status' => 'draft']);
        Strategy::query()->create(['brand_id' => $brand->id, 'title' => 'Uygulanan', 'channel' => 'meta', 'status' => 'active']);
        CarbonImmutable::setTestNow('2026-12-03 10:00:00');

        $rows = collect(app(Agenda::class)->today($admin->id)['rows'])->filter(fn (array $row): bool => str_starts_with((string) $row['key'], 'strategy:'))->values();
        $this->assertSame(['strategy:'.$old->id], $rows->pluck('key')->all());
        $this->assertSame('Akasya strateji taslağı', $rows[0]['title']);
        $this->assertStringContainsString('«Arama ağı planı» 32 gündür karar bekliyor; yazıldığı veri eskidi', $rows[0]['line']);
        CarbonImmutable::setTestNow();
    }
}
