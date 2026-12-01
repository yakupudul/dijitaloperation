<?php

namespace App\Livewire\Operator\Pocket;

use App\Models\AgreementPayment;
use App\Models\BrandFinding;
use App\Models\SalesLead;
use App\Services\Brand\Findings;
use App\Services\Finance\FinanceBoard;
use App\Services\Finance\FinanceReminders;
use App\Services\Sales\Agreements;
use App\Services\Sales\SalesLeads;
use App\Services\Work\DailySend;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cep: the phone's own screen. Three things the operator does standing up, each a list of large cards with one main
 * button: answer the people who wait, approve what is ready, collect what is late. The desktop screens stay as they
 * are; every card links to its full screen.
 */
#[Layout('operator.layouts.app')]
#[Title('Cep')]
final class PocketPage extends Component
{
    #[Url(as: 'sekme')]
    public string $tab = 'cevapla';

    public string $message = '';

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
        if (! in_array($this->tab, ['cevapla', 'onayla', 'para'], true)) {
            $this->tab = 'cevapla';
        }
    }

    public function show(string $tab): void
    {
        $this->tab = in_array($tab, ['cevapla', 'onayla', 'para'], true) ? $tab : 'cevapla';
        $this->message = '';
    }

    /** The answer went out from his own WhatsApp. */
    public function sent(int $id, SalesLeads $leads): void
    {
        $lead = SalesLead::query()->findOrFail($id);
        if (($spot = SalesLeads::unfilledSpot($lead->draft)) !== null) {
            $this->message = $lead->title().': metinde doldurulmamış bir yer var ('.$spot.'). Kartı açıp doldur.';

            return;
        }
        $leads->markSent($lead, filled($lead->draft) ? (string) $lead->draft : null, auth()->user());
        $this->message = $lead->title().': gönderildi olarak işlendi.';
    }

    /** Not now: the same person comes back tomorrow morning (the next working day). */
    public function later(int $id, SalesLeads $leads): void
    {
        $lead = SalesLead::query()->findOrFail($id);
        $day = CarbonImmutable::now('Europe/Istanbul')->addDay();
        while ($day->isWeekend()) {
            $day = $day->addDay();
        }
        $leads->setNextStep($lead, filled($lead->next_step) ? (string) $lead->next_step : 'Cevap yaz', $day->toDateString(), auth()->user());
        Cache::put('pocket-later:'.$lead->id, true, $day->setTime(7, 0));
        $this->message = $lead->title().': '.$day->format('d.m').' gününe bırakıldı.';
    }

    /** After a call from the phone: what happened is written on the card without opening it. */
    public function called(int $id, string $outcome, SalesLeads $leads): void
    {
        $lead = SalesLead::query()->findOrFail($id);
        if ($outcome === 'reached') {
            $leads->event($lead, 'call', 'Telefon: görüşüldü.', meta: ['by' => auth()->id(), 'channel' => 'phone']);
            $lead->last_contact_at = now();
            if ($lead->isOpen()) {
                $lead->advanceTo('talking');
            }
            $lead->save();
            $this->message = $lead->title().': görüşme karta yazıldı. Ne konuştuğunu karta bir cümleyle ekleyebilirsin.';

            return;
        }
        $leads->event($lead, 'call', 'Telefon: ulaşılamadı.', meta: ['by' => auth()->id(), 'channel' => 'phone']);
        $day = CarbonImmutable::now('Europe/Istanbul')->addDay();
        while ($day->isWeekend()) {
            $day = $day->addDay();
        }
        $leads->setNextStep($lead, 'Tekrar ara', $day->toDateString(), auth()->user());
        Cache::put('pocket-later:'.$lead->id, true, $day->setTime(7, 0));
        $this->message = $lead->title().': ulaşılamadı, '.$day->format('d.m').' günü yeniden aranacak.';
    }

    public function sendDaily(DailySend $daily): void
    {
        if (Cache::has(DailySend::RUNNING_KEY)) {
            $this->message = 'Gönderim zaten sürüyor.';

            return;
        }
        $summary = $daily->summary();
        $daily->queue(auth()->user(), ['content' => $summary['content'], 'posts' => $summary['posts'], 'repair' => $summary['repair']]);
        $this->message = 'Gönderim başladı; birkaç dakika içinde biter.';
    }

    /** "Tamam" on work that waits for his approval. */
    public function accept(int $id, Findings $findings): void
    {
        $row = BrandFinding::query()->findOrFail($id);
        $findings->setStatus($row, 'done');
        $this->message = '"'.$row->title.'" tamamlandı.';
    }

    public function paid(int $id, Agreements $agreements): void
    {
        $payment = AgreementPayment::query()->with('agreement.brand')->findOrFail($id);
        $agreements->markPaid($payment);
        $this->message = $payment->agreement->payer().': ödendi olarak işlendi.';
    }

    public function nudged(int $id): void
    {
        $payment = AgreementPayment::query()->with('agreement.brand')->findOrFail($id);
        if ($payment->open() > 0) {
            $payment->forceFill(['nudges' => min(9, (int) $payment->nudges + 1), 'nudged_at' => now()])->save();
            $this->message = $payment->agreement->payer().': hatırlatma kaydedildi.';
        }
    }

    /** @return Collection<int, SalesLead> people whose last word is theirs, oldest wait first */
    private function waiting(): Collection
    {
        return SalesLead::query()->open()->relevant()->where('history_only', false)->whereNotNull('last_incoming_at')
            ->where('last_incoming_at', '>=', now()->subDays(14))
            ->where(fn ($q) => $q->whereNull('last_contact_at')->orWhereColumn('last_incoming_at', '>', 'last_contact_at'))
            ->orderBy('last_incoming_at')->limit(40)->get()
            ->reject(fn (SalesLead $lead): bool => $lead->isCustomer() || Cache::has('pocket-later:'.$lead->id))->take(15)->values();
    }

    /** @return Collection<int, AgreementPayment> */
    private function late(): Collection
    {
        $day = CarbonImmutable::now(FinanceBoard::TZ)->startOfDay()->subDays(FinanceReminders::LATE_AFTER_DAYS)->toDateString();

        return AgreementPayment::query()->with('agreement.brand:id,name')->whereNull('paid_on')->whereDate('due_on', '<=', $day)
            ->whereHas('agreement', fn ($q) => $q->where('status', 'active')->orWhere('plan', 'schedule'))->orderBy('due_on')->limit(30)->get()
            ->filter(fn (AgreementPayment $p): bool => $p->open() > 0)->values();
    }

    public function render(DailySend $daily, FinanceBoard $board): View
    {
        $waiting = $this->waiting();
        $late = $this->late();
        $approvals = BrandFinding::query()->with('brand:id,name')->where('kind', 'finding')->where('status', 'waiting')->orderBy('id')->limit(20)->get();
        $summary = $this->tab === 'onayla' ? $daily->summary() : null;
        $ready = $summary !== null ? $summary['content'] + $summary['posts'] + $summary['repair'] : null;

        return view('livewire.operator.pocket.pocket-page', [
            'waiting' => $waiting, 'late' => $late, 'approvals' => $approvals, 'summary' => $summary, 'ready' => $ready,
            'running' => Cache::has(DailySend::RUNNING_KEY),
            'money' => $late->map(fn (AgreementPayment $p): array => ['payment' => $p, 'text' => $board->reminderText($p), 'phone' => $board->phoneOf($p->agreement), 'step' => $board->reminderStep($p)]),
            'lateTotal' => (int) $late->sum(fn (AgreementPayment $p): int => $p->open()),
        ]);
    }
}
