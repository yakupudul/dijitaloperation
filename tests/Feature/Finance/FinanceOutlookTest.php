<?php

namespace Tests\Feature\Finance;

use App\Livewire\Operator\Finance\FinancePage;
use App\Models\AgencySetting;
use App\Models\AiTask;
use App\Models\Brand;
use App\Models\User;
use App\Services\Finance\FinanceBoard;
use App\Services\Finance\FinanceOutlook;
use App\Services\Finance\FinanceSettings;
use App\Services\Sales\Agreements;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Finans › Anlaşmalar: the next three months' cash, what is left per brand, and the raise message. */
final class FinanceOutlookTest extends TestCase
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
        CarbonImmutable::setTestNow('2026-11-13 10:00:00');
        Http::fake();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_cash_moves_a_late_payers_money_and_profit_and_the_raise_text_read_the_records(): void
    {
        $agreements = app(Agreements::class);
        $brand = Brand::factory()->create(['name' => 'Akasya Polikliniği']);
        $slow = $agreements->start($brand, ['kind' => 'monthly', 'fee' => '10000', 'starts_on' => '2025-05-01', 'due_day' => 25, 'services' => ['seo_gbp']], $this->admin);
        $agreements->start(null, ['kind' => 'monthly', 'party' => 'Zamanında Ödeyen', 'fee' => '20000', 'starts_on' => '2026-11-01', 'due_day' => 20], $this->admin);
        app(FinanceBoard::class)->month(CarbonImmutable::parse('2026-11-01'));
        // Every earlier month was paid ten days after its day.
        foreach ($slow->payments()->whereDate('due_on', '<', '2026-11-01')->get() as $payment) {
            $agreements->markPaid($payment, $payment->due_on->addDays(10)->toDateString());
        }

        $cash = app(FinanceOutlook::class)->cash();
        $this->assertSame(['2026-11', '2026-12', '2027-01'], array_map(fn (array $m): string => $m['month']->format('Y-m'), $cash['months']));
        [$november, $december] = $cash['months'];
        $this->assertSame([30000, 20000], [$november['due'], $november['expected']], 'the slow payer\'s November lands in December');
        $this->assertSame([30000, 30000, 10000], [$december['due'], $december['expected'], $december['moved_in']]);
        $this->assertSame(10000, $cash['later']);
        $this->assertSame([['name' => 'Akasya Polikliniği', 'days' => 10]], $cash['habits']);

        AiTask::query()->forceCreate(['brand_id' => $brand->id, 'operation' => 'site.cluster_match', 'resume_key' => hash('sha256', 'k'), 'sequence' => 1, 'input_hash' => 'h', 'instructions' => 'x', 'input' => 'DATA_JSON {}', 'output_schema' => [], 'resume' => 'k', 'status' => AiTask::DONE,
            'completed_at' => now()->subDays(3), 'cost_usd' => 2.5, 'done_by' => 'claude-api:1']);
        foreach (range(1, 90) as $minute) {
            DB::table('operator_activity')->insert(['user_id' => $this->admin->id, 'day' => '2026-11-10', 'minute' => $minute, 'brand_id' => $brand->id, 'views' => 1, 'clicks' => 0]);
        }
        $profit = app(FinanceOutlook::class)->profit();
        $row = collect($profit['rows'])->firstWhere('brand_id', $brand->id);
        $this->assertSame([10000, 90, true], [$row['fee'], $row['minutes'], $row['over_time']]);
        $this->assertGreaterThan(0, $row['ai']);
        $this->assertSame((int) round(($row['fee'] - $row['ai']) / 1.5), $row['per_hour']);

        app(FinanceSettings::class)->put(['inflation' => 40.0]);
        $raise = app(FinanceBoard::class)->raises()['rows']->firstWhere('name', 'Akasya Polikliniği');
        $text = app(FinanceOutlook::class)->raiseText($raise);
        $this->assertStringContainsString('Mayıs 2025 tarihinden beri 10.000 TL + KDV aylık ücretle', $text);
        $this->assertStringContainsString('1 Aralık itibarıyla '.number_format($raise['same'], 0, ',', '.').' TL + KDV', $text);
        $this->assertStringNotContainsString('[', $text);

        // October's fee came on 4 November: its KDV is kept aside this month.
        $this->assertSame(['received' => 10000, 'vat' => 2000, 'rate' => 20], app(FinanceOutlook::class)->vatAside());
        $page = Livewire::test(FinancePage::class)->set('tab', 'anlasmalar');
        $page->set('view', 'nakit')->assertSee('Önümüzdeki üç ay')->assertSee('Aralık 2026')->assertSee('önceki aydan kayan')->assertSee('Akasya Polikliniği ortalama 10 gün')->assertSeeHtml('data-finance-vat-aside');
        $page->set('view', 'kar')->assertSee('Marka başına ne kalıyor')->assertSee('Akasya Polikliniği')->assertSee('1 sa 30 dk');
        $page->set('view', 'zam')->assertSee('Zam metnini göster')->assertSee('Mayıs 2025 tarihinden beri');
    }
}
