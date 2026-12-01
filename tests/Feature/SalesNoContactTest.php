<?php

namespace Tests\Feature;

use App\Livewire\Operator\Sales\LeadCardPage;
use App\Models\SalesLead;
use App\Models\User;
use App\Services\Sales\NoContact;
use App\Services\Sales\SalesLeads;
use App\Services\Sales\SalesReplyWriter;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Rahatsız etme: who asked not to be written to is left alone. */
final class SalesNoContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_short_refusal_is_recognised_and_ordinary_sentences_are_not(): void
    {
        foreach (['Lütfen bir daha yazmayın', 'İLGİLENMİYORUM', 'numaramı silin', 'Beni aramayın lütfen', 'Teşekkürler istemiyorum', 'Listenizden çıkarın'] as $text) {
            $this->assertTrue(NoContact::asks($text), $text);
        }
        foreach (['Fiyat nedir', 'Yarın arar mısınız', 'Yazın lütfen', '', str_repeat('Şu an istemiyorum ama sitemiz için birkaç sorum var. ', 5)] as $text) {
            $this->assertFalse(NoContact::asks($text), $text);
        }
    }

    public function test_the_card_closes_no_text_is_written_and_a_new_question_lifts_the_line(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Roles::ADMIN);
        CarbonImmutable::setTestNow('2026-12-02 09:00:00');
        Http::fake();
        Queue::fake();
        $leads = app(SalesLeads::class);
        $lead = SalesLead::query()->create(['name' => 'Akasya Polikliniği', 'stage' => 'contacted', 'source' => 'whatsapp', 'phone' => '905550001122',
            'next_step' => '2. gün takibi', 'next_step_at' => '2026-12-03', 'draft' => 'Merhaba', 'last_incoming_at' => '2026-12-02 08:59:00']);
        $leads->event($lead, 'message_out', 'Merhaba, sitenizi inceledim.', CarbonImmutable::parse('2026-12-01 10:00:00'));
        $leads->event($lead, 'message_in', 'Lütfen bir daha yazmayın', CarbonImmutable::parse('2026-12-02 08:59:00'));

        $this->assertFalse(app(SalesReplyWriter::class)->write($lead->id));
        Http::assertNothingSent();
        $lead->refresh();
        $this->assertSame(['lost', 'not_fit'], [$lead->stage, $lead->lost_reason]);
        $this->assertNotNull($lead->no_contact_at);
        $this->assertNull($lead->draft);
        $this->assertNull($lead->next_step);

        $this->actingAs($admin);
        Livewire::test(LeadCardPage::class, ['lead' => $lead->id])->assertSee(NoContact::NOTE);

        // Reopened by hand: still nothing is written for this person.
        $lead->forceFill(['stage' => 'contacted', 'lost_at' => null, 'lost_reason' => null])->save();
        $this->assertFalse(app(SalesReplyWriter::class)->write($lead->id));
        Http::assertNothingSent();
        $this->assertSame('contacted', $lead->fresh()->stage, 'a card reopened by hand is not closed a second time for the same message');

        CarbonImmutable::setTestNow('2026-12-20 09:00:00');
        $leads->event($lead, 'message_in', 'Merhaba, fiyat alabilir miyim', CarbonImmutable::parse('2026-12-20 08:59:00'));
        $this->assertFalse(app(NoContact::class)->check($lead->fresh()));
        $this->assertNull($lead->fresh()->no_contact_at);
        Livewire::test(LeadCardPage::class, ['lead' => $lead->id])->assertDontSee(NoContact::NOTE);
    }

    public function test_a_customer_saying_no_to_one_thing_is_not_flagged(): void
    {
        $lead = SalesLead::query()->create(['name' => 'Müşteri', 'stage' => 'won', 'lifecycle' => 'customer', 'source' => 'whatsapp', 'phone' => '905550001133']);
        app(SalesLeads::class)->event($lead, 'message_in', 'Fatura istemiyorum', CarbonImmutable::now());
        $this->assertFalse(app(NoContact::class)->check($lead));
    }
}
