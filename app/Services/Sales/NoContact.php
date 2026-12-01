<?php

namespace App\Services\Sales;

use App\Models\SalesLead;
use App\Support\SchemaState;

/**
 * Rahatsız etme: a person who wrote "yazmayın" is not written to again. The card closes, no text is prepared for
 * it and a red line stays on the card. When the person writes again about something else, the line goes.
 */
final class NoContact
{
    public const string NOTE = 'Bu kişi kendisine yazılmasını istemedi.';

    /** Longer messages talk about something; a refusal is short. */
    private const int MAX_LENGTH = 160;

    private const array PATTERNS = [
        '/\b(yazmay[ıi]n|aramay[ıi]n|mesaj atmay[ıi]n|rahats[ıi]z etmey[ıi]n)/u',
        '/\bnumaram[ıi] (sil|kald[ıi]r)/u',
        '/\b(listeden|listenizden) ([çc][ıi]kar|sil)/u',
        '/\bbir daha (yazma|arama|mesaj)/u',
        '/\b(ilgilenmiyoru[mz]|istemiyoru[mz])\b/u',
    ];

    public static function asks(string $text): bool
    {
        $text = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], trim($text)));
        if ($text === '' || mb_strlen($text) > self::MAX_LENGTH) {
            return false;
        }
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Reads the last incoming message; true when nothing may be written to this person. */
    public function check(SalesLead $lead): bool
    {
        if (! SchemaState::hasColumn('sales_leads', 'no_contact_at') || $lead->isCustomer()) {
            return false;
        }
        $last = app(SalesLeads::class)->timeline($lead, 40)->first(fn (array $row): bool => $row['kind'] === 'message_in' && trim($row['body']) !== '');
        $flagged = $lead->no_contact_at !== null;
        if ($last === null) {
            return $flagged;
        }
        if ($flagged && $last['at']->lessThanOrEqualTo($lead->no_contact_at)) {
            return true;
        }
        if (! self::asks($last['body'])) {
            if ($flagged) {
                $lead->forceFill(['no_contact_at' => null])->save();
            }

            return false;
        }
        $this->flag($lead);

        return true;
    }

    public function flag(SalesLead $lead): void
    {
        if ($lead->isOpen()) {
            app(SalesLeads::class)->setStage($lead, 'lost', 'not_fit', null, 'Yazılmasını istemedi, kart kendiliğinden kapandı.');
        }
        $lead->forceFill(['no_contact_at' => now(), 'draft' => null, 'draft_ai' => null, 'draft_status' => null, 'draft_note' => null,
            'strong_hint' => null, 'next_step' => null, 'next_step_at' => null])->save();
    }
}
