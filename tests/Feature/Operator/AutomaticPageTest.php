<?php

namespace Tests\Feature\Operator;

use App\Livewire\Operator\Automatic\AutomaticPage;
use App\Models\AgencySetting;
use App\Models\User;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Kendiliğinden olanlar: one list of what happens unasked, with its state. */
final class AutomaticPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_says_what_is_on_what_is_off_and_what_never_happens(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        $settings = AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->actingAs($admin);

        $this->get(route('operator.automatic'))->assertOk()->assertSee('Kendiliğinden olanlar');
        Livewire::test(AutomaticPage::class)
            ->assertSeeHtml('data-automatic-rule="repair" data-state="on"')->assertSee('İlk gönderim 3 Aralık 07:00')
            ->assertSeeHtml('data-automatic-rule="feedback" data-state="off"')->assertSee('Hiçbir markada açık değil')
            ->assertSee('Yorum yanıtları: her yanıt senin ya da müşterinin onayıyla gider.');

        $settings->forceFill(['repair_auto_send' => false])->save();
        Livewire::test(AutomaticPage::class)->assertSeeHtml('data-automatic-rule="repair" data-state="off"')->assertSeeHtml('data-automatic-rule="content" data-state="on"');

        $member = User::factory()->create(['is_active' => true]);
        $this->actingAs($member);
        Livewire::test(AutomaticPage::class)->assertForbidden();
    }
}
