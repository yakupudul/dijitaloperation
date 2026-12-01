<?php

namespace App\Livewire\Operator\Finance;

use App\Jobs\Finance\FinanceGmailSyncJob;
use App\Livewire\Operator\Concerns\FiltersByDateRange;
use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\FinanceDocument;
use App\Models\SalesLead;
use App\Services\Finance\BillingInfo;
use App\Services\Finance\CertificateReader;
use App\Services\Finance\CompanyProfile;
use App\Services\Finance\CustomerMailGuard;
use App\Services\Finance\FinanceBoard;
use App\Services\Finance\FinanceDocuments;
use App\Services\Finance\FinanceOutlook;
use App\Services\Finance\FinanceSettings;
use App\Services\Finance\GmailInvoices;
use App\Services\Finance\MissingAgreements;
use App\Services\Sales\Agreements;
use App\Services\Site\Analysis\SiteRange;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Finans (yakup 2026-11-12): the payments of the work on one screen. Bu ay: who owes what this month, what is late,
 * what is coming, what was spent, which papers are missing. Anlaşmalar: every job (a brand's or one outside the
 * panel) with how it is paid, what came in and what is left; the zam view. Giderler: expense documents and the
 * subscriptions they show. Faturalar: every paper by month, read from Gmail or uploaded, out as one ZIP.
 */
#[Layout('operator.layouts.app')]
#[Title('Finans')]
final class FinancePage extends Component
{
    use FiltersByDateRange;
    use WithFileUploads;

    /** Papers listed on one screen; a longer stretch says so and asks for a narrower one. */
    public const int LIST_LIMIT = 300;

    public const array TABS = ['bu-ay' => 'Özet', 'anlasmalar' => 'Anlaşmalar', 'giderler' => 'Giderler', 'faturalar' => 'Faturalar', 'bilgiler' => 'Fatura bilgileri'];

    #[Url(as: 'sekme', except: 'bu-ay')]
    public string $tab = 'bu-ay';

    /** An old link's month (Y-m): opens Özet on that month's days. */
    #[Url(as: 'ay', except: '')]
    public string $month = '';

    /** The days shown (Y-m-d). Both empty: Özet shows this month, Giderler and Faturalar tüm zamanlar. */
    #[Url(as: 'bas', except: '')]
    public string $from = '';

    #[Url(as: 'bit', except: '')]
    public string $to = '';

    #[Url(as: 'gorunum', except: 'isler')]
    public string $view = 'isler';

    #[Url(as: 'durum', except: 'active')]
    public string $show = 'active';

    #[Url(as: 'tur', except: '')]
    public string $direction = '';

    /** The payment row opened for a part payment, a reminder or an invoice. */
    public int $openRow = 0;

    public string $rowPanel = '';

    /** @var array{amount: string, on: string, vat: string} */
    public array $pay = ['amount' => '', 'on' => '', 'vat' => 'auto'];

    /** The job form: 0 = closed, -1 = new, else the agreement edited. */
    public int $jobId = 0;

    /** @var array<string, mixed> */
    public array $job = [];

    /** The job whose rows are shown. */
    public int $openJob = 0;

    /** The document edited. */
    public int $docId = 0;

    /** @var array<string, mixed> */
    public array $doc = [];

    public bool $addingExpense = false;

    /** @var array<int, mixed> */
    public array $files = [];

    /** Where the files being uploaded go: '' = let the system say, out, in; and the row they were dropped on. */
    public string $uploadAs = '';

    public int $uploadRow = 0;

    /** @var array{own_tax_no: string, inflation: string, vat: string} */
    public array $settings = ['own_tax_no' => '', 'inflation' => '', 'vat' => '20'];

    /** Fatura bilgileri: the brand whose billing form is open (a to-do's link opens it straight away). */
    #[Url(as: 'marka', except: 0)]
    public int $billingBrand = 0;

    /** @var array<string, string> */
    public array $company = [];

    /** @var array<string, string> */
    public array $billing = [];

    /** A vergi levhası being uploaded for our company or for the open brand. */
    public $companyCertificate = null;

    public $billingCertificate = null;

    /** The brand whose "Bilgi iste" text is open. */
    public int $billingAsk = 0;

    public string $message = '';

