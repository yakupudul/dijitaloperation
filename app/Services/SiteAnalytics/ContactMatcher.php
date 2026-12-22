<?php

namespace App\Services\SiteAnalytics;

use App\Models\DigitalAsset;
use App\Models\SalesLead;
use App\Models\SiteVisit;
use App\Models\WhatsAppMessage;
use App\Panel\Models\PanelChannel;
use App\Panel\Models\PanelConversation;
use App\Panel\Models\PanelMessage;
use App\Panel\Models\PanelRequest;
use App\Panel\Services\PanelChannels;
use App\Panel\Support\PanelContext;
use App\Panel\Support\PhoneKey;
use App\Support\Demo\DemoMenu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Did the person who pressed WhatsApp really write, did the form really arrive? Only times are compared: the first
 * message of a new chat belongs to a press when it is the only one in the minutes before it. Two presses close to each
 * other cannot be told apart and both stay as pressed. The message itself, its writer and the chat are never read or
 * linked, and nothing is added to the message.
 */
final class ContactMatcher
{
    /** A press is looked at until this long after it; then the answer is final. */
    private const int CLOSE_AFTER_MINUTES = 60;

    public function __construct(private readonly PanelContext $panel) {}

    /** @return int how many contacts were confirmed */
    public function run(int $brandId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sites = DigitalAsset::query()->where('brand_id', $brandId)->where('type', 'website')->pluck('id');
        if ($sites->isEmpty()) {
            return 0;
        }
        $waiting = SiteVisit::query()->whereIn('digital_asset_id', $sites)->whereIn('contact_kind', [VisitRecorder::WHATSAPP, VisitRecorder::FORM])
            ->where('contact_status', SiteVisit::TAPPED)->whereNull('match_closed_at')->where('is_automated', false)
            ->orderBy('contacted_at')->orderBy('id')->limit(2000)->get(['id', 'contact_kind', 'contact_target', 'contacted_at']);
        if ($waiting->isEmpty()) {
            return 0;
        }
        $agency = (DemoMenu::agencyBrand()['id'] ?? null) === $brandId;
        $confirmed = 0;
        $minutes = (int) config('moxdop-site-analytics.message_minutes', 15);
        $presses = $this->onOurLines($waiting->where('contact_kind', VisitRecorder::WHATSAPP)->values(), $brandId, $agency);
        if ($presses->isNotEmpty()) {
            [$from, $to] = [CarbonImmutable::instance($presses->first()->contacted_at), CarbonImmutable::instance($presses->last()->contacted_at)->addMinutes($minutes)];
            $confirmed += $this->pair($presses, $agency ? $this->agencyMessages($from, $to) : $this->panelMessages($brandId, $from, $to), $minutes);
        }
        $forms = $waiting->where('contact_kind', VisitRecorder::FORM)->values();
        if ($forms->isNotEmpty()) {
            $minutes = (int) config('moxdop-site-analytics.form_minutes', 5);
            [$from, $to] = [CarbonImmutable::instance($forms->first()->contacted_at), CarbonImmutable::instance($forms->last()->contacted_at)->addMinutes($minutes)];
            // The site's own request can reach us a moment before the page reports it.
            $confirmed += $this->pair($forms, $agency ? $this->agencyForms($from->subMinute(), $to) : $this->panelForms($brandId, $from->subMinute(), $to), $minutes, 60);
        }
        SiteVisit::query()->whereIn('id', $waiting->pluck('id'))->where('contact_status', SiteVisit::TAPPED)
            ->where('contacted_at', '<', $now->subMinutes(self::CLOSE_AFTER_MINUTES))->update(['match_closed_at' => $now]);

        return $confirmed;
    }

    /**
     * @param  Collection<int, SiteVisit>  $presses
     * @param  list<int>  $arrivals  unix times, in order
     */
    private function pair(Collection $presses, array $arrivals, int $minutes, int $early = 0): int
    {
        $open = $presses->mapWithKeys(fn (SiteVisit $visit): array => [$visit->id => $visit->contacted_at->getTimestamp()])->all();
        $confirmed = 0;
        foreach ($arrivals as $at) {
            $near = array_filter($open, fn (int $press): bool => $press <= $at + $early && $press >= $at - $minutes * 60);
            if (count($near) !== 1) {
                continue;
            }
            $id = (int) array_key_first($near);
            unset($open[$id]);
            $confirmed += SiteVisit::query()->whereKey($id)->update(['contact_status' => SiteVisit::ARRIVED, 'confirmed_at' => CarbonImmutable::createFromTimestampUTC(max($at, $near[$id]))]);
        }

        return $confirmed;
    }

