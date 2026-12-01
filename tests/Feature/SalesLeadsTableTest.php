<?php

namespace Tests\Feature;

use App\Livewire\Operator\Sales\LeadCardPage;
use App\Livewire\Operator\Sales\SalesPage;
use App\Models\AgencySetting;
use App\Models\SalesLead;
use App\Models\SalesLeadEvent;
use App\Models\User;
use App\Services\Sales\SalesLeads;
use App\Services\Sales\StandingRules;
use App\Services\Sales\TodayFive;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Adaylar tablosu (yakup 2026-11-07): whose turn, last talk, next step, offer; ready views; calls logged; closing asks why. */
class SalesLeadsTableTest extends TestCase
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
        CarbonImmutable::setTestNow('2026-11-07 08:00:00');
        Http::fake();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_a_price_in_a_sent_text_is_read_as_the_monthly_offer(): void
    {
        $this->assertSame(14000, SalesLead::priceIn('Web sitesi 30.000 TL, SEO + İşletme Profili 14.000 TL + KDV/ay'));
        $this->assertSame(12000, SalesLead::priceIn('Aylık 12.000 TL + KDV.'));
        $this->assertSame(9000, SalesLead::priceIn('9000 ₺'));
        $this->assertNull(SalesLead::priceIn('Fiyatı görüşelim'));
        $this->assertSame('seo_gbp', SalesLead::serviceIn('SEO ve İşletme Profili yönetimi'));

        $leads = app(SalesLeads::class);
        $lead = $leads->quickAdd(['name' => 'Dt. Eslem', 'phone' => '0532 111 22 33'], $this->admin);
        $leads->markSent($lead, 'Hocam SEO + İşletme Profili aylık 14.000 TL + KDV.', $this->admin);
        $lead = $lead->fresh();
        $this->assertSame('contacted', $lead->stage, 'our own price is not the offer stage');
        $this->assertSame(14000, $lead->offer_amount);
        $this->assertSame('seo_gbp', $lead->offer_service);
        $this->assertFalse($lead->offer_confirmed, 'read from the text: a suggestion until confirmed');

        Livewire::test(SalesPage::class)->call('confirmOffer', $lead->id)->assertHasNoErrors();
        $this->assertTrue($lead->fresh()->offer_confirmed);
        // A confirmed offer is never overwritten by a later text.
        $leads->markSent($lead->fresh(), 'Web sitesi 30.000 TL', $this->admin);
        $this->assertSame(14000, $lead->fresh()->offer_amount);
    }

    public function test_the_list_shows_whose_turn_the_last_talk_and_the_views_count(): void
    {
        $leads = app(SalesLeads::class);
        $waiting = $leads->quickAdd(['name' => 'Dr. Yaşar', 'company' => 'Yaşar Klinik', 'phone' => '0533 500 03 25'], $this->admin);
        $waiting->forceFill(['last_contact_at' => now()->subDays(3), 'last_incoming_at' => now()->subDay(), 'notes' => "Ajanslardan yanmış\nikinci satır"])->save();
        $quiet = $leads->quickAdd(['name' => 'Dt. Gözde', 'phone' => '0534 000 11 22'], $this->admin);
        $quiet->forceFill(['last_contact_at' => now()->subDays(20), 'next_step_at' => null, 'next_step' => null, 'created_at' => now()->subDays(30)])->save();

        $this->assertTrue($waiting->fresh()->awaitsUs());
        $this->assertFalse($quiet->fresh()->awaitsUs());

        $page = Livewire::test(SalesPage::class)->set('tab', 'adaylar');
        $page->assertSee('Dr. Yaşar')->assertSee('Sende')->assertSee('Ajanslardan yanmış')->assertSee('Cevap bekleniyor')->assertDontSee('Adım yok');
        $counts = $page->viewData('viewCounts');
        $this->assertSame(2, $counts['acik']);
        $this->assertSame(1, $counts['borclu']);
        $this->assertSame(0, $counts['adimsiz'], 'a card waiting for their answer is not "adımsız"');
        $this->assertSame(1, $counts['soguyan']);
        $this->assertSame([$waiting->id, $quiet->id], $page->viewData('list')->pluck('id')->all(), 'the one waiting for my answer comes first');

        $page->set('view', 'borclu');
        $this->assertSame([$waiting->id], $page->viewData('list')->pluck('id')->all());
        // A search looks in the note too.
        $page->set('q', 'yanmış');
        $this->assertSame([$waiting->id], $page->viewData('list')->pluck('id')->all());
        $this->get('/satis?sekme=adaylar')->assertOk()->assertSee('Cevap borçlu olduklarım');
    }

    public function test_a_call_is_logged_from_the_row_and_must_end_with_a_next_step_or_a_close(): void
    {
        $leads = app(SalesLeads::class);
        $lead = $leads->quickAdd(['name' => 'Dr. Ercan', 'phone' => '0552 818 71 48'], $this->admin);

        $page = Livewire::test(SalesPage::class)->set('tab', 'adaylar')->call('openDialog', 'touch', $lead->id)
            ->set('touch.body', '')->set('touch.date', '')->call('saveTouch')->assertHasErrors(['touch.body', 'touch.date']);

        $page->set('touch.body', 'Fiyatı sordu, ortağıyla konuşacak')->set('touch.next', 'Teklifi hatırlat')->set('touch.date', '2026-11-10')
            ->call('saveTouch')->assertHasNoErrors()->assertSet('dialog', '');
        $lead = $lead->fresh();
        $this->assertSame('talking', $lead->stage);
        $this->assertSame('Teklifi hatırlat', $lead->next_step);
        $this->assertSame('2026-11-10', $lead->next_step_at->timezone('Europe/Istanbul')->toDateString());
        $this->assertNotNull($lead->last_contact_at);
        $this->assertTrue($lead->events()->where('kind', 'call')->exists());
        $this->assertSame(0, $lead->stageDays());

        // Closing from the touch dialog takes a reason instead of a date.
        Livewire::test(SalesPage::class)->call('openDialog', 'touch', $lead->id)->set('touch.channel', 'in_person')
            ->set('touch.body', 'Başka ajansla devam ediyor')->set('touch.close', 'other_agency')->call('saveTouch')->assertHasNoErrors();
        $lead = $lead->fresh();
        $this->assertSame('lost', $lead->stage);
        $this->assertSame('other_agency', $lead->lost_reason);
        $this->assertTrue($lead->events()->where('kind', 'meeting')->exists());
    }

    public function test_closing_always_asks_why(): void
    {
        $leads = app(SalesLeads::class);
        $lead = $leads->quickAdd(['name' => 'Kemal Bey', 'phone' => '0535 000 00 01'], $this->admin);

        // Bugün's "Kapat" opens the reason dialog instead of closing as "Sessiz kaldı".
        $page = Livewire::test(SalesPage::class)->call('setStage', $lead->id, 'lost')->assertSet('dialog', 'close');
        $this->assertSame('new', $lead->fresh()->stage);
        $page->call('saveClose')->assertHasErrors('closeReason');
        $page->set('closeReason', 'price')->set('closeNote', 'Bütçe yok')->call('saveClose')->assertHasNoErrors();
        $this->assertSame('price', $lead->fresh()->lost_reason);

        $other = $leads->quickAdd(['name' => 'Bülent Bey', 'phone' => '0535 000 00 02'], $this->admin);
        Livewire::test(LeadCardPage::class, ['lead' => (string) $other->id])->call('setStage', 'lost')->assertHasErrors('lostReason');
        $this->assertSame('new', $other->fresh()->stage);
    }

    public function test_note_and_offer_are_set_from_the_row_and_the_results_sum_the_offers(): void
    {
        $leads = app(SalesLeads::class);
        $lead = $leads->quickAdd(['name' => 'Dr. Aslı', 'phone' => '0536 000 00 03'], $this->admin);

        Livewire::test(SalesPage::class)->set('tab', 'adaylar')
            ->call('openDialog', 'note', $lead->id)->set('noteText', 'Karar verici eşi')->call('saveNote')->assertHasNoErrors()
            ->call('openDialog', 'offer', $lead->id)->set('offerAmount', '18.000')->set('offerService', 'seo')->call('saveOffer')->assertHasNoErrors();
        $lead = $lead->fresh();
        $this->assertSame('Karar verici eşi', $lead->notes);
        $this->assertSame(18000, $lead->offer_amount);
        $this->assertTrue($lead->offer_confirmed);

        $page = Livewire::test(SalesPage::class)->set('tab', 'adaylar')->set('view', 'teklif');
        $this->assertSame(18000, $page->viewData('offerTotal'));
        Livewire::test(SalesPage::class)->set('tab', 'sonuclar')->assertSee('Teklifte bekleyen')->assertSee('18.000 ₺')->assertSee('beklenen 5.400 ₺ (%30)');
    }

    public function test_a_card_without_a_name_takes_the_name_we_greeted_them_with(): void
    {
        $this->assertSame('Aslı Hocam', SalesLeads::greetedName('Aslı Hocam merhaba, sitenizi inceledik.'));
        $this->assertSame('Şaban Bey', SalesLeads::greetedName('Merhaba Şaban Bey, geç dönüş için kusura bakmayın.'));
        $this->assertSame('Dr. Yaşar Hocam', SalesLeads::greetedName('Dr. Yaşar Hocam merhaba'));
        $this->assertNull(SalesLeads::greetedName('Hocam merhaba, ben Moximu\'dan Yakup.'));
        $this->assertNull(SalesLeads::greetedName('Merhaba, mesajınız için teşekkürler.'));
    }

    public function test_the_table_writes_the_number_once_and_shows_what_they_want_and_the_offer(): void
    {
        $leads = app(SalesLeads::class);
        $nameless = $leads->quickAdd(['phone' => '0536 598 67 51'], $this->admin);
        $nameless->forceFill(['phone' => '+90 +90 536 598 67 51', 'draft_summary' => 'Harita kaydı için fiyat sordu.', 'offer_amount' => 14000])->save();

        $html = Livewire::test(SalesPage::class)->set('tab', 'adaylar')->html();
        $this->assertStringContainsString('İsimsiz', $html);
        $table = substr($html, (int) strpos($html, 'data-sales-views'));
        $this->assertSame(1, substr_count($table, '>+90 536 598 67 51<'), 'the number is written once, in one shape');
        $this->assertStringNotContainsString('+90 +90', $html);
        $this->assertStringContainsString('Harita kaydı için fiyat sordu.', $html);
        $this->assertStringContainsString('Ne istiyor', $html);
        $this->assertStringNotContainsString('E-posta</span>', $html);
    }

    public function test_today_five_shows_the_nearest_to_money_first_and_the_deck_runs_out(): void
    {
        app(TodayFive::class)->reset();
        $leads = app(SalesLeads::class);
        $make = function (string $name, array $fill) use ($leads): SalesLead {
            $lead = $leads->quickAdd(['name' => $name, 'phone' => '0532 '.random_int(100, 999).' '.random_int(10, 99).' '.random_int(10, 99)], $this->admin);
            $lead->forceFill($fill)->save();

            return $lead->fresh();
        };
        $plain = $make('Sıradan Bekleyen', ['last_incoming_at' => now()->subDays(2), 'last_contact_at' => now()->subDays(3)]);
        $strong = $make('Güçlü Bekleyen', ['last_incoming_at' => now()->subDay(), 'last_contact_at' => now()->subDays(3), 'is_strong' => true, 'draft' => 'Hocam merhaba, hazır cevap.']);
        $make('Adımı Gelen', ['next_step' => 'Ara', 'next_step_at' => now()->subDay(), 'last_contact_at' => now()->subDays(4)]);
        foreach (range(1, 4) as $i) {
            $make('Dolgu '.$i, ['next_step' => 'Yaz', 'next_step_at' => now()->subDays($i), 'last_contact_at' => now()->subDays(9)]);
        }
        $later = $make('Yarına Kalan', ['last_incoming_at' => now()->subDay(), 'last_contact_at' => now()->subDays(3), 'next_step' => 'Yaz', 'next_step_at' => now()->addDays(2)]);

        $deck = app(TodayFive::class)->deck();
        $this->assertCount(5, $deck, 'never more than five, however long the list behind it');
        $this->assertSame($strong->id, $deck[0]['lead']->id, 'a strong prospect waiting for our answer comes first');
        $this->assertSame($plain->id, $deck[1]['lead']->id);
        $this->assertNotContains($later->id, $deck->pluck('lead.id')->all(), 'put off to a later day stays out of today');

        $page = Livewire::test(SalesPage::class)
            ->assertSeeHtml('data-sales-five-card="'.$strong->id.'"')
            ->assertSee('Bugün 5 kişi')
            ->assertSee('Hocam merhaba, hazır cevap.')
            ->assertDontSeeHtml('data-sales-view="bugun"');

        $page->call('fiveSent', $strong->id)->assertDontSeeHtml('data-sales-five-card="'.$strong->id.'"')->assertSee('Bugün 4 kişi');
        $this->assertFalse($strong->fresh()->awaitsUs());
        $page->call('fiveLater', $plain->id)->assertDontSeeHtml('data-sales-five-card="'.$plain->id.'"')->assertSee('Bugün 3 kişi');
        $this->assertTrue($plain->fresh()->next_step_at->gt(SalesLead::endOfToday()));
        $this->assertCount(3, app(TodayFive::class)->deck(), 'the deck is not refilled: the day has an end');

        // Someone who writes today joins it: an answer is owed the same day.
        $new = $make('Bugün Yazan', ['last_incoming_at' => now(), 'last_contact_at' => null]);
        $this->assertContains($new->id, app(TodayFive::class)->deck()->pluck('lead.id')->all());
    }

    public function test_one_sentence_finds_the_person_keeps_the_note_and_sets_the_day(): void
    {
        $leads = app(SalesLeads::class);
        $serap = $leads->quickAdd(['name' => 'Serap Hanım', 'company' => 'Gülüş Diş', 'phone' => '0532 111 22 33'], $this->admin);
        $ali = $leads->quickAdd(['name' => 'Ali Akbulut', 'phone' => '0533 444 55 66'], $this->admin);
        $ali2 = $leads->quickAdd(['name' => 'Ali Demir', 'phone' => '0534 777 88 99'], $this->admin);

        // 2026-11-07 is a Saturday: "perşembe" is the 12th.
        $page = Livewire::test(SalesPage::class)->set('told', 'Serap Hanım perşembe arayacak')->call('tell')->assertSet('told', '');
        $serap = $serap->fresh();
        $this->assertSame('2026-11-12', $serap->next_step_at->timezone('Europe/Istanbul')->toDateString());
        $this->assertStringContainsString('arayacak', (string) $serap->next_step);
        $this->assertSame('Serap Hanım perşembe arayacak', $serap->events()->where('kind', 'note')->latest('id')->value('body'));

        // Two people fit: it asks which, then writes on the one picked.
        $page->set('told', 'Ali ile konuştum, fiyatı düşünecek')->call('tell')->assertSee('hangisi')->assertSeeHtml('data-sales-tell-who')
            ->call('tell', $ali2->id)->assertSet('told', '')->assertDontSeeHtml('data-sales-tell-who');
        $this->assertSame(1, $ali2->events()->where('kind', 'call')->count());
        $this->assertSame(0, $ali->events()->where('kind', 'call')->count());

        // The last four digits are enough; nobody known gets a plain answer.
        $page->set('told', '5566 yarın yazacak')->call('tell');
        $this->assertSame('2026-11-08', $ali->fresh()->next_step_at->timezone('Europe/Istanbul')->toDateString());
        $page->set('told', 'Mehmet yarın arayacak')->call('tell')->assertSee('tanıdığım bir kişi yok')->assertSet('told', 'Mehmet yarın arayacak');
    }

    public function test_a_hand_typed_test_record_can_be_deleted_but_a_customer_or_a_chat_record_cannot(): void
    {
        $leads = app(SalesLeads::class);
        $test = $leads->quickAdd(['name' => 'TEST Kayıt', 'phone' => '0532 111 22 33'], $this->admin);
        $chat = $leads->quickAdd(['name' => 'Sohbetten Gelen', 'phone' => '0533 444 55 66'], $this->admin);
        $chat->forceFill(['conversation_id' => 77])->save();

        Livewire::test(SalesPage::class)->assertSeeHtml('data-sales-remove')
            ->call('removeLead', $test->id)->assertSee('kayıt silindi')
            ->call('removeLead', $chat->id)->assertSee('Aday olmayan');
        $this->assertNull(SalesLead::query()->find($test->id));
        $this->assertSame(0, SalesLeadEvent::query()->where('lead_id', $test->id)->count());
        $this->assertNotNull(SalesLead::query()->find($chat->id));
    }

    public function test_the_price_list_is_the_one_price_source_and_is_edited_by_hand(): void
    {
        $this->assertStringContainsString('14.000', StandingRules::prices());
        $this->assertStringNotContainsString('14.000', StandingRules::text(), 'the rules carry no price of their own');
        Livewire::test(SalesPage::class)->set('tab', 'ayarlar')->assertSeeHtml('data-sales-prices')
            ->set('pricesText', 'Ana paket 16.000 + KDV/ay.')->call('savePrices')->assertHasNoErrors();
        $this->assertSame('Ana paket 16.000 + KDV/ay.', StandingRules::prices());
        $this->assertStringContainsString('FİYAT LİSTESİ', StandingRules::forAi());
        $this->assertStringEndsWith('Ana paket 16.000 + KDV/ay.', StandingRules::forAi());
    }
}
