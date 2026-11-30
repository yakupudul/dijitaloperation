<?php

namespace App\Panel\Jobs;

use App\Panel\Models\PanelPushSubscription;
use App\Services\Push\WebPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Wakes the devices of one panel user: an empty push, the device then reads its newest bell lines from the panel. */
class SendPanelPush implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $tries = 1;

    public function __construct(public int $panelUserId)
    {
        $this->onConnection('redis')->onQueue('default');
    }

    public function handle(WebPush $push): void
    {
        PanelPushSubscription::query()->where('panel_user_id', $this->panelUserId)->where('failures', '<', PanelPushSubscription::MAX_FAILURES)
            ->orderBy('id')->limit(10)->get()->each(fn (PanelPushSubscription $device) => $push->send($device, 'high'));
    }
}
