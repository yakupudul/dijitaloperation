<?php

namespace App\Support\Sales;

use App\Models\Reminder;
use Carbon\CarbonImmutable;

/**
 * The line the operator sends before a meeting so the other side does not forget it: the day before and on the day.
 * Only written for a meeting still ahead; the operator copies and sends it himself.
 */
final class MeetingNudge
{
    public static function text(Reminder $meeting, ?string $name, ?CarbonImmutable $now = null): ?string
    {
        if (! $meeting->isMeeting() || $meeting->remind_at === null) {
            return null;
        }
        $now = ($now ?? CarbonImmutable::now())->timezone('Europe/Istanbul');
        $at = CarbonImmutable::parse($meeting->remind_at)->timezone('Europe/Istanbul');
        if ($at->lessThanOrEqualTo($now)) {
            return null;
        }
        $hello = 'Merhaba'.(($first = trim((string) strtok(trim((string) $name), ' '))) !== '' ? ' '.$first : '').',';
        $where = filled($meeting->url) ? ' Bağlantı: '.$meeting->url : (filled($meeting->place) ? ' Yer: '.$meeting->place.'.' : '');

        return $at->isSameDay($now)
            ? $hello.' bugün saat '.$at->format('H:i').' için sözleşmiştik, görüşmek üzere.'.$where
            : $hello.' '.$at->locale('tr')->isoFormat('D MMMM dddd').' saat '.$at->format('H:i').' için sözleştiğimiz görüşmeyi hatırlatmak istedim.'.$where.' Saat uymazsa yazmanız yeterli.';
    }
}
