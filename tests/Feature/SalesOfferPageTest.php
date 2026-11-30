<?php

namespace Tests\Feature;

use App\Livewire\Operator\Sales\LeadCardPage;
use App\Models\AgencySetting;
use App\Models\OfferPage;
use App\Models\SalesLead;
use App\Models\User;
use App\Services\Operator\Agenda;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Teklif sayfası: the offer as a link, with its openings counted. */
final class SalesOfferPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_offer_goes_as_a_page_and_a_repeated_opening_reaches_the_day_list(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        AgencySetting::query()->firstOrCreate([], ['agency_name' => 'Moximu']);
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        Http::fake();
        $this->actingAs($admin);
        $lead = SalesLead::query()->create(['name' => 'Akasya Polikliniği', 'stage' => 'priced', 'source' => 'whatsapp', 'phone' => '905550001122', 'offer_amount' => 14000, 'offer_service' => 'seo_gbp',
            'offer_confirmed' => true, 'last_contact_at' => '2026-12-01 09:00:00']);

        $card = Livewire::test(LeadCardPage::class, ['lead' => $lead->id])->assertSee('Teklif sayfası');
        $card->set('offerFindings', "1. Randevu formu çalışmıyor\n- Harita kaydında telefon eski\n[tarih] eklenecek")->call('writeOfferPage')->assertSee('Doldurulmamış');
        $this->assertSame(0, OfferPage::query()->count());
        $card->set('offerFindings', "1. Randevu formu çalışmıyor\n- Harita kaydında telefon eski")->call('writeOfferPage')->assertSee('Henüz açılmadı');
        $page = OfferPage::query()->firstOrFail();
        $this->assertSame(['Randevu formu çalışmıyor', 'Harita kaydında telefon eski'], $page->findings);

        $url = route('offer-page', ['token' => $page->token]);
        $this->get($url)->assertOk()->assertSee('14.000 TL')->assertSee('SEO + İşletme Profili')->assertSee('Randevu formu çalışmıyor');
        $this->assertSame(0, $page->fresh()->opens, 'the operator\'s own look is a preview');

        auth()->logout();
        $this->get($url)->assertOk()->assertSee('noindex', false);
        $this->get($url)->assertOk();
        $this->assertSame(1, $page->fresh()->opens, 'a reload is the same look');
        CarbonImmutable::setTestNow('2026-12-01 15:00:00');
        $this->get($url)->assertOk();
        $this->get(route('offer-page.start', ['token' => $page->token]))->assertRedirectContains('https://wa.me/905388610288');
        $page->refresh();
        $this->assertSame(2, $page->opens);
        $this->assertNotNull($page->started_at);
        $this->get(route('offer-page', ['token' => str_repeat('x', 48)]))->assertNotFound();

        $this->actingAs($admin);
        $row = collect(app(Agenda::class)->today($admin->id)['rows'])->firstWhere('key', 'offer:'.$lead->id);
        $this->assertSame('Teklifi 2 kez açtı, son 18:00. Şimdi yazmanın tam zamanı.', $row['line']);
        Livewire::test(LeadCardPage::class, ['lead' => $lead->id])->assertSee('2 kez açıldı')->assertSee('bastı');

        $lead->forceFill(['last_contact_at' => '2026-12-01 15:30:00'])->save();
        CarbonImmutable::setTestNow('2026-12-01 16:00:00');
        $this->assertNull(collect(app(Agenda::class)->today($admin->id)['rows'])->firstWhere('key', 'offer:'.$lead->id), 'answered since the last look');
    }
}
