<?php

namespace App\Livewire\Panel;

use App\Models\Brand;
use App\Panel\Models\PanelChannel;
use App\Panel\Models\PanelConversation;
use App\Panel\Models\PanelEvent;
use App\Panel\Models\PanelMembership;
use App\Panel\Models\PanelPerson;
use App\Panel\Models\PanelReminder;
use App\Panel\Models\PanelRequest;
use App\Panel\Services\PanelLeads;
use App\Panel\Services\PanelPresets;
use App\Panel\Services\PanelReviewLink;
use App\Panel\Services\PanelWatch;
use App\Panel\Support\PanelPage;
use App\Panel\Support\PanelStages;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Ana sayfa: where the brand stands, who waits for a call, and today's reminders on one screen. */
#[Layout('panel.layouts.app')]
#[Title('Ana sayfa')]
final class HomePage extends Component
{
    use PanelPage;

    private const int PENDING_DAYS = 30;

    protected function permission(): string
    {
        return 'menu.home';
    }

    public function done(int $reminderId): void
    {
        abort_unless($this->may('reminders.write'), 403);
        $reminder = $this->reminders()->whereKey($reminderId)->firstOrFail();
        $reminder->forceFill(['done_at' => now()])->save();
        $this->notify('Hatırlatma kapandı.');
    }

    public function came(int $personId, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.stage'), 403);
        $leads->setStage($this->pending($leads)->whereKey($personId)->firstOrFail(), PanelStages::CAME, null, $this->panelUser()->id);
        $this->notify('Aşama: Geldi');
    }

    public function missed(int $personId, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.stage'), 403);
        $leads->noShow($this->pending($leads)->whereKey($personId)->firstOrFail(), $this->panelUser()->id);
        $this->notify('Gelmedi olarak işlendi. Aday yeniden aranacaklar arasında.');
    }

    /** A tap on "Ara" in the waiting list: the same history line the person page writes. */
    public function contacted(int $personId, string $via, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.phone'), 403);
        abort_unless(in_array($via, ['call', 'whatsapp', 'remind'], true), 422);
        $leads->contacted($leads->visible()->whereKey($personId)->firstOrFail(), $via, (int) $this->panelUser()->id);
    }

    /**
     * Ready WhatsApp reminders for the appointments of today and tomorrow; the clinic sends them, the panel sends nothing.
     *
     * @param  Collection<int, PanelPerson>  $appointments
     * @return array<int, array{url: string, sent: bool}>
     */
    private function appointmentReminders(Collection $appointments): array
    {
        if (! $this->may('leads.phone')) {
            return [];
        }
        $tz = 'Europe/Istanbul';
        $soon = $appointments->filter(fn (PanelPerson $person): bool => $person->appointment_at->timezone($tz)->lte(now($tz)->addDay()->endOfDay()));
        if ($soon->isEmpty()) {
            return [];
        }
        $brand = (string) Brand::query()->whereKey((int) $this->panel()->brandId())->value('name');
        $sent = PanelEvent::query()->whereIn('person_id', $soon->pluck('id'))->where('type', PanelEvent::CONTACT)->where('meta->via', 'remind')
            ->where('occurred_at', '>=', now()->subDays(2))->pluck('person_id')->all();
        $rows = [];
        foreach ($soon as $person) {
            $digits = (string) preg_replace('/\D+/', '', (string) $person->phone);
            $wa = strlen($digits) === 11 && str_starts_with($digits, '0') ? '9'.$digits : (strlen($digits) === 10 ? '90'.$digits : $digits);
            if ($wa === '') {
                continue;
            }
            $at = $person->appointment_at->timezone($tz);
            $text = PanelPresets::fill('Merhaba {ad}, ', (string) $person->name).($at->isSameDay(now($tz)) ? 'bugün' : 'yarın').' saat '.$at->format('H:i')
                .' randevunuzu hatırlatmak isteriz. Gelemeyecekseniz lütfen bize haber verin.'.($brand !== '' ? "\n\n".$brand : '');
            $rows[(int) $person->id] = ['url' => 'https://wa.me/'.$wa.'?text='.rawurlencode($text), 'sent' => in_array($person->id, $sent, false)];
        }

        return $rows;
    }

    /** People whose appointment time passed and nobody said what happened. */
    private function pending(PanelLeads $leads): Builder
    {
        return $leads->visible()->whereIn('stage', [PanelStages::NEW, PanelStages::REACHED, PanelStages::APPOINTMENT])
            ->where('appointment_at', '<', now())->where('appointment_at', '>=', now()->subDays(self::PENDING_DAYS));
    }

    private function reminders()
    {
        $people = app(PanelLeads::class)->visible()->select('id');
        $query = PanelReminder::query()->whereNull('done_at')->whereIn('person_id', $people);
        if (! $this->panel()->isManager()) {
            $query->where(fn ($q) => $q->whereNull('panel_user_id')->orWhere('panel_user_id', $this->panelUser()->id));
        }

        return $query;
    }

    /**
     * Messages and requests nobody handled yet, per channel this user may open.
     *
     * @return array<string, int>
     */
    private function unhandled(): array
    {
        if (! $this->may('menu.inbox')) {
            return [];
        }
        $mine = $this->may('leads.all') ? null : fn (Builder $person) => $person->where('assigned_user_id', $this->panelUser()->id);
        $counts = [];
        foreach (InboxPage::CHANNELS as $channel => [, $permission, $kind]) {
            if (! $this->may($permission)) {
                continue;
            }
            $query = $kind === 'chats' ? PanelConversation::query()->where('channel', $channel) : PanelRequest::query()->where('source', $channel);
            $count = $query->whereNull('handled_at')->when($mine, fn (Builder $q) => $q->whereHas('person', $mine))->count();
            if ($count > 0) {
                $counts[$channel] = $count;
            }
        }

        return $counts;
    }

