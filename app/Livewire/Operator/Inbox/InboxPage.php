<?php

namespace App\Livewire\Operator\Inbox;

use App\Jobs\WhatsApp\GenerateWhatsAppSuggestion;
use App\Models\Brand;
use App\Models\Reminder;
use App\Models\SalesLead;
use App\Models\SocialThread;
use App\Models\WhatsAppMessage;
use App\Panel\Models\PanelTicket;
use App\Panel\Services\PanelSupport;
use App\Panel\Support\PanelContext;
use App\Services\Inbox\InboxItem;
use App\Services\Inbox\InboxQueue;
use App\Services\Marketing\AdSource;
use App\Services\Sales\Agreements;
use App\Services\Sales\CustomerSignals;
use App\Services\Sales\PersonMemory;
use App\Services\Sales\SalesLeads;
use App\Services\Sales\SalesReplyWriter;
use App\Services\Sales\SayIt;
use App\Services\Social\SocialInbox;
use App\Services\WhatsApp\Backup\WhatsAppBackupImporter;
use App\Services\WhatsApp\WhatsAppConnection;
use App\Services\WhatsApp\WhatsAppSender;
use App\Support\Inbox\RequestKind;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Gelen kutusu (Aşama 2, yakup 2026-11-07): the day's one queue. Left the lines (WhatsApp, Instagram / Facebook, forms,
 * today's steps), in the middle the chat and the ready text, right the record's card. Every line leaves with Yapıldı,
 * Sonra (a date) or İlgisiz; the old WhatsApp screen, Sosyal › Mesajlar, Satış › Bugün and Müşteri istekleri point here.
 * MoxDOP sends WhatsApp texts from the phone only; Instagram / Facebook replies go out from here inside their window.
 */
#[Layout('operator.layouts.app')]
#[Title('Gelen kutusu')]
final class InboxPage extends Component
{
    #[Url(as: 'gorunum', except: 'sohbetler')]
    public string $view = 'sohbetler';

    /** The channel on the left rail (WhatsApp, Instagram, Meta form, Web site formu, Çağrı); empty = Tümü. */
    #[Url(as: 'kanal', except: '')]
    public string $channel = '';

    /** "Sohbetler" search: a name or a number. */
    public string $search = '';

    /** The selected line's key (wa-12 | sosyal-5 | adim-9). */
    #[Url(as: 'kayit', except: '')]
    public string $item = '';

    public string $message = '';

    /** The text in hand: the record's draft, the chat's suggestion or the thread's draft, editable before copying or sending. */
    public string $reply = '';

    /** The key the text in hand belongs to (a fresh draft replaces an untouched one). */
    public string $replyFor = '';

    public bool $laterOpen = false;

    /** The record panel on the right (wide screens). */
    public bool $info = true;

    /** "Kim?" (yakup 2026-11-08): the person's memory panel, opened over the chat on narrower screens. */
    public bool $who = false;

    /** Çağrı › "Çağrı ekle": a call typed in by hand (an existing record picked by search, or a new name / number). */
    public bool $callOpen = false;

    /** @var array{lead: string, name: string, phone: string, note: string} */
    public array $call = ['lead' => '', 'name' => '', 'phone' => '', 'note' => ''];

    public string $callSearch = '';

    public string $laterDate = '';

    /**
     * Tek çalışma yeri (Satış Düzeni 2.5): what the lead card did is done here, on the record panel. The sentence box
     * ("perşembe arayacak"), the offer and the reason asked when a record is closed as Olumsuz.
     */
    public string $told = '';

    public string $offer = '';

    public string $closing = '';

    /**
     * Canlı güncelleme (yakup 2026-11-09: "sayfayı yenilemek zorunda kalmayayım"): what the screen was drawn from. The
     * 5-second pulse redraws only when it changed (a message, a draft, a record), or once a minute for the ages.
     */
    public string $stamp = '';

    public int $drawnAt = 0;

