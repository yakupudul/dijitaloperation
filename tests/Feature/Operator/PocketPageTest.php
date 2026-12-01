<?php

namespace Tests\Feature\Operator;

use App\Livewire\Operator\Pocket\PocketPage;
use App\Models\AgencySetting;
use App\Models\Brand;
use App\Models\BrandFinding;
use App\Models\SalesLead;
use App\Models\User;
use App\Services\Sales\Agreements;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Cep: the three things done from the phone, each with one main button. */
final class PocketPageTest extends TestCase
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
        CarbonImmutable::setTestNow('2026-11-12 10:00:00');
        Http::fake();
        $this->actingAs($this->admin);
    }

    public function test_waiting_people_are_answered_or_left_for_tomorrow(): void
    {
        $first = SalesLead::query()->create(['name' => 'Ayşe Yılmaz', 'stage' => 'new', 'source' => 'whatsapp', 'phone' => '905550001122',
            'draft' => 'Merhaba Ayşe Hanım, yarın arayabilirim.', 'last_incoming_at' => now()->subMinutes(42)]);
        $second = SalesLead::query()->create(['name' => 'Mehmet Kaya', 'stage' => 'new', 'source' => 'whatsapp', 'last_incoming_at' => now()->subMinutes(5)]);
        SalesLead::query()->create(['name' => 'Cevaplanan Kişi', 'stage' => 'talking', 'source' => 'whatsapp', 'last_incoming_at' => now()->subHours(3), 'last_contact_at' => now()->subHours(2)]);

        $page = Livewire::test(PocketPage::class)->assertSee('2 kişi senden cevap bekliyor')->assertSee('Ayşe Yılmaz')->assertSee('Mehmet Kaya')->assertDontSee('Cevaplanan Kişi');

        $page->call('sent', $first->id)->assertDontSee('Merhaba Ayşe Hanım');
        $this->assertNotNull($first->fresh()->last_contact_at);

        $page->call('later', $second->id)->assertSee('gününe bırakıldı')->assertSee('Cevap bekleyen kimse yok.');
        $this->assertSame('2026-11-13', $second->fresh()->next_step_at->toDateString());
    }

    public function test_a_call_from_the_phone_is_written_on_the_card(): void
    {
        $reached = SalesLead::query()->create(['name' => 'Ayşe Yılmaz', 'stage' => 'new', 'source' => 'whatsapp', 'phone' => '905550001122', 'last_incoming_at' => now()->subMinutes(42)]);
        $missed = SalesLead::query()->create(['name' => 'Mehmet Kaya', 'stage' => 'new', 'source' => 'whatsapp', 'phone' => '905550001133', 'last_incoming_at' => now()->subMinutes(5)]);

        $page = Livewire::test(PocketPage::class)->assertSee('Arama nasıl geçti?');
        $page->call('called', $reached->id, 'reached')->assertSee('görüşme karta yazıldı');
        $this->assertSame(['talking', 'Telefon: görüşüldü.'], [$reached->fresh()->stage, $reached->events()->where('kind', 'call')->value('body')]);
        $this->assertNotNull($reached->fresh()->last_contact_at);

        $page->call('called', $missed->id, 'missed')->assertSee('yeniden aranacak')->assertSee('Cevap bekleyen kimse yok.');
        $this->assertSame(['Tekrar ara', '2026-11-13'], [$missed->fresh()->next_step, $missed->fresh()->next_step_at->toDateString()]);
    }

    public function test_an_unfilled_text_is_not_marked_sent(): void
    {
        $lead = SalesLead::query()->create(['name' => 'Ali Demir', 'stage' => 'new', 'source' => 'whatsapp', 'draft' => 'Merhaba, [tarih] günü uygun musunuz?', 'last_incoming_at' => now()->subMinutes(20)]);

        Livewire::test(PocketPage::class)->call('sent', $lead->id)->assertSee('doldurulmamış');
        $this->assertNull($lead->fresh()->last_contact_at);
    }

    public function test_approvals_and_late_money_have_their_own_tabs(): void
    {
        $brand = Brand::factory()->create(['name' => 'Panorama']);
        $finding = BrandFinding::query()->create(['brand_id' => $brand->id, 'kind' => 'finding', 'area' => 'Web sitesi', 'title' => 'Kopya sayfalar birleştirildi', 'status' => 'waiting', 'result' => 'Üç sayfa tek sayfaya yönlendi.']);
        $job = app(Agreements::class)->start($brand, ['kind' => 'monthly', 'fee' => '15000', 'starts_on' => '2026-10-01', 'due_day' => 5], $this->admin);
        $row = $job->payments()->orderBy('due_on')->firstOrFail();
        $row->forceFill(['due_on' => '2026-11-02'])->save();

        $page = Livewire::test(PocketPage::class)->call('show', 'onayla')->assertSee('Kopya sayfalar birleştirildi');
        $page->call('accept', $finding->id);
        $this->assertSame('done', $finding->fresh()->status);

        $page->call('show', 'para')->assertSee('Panorama')->assertSee('10 gündür açık')->assertSee('Nazik hatırlatma');
        $page->call('nudged', $row->id)->assertSee('1 kez hatırlatıldı');
        $page->call('paid', $row->id)->assertDontSee('10 gündür açık');
        $this->assertNotNull($row->fresh()->paid_on);
    }

    public function test_only_the_admin_opens_it(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));
        Livewire::test(PocketPage::class)->assertForbidden();
    }
}
