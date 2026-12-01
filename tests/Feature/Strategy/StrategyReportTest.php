<?php

namespace Tests\Feature\Strategy;

use App\Livewire\Operator\Portfolio\BrandStrategiesTab;
use App\Models\Brand;
use App\Models\Strategy;
use App\Models\User;
use App\Services\Measurement\BrandConversionDictionary;
use App\Services\Strategy\StrategyReport;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Stratejinin karnesi: the 30 days before a strategy began beside the last 30 full days. */
final class StrategyReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_applied_strategy_is_read_at_its_marks_and_a_young_one_waits(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        $this->actingAs($admin);
        $brand = Brand::factory()->create(['name' => 'Akasya']);
        $make = fn (string $title, string $since, string $status = 'active'): Strategy => Strategy::query()->create(['brand_id' => $brand->id, 'title' => $title,
            'channel' => 'google_ads', 'status' => $status, 'status_changed_at' => $since]);
        $good = $make('Telefon ve WhatsApp', '2026-10-01 09:00:00');
        $bad = $make('Geniş eşleme', '2026-08-20 09:00:00');
        $young = $make('Yeni plan', '2026-11-25 09:00:00');
        $draft = $make('Taslak', '2026-09-01 09:00:00', 'draft');
        CarbonImmutable::setTestNow('2026-12-03 10:00:00');
        $today = CarbonImmutable::parse('2026-12-03', 'Europe/Istanbul');

        // Windows asked for, and what each strategy had in them.
        $asked = [];
        $report = new class(app(BrandConversionDictionary::class), $asked, [$good->id => [20.0, 31.0], $bad->id => [40.0, 22.0]]) extends StrategyReport
        {
            /** @param array<int, array{0: float, 1: float}> $numbers */
            public function __construct(BrandConversionDictionary $dictionary, public array &$asked, private readonly array $numbers)
            {
                parent::__construct($dictionary);
            }

            protected function demand(Strategy $strategy, CarbonImmutable $from, CarbonImmutable $to): float
            {
                $this->asked[$strategy->id][] = $from->toDateString().'/'.$to->toDateString();

                return $this->numbers[$strategy->id][count($this->asked[$strategy->id]) - 1];
            }
        };

        $a = $report->of($good, $today);
        $this->assertSame(['2026-09-01/2026-09-30', '2026-11-01/2026-11-30'], $asked[$good->id]);
        $this->assertSame([60, 60, 'better', 0.55], [$a['day'], $a['mark'], $a['verdict'], $a['change']]);
        $this->assertSame('60. gün: 30 günde 20 talepten 31 talebe çıktı (%55 artış). İşe yaradı.', $a['line']);
        $b = $report->of($bad, $today);
        $this->assertSame([90, 'worse'], [$b['mark'], $b['verdict']]);
        $this->assertStringContainsString('40 talepten 22 talebe indi (%45 düşüş). İşe yaramadı', $b['line']);
        $this->assertSame(['early', 'Karne 30. günde okunur; bugün 5. gün.'], [$report->of($young, $today)['verdict'], $report->of($young, $today)['line']]);
        $this->assertNull($report->of($draft, $today));

        $this->app->instance(StrategyReport::class, $report);
        Livewire::test(BrandStrategiesTab::class, ['brandId' => $brand->id])->assertSeeHtml('data-strategy-report')->assertSee('İşe yaradı')->assertSee('Karne 30. günde okunur');
        CarbonImmutable::setTestNow();
    }
}
