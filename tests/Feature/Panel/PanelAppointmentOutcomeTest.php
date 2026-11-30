<?php

namespace Tests\Feature\Panel;

use App\Livewire\Panel\Bell;
use App\Livewire\Panel\HomePage;
use App\Livewire\Panel\LeadsPage;
use App\Livewire\Panel\PerformancePage;
use App\Livewire\Panel\PersonPage;
use App\Livewire\Panel\PresetsPage;
use App\Livewire\Panel\UsersPage;
use App\Models\DigitalAsset;
use App\Panel\Jobs\SendPanelPush;
use App\Panel\Models\AccessRole;
use App\Panel\Models\PanelChannel;
use App\Panel\Models\PanelEvent;
use App\Panel\Models\PanelNotification;
use App\Panel\Models\PanelPerson;
use App\Panel\Models\PanelPushSubscription;
use App\Panel\Models\PanelReminder;
use App\Panel\Models\PanelRequest;
use App\Panel\Services\PanelLeads;
use App\Panel\Services\PanelNotifier;
use App\Panel\Services\PanelPerformance;
use App\Panel\Support\PanelStages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

final class PanelAppointmentOutcomeTest extends PanelTestCase
{
    private function person(int $brandId, string $name, string $stage, ?\DateTimeInterface $at): PanelPerson
    {
        $id = DB::table('panel_people')->insertGetId([
            'brand_id' => $brandId, 'name' => $name, 'stage' => $stage, 'source' => 'manual',
            'appointment_at' => $at, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
        ]);

        return PanelPerson::withoutGlobalScopes()->findOrFail($id);
    }

    public function test_home_lists_passed_appointments_and_marks_them_with_one_tap(): void
    {
        $came = $this->person($this->brandA->id, 'Gelen Gül', PanelStages::APPOINTMENT, now()->subDay());
        $missed = $this->person($this->brandA->id, 'Gelmeyen Lale', PanelStages::APPOINTMENT, now()->subHours(3));
        $this->person($this->brandA->id, 'Yarınki Nergis', PanelStages::APPOINTMENT, now('Europe/Istanbul')->addDay()->setTime(11, 0)->utc());
        $this->person($this->brandA->id, 'Eski Zambak', PanelStages::APPOINTMENT, now()->subDays(45));
        $other = $this->person($this->brandB->id, 'Yabancı Sümbül', PanelStages::APPOINTMENT, now()->subDay());
        $this->enter($this->managerA, $this->brandA);

        $page = Livewire::test(HomePage::class)
            ->assertSee('Randevusu geçenler')->assertSee('Gelen Gül')->assertSee('Gelmeyen Lale')
            ->assertSee('Yarın 1 randevu var')->assertSee('Yarın 11:00')
            ->assertDontSee('Eski Zambak')->assertDontSee('Yabancı Sümbül');

        $page->call('came', $came->id)->call('missed', $missed->id)->call('came', $other->id);

        $this->assertSame(PanelStages::CAME, $came->fresh()->stage);
        $this->assertSame(PanelStages::REACHED, $missed->fresh()->stage);
        $this->assertNull($missed->fresh()->appointment_at);
        $this->assertSame(1, PanelEvent::query()->where('person_id', $missed->id)->where('type', PanelEvent::NO_SHOW)->count());
        $this->assertSame(PanelStages::APPOINTMENT, PanelPerson::withoutGlobalScopes()->find($other->id)->stage, 'another brand\'s person is untouched');
        $page->assertDontSee('Randevusu geçenler');

        $sales = app(PanelPerformance::class)->sales(PanelPerson::query(), now()->subDays(30), now()->addDay());
        $this->assertSame(1, $sales['no_shows']);
        $this->assertGreaterThanOrEqual(2, $sales['appointments'], 'a missed appointment still counts as an appointment given');
    }

    public function test_a_viewer_sees_the_list_but_cannot_mark(): void
    {
        $person = $this->person($this->brandA->id, 'Gelen Gül', PanelStages::APPOINTMENT, now()->subDay());
        $viewer = $this->member($this->brandA, 'izleyici@example.test', role: 'İzleyici');
        $this->enter($viewer, $this->brandA);

        Livewire::test(HomePage::class)->assertSee('Gelen Gül')->assertDontSee('Gelmedi')->call('missed', $person->id)->assertForbidden();
        $this->assertSame(PanelStages::APPOINTMENT, $person->fresh()->stage);
    }