    /** Messages of a chat shown in the middle pane (the newest ones, oldest at the top like WhatsApp). */
    private const int MESSAGES = 80;

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
        $this->message = (string) session('inbox_notice', '');
        $this->checkView();
    }

    public function updatedView(): void
    {
        if (! isset(InboxQueue::VIEWS[$this->view])) {
            $this->view = 'sohbetler';
        }
        $this->laterOpen = false;
        $this->resetErrorBag();
    }

    /** Keeps the view valid on every render without touching the open "Sonra" row. */
    private function checkView(): void
    {
        if (! isset(InboxQueue::VIEWS[$this->view])) {
            $this->view = 'sohbetler';
        }
        if ($this->channel !== '' && ! isset(InboxQueue::CHANNELS[$this->channel])) {
            $this->channel = '';
        }
    }

    public function pickChannel(string $channel): void
    {
        $this->channel = isset(InboxQueue::CHANNELS[$channel]) ? $channel : '';
        $this->laterOpen = false;
        $this->resetErrorBag();
    }

    public function select(string $key): void
    {
        $this->item = InboxItem::parse($key) !== null ? $key : '';
        $this->closing = '';
        $this->told = '';
        $this->offer = '';
        $this->laterOpen = false;
        $this->resetErrorBag();
    }

    /** "Yapıldı": the answer went out (from the phone) or the step was taken; the record's next step is scheduled. */
    public function done(InboxQueue $queue, SalesLeads $leads): void
    {
        $item = $this->current($queue);
        $text = trim($this->reply) !== '' ? trim($this->reply) : null;
        if ($item->type === InboxItem::RISK && $item->brand !== null && $item->signal !== null) {
            // A customer-period signal: what "Yapıldı" means depends on the signal (report sent, contact made, reminded).
            $this->after(app(CustomerSignals::class)->handle($item->brand, $item->signal['key'], $item->signal['period'], auth()->user(), $text), $queue);

            return;
        }
        if ($item->conversation !== null) {
            $item->conversation->update(['done_at' => now(), 'snoozed_until' => null]);
        }
        if ($item->thread !== null) {
            $item->thread->forceFill(['status' => SocialThread::ANSWERED, 'draft_status' => null, 'snoozed_until' => null])->save();
        }
        $lead = $item->lead;
        if ($lead !== null && $lead->isOpen() && ! $lead->isCustomer()) {
            $leads->markSent($lead, $text, auth()->user());
        } elseif ($lead !== null) {
            // A customer: no follow-up rhythm, only the fact that we answered (their chat is the record's timeline).
            $lead->forceFill(['last_contact_at' => now()])->save();
            if ($item->thread !== null && $text !== null) {
                $leads->event($lead, 'message_out', $text, meta: ['by' => auth()->id(), 'manual' => true]);
            }
        }
        $this->after('Yapıldı.', $queue);
    }

    /** "Sonra": the line comes back on that day (the record's step moves there too; a customer's request becomes a task). */
    public function later(InboxQueue $queue, SalesLeads $leads): void
    {
        $item = $this->current($queue);
        $today = CarbonImmutable::now('Europe/Istanbul')->toDateString();
        $date = $this->laterDate !== '' ? $this->laterDate : CarbonImmutable::now('Europe/Istanbul')->addDay()->toDateString();
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || $date <= $today) {
            throw ValidationException::withMessages(['laterDate' => 'Yarından sonraki bir gün seç.']);
        }
        $at = CarbonImmutable::parse($date, 'Europe/Istanbul')->setTime(10, 0);
        if ($item->type === InboxItem::RISK && $item->brand !== null && $item->signal !== null) {
            app(CustomerSignals::class)->snooze($item->brand, $item->signal['key'], $item->signal['period'], $at, auth()->user());
            $this->laterDate = '';
            $this->laterOpen = false;
            $this->after($at->format('d.m.Y').' gününe bırakıldı; o sabah kutuya döner.', $queue);

            return;
        }
        $lead = $item->lead;
        if ($lead !== null && $lead->isOpen() && ! $lead->isCustomer()) {
            $leads->later($lead, $date, auth()->user());
        } elseif ($lead !== null && $lead->isCustomer() && $lead->isOpen()) {
            $lead->forceFill(['next_step' => $lead->next_step ?: 'Müşteriye dön', 'next_step_at' => $at->utc()])->save();
        }
        if ($item->conversation !== null) {
            $item->conversation->update(['snoozed_until' => $at->utc()]);
            if ($item->fromCustomer) {
                // As "Göreve çevir" did: on Takvim and the phone that morning.
                Reminder::query()->create([
                    'user_id' => auth()->id(), 'customer_id' => $item->conversation->customer_id, 'brand_id' => $lead?->brand_id ?? Brand::query()->where('customer_id', $item->conversation->customer_id)->orderBy('id')->value('id'),
                    'sales_lead_id' => $lead?->id, 'kind' => 'task', 'title' => 'Müşteri isteği: '.$item->title,
                    'notes' => $item->preview !== '' ? mb_substr($item->preview, 0, 140) : null, 'remind_at' => $at->utc(), 'repeat' => 'none',
                ]);
            }
        }
        if ($item->thread !== null) {
            $item->thread->forceFill(['snoozed_until' => $at->utc()])->save();
        }
        $this->laterDate = '';
        $this->laterOpen = false;
        $this->after($at->format('d.m.Y').' gününe bırakıldı; o sabah kutuya döner.', $queue);
    }

    /** "İlgisiz": a supplier, a job seeker, spam. The record is kept (and comes back by itself if they write again). */
    public function irrelevant(InboxQueue $queue, SalesLeads $leads): void
    {
        $item = $this->current($queue);
        if ($item->fromCustomer) {
            throw ValidationException::withMessages(['item' => 'Bir müşteri ilgisiz olamaz; isteği Yapıldı ya da Sonra ile kapat.']);
        }
        $lead = $item->lead;
        if ($lead === null && $item->conversation !== null) {
            $lead = $leads->fromConversation($item->conversation);
        }
        if ($lead === null && $item->thread !== null) {
            $lead = app(SocialInbox::class)->toLead($item->thread);
        }
        if ($lead !== null) {
            $leads->markIrrelevant($lead, auth()->user());
        }
        if ($item->conversation !== null) {
            $item->conversation->update(['done_at' => now(), 'snoozed_until' => null]);
        }
        if ($item->thread !== null) {
            $item->thread->forceFill(['status' => SocialThread::IGNORED, 'draft_status' => null, 'snoozed_until' => null])->save();
        }
        $this->after('İlgisiz olarak işlendi; yeniden yazarsa kutuya döner.', $queue);
    }

    /**
     * "Talebe çevir": what a customer asked for in the chat becomes a request of its brand (Talepler), so it is followed
     * and counted there. The chat stays in the box: the answer is still owed.
     */
    public function toTicket(InboxQueue $queue, PanelSupport $support): void
    {
        $item = $this->current($queue);
        $brandId = $item->lead?->brand_id ?? $item->brand?->id
            ?? ($item->conversation?->customer_id !== null ? Brand::query()->where('customer_id', $item->conversation->customer_id)->orderBy('id')->value('id') : null);
        if (! $item->fromCustomer || $brandId === null) {
            throw ValidationException::withMessages(['item' => 'Talep yalnız markası olan bir müşterinin isteğinden açılır.']);
        }
        $text = trim((string) ($item->conversation !== null
            ? WhatsAppMessage::query()->where('conversation_id', $item->conversation->id)->where('direction', 'incoming')->whereNotNull('body')->latest('sent_at')->value('body')
            : $item->preview));
        if ($text === '') {
            throw ValidationException::withMessages(['item' => 'Bu satırda müşterinin yazdığı bir mesaj yok.']);
        }
        $subject = Str::limit((string) preg_replace('/\s+/u', ' ', $text), 90, '…');
        $exists = app(PanelContext::class)->system(fn (): bool => PanelTicket::query()->where('brand_id', $brandId)->where('subject', $subject)->where('status', '!=', PanelTicket::SOLVED)->exists());
        if ($exists) {
            $this->message = 'Bu istek zaten Talepler\'de açık.';

            return;
        }
        $support->openByOperator((int) $brandId, (int) auth()->id(), $subject, RequestKind::of($text) ?? 'wish', $text, 'whatsapp');
        $this->message = 'Talep açıldı; marka sayfasında Müşteri paneli › Talepler\'de duruyor.';
    }

    /** The record of the open line (opened from the chat when it has none yet). */
    private function record(InboxQueue $queue, SalesLeads $leads): SalesLead
    {
        $item = $this->current($queue);
        $lead = $item->lead ?? ($item->conversation !== null ? $leads->fromConversation($item->conversation) : null)
            ?? ($item->thread !== null ? app(SocialInbox::class)->toLead($item->thread) : null);

        return $lead ?? throw ValidationException::withMessages(['item' => 'Bu satırın kaydı yok.']);
    }

    /** Kayıt › Durum: one of the six statuses, from the chat. Olumsuz asks the reason first. */
    public function setLeadStatus(string $status, InboxQueue $queue, SalesLeads $leads): void
    {
        $lead = $this->record($queue, $leads);
        if ($status === 'olumsuz') {
            $this->closing = 'silent';

            return;
        }
        $this->closing = '';
        try {
            $leads->setStatus($lead, $status, auth()->user());
        } catch (ValidationException $exception) {
            $this->message = (string) collect($exception->errors())->flatten()->first();

            return;
        }
        $this->message = $lead->fresh()->title().': '.$lead->fresh()->statusLabel().'.';
    }

    public function closeLead(InboxQueue $queue, SalesLeads $leads): void
    {
        $lead = $this->record($queue, $leads);
        if (! isset(SalesLead::LOST_REASONS[$this->closing])) {
            return;
        }
        $leads->setStatus($lead, 'olumsuz', auth()->user(), $this->closing);
        $this->closing = '';
        $this->message = $lead->title().': olumsuz olarak kapandı.';
    }

    public function saveLeadOffer(InboxQueue $queue, SalesLeads $leads): void
    {
        $lead = $this->record($queue, $leads);
        $digits = preg_replace('/\D+/', '', $this->offer) ?? '';
        $leads->setOffer($lead, $digits !== '' ? (int) $digits : null, $lead->offer_service, auth()->user());
        $this->offer = '';
        $this->message = $lead->title().': teklif '.($digits !== '' ? number_format((int) $digits, 0, ',', '.').' ₺/ay olarak yazıldı.' : 'silindi.');
    }

    /** Kayıt › "Yaz ya da söyle": the sentence is this person's note; a day in it sets the next step. */
    public function tellLead(InboxQueue $queue, SalesLeads $leads): void
    {
        $text = trim($this->told);
        if (mb_strlen($text) < 3) {
            return;
        }
        $this->message = app(SayIt::class)->apply($this->record($queue, $leads), $text, $leads, auth()->user());
        $this->told = '';
    }

    /**
     * "Gönder": WhatsApp through the Cloud API from the live number (the operator's click is the approval; 24-hour
     * window only), Instagram / Facebook as a DM inside their window.
     */
    public function send(InboxQueue $queue): void
    {
        $item = $this->current($queue);
        $text = trim($this->reply);
        if ($text === '') {
            throw ValidationException::withMessages(['reply' => 'Gönderilecek metni yaz.']);
        }
        if ($item->conversation !== null) {
            app(WhatsAppSender::class)->sendText($item->conversation, $text);
            $lead = $item->lead;
            if ($lead !== null && $lead->isOpen() && ! $lead->isCustomer()) {
                app(SalesLeads::class)->markSent($lead, $text, auth()->user());
            } elseif ($lead !== null) {
                $lead->forceFill(['last_contact_at' => now()])->save();
            }
            $this->reply = '';
            $this->replyFor = $item->key;
            $this->message = 'Gönderildi.';
            $this->resetErrorBag();

            return;
        }
        if ($item->thread === null) {
            throw ValidationException::withMessages(['reply' => 'Bu satırın gönderilecek bir sohbeti yok; metni kopyala.']);
        }
        try {
            app(SocialInbox::class)->send($item->thread, $text);
        } catch (Throwable $e) {
            $item->thread->forceFill(['send_error' => mb_substr($e->getMessage(), 0, 480)])->save();
            throw ValidationException::withMessages(['reply' => 'Gönderilemedi: '.$e->getMessage()]);
        }
        if ($item->lead !== null && $item->lead->isOpen() && ! $item->lead->isCustomer()) {
            app(SalesLeads::class)->markSent($item->lead, null, auth()->user());
        }
        $this->after('Cevap gönderildi.', $queue);
    }

    /** "Hazır sosyal cevapları gönder": every ready Instagram / Facebook draft that may still be sent. */
    public function sendReady(): void
    {
        $result = app(SocialInbox::class)->sendAllReady();
        $this->message = $result['sent'].' cevap gönderildi'.($result['failed'] > 0 ? ', '.$result['failed'].' gönderilemedi (satırda sebebi yazıyor).' : '.');
    }

    /** "Claude yazsın": the text for this line is written in the background. */
    public function write(InboxQueue $queue, WhatsAppConnection $connection): void
    {
        $item = $this->current($queue);
        $this->reply = '';
        $this->replyFor = '';
        if ($item->thread !== null) {
            $item->thread->forceFill(['draft' => null])->save();
            SocialInbox::queueDraft($item->thread);
            $this->message = 'Claude cevabı yazıyor.';

            return;
        }
        $lead = $item->lead;
        if ($lead !== null && ! $lead->isCustomer()) {
            if ($lead->kind === null && $lead->suggestedKind() === null) {
                throw ValidationException::withMessages(['item' => 'Önce kayıt türünü seç (kartta); tür bilinmeden metin yazılmaz.']);
            }
            SalesReplyWriter::queue($lead);
            $this->message = 'Claude metni yazıyor; birkaç saniyede burada.';

            return;
        }
        if ($item->conversation !== null) {
            if (! $connection->integration()?->isActive()) {
                throw ValidationException::withMessages(['item' => 'Öneri için WhatsApp bağlantısı etkin olmalı.']);
            }
            $item->conversation->update(['suggestion_status' => 'requested', 'error_code' => null]);
            try {
                GenerateWhatsAppSuggestion::dispatch($item->conversation->id);
            } catch (Throwable $exception) {
                report($exception);
            }
            $this->message = 'Cevap önerisi hazırlanıyor.';

            return;
        }
        throw ValidationException::withMessages(['item' => 'Bu satır için yazılacak metin yok.']);
    }

    /** Çağrı ekle: the call lands on the person's record (found or opened) as a "Arama" row with the note. */
    public function addCall(SalesLeads $leads): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
        $data = $this->validate([
            'call.lead' => ['nullable', 'integer'],
            'call.name' => ['nullable', 'string', 'max:255'],
            'call.phone' => ['nullable', 'string', 'max:40'],
            'call.note' => ['required', 'string', 'max:4000'],
        ], [], ['call.note' => 'not', 'call.name' => 'ad', 'call.phone' => 'telefon'])['call'];
        $user = auth()->user();
        $lead = filled($data['lead'] ?? null) ? SalesLead::query()->find((int) $data['lead']) : null;
        if ($lead === null) {
            if (blank($data['name'] ?? null) && blank($data['phone'] ?? null)) {
                throw ValidationException::withMessages(['call.name' => 'Listeden bir kişi seç ya da ad / telefon yaz.']);
            }
            $lead = $leads->quickAdd(['name' => (string) ($data['name'] ?? ''), 'phone' => (string) ($data['phone'] ?? ''), 'source' => 'phone'], $user);
        }
        $leads->event($lead, 'call', trim((string) $data['note']), meta: ['by' => $user?->id]);
        $lead->forceFill(['last_contact_at' => now()])->save();
        $this->call = ['lead' => '', 'name' => '', 'phone' => '', 'note' => ''];
        $this->callSearch = '';
        $this->callOpen = false;
        $this->resetErrorBag();
        $this->message = 'Çağrı kaydedildi: '.$lead->title().'.';
        $this->item = 'adim-'.$lead->id;
    }

    /** Çağrı ekle: pick the person from the records found by the search. */
    public function pickCallLead(int $id): void
    {
        $this->call['lead'] = (string) $id;
    }

    /** A chat with no record yet: open one (a prospect's card, or the customer's record). */
    public function openRecord(InboxQueue $queue, SalesLeads $leads): void
    {
        $item = $this->current($queue);
        $lead = $item->lead;
        if ($lead === null && $item->conversation !== null) {
            $lead = $item->customer !== null ? $leads->forCustomer($item->customer) : $leads->fromConversation($item->conversation);
        }
        if ($lead === null && $item->thread !== null) {
            $lead = app(SocialInbox::class)->toLead($item->thread);
        }
        if ($lead === null) {
            throw ValidationException::withMessages(['item' => 'Bu görüşme için kayıt açılamadı (kendi numaramız ya da grup).']);
        }
        $this->message = 'Kayıt açıldı: '.$lead->title().'.';
    }

    public function pulse(): void
    {
        if ($this->stamp === self::stamp() && time() - $this->drawnAt < 60) {
            $this->skipRender();
        }
    }

    /** The newest change of every table the inbox reads: cheap aggregates, no list is built. */
    public static function stamp(): string
    {
        return implode('|', [
            DB::table('whatsapp_messages')->max('id'), DB::table('whatsapp_conversations')->max('updated_at'),
            DB::table('social_messages')->max('id'), DB::table('social_threads')->max('updated_at'),
            DB::table('sales_leads')->max('updated_at'), DB::table('sales_lead_events')->max('id'),
        ]);
    }

    public function render(InboxQueue $queue, Agreements $agreements): View
    {
        $this->stamp = self::stamp();
        $this->drawnAt = time();
        $this->checkView();
        $items = $queue->items();
        $channelCounts = $queue->channelCounts($items);
        $inChannel = $this->channel === '' ? $items : $items->filter(fn (InboxItem $i): bool => $i->inChannel($this->channel))->values();
        $counts = $queue->counts($inChannel);
        $listed = $this->view === 'sohbetler' && in_array($this->channel, InboxQueue::LIST_CHANNELS, true);
        $rows = match (true) {
            $listed => $this->receivedRows($queue, $items),
            $this->view === 'sohbetler' => $this->chatRows($queue, $items),
            default => $queue->view($this->view, $inChannel),
        };
        $counts['sohbetler'] = $this->channel === '' ? $queue->chatCount() + $queue->socialChatCount() : $rows->count();
        $selected = null;
        if ($this->item !== '') {
            $selected = $rows->firstWhere('key', $this->item) ?? $items->firstWhere('key', $this->item) ?? $queue->find($this->item);
            if ($selected === null) {
                $this->item = '';
            }
        }
        $detail = $selected !== null ? $this->detail($selected, $agreements) : null;
        if ($selected !== null && $detail !== null && $this->replyFor !== $selected->key) {
            // A new line, or the text was just written: the text in hand follows the record.
            $this->reply = (string) ($detail['draft']['text'] ?? '');
            $this->replyFor = $selected->key;
        } elseif ($selected !== null && $detail !== null && trim($this->reply) === '' && ($detail['draft']['text'] ?? '') !== '') {
            $this->reply = (string) $detail['draft']['text'];
        }
        $owed = $items->filter(fn (InboxItem $i): bool => $i->owed);
        // Hangi reklamdan geldi (yakup 2026-11-15): a Click-to-WhatsApp chat names its ad in the list and above the chat.
        $ads = [];
        $withAd = $rows->concat(array_filter([$selected]))->map(fn (InboxItem $i) => $i->conversation)->filter(fn ($c): bool => is_array($c?->referral) && $c->referral !== []);
        if ($withAd->isNotEmpty()) {
            $source = app(AdSource::class);
            $source->names($withAd->map(fn ($c): string => (string) ($c->referral['source_id'] ?? ''))->all());
            foreach ($withAd as $conversation) {
                $ads[$conversation->id] = $source->of($conversation->referral);
            }
        }
        $oldest = $owed->map(fn (InboxItem $i) => $i->at)->filter()->sort()->first();

        return view('livewire.operator.inbox.inbox-page', [
            'rows' => $rows,
            'counts' => $counts,
            'channelCounts' => $channelCounts,
            'selected' => $selected,
            'detail' => $detail,
            'ads' => $ads,
            'strip' => [
                'owed' => $owed->count(),
                'late' => $items->filter(fn (InboxItem $i): bool => $i->late)->count(),
                'today' => $items->filter(fn (InboxItem $i): bool => $i->due && ! $i->late)->count(),
                'oldest' => $oldest !== null ? $this->age($oldest) : null,
            ],
            'person' => $selected !== null ? app(PersonMemory::class)->of($selected->lead, $selected->conversation, $selected->thread, $selected->customer) : null,
            'listed' => $listed,
            'callMatches' => $this->callOpen ? $this->callMatches() : collect(),
            'readyCount' => SocialThread::query()->onEnabledAccount()->where('status', SocialThread::OPEN)->where('draft_status', 'ready')->whereNotNull('draft')->count(),
            'drafting' => $detail !== null && ($detail['draft']['busy'] ?? false),
            'today' => CarbonImmutable::now('Europe/Istanbul')->toDateString(),
            'tomorrow' => CarbonImmutable::now('Europe/Istanbul')->addDay()->toDateString(),
        ]);
    }

    /**
     * Sohbetler: every WhatsApp chat plus the open Instagram / Facebook threads, the newest first (one screen).
     *
     * @param  Collection<int, InboxItem>  $items
     * @return Collection<int, InboxItem>
     */
    private function chatRows(InboxQueue $queue, Collection $items): Collection
    {
        $search = mb_strtolower(trim($this->search));
        // Every direct-message conversation (answered ones too), plus the comments that wait for a word.
        $social = $queue->socialChats($this->search);
        $listed = $social->pluck('key')->flip();
        $social = $social->concat($items->filter(fn (InboxItem $i): bool => $i->type === InboxItem::SOCIAL && ! isset($listed[$i->key])
            && ($search === '' || str_contains(mb_strtolower($i->title), $search))));

        $rows = $queue->chats($this->search)->concat($social);
        if ($this->channel !== '') {
            // One channel: its chats plus the records waiting in it (a form, a referral) that have no chat yet.
            $keys = $rows->pluck('key')->flip();
            // A record whose chat is already listed is that chat, not a second line.
            $chatIds = $rows->map(fn (InboxItem $i): ?int => $i->conversation?->id)->filter()->flip();
            $rows = $rows->concat($items->filter(fn (InboxItem $i): bool => ! isset($keys[$i->key])
                && ! ($i->type === InboxItem::STEP && $i->lead?->conversation_id !== null && isset($chatIds[$i->lead->conversation_id]))
                && ($search === '' || str_contains(mb_strtolower($i->title), $search))))
                ->filter(fn (InboxItem $i): bool => $i->inChannel($this->channel));
        }

        return $rows->sortByDesc(fn (InboxItem $i): string => ($i->at?->format('Y-m-d H:i:s') ?? '0000').'|'.$i->key)->values();
    }

    /**
     * Meta form / Web site formu / Çağrı: everything that came in on the channel, the newest first; a line also waiting
     * in the day's queue keeps its "cevap bekliyor" / adım mark.
     *
     * @param  Collection<int, InboxItem>  $items
     * @return Collection<int, InboxItem>
     */
    private function receivedRows(InboxQueue $queue, Collection $items): Collection
    {
        $waiting = $items->keyBy('key');

        return $queue->received($this->channel, $this->search)
            ->map(fn (InboxItem $i): InboxItem => $waiting->get($i->key) ?? $i)->values();
    }

    /** @return Collection<int, SalesLead> */
    private function callMatches(): Collection
    {
        $term = trim($this->callSearch);
        if (mb_strlen($term) < 2) {
            return collect();
        }
        $like = '%'.mb_substr($term, 0, 80).'%';

        return SalesLead::query()->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('company', 'like', $like)->orWhere('phone', 'like', $like))
            ->orderByDesc('updated_at')->limit(6)->get();
    }

    /**
     * What the middle and right panes show for a line: the chat (or the record's timeline), the text in hand, the
     * WhatsApp link, the reply window, the record and (for a customer) the brand's agreement.
     *
     * @return array<string, mixed>
     */
    private function detail(InboxItem $item, Agreements $agreements): array
    {
        $lead = $item->lead;
        $messages = collect();
        $window = null;
        $waNumber = null;
        if ($item->conversation !== null) {
            $messages = WhatsAppMessage::query()->where('conversation_id', $item->conversation->id)->orderByDesc('sent_at')->orderByDesc('id')->limit(self::MESSAGES)->get()
                ->map(fn (WhatsAppMessage $m): array => ['in' => $m->direction === 'incoming', 'body' => (string) $m->body, 'at' => CarbonImmutable::instance($m->sent_at), 'type' => $m->message_type])
                ->reverse()->values();
            $live = $item->conversation->phone_number_id !== WhatsAppBackupImporter::LINE;
            $lastIn = $item->conversation->last_incoming_at;
            if ($live && $lastIn !== null) {
                $open = $lastIn->greaterThan(now()->subHours(24));
                $window = ['open' => $open, 'hours' => $open ? max(1, (int) ceil(now()->diffInHours($lastIn->copy()->addHours(24), false))) : 0];
            }
            $waNumber = ctype_digit((string) $item->conversation->contact_id) ? (string) $item->conversation->contact_id : $lead?->waNumber();
        } elseif ($item->thread !== null) {
            $messages = $item->thread->messages()->orderByDesc('sent_at')->limit(self::MESSAGES)->get()
                ->map(fn ($m): array => ['in' => $m->direction === 'in', 'body' => (string) $m->body, 'at' => CarbonImmutable::instance($m->sent_at), 'type' => 'text', 'who' => $m->author_name])
                ->reverse()->values();
            $waNumber = $lead?->waNumber();
        } elseif ($lead !== null) {
            $messages = app(SalesLeads::class)->timeline($lead, 8)
                ->map(fn (array $row): array => ['in' => $row['kind'] === 'message_in', 'body' => $row['body'], 'at' => $row['at'], 'type' => $row['kind'], 'kind' => $row['kind']])
                ->reverse()->values();
            $waNumber = $lead->waNumber();
        }
        $draft = $this->draft($item);
        $brand = null;
        $terms = null;
        if ($item->fromCustomer) {
            $brand = $item->brand ?? $lead?->brand ?? ($item->customer !== null ? Brand::query()->where('customer_id', $item->customer->id)->orderBy('id')->first() : null);
            $terms = $brand !== null ? $agreements->summary($brand) : null;
        }

        return [
            'messages' => $messages,
            'draft' => $draft,
            'waNumber' => $waNumber, 'phoneIssue' => $waNumber === null && $lead !== null ? $lead->phoneIssue() : null,
            'window' => $window,
            'brand' => $brand,
            'terms' => $terms,
            'opportunity' => $lead?->openOpportunity(),
            'findings' => $lead !== null && is_array($lead->site_scan) ? array_slice(array_values(array_filter((array) ($lead->site_scan['findings'] ?? []), 'is_string')), 0, 4) : [],
            'fromBackup' => $item->conversation !== null && $item->conversation->phone_number_id === WhatsAppBackupImporter::LINE,
            'canSend' => $item->conversation !== null ? WhatsAppSender::canSend($item->conversation) : ($item->thread !== null && $item->thread->canReply()),
        ];
    }

    /** @return array{text: string, status: string, busy: bool, note: string, wait: bool, source: string} */
    private function draft(InboxItem $item): array
    {
        $lead = $item->lead;
        if ($item->type === InboxItem::RISK) {
            return ['text' => '', 'status' => '', 'busy' => false, 'note' => '', 'wait' => false, 'source' => 'none'];
        }
        if ($item->thread !== null) {
            $status = (string) $item->thread->draft_status;

            return ['text' => (string) $item->thread->draft, 'status' => $status, 'busy' => in_array($status, ['queued', 'running'], true),
                'note' => (string) $item->thread->draft_note, 'wait' => false, 'source' => 'social'];
        }
        if ($lead !== null && ! $lead->isCustomer() && $lead->isOpen()) {
            $status = (string) $lead->draft_status;

            // Yeni aday araştırması under way: the quick text stays usable, the researched one replaces it when ready.
            $researching = in_array($lead->research_status, ['queued', 'running'], true)
                || ($lead->research_status === 'ready' && in_array($lead->analysis_status, ['queued', 'running'], true) && $lead->last_contact_at === null);

            return ['text' => (string) $lead->draft, 'status' => $status, 'busy' => in_array($status, ['queued', 'running'], true),
                'note' => $researching ? 'Claude bu numarayı araştırıyor (site, Instagram, harita kaydı); bulgulu ilk mesaj birkaç dakikada bu taslağın yerine gelir.' : (string) $lead->draft_note,
                'wait' => false, 'source' => 'lead'];
        }
        if ($item->conversation !== null) {
            $c = $item->conversation;
            $fresh = $c->suggestion_status === 'ready' && $c->suggested_revision === $c->revision;

            return ['text' => $fresh && $c->suggestion_action !== 'wait' ? (string) $c->suggestion : '', 'status' => (string) $c->suggestion_status,
                'busy' => in_array($c->suggestion_status, ['requested', 'running'], true), 'note' => $fresh ? (string) $c->summary : '',
                'wait' => $fresh && $c->suggestion_action === 'wait', 'source' => 'conversation'];
        }

        return ['text' => '', 'status' => '', 'busy' => false, 'note' => '', 'wait' => false, 'source' => 'none'];
    }

    private function current(InboxQueue $queue): InboxItem
    {
        $item = $this->item !== '' ? $queue->find($this->item) : null;
        if ($item === null) {
            throw ValidationException::withMessages(['item' => 'Önce listeden bir satır seç.']);
        }

        return $item;
    }

    /** After an action: say what happened and move to the next line of the view. */
    private function after(string $message, InboxQueue $queue): void
    {
        $this->message = $message;
        $this->reply = '';
        $this->replyFor = '';
        $this->resetErrorBag();
        // Sohbetler is a chat list: "Yapıldı" moves on to the next chat still waiting for an answer.
        $next = $queue->view($this->view === 'sohbetler' ? 'borclu' : $this->view)->first(fn (InboxItem $i): bool => $i->key !== $this->item);
        $this->item = $next?->key ?? '';
    }

    private function age(CarbonImmutable|CarbonInterface $at): string
    {
        $minutes = (int) $at->diffInMinutes(now());
        if ($minutes < 60) {
            return max(1, $minutes).' dk';
        }
        if ($minutes < 60 * 48) {
            return (int) round($minutes / 60).' sa';
        }

        return (int) round($minutes / 1440).' gün';
    }
}
