<?php

namespace App\Livewire\Operator\Portfolio;

use App\Models\Brand;
use App\Models\CustomerContact;
use App\Services\Assistant\WhatsAppContactLinker;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Marka › Ayarlar › İnsanlar: the customer's own people (assistant, accountant, web firm) with what each is talked to
 * about. A message from one of these numbers belongs to the brand, not to the sales line; a payment reminder goes to
 * the person kept for payment.
 */
final class BrandPeople extends Component
{
    #[Locked]
    public int $brandId;

    public string $name = '';

    public string $title = '';

    public string $phone = '';

    public string $about = 'other';

    public function mount(int $brandId): void
    {
        $this->brandId = $brandId;
    }

    public function add(WhatsAppContactLinker $linker): void
    {
        abort_unless(auth()->user()?->hasRole(Roles::ADMIN), 403);
        $customerId = Brand::query()->whereKey($this->brandId)->value('customer_id');
        abort_if($customerId === null, 422);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail): void {
                if (WhatsAppContactLinker::key((string) $value) === null) {
                    $fail('Telefon en az 10 haneli olmalı.');
                }
            }],
            'about' => ['required', Rule::in(array_keys(CustomerContact::ABOUT))],
        ], [], ['name' => 'ad', 'title' => 'görev', 'phone' => 'telefon', 'about' => 'konu']);
        CustomerContact::query()->create(['customer_id' => $customerId, 'name' => trim($data['name']), 'title' => trim((string) $data['title']) ?: null,
            'phone' => trim($data['phone']), 'about' => $data['about']]);
        // Chats already in the box from this number move to the brand's side.
        rescue(fn () => $linker->linkAll(), report: false);
        $this->reset('name', 'title', 'phone');
        $this->about = 'other';
    }

    public function remove(int $id): void
    {
        abort_unless(auth()->user()?->hasRole(Roles::ADMIN), 403);
        CustomerContact::query()->where('customer_id', Brand::query()->whereKey($this->brandId)->value('customer_id'))->whereKey($id)->delete();
    }

    public function render(): View
    {
        $customerId = Brand::query()->whereKey($this->brandId)->value('customer_id');

        return view('livewire.operator.portfolio.brand-people', [
            'people' => $customerId !== null ? CustomerContact::query()->where('customer_id', $customerId)->orderBy('name')->get() : collect(),
            'abouts' => CustomerContact::ABOUT,
            'isAdmin' => (bool) auth()->user()?->hasRole(Roles::ADMIN),
        ]);
    }
}
