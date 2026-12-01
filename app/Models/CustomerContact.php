<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_id',
    'name',
    'email',
    'phone',
    'title',
    'about',
])]
class CustomerContact extends Model
{
    /** What the person is talked to about. */
    public const array ABOUT = ['payment' => 'Ödeme', 'access' => 'Erişim', 'approval' => 'Onay', 'content' => 'İçerik', 'other' => 'Diğer'];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
