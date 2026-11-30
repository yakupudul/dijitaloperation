<?php

namespace App\Panel\Models;

use App\Panel\Support\BelongsToBrand;
use Illuminate\Database\Eloquent\Model;

/** A brand's own ready text, written once and picked afterwards: a topic people ask about, a note, a message. */
class PanelPreset extends Model
{
    use BelongsToBrand;

    public const string INTEREST = 'interest';

    public const string NOTE = 'note';

    public const string MESSAGE = 'message';

    /** The one text the brand sends when it asks a customer for a Google review. */
    public const string REVIEW = 'review';

    protected $fillable = ['kind', 'label', 'body', 'created_by'];
}