    public function test_the_add_form_tells_a_known_phone_before_saving(): void
    {
        $this->enter($this->managerA, $this->brandA);
        Livewire::test(LeadsPage::class)->set('adding', true)
            ->set('form.phone', '0535 000 11 22')->assertDontSee('Kayıtlı numara')
            ->set('form.phone', '+90 532 111 22 33')->assertSee('Kayıtlı numara')->assertSee('Ayşe Akasya')->assertSee('ikinci bir kişi açılmaz')
            ->set('form.phone', '0533 444 55 66')->assertDontSee('Kayıtlı numara');
    }

    public function test_call_and_whatsapp_taps_land_in_the_history_once(): void
    {
        $this->enter($this->managerA, $this->brandA);
        app(PanelLeads::class)->noShow($this->personA, $this->managerA->id);

        $page = Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])
            ->call('contacted', 'call')->call('contacted', 'call')->call('contacted', 'whatsapp')
            ->assertSee('Arandı')->assertSee('WhatsApp\'tan yazıldı')->assertSee('Randevuya gelmedi');
        $this->assertSame(2, PanelEvent::query()->where('person_id', $this->personA->id)->where('type', PanelEvent::CONTACT)->count());
        $page->call('contacted', 'sms')->assertStatus(422);

        $sales = app(PanelPerformance::class)->sales(PanelPerson::query(), now()->subDays(30), now()->addDay());
        $this->assertNotNull($sales['response'], 'a tap on Ara counts as the first answer');
        $this->assertSame(0, $sales['unanswered']);
    }

    public function test_the_panel_has_its_own_home_screen_manifest(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('panel.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertStringNotContainsString('MoxDOP', json_encode($manifest));
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(strtok($icon['src'], '?')));
        }

        $this->get($this->url('/giris'))->assertOk()->assertSee('/panel.webmanifest', false)->assertDontSee('/manifest.webmanifest', false);
        $this->enter($this->managerA, $this->brandA);
        Livewire::test(HomePage::class)->assertSee('ana ekranına ekleyin');
    }

    public function test_home_gathers_what_waits_today_in_one_list(): void
    {
        $this->person($this->brandA->id, 'Gelen Gül', PanelStages::APPOINTMENT, now()->subDay());
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(HomePage::class)->assertSee('Bugün sizi bekleyenler')
            ->assertSee('cevap bekleyen mesaj ve talep')->assertSee('yeni aday aranmayı bekliyor')->assertSee('randevunun sonucu işlenmedi')
            ->assertDontSee('hatırlatmanın günü geldi')->assertDontSee('Bugün bekleyen iş yok.');

        $this->enter($this->managerB, $this->brandB);
        PanelRequest::query()->update(['handled_at' => now()]);
        PanelPerson::query()->update(['stage' => PanelStages::REACHED]);
        Livewire::test(HomePage::class)->assertSee('Bugün bekleyen iş yok.');
    }

    public function test_lost_leads_worth_another_call_are_gathered(): void
    {
        $old = $this->person($this->brandA->id, 'Pahalı Papatya', PanelStages::LOST, null);
        $fresh = $this->person($this->brandA->id, 'Yeni Yasemin', PanelStages::LOST, null);
        $gone = $this->person($this->brandA->id, 'Uzak Orkide', PanelStages::LOST, null);
        DB::table('panel_people')->where('id', $old->id)->update(['lost_reason' => 'price', 'last_activity_at' => now()->subDays(40), 'created_at' => now()->subDays(60)]);
        DB::table('panel_people')->where('id', $fresh->id)->update(['lost_reason' => 'price', 'last_activity_at' => now()->subDays(5)]);
        DB::table('panel_people')->where('id', $gone->id)->update(['lost_reason' => 'other_place', 'last_activity_at' => now()->subDays(40), 'created_at' => now()->subDays(60)]);
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(HomePage::class)->assertSee('1 aday fiyat ya da ulaşılamama nedeniyle kapanmıştı');
        Livewire::test(LeadsPage::class)->set('winback', true)->assertSee('Geri kazanılabilecek adaylar')
            ->assertSee('Pahalı Papatya')->assertDontSee('Yeni Yasemin')->assertDontSee('Uzak Orkide')->assertDontSee('Ayşe Akasya');
    }

    public function test_a_customer_can_be_asked_for_a_google_review_from_whatsapp(): void
    {
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brandA->id, 'type' => 'google_business_profile']);
        DB::table('gbp_location_snapshots')->insert(['run_id' => 1, 'digital_asset_id' => $asset->id, 'external_resource_id' => 1, 'location_name' => 'locations/1', 'place_id' => 'ChIJtest123', 'captured_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])->assertDontSee('Yorum iste');
        app(PanelLeads::class)->setStage($this->personA, PanelStages::CUSTOMER, null, $this->managerA->id);
        Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])
            ->assertSee('Yorum iste')->assertSee('placeid%3DChIJtest123', false)->assertSee(rawurlencode('Merhaba Ayşe,'), false)
            ->call('contacted', 'review')->assertSee('Google yorumu istendi')->assertSee('Yeniden iste');

        $this->enter($this->managerB, $this->brandB);
        app(PanelLeads::class)->setStage($this->personB, PanelStages::CUSTOMER, null, $this->managerB->id);
        Livewire::test(PersonPage::class, ['person' => (string) $this->personB->id])->assertDontSee('Yorum iste');
    }

    public function test_several_leads_change_stage_and_owner_at_once(): void
    {
        $second = $this->person($this->brandA->id, 'İkinci İris', PanelStages::NEW, null);
        $sales = $this->member($this->brandA, 'satis@example.test', role: 'Satış');
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(LeadsPage::class)->set('selected', [$this->personA->id, $second->id, $this->personB->id])
            ->assertSee('3 aday seçildi')
            ->call('bulkStage', PanelStages::REACHED)->assertSet('selected', [])
            ->set('selected', [(string) $this->personA->id, (string) $second->id])->call('bulkAssign', (string) $sales->id)
            ->set('selected', [$second->id])->call('bulkStage', PanelStages::LOST)->assertStatus(422);

        $this->assertSame(PanelStages::REACHED, $this->personA->fresh()->stage);
        $this->assertSame($sales->id, $second->fresh()->assigned_user_id);
        $this->assertSame(PanelStages::NEW, PanelPerson::withoutGlobalScopes()->find($this->personB->id)->stage);
        $this->assertSame(1, PanelNotification::query()->where('panel_user_id', $sales->id)->where('type', 'assigned')->count());

        $viewer = $this->member($this->brandA, 'izleyici@example.test', role: 'İzleyici');
        $this->enter($viewer, $this->brandA);
        Livewire::test(LeadsPage::class)->set('selected', [$second->id])->call('bulkStage', PanelStages::CAME)->assertForbidden();
    }

    public function test_a_new_user_gets_a_ready_message_and_the_login_tells_what_to_do_without_a_password(): void
    {
        $this->get($this->url('/giris'))->assertOk()->assertSee('Şifrenizi mi unuttunuz?')->assertSee('Şifre ver');
        $this->enter($this->managerA, $this->brandA);
        $roleId = AccessRole::query()->where('name', 'Satış')->value('id');

        Livewire::test(UsersPage::class)->set('name', 'Selin Satış')->set('email', 'selin@example.test')->set('roleId', (string) $roleId)->call('add')
            ->assertHasNoErrors()->assertSee('Gönderilecek hazır mesaj')->assertSee('Merhaba Selin,')->assertSee('Mesajı kopyala')->assertSee('wa.me/?text=', false);
    }

    public function test_a_new_brand_sees_its_first_steps_until_they_are_done(): void
    {
        $this->enter($this->managerA, $this->brandA);
        Livewire::test(HomePage::class)->assertSee('Başlarken')->assertSee('1 / 3')->assertSee('Ekibinizi ekleyin')->assertSee('Ekibe git')->assertDontSee('Adaylara git');

        $sales = $this->member($this->brandA, 'satis@example.test', role: 'Satış');
        PanelChannel::query()->create(['channel' => 'whatsapp', 'status' => PanelChannel::CONNECTED, 'external_id' => '111']);
        Livewire::test(HomePage::class)->assertDontSee('Başlarken');

        $this->enter($sales, $this->brandA);
        Livewire::test(HomePage::class)->assertDontSee('Başlarken');
    }

    public function test_a_call_tap_from_the_list_home_and_inbox_card_lands_in_the_history(): void
    {
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(HomePage::class)->assertSeeHtml('data-panel-call')->call('contacted', $this->personA->id, 'call');
        Livewire::test(LeadsPage::class)->assertSeeHtml('data-panel-call')
            ->call('contacted', $this->personA->id, 'call')
            ->call('contacted', $this->personA->id, 'whatsapp')
            ->call('contacted', $this->personB->id, 'call');
        $this->assertSame(2, PanelEvent::query()->where('person_id', $this->personA->id)->where('type', PanelEvent::CONTACT)->count(), 'the same tap within ten minutes is one line');
        $this->assertSame(0, PanelEvent::withoutGlobalScopes()->where('person_id', $this->personB->id)->where('type', PanelEvent::CONTACT)->count());

        $viewer = $this->member($this->brandA, 'gormez@example.test', role: 'İzleyici');
        $this->enter($viewer, $this->brandA);
        Livewire::test(LeadsPage::class)->assertDontSeeHtml('data-panel-call')->call('contacted', $this->personA->id, 'call')->assertStatus(403);
    }

    public function test_the_brand_writes_its_own_review_request_and_sees_who_was_not_asked(): void
    {
        $asset = DigitalAsset::factory()->create(['brand_id' => $this->brandA->id, 'type' => 'google_business_profile']);
        DB::table('gbp_location_snapshots')->insert(['run_id' => 1, 'digital_asset_id' => $asset->id, 'external_resource_id' => 1, 'location_name' => 'locations/1', 'place_id' => 'ChIJtest123', 'captured_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $second = $this->person($this->brandA->id, 'İkinci İris', PanelStages::NEW, null);
        $second->forceFill(['phone' => '0535 000 11 22'])->save();
        $this->enter($this->managerA, $this->brandA);
        app(PanelLeads::class)->setStage($this->personA, PanelStages::CUSTOMER, null, $this->managerA->id);
        app(PanelLeads::class)->setStage($second, PanelStages::CUSTOMER, null, $this->managerA->id);

        Livewire::test(HomePage::class)->assertSee('2 müşterinizden henüz Google yorumu istenmedi');
        Livewire::test(PresetsPage::class)->assertSee('Yorum isteme mesajı')->assertSet('review', fn (string $text): bool => str_contains($text, '{link}'))
            ->set('review', 'Sevgili {ad}, iki satır yorumunuz bize yol gösterir.')->call('saveReview')->assertSee('Standart metne dön');

        Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])
            ->assertSee(rawurlencode('Sevgili Ayşe, iki satır yorumunuz bize yol gösterir.'), false)->assertSee('placeid%3DChIJtest123', false)
            ->call('contacted', 'review');
        Livewire::test(HomePage::class)->assertSee('1 müşterinizden henüz Google yorumu istenmedi');
        Livewire::test(LeadsPage::class)->set('unasked', true)->assertSee('İkinci İris')->assertDontSee('Ayşe Akasya');

        Livewire::test(PresetsPage::class)->call('standardReview')->assertSet('review', fn (string $text): bool => str_starts_with($text, 'Merhaba {ad}'));
        $this->enter($this->managerB, $this->brandB);
        Livewire::test(PresetsPage::class)->assertDontSee('Yorum isteme mesajı');
        Livewire::test(HomePage::class)->assertDontSee('Google yorumu istenmedi');
    }

    public function test_every_panel_page_starts_with_a_skip_link_for_keyboard_users(): void
    {
        $this->asPanel($this->managerA)->get($this->url('/'))->assertOk()->assertSee('data-panel-skip', false)->assertSee('id="icerik"', false);
    }

    public function test_a_fresh_bell_line_is_handed_to_the_device_as_a_notification(): void
    {
        $this->enter($this->managerA, $this->brandA);
        $bell = Livewire::test(Bell::class)->assertSeeHtml('data-panel-device-notice')->assertNotDispatched('panel-fresh');
        app(PanelLeads::class)->record($this->brandA->id, ['name' => 'Yeni Yonca', 'phone' => '0536 000 22 33'], 'call');
        $bell->call('$refresh')->assertDispatched('panel-fresh', title: 'Yeni talep: Yeni Yonca, Çağrı');
        $bell->call('$refresh')->assertNotDispatched('panel-fresh');

        $this->assertStringContainsString('notificationclick', (string) file_get_contents(public_path('panel-sw.js')));
        $this->assertStringNotContainsString('MoxDOP', (string) file_get_contents(public_path('panel-sw.js')));
    }

    public function test_a_subscribed_device_is_woken_and_reads_only_its_own_users_lines(): void
    {
        Queue::fake();
        $this->asPanel($this->managerA)->get($this->url('/bildirim/anahtar'))->assertOk()->assertJsonStructure(['key']);
        app(PanelLeads::class)->record($this->brandA->id, ['name' => 'Sessiz Sümbül', 'phone' => '0536 000 44 55'], 'call');
        Queue::assertNothingPushed();

        $this->postJson($this->url('/bildirim/abone'), ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])->assertOk();
        $this->assertSame($this->managerA->id, PanelPushSubscription::query()->sole()->panel_user_id);
        app(PanelLeads::class)->record($this->brandA->id, ['name' => 'Yeni Yonca', 'phone' => '0536 000 22 33'], 'call');
        Queue::assertPushed(SendPanelPush::class, fn (SendPanelPush $job): bool => $job->panelUserId === $this->managerA->id);

        $items = $this->getJson($this->url('/bildirim/son'))->assertOk()->json('items');
        $this->assertSame(['Yeni talep: Sessiz Sümbül, Çağrı', 'Yeni talep: Yeni Yonca, Çağrı'], array_slice(array_column($items, 'title'), -2));
        $this->assertSame([], $this->getJson($this->url('/bildirim/son?after='.end($items)['id']))->json('items'));

        $this->asPanel($this->managerB)->getJson($this->url('/bildirim/son'))->assertOk()->assertJsonMissing(['title' => 'Yeni talep: Yeni Yonca, Çağrı']);
        $this->postJson($this->url('/bildirim/abone-sil'), ['endpoint' => 'https://push.example.test/abc'])->assertOk();
        $this->assertSame(1, PanelPushSubscription::query()->count(), 'another user cannot remove the device');
    }

    public function test_tomorrows_appointment_gets_a_ready_whatsapp_reminder_the_clinic_sends(): void
    {
        $at = now('Europe/Istanbul')->addDay()->setTime(14, 30);
        $this->personA->forceFill(['stage' => PanelStages::APPOINTMENT, 'appointment_at' => $at->copy()->utc()])->save();
        $far = $this->person($this->brandA->id, 'Uzak Ufuk', PanelStages::APPOINTMENT, now()->addDays(5));
        $far->forceFill(['phone' => '0535 000 11 22'])->save();
        $this->enter($this->managerA, $this->brandA);

        $page = Livewire::test(HomePage::class)->assertSee('Hatırlat')->assertSee('wa.me/905321112233', false)
            ->assertSee(rawurlencode('Merhaba Ayşe, yarın saat 14:30 randevunuzu hatırlatmak isteriz.'), false)
            ->assertDontSee('wa.me/905350001122', false);
        $page->call('contacted', $this->personA->id, 'remind')->assertSee('Hatırlatıldı');
        Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])->assertSee('Randevusu hatırlatıldı');

        $viewer = $this->member($this->brandA, 'gormez2@example.test', role: 'İzleyici');
        $this->enter($viewer, $this->brandA);
        Livewire::test(HomePage::class)->assertDontSeeHtml('data-panel-nudge');
    }

    public function test_one_tap_after_a_call_writes_the_note_the_reminder_and_the_stage(): void
    {
        $this->enter($this->managerA, $this->brandA);
        $page = Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])->assertSee('Ulaşılamadı, yarın ara');

        $page->call('outcome', 'unreachable')->assertSee('Arandı, ulaşılamadı.');
        $this->assertSame(PanelStages::NEW, $this->personA->fresh()->stage);
        $reminder = PanelReminder::query()->where('person_id', $this->personA->id)->sole();
        $this->assertSame(now('Europe/Istanbul')->addDay()->format('Y-m-d').' 10:00', $reminder->due_at->timezone('Europe/Istanbul')->format('Y-m-d H:i'));
        $this->assertSame($this->managerA->id, $reminder->panel_user_id);

        $page->call('outcome', 'informed');
        $this->assertSame(PanelStages::REACHED, $this->personA->fresh()->stage);
        $this->assertSame(1, PanelReminder::query()->where('person_id', $this->personA->id)->count());
        $page->call('outcome', 'sold')->assertStatus(422);

        $viewer = $this->member($this->brandA, 'gormez3@example.test', role: 'İzleyici');
        $this->enter($viewer, $this->brandA);
        Livewire::test(PersonPage::class, ['person' => (string) $this->personA->id])->assertDontSeeHtml('data-panel-outcomes');
    }

    public function test_a_user_keeps_a_kind_of_line_away_from_the_phone_but_under_the_bell(): void
    {
        Queue::fake();
        PanelPushSubscription::query()->create(['panel_user_id' => $this->managerA->id, 'endpoint_hash' => str_repeat('a', 64), 'endpoint' => 'https://push.example.test/a']);
        $this->enter($this->managerA, $this->brandA);

        $bell = Livewire::test(Bell::class)->assertSee('Hangileri haber versin?')->call('togglePush', 'lead');
        $this->assertSame(['lead'], $this->managerA->fresh()->push_muted);
        app(PanelLeads::class)->record($this->brandA->id, ['name' => 'Sessiz Sümbül', 'phone' => '0536 000 44 55'], 'call');
        Queue::assertNothingPushed();
        $bell->call('$refresh')->assertSee('Yeni talep: Sessiz Sümbül')->assertNotDispatched('panel-fresh');
        app(PanelNotifier::class)->user($this->brandA->id, $this->managerA->id, 'assigned', 'Size atandı: Deneme', null);
        Queue::assertPushed(SendPanelPush::class, 1);

        $bell->call('togglePush', 'lead')->call('togglePush', 'nothing')->assertStatus(422);
        $this->assertNull($this->managerA->fresh()->push_muted);
    }

    public function test_the_team_page_shows_what_each_user_carries(): void
    {
        $sales = $this->member($this->brandA, 'yuk@example.test', role: 'Satış');
        $this->personA->forceFill(['assigned_user_id' => $sales->id])->save();
        $this->person($this->brandA->id, 'Sahipsiz Sardunya', PanelStages::NEW, null);
        PanelReminder::withoutGlobalScopes()->forceCreate(['brand_id' => $this->brandA->id, 'person_id' => $this->personA->id, 'panel_user_id' => $sales->id, 'created_by' => $sales->id, 'title' => 'Ara', 'due_at' => now()->subDay()]);
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(UsersPage::class)->assertSee('1 açık aday')->assertSee('1 hatırlatma gecikti')->assertSee('Açık iş yok')
            ->assertSee('1 açık adayın ilgileneni yok');
    }

    public function test_performance_says_how_the_period_compares_with_the_one_before(): void
    {
        foreach (['Eski Erguvan', 'Eski Erik'] as $name) {
            $old = $this->person($this->brandA->id, $name, PanelStages::NEW, null);
            DB::table('panel_people')->where('id', $old->id)->update(['created_at' => now()->subDays(10)]);
        }
        $this->enter($this->managerA, $this->brandA);

        Livewire::test(PerformancePage::class)->set('period', '7')->assertSee('Önceki dönem 2, %50 azaldı');
    }

    public function test_the_source_table_counts_who_did_not_come(): void
    {
        $this->enter($this->managerA, $this->brandA);
        app(PanelLeads::class)->noShow($this->personA, $this->managerA->id);

        $sales = app(PanelPerformance::class)->sales(PanelPerson::query(), now()->subDays(30), now()->addDay());
        $this->assertSame(1, collect($sales['sources'])->sum('no_shows'));
        Livewire::test(PerformancePage::class)->assertSee('Gelmedi');
    }
}
