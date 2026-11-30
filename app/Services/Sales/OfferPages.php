<?php

namespace App\Services\Sales;

use App\Models\OfferPage;
use App\Models\SalesLead;
use App\Support\SchemaState;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Teklif sayfası: instead of a file, the offer goes as a link. The operator picks the findings (one per line) and the
 * page shows them with the service and the fee already on the record. Every opening by the person is counted (the
 * operator's own look is not), so "opened it a third time" is known the moment it happens. The link is sent by the
 * operator; nothing goes out from here.
 */
final class OfferPages
{
    public const int MAX_FINDINGS = 6;

    /** Openings this close together are one look (a reload, the preview of a messaging app). */
    public const int SAME_LOOK_MINUTES = 10;

    /** An offer opened at least this often, with no word from us since, is worth a line on the day list. */
    public const int WARM_OPENS = 2;

    public const int WARM_HOURS = 48;

    public function of(SalesLead $lead): ?OfferPage
    {
        return SchemaState::hasTable('offer_pages') ? OfferPage::query()->where('sales_lead_id', $lead->id)->first() : null;
    }

    public function write(SalesLead $lead, string $findings): OfferPage
    {
        if ((int) $lead->offer_amount <= 0) {
            throw ValidationException::withMessages(['offer' => 'Önce teklif tutarını gir; sayfa tutarı karttan okur.']);
        }
        $lines = collect(preg_split('/\R+/u', $findings) ?: [])->map(fn (string $line): string => trim((string) preg_replace('/^\s*(?:\d+[.)]|[-•*])\s*/u', '', $line)))
            ->filter()->map(fn (string $line): string => mb_substr($line, 0, 300))->values();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['offer' => 'En az bir bulgu yaz; her satır bir bulgu.']);
        }
        if ($lines->count() > self::MAX_FINDINGS) {
            throw ValidationException::withMessages(['offer' => 'En çok '.self::MAX_FINDINGS.' bulgu; en güçlü '.self::MAX_FINDINGS.' tanesini bırak.']);
        }
        if ($lines->contains(fn (string $line): bool => preg_match('/\[[^\]]*\]/u', $line) === 1)) {
            throw ValidationException::withMessages(['offer' => 'Doldurulmamış [..] yer var; sayfa bu hâliyle gönderilmez.']);
        }
        $page = $this->of($lead) ?? new OfferPage(['sales_lead_id' => $lead->id, 'token' => Str::random(48)]);
        $page->fill(['name' => mb_substr($lead->title(), 0, 160), 'service' => $lead->serviceLabel(), 'amount' => (int) $lead->offer_amount, 'findings' => $lines->all()])->save();

        return $page;
    }

    /** The person opened the link. Returns true when it counted as a new look. */
    public function opened(OfferPage $page): bool
    {
        if ($page->last_opened_at !== null && $page->last_opened_at->gt(now()->subMinutes(self::SAME_LOOK_MINUTES))) {
            return false;
        }
        $page->forceFill(['opens' => $page->opens + 1, 'first_opened_at' => $page->first_opened_at ?? now(), 'last_opened_at' => now()])->save();

        return true;
    }

    /**
     * Offers the person keeps opening while nothing was said to them since the last look.
     *
     * @return Collection<int, OfferPage>
     */
    public function warm(): Collection
    {
        if (! SchemaState::hasTable('offer_pages')) {
            return collect();
        }

        return OfferPage::query()->with('lead')->where('opens', '>=', self::WARM_OPENS)->where('last_opened_at', '>=', now()->subHours(self::WARM_HOURS))->orderByDesc('last_opened_at')->get()
            ->filter(fn (OfferPage $page): bool => $page->lead !== null && $page->lead->isOpen() && ($page->lead->last_contact_at === null || $page->lead->last_contact_at->lt($page->last_opened_at)))->values();
    }
}
