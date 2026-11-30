<?php

namespace App\Livewire\Demo;

use App\Jobs\Moxi\MoxiTurnJob;
use App\Livewire\Operator\Moxi;
use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\BrandFinding;
use App\Models\BrandSession;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\DigitalAsset;
use App\Models\MoxiMessage;
use App\Models\Reminder;
use App\Models\SalesLead;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\Calendar\QuickCapture;
use App\Services\Operator\KomutaReader;
use App\Services\Operator\OperatorPortfolioPresenter;
use App\Services\Repair\RepairDesk;
use App\Support\Demo\DemoMenu;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

/**
 * Global search for the operator header (Ctrl / Cmd + K): panel pages, sales records (name, business, phone, site,
 * note), contact people, open reminders and to-dos, work waiting (a brand's decisions, a kind of
 * work across brands, open desk rows by title), customers, brands and digital assets, and a last row that opens
 * Sorgular filtered by the same words. Turkish letters match either way ("implant" finds "İmplant"); arrow keys move.
 */
class GlobalSearch extends Component
{
    public string $q = '';

    public bool $open = false;

    public function updatedQ(): void
    {
        $this->saved = '';
        $this->open = trim($this->q) !== '';
    }

    public function select(): void
    {
        $this->open = false;
    }

    /** Tek kutu (Günlük Düzen 4.1): what was just written down from the box, shown as its own row. */
    public string $saved = '';

    /** A sentence, not a name: kept as a note, or as a reminder when it carries a day ("yarın Ali'yi ara"). */
    public function capture(QuickCapture $capture): void
    {
        $text = trim($this->q);
        if ($text === '' || ! auth()->user() instanceof User) {
            return;
        }
        $row = $capture->capture(auth()->user(), $text);
        $this->saved = $row->remind_at !== null
            ? CarbonImmutable::instance($row->remind_at)->setTimezone('Europe/Istanbul')->locale('tr')->isoFormat('D MMMM').' gününe yazıldı'
            : ($row->isNote() ? 'Not alındı' : 'Yapılacaklara eklendi');
        $this->q = '';
        $this->open = true;
    }

    /** A question or a job: handed to Moxi, whose panel opens with the answer (a job comes back as an approval card). */
    public function ask(): void
    {
        $text = trim($this->q);
        if ($text === '' || ! Moxi::allowed()) {
            return;
        }
        $message = MoxiMessage::query()->create(['user_id' => auth()->id(), 'role' => MoxiMessage::USER, 'status' => MoxiMessage::PENDING, 'body' => mb_substr($text, 0, 4000)]);
        MoxiTurnJob::dispatch($message->id);
        $this->q = '';
        $this->open = false;
        $this->dispatch('moxi-open');
        $this->dispatch('moxi-think');
    }

