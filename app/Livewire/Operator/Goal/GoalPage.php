<?php

namespace App\Livewire\Operator\Goal;

use App\Services\Operator\GoalPath;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Hedef: the customer goal and the chain that leads to it, on one page. */
#[Layout('operator.layouts.app')]
#[Title('Hedef')]
final class GoalPage extends Component
{
    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
    }

    public function render(GoalPath $path): View
    {
        return view('livewire.operator.goal.goal-page', ['goal' => $path->page()]);
    }
}
