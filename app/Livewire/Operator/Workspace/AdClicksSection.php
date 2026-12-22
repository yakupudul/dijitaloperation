<?php

namespace App\Livewire\Operator\Workspace;

use App\Models\AdClickAddress;
use App\Models\Brand;
use App\Services\SiteAnalytics\AdClickReport;
use App\Services\SiteAnalytics\SiteAnalyticsReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Marka › Analiz › Reklam tıklamaları: Google ad clicks by the address they came from. The operator puts repeating
 * addresses on the block list and downloads their clicks for Google's click quality form. Nothing is written to Google
 * Ads from here; that step needs its own approval.
 */
final class AdClicksSection extends Component
{
    public const array SPANS = ['ay' => 'Bu ay', 'altmis' => 'Son 60 gün'];

    #[Locked]
    public int $brandId;

    public string $span = 'ay';

    /** @var list<string> */
    public array $selected = [];

    public string $message = '';

    public function mount(int $brandId): void
    {
        $this->brandId = $brandId;
        $this->selected = $this->proposed();
    }

    public function setSpan(string $span): void
    {
        $this->span = isset(self::SPANS[$span]) ? $span : 'ay';
        $this->message = '';
        $this->selected = $this->proposed();
    }

    public function decide(string $decision): void
    {
        abort_unless(in_array($decision, [AdClickAddress::BLOCK, AdClickAddress::LEAVE], true), 422);
        $known = array_column($this->report()['rows'], 'ip');
        $chosen = array_values(array_intersect($known, $this->selected));
        foreach ($chosen as $ip) {
            AdClickAddress::query()->updateOrCreate(['brand_id' => $this->brandId, 'ip' => $ip], ['decision' => $decision, 'user_id' => auth()->id()]);
        }
        $this->selected = [];
        $this->message = $chosen === [] ? '' : ($decision === AdClickAddress::BLOCK
            ? count($chosen).' adres engelleme listesine alındı. Google Ads\'e ayrı onayınla yazılır.'
            : count($chosen).' adrese dokunulmayacak.');
    }

    public function undo(string $ip): void
    {
        AdClickAddress::query()->where('brand_id', $this->brandId)->where('ip', $ip)->delete();
        $this->message = '';
    }

    /** The chosen addresses' clicks, else those on the block list, else the proposed ones. */
    public function evidence(AdClickReport $report): ?StreamedResponse
    {
        $brand = Brand::query()->findOrFail($this->brandId);
        $rows = collect($this->report()['rows']);
        $ips = $this->selected !== [] ? $this->selected : $rows->where('decision', AdClickAddress::BLOCK)->pluck('ip')->all();
        $lines = $report->evidence($brand, $ips !== [] ? $ips : $rows->where('propose', true)->pluck('ip')->all());
        if (count($lines) < 2) {
            $this->message = 'Dosyaya girecek şüpheli tıklama yok.';

            return null;
        }

        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $line) {
                fputcsv($out, array_map(self::cell(...), $line), ';', '"', '');
            }
            fclose($out);
        }, 'google-ads-gecersiz-tiklama-'.str($brand->name)->slug().'-'.now(SiteAnalyticsReport::TZ)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        $report = $this->report();

        return view('livewire.operator.workspace.ad-clicks-section', ['report' => $report, 'proposed' => count(array_filter($report['rows'], fn (array $row): bool => $row['propose'] && $row['decision'] === null))]);
    }

    /** Page addresses and click ids come from visitors; a spreadsheet must not read one as a formula. */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        $now = CarbonImmutable::now(SiteAnalyticsReport::TZ);
        $from = $this->span === 'altmis' ? $now->subDays((int) config('moxdop-site-analytics.ad_click_days', 60)) : $now->startOfMonth();

        return app(AdClickReport::class)->for(Brand::query()->findOrFail($this->brandId), $from);
    }

    /** @return list<string> */
    private function proposed(): array
    {
        return array_values(array_column(array_filter($this->report()['rows'], fn (array $row): bool => $row['propose'] && $row['decision'] === null), 'ip'));
    }
}