    public function render(): View
    {
        $needle = self::fold(trim($this->q));
        $results = [];

        if ($needle !== '') {
            foreach (self::pages() as $page) {
                if (str_contains(self::fold($page['label']), $needle)) {
                    $results[] = ['label' => $page['label'], 'meta' => __('operator.search.page'), 'url' => $page['url']];
                }
            }
            foreach (self::actions() as $action) {
                if (str_contains(self::fold($action['label'].' '.$action['words']), $needle)) {
                    $results[] = ['label' => $action['label'], 'meta' => 'Eylem', 'url' => $action['url']];
                }
            }
            $people = $this->people($needle);
            $work = $this->work($needle);
            $brandRows = [];

            Customer::query()
                ->orderBy('name')
                ->get()
                ->each(function (Customer $customer) use ($needle, &$results): void {
                    $name = (string) $customer->name;
                    if ($name !== '' && str_contains(self::fold($name), $needle)) {
                        $results[] = [
                            'label' => $name,
                            'meta' => __('operator.nav.customers'),
                            'url' => route('operator.customer', ['customerId' => $customer->id]),
                        ];
                    }
                });

            Brand::query()
                ->with('customer')
                ->orderBy('name')
                ->get()
                ->each(function (Brand $brand) use ($needle, &$brandRows): void {
                    $name = (string) $brand->name;
                    if ($name !== '' && str_contains(self::fold($name), $needle) && count($brandRows) < 5) {
                        $brandRows[] = ['brand' => $brand, 'label' => $name, 'meta' => __('operator.nav.brands').' · '.($brand->customer?->name ?? '—'), 'url' => route('operator.brand', ['brand' => $brand->id])];
                    }
                });
            // Screens and actions first, then the records (a brand with its own numbers), then people, accounts and work.
            $results = [...$results, ...$this->withNumbers($brandRows)];

            DigitalAsset::query()
                ->with('brand')
                ->whereNotIn('type', ['domain', 'hosting'])
                ->orderBy('name')
                ->get()
                ->each(function (DigitalAsset $asset) use ($needle, &$results): void {
                    $presented = OperatorPortfolioPresenter::asset($asset);
                    $name = (string) ($presented['name'] ?? '');
                    $type = (string) ($presented['type'] ?? '');
                    $typeLabel = (string) ($presented['type_label'] ?? '');
                    if ($asset->type === 'website') {
                        // Websites are found by domain / URL too and open the website screen.
                        if (str_contains(self::fold($name.' '.$asset->domain.' '.$asset->primary_url.' '.$type.' '.$typeLabel), $needle)) {
                            $results[] = [
                                'label' => $name !== '' ? $name : (string) $asset->domain,
                                'meta' => 'Web sitesi · '.($asset->domain ?: $asset->primary_url ?: '—').' · '.($asset->brand?->name ?? 'markasız'),
                                'url' => route('operator.website', ['assetId' => $asset->id]),
                            ];
                        }

                        return;
                    }
                    if (($name !== '' && str_contains(self::fold($name), $needle))
                        || ($type !== '' && str_contains(self::fold($type), $needle))
                        || ($typeLabel !== '' && str_contains(self::fold($typeLabel), $needle))) {
                        $results[] = [
                            'label' => $name !== '' ? $name : $typeLabel,
                            'meta' => __('operator.nav.digital_assets').' · '.($presented['brand_name'] ?? '—'),
                            'url' => route($presented['route'], ['assetId' => $asset->id]),
                        ];
                    }
                });
        }

        if ($needle !== '') {
            $results = [...$results, ...$people, ...$work];
        }
        $results = array_slice($results, 0, 12);
        if ($needle !== '') {
            $results[] = [
                'label' => __('operator.search.in_queries', ['q' => trim($this->q)]),
                'meta' => __('operator.search.queries'),
                'url' => route('operator.library.queries', ['q' => trim($this->q)]),
            ];
        }

        return view('livewire.demo.global-search', [
            'results' => $results,
        ]);
    }

    /** Lower case with Turkish dotted/dotless I and accents folded, so either spelling matches. */
    public static function fold(string $text): string
    {
        return Str::ascii(mb_strtolower(strtr($text, ['İ' => 'i', 'I' => 'ı'])));
    }

