<?php

namespace Tests\Feature\Work;

use App\Models\User;
use App\Services\BrandSetup\BrandAutofill;
use App\Services\Work\OperatorTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Operatör süresi counts the operator: the automation account's screens are neither written nor read. */
final class OperatorTimeMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_automation_account_adds_no_minutes(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $machine = User::factory()->create(['email' => BrandAutofill::SYSTEM_EMAIL, 'is_active' => true]);

        OperatorTime::record($operator, null, false);
        OperatorTime::record($machine, null, false);
        OperatorTime::record($machine, null, true);
        $this->assertSame([$operator->id], DB::table('operator_activity')->pluck('user_id')->unique()->values()->all());

        // Minutes written before the rule are left out when the week is read.
        $now = now()->timezone('Europe/Istanbul');
        DB::table('operator_activity')->insert(['user_id' => $machine->id, 'day' => $now->toDateString(), 'minute' => ($now->hour * 60 + $now->minute + 7) % 1440, 'brand_id' => 0, 'views' => 5, 'clicks' => 9]);
        $week = app(OperatorTime::class)->week();
        $this->assertSame([1, 1, 0], [$week['minutes'], $week['views'], $week['clicks']]);
    }
}
