<?php

namespace App\Livewire\Operator\Delivery;

use App\Services\Operator\Deliveries;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Teslim: what each paying brand was due this month against what it got. */
#[Layout('operator.layouts.app')]
#[Title('Teslim')]
final class DeliveryPage extends Component
{
    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
    }

    public function render(Deliveries $deliveries): View
    {
        return view('livewire.operator.delivery.delivery-page', ['board' => $deliveries->month()]);
    }
}