    /**
     * Günlük Düzen 1.2: the people side of the panel. A sales record is found by its name, business, phone (digits
     * only, so "0538 861" matches), site or a word in its note; a customer's contact person by name, phone or e-mail;
     * an open reminder or to-do by its title or note.
     *
     * @return list<array{label: string, meta: string, url: string}>
     */
    private function people(string $needle): array
    {
        $out = [];
        try {
            $digits = preg_replace('/\D+/', '', $this->q) ?? '';
            $digits = strlen($digits) >= 4 ? ltrim($digits, '0') : '';
            $hit = fn (string ...$texts): bool => str_contains(self::fold(implode(' ', $texts)), $needle);
            $phoneHit = fn (?string $phone): bool => $digits !== '' && str_contains(preg_replace('/\D+/', '', (string) $phone) ?? '', $digits);
            $found = 0;
            foreach (SalesLead::query()->latest('id')->limit(3000)->get(['id', 'name', 'company', 'city', 'phone', 'phone_key', 'website_host', 'stage', 'notes']) as $lead) {
                $byNote = false;
                if (! $hit((string) $lead->name, (string) $lead->company, (string) $lead->website_host) && ! $phoneHit($lead->phone) && ! $phoneHit($lead->phone_key)
                    && ! ($byNote = mb_strlen($needle) >= 3 && $hit((string) $lead->notes))) {
                    continue;
                }
                $label = trim((string) ($lead->company ?: $lead->name)) ?: (string) ($lead->website_host ?: $lead->phone ?: 'Adsız kayıt');
                $meta = array_filter([$lead->company && $lead->name ? (string) $lead->name : null, $lead->city, SalesLead::STAGES[$lead->stage] ?? null, $byNote ? 'notunda geçiyor' : null]);
                $out[] = ['label' => $label, 'meta' => 'Satış · '.implode(', ', $meta), 'url' => route('operator.sales.lead', ['lead' => $lead->id])];
                if (++$found >= 5) {
                    break;
                }
            }
            CustomerContact::query()->with('customer:id,name')->orderBy('name')->limit(2000)->get()->filter(fn (CustomerContact $c): bool => $hit((string) $c->name, (string) $c->email) || $phoneHit($c->phone))
                ->take(3)->each(function (CustomerContact $c) use (&$out): void {
                    $out[] = ['label' => (string) $c->name, 'meta' => 'Kişi · '.($c->customer?->name ?? '—'), 'url' => route('operator.customer', ['customerId' => $c->customer_id])];
                });
            if (mb_strlen($needle) >= 3) {
                Reminder::query()->whereNull('done_at')->latest('id')->limit(1000)->get(['id', 'title', 'notes', 'remind_at'])
                    ->filter(fn (Reminder $r): bool => $hit((string) $r->title, (string) $r->notes))->take(3)->each(function (Reminder $r) use (&$out): void {
                        $out[] = ['label' => Str::limit((string) $r->title, 70), 'meta' => 'Hatırlatma · '.($r->remind_at !== null ? $r->remind_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') : 'tarihsiz'),
                            'url' => route('operator.calendar')];
                    });
            }
        } catch (Throwable $error) {
            report($error);
        }

        return $out;
    }

    /**
     * Work waiting on the operator: a brand's decisions (the desk's count), a kind of work across brands (Komuta's
     * group names) and open desk rows whose title matches.
     *
     * @return list<array{label: string, meta: string, url: string}>
     */
    private function work(string $needle): array
    {
        $out = [];
        try {
            $summary = app(RepairDesk::class)->summary();
            $names = Brand::query()->whereIn('id', array_keys($summary['brands']))->pluck('name', 'id');
            foreach ($summary['brands'] as $brandId => $counts) {
                $name = (string) ($names[$brandId] ?? '');
                if ($name !== '' && (int) $counts['decide'] > 0 && str_contains(self::fold($name), $needle)) {
                    $out[] = ['label' => $name.' · '.number_format((int) $counts['decide'], 0, ',', '.').' karar', 'meta' => 'İş · Onarım masası', 'url' => route('operator.repair', ['marka' => $brandId])];
                }
            }
            foreach (KomutaReader::GROUP_TITLES as $kind => $title) {
                if (str_contains(self::fold($title.' '.(RepairDesk::KINDS[$kind] ?? '')), $needle)) {
                    $out[] = ['label' => $title, 'meta' => 'İş türü · Onarım masası', 'url' => route('operator.repair', ['tur' => $kind])];
                }
            }
            $words = trim($this->q);
            if (mb_strlen($words) >= 3) {
                Suggestion::query()->with('brand:id,name')->where('status', Suggestion::OPEN)
                    ->whereRaw('lower(title) like ?', ['%'.mb_strtolower(strtr($words, ['İ' => 'i', 'I' => 'ı'])).'%'])
                    ->latest('id')->limit(4)->get(['id', 'brand_id', 'title'])
                    ->each(function (Suggestion $row) use (&$out): void {
                        $out[] = ['label' => Str::limit((string) $row->title, 70), 'meta' => 'Açık iş · '.($row->brand?->name ?? '—'), 'url' => route('operator.repair', ['marka' => $row->brand_id])];
                    });
            }
        } catch (Throwable $error) {
            report($error);
        }

        return $out;
    }

    /**
     * A found brand says what waits on it: late money, open findings, a session to approve; and offers the next step.
     *
     * @param  list<array{brand: Brand, label: string, meta: string, url: string}>  $rows
     * @return list<array{label: string, meta: string, url: string}>
     */
    private function withNumbers(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(fn (array $row): int => (int) $row['brand']->id, $rows);
        [$late, $open, $sessions] = rescue(fn (): array => [
            AgreementPayment::query()->join('agreements', 'agreements.id', '=', 'agreement_payments.agreement_id')->whereIn('agreements.brand_id', $ids)->whereNull('agreement_payments.paid_on')
                ->whereDate('agreement_payments.due_on', '<', now('Europe/Istanbul')->toDateString())->selectRaw('agreements.brand_id as brand_id, sum(agreement_payments.amount - coalesce(agreement_payments.paid_amount, 0)) as open')
                ->groupBy('agreements.brand_id')->pluck('open', 'brand_id'),
            BrandFinding::query()->whereIn('brand_id', $ids)->where('kind', 'finding')->whereIn('status', ['open', 'waiting'])->selectRaw('brand_id, count(*) as n')->groupBy('brand_id')->pluck('n', 'brand_id'),
            BrandSession::query()->whereIn('brand_id', $ids)->orderByDesc('month')->get(['brand_id', 'status', 'token', 'month'])->unique('brand_id')->keyBy('brand_id'),
        ], [collect(), collect(), collect()], false);
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['brand']->id;
            $owed = (int) ($late[$id] ?? 0);
            $parts = array_filter([$owed > 0 ? number_format($owed, 0, ',', '.').' TL gecikmiş' : null, ($open[$id] ?? 0) > 0 ? $open[$id].' bulgu bekliyor' : null,
                ($sessions[$id]->status ?? null) === 'draft' ? 'rapor onay bekliyor' : null]);
            $out[] = ['label' => $row['label'], 'meta' => $parts !== [] ? 'Marka · '.implode(' · ', $parts) : $row['meta'], 'url' => $row['url']];
            if ($owed > 0) {
                $out[] = ['label' => $row['label'].': ödeme hatırlatması hazırla', 'meta' => 'Eylem', 'url' => route('operator.pocket', ['sekme' => 'para'])];
            }
            if (isset($sessions[$id]) && $sessions[$id]->status === 'approved') {
                $out[] = ['label' => $row['label'].': '.$sessions[$id]->monthLabel().' raporunu aç', 'meta' => 'Eylem', 'url' => route('brand-report', ['token' => $sessions[$id]->token])];
            }
        }

        return $out;
    }

