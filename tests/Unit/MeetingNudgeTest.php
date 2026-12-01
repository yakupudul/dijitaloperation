<?php

namespace Tests\Unit;

use App\Models\Reminder;
use App\Support\Sales\MeetingNudge;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** The reminder line before a meeting: the day before, on the day, never after it. */
final class MeetingNudgeTest extends TestCase
{
    public function test_a_meeting_ahead_gets_a_line_and_a_past_one_or_a_task_does_not(): void
    {
        $now = CarbonImmutable::parse('2026-12-02 10:00', 'Europe/Istanbul');
        $meeting = new Reminder(['kind' => 'meeting', 'title' => 'Tanışma', 'remind_at' => CarbonImmutable::parse('2026-12-03 14:30', 'Europe/Istanbul')->utc(), 'url' => 'https://meet.example/abc']);

        $this->assertSame('Merhaba Ayşe, 3 Aralık Perşembe saat 14:30 için sözleştiğimiz görüşmeyi hatırlatmak istedim. Bağlantı: https://meet.example/abc Saat uymazsa yazmanız yeterli.',
            MeetingNudge::text($meeting, 'Ayşe Yılmaz', $now));
        $this->assertSame('Merhaba, bugün saat 14:30 için sözleşmiştik, görüşmek üzere. Bağlantı: https://meet.example/abc', MeetingNudge::text($meeting, null, $now->addDay()));
        $this->assertNull(MeetingNudge::text($meeting, 'Ayşe', $now->addDays(2)));
        $this->assertNull(MeetingNudge::text(new Reminder(['kind' => 'task', 'remind_at' => $now->addDay()]), 'Ayşe', $now));
    }
}
