<?php

namespace App\Console\Commands;

use App\Services\Operations\UsageLedger;
use App\Services\Retention\DataRetentionService;
use Illuminate\Console\Command;

/**
 * moxdop:retention — monthly lean-data job (MoxDOP v2): daily facts 16 months (older rolled into monthly rows, then
 * deleted), query daily facts 16 months (monthly form = query_sources, kept 24 months), raw payloads 90 days (latest
 * HTML kept), telemetry windows, closed suggestions 12 months. Dry run unless --apply.
 */
final class DataRetentionCommand extends Command
{
    protected $signature = 'moxdop:retention {--apply : Değişiklikleri uygula (varsayılan: yalnız sayar)} {--daily : Yalnız her gün büyüyenler: ham kopyalar, telemetri, AI metin kopyaları, eski WordPress kopyaları}';

    protected $description = 'Veri saklama: 16 aydan eski günlük verileri aylığa çevirip siler, sorgu kaynaklarını 24 ay tutar, ham kopyaları, telemetriyi ve 12 aydan eski kapalı önerileri temizler.';

    public function handle(DataRetentionService $retention): int
    {
        if (! config('moxdop-retention.enabled', true)) {
            $this->info('Veri saklama işi kapalı (MOXDOP_RETENTION_ENABLED=false).');

            return self::SUCCESS;
        }
        $dryRun = ! $this->option('apply');
        if ($this->option('daily')) {
            $result = $retention->runDaily($dryRun);
            if (! $dryRun) {
                app(UsageLedger::class)->prune();
            }
            $this->info(sprintf('%sHam kopya: %d · telemetri: %d · AI girdi metni: %d · AI işi kopyası: %d · eski WordPress kopyası: %d · site ziyareti: %d.', $dryRun ? '[deneme] ' : '',
                $result['raw_objects'], array_sum($result['telemetry']), $result['ai_run_inputs'], $result['ai_copies'], array_sum($result['cms_versions']), array_sum($result['site_visits'])));

            return self::SUCCESS;
        }
        $result = $retention->run($dryRun);
        $this->info(sprintf(
            '%sGünlük veri sınırı: %s · ham kopya: %d · telemetri: %d · aylığa çevrilen günlük satır: %d (%d aylık satır) · silinen sorgu günlük satırı: %d · silinen sorgu kaynağı: %d · silinen kapalı öneri: %d · silinen AI girdi metni: %d.',
            $dryRun ? '[deneme] ' : '',
            $retention->dailyCutoff()->toDateString(),
            $result['raw_objects'],
            array_sum($result['telemetry']),
            $result['rolled_rows'],
            $result['rollup_rows'],
            array_sum($result['query_daily_rows']),
            $result['query_source_rows'],
            $result['closed_suggestions'],
            $result['ai_run_inputs'],
        ));
        foreach (array_filter([...$result['telemetry'], ...$result['query_daily_rows']]) as $table => $count) {
            $this->line("  {$table}: {$count}");
        }
        if ($dryRun) {
            $this->line('Uygulamak için: php artisan moxdop:retention --apply');
        }

        return self::SUCCESS;
    }
}