    /**
     * Everything that waits for this user today, one line each, biggest worry first.
     *
     * @return list<array{count: int, label: string, url: string}>
     */
    private function today(PanelLeads $leads, int $dueReminders, int $pending, int $new): array
    {
        $tz = 'Europe/Istanbul';
        $unhandled = $this->unhandled();
        $canLeads = $this->may('menu.leads');
        $rows = [
            ['count' => array_sum($unhandled), 'label' => 'cevap bekleyen mesaj ve talep', 'url' => $unhandled === [] ? '' : route('panel.inbox', ['kanal' => array_key_first($unhandled)])],
            ['count' => $new, 'label' => 'yeni aday aranmayı bekliyor', 'url' => $canLeads ? route('panel.leads', ['asama' => PanelStages::NEW]) : '#aranacaklar'],
            ['count' => $pending, 'label' => 'randevunun sonucu işlenmedi', 'url' => '#randevusu-gecenler'],
            ['count' => $dueReminders, 'label' => 'hatırlatmanın günü geldi', 'url' => '#hatirlatmalar'],
            ['count' => $leads->visible()->whereIn('stage', PanelStages::open())->whereBetween('appointment_at', [now(), now($tz)->endOfDay()->utc()])->count(), 'label' => 'randevu bugün', 'url' => '#randevular'],
        ];

        return array_values(array_filter($rows, fn (array $row): bool => $row['count'] > 0));
    }

    /**
     * The first steps of a new brand, shown to its manager until all are done: each one is read from the records.
     *
     * @return list<array{done: bool, title: string, hint: string, url: string, action: string}>
     */
    private function firstSteps(): array
    {
        if (! $this->panel()->isManager()) {
            return [];
        }
        $brandId = (int) $this->panel()->brandId();
        $steps = array_values(array_filter([
            ! $this->may('leads.create') ? null : ['done' => PanelPerson::query()->exists(), 'title' => 'İlk adayınızı ekleyin', 'hint' => 'Telefonla arayan birini yazın ya da elinizdeki listeyi Excel\'den yükleyin.', 'url' => route('panel.leads'), 'action' => 'Adaylara git'],
            ! $this->may('menu.users') ? null : ['done' => PanelMembership::query()->where('brand_id', $brandId)->where('is_active', true)->count() > 1, 'title' => 'Ekibinizi ekleyin', 'hint' => 'Sekreteriniz ya da satış sorumlunuz kendi şifresiyle girsin; kim neyi görecek siz belirlersiniz.', 'url' => route('panel.users'), 'action' => 'Ekibe git'],
            ! $this->may('menu.inbox') ? null : ['done' => PanelChannel::query()->where('status', PanelChannel::CONNECTED)->exists(), 'title' => 'WhatsApp ya da Instagram\'ı bağlayın', 'hint' => 'Gelen mesajlar ve formlar kendiliğinden aday olarak düşer, hiçbiri gözden kaçmaz.', 'url' => route('panel.inbox'), 'action' => 'Gelen kutusuna git'],
        ]));

        return collect($steps)->every(fn (array $step): bool => $step['done']) ? [] : $steps;
    }

    public function render(PanelLeads $leads): View
    {
        $monthStart = now('Europe/Istanbul')->startOfMonth()->utc();
        $todayEnd = now('Europe/Istanbul')->endOfDay()->utc();

        $reminders = $this->reminders()->with(['person:id,name', 'user:id,name'])->where('due_at', '<=', $todayEnd)->orderBy('due_at')->limit(30)->get();
        $pending = $this->pending($leads)->orderByDesc('appointment_at')->limit(12)->get();
        $new = $leads->visible()->where('stage', PanelStages::NEW)->count();
        $appointments = $leads->visible()->whereNotNull('appointment_at')->where('appointment_at', '>=', now())->whereIn('stage', PanelStages::open())->orderBy('appointment_at')->limit(12)->get();

        return view('livewire.panel.home', [
            'firstSteps' => $this->firstSteps(),
            'today' => $this->today($leads, $reminders->count(), $pending->count(), $new),
            'numbers' => [
                ['Bu ay gelen aday', $leads->visible()->where('created_at', '>=', $monthStart)->count(), null],
                ['Aranmayı bekleyen', $new, PanelStages::NEW],
                ['Randevu verilen', $leads->visible()->where('stage', PanelStages::APPOINTMENT)->count(), PanelStages::APPOINTMENT],
                ['Bu ay müşteri olan', $leads->visible()->where('stage', PanelStages::CUSTOMER)->where('updated_at', '>=', $monthStart)->count(), PanelStages::CUSTOMER],
            ],
            'reminders' => $reminders,
            'stale' => PanelWatch::stale($leads->visible())->count(),
            'winback' => PanelWatch::winback($leads->visible())->count(),
            'unasked' => $this->may('leads.phone') && app(PanelReviewLink::class)->for((int) $this->panel()->brandId()) !== null ? PanelWatch::unasked($leads->visible())->count() : 0,
            'later' => $this->reminders()->where('due_at', '>', $todayEnd)->count(),
            'waiting' => $leads->visible()->where('stage', PanelStages::NEW)->orderByDesc('created_at')->limit(8)->get(),
            'appointments' => $appointments,
            'nudges' => $this->appointmentReminders($appointments),
            'pending' => $pending,
            'canStage' => $this->may('leads.stage'),
            'showPhone' => $this->may('leads.phone'),
            'canClose' => $this->may('reminders.write'),
            'canOpenLeads' => $this->may('menu.leads'),
        ]);
    }
}
