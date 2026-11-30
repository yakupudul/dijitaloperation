<?php

namespace App\Livewire\Panel;

use App\Panel\Models\PanelEvent;
use App\Panel\Models\PanelMembership;
use App\Panel\Models\PanelPerson;
use App\Panel\Models\PanelPreset;
use App\Panel\Services\PanelLeads;
use App\Panel\Services\PanelNotifier;
use App\Panel\Services\PanelPresets;
use App\Panel\Services\PanelWatch;
use App\Panel\Support\PanelPage;
use App\Panel\Support\PanelSources;
use App\Panel\Support\PanelStages;
use App\Panel\Support\PhoneKey;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Adaylar: every person of the brand as a table or as a board by stage; the user picks the columns they need. */
#[Layout('panel.layouts.app')]
#[Title('Adaylar')]
final class LeadsPage extends Component
{
    use PanelPage;
    use WithPagination;

    public const array COLUMNS = [
        'phone' => 'Telefon', 'stage' => 'Aşama', 'source' => 'Kaynak', 'interest' => 'İlgilendiği', 'assignee' => 'İlgilenen',
        'last_activity' => 'Son hareket', 'city' => 'Şehir', 'age' => 'Yaş', 'gender' => 'Cinsiyet', 'email' => 'E-posta',
        'appointment' => 'Randevu', 'created' => 'Kayıt',
    ];

    /** The same periods Performans counts by, so a number there opens the same people here. */
    public const array PERIODS = ['7' => 'Son 7 gün', '30' => 'Son 30 gün', '90' => 'Son 90 gün', 'ay' => 'Bu ay', 'gecen' => 'Geçen ay'];

    public const array DEFAULT_COLUMNS = ['phone', 'stage', 'source', 'interest', 'assignee', 'last_activity'];

    #[Url(as: 'gorunum')]
    public string $view = 'table';

    #[Url(as: 'ara')]
    public string $search = '';

    #[Url(as: 'asama')]
    public string $stage = '';

    #[Url(as: 'kaynak')]
    public string $source = '';

    #[Url(as: 'kisi')]
    public string $assignee = '';

    /** Why a lost lead was lost ("none": closed without a reason). */
    #[Url(as: 'neden')]
    public string $lostReason = '';

    /** When the person arrived: a key of PERIODS. */
    #[Url(as: 'donem')]
    public string $period = '';

    /** Only open leads nobody touched for two weeks (the link on Ana sayfa). */
    #[Url(as: 'durgun')]
    public bool $stale = false;

    /** Only lost leads worth one more call (the link on Ana sayfa). */
    #[Url(as: 'geri')]
    public bool $winback = false;

    /** Only customers nobody asked for a Google review yet (the link on Ana sayfa). */
    #[Url(as: 'yorum')]
    public bool $unasked = false;

    /** @var list<string> */
    public array $columns = [];

    public bool $adding = false;

    /** @var array<string, mixed> */
    public array $form = ['name' => '', 'phone' => '', 'source' => 'call', 'interest' => '', 'message' => ''];

    /** @var list<int|string> the rows ticked for a bulk change */
    public array $selected = [];

    public ?int $losing = null;

    public string $reason = '';

    protected function permission(): string
    {
        return 'menu.leads';
    }