    /**
     * A press towards a number whose messages we do not see can never be confirmed, so it does not stand in the way of
     * the others.
     *
     * @param  Collection<int, SiteVisit>  $presses
     * @return Collection<int, SiteVisit>
     */
    private function onOurLines(Collection $presses, int $brandId, bool $agency): Collection
    {
        if ($presses->isEmpty() || $agency) {
            return $presses;
        }
        $lines = $this->panel->system(fn (): Collection => PanelChannel::query()->where('brand_id', $brandId)->where('channel', 'whatsapp')->where('status', PanelChannel::CONNECTED)->pluck('label'));
        if ($lines->isEmpty()) {
            return collect();
        }
        $numbers = $lines->map(fn (?string $label): ?string => preg_match('/\+?\d[\d\s().-]{8,}\d/', (string) $label, $m) === 1 ? PhoneKey::of($m[0]) : null)->filter();
        if ($numbers->count() !== $lines->count()) {
            return $presses;
        }

        return $presses->filter(fn (SiteVisit $visit): bool => PhoneKey::of($visit->contact_target) === null || $numbers->contains(PhoneKey::of($visit->contact_target)))->values();
    }

    /**
     * When new chats began on the brand's own line: a first message, or one after a week of silence (the panel opens a
     * new request for the same case).
     *
     * @return list<int>
     */
    private function panelMessages(int $brandId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->panel->system(function () use ($brandId, $from, $to): array {
            $chats = PanelConversation::query()->where('brand_id', $brandId)->where('channel', 'whatsapp')->where('last_message_at', '>=', $from)->select('id');
            $rows = PanelMessage::query()->where('brand_id', $brandId)->whereIn('conversation_id', $chats)->where('outgoing', false)->whereBetween('sent_at', [$from, $to])
                ->orderBy('sent_at')->toBase()->get(['conversation_id', 'sent_at']);

            return $this->beginnings($rows, fn (int $chat, CarbonImmutable $at): ?string => PanelMessage::query()->where('brand_id', $brandId)->where('conversation_id', $chat)->where('sent_at', '<', $at)->max('sent_at'));
        });
    }

    /** @return list<int> */
    private function agencyMessages(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = WhatsAppMessage::query()->where('direction', 'incoming')->where('is_history', false)->whereBetween('sent_at', [$from, $to])
            ->orderBy('sent_at')->toBase()->get(['conversation_id', 'sent_at']);

        return $this->beginnings($rows, fn (int $chat, CarbonImmutable $at): ?string => WhatsAppMessage::query()->where('conversation_id', $chat)->where('sent_at', '<', $at)->max('sent_at'));
    }

    /**
     * @param  Collection<int, object{conversation_id: int, sent_at: string}>  $rows
     * @param  callable(int, CarbonImmutable): ?string  $previous
     * @return list<int>
     */
    private function beginnings(Collection $rows, callable $previous): array
    {
        $out = [];
        foreach ($rows->unique('conversation_id') as $row) {
            $at = CarbonImmutable::parse((string) $row->sent_at, 'UTC');
            $before = $previous((int) $row->conversation_id, $at);
            if ($before === null || CarbonImmutable::parse($before, 'UTC')->lt($at->subDays(PanelChannels::NEW_REQUEST_DAYS))) {
                $out[] = $at->getTimestamp();
            }
        }
        sort($out);

        return $out;
    }

    /** @return list<int> */
    private function panelForms(int $brandId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->panel->system(fn (): array => PanelRequest::query()->where('brand_id', $brandId)->where('source', 'web_form')->whereBetween('received_at', [$from, $to])
            ->orderBy('received_at')->get(['id', 'received_at'])->map(fn (PanelRequest $request): int => $request->received_at->getTimestamp())->all());
    }

    /** @return list<int> */
    private function agencyForms(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return SalesLead::query()->where('source', 'form')->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get(['id', 'created_at'])
            ->map(fn (SalesLead $lead): int => $lead->created_at->getTimestamp())->all();
    }
}
