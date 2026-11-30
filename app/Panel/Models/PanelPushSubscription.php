<?php

namespace App\Panel\Models;

use Illuminate\Database\Eloquent\Model;

/** One phone or browser of a panel user that accepted notifications; the push itself is empty, the text is read from the panel. */
class PanelPushSubscription extends Model
{
    /** A device that failed this many times in a row is no longer tried. */
    public const int MAX_FAILURES = 8;

    protected $fillable = ['panel_user_id', 'endpoint_hash', 'endpoint', 'public_key', 'auth_token', 'device', 'failures', 'last_sent_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime', 'failures' => 'integer'];
    }
}
