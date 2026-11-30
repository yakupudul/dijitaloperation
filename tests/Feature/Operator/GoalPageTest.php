<?php

namespace Tests\Feature\Operator;

use App\Livewire\Operator\Goal\GoalPage;
use App\Models\AgencySetting;
use App\Models\SalesLead;
use App\Models\User;
use App\Services\Operator\GoalPath;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Hedef: the customer goal read backwards, with the weakest link named. */
final class GoalPageTest extends TestCase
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
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        Http::fake();
        $this->actingAs($this->admin);
    }

    public function test_the_goal_is_read_backwards_and_the_weak_link_is_named(): void
    {
        $empty = app(GoalPath::class)->page();
        $this->assertSame('Son üç ayda hiç başvuru yok; önce başvuru gelmeli.', $empty['verdict']);
        $this->assertSame(13, $empty['months_left']);
        $this->assertSame($empty['target'] - $empty['count'], $empty['missing']);
        $this->assertNull($empty['chain'][0]['need'], 'no rate is said without a win');

        foreach (['2026-09-10', '2026-10-10', '2026-10-20', '2026-11-05'] as $i => $day) {
            $lead = SalesLead::query()->create(['name' => 'Kişi '.$i, 'stage' => 'talking', 'source' => 'whatsapp', 'last_contact_at' => $day.' 12:00:00']);
            $lead->forceFill(['created_at' => $day.' 09:00:00'])->saveQuietly();
        }

        $goal = app(GoalPath::class)->page();
        $this->assertSame(4, array_sum(array_column(array_filter($goal['months'], fn ($m) => ! $m['running']), 'opened')));
        $this->assertSame(1.3, $goal['chain'][0]['average']);
        $this->assertStringContainsString('hiçbiri teklife ulaşmadı', $goal['verdict']);

        Livewire::test(GoalPage::class)->assertOk()->assertSee('Hedef tersten')->assertSee('Ay ay')->assertSee('hiçbiri teklife ulaşmadı')->assertSee((string) $goal['missing']);
    }

    public function test_only_an_admin_opens_it(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $this->actingAs($other);
        Livewire::test(GoalPage::class)->assertForbidden();
        $this->actingAs($this->admin)->get(route('operator.goal'))->assertOk()->assertSee('Hedef');
    }
}