    /**
     * Things done, not places: found by their own words.
     *
     * @return list<array{label: string, words: string, url: string}>
     */
    private static function actions(): array
    {
        return [
            ['label' => 'Cevap bekleyenlere yaz', 'words' => 'cevapla mesaj whatsapp aday', 'url' => route('operator.pocket', ['sekme' => 'cevapla'])],
            ['label' => 'Bekleyen onayları ver', 'words' => 'onayla onay gönder', 'url' => route('operator.pocket', ['sekme' => 'onayla'])],
            ['label' => 'Geciken ödemeleri hatırlat', 'words' => 'para tahsilat ödeme hatırlatma gecikmiş', 'url' => route('operator.pocket', ['sekme' => 'para'])],
            ['label' => 'Bu ayın teslimine bak', 'words' => 'teslim eksik taahhüt söz', 'url' => route('operator.delivery')],
        ];
    }

    /**
     * Every sidebar screen and its tabs, by name (no database read).
     *
     * @return list<array{label: string, url: string}>
     */
    private static function pages(): array
    {
        $pages = [];
        foreach (DemoMenu::groups() as $group) {
            foreach ($group['items'] as $item) {
                foreach ([['label' => $item['label'], 'route' => $item['route'], 'params' => $item['params'] ?? []], ...($item['children'] ?? [])] as $entry) {
                    $pages[] = ['label' => (string) $entry['label'], 'url' => route($entry['route'], $entry['params'] ?? [])];
                }
            }
        }

        return $pages;
    }
}