    public function mount(): void
    {
        $saved = (array) $this->membership()->preference('lead_columns', self::DEFAULT_COLUMNS);
        $this->columns = array_values(array_intersect(array_keys(self::COLUMNS), $saved)) ?: self::DEFAULT_COLUMNS;
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'stage', 'source', 'assignee', 'lostReason', 'period', 'stale', 'winback', 'unasked'], true)) {
            $this->resetPage();
        }
    }

    /** The user's own column choice, kept for their next visit. */
    public function updatedColumns(): void
    {
        $this->columns = array_values(array_intersect(array_keys(self::COLUMNS), $this->columns));
        $membership = PanelMembership::query()->findOrFail($this->membership()->id);
        $membership->forceFill(['preferences' => ['lead_columns' => $this->columns] + (array) $membership->preferences])->save();
    }

    /** Puts a topic on the brand's list so nobody types it again, and picks it on the open form. */
    public function addInterest(string $label, PanelPresets $presets): void
    {
        abort_unless($this->may('leads.create'), 403);
        if (trim($label) === '') {
            return;
        }
        $this->form['interest'] = $presets->add(PanelPreset::INTEREST, $label, null, (int) $this->panelUser()->id)->label;
        $this->notify('“'.$this->form['interest'].'” listeye eklendi.');
    }

    /** Writes a saved note template into the note of the open form. */
    public function useTemplate(string $id): void
    {
        $template = ctype_digit($id) ? PanelPreset::query()->where('kind', PanelPreset::NOTE)->find((int) $id) : null;
        if ($template !== null) {
            $this->form['message'] = trim(trim((string) $this->form['message'])."\n".(string) ($template->body ?: $template->label));
        }
    }

    public function add(PanelLeads $leads, bool $again = false): void
    {
        abort_unless($this->may('leads.create'), 403);
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:190'],
            'form.phone' => ['required', 'string', 'max:40', fn (string $attribute, mixed $value, \Closure $fail) => PhoneKey::of((string) $value) === null ? $fail('Telefon numarası eksik görünüyor.') : null],
            'form.source' => ['required', Rule::in(array_keys(PanelSources::labels()))],
            'form.interest' => ['nullable', 'string', 'max:190'],
            'form.message' => ['nullable', 'string', 'max:2000'],
        ], [], ['form.name' => 'ad', 'form.phone' => 'telefon', 'form.source' => 'kaynak', 'form.interest' => 'ilgilendiği', 'form.message' => 'not'])['form'];
        $known = PanelPerson::query()->where('phone_key', PhoneKey::of($data['phone']))->exists();
        $person = $leads->record((int) $this->panel()->brandId(), $data + ['assigned_user_id' => $this->may('leads.all') ? null : $this->panelUser()->id], $data['source'], (int) $this->panelUser()->id);
        $this->adding = $again;
        $this->form = ['name' => '', 'phone' => '', 'source' => $again ? $data['source'] : 'call', 'interest' => '', 'message' => ''];
        $this->notify($known ? 'Bu numara zaten kayıtlıydı; yeni talep '.$person->name.' kaydına eklendi.' : $person->name.' adaylara eklendi.');
    }

    /**
     * The record this phone already belongs to, told before saving. A user who may not see that person learns only that the number is known.
     *
     * @return array{id: ?int, name: ?string, stage: string, last: ?string}|null
     */
    private function known(PanelLeads $leads): ?array
    {
        $key = $this->adding ? PhoneKey::of((string) ($this->form['phone'] ?? '')) : null;
        $person = $key === null ? null : PanelPerson::query()->where('phone_key', $key)->first();
        if ($person === null) {
            return null;
        }
        $mine = $leads->visible()->whereKey($person->id)->exists();

        return [
            'id' => $mine ? $person->id : null,
            'name' => $mine ? $person->name : null,
            'stage' => PanelStages::label($person->stage),
            'last' => $person->last_activity_at?->timezone('Europe/Istanbul')->diffForHumans(),
        ];
    }

    public function move(int $personId, string $stage, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.stage'), 403);
        abort_unless(array_key_exists($stage, PanelStages::labels()), 422);
        $person = $leads->visible()->whereKey($personId)->firstOrFail();
        if ($stage === PanelStages::LOST) {
            $this->losing = $personId;
            $this->reason = '';

            return;
        }
        $leads->setStage($person, $stage, null, (int) $this->panelUser()->id);
        $this->notify($person->name.': '.PanelStages::label($stage));
    }

    /** A tap on a phone number in the list or the board: the same history line the person page writes. */
    public function contacted(int $personId, string $via, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.phone'), 403);
        abort_unless(in_array($via, ['call', 'whatsapp'], true), 422);
        $leads->contacted($leads->visible()->whereKey($personId)->firstOrFail(), $via, (int) $this->panelUser()->id);
    }

    /** The ticked people this user may see, at most 200 at a time. */
    private function ticked(PanelLeads $leads): Collection
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $this->selected)))), 0, 200);

        return $ids === [] ? collect() : $leads->visible()->whereIn('id', $ids)->get();
    }

    /** One stage for every ticked person; closing as lost needs a reason per person, so it is not offered here. */
    public function bulkStage(string $stage, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.stage'), 403);
        abort_unless(array_key_exists($stage, PanelStages::labels()) && $stage !== PanelStages::LOST, 422);
        $people = $this->ticked($leads);
        foreach ($people as $person) {
            $leads->setStage($person, $stage, null, (int) $this->panelUser()->id);
        }
        $this->selected = [];
        $this->notify($people->count().' aday: '.PanelStages::label($stage));
    }

    /** One owner for every ticked person; the new owner hears it once, not once per person. */
    public function bulkAssign(string $userId, PanelLeads $leads): void
    {
        abort_unless($this->may('leads.assign'), 403);
        $id = ctype_digit($userId) ? (int) $userId : null;
        if ($id !== null) {
            abort_unless(PanelMembership::query()->where('brand_id', $this->panel()->brandId())->where('panel_user_id', $id)->where('is_active', true)->exists(), 422);
        }
        $people = $this->ticked($leads)->filter(fn (PanelPerson $person): bool => $person->assigned_user_id !== $id);
        foreach ($people as $person) {
            $person->forceFill(['assigned_user_id' => $id])->save();
            $leads->event($person, PanelEvent::ASSIGNED, null, ['to' => $id], (int) $this->panelUser()->id);
        }
        if ($id !== null && $id !== (int) $this->panelUser()->id && $people->isNotEmpty()) {
            app(PanelNotifier::class)->user((int) $this->panel()->brandId(), $id, 'assigned', 'Size '.$people->count().' aday atandı', route('panel.leads', ['kisi' => $id]));
        }
        $this->selected = [];
        $this->notify($people->count().' adayın ilgileneni değişti.');
    }

    public function lose(PanelLeads $leads): void
    {
        abort_unless($this->may('leads.stage'), 403);
        $this->validate(['reason' => ['required', Rule::in(array_keys(PanelStages::lostReasons()))]], ['reason.required' => 'Bir neden seçin.'], ['reason' => 'neden']);
        $person = $leads->visible()->whereKey((int) $this->losing)->firstOrFail();
        $leads->setStage($person, PanelStages::LOST, $this->reason, (int) $this->panelUser()->id);
        $this->losing = null;
        $this->notify($person->name.': Olumsuz');
    }

    private function filtered(PanelLeads $leads): Builder
    {
        $query = $leads->visible()->with('assignee:id,name');
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.mb_strtolower($term).'%';
            $key = $this->may('leads.phone') ? preg_replace('/\D+/', '', $term) : '';
            $query->where(function (Builder $q) use ($like, $key): void {
                $q->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(coalesce(interest, \'\')) like ?', [$like]);
                if (strlen((string) $key) >= 3) {
                    $q->orWhere('phone_key', 'like', '%'.ltrim((string) $key, '0').'%');
                }
            });
        }
        if (array_key_exists($this->stage, PanelStages::labels())) {
            $query->where('stage', $this->stage);
        }
        if ($this->stage === PanelStages::LOST && $this->lostReason !== '') {
            if ($this->lostReason === 'none') {
                $query->whereNull('lost_reason');
            } elseif (array_key_exists($this->lostReason, PanelStages::lostReasons())) {
                $query->where('lost_reason', $this->lostReason);
            }
        }
        if (($range = self::range($this->period)) !== null) {
            $query->where('created_at', '>=', $range[0])->where('created_at', '<', $range[1]);
        }
        if ($this->stale) {
            PanelWatch::stale($query);
        }
        if ($this->winback) {
            PanelWatch::winback($query);
        }
        if ($this->unasked) {
            PanelWatch::unasked($query);
        }
        if (array_key_exists($this->source, PanelSources::labels())) {
            $query->where('source', $this->source);
        }
        if ($this->assignee === 'none') {
            $query->whereNull('assigned_user_id');
        } elseif (ctype_digit($this->assignee)) {
            $query->where('assigned_user_id', (int) $this->assignee);
        }

        return $query;
    }

    /**
     * The start and end (UTC) of a period key, in Turkey's days.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}|null
     */
    public static function range(string $period): ?array
    {
        if (! isset(self::PERIODS[$period])) {
            return null;
        }
        $now = now('Europe/Istanbul');
        [$from, $to] = match ($period) {
            'ay' => [$now->copy()->startOfMonth(), $now->copy()->addDay()->startOfDay()],
            'gecen' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->startOfMonth()],
            default => [$now->copy()->subDays((int) $period - 1)->startOfDay(), $now->copy()->addDay()->startOfDay()],
        };

        return [$from->utc(), $to->utc()];
    }

    public function render(PanelLeads $leads, PanelPresets $presets): View
    {
        $board = $this->view === 'board';
        $counts = $leads->visible()->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');
        $lanes = [];
        if ($board) {
            foreach ([...PanelStages::open(), PanelStages::CUSTOMER, PanelStages::LOST] as $stage) {
                $lanes[$stage] = (clone $this->filtered($leads))->where('stage', $stage)->orderByDesc('last_activity_at')->limit(40)->get();
            }
        }

        return view('livewire.panel.leads', [
            'people' => $board ? null : $this->filtered($leads)->orderByDesc('last_activity_at')->orderByDesc('id')->paginate(25),
            'lanes' => $lanes,
            'counts' => $counts,
            'known' => $this->known($leads),
            'total' => (int) $counts->sum(),
            'team' => $this->may('leads.all') ? PanelMembership::query()->with('user:id,name')->where('brand_id', $this->panel()->brandId())->where('is_active', true)->get()->pluck('user.name', 'panel_user_id') : collect(),
            'showPhone' => $this->may('leads.phone'),
            'canAdd' => $this->may('leads.create'),
            'canImport' => $this->may('import.leads'),
            'canMove' => $this->may('leads.stage'),
            'canAssign' => $this->may('leads.assign'),
            'isManager' => $this->panel()->isManager(),
            'interests' => $this->adding ? $presets->interests() : collect(),
            'templates' => $this->adding ? $presets->of(PanelPreset::NOTE) : collect(),
        ]);
    }
}
