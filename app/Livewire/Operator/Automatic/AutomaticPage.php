<?php

namespace App\Livewire\Operator\Automatic;

use App\Services\Operator\AutomaticRules;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Kendiliğinden: what happens without being asked, and what never does. */
#[Layout('operator.layouts.app')]
#[Title('Kendiliğinden olanlar')]
final class AutomaticPage extends Component
{
    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
    }

    public function render(AutomaticRules $rules): View
    {
        return view('livewire.operator.automatic.automatic-page', ['page' => $rules->page()]);
    }
}
