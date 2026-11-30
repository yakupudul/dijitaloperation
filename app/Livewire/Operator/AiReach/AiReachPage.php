<?php

namespace App\Livewire\Operator\AiReach;

use App\Services\Marketing\AiReach;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Yapay zekâ görünürlüğü: the visits each brand really got from AI assistants, beside its state on Bing. */
#[Layout('operator.layouts.app')]
#[Title('Yapay zekâ görünürlüğü')]
final class AiReachPage extends Component
{
    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
    }

    public function render(AiReach $reach): View
    {
        return view('livewire.operator.ai-reach.ai-reach-page', ['board' => $reach->board()]);
    }
}
