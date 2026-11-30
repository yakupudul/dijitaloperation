<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A prospect's offer as a page (`/teklif/{token}`): the findings the operator chose, the service and the monthly fee,
 * and how often the person opened it. One page per sales record; writing it again keeps the link and the counts.
 */
class OfferPage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['findings' => 'array', 'amount' => 'integer', 'opens' => 'integer', 'first_opened_at' => 'datetime', 'last_opened_at' => 'datetime', 'started_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(SalesLead::class, 'sales_lead_id');
    }
}
