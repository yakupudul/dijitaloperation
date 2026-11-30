<?php

namespace App\Panel\Http\Controllers;

use App\Models\PushSubscription;
use App\Panel\Models\PanelNotification;
use App\Panel\Models\PanelPushSubscription;
use App\Panel\Support\PanelContext;
use App\Services\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Device notifications of the panel: the key, this device's subscription and the lines a waking device shows. */
final class PanelPushController
{
    /** A line older than this is not shown when a late push wakes the device. */
    public const int LATEST_MINUTES = 60;

    public function key(WebPush $push): JsonResponse
    {
        return response()->json(['key' => $push->publicKey()]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:2000'],
            'keys.p256dh' => ['nullable', 'string', 'max:200'],
            'keys.auth' => ['nullable', 'string', 'max:100'],
        ]);
        PanelPushSubscription::query()->updateOrCreate(['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])], [
            'panel_user_id' => (int) Auth::guard('client')->id(), 'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'] ?? null, 'auth_token' => $data['keys']['auth'] ?? null,
            'device' => Str::limit((string) $request->userAgent(), 150, ''), 'failures' => 0,
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        PanelPushSubscription::query()->where('panel_user_id', (int) Auth::guard('client')->id())
            ->where('endpoint_hash', PushSubscription::hashEndpoint((string) $request->input('endpoint', '')))->delete();

        return response()->json(['ok' => true]);
    }

    /** The user's unread lines newer than `after` (the last one this device showed), oldest first; a line of another brand opens the panel's first page. */
    public function latest(Request $request, PanelContext $context): JsonResponse
    {
        $brandId = (int) $context->brandId();
        $rows = PanelNotification::withoutGlobalScopes()->where('panel_user_id', (int) Auth::guard('client')->id())->whereNull('read_at')
            ->where('created_at', '>=', now()->subMinutes(self::LATEST_MINUTES))->where('id', '>', (int) $request->query('after', 0))
            ->orderByDesc('id')->limit(5)->get(['id', 'brand_id', 'title', 'url']);

        return response()->json(['items' => $rows->reverse()->values()->map(fn (PanelNotification $row): array => [
            'id' => (int) $row->id, 'title' => (string) $row->title, 'url' => (int) $row->brand_id === $brandId && $row->url ? (string) $row->url : '/',
        ])->all()]);
    }
}