    public function mount(FinanceSettings $settings): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
        $this->check();
        $all = $settings->all();
        $this->loadCompany();
        if ($this->billingBrand > 0) {
            $this->tab = 'bilgiler';
            $this->editBilling($this->billingBrand);
        }
        $this->settings = ['own_tax_no' => $all['own_tax_no'], 'inflation' => $all['inflation'] > 0 ? rtrim(rtrim(number_format($all['inflation'], 1, ',', ''), '0'), ',') : '', 'vat' => (string) $all['vat']];
    }

    public function updated(string $name): void
    {
        $this->check();
        if ($name === 'files') {
            $this->upload();
        }
    }

    /** ‹ › beside the picker on Özet: the same stretch one month (or one stretch) earlier or later. */
    public function shift(int $by): void
    {
        [$from, $to] = $this->overviewDays();
        if ($from->day === 1 && $to->isSameDay($to->endOfMonth())) {
            $months = (int) $from->diffInMonths($to->addDay());
            $from = $from->addMonthsNoOverflow($by * max(1, $months));
            $to = $from->addMonthsNoOverflow(max(1, $months))->subDay();
        } else {
            $days = (int) $from->diffInDays($to) + 1;
            [$from, $to] = [$from->addDays($by * $days), $to->addDays($by * $days)];
        }
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
        $this->closeRow();
    }

    // ── Payments ──

    public function paid(int $paymentId, Agreements $agreements): void
    {
        $payment = AgreementPayment::query()->with('agreement.brand')->findOrFail($paymentId);
        $agreements->markPaid($payment);
        $this->closeRow();
        $this->say($payment->agreement->payer().' · '.$payment->title().': ödendi.');
    }

    public function unpaid(int $paymentId, Agreements $agreements): void
    {
        $payment = AgreementPayment::query()->with('agreement.brand')->findOrFail($paymentId);
        $agreements->unpay($payment);
        $this->say($payment->agreement->payer().' · '.$payment->title().': geri alındı, açık.');
    }

    public function openPanel(int $paymentId, string $panel): void
    {
        if ($this->openRow === $paymentId && $this->rowPanel === $panel) {
            $this->closeRow();

            return;
        }
        $this->openRow = $paymentId;
        $this->rowPanel = in_array($panel, ['pay', 'remind', 'invoice'], true) ? $panel : '';
        $this->pay = ['amount' => '', 'on' => CarbonImmutable::now(Agreements::TZ)->toDateString(), 'vat' => 'auto'];
        $this->uploadRow = $panel === 'invoice' ? $paymentId : 0;
        $this->uploadAs = $panel === 'invoice' ? FinanceDocument::OUT : '';
    }

    /** "Gönderdim" under a reminder: the row keeps how many reminders went and when, so the next text is one step plainer. */
    public function nudged(int $paymentId): void
    {
        abort_unless((bool) auth()->user()?->hasRole(Roles::ADMIN), 403);
        $payment = AgreementPayment::query()->find($paymentId);
        if ($payment === null || $payment->open() <= 0) {
            return;
        }
        $payment->forceFill(['nudges' => min(9, (int) $payment->nudges + 1), 'nudged_at' => now()])->save();
        $this->closeRow();
    }

    public function closeRow(): void
    {
        $this->openRow = 0;
        $this->rowPanel = '';
        $this->uploadRow = 0;
        $this->uploadAs = '';
    }

    /** Money came in for the opened row's job, whatever the amount: it fills the open rows from the oldest. */
    public function receive(Agreements $agreements, FinanceBoard $board): void
    {
        $payment = AgreementPayment::query()->with('agreement.brand')->findOrFail($this->openRow);
        $amount = (float) str_replace(',', '.', str_replace('.', '', preg_replace('/[^\d,.]/', '', $this->pay['amount'])));
        if ($amount <= 0) {
            throw ValidationException::withMessages(['pay.amount' => 'Gelen tutarı yaz.']);
        }
        $net = $board->net($payment->agreement, $amount, ['yes' => true, 'no' => false][$this->pay['vat']] ?? null);
        $result = $agreements->receive($payment->agreement, $net['net'], $this->pay['on'] ?: null);
        $agreement = $payment->agreement->fresh('payments');
        $left = $agreement->remaining();
        $this->closeRow();
        $this->say($agreement->payer().': '.$this->tl($net['net']).($net['with_vat'] ? ' (KDV ayrıldı)' : '').' işlendi.'
            .($left !== null ? ' Kalan '.$this->tl($left).'.' : '').($result['left'] > 0 ? ' '.$this->tl($result['left']).' yerleşecek açık satır bulamadı.' : ''));
    }

    /** A dekont that came over WhatsApp: the payment it points at is filled with its amount. */
    public function applyReceipt(int $docId, Agreements $agreements, FinanceBoard $board): void
    {
        $doc = FinanceDocument::query()->where('direction', FinanceDocument::RECEIPT)->with('agreement.brand')->findOrFail($docId);
        if ($doc->agreement === null || $doc->amount === null) {
            $this->editDoc($docId);

            return;
        }
        $net = $board->net($doc->agreement, (float) $doc->amount);
        $agreements->receive($doc->agreement, $net['net'], $doc->doc_date?->toDateString(), 'Dekont');
        $doc->forceFill(['status' => 'filed'])->save();
        $left = $doc->agreement->fresh('payments')->remaining();
        $this->say($doc->agreement->payer().': '.$this->tl($net['net']).' dekonttan işlendi.'.($left !== null ? ' Kalan '.$this->tl($left).'.' : ''));
    }

    // ── Jobs ──

    public function newJob(?int $brandId = null): void
    {
        $this->jobId = -1;
        $this->job = ['brand_id' => $brandId ? (string) $brandId : '', 'party' => '', 'party_phone' => '', 'title' => '', 'kind' => 'monthly', 'fee' => '', 'term_months' => '6',
            'starts_on' => CarbonImmutable::now(Agreements::TZ)->toDateString(), 'due_day' => (string) min(28, CarbonImmutable::now(Agreements::TZ)->day), 'plan' => 'auto',
            'installments' => [['due_on' => CarbonImmutable::now(Agreements::TZ)->toDateString(), 'amount' => '']], 'services' => [], 'tax_no' => '', 'note' => '', 'fee_since' => '', 'no_invoice' => false, 'next_fee' => '', 'next_fee_when' => ''];
        $this->tab = 'anlasmalar';
    }

    public function editJob(int $id): void
    {
        $a = Agreement::query()->with('payments')->findOrFail($id);
        $this->jobId = $a->id;
        $this->job = ['brand_id' => (string) ($a->brand_id ?? ''), 'party' => (string) $a->party, 'party_phone' => (string) $a->party_phone, 'title' => (string) $a->title, 'kind' => $a->kind,
            'fee' => (string) $a->fee, 'term_months' => (string) ($a->term_months ?? '6'), 'starts_on' => (string) $a->starts_on?->toDateString(), 'due_day' => (string) $a->due_day, 'plan' => $a->plan ?: 'auto',
            'installments' => $a->payments->filter(fn (AgreementPayment $p): bool => $p->paid_on === null && (int) $p->paid_amount === 0)
                ->map(fn (AgreementPayment $p): array => ['due_on' => $p->due_on->toDateString(), 'amount' => (string) $p->amount, 'label' => (string) $p->label])->values()->all(),
            'services' => (array) $a->services, 'tax_no' => (string) $a->tax_no, 'note' => (string) $a->note, 'fee_since' => '', 'no_invoice' => (bool) $a->no_invoice, 'next_fee' => (string) ($a->next_fee ?? ''), 'next_fee_when' => (string) $a->next_fee_when];
    }

    public function addInstallment(): void
    {
        $last = collect($this->job['installments'] ?? [])->last();
        $next = filled($last['due_on'] ?? null) ? rescue(fn (): string => CarbonImmutable::parse($last['due_on'])->addMonth()->toDateString(), '', false) : '';
        $this->job['installments'][] = ['due_on' => $next, 'amount' => (string) ($last['amount'] ?? '')];
    }

    public function removeInstallment(int $i): void
    {
        $rows = (array) ($this->job['installments'] ?? []);
        unset($rows[$i]);
        $this->job['installments'] = array_values($rows);
    }

    public function saveJob(Agreements $agreements): void
    {
        if ($this->jobId === 0) {
            return;
        }
        $data = $this->job + ['kind' => 'one_time'];
        $brand = filled($data['brand_id'] ?? null) ? Brand::query()->find((int) $data['brand_id']) : null;
        try {
            if ($this->jobId > 0) {
                $agreement = $agreements->update(Agreement::query()->findOrFail($this->jobId), $data);
            } else {
                $agreement = $agreements->start($brand, $data + ['beside' => in_array($data['kind'], Agreements::BESIDE_KINDS, true)], auth()->user());
            }
        } catch (ValidationException $error) {
            $this->setErrorBag(collect($error->errors())->mapWithKeys(fn (array $m, string $k): array => ['job.'.$k => $m])->all());

            return;
        }
        $this->jobId = 0;
        $this->openJob = $agreement->id;
        $this->say($agreement->name().' kaydedildi: '.$agreement->feeLabel().'.');
    }

    public function setJobStatus(int $id, string $status, Agreements $agreements): void
    {
        $agreement = Agreement::query()->findOrFail($id);
        $agreements->setStatus($agreement, $status);
        $this->say($agreement->name().': '.mb_strtolower($agreement->fresh()->statusLabel()).'.');
    }

    public function toggleJob(int $id): void
    {
        $this->openJob = $this->openJob === $id ? 0 : $id;
    }

    // ── Documents ──

    /** The chosen files are kept, read and filed; what could not be filed waits under "Bakılacak belgeler". */
    public function upload(): void
    {
        $documents = app(FinanceDocuments::class);
        $row = $this->uploadRow > 0 ? AgreementPayment::query()->find($this->uploadRow) : null;
        $kept = 0;
        $errors = [];
        foreach ($this->files as $file) {
            try {
                $hint = array_filter(['direction' => $this->uploadAs ?: null, 'user_id' => auth()->id(), 'agreement_id' => $row?->agreement_id, 'payment_id' => $row?->id]);
                $docs = $documents->keep((string) file_get_contents($file->getRealPath()), $file->getClientOriginalName(), (string) $file->getMimeType(), $hint);
                foreach ($docs as $doc) {
                    if ($row !== null) {
                        $doc->forceFill(['agreement_id' => $row->agreement_id, 'payment_id' => $row->id, 'brand_id' => $row->agreement?->brand_id, 'direction' => FinanceDocument::OUT, 'status' => 'filed'])->save();
                    }
                    $kept++;
                }
            } catch (ValidationException $error) {
                $errors[] = $file->getClientOriginalName().': '.collect($error->errors())->flatten()->first();
            } catch (Throwable $error) {
                report($error);
                $errors[] = $file->getClientOriginalName().': okunamadı.';
            }
        }
        $this->files = [];
        if ($row !== null) {
            $this->closeRow();
        }
        $this->say(trim(($kept > 0 ? $kept.' belge alındı.' : '').' '.implode(' ', $errors)), $errors === [] ? 'success' : 'error');
    }

    public function editDoc(int $id): void
    {
        $d = FinanceDocument::query()->findOrFail($id);
        $this->docId = $d->id;
        $this->addingExpense = false;
        $this->doc = ['direction' => $d->direction, 'counterparty' => (string) $d->counterparty, 'counterparty_tax_no' => (string) $d->counterparty_tax_no, 'doc_no' => (string) $d->doc_no,
            'doc_date' => (string) $d->doc_date?->toDateString(), 'amount' => $d->amount !== null ? number_format((float) $d->amount, 2, ',', '') : '', 'currency' => $d->currency,
            'category' => (string) ($d->category ?? 'diger'), 'agreement_id' => (string) ($d->agreement_id ?? ''), 'brand_id' => (string) ($d->brand_id ?? ''), 'rebill' => (bool) $d->rebill, 'note' => (string) $d->note];
    }

    public function newExpense(): void
    {
        $this->docId = 0;
        $this->addingExpense = true;
        $this->doc = ['direction' => FinanceDocument::IN, 'counterparty' => '', 'doc_no' => '', 'doc_date' => CarbonImmutable::now(Agreements::TZ)->toDateString(), 'amount' => '', 'currency' => 'TRY',
            'category' => 'yazilim', 'agreement_id' => '', 'brand_id' => '', 'rebill' => false, 'note' => '', 'counterparty_tax_no' => ''];
        $this->tab = 'giderler';
    }

    public function saveDoc(FinanceDocuments $documents): void
    {
        try {
            if ($this->addingExpense) {
                $documents->manual($this->doc, auth()->id());
            } else {
                $documents->update(FinanceDocument::query()->findOrFail($this->docId), $this->doc);
            }
        } catch (ValidationException $error) {
            $this->setErrorBag(collect($error->errors())->mapWithKeys(fn (array $m, string $k): array => ['doc.'.$k => $m])->all());

            return;
        }
        $this->docId = 0;
        $this->addingExpense = false;
        $this->say('Belge kaydedildi.');
    }

    public function closeDoc(): void
    {
        $this->docId = 0;
        $this->addingExpense = false;
        $this->jobId = 0;
    }

    /** "Yerinde": what the system read and where it filed the document is right. */
    public function fileDoc(int $id, FinanceDocuments $documents): void
    {
        $documents->update(FinanceDocument::query()->findOrFail($id), []);
        $this->say('Belge yerinde.');
    }

    public function ignoreDoc(int $id): void
    {
        FinanceDocument::query()->whereKey($id)->update(['status' => 'ignored']);
        $this->say('Belge listeden çıkarıldı (dosya durur; Faturalar › Yok sayılanlar\'dan geri alınır).');
    }

    public function restoreDoc(int $id): void
    {
        FinanceDocument::query()->whereKey($id)->where('status', 'ignored')->get()
            ->reject(fn (FinanceDocument $d): bool => filled(data_get($d->meta, 'reason')))
            ->each(fn (FinanceDocument $d) => $d->update(['status' => 'new']));
    }

    public function deleteDoc(int $id, FinanceDocuments $documents): void
    {
        $doc = FinanceDocument::query()->findOrFail($id);
        // Only what the operator put in by hand is deleted here; what came from Gmail or WhatsApp is set aside instead.
        abort_unless(in_array($doc->source, ['manual', 'upload'], true), 422);
        $documents->delete($doc);
        $this->docId = 0;
        $this->say('Belge silindi.');
    }

    /** An expense paid for a customer becomes a one-time job of that customer, to be asked back. */
    public function rebill(int $id, Agreements $agreements): void
    {
        $doc = FinanceDocument::query()->with('brand')->where('direction', FinanceDocument::IN)->findOrFail($id);
        if ($doc->brand === null || $doc->amount === null || $doc->currency !== 'TRY') {
            $this->say('Önce belgeyi aç: müşteriyi seç, tutarı ₺ olarak yaz.', 'error');

            return;
        }
        $agreement = $agreements->start($doc->brand, ['kind' => 'one_time', 'fee' => (int) round((float) $doc->amount / app(FinanceSettings::class)->vatFactor()),
            'starts_on' => CarbonImmutable::now(Agreements::TZ)->toDateString(), 'title' => mb_substr((string) $doc->counterparty.' yansıtma', 0, 160), 'beside' => true,
            'note' => 'Müşteri adına ödenen gider: '.$doc->counterparty.' '.$doc->amountLabel().' ('.$doc->doc_date?->format('d.m.Y').')'], auth()->user());
        $doc->forceFill(['rebilled_agreement_id' => $agreement->id])->save();
        $this->say($doc->brand->name.' için '.$agreement->feeLabel().' + KDV alacak açıldı.');
    }

    // ── Gmail and settings ──

    public function syncGmail(GmailInvoices $gmail): void
    {
        if (! $gmail->linked()) {
            $this->say('Önce Gmail\'i bağla.', 'error');

            return;
        }
        FinanceGmailSyncJob::dispatch();
        $this->say('Gmail okunuyor; yeni faturalar birkaç dakika içinde burada görünür.');
    }

    public function rereadGmail(GmailInvoices $gmail): void
    {
        $gmail->restart();
        $this->syncGmail($gmail);
    }

    public function saveSettings(FinanceSettings $settings): void
    {
        $settings->put(['inflation' => (float) str_replace(',', '.', $this->settings['inflation']), 'vat' => (int) $this->settings['vat']]);
        $this->say('Ayarlar kaydedildi.');
    }

    // ── Fatura bilgileri ──

    public function saveCompany(CompanyProfile $profile): void
    {
        try {
            $profile->save($this->company);
        } catch (ValidationException $error) {
            $this->setErrorBag(collect($error->errors())->mapWithKeys(fn (array $m, string $k): array => ['company.'.$k => $m])->all());

            return;
        }
        $this->resetValidation();
        $this->loadCompany();
        app(BillingInfo::class)->sync();
        $missing = $profile->missing();
        $this->say('Şirket bilgileri kaydedildi.'.($missing !== [] ? ' Eksik: '.implode(', ', $missing).'.' : ''));
    }

    public function updatedCompanyCertificate(CompanyProfile $profile): void
    {
        try {
            $this->validate(['companyCertificate' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp']], [], ['companyCertificate' => 'vergi levhası']);
            $profile->keepCertificate($this->companyCertificate);
            $read = $this->readCertificate($this->companyCertificate);
        } catch (ValidationException $error) {
            $this->companyCertificate = null;
            $this->say((string) collect($error->errors())->flatten()->first(), 'error');

            return;
        }
        $this->companyCertificate = null;
        $this->loadCompany();
        $filled = $this->fillEmpty($this->company, ['title' => 'title', 'tax_office' => 'tax_office', 'tax_no' => 'tax_no'], $read);
        app(BillingInfo::class)->sync();
        $this->say('Vergi levhası kaydedildi.'.($filled !== [] ? ' Levhadan okunan '.implode(', ', $filled).' alanlara yazıldı; kontrol edip Kaydet\'e bas.' : ''));
    }

    public function editBilling(int $brandId): void
    {
        $brand = Brand::query()->with('customer')->find($brandId);
        if ($brand === null) {
            $this->billingBrand = 0;

            return;
        }
        $this->resetValidation();
        $this->billingBrand = $brand->id;
        $this->billing = app(BillingInfo::class)->form($brand);
        $this->tab = 'bilgiler';
    }

    public function closeBilling(): void
    {
        $this->billingBrand = 0;
        $this->billing = [];
        $this->resetValidation();
    }

    public function saveBilling(BillingInfo $billing): void
    {
        $brand = Brand::query()->with('customer')->findOrFail($this->billingBrand);
        try {
            $billing->save($brand, $this->billing);
        } catch (ValidationException $error) {
            $this->setErrorBag(collect($error->errors())->mapWithKeys(fn (array $m, string $k): array => ['billing.'.$k => $m])->all());

            return;
        }
        $missing = BillingInfo::missingOf($brand->fresh('customer')->customer);
        $this->closeBilling();
        $this->say($brand->name.': fatura bilgileri kaydedildi.'.($missing !== [] ? ' Eksik: '.implode(', ', $missing).'.' : ''));
    }

    public function updatedBillingCertificate(BillingInfo $billing): void
    {
        $brand = Brand::query()->with('customer')->find($this->billingBrand);
        try {
            abort_if($brand === null, 404);
            $this->validate(['billingCertificate' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp']], [], ['billingCertificate' => 'vergi levhası']);
            $billing->keepCertificate($brand, $this->billingCertificate);
            $read = $this->readCertificate($this->billingCertificate);
        } catch (ValidationException $error) {
            $this->billingCertificate = null;
            $this->say((string) collect($error->errors())->flatten()->first(), 'error');

            return;
        }
        $this->billingCertificate = null;
        $filled = $this->fillEmpty($this->billing, ['title' => 'legal_name', 'tax_office' => 'tax_office', 'tax_no' => 'tax_no'], $read);
        $this->say($brand->name.': vergi levhası kaydedildi.'.($filled !== []
            ? ' Levhadan okunan '.implode(', ', $filled).' alanlara yazıldı; kontrol edip Kaydet\'e bas.'
            : ' Dosyadan bilgi okunamadı (fotoğraf ya da tarama olabilir); unvan, vergi no ve daireyi levhadan yaz.'));
    }

    /** "Bilgi iste": the ready WhatsApp text for a brand whose billing details are missing; the operator sends it. */
    public function askBilling(int $brandId): void
    {
        $this->billingAsk = $this->billingAsk === $brandId ? 0 : $brandId;
    }

    /** @return array{title: ?string, tax_office: ?string, tax_no: ?string} */
    private function readCertificate(mixed $file): array
    {
        try {
            return app(CertificateReader::class)->read((string) file_get_contents($file->getRealPath()), (string) $file->getMimeType());
        } catch (Throwable) {
            return ['title' => null, 'tax_office' => null, 'tax_no' => null];
        }
    }

    /**
     * What the levha gave goes only into empty form fields.
     *
     * @param  array<string, string>  $form
     * @param  array<string, string>  $map  read key => form key
     * @param  array<string, ?string>  $read
     * @return list<string> labels of what was filled
     */
    private function fillEmpty(array &$form, array $map, array $read): array
    {
        $labels = ['title' => 'unvan', 'tax_office' => 'vergi dairesi', 'tax_no' => 'vergi no'];
        $filled = [];
        foreach ($map as $from => $to) {
            if (filled($read[$from] ?? null) && blank($form[$to] ?? null)) {
                $form[$to] = (string) $read[$from];
                $filled[] = $labels[$from];
            }
        }

        return $filled;
    }

    public function setCustomerMail(bool $on, CustomerMailGuard $guard): void
    {
        $guard->set($on);
        $this->say($on ? 'Müşterilere e-posta gönderimi açıldı.' : 'Müşterilere e-posta gönderimi kapalı: sistem hiçbir müşteri adresine e-posta göndermez.');
    }

    private function loadCompany(): void
    {
        $all = app(CompanyProfile::class)->all();
        $this->company = collect($all)->except('certificate')->map(fn ($v): string => (string) $v)->all();
        $this->company['iban'] = CompanyProfile::formatIban($this->company['iban']);
    }

    public function render(FinanceBoard $board, GmailInvoices $gmail): View
    {
        $month = $this->monthDate();
        $data = ['tabs' => self::TABS, 'monthDate' => $month, 'isThisMonth' => $this->month === '', 'tlf' => fn (int|float $v): string => $this->tl($v)];
        $data['maxDay'] = CarbonImmutable::now(Agreements::TZ)->addYear()->endOfYear()->toDateString();
        $data['fresh'] = FinanceDocument::query()->where('status', 'new')->where('direction', '!=', FinanceDocument::RECEIPT)->count();
        $data['missingAgreements'] = in_array($this->tab, ['bu-ay', 'anlasmalar'], true) ? app(MissingAgreements::class)->brands() : collect();
        $data['billingGaps'] = $this->tab === 'bu-ay' ? app(BillingInfo::class)->gaps() : collect();
        $data['companyMissing'] = in_array($this->tab, ['bu-ay', 'bilgiler'], true) ? app(CompanyProfile::class)->missing() : [];
        if ($this->tab === 'bu-ay') {
            [$from, $to] = $this->overviewDays();
            $data['board'] = $board->period($from, $to);
            $data['dateRange'] = new SiteRange(28, $from->toDateString(), $to->toDateString());
            $data['rangeCaption'] = $this->caption($from, $to);
            $data['periodName'] = $this->periodName($from, $to);
            $data['openPayment'] = $this->openRow > 0 ? AgreementPayment::query()->with('agreement.brand')->find($this->openRow) : null;
            $data['reminder'] = $data['openPayment'] !== null && $this->rowPanel === 'remind'
                ? ['text' => $board->reminderText($data['openPayment']), 'phone' => $board->phoneOf($data['openPayment']->agreement), 'step' => $board->reminderStep($data['openPayment']),
                    'sent' => (int) $data['openPayment']->nudges, 'last' => $data['openPayment']->nudged_at, 'late' => $data['openPayment']->daysLate()] : null;
            $data['invoiceSheet'] = $data['openPayment'] !== null && $this->rowPanel === 'invoice' ? app(BillingInfo::class)->invoiceSheet($data['openPayment']) : null;
        } elseif ($this->tab === 'bilgiler') {
            $profile = app(CompanyProfile::class);
            $data['companyAll'] = $profile->all();
            $data['companySheet'] = $profile->sheet();
            $data['billingRows'] = app(BillingInfo::class)->rows();
            $data['customerMail'] = app(CustomerMailGuard::class)->allowed();
            $askBrand = $this->billingAsk > 0 ? Brand::query()->with('customer')->find($this->billingAsk) : null;
            $data['billingRequest'] = $askBrand !== null ? app(BillingInfo::class)->request($askBrand) + ['brand_id' => $askBrand->id] : null;
            $data['billingEditing'] = $this->billingBrand > 0 ? Brand::query()->with('customer')->find($this->billingBrand) : null;
        } elseif ($this->tab === 'anlasmalar') {
            $outlook = app(FinanceOutlook::class);
            $data['jobs'] = $this->view === 'isler' ? $board->jobs($this->show) : collect();
            $data['profit'] = $this->view === 'kar' ? $outlook->profit() : null;
            $data['cash'] = $this->view === 'nakit' ? $outlook->cash() : null;
            $data['vatAside'] = $this->view === 'nakit' ? $outlook->vatAside() : null;
            $data['raises'] = $this->view === 'zam' ? $board->raises() : null;
            if ($data['raises'] !== null) {
                $data['raises']['rows'] = $data['raises']['rows']->map(fn (array $r): array => $r + ['text' => $r['due'] ? $outlook->raiseText($r) : null, 'phone' => $r['due'] ? $board->phoneOf($r['agreement']) : null]);
            }
            $data['brands'] = $this->jobId !== 0 ? Brand::query()->orderBy('name')->get(['id', 'name']) : collect();
            $data['services'] = SalesLead::SERVICES;
        } else {
            // Papers are shown for any stretch of days, or for all time (yakup 2026-11-13: "tüm zamanları görebilmeliyim").
            $range = $this->paperRange();
            $window = $range?->window(CarbonImmutable::parse(self::dateFilterToday()));
            [$from, $to] = [$window['start'] ?? null, $window['end'] ?? null];
            $data['dateRange'] = $range;
            $data['rangeLabel'] = $range === null ? 'Tüm zamanlar' : SiteRange::format($from, $to);
            $data['rangeQuery'] = array_filter(['bas' => $from, 'bit' => $to]);
            $docs = FinanceDocument::query()->with('agreement.brand:id,name', 'brand:id,name')
                ->when($from !== null, fn ($q) => $q->whereDate('doc_date', '>=', $from))->when($to !== null, fn ($q) => $q->whereDate('doc_date', '<=', $to));
            if ($this->tab === 'giderler') {
                $data['docs'] = $docs->where('direction', FinanceDocument::IN)->where('status', '!=', 'ignored')->orderByDesc('doc_date')->orderByDesc('id')->limit(self::LIST_LIMIT + 1)->get();
                $data['subscriptions'] = $board->subscriptions();
                $data['spend'] = $board->spendBetween($from, $to);
            } else {
                $data['ignored'] = $this->direction === 'yok';
                $data['docs'] = $docs->when($this->direction === 'yok', fn ($q) => $q->where('status', 'ignored')->whereNull('meta->reason'), fn ($q) => $q->where('status', '!=', 'ignored'))
                    ->when(isset(FinanceDocument::DIRECTIONS[$this->direction]), fn ($q) => $q->where('direction', $this->direction))->orderByDesc('doc_date')->orderByDesc('id')->limit(self::LIST_LIMIT + 1)->get();
                $data['gmail'] = $gmail->state() + ['connect' => $gmail->connectUrl()];
            }
            $data['more'] = $data['docs']->count() > self::LIST_LIMIT;
            $data['docs'] = $data['docs']->take(self::LIST_LIMIT);
            $data['waiting'] = FinanceDocument::query()->with('agreement.brand:id,name', 'brand:id,name')->where('status', 'new')->where('direction', '!=', FinanceDocument::RECEIPT)
                ->when($this->tab === 'giderler', fn ($q) => $q->where('direction', FinanceDocument::IN))->orderByDesc('id')->limit(40)->get();
        }
        if ($this->docId > 0 || $this->addingExpense) {
            $data['agreementOptions'] = Agreement::query()->with('brand:id,name')->orderByRaw("case when status = 'active' then 0 else 1 end")->orderByDesc('id')->limit(300)->get();
            $data['brandOptions'] = Brand::query()->orderBy('name')->get(['id', 'name']);
            $data['editing'] = $this->docId > 0 ? FinanceDocument::query()->find($this->docId) : null;
        }

        return view('livewire.operator.finance.finance-page', $data);
    }

    /**
     * "Uygula" in the date picker. Unlike the data screens a stretch here may be as long as the papers go back (years),
     * so the days are kept as chosen; 0 without days = tüm zamanlar.
     */
    public function setRange(int $days, string $start = '', string $end = '', string $compare = ''): void
    {
        $day = fn (string $v): ?CarbonImmutable => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? rescue(fn () => CarbonImmutable::parse($v), null, false) : null;
        [$a, $b] = [$day($start), $day($end)];
        $today = CarbonImmutable::parse(self::dateFilterToday());
        if ($a !== null && $b !== null) {
            [$a, $b] = $a->gt($b) ? [$b, $a] : [$a, $b];
        } elseif ($days > 0) {
            [$a, $b] = [$today->subDays(min($days, 3660) - 1), $today];
        }
        $this->from = $a?->toDateString() ?? '';
        $this->to = $b?->toDateString() ?? '';
        $this->closeDoc();
    }

    /** The stretch of days as the picker's range; null = tüm zamanlar. */
    private function paperRange(): ?SiteRange
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) !== 1 || $this->from > $this->to) {
            return null;
        }
        $days = (int) CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) + 1;
        if ($this->to === self::dateFilterToday() && array_key_exists($days, SiteRange::PRESETS)) {
            return new SiteRange($days);
        }

        return new SiteRange($days, $this->from, $this->to);
    }

    /** Özet's days: the chosen stretch, an old link's month, else this month. */
    private function overviewDays(): array
    {
        $day = fn (string $v): ?CarbonImmutable => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? rescue(fn () => CarbonImmutable::parse($v, Agreements::TZ), null, false) : null;
        [$from, $to] = [$day($this->from), $day($this->to)];
        if ($from !== null && $to !== null && $from->lte($to)) {
            return [$from->startOfDay(), $to->startOfDay()];
        }
        $month = $this->monthDate();

        return [$month->startOfMonth(), $month->endOfMonth()->startOfDay()];
    }

    /** The small line in the picker: Bu ay, Geçen ay, Gelecek ay, Bu yıl or the month's name; null = the picker says. */
    private function caption(CarbonImmutable $from, CarbonImmutable $to): ?string
    {
        $now = CarbonImmutable::now(Agreements::TZ);
        if ($from->day === 1 && $to->isSameDay($to->endOfMonth()) && $from->isSameMonth($to)) {
            return match ($from->format('Y-m')) {
                $now->format('Y-m') => 'Bu ay',
                $now->subMonthNoOverflow()->format('Y-m') => 'Geçen ay',
                $now->addMonthNoOverflow()->format('Y-m') => 'Gelecek ay',
                default => 'Ay',
            };
        }
        if ($from->isSameDay($now->startOfYear()) && ($to->isSameDay($now->endOfYear()) || $to->isSameDay($now))) {
            return 'Bu yıl';
        }

        return null;
    }

    /** "Kasım'da", "bu dönemde": the words the totals are said with. */
    private function periodName(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->day === 1 && $to->isSameDay($to->endOfMonth()) && $from->isSameMonth($to)) {
            $name = $from->locale('tr')->isoFormat('MMMM');
            $last = mb_substr($name, -1);
            $suffix = in_array($last, ['k', 'p', 't', 'ç', 'ş', 's', 'h', 'f'], true) ? 'ta' : 'da';
            preg_match('/[aıoueiöü](?=[^aıoueiöü]*$)/u', mb_strtolower($name), $m);
            $front = isset($m[0]) && in_array($m[0], ['e', 'i', 'ö', 'ü'], true);
            $suffix = $front ? str_replace('a', 'e', $suffix) : $suffix;

            return $from->year !== CarbonImmutable::now(Agreements::TZ)->year ? $name.' '.$from->year.' içinde' : $name.'\''.$suffix;
        }

        return 'Bu dönemde';
    }

    private function monthDate(): CarbonImmutable
    {
        return $this->month !== '' ? CarbonImmutable::parse($this->month.'-01', Agreements::TZ) : CarbonImmutable::now(Agreements::TZ)->startOfMonth();
    }

    private function check(): void
    {
        if (! isset(self::TABS[$this->tab])) {
            $this->tab = 'bu-ay';
        }
        if ($this->month !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) !== 1) {
            $this->month = '';
        }
        $this->view = in_array($this->view, ['zam', 'kar', 'nakit'], true) ? $this->view : 'isler';
        $this->show = $this->show === 'ended' ? 'ended' : 'active';
    }

    private function tl(int|float $v): string
    {
        return number_format((float) $v, 0, ',', '.').' ₺';
    }

    private function say(string $message, string $tone = 'success'): void
    {
        $this->message = $message;
        $this->dispatch('operator-notice', message: $message, tone: $tone);
    }
}
