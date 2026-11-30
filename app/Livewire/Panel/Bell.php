<?php

namespace App\Livewire\Panel;

use App\Panel\Models\PanelNotification;
use App\Panel\Models\PanelReminder;
use App\Panel\Models\PanelUser;
use App\Panel\Support\PanelContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The bell: what happened for this user in this brand since they last looked, and the reminders that are due. */
final class Bell extends Component
{
    public string $side = 'left';

    /** The newest notification this browser tab has already announced. */
    public ?int $announced = null;

    public function boot(): void
    {
        abort_if(app(PanelContext::class)->membership() === null, 403);
    }

    private function userId(): int
    {
        return (int) Auth::guard('client')->id();
    }

    public function open(int $id): mixed
    {
        $row = PanelNotification::query()->where('panel_user_id', $this->userId())->findOrFail($id);
        $row->forceFill(['read_at' => $row->read_at ?? now()])->save();

        return $row->url ? $this->redirect($row->url, navigate: true) : null;
    }

    /** Turns the device notification of one kind of line on or off for this user (all their devices). */
    public function togglePush(string $group): void
    {
        abort_unless(isset(PanelUser::PUSH_GROUPS[$group]), 422);
        $user = Auth::guard('client')->user();
        $muted = array_values(array_intersect(array_keys(PanelUser::PUSH_GROUPS), (array) $user->push_muted));
        $muted = in_array($group, $muted, true) ? array_values(array_diff($muted, [$group])) : [...$muted, $group];
        $user->forceFill(['push_muted' => $muted === [] ? null : $muted])->save();
    }

    public function readAll(): void
    {
        PanelNotification::query()->where('panel_user_id', $this->userId())->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $mine = PanelNotification::query()->where('panel_user_id', $this->userId());
        $due = PanelReminder::query()->with('person:id,name')->where('panel_user_id', $this->userId())->whereNull('done_at')->where('due_at', '<=', now())->orderBy('due_at')->limit(10)->get();

        $rows = (clone $mine)->orderByDesc('id')->limit(15)->get();
        $newest = (int) ($rows->first()?->id ?? 0);
        if ($this->announced !== null && $newest > $this->announced) {
            $fresh = $rows->first();
            if ($fresh->read_at === null && $this->side === 'left') {
                $this->dispatch('operator-notice', message: (string) $fresh->title, tone: 'ok');
            }
            if ($fresh->read_at === null && (Auth::guard('client')->user()?->wantsPush((string) $fresh->type) ?? true)) {
                // The device shows it as a system notification when the user allowed that and looks elsewhere.
                $this->dispatch('panel-fresh', id: (int) $fresh->id, title: (string) $fresh->title, url: (string) ($fresh->url ?: '/'));
            }
        }
        $this->announced = $newest;

        return view('livewire.panel.bell', [
            'rows' => $rows,
            'unread' => (clone $mine)->whereNull('read_at')->count() + $due->count(),
            'due' => $due,
            'muted' => (array) Auth::guard('client')->user()?->push_muted,
        ]);
    }
}
