<?php

use App\Ai\Agents\BrandDataReviewAgent;
use App\Enums\Collection\CollectionRunStatus;
use App\Jobs\Ai\DrainAiQueueWithApiJob;
use App\Jobs\Assistant\UptimeCheckJob;
use App\Jobs\Brand\ApplyBrandDirectionJob;
use App\Jobs\Brand\RunBrandChiefJob;
use App\Jobs\Brand\RunBrandEpicrisisJob;
use App\Jobs\CheckAdBudgetJob;
use App\Jobs\CheckDoorwayPagesJob;
use App\Jobs\CheckOverlapsJob;
use App\Jobs\CheckSitemapChangesJob;
use App\Jobs\Collection\ExecuteDatasetRunJob;
use App\Jobs\CollectMetaGeoResultsJob;
use App\Jobs\Gbp\FillGbpPostQueueJob;
use App\Jobs\Gbp\ReviewGbpPostsJob;
use App\Jobs\Gbp\SyncGbpSuggestionsJob;
use App\Jobs\GoogleAds\SyncGoogleAdsSuggestionsJob;
use App\Jobs\Meta\SyncMetaSuggestionsJob;
use App\Jobs\Ops\QueueHeartbeatProbeJob;
use App\Jobs\Queries\QueryAutopilotJob;
use App\Jobs\RefreshBrandCandidatesJob;
use App\Jobs\ReviewRepairRowsJob;
use App\Jobs\Site\CheckLinkSourcesJob;
use App\Jobs\Site\PrepareTranslationFixJob;
use App\Jobs\Site\PullClarityJob;
use App\Jobs\Site\SyncContentPostsJob;
use App\Jobs\Site\SyncSiteShowcaseJob;
use App\Models\AiLiveOperation;
use App\Models\AiTask;
use App\Models\Brand;
use App\Models\BrandDirectionChange;
use App\Models\BrandEpicrisis;
use App\Models\ClarityProject;
use App\Models\Collection\CollectionDatasetRun;
use App\Models\Collection\CollectionRun;
use App\Models\CoreAssetBinding;
use App\Models\DigitalAsset;
use App\Models\ScreenCheck;
use App\Models\Suggestion;
use App\Models\User;
use App\Panel\Services\PanelChannels;
use App\Panel\Services\PanelWatch;
use App\Services\Ads\AdsCatchUp;
use App\Services\Ads\DormantAdWork;
use App\Services\Ads\Winners;
use App\Services\Ai\AiBudget;
use App\Services\Ai\AiLiveOperations;
use App\Services\Ai\ClaudeApiWindow;
use App\Services\AiTasks\AiBackupDrill;
use App\Services\AiTasks\AiTaskQueue;
use App\Services\Alerts\AdBudgetWatch;
use App\Services\Analyst\AnalystEngine;
use App\Services\Analyst\AnalystRegistry;
use App\Services\Assistant\DayDigest;
use App\Services\Assistant\PushNotifier;
use App\Services\Assistant\ReminderService;
use App\Services\Assistant\WhatsAppContactLinker;
use App\Services\Brand\BrandAudit;
use App\Services\Brand\BrandCare;
use App\Services\Brand\BrandDataAudit;
use App\Services\Brand\BrandDataReview;
use App\Services\Brand\BrandDirection;
use App\Services\Brand\BrandDossier;
use App\Services\Brand\BrandFollowUp;
use App\Services\Brand\BrandGaps;
use App\Services\Brand\NewOrder;
use App\Services\Brand\ReportDraft;
use App\Services\BrandIntelligence\BrandIntelligenceContextWriteService;
use App\Services\BrandSetup\BrandAutofill;
use App\Services\Collection\Activity\ActivityTierService;
use App\Services\Collection\CollectionErrorRecorder;
use App\Services\Collection\Monitoring\CollectionAccountPresenter;
use App\Services\Collection\RecoverInterruptedCollections;
use App\Services\Collection\StartCollectionService;
use App\Services\ExternalWrites\ExternalWriteService;
use App\Services\Finance\BillingInfo;
use App\Services\Finance\FinanceReminders;
use App\Services\Finance\GmailInvoices;
use App\Services\Finance\MissingAgreements;
use App\Services\Gbp\Desk\PhotoPlan;
use App\Services\Gbp\GbpPostQueue;
use App\Services\Gbp\GbpPostReview;
use App\Services\Gbp\ReviewReplyCheck;
use App\Services\GoogleAds\GoogleAdsAssistant;
use App\Services\GoogleAds\GoogleAdsScreen;
use App\Services\Gsc\UrlInspectionTargets;
use App\Services\Inbox\InboxAlerts;
use App\Services\Integrations\Bing\BingWebmasterClient;
use App\Services\Integrations\Bing\BingWebmasterSync;
use App\Services\Integrations\Google\GoogleBusinessProfileRetentionService;
use App\Services\Integrations\ResourceAutomationService;
use App\Services\Integrations\WordPress\WordPressEventReconciliation;
use App\Services\Marketing\AdFeedback;
use App\Services\Marketing\MarketingFunnel;
use App\Services\Observability\ErrorTriage;
use App\Services\Observability\WorkerHeartbeatService;
use App\Services\Operations\ScheduledJobs;
use App\Services\Operations\ScreenChecker;
use App\Services\Operations\ServerStatusReader;
use App\Services\Ownership\OwnershipIntegrity;
use App\Services\Portfolio\BrandCandidateBuilder;
use App\Services\Queries\QueryNotifier;
use App\Services\Queries\QueryPoolScope;
use App\Services\Repair\RepairAutopilot;
use App\Services\Sales\LeadIntake;
use App\Services\Sales\LeadResearcher;
use App\Services\Sales\SalesBrain;
use App\Services\Sales\SalesLeads;
use App\Services\Sales\SalesTidy;
use App\Services\Sales\WarmPoolWatch;
use App\Services\Site\Backlinks\BingBacklinkSync;
use App\Services\Site\Backlinks\LinkDesk;
use App\Services\Site\Backlinks\LinkMailer;
use App\Services\Site\Backlinks\LinkMentions;
use App\Services\Site\Backlinks\LinkSourceGate;
use App\Services\Site\Backlinks\LinkTargets;
use App\Services\Site\Backlinks\SerpMentionSources;
use App\Services\Site\BrandlessSites;
use App\Services\Site\BrokenTranslations;
use App\Services\Site\ClusterLinks;
use App\Services\Site\ContentPlanner;
use App\Services\Site\ContentPosts;
use App\Services\Site\ContentTopics;
use App\Services\Site\DailyBlog;
use App\Services\Site\LiveQuestionMarks;
use App\Services\Site\PageCategorizer;
use App\Services\Site\ServicePageMapper;
use App\Services\Site\Showcase\SiteQuestions;
use App\Services\Site\Showcase\SiteShowcase;
use App\Services\Site\SiteFlow;
use App\Services\Site\SiteMetrics;
use App\Services\Site\SiteOperations;
use App\Services\Site\SiteSuggestionTypes;
use App\Services\Social\ClientPosts;
use App\Services\Social\SocialInbox;
use App\Services\Social\SocialInsights;
use App\Services\Social\SocialPublisher;
use App\Services\Website\Pages\RedirectedAddresses;
use App\Services\Website\SitemapChangeWatcher;
use App\Services\WhatsApp\Backup\WhatsAppBackupImporter;
use App\Services\WhatsApp\WhatsAppConnection;
use App\Services\WhatsApp\WhatsAppDiagnosis;
use App\Services\WhatsApp\WhatsAppDispatch;
use App\Services\Work\ContentAutopilot;
use App\Services\Work\ContentCoverage;
use App\Services\Work\ContentImageNeeds;
use App\Services\Work\ContentWeekPlan;
use App\Services\Work\PageTraffic;
use App\Support\Ai\AiRouteKeys;
use App\Support\Console\ConsoleScope;
use App\Support\Console\ConsoleScopeException;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('moxdop:collection:work-db {--provider=} {--exclude-provider=} {--sleep=1} {--max-runtime=3500}', function () {
    $sleep = max(1, (int) $this->option('sleep'));
    $maxRuntime = max(60, (int) $this->option('max-runtime'));
    // Both options take one provider or a comma-separated list (e.g. the Website lane: WEBSITE_DIRECT,DOMAIN_DNS_TLS,…).
    $provider = strtoupper(str_replace(' ', '', trim((string) $this->option('provider'))));
    $excludeProvider = strtoupper(str_replace(' ', '', trim((string) $this->option('exclude-provider'))));
    $providerList = array_values(array_filter(explode(',', $provider)));
    $excludeProviderList = array_values(array_filter(explode(',', $excludeProvider)));

    if ($provider !== '' && $excludeProvider !== '') {
        $this->error('Use either --provider or --exclude-provider, not both.');

        return 2;
    }

    $startedAt = microtime(true);
    $starter = app(StartCollectionService::class);
    $scope = $provider !== ''
        ? 'provider='.$provider
        : ($excludeProvider !== '' ? 'exclude_provider='.$excludeProvider : 'all');

    $this->info(sprintf(
        'MoxDOP DB collection worker started (%s, sleep=%ds, max_runtime=%ds).',
        $scope,
        $sleep,
        $maxRuntime,
    ));

    $lastBeat = 0.0;
    while ((microtime(true) - $startedAt) < $maxRuntime) {
        // Faz 4: heartbeat at most once a minute so the system health page and alerts see this worker.
        if (microtime(true) - $lastBeat >= 60) {
            try {
                app(WorkerHeartbeatService::class)->beat('db-collector:'.($scope === 'all' ? 'all' : strtolower($scope)), 'db-collector', 'COLLECTION', ['scope' => $scope]);
            } catch (Throwable) {
                // Heartbeats must never stop collection.
            }
            $lastBeat = microtime(true);
        }
        $query = CollectionDatasetRun::query()
            ->whereHas('collectionRun', function ($run): void {
                $run->whereIn('status', [
                    CollectionRunStatus::Queued->value,
                    CollectionRunStatus::Running->value,
                    CollectionRunStatus::Retrying->value,
                    CollectionRunStatus::CancellationRequested->value,
                ]);
            })
            ->where(function ($query): void {
                $query->where('status', CollectionRunStatus::Queued->value)
                    ->orWhere(function ($retry): void {
                        $retry->where('status', CollectionRunStatus::Retrying->value)
                            ->where(function ($due): void {
                                $due->whereNull('retry_at')
                                    ->orWhere('retry_at', '<=', now());
                            });
                    });
            })
            ->where(function ($lock): void {
                $lock->whereNull('dispatch_lock_token')
                    ->orWhereNull('dispatch_locked_at')
                    ->orWhere('dispatch_locked_at', '<', now()->subMinutes(15));
            });

        if ($providerList !== []) {
            $query->whereIn('provider_or_source', $providerList);
        } elseif ($excludeProviderList !== []) {
            $query->whereNotIn('provider_or_source', $excludeProviderList);
        }

        $candidates = $query
            ->orderByRaw('COALESCE(last_activity_at, created_at) ASC')
            ->orderBy('id')
            ->limit(100)
            ->get();

        $dataset = $candidates->first(
            fn (CollectionDatasetRun $candidate): bool => $starter->dependenciesSatisfied($candidate)
        );

        if (! $dataset instanceof CollectionDatasetRun) {
            sleep($sleep);

            continue;
        }

        $beforeAttempt = (int) $dataset->attempt_count;
        $beforeStatus = $dataset->status;

        try {
            Bus::dispatchSync(new ExecuteDatasetRunJob($dataset->id));

            $dataset->refresh();
            if ((int) $dataset->attempt_count === $beforeAttempt && $dataset->status === $beforeStatus) {
                // Another worker may have claimed the row between selection and execution.
                // Avoid a hot loop on the same queued dataset and give the owner time to progress.
                usleep(250000);
            }
        } catch (Throwable $e) {
            report($e);
            $this->error(sprintf(
                'Dataset #%d direct execution failed before normal job failure handling: %s',
                $dataset->id,
                $e->getMessage(),
            ));
            sleep($sleep);
        }
    }

    $this->info('MoxDOP DB collection worker reached max runtime; Supervisor will restart it.');

    return 0;
})->purpose('Continuously execute canonical queued/retrying collection datasets directly from PostgreSQL state.');

Artisan::command('moxdop:collection:status {--provider=} {--details}', function () {
    $provider = strtoupper(trim((string) $this->option('provider')));
    $activeStatuses = [
        CollectionRunStatus::Queued->value,
        CollectionRunStatus::Running->value,
        CollectionRunStatus::Retrying->value,
        CollectionRunStatus::CancellationRequested->value,
    ];

    $runs = CollectionRun::query()
        ->whereIn('status', $activeStatuses)
        ->with(['datasetRuns', 'resourceRuns'])
        ->orderBy('id')
        ->get();

    if ($provider !== '') {
        $runs = $runs->filter(fn (CollectionRun $run): bool => $run->datasetRuns->contains(
            fn (CollectionDatasetRun $dataset): bool => strtoupper((string) $dataset->provider_or_source) === $provider
        ))->values();
    }

    $this->info(sprintf('Active collection runs: %d%s', $runs->count(), $provider !== '' ? ' · provider='.$provider : ''));

    foreach ($runs as $run) {
        $datasets = $run->datasetRuns;
        $providers = $datasets->pluck('provider_or_source')->filter()->unique()->implode(',');
        $queued = $datasets->where('status', CollectionRunStatus::Queued)->count();
        $running = $datasets->where('status', CollectionRunStatus::Running)->count();
        $retrying = $datasets->where('status', CollectionRunStatus::Retrying)->count();
        $completed = $datasets->where('status', CollectionRunStatus::Completed)->count();
        $failed = $datasets->where('status', CollectionRunStatus::Failed)->count();
        $attempts = (int) $datasets->sum('attempt_count');
        $locked = $datasets->filter(fn (CollectionDatasetRun $dataset): bool => filled($dataset->dispatch_lock_token))->count();
        $effectiveState = app(CollectionAccountPresenter::class)->state($run);
        $activity = $datasets->map(fn ($dataset) => $dataset->last_activity_at)->filter()->sortDesc()->first();

        $this->line(sprintf(
            'Run #%d | %s | providers=%s | q=%d run=%d retry=%d done=%d fail=%d | attempts=%d locks=%d | activity=%s',
            $run->id,
            $effectiveState,
            $providers !== '' ? $providers : '-',
            $queued,
            $running,
            $retrying,
            $completed,
            $failed,
            $attempts,
            $locked,
            $activity?->diffForHumans() ?? '-',
        ));
        $pending = $datasets->filter(fn ($dataset) => ! $dataset->status->isTerminal());
        $retryDates = $pending->filter(fn ($dataset) => $dataset->status === CollectionRunStatus::Retrying)
            ->map(fn ($dataset) => $dataset->retry_at)->filter()->sort();
        $this->line(sprintf('  stored_rows=%d | API_pages=%d | next_retry_UTC=%s',
            (int) $datasets->sum('rows_written'), (int) $datasets->sum('pages_completed'),
            $retryDates->first()?->toIso8601String() ?? '-'));
        if ($this->option('details')) {
            $safeErrors = app(CollectionErrorRecorder::class);
            foreach ($datasets->filter(fn ($dataset) => in_array($dataset->status, [
                CollectionRunStatus::Retrying, CollectionRunStatus::Failed, CollectionRunStatus::Running,
            ], true))->take(30) as $dataset) {
                $message = $safeErrors->sanitizeMessage($dataset->error_message, '');
                $this->line(sprintf('  dataset=%d family=%s state=%s code=%s retry_UTC=%s progress=%s/%s rows=%d pages=%d stage=%s',
                    $dataset->id, $dataset->request_family_id, $dataset->status->value,
                    $dataset->error_code ?: '-', $dataset->retry_at?->toIso8601String() ?? '-',
                    $dataset->progress_current ?? '-', $dataset->progress_total ?? '-',
                    (int) $dataset->rows_written, (int) $dataset->pages_completed, $dataset->stage ?: '-'));
                if ($message) {
                    $this->line('    '.mb_substr(preg_replace('/\s+/', ' ', $message) ?? '', 0, 500));
                }
            }
        }
    }

    $datasetQuery = CollectionDatasetRun::query()
        ->where(function ($query): void {
            $query->where('status', CollectionRunStatus::Queued->value)
                ->orWhere('status', CollectionRunStatus::Retrying->value);
        });

    if ($provider !== '') {
        $datasetQuery->where('provider_or_source', $provider);
    }

    $queuedDatasets = $datasetQuery->get();
    $freshLocks = $queuedDatasets->filter(fn (CollectionDatasetRun $dataset): bool => filled($dataset->dispatch_lock_token)
        && $dataset->dispatch_locked_at !== null
        && $dataset->dispatch_locked_at->greaterThan(now()->subMinutes(15))
    )->count();
    $staleLocks = $queuedDatasets->filter(fn (CollectionDatasetRun $dataset): bool => filled($dataset->dispatch_lock_token)
        && ($dataset->dispatch_locked_at === null || $dataset->dispatch_locked_at->lessThanOrEqualTo(now()->subMinutes(15)))
    )->count();

    $this->line(sprintf(
        'Queued/retrying datasets=%d | fresh_locks=%d | stale_locks=%d',
        $queuedDatasets->count(),
        $freshLocks,
        $staleLocks,
    ));

    return 0;
})->purpose('Show active collection runs, attempts and dispatch-lock health.');

Artisan::command('moxdop:collection:redispatch-stale {--run=} {--force}', function () {
    if (! $this->option('run')) {
        app(RecoverInterruptedCollections::class)->tick();
    }
    $query = CollectionRun::query()
        ->whereIn('status', [
            CollectionRunStatus::Queued->value,
            CollectionRunStatus::Running->value,
            CollectionRunStatus::Retrying->value,
        ])
        ->orderBy('id');

    $runId = $this->option('run');
    if ($runId !== null && $runId !== '') {
        $query->whereKey((int) $runId);
    }

    $starter = app(StartCollectionService::class);
    $runs = $query->get();
    $queued = 0;
    $forcedClaims = 0;

    foreach ($runs as $run) {
        $queuedDatasets = $run->datasetRuns()
            ->where('status', CollectionRunStatus::Queued->value)
            ->get();

        $queued += $queuedDatasets->count();

        if ((bool) $this->option('force')) {
            foreach ($queuedDatasets as $dataset) {
                $metadata = is_array($dataset->metadata) ? $dataset->metadata : [];
                if (($metadata['queue_dispatch_claimed'] ?? false) === true) {
                    $forcedClaims++;
                }
                unset($metadata['queue_dispatch_claimed'], $metadata['queue_dispatch_claimed_at']);
                $dataset->forceFill([
                    'metadata' => $metadata,
                    'dispatch_lock_token' => null,
                    'dispatch_locked_at' => null,
                ])->save();
            }
        }

        $starter->dispatchEligibleRootJobs($run->fresh() ?? $run);
    }

    $this->info(sprintf(
        'Collection recovery scanned %d active run(s); queued=%d; forced_claims=%d.',
        $runs->count(),
        $queued,
        $forcedClaims,
    ));
})->purpose('Recover interrupted collection work and republish expired queued dispatches.');

Schedule::command('moxdop:collection:redispatch-stale')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->name('collection-redispatch-stale');

Schedule::command('async:mark-stale-runs')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('async-mark-stale-runs');

// reports:dispatch-due-deliveries stays as a manual command; the shared dispatcher below already covers report deliveries.
Schedule::command('moxdop:dispatch-due-automations')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('moxdop-dispatch-due-automations');

Schedule::command('moxdop:ops:evaluate-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('moxdop-ops-evaluate-alerts');

Schedule::command('horizon:snapshot')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->name('horizon-snapshot');

// Properties explicitly selected for central GA4 collection are refreshed daily.
// The command recalculates each property's last 14 closed reporting days in that property's timezone.
// Resource automation now owns GA4 cadence too; no second daily restatement schedule.
Artisan::command('moxdop:resources:automate {--recover-ga4-landing-pages} {--recover-gsc-appearance} {--resolve-unbound-alerts}', function (): void {
    $service = app(ResourceAutomationService::class);
    if ($this->option('resolve-unbound-alerts')) {
        $this->info('Resolved alerts of accounts without an operational asset: '.$service->resolveUnboundAlerts());
    }
    if ($this->option('recover-ga4-landing-pages')) {
        $this->info('Recovered empty-dimension write failures: '.$service->recoverGa4LandingFailures());
    }
    if ($this->option('recover-gsc-appearance')) {
        $this->info('Recovered GSC appearance failures: '.$service->recoverGscAppearanceFailures());
    }
    $service->tick();
    if ($this->option('recover-ga4-landing-pages')) {
        // Only brand-bound accounts: an account without a brand has no purpose until it is bound (Marka adayları).
        $rows = DB::table('resource_automations as a')->join('core_external_resources as r', 'r.id', '=', 'a.external_resource_id')
            ->where('a.collection_enabled', true)->whereIn('a.external_resource_id', DB::table('core_asset_bindings as b')
            ->join('digital_assets as d', 'd.id', '=', 'b.digital_asset_id')->where('b.status', 'active')->whereNotNull('d.brand_id')->select('b.external_resource_id'))
            ->select('r.resource_type', 'a.collection_status')
            ->selectRaw('COUNT(*) as accounts')->groupBy('r.resource_type', 'a.collection_status')
            ->orderBy('r.resource_type')->orderBy('a.collection_status')->get()
            ->map(fn ($row) => [$row->resource_type, $row->collection_status, $row->accounts])->all();
        $this->table(['Source', 'Automatic collection state', 'Accounts'], $rows);
    }
})->purpose('Schedule bounded account collection and completed-data query imports.');

Schedule::command('moxdop:resources:automate')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->name('moxdop-resource-automation');

// Activity-aware collection: recompute every account's tier (active / idle / dormant) from stored facts nightly
// (each successful collection also refreshes its own account). Idle / dormant accounts then get one light pass per week
// through resource automation; an account whose activity resumed is made due immediately.
Artisan::command('moxdop:collection:activity-refresh', function (): void {
    $tiers = app(ActivityTierService::class);
    $counts = $tiers->refresh();
    $pruned = $tiers->pruneLog();
    $health = $tiers->healthSummary();
    $this->info(sprintf(
        'Collection activity: active=%d idle=%d dormant=%d paused=%d · last 24h planned=%d skipped=%d datasets · pruned %d log rows.',
        $counts['active'], $counts['idle'], $counts['dormant'], $counts['paused'],
        $health['planned_datasets_24h'], $health['skipped_datasets_24h'], $pruned,
    ));
})->purpose('Recompute collection activity tiers from stored facts and report datasets avoided.');

// Monthly fact partitions (incl. compact gsc_f_* tables) for the coming months + DEFAULT safety partition.
Schedule::command('moxdop:db:ensure-partitions --months=3')
    ->dailyAt('06:20')
    ->withoutOverlapping(30)
    ->name('moxdop-db-ensure-partitions');

Schedule::command('moxdop:collection:activity-refresh')
    ->dailyAt('06:35')
    ->withoutOverlapping(60)
    ->name('moxdop-collection-activity-refresh');

// Meta Ads UI readiness is backed by the central integrity registry. Re-run a
// local-only audit daily so newly collected Professional V2 datasets and any
// later integrity regressions are reflected in REAL/PARTIAL_REAL gating.
Schedule::command('moxdop:data-pool-audit --provider=META_ADS')
    ->dailyAt('08:10')
    ->withoutOverlapping(180)
    ->name('moxdop-meta-ads-data-pool-audit');

Artisan::command('moxdop:wordpress:reconcile', function (): void {
    app(WordPressEventReconciliation::class)->tick();
})->purpose('Reconcile WordPress activity through bounded queued collections.');

Schedule::command('moxdop:wordpress:reconcile')
    ->everyMinute()->withoutOverlapping(10)->name('wordpress-event-reconciliation');

// 1.4.1: sites without the WordPress Connector — hourly sitemap lastmod check, targeted crawl of changed pages only.
Artisan::command('moxdop:website:sitemap-watch', function (): void {
    foreach (app(SitemapChangeWatcher::class)->eligibleSiteIds() as $siteId) {
        CheckSitemapChangesJob::dispatch($siteId);
    }
})->purpose('Queue the hourly sitemap change check of websites without the WordPress Connector.');

// Teknik SEO › Google'ın bildirdikleri: each day a small batch of a site's pages goes to the Search Console URL Inspection
// API (service pages first, each URL again after 14 days), so Google's index state reaches the screen without a click.
Artisan::command('moxdop:gsc:inspect-urls {--site= : Yalnız bu web sitesi}', function (): void {
    $sites = DigitalAsset::query()->where('type', 'website')->when($this->option('site'), fn ($q, $id) => $q->whereKey((int) $id))->get();
    foreach ($sites as $site) {
        if (! $site->isOperational()) {
            continue;
        }
        try {
            $run = app(UrlInspectionTargets::class)->start($site);
            $this->line($site->name.': '.($run !== null ? 'URL denetimi başladı (run '.$run->id.')' : 'denetlenecek sayfa yok'));
        } catch (Throwable $e) {
            $this->warn($site->name.': '.$e->getMessage());
        }
    }
})->purpose('Queue today\'s Search Console URL Inspection batch of every website.');

Schedule::command('moxdop:gsc:inspect-urls')
    ->dailyAt('09:05')->withoutOverlapping(60)->name('gsc-inspect-urls');

Schedule::command('moxdop:website:sitemap-watch')
    ->hourlyAt(17)->withoutOverlapping(30)->name('website-sitemap-watch');

// Admin audit 2026-11-07 V2: an address whose fetch ended on another address (a rebuilt site's old URLs) is not a
// page; it leaves the crawl URL list and the page inventory, and its open work closes. Hourly so a site change is
// clean within the hour of its next crawl, not at the next monthly full read.
Artisan::command('moxdop:website:drop-redirected {--site= : Yalnız bu web sitesi}', function (): void {
    $result = app(RedirectedAddresses::class)->sweep($this->option('site') !== null ? (int) $this->option('site') : null);
    $this->line(sprintf('%d sitede %d yönlendirilen adres tarama listesinden, %d sayfa envanterden çıktı.', $result['sites'], $result['urls'], $result['pages']));
})->purpose('Drop addresses that redirect elsewhere from the crawl URL list and the page inventory.');

Schedule::command('moxdop:website:drop-redirected')
    ->hourlyAt(41)->withoutOverlapping(30)->name('website-drop-redirected');

// Bugün / Onarım masası: each site's Search Console page totals (work stakes) are recomputed in the background every
// three hours, so the screens read them from the cache instead of scanning the facts on open (13 Oct 2026: ~10 s).
Artisan::command('moxdop:work:warm-page-traffic', function (): void {
    $this->info(app(PageTraffic::class)->warm().' site hazırlandı.');
})->purpose('Recompute the cached Search Console page totals the desk and the Bugün screen read.');
Schedule::command('moxdop:work:warm-page-traffic')
    ->cron('40 */3 * * *')->withoutOverlapping(60)->name('work-warm-page-traffic');

// Sorgu otomatik pilotu: AI ile hizmet / filtre (her sorgu bir kez), Bekleyenler içe aktarımı, haftalık kümeleme.
Artisan::command('moxdop:queries:autopilot {--clean : Saatlik temizlik (tam tarama + Silinecekler uygulanır)}', function (): void {
    QueryAutopilotJob::dispatch((bool) $this->option('clean'));
    $this->info($this->option('clean') ? 'Temizlik kuyruğa alındı.' : 'Otomatik pilot turu kuyruğa alındı.');
})->purpose('Queue a query autopilot tick (or the hourly clean-up).');
Schedule::command('moxdop:queries:autopilot')
    ->everyFifteenMinutes()->withoutOverlapping(30)->name('queries-autopilot');
Schedule::command('moxdop:queries:autopilot --clean')
    ->hourlyAt(5)->withoutOverlapping(60)->name('queries-autopilot-clean');

// Sorgu havuzu kapsamı (admin denetimi 2026-11-07 V6): yalnız markaya bağlı hesapların sorguları havuzda kalır; markasız
// / bağlı olmayan hesapların satırları ve kaynaksız kalan kütüphane sorguları saatte bir temizlenir.
Artisan::command('moxdop:queries:prune-unserviced', function (QueryPoolScope $scope): void {
    $out = $scope->prune();
    $this->info(sprintf('%d kaynak satırı, %d bekleyen, %d kaynaksız sorgu havuzdan çıktı.', $out['sources'], $out['pending'], $out['queries']));
})->purpose('Drop pool rows of accounts outside the query pool scope and the library queries left without a source.');
Schedule::command('moxdop:queries:prune-unserviced')
    ->hourlyAt(25)->withoutOverlapping(30)->name('queries-prune-unserviced');

// Claude API dönemi (yakup, 2026-10-10): until 25 October every AI operation that may move runs on the Claude API;
// on that day the operations go back to the models they had before (ClaudeApiWindow).
Artisan::command('moxdop:ai:claude-api-window {action : start | end | resume}', function (ClaudeApiWindow $window): int {
    if ($this->argument('action') === 'resume') {
        $this->info(sprintf('Claude kuyruğunda bekleyip artık Claude API ile çalışabilen %d iş yeniden başlatıldı.', $window->restartWaiting(leaveClaimed: true)));

        return 0;
    }
    $admin = User::query()->role(Roles::ADMIN)->where('is_active', true)->orderBy('id')->first();
    if ($admin === null) {
        $this->error('Aktif Admin kullanıcı yok.');

        return 1;
    }
    if ($this->argument('action') === 'start') {
        $out = $window->start($admin);
        $this->info(sprintf('Claude API dönemi başladı (%s tarihine kadar): %d işlem taşındı, %d zaten öyleydi, %d yerinde kaldı; bekleyen %d iş yeniden başlatıldı.',
            ClaudeApiWindow::until()->format('d.m.Y'), $out['changed'], $out['unchanged'], $out['kept'], $out['restarted']));
    } else {
        $this->info(sprintf('Claude API dönemi bitti: %d işlem eski modeline döndü.', $window->end($admin)['restored']));
    }

    return 0;
})->purpose('Start or end the Claude API period (free credit until 25 October).');
Schedule::command('moxdop:ai:claude-api-window end')
    ->dailyAt('00:10')->timezone('Europe/Istanbul')->when(fn (): bool => ! ClaudeApiWindow::active())
    ->withoutOverlapping(30)->name('claude-api-window-end');
// Work that fell back to the Claude queue because money stopped the API (day's ceiling, credit) goes back to the API
// as soon as the money allows again, instead of waiting for the subscription routine (yakup, 2026-10-12). Runs every
// time: a run whose operation is still given to the Claude queue is skipped, content work (never queued) always goes.
Schedule::command('moxdop:ai:claude-api-window resume')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15)->name('claude-api-resume');

// Sorgular › Bekleyenler: kütüphanede olan / filtre terimine takılan bekleyen sorgular saatlik temizlenir.
Schedule::command('moxdop:queries:prune-pending')
    ->hourlyAt(23)->withoutOverlapping(30)->name('queries-prune-pending');

// Faz 7: anahtar kelime kalite puanı günlük kopyası (düşüş kuralı için; snapshot yalnızca son değeri tutar).
Schedule::command('moxdop:google-ads:record-quality-scores')
    ->dailyAt('08:40')
    ->withoutOverlapping(30)
    ->name('google-ads-quality-score-history');

// Anahtar Kelime Planlayıcı (yakup, 2026-10-09): ince arama verisi olan markalara talep; salt okuma, marka başına 30 günde bir.
Schedule::command('moxdop:queries:keyword-planner')
    ->dailyAt('05:47')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(120)
    ->name('queries-keyword-planner');

// DataForSEO arama hacmi zamanlaması kaldırıldı (yakup, 2026-10-11: DataForSEO kullanılmaz); komut elle çalıştırılabilir.

// Faz 9: WordPress Connector v2 sağlık okuması (sürümler, bekleyen güncellemeler, Site Sağlığı).
Schedule::command('moxdop:wordpress:health')
    ->dailyAt('09:20')
    ->withoutOverlapping(60)
    ->name('wordpress-health-daily');

// Faz 10d: gece veritabanı yedeği.
Schedule::command('moxdop:backup')
    ->dailyAt('06:30')
    ->withoutOverlapping(120)
    ->name('system-backup-nightly');

// A night without a good backup (a full disk, 2026-10-19..21) is caught up within the hour, not the next night.
Schedule::command('moxdop:backup')
    ->hourlyAt(50)
    ->when(fn (): bool => ! DB::table('system_backups')->where('status', 'succeeded')->where('finished_at', '>=', now()->subHours(30))->exists()
        && ! DB::table('system_backups')->where('status', 'failed')->where('finished_at', '>=', now()->subHours(3))->exists())
    ->withoutOverlapping(120)
    ->name('system-backup-catch-up');

// Faz D: günlük varlık uyarıları (harcama sıçraması/durması, dönüşüm kesilmesi, arama trafiği düşüşü, eski veri, yanıtsız kötü yorum).
Schedule::command('moxdop:alerts:scan')
    ->dailyAt((string) env('MOXDOP_ALERTS_TIME', '09:30'))
    ->withoutOverlapping(60)
    ->name('asset-alerts-daily');

// Marka logosu sitenin kendisinden (yakup 2026-10-19); elle girilen logo korunur. Haftalık; ilk tur dağıtımdan sonraki saatte.
Schedule::command('moxdop:brands:site-logos')
    ->weeklyOn(1, '05:40')
    ->withoutOverlapping(60)
    ->name('brand-site-logos-weekly');
Schedule::command('moxdop:brands:site-logos')
    ->hourlyAt(25)
    ->when(fn (): bool => ! Cache::has('brand-site-logos:first-run'))
    ->after(fn () => Cache::forever('brand-site-logos:first-run', now()->toIso8601String()))
    ->withoutOverlapping(60)
    ->name('brand-site-logos-first-run');

// Kanıt: her aktif bağlantı ve bağlı hesap için en ucuz salt okunur çağrı (heavy kuyruk); başarısız olan Komuta merkezinde.
Schedule::command('moxdop:verify:live')
    ->dailyAt((string) config('moxdop-verification.live.time', '06:20'))
    ->timezone('Europe/Istanbul')
    ->when(fn (): bool => (bool) config('moxdop-verification.live.enabled', true))
    ->withoutOverlapping(60)
    ->name('verify-live-daily');

// Kanıt: toplanan veride eksik gün, etiketsiz reklam trafiği, dönüşüm farkı, para birimi uyuşmazlığı ("Veri şüpheli").
Schedule::command('moxdop:verify:data')
    ->dailyAt((string) config('moxdop-verification.consistency.time', '07:25'))
    ->timezone('Europe/Istanbul')
    ->when(fn (): bool => (bool) config('moxdop-verification.consistency.enabled', true))
    ->withoutOverlapping(60)
    ->name('verify-data-daily');

// Bütçe izleme: Google Ads / Meta hesap durumu, harcama limiti, ön ödemeli bakiye, bugünkü harcama, bütçesi dolan
// kampanya, reddedilen reklam — iki saatte bir (salt okunur), bitince hemen uyarı + telefona bildirim.
Artisan::command('moxdop:ads:budget-watch', function (): void {
    foreach (app(AdBudgetWatch::class)->eligibleAssetIds() as $assetId) {
        CheckAdBudgetJob::dispatch($assetId);
    }
})->purpose('Queue the read-only budget / balance / delivery check of bound Google Ads and Meta accounts.');

Schedule::command('moxdop:ads:budget-watch')
    ->cron('23 */2 * * *')->withoutOverlapping(30)->name('ads-budget-watch');

// Meta ülke + şehir performansı (reklam × ülke / il, sonuçlarla) — her gün son 3 gün, ilk seferde 30 gün (salt okunur).
Artisan::command('moxdop:meta:geo-results', function (): void {
    DigitalAsset::query()->where('type', 'meta_ads')->whereNotNull('brand_id') // brand-assigned only; passive customers keep collecting
        ->whereIn('id', CoreAssetBinding::query()->where('status', CoreAssetBinding::STATUS_ACTIVE)->select('digital_asset_id'))
        // Spread over time: each account 3 minutes after the previous one (shared Meta app-level budget).
        ->orderBy('id')->pluck('id')->values()->each(fn ($id, $index) => CollectMetaGeoResultsJob::dispatch((int) $id)->delay(now()->addMinutes(3 * $index)));
})->purpose('Queue the daily Meta country + city results collection of bound ad accounts.');

Schedule::command('moxdop:meta:geo-results')
    ->dailyAt('08:41')->withoutOverlapping(60)->name('meta-geo-results');

// Faz 0: GBP API içerik saklama (yorum, medya, gönderi, profil anlık görüntüleri) — 30 günden eskiler silinir.
// Performans ve arama anahtar kelimeleri silinmez (altın veri).
Artisan::command('moxdop:gbp:purge-expired', function (): void {
    $this->info('Purged GBP content rows: '.app(GoogleBusinessProfileRetentionService::class)->purgeExpired());
})->purpose('Delete Google Business Profile provider content older than the retention window.');

Schedule::command('moxdop:gbp:purge-expired')
    ->dailyAt('07:40')
    ->withoutOverlapping(60)
    ->name('gbp-content-retention');

// v2 Faz 1: veri saklama (ayda bir) — günlük veriler 16 ay (eskisi aylığa çevrilip silinir), sorgu günlükleri 16 ay
// (aylık hali query_sources, 24 ay), kapalı öneriler 12 ay.
Schedule::command('moxdop:retention --apply')
    ->monthlyOn(2, '07:10')
    ->withoutOverlapping(720)
    ->name('data-retention');

// İç bağlantı tablosu (havuz #56): sitenin çoğu sayfasında tekrarlanan bağlantılar site başına bir kez saklanır.
Schedule::command('moxdop:links:templates')
    ->dailyAt('02:10')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(240)
    ->runInBackground()
    ->name('link-templates-nightly');

// Her gece büyüyenler (disk %94, 2026-10-21): ham kopyalar 14 gün (her sayfanın son HTML'i kalır), telemetri kendi
// süresi, AI metin kopyaları 7/14 gün. Yedekten (06:30) önce, böylece yedek de küçülür.
Schedule::command('moxdop:retention --apply --daily')
    ->dailyAt('03:20')
    ->withoutOverlapping(300)
    ->runInBackground()
    ->name('data-retention-daily');

// Where the disk space went (MCP system-health disk_breakdown): du runs here, never inside a web request. Four times a
// day is enough while there is room (the hourly run took a fifth of all scheduled minutes); hourly once the disk is
// over 85% full, when the answer is needed fresh.
Schedule::call(fn () => app(ServerStatusReader::class)->measureDisk())
    ->hourlyAt(19)
    ->when(function (): bool {
        $total = (float) @disk_total_space(base_path());
        $free = (float) @disk_free_space(base_path());

        return now('Europe/Istanbul')->hour % 6 === 1 || ($total > 0 && $free / $total < 0.15);
    })
    ->name('disk-breakdown')
    ->withoutOverlapping(30);

// What fills the biggest data stores (MCP system-health storage_detail): counted about once a day (first right after a
// deploy), never in a web request.
Schedule::call(fn () => app(ServerStatusReader::class)->measureStorage())
    ->hourlyAt(25)
    ->when(fn (): bool => ! filled(app(ServerStatusReader::class)->storageDetail()['at'] ?? null)
        || now()->diffInHours(Carbon::parse(app(ServerStatusReader::class)->storageDetail()['at'])) >= 20)
    ->name('storage-detail')
    ->withoutOverlapping(30);

// failed_jobs keeps every failed job's whole payload and stack trace and was never trimmed (509 failures on 2026-10-13
// alone); the screens and the queue doctor read at most the last 7 days.
Schedule::command('queue:prune-failed --hours=720')
    ->dailyAt('07:25')
    ->withoutOverlapping(60)
    ->name('failed-jobs-prune');

// AI sağlayıcıları (yakup, 2026-10-27): when the Ayarlar › AI order puts Claude API / ChatGPT API first among the
// workers that are alive, the server answers queue tasks itself; otherwise the round does nothing.
Schedule::job(DrainAiQueueWithApiJob::class)
    ->everyFiveMinutes()
    ->name('ai-queue-api-round');

Artisan::command('moxdop:ownership:integrity {--fix : Disable extra / orphan bindings}', function (): void {
    $integrity = app(OwnershipIntegrity::class);
    $problems = $integrity->problems();
    $this->table(['Sorun', 'Varlık', 'Ayrıntı'], array_map(fn (array $p): array => [$p['label'], $p['subject'], $p['detail']], $problems));
    if ($this->option('fix')) {
        $admin = User::query()->where('is_active', true)->whereHas('roles', fn ($q) => $q->where('name', Roles::ADMIN))->orderBy('id')->firstOrFail();
        $this->info('Kapatılan bağlantı: '.$integrity->fix($admin));
    }
})->purpose('List customer / brand / asset / account ownership violations (and fix the safe ones).');

// Günlük hesap keşfi: yeni reklam hesabı / mülk ve kaybedilen erişim kendiliğinden fark edilir (bildirim).
Schedule::command('moxdop:integrations:discover')
    ->dailyAt('05:10')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('integrations-discover-daily');

// Faz 3: marka dönüşüm sözlüğü (GA4 anahtar olay, Ads dönüşüm işlemi, Meta işlem, İşletme Profili) — uyarı taramasından önce.
Schedule::command('moxdop:measurement:refresh')
    ->dailyAt('09:15')
    ->withoutOverlapping(60)
    ->name('brand-measurement-daily');

// Aşama 5: marka amaçları — her markanın ay ay talebi günde bir okunur, amacı önerilir (onaylı amaç değişmez); saatlik
// çalışır ama yalnız 20 saatten eski okunanları okur, yeni marka ve ilk kurulum beklemeden okunur.
Schedule::command('moxdop:targets:refresh')
    ->hourlyAt(40)
    ->withoutOverlapping(60)
    ->name('brand-targets-daily');

// Faz 4: kuyruk işçisi yoklaması — her kuyruğa küçük bir iş; işlenince heartbeat yazar (Sistem Sağlığı ve uyarılar).
Schedule::call(function (): void {
    // The heavy queue (Horizon supervisor-heavy) is probed too when it is a separate queue.
    $queues = array_values(array_unique([...(array) config('moxdop-observability.probe_queues', ['default', 'collection']), (string) config('queue.heavy_queue', 'default')]));
    foreach ($queues as $queue) {
        QueueHeartbeatProbeJob::dispatch((string) $queue)->onQueue((string) $queue);
    }
})->everyFiveMinutes()->name('queue-heartbeat-probe')->withoutOverlapping(5);

// Faz 4: durmuş toplamalara günlük ikinci şans (tekrarlayan hata; yeniden kullanılabilir hale gelen bağlantılar).
Schedule::command('moxdop:resources:retry-stopped')
    ->dailyAt('08:10')
    ->withoutOverlapping(30)
    ->name('resource-automation-daily-retry');

// Bağlantı sağlığı (Onarım Faz 1): gecikmiş hesapların çekimi ve taranmamış sitelerin taraması kendiliğinden başlar.
Schedule::command('moxdop:health:repair')
    ->dailyAt('08:40')
    ->withoutOverlapping(30)
    ->name('connection-health-repair');

// Onarım masası (Faz 2): gece değeri hazır olmayan site önerileri hazırlanır; sabah onay bekleyenler bildirilir.
Schedule::command('moxdop:repair:audit')
    ->dailyAt('04:40')
    ->withoutOverlapping(60)
    ->name('repair-site-audit');

Schedule::command('moxdop:repair:prepare')
    ->dailyAt('05:10')
    ->withoutOverlapping(30)
    ->name('repair-desk-prepare');

// Toplu hazırlık (yakup, 2026-10-09): title / description fixes every hour, 15 pages per AI call, until none waits.
Schedule::command('moxdop:repair:prepare --batch-only')
    ->hourlyAt(12)
    ->withoutOverlapping(50)
    ->when(fn (): bool => AiBudget::automaticAllowed('site.seo_fields_batch'))
    ->name('repair-desk-prepare-batch');

// Bozuk çeviri onarımı (2026-10-19, OPC Klinik's Italian pages in game slang): language versions full of game words
// while their source version has none get a faithful translation on the Onarım masası.
Artisan::command('moxdop:site:broken-translations {--site= : One website asset id}', function (): void {
    $found = 0;
    $queued = 0;
    foreach (ContentAutopilot::sites() as $site) {
        if ($this->option('site') !== null && (int) $this->option('site') !== (int) $site->id) {
            continue;
        }
        $found += count(app(BrokenTranslations::class)->scan($site));
    }
    foreach (BrokenTranslations::unprepared() as $suggestion) {
        if ($this->option('site') === null || (int) data_get($suggestion->action, 'site_id') === (int) $this->option('site')) {
            PrepareTranslationFixJob::dispatch((int) $suggestion->id);
            $queued++;
        }
    }
    $this->info($found.' bozuk çeviri sayfası bulundu; '.$queued.' sayfanın çevirisi hazırlanıyor.');
})->purpose('Find language versions written in game slang and prepare their faithful translation for the repair desk');

Schedule::command('moxdop:site:broken-translations')
    ->weeklyOn(2, '04:20')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('site-broken-translations');

Schedule::command('moxdop:repair:verify')
    ->hourlyAt(35)
    ->withoutOverlapping(30)
    ->name('repair-desk-verify');

// (The 09:05 repair digest push is gone since Günlük Düzen 3.2: its line is part of the 08:30 morning plan.)

// Faz 5: sektör paketi uyum denetimi (AI taslakları, Meta reklam metni/hedefleme, site sayfaları, İşletme Profili).
Schedule::command('moxdop:compliance:scan')
    ->dailyAt((string) config('moxdop-sector-packs.scan_time', '09:45'))
    ->withoutOverlapping(60)
    ->name('compliance-scan-daily');

// Faz 6: site erişilebilirliği — her 5 dakikada site başına bir kuyruk işi (üst üste 2 hata = kesinti + telefon bildirimi).
Schedule::call(function (): void {
    if (! config('moxdop-assistant.uptime.enabled', true)) {
        return;
    }
    DigitalAsset::query()->operational()->where('type', 'website')->whereNotNull('primary_url')->pluck('digital_assets.id')
        ->each(fn ($id) => UptimeCheckJob::dispatch((int) $id));
})->everyFiveMinutes()->name('uptime-checks')->withoutOverlapping(5);

// Faz 6: zamanı gelen hatırlatıcılar telefona (her dakika).
Schedule::call(fn () => app(ReminderService::class)->dispatchDue())
    ->everyMinute()->name('reminders-due')->withoutOverlapping(2);

// Marka çalışma alanı: kanal başına AI analisti (Arama; Harita / Google Ads / Meta sınıfları eklenince) — her
// operasyonel marka için haftalık, markalar kuyruğa aralıklı verilir. Tek marka / kanal: --brand / --channel.
Artisan::command('moxdop:analyst:weekly {--brand= : Marka id veya adının bir parçası (ör. Panorama)} {--channel= : Only this channel}', function (): int {
    $engine = app(AnalystEngine::class);
    if ($this->option('brand') !== null) {
        try {
            $brand = ConsoleScope::brand((string) $this->option('brand'));
        } catch (ConsoleScopeException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }
        $channels = app(AnalystRegistry::class)->liveChannels();
        if ($this->option('channel') !== null && ! in_array((string) $this->option('channel'), $channels, true)) {
            $this->error('Bilinmeyen kanal: '.$this->option('channel').'. Geçerli: '.implode(', ', $channels));

            return 2;
        }
        $this->line('Marka #'.$brand->id.' '.$brand->name);
        foreach ($this->option('channel') !== null ? [(string) $this->option('channel')] : $channels as $channel) {
            $run = $engine->queue($brand, $channel, null, 'manual');
            $this->line($channel.': run '.$run->id.' '.$run->status);
        }

        return 0;
    }
    $this->line(json_encode($engine->queueWeekly(), JSON_UNESCAPED_UNICODE));

    return 0;
})->purpose('Queue the brand workspace AI analysts (every live channel × operational brand, staggered).');

Schedule::command('moxdop:analyst:weekly')
    ->weeklyOn(1, '07:40')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->when(fn (): bool => AiBudget::automaticAllowed('analyst.weekly'))
    ->name('analyst-weekly');

// Faz 2: keşfedilen varlıklar → marka adayları (yeni kaynaklar her gün; onaylı gruplar değişmez).
Artisan::command('moxdop:brand-candidates {--sync : Run now instead of queueing}', function (): void {
    // Delegated to Claude: grouping waits for Claude, so it always runs as the resumable job.
    if ($this->option('sync') && ! app(AiTaskQueue::class)->delegated(AiRouteKeys::BRAND_CANDIDATES)) {
        $summary = app(BrandCandidateBuilder::class)->refresh();
        $this->info(sprintf('Yeni kaynak %d · yeni aday %d · AI çağrısı %d (%s)', $summary['new_subjects'], $summary['candidates_created'], $summary['ai_calls'], $summary['ai_status']));
        if ($summary['ai_error'] !== null) {
            $this->error('AI hatası: '.$summary['ai_error'].' — eşleşmeyen hesaplar bir sonraki çalıştırmada yeniden denenir.');
        }

        return;
    }
    RefreshBrandCandidatesJob::dispatch();
    $this->info('Kuyruğa alındı.');
})->purpose('Group discovered websites / accounts into brand candidates (deterministic + one AI call per batch).');

Schedule::command('moxdop:brand-candidates')
    ->dailyAt('09:47')
    ->withoutOverlapping(60)
    ->name('brand-candidates');

// Faz 7: İşletme Profili — onaylı zamanlanmış gönderiler zamanı gelince Google'a gider (ADR-073).
Artisan::command('moxdop:gbp:publish-scheduled', function (): void {
    $this->info('Gönderilen: '.app(ExternalWriteService::class)->releaseScheduled());
})->purpose('Send the Admin-approved scheduled Business Profile posts whose time has come.');

Schedule::command('moxdop:gbp:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('gbp-publish-scheduled');

// İşletme Profili fotoğraf / video takvimi: günü gelen planlı yüklemeler profile gönderilir.
Artisan::command('moxdop:gbp:publish-scheduled-media', function (): void {
    $this->info('Gönderilen: '.app(PhotoPlan::class)->releaseDue());
})->purpose('Send the planned Business Profile photos and videos whose day has come.');

Schedule::command('moxdop:gbp:publish-scheduled-media')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('gbp-publish-scheduled-media');

// ADR-078: otomatik İşletme Profili gönderileri — her işletme için önümüzdeki 30 gün dolu tutulur (23 günün altına
// inince doldurulur), onaylananlar günü gelince yayınlanır, onaylanmamışların günü geçince düşer.
Artisan::command('moxdop:gbp:fill-post-queue {--force}', function (): void {
    $ids = GbpPostQueue::locations()->pluck('digital_assets.id');
    $ids->each(fn ($id) => FillGbpPostQueueJob::dispatch((int) $id, (bool) $this->option('force')));
    $this->info('Kuyruğa alınan işletme: '.$ids->count());
})->purpose('Plan the next 30 days of automatic Business Profile posts of every location of an operational brand.');

Schedule::command('moxdop:gbp:fill-post-queue')
    ->dailyAt('05:37')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('gbp-fill-post-queue');

// Günde 1 tık (yakup, 2026-10-14): the next days' planned posts of every location are read once more by AI; the
// operator's daily click on the Onarım masası approves the ones that passed.
Artisan::command('moxdop:gbp:review-posts', function (): void {
    $brands = GbpPostReview::brandsToCheck();
    foreach ($brands as $brandId) {
        ReviewGbpPostsJob::dispatch($brandId);
    }
    $this->info('Kontrole giden marka: '.count($brands));
})->purpose('AI-check the next days\' planned Business Profile posts for the daily send.');

Schedule::command('moxdop:gbp:review-posts')
    ->hourlyAt(17)
    ->withoutOverlapping(30)
    ->name('gbp-review-posts');

// Aşama 9 (2026-10-22): unanswered reviews of served profiles get a reply draft at night (Claude's queue). Since
// 2026-10-26 they wait on the brand's approval link; what the client approves goes to Google (ReviewApprovals).
Artisan::command('moxdop:gbp:reply-drafts', function (): void {
    $this->info('Taslağı istenen yorum: '.app(ReviewReplyCheck::class)->draftNight());
})->purpose('Ask reply drafts for unanswered Business Profile reviews (sent when the client approves them on the link).');

// Since 2026-11-13 every unanswered review of any age gets a draft, at most 300 per profile per day.
Schedule::command('moxdop:gbp:reply-drafts')
    ->dailyAt('03:40')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('gbp-reply-drafts');

Artisan::command('moxdop:gbp:publish-queue', function (): void {
    $approved = app(GbpPostReview::class)->approvePassed();
    $this->info(json_encode(['approved' => $approved] + app(GbpPostQueue::class)->publishDue(), JSON_UNESCAPED_UNICODE));
})->purpose('Approve the drafts whose check passed, publish the approved Business Profile posts whose time has come; expire drafts whose day passed.');

Schedule::command('moxdop:gbp:publish-queue')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('gbp-publish-queue');

// Faz 7: İşletme Profili sistem kontrolleri (profil standartları → öneriler; AI yok), operasyonel markalar.
Artisan::command('moxdop:gbp:suggestions', function (): void {
    $ids = DigitalAsset::query()->operational()->whereIn('type', ['google_business_profile', 'gbp'])->pluck('digital_assets.id');
    $ids->each(fn ($id) => SyncGbpSuggestionsJob::dispatch((int) $id));
    $this->info('Kuyruğa alınan profil: '.$ids->count());
})->purpose('Refresh the Business Profile system-check suggestions (failing profile standards) of operational brands.');

Schedule::command('moxdop:gbp:suggestions')
    ->dailyAt('06:52')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('gbp-suggestions-daily');

// Faz 4b site ekranı: rakipler (ayda bir), backlink doğrulama (haftada bir), SSL / alan adı bitişi (her gün).
Schedule::command('moxdop:site competitors')
    ->monthlyOn(3, '05:13')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(120)
    ->name('site-competitors');

Schedule::command('moxdop:site backlinks')
    ->weeklyOn(1, '05:43')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(120)
    ->name('site-backlinks-verify');

Schedule::command('moxdop:site expiry')
    ->dailyAt('05:27')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('site-expiry');
// Faz 4a: web sitesi haftalık yenileme — yeni sayfaların kategorisi, hizmet ↔ sayfa, küme ↔ sayfa, kullanılan ve
// değişen sayfaların özetleri. Yalnız operasyonel markaların siteleri (pasif müşteride AI yok).
Artisan::command('moxdop:site:weekly {--site= : One website asset id}', function (): void {
    $sites = DigitalAsset::query()->where('type', 'website')->whereNotNull('brand_id')
        ->whereIn('brand_id', Brand::query()->operational()->select('id'))
        ->when($this->option('site'), fn ($q, $id) => $q->whereKey((int) $id))
        ->orderBy('id')->pluck('id');
    $topics = app(ContentTopics::class);
    foreach ($sites as $siteId) {
        SiteOperations::dispatch((int) $siteId, SiteOperations::WEEKLY_REFRESH);
        if (($site = DigitalAsset::query()->find($siteId)) !== null) {
            $topics->sync($site);
        }
    }
    $this->info('Kuyruğa alınan site: '.$sites->count());
})->purpose('Queue the weekly website refresh (categories, service ↔ page, cluster ↔ page, summaries) of operational brands.');

// Haftalık döngü (yakup, 2026-10-16): Tuesday night the sites' pages are read again and matched to the clusters
// (kümeleme eşitlemesi), so Wednesday's idea run sees Monday's articles; the topic maps are brought up to date by rules.
Schedule::command('moxdop:site:weekly')
    ->weeklyOn(2, '20:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->when(fn (): bool => AiBudget::automaticAllowed('site.weekly_refresh'))
    ->name('site-weekly');

// İçerik fikir havuzu (yakup, 2026-10-06: "havuzda her koşulda her dilde 20 içerik fikri olsun, üstüne haftalık
// otomatik üretim"; 2026-10-09 "fikir üret butonuna basmayayım"): at 09:17 and 15:17 each operational site with matched clusters gets every active language's pool of
// waiting titles back to ContentCoverage::POOL; on Monday each language also gets the brand's weekly number of fresh
// ideas on top, and in the first week of the month the out-of-cluster opportunities. Only titles: an article is
// written only after the operator approves it.
// Haftalık döngü (yakup, 2026-10-16): the idea run of the week is Wednesday 06:00 (--weekly): each site gets its
// rhythm's new articles and updates from the topic maps of its active services; the twice-daily runs only fill the
// pools of sites still in their one-off back-dated fill and start Eşleştir where clusters are not matched yet.
Artisan::command('moxdop:content:weekly-titles {--site= : One website asset id} {--weekly : The week\'s ideas (Wednesday)} {--discover : Also out-of-cluster opportunities}', function (ContentCoverage $coverage): void {
    $today = now('Europe/Istanbul');
    $weekly = (bool) $this->option('weekly');
    $discover = $this->option('discover') || ($weekly && $today->day <= 7);
    $matching = $this->option('site') === null ? $coverage->startMatching() : [];
    $needs = $coverage->needs($weekly, $this->option('site') !== null ? (int) $this->option('site') : null);
    foreach ($needs as $need) {
        SiteOperations::dispatch($need['site_id'], SiteOperations::WEEKLY_CONTENT, array_intersect_key($need, array_flip(['wants', 'cycle'])));
    }
    $sites = array_column($needs, 'site_id');
    if ($discover) {
        foreach ($sites as $siteId) {
            SiteOperations::dispatch($siteId, SiteOperations::DISCOVERY);
        }
    }
    $this->info(($matching !== [] ? count($matching).' sitede küme eşleştirmesi başlatıldı. ' : '').'Fikir havuzu: '.count($sites).' site, '.array_sum(array_map(fn (array $n): int => count($n['wants']), $needs)).' dil, '.array_sum(array_map(fn (array $n): int => array_sum($n['wants']), $needs)).' başlık istendi'.($discover ? ' (kümeler dışı fırsatlarla)' : '').'.');
})->purpose('Wednesday (--weekly): the week\'s content ideas of every site from its topic maps; otherwise the pools of back-dated fills.');

// Marka tamamlama (yakup, 2026-10-07 "Hemen kullan"): brands missing services, places, sector, context or the Search
// Console / GA4 match get an "Otomatik kur" run by themselves, applied when ready; before the morning content run.
Artisan::command('moxdop:brands:autofill {--brand= : One brand id}', function (BrandAutofill $autofill): void {
    $out = $autofill->run($this->option('brand') !== null ? (int) $this->option('brand') : null);
    $this->info('Marka tamamlama: '.collect($out)->map(fn (int $n, string $k): string => $k.' '.$n)->implode(', '));
})->purpose('Fill missing brand facts with an automatic Otomatik kur run and apply it.');

Schedule::command('moxdop:brands:autofill')
    ->dailyAt('02:40')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('brands-autofill');

// Marka verisi denetimi (yakup, 2026-10-09 "bana onaylamak kalsın"): places and services without evidence, profile
// addresses and places the site keeps naming go to the Onarım masası as approval rows (no AI, nothing applied by itself).
Artisan::command('moxdop:brands:audit {--brand= : One brand id}', function (BrandDataAudit $audit): void {
    $out = $audit->run($this->option('brand') !== null ? (int) $this->option('brand') : null);
    $this->info(sprintf('Marka verisi denetimi: %d marka, %d yeni onay satırı, %d satır kapandı.', $out['brands'], $out['proposed'], $out['closed']));
})->purpose('Check brand places and services against their evidence and put the changes on the Onarım masası.');

Schedule::command('moxdop:brands:audit')
    ->dailyAt('03:20')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('brands-data-audit');

// Claude marka denetimi (yakup, 2026-10-11): after the rules, Claude reads each active brand whose services, places,
// conversions or page languages changed and puts evidenced changes on the Onarım masası (nothing applied by itself).
Artisan::command('moxdop:brands:review {--brand= : One brand id, reviewed now} {--force : Review even when nothing changed}', function (BrandDataReview $review): int {
    if ($this->option('brand') !== null) {
        $brand = Brand::query()->find((int) $this->option('brand'));
        if ($brand === null) {
            $this->error('Marka bulunamadı.');

            return 1;
        }
        $out = $review->run($brand, (bool) $this->option('force'));
        $this->info('Claude marka denetimi: '.$out['status'].(isset($out['proposed']) ? ', '.$out['proposed'].' yeni onay satırı, '.$out['dropped'].' öneri elendi' : '')
            .(isset($out['message']) ? ' ('.$out['message'].')' : '').'.');

        return 0;
    }
    $count = 0;
    Brand::query()->operational()->orderBy('id')->each(function (Brand $brand) use (&$count): void {
        BrandDataReview::queue($brand, (bool) $this->option('force'));
        $count++;
    });
    $this->info(sprintf('Claude marka denetimi: %d marka kuyruğa alındı.', $count));

    return 0;
})->purpose('Queue the Claude brand data review (services, places, conversions) for the active brands.');

Schedule::command('moxdop:brands:review')
    ->dailyAt('03:50')
    ->timezone('Europe/Istanbul')
    ->when(fn (): bool => AiBudget::automaticAllowed(BrandDataReviewAgent::OPERATION))
    ->withoutOverlapping(60)
    ->name('brands-data-review');

// Bing Webmaster (yakup, 2026-10-07): ChatGPT search reads Bing's index; every morning the sites are matched again and
// their weekly Bing searches read (read only).
Artisan::command('moxdop:bing:collect', function (BingWebmasterSync $sync): void {
    if (! BingWebmasterClient::configured()) {
        $this->info('Bing anahtarı yok; atlandı.');

        return;
    }
    $match = $sync->match();
    $out = $sync->collect();
    $this->info(sprintf('Bing: %d site, %d eşleşti, %d satır, %d hata.', $match['sites'], $match['matched'], $out['rows'], $out['failed']));
})->purpose('Match Bing Webmaster sites to websites and read their search queries.');

// Backlink Faz 0 (yakup 2026-10-26): who links to each site, from Bing Webmaster every week (Google's Links report has
// no API). New links are added, the ones Bing no longer lists are marked kaldırıldı.
Artisan::command('moxdop:bing:backlinks {--site= : Website asset id}', function (BingBacklinkSync $sync): void {
    if (! BingWebmasterClient::configured()) {
        $this->info('Bing anahtarı yok; atlandı.');

        return;
    }
    $site = $this->option('site');
    $out = $sync->collect(is_numeric($site) ? (int) $site : null);
    $this->info(sprintf('Bing bağlantıları: %d site, %d bağlantı, %d yeni, %d kaybolan, %d hata.', $out['sites'], $out['links'], $out['new'], $out['lost'], $out['failed']));
})->purpose('Read the sites\' inbound links from Bing Webmaster into Bağlantı verenler.');

// Anılma fırsatları (yakup, 2026-10-07): directories / news sites Google shows for the brands' own searches become link
// sources (Rakipler SERPs, rules only). The competitor refresh does it too; this weekly round covers every brand.
Artisan::command('moxdop:mentions:sync', function (SerpMentionSources $mentions): void {
    $added = 0;
    foreach (Brand::query()->operational()->orderBy('id')->get() as $brand) {
        $added += $mentions->sync($brand)['added'];
    }
    $this->info('Anılma fırsatları: '.$added.' yeni kaynak.');
})->purpose('Add directories and news sites ranking for the brands\' searches as link sources.');

Schedule::command('moxdop:mentions:sync')
    ->weeklyOn(1, '07:25')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('mentions-sync');

Schedule::command('moxdop:bing:collect')
    ->dailyAt('07:05')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('bing-collect');

// Bağlantı masası (Backlink hizmeti, yakup 2026-11-06): every Monday each serviced brand's target pages are read again
// and its desk is filled up to its package (lost links first, then its own candidates, then the shared pool); Claude
// writes each new row's material. Nothing is sent: the operator applies or sends with a click.
Artisan::command('moxdop:links:desk {--brand= : Brand id}', function (LinkDesk $desk): void {
    $brandId = $this->option('brand');
    $brands = Brand::query()->operational()->when(is_numeric($brandId), fn ($q) => $q->whereKey((int) $brandId))->orderBy('id')->get();
    $added = 0;
    $targets = 0;
    foreach ($brands as $brand) {
        try {
            app(LinkTargets::class)->measure($brand);
            $out = $desk->fill($brand);
            $added += $out['added'];
            $targets += $out['targets']['picked'];
        } catch (Throwable $error) {
            report($error);
        }
    }
    $this->info(sprintf('Bağlantı masası: %d marka, %d yeni hedef sayfa, %d yeni satır.', $brands->count(), $targets, $added));
})->purpose('Pick the brands\' link target pages and fill the Bağlantı masası up to each package.');

// Kalite kapısı (Backlink hizmeti, 2026-11-06): new pool sources are opened and judged every morning before any brand
// is offered them (rules first, Claude for the rest).
Artisan::command('moxdop:links:gate', function (): void {
    $batches = 0;
    $ids = LinkSourceGate::waiting(LinkSourceGate::BATCH * 5)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    foreach (array_chunk($ids, LinkSourceGate::BATCH) as $chunk) {
        CheckLinkSourcesJob::dispatch($chunk);
        $batches++;
    }
    $this->info(sprintf('Kalite kapısı: %d kaynak, %d parti.', count($ids), $batches));
})->purpose('Check the new link sources of the shared pool before they are offered to brands.');

Schedule::command('moxdop:links:gate')
    ->dailyAt('06:50')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('links-gate');

// E-posta takibi ve anılmalar (Backlink hizmeti adım 3, 2026-11-06): rows that brought nothing leave the desk (21 days
// after a mail, 45 after a form), and each brand's Google Alerts feed is read for pages that name it without a link.
Artisan::command('moxdop:links:daily', function (): void {
    $dropped = LinkMailer::giveUp();
    [$read, $added] = [0, 0];
    $mentions = app(LinkMentions::class);
    foreach (Brand::query()->operational()->whereNotNull('link_alert_feed')->orderBy('id')->get() as $brand) {
        $out = $mentions->read($brand);
        [$read, $added] = [$read + $out['read'], $added + $out['added']];
    }
    $this->info(sprintf('Bağlantılar: %d satır kapandı, %d anılma sayfası okundu, %d satır eklendi.', $dropped, $read, $added));
})->purpose('Close link desk rows with no answer and read the brands\' Google Alerts feeds for unlinked mentions.');

Schedule::command('moxdop:links:daily')
    ->dailyAt('07:10')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->runInBackground()
    ->name('links-daily');

Schedule::command('moxdop:links:desk')
    ->weeklyOn(1, '07:40')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(120)
    ->name('links-desk');

Schedule::command('moxdop:bing:backlinks')
    ->weeklyOn(0, '06:35')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(180)
    ->name('bing-backlinks');

Schedule::command('moxdop:content:weekly-titles')
    ->twiceDaily(9, 15, 17)
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->when(fn (): bool => ContentCoverage::automaticAllowed())
    ->name('content-weekly-titles');

Schedule::command('moxdop:content:weekly-titles --weekly')
    ->weeklyOn(3, '06:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->when(fn (): bool => ContentCoverage::automaticAllowed())
    ->name('content-week-ideas');

// Haftalık döngü, pazartesi (yakup, 2026-10-16): the week's new articles of every site (written backlog first, then
// Wednesday's ideas) get Monday / Wednesday / Friday dates and are written with their translations, then AI-checked;
// the Monday click on the Onarım masası sends them scheduled for their days. Aşama 8 (2026-10-22): Wednesday's ideas
// and the week's updates are proposed as the week's plan and wait for "Tümünü onayla" (Komuta, İçerik).
Artisan::command('moxdop:content:week {--site= : One website asset id}', function (ContentAutopilot $autopilot): void {
    $actor = ContentAutopilot::actor();
    if ($actor === null) {
        $this->warn('Aktif Admin yok; haftanın yazıları planlanmadı.');

        return;
    }
    $planned = 0;
    $proposed = 0;
    $sites = 0;
    $failedSites = [];
    // Every idea of a site is read with its written article; the default limit was too small for sites with hundreds.
    @ini_set('memory_limit', '1024M');
    foreach (ContentAutopilot::sites() as $site) {
        if ($this->option('site') !== null && (int) $this->option('site') !== (int) $site->id) {
            continue;
        }
        // One site's fault (or a site with very many written ideas) must not leave the other sites without their week
        // (2 of the last 3 Monday runs ended early, 2026-11-28).
        try {
            $result = $autopilot->planWeek($site, $actor);
        } catch (Throwable $exception) {
            report($exception);
            $failedSites[] = (string) ($site->name ?? $site->id);

            continue;
        }
        $planned += $result['planned'];
        $proposed += $result['proposed'];
        $sites += $result['planned'] + $result['proposed'] > 0 ? 1 : 0;
        gc_collect_cycles();
    }
    $this->info($sites.' sitede '.$planned.' onaylı yazı bu haftaya tarihlendi, '.$proposed.' plan satırı onay bekliyor.'
        .($failedSites !== [] ? ' Planlanamayan siteler: '.implode(', ', $failedSites).'.' : ''));
    // Pazartesi tek onay: the week's plan lands in Yapılacaklar as one line.
    try {
        if ($this->option('site') === null) {
            app(ContentWeekPlan::class)->announce($actor);
        }
    } catch (Throwable $exception) {
        report($exception);
    }
    // Günlük blog: Monday's one-line report of last week's articles to the owner's phone.
    try {
        if ($this->option('site') === null && ($report = app(DailyBlog::class)->weeklyReport()) !== null) {
            $this->info($report);
        }
    } catch (Throwable $exception) {
        report($exception);
    }
})->purpose('Date the week\'s new articles of every site (Mon / Wed / Fri), write and AI-check them for the Monday click');

Schedule::command('moxdop:content:week')
    ->weeklyOn(1, '05:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->when(fn (): bool => ContentCoverage::automaticAllowed())
    ->name('content-week');

// Geriye dönük doldurma (yakup, 2026-10-16): once for the existing sites, the back-dated "2 günde 1" fill stays only
// where no own post was published in the last 60 days; run on deploy.
Artisan::command('moxdop:content:backfill-scope', function (ContentAutopilot $autopilot): void {
    $out = $autopilot->scopeBackfill();
    $this->info($out['eligible'].' sitede geriye dönük doldurma sürüyor, '.$out['off'].' sitede kapandı; '.$out['freed'].' yazının tarihi bırakıldı (haftalık döngüye geçer).');
})->purpose('Keep the back-dated content fill only on sites without an own post in the last 60 days (one-off)');

// Markasız site (yakup, 2026-10-20): what was already waiting for websites without a brand stops (SEO / content writes,
// the back-dated fill, the AI tasks of their site operations). Run on deploy; safe to run again.
Artisan::command('moxdop:sites:stop-brandless', function (): void {
    $out = BrandlessSites::stopPending();
    $this->info(sprintf('Markasız ve içerik/SEO kapalı sitelerde %d bekleyen yazma iptal edildi, %d geriye dönük doldurma kapandı, %d AI işi, %d içerik/onarım satırı kapandı.', $out['writes'], $out['backfills'], $out['tasks'], $out['suggestions']));
})->purpose('Stop the automatic work still waiting for websites without a brand (they are only built, never serviced)');

// İçerik işleri hiç beklemez (yakup, 2026-10-12): titles, articles and translations that wait behind other jobs or in
// the Claude queue start again on the content queue; the pool of every site is filled back. Run once on deploy.
Artisan::command('moxdop:content:rescue', function (ContentCoverage $coverage): void {
    $consumed = AiTask::query()->whereIn('status', [AiTask::PENDING, AiTask::CLAIMED])->whereIn('operation', AiBudget::CONTENT_OPERATIONS)
        ->update(['status' => AiTask::CONSUMED, 'consumed_at' => now(), 'error' => 'İçerik işi Claude kuyruğunda beklemez: API ile yeniden başlatıldı.']);
    $articles = 0;
    $translations = 0;
    Suggestion::query()->where('channel', 'search')->where('action_type', SiteSuggestionTypes::CONTENT)->where('status', Suggestion::APPROVED)
        ->whereNull('action->article_write_id')->whereHas('brand', fn ($brand) => $brand->operational())->orderBy('id')->get()
        ->each(function (Suggestion $idea) use (&$articles, &$translations): void {
            $action = (array) $idea->action;
            $site = DigitalAsset::query()->where('type', 'website')->find((int) ($action['site_id'] ?? 0));
            if ($site === null || isset($action['article_blocked'])) {
                return;
            }
            if (! is_array($action['article'] ?? null)) {
                SiteOperations::moveToContentQueue((int) $site->id, SiteOperations::WRITE_ARTICLE, ['suggestion_id' => (int) $idea->id]);
                $articles++;

                return;
            }
            $written = [(string) (data_get($action, 'article.language') ?: ContentPlanner::articleLanguage($idea, $site)), ...array_keys(array_filter((array) ($action['translations'] ?? []), 'is_array'))];
            foreach (array_diff(ContentPlanner::siteLanguages($site), $written) as $language) {
                SiteOperations::moveToContentQueue((int) $site->id, SiteOperations::WRITE_ARTICLE, ['suggestion_id' => (int) $idea->id, 'language' => $language]);
                $translations++;
            }
        });
    $pools = 0;
    foreach ($coverage->needs() as $need) {
        SiteOperations::moveToContentQueue($need['site_id'], SiteOperations::WEEKLY_CONTENT, ['wants' => $need['wants']]);
        $pools++;
    }
    $this->info(sprintf('%d yazı, %d çeviri, %d site havuzu içerik kuyruğunda yeniden başladı; %d Claude kuyruğu işi kapandı.', $articles, $translations, $pools, $consumed));
})->purpose('Start waiting content work (titles, articles, translations) again on the content queue');

// A Turkish idea never names a /de/ page (opcklinik.com, 2026-10-12): waiting ideas get a page of their own language.
Artisan::command('moxdop:content:fix-languages', function (ContentPlanner $planner): void {
    $counts = $planner->repairLanguageTargets();
    $this->info(sprintf('%d güncelleme fikri yeni yazıya döndü, %d yeni yazı adresi düzeldi.', $counts['updates'], $counts['addresses']));
})->purpose('Point waiting content ideas at pages and addresses of their own language');

// Zamanlama kaçırıldı (yakup, 2026-11-28): a scheduled article whose hour has passed goes out; the site's own scheduler is called.
Artisan::command('moxdop:content:wake-schedules', function (ContentPosts $posts): void {
    $out = $posts->wakeDue(ContentAutopilot::actor());
    $this->info(sprintf('%d site uyandırıldı: %d yazının saati geçmişti, %d yazı hâlâ bekliyor, %d yazı yeniden zamanlandı.', $out['sites'], $out['due'], $out['left'], $out['rescheduled']));
})->purpose('Call the scheduler of sites whose scheduled articles are past their hour');

Schedule::command('moxdop:content:wake-schedules')
    ->everyTenMinutes()
    ->withoutOverlapping(15)
    ->name('content-wake-schedules');

// Eksik fotoğraf (yakup, 2026-11-30): subjects whose articles went out without a photo become one job per brand in Yapılacaklar.
Artisan::command('moxdop:content:image-needs', function (ContentImageNeeds $needs): void {
    $out = $needs->ask(ContentAutopilot::actor());
    $this->info(sprintf('%d markada görselsiz yazı var, %d iş Yapılacaklar\'a eklendi.', $out['brands'], $out['asked']));
})->purpose('Ask the operator once a week for photos of subjects whose articles went out without an image');

Schedule::command('moxdop:content:image-needs')
    ->weeklyOn(1, '09:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('content-image-needs');

// Hedef koruması (yakup, 2026-11-28): a waiting update idea never rewrites a page of another subject; it becomes a new article.
Artisan::command('moxdop:content:fix-targets', function (ContentPlanner $planner): void {
    $this->info(sprintf('%d güncelleme fikri yeni yazıya döndü.', $planner->repairSubjectTargets()));
})->purpose('Turn waiting update ideas that point at a page of another subject into new articles');

Schedule::command('moxdop:content:fix-targets')
    ->dailyAt('04:40')
    ->withoutOverlapping(30)
    ->name('content-fix-targets');

// Taslakta / Yayında (yakup, 2026-10-12): every hour each site with sent articles says where their posts stand.
Artisan::command('moxdop:content:post-status {--site= : One website asset id}', function (): void {
    $sites = ContentPosts::sentIdeas()->map(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id'))->filter()->unique()
        ->when($this->option('site') !== null, fn ($ids) => $ids->intersect([(int) $this->option('site')]));
    $sites->each(fn (int $siteId) => SyncContentPostsJob::dispatch($siteId));
    $this->info($sites->count().' site soruldu.');
})->purpose('Ask the sites where the articles MoxDOP sent stand (draft, scheduled, published)');

Schedule::command('moxdop:content:post-status')
    ->hourlyAt(23)
    ->withoutOverlapping(30)
    ->name('content-post-status');

// İçerik otopilotu (yakup, 2026-10-14): every site gets a date every two days from its last post (last 60 days at most),
// each date an idea whose article is written with its translations, then read once more by AI. Nothing is sent here:
// the checked articles wait for the operator's daily click on the Onarım masası ("Günde 1 tık").
Artisan::command('moxdop:content:autopilot {--site= : One website asset id}', function (ContentAutopilot $autopilot): void {
    $actor = ContentAutopilot::actor();
    if ($actor === null) {
        $this->warn('Aktif Admin yok; otopilot başlık onaylamaz.');

        return;
    }
    $planned = 0;
    foreach (ContentAutopilot::sites() as $site) {
        if ($this->option('site') !== null && (int) $this->option('site') !== (int) $site->id) {
            continue;
        }
        $planned += $autopilot->plan($site, $actor)['planned'];
        SiteOperations::dispatch((int) $site->id, SiteOperations::CONTENT_AUTOPILOT);
    }
    // Pazartesi tek onay: once the week is approved, checked articles go to their sites dated for their days without a daily click.
    if ($this->option('site') === null && ContentWeekPlan::weekApproved()) {
        try {
            $autopilot->sendReady($actor);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
    // Günlük blog (yakup 2026-11-12): moximu.com's own line, published at its slots without a click; no job of its own.
    $daily = $this->option('site') === null ? app(DailyBlog::class)->run($actor) : ['started' => 0, 'sent' => 0];
    // Hekim yorumu (yakup 2026-11-13): a hekim's new Google review on Moximu's own profile becomes a post for his approval.
    if ($this->option('site') === null) {
        app(ClientPosts::class)->reviews();
    }
    $this->info($planned.' yeni tarih planlandı. Günlük blog: '.$daily['started'].' yazı başladı, '.$daily['sent'].' yazı yayına planlandı.');
})->purpose('Date every site\'s next articles (one every two days), write them and AI-check them for the daily send');

// Otomatik onarım (yakup, 2026-10-14): at night the prepared desk rows are read once more by AI, the most useful first
// (no Google Ads, Meta, 301s, page text or opening hours). Nothing is written: the daily click approves what passed.
Artisan::command('moxdop:repair:autopilot', function (): void {
    ReviewRepairRowsJob::dispatch();
    $this->info('Onarım kontrolü kuyruğa alındı.');
})->purpose('AI-check the next prepared Onarım masası rows for the daily send (nothing is written).');

Schedule::command('moxdop:repair:autopilot')
    ->cron('5,35 0-6 * * *')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->when(fn (): bool => AiBudget::automaticAllowed(AiRouteKeys::REPAIR_REVIEW))
    ->name('repair-autopilot');

// Karar bekleme süresi: low-risk site rows and the articles of sites that already carry ours, checked two days ago
// and not touched since, go by themselves. Review replies never do.
Schedule::call(function (): void {
    app(RepairAutopilot::class)->autoSend();
    app(ContentAutopilot::class)->autoSend();
})->dailyAt('07:40')->timezone('Europe/Istanbul')->name('repair-auto-send')->withoutOverlapping(30);

// Reklama geri bildirim: appointments and arrivals of people who came from an ad go to the brand's Google Ads account
// as offline conversions, a day after they happen (a younger click is not known to Google yet).
Schedule::call(fn () => app(AdFeedback::class)->send())
    ->dailyAt('06:50')->timezone('Europe/Istanbul')->name('ad-feedback-send')->withoutOverlapping(30);

// Rapor taslağı: in the first week of a month every paying brand without a session gets last month's report as a draft.
Schedule::call(fn () => app(ReportDraft::class)->run())
    ->dailyAt('06:20')->timezone('Europe/Istanbul')->when(fn (): bool => now('Europe/Istanbul')->day <= 7)->name('report-draft')->withoutOverlapping(30);

// Reklam hesabı harcama kuralı (yakup 2026-10-20 / 2026-11-07): dormant_days (30) without spend, or paused as the
// customer's decision, and the account is Pasif: its open work goes quiet, nobody is asked; it opens again by itself
// once the weekly spend check sees spend (DormantAdWork).
Artisan::command('moxdop:ads:quiet-dormant', function (DormantAdWork $work): void {
    $result = $work->sync();
    $this->info($result['quiet'].' iş sessizde, '.$result['reopened'].' iş yeniden açıldı.');
    // Marka başına "yeni düzen": rows opened by bulk updates since last night are set aside too (no job of its own).
    $this->info(app(NewOrder::class)->sweep().' satır yeni düzendeki markalarda kenara alındı.');
})->purpose('Snooze the open work of Pasif ad accounts (no spend for dormant_days); reopen it when they spend again');

Schedule::command('moxdop:ads:quiet-dormant')
    ->dailyAt('05:40')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('ads-quiet-dormant');

// Yanlış çakışmaları ayıklama (yakup, 2026-10-19): at night Claude reads each open overlap once; a wrong pairing closes,
// a 301 between different questions becomes "Metni ayır". Nothing is written to a site.
Artisan::command('moxdop:overlaps:check', function (): void {
    CheckOverlapsJob::dispatch();
    $this->info('Çakışma kontrolü kuyruğa alındı.');
})->purpose('Claude reads each open cluster overlap once: wrong pairings close, different questions are never 301d (nothing is written).');

Schedule::command('moxdop:overlaps:check')
    ->cron('20 1-6 * * *')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->when(fn (): bool => AiBudget::automaticAllowed(AiRouteKeys::OVERLAP_CHECK))
    ->name('overlaps-check');

// Kapı sayfaları (yakup, 2026-10-22: "sadece riskli olanları kaldır"): Claude reads each template page's title once; a page
// naming another business / person or an unserved place becomes a noindex row on Onarım masası. Nothing is written to a site.
Artisan::command('moxdop:site:doorway-check', function (): void {
    CheckDoorwayPagesJob::dispatch();
    $this->info('Kapı sayfası kontrolü kuyruğa alındı.');
})->purpose('Claude reads template pages once: those naming another business or an unserved place go to Onarım masası as noindex rows (nothing is written).');

// Daily since 2026-10-25 (yakup: protect the Claude quota); template pages change rarely.
Schedule::command('moxdop:site:doorway-check')
    ->dailyAt('04:35')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->when(fn (): bool => AiBudget::automaticAllowed(AiRouteKeys::SITE_DOORWAY_CHECK))
    ->name('site-doorway-check');

Schedule::command('moxdop:content:autopilot')
    ->cron('7,27,47 * * * *')
    ->withoutOverlapping(30)
    ->when(fn (): bool => ContentCoverage::automaticAllowed())
    ->name('content-autopilot');

// Yeni yazım kuralı (yakup, 2026-10-15): the dated articles not sent yet are planned again by the cluster map and written
// again with the new rules (once; run on deploy).
Artisan::command('moxdop:content:rework', function (ContentAutopilot $autopilot): void {
    $result = $autopilot->rework();
    $this->info($result['rewrite'].' yazı yeniden yazılıyor, '.$result['update'].' fikir mevcut sayfanın güncellemesine döndü, '.$result['closed'].' fikir kapandı, '.$result['recheck'].' yazı yeniden kontrol ediliyor.');
})->purpose('Re-plan the unsent articles written before the new rules by the cluster map and write them again; re-check held new ones');

// Gönderilemeyen taslaklar (yakup, 2026-10-19): articles whose WordPress draft write failed (Avrupadent 14 Oct) go back
// to "send" instead of standing as drafts WordPress never got (once; run on deploy).
Artisan::command('moxdop:content:release-failed-drafts', function (ContentPlanner $planner): void {
    $this->info($planner->releaseFailedDrafts().' yazı yeniden gönderilebilir.');
})->purpose('Return ideas whose WordPress draft write failed to the send step');

// Küme bağları ve ölçüm (yakup, 2026-10-15): a live MoxDOP article gets a link from its cluster's main page (an Onarım
// masası row, applied on approval); one Google never showed in 90 days gets a "güçlendir" idea.
Artisan::command('moxdop:content:cluster-links', function (ClusterLinks $links): void {
    $result = $links->run();
    $this->info($result['links'].' ana sayfa bağlantısı, '.$result['siblings'].' kardeş yazı bağlantısı, '.$result['weak'].' görünmeyen yazı ve '.$result['refresh'].' 4–20. sıradaki yazı için güçlendirme fikri eklendi.');
})->purpose('Link live articles from their cluster main page and flag articles Google never showed in 90 days');

Schedule::command('moxdop:content:cluster-links')
    ->dailyAt('05:17')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('content-cluster-links');

// Küme çakışmaları: rebuilt every night from the stored match (no AI, no site call), so a rule change or a page that
// changed since the last Eşleştir run closes stale overlaps (for example an /en/ page proposed into a Turkish page).
Schedule::command('moxdop:clusters:sync-overlaps')
    ->dailyAt('04:37')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('clusters-sync-overlaps');

// Faz 6: Meta sistem kontrolleri (en çok 10 kontrol → öneriler; AI yok), operasyonel markalar.
Artisan::command('moxdop:meta:suggestions', function (): void {
    $ids = DigitalAsset::query()->operational()->where('type', 'meta_ads')->pluck('digital_assets.id');
    $ids->each(fn ($id) => SyncMetaSuggestionsJob::dispatch((int) $id));
    $this->info('Kuyruğa alınan Meta hesabı: '.$ids->count());
})->purpose('Refresh the Meta system-check suggestions of operational brands.');

Schedule::command('moxdop:meta:suggestions')
    ->dailyAt('06:56')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('meta-suggestions-daily');

// Hizmet ortalaması: every Meta / Google Ads account's 30-day numbers per brand service and Meta campaign (rules, no AI),
// plus every website's and Business Profile's per-service numbers for Kazananlar, after the morning collection passes.
Artisan::command('moxdop:ads:service-stats', function (): void {
    $this->info('Kuyruğa alınan varlık: '.AdsCatchUp::queueServiceStats());
})->purpose('Rebuild the cross-brand ad numbers per service (hizmet ortalaması) and the Meta campaign rows.');

Schedule::command('moxdop:ads:service-stats')
    ->dailyAt('07:43')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('ads-service-stats-daily');

// Kazananlar: every service's channel leaders and overall ranking of the day (rules), for "yükselenler / düşenler" and
// "liderlik değişimleri"; after the morning per-service numbers.
Artisan::command('moxdop:ads:winners-snapshot', function (): void {
    $this->info('Kaydedilen hizmet: '.app(Winners::class)->snapshot());
})->purpose('Store today\'s winners per service (leaders and ranking).');

Schedule::command('moxdop:ads:winners-snapshot')
    ->dailyAt('10:13')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('ads-winners-snapshot-daily');

// Hourly catch-up: a deploy or a missed morning run must not leave Meta / Kazananlar empty until the next day.
Artisan::command('moxdop:ads:catch-up', function (): void {
    $done = app(AdsCatchUp::class)->run();
    $this->info('Hizmet satırları: '.$done['service_stats'].' · kırılım çekimi: '.$done['breakdowns'].' · kazanan kaydı: '.$done['snapshot']);
})->purpose('Rebuild stale per-service rows, fetch missing Meta breakdowns and take a missing winners snapshot.');

Schedule::command('moxdop:ads:catch-up')
    ->hourlyAt(27)
    ->withoutOverlapping(30)
    ->name('ads-catch-up-hourly');

// Marka takibi: a brand's per-service rows and its file / card are built again once all of its accounts finished
// collecting and one brought new data (the nightly fixed-time runs stay as the safety net).
Artisan::command('moxdop:brands:follow-up', function (BrandFollowUp $followUp): void {
    $out = $followUp->run();
    $this->info(sprintf('Marka takibi: %d marka, %d yeniden kuruldu, %d hâlâ toplanıyor.', $out['brands'], $out['followed'], $out['busy']));
})->purpose('Rebuild the per-service rows and brand files of brands whose accounts finished collecting new data.');

Schedule::command('moxdop:brands:follow-up')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15)
    ->name('brands-follow-up');

// Faz 5: Google Ads sistem kontrolleri (≤10 kontrol → öneriler; AI yok), operasyonel markalar.
Artisan::command('moxdop:google-ads:suggestions', function (): void {
    $ids = DigitalAsset::query()->operational()->where('type', 'google_ads')->whereNotNull('brand_id')->pluck('digital_assets.id');
    $ids->each(fn ($id) => SyncGoogleAdsSuggestionsJob::dispatch((int) $id));
    $this->info('Kuyruğa alınan Google Ads hesabı: '.$ids->count());
})->purpose('Refresh the Google Ads system-check suggestions of operational brands.');

Schedule::command('moxdop:google-ads:suggestions')
    ->dailyAt('07:07')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('google-ads-suggestions-daily');

// Google Ads menüsü (yakup 2026-10-19): her pazartesi son 14 günde harcayan hesapların arama terimleri AI ile incelenir;
// negatif önerileri Google Ads › Arama terimleri sekmesine düşer, Admin onaylamadan hiçbir şey yazılmaz.
Artisan::command('moxdop:google-ads:weekly-terms', function (GoogleAdsAssistant $assistant, GoogleAdsScreen $screen): void {
    $queued = 0;
    foreach (DigitalAsset::query()->operational()->where('type', 'google_ads')->whereNotNull('brand_id')->get() as $asset) {
        if ((float) ($screen->overview($asset, 14)['current']['cost'] ?? 0) <= 0) {
            continue;
        }
        try {
            $assistant->queue($asset, GoogleAdsAssistant::OP_TERMS);
            $queued++;
        } catch (ValidationException $exception) {
            $this->warn($asset->id.': '.collect($exception->errors())->flatten()->first());
        }
    }
    $this->info('Arama terimi incelemesi kuyruğa alınan hesap: '.$queued);
})->purpose('Queue the weekly AI search-term review of every Google Ads account that spent in the last 14 days.');

Schedule::command('moxdop:google-ads:weekly-terms')
    ->weeklyOn(1, '06:20')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('google-ads-weekly-terms');

// Microsoft Clarity: sitelerin günlük ziyaretçi davranışı (öfkeli / çalışmayan tıklama, hızlı geri dönüş, JS hatası,
// kaydırma) → Genel işler › Teknik sağlık. Proje başına günde bir istek (API sınırı günde 10). AI yok.
Artisan::command('moxdop:clarity:pull {--site= : One website asset id}', function (): void {
    $ids = ClarityProject::query()->where('enabled', true)
        ->whereIn('website_asset_id', DigitalAsset::query()->operational()->where('type', 'website')->select('digital_assets.id'))
        ->when($this->option('site'), fn ($q, $id) => $q->where('website_asset_id', (int) $id))
        ->pluck('website_asset_id');
    $ids->each(fn ($id) => PullClarityJob::dispatch((int) $id));
    $this->info('Kuyruğa alınan site: '.$ids->count());
})->purpose('Queue the daily Microsoft Clarity behaviour pull (and its rules) of operational websites.');

Schedule::command('moxdop:clarity:pull')
    ->dailyAt('07:03')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('clarity-pull-daily');

// Faz 9: sonuç takibi — uygulanan işlerin (onarım masası dahil) 30. ve 90. gün ölçümü; eşit önce / sonra dönemleri, her nokta bir kez.
Schedule::command('moxdop:outcomes:measure')
    ->dailyAt('07:13')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('outcomes-measure');

// Sayfa puanı (docs/product/CONTENT_IDEAS_BLUEPRINT.md §3): after the night's Search Console collections.
Schedule::command('moxdop:clusters:score-pages')
    ->dailyAt('07:10')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(120)
    ->name('clusters-score-pages');

// Hata merkezi: one morning notice with what needs the operator (ErrorTriage `you` + `code`); nothing when all is fine.
Artisan::command('moxdop:ops:error-digest', function (ErrorTriage $triage, QueryNotifier $notifier): void {
    $counts = $triage->counts();
    $you = (int) ($counts[ErrorTriage::YOU] ?? 0);
    $code = (int) ($counts[ErrorTriage::CODE] ?? 0);
    if ($you + $code === 0) {
        $this->info('Hata merkezi: nothing needs the operator.');

        return;
    }
    $parts = array_filter([$you > 0 ? $you.' iş seni bekliyor' : null, $code > 0 ? $code.' yazılım hatası' : null]);
    $notifier->send(null, 'Hata merkezi: '.implode(', ', $parts).' · sistem '.(int) ($counts[ErrorTriage::AUTO] ?? 0).' sorunu kendisi hallediyor',
        route('operator.settings.system-health', [], false), replaceEarlier: true);
    $this->info('Digest sent: you='.$you.' code='.$code);
})->purpose('Daily Hata merkezi digest (only what needs the operator).');
Schedule::command('moxdop:ops:error-digest')->dailyAt('08:52')->name('ops-error-digest')->withoutOverlapping(30);

// Sınıflandırma temizliği: rules only (no AI) over every unlocked page — template / archive sections stop being service
// pages, their service links are removed. Run once after the template-section rule shipped; safe to repeat.
Artisan::command('moxdop:site:recategorize {site? : website asset id}', function (PageCategorizer $categorizer): void {
    $sites = DigitalAsset::query()->where('type', 'website')->whereNotNull('brand_id')->when($this->argument('site'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();
    foreach ($sites as $site) {
        $result = $categorizer->categorize($site, useAi: false);
        $pruned = ServicePageMapper::prune($site);
        SiteMetrics::forgetPageTotals((int) $site->id);
        $this->line($site->id.' '.($site->domain ?: $site->name).': rule='.$result['rule'].' links_removed='.$pruned);
    }
    $this->info('Recategorized: '.$sites->count());
})->purpose('Rules-only page recategorization (template / archive sections) and stale service-link cleanup.');

// Marka dosyası: rebuilt every night for operational brands (no AI; unchanged sections keep their hash), after the
// Onarım masası audit (04:40) and preparation (05:10) so its open-work section is today's.
Artisan::command('moxdop:brands:dossier {brand? : brand id}', function (BrandDossier $dossier): void {
    $brands = Brand::query()->operational()->when($this->argument('brand'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();
    foreach ($brands as $brand) {
        try {
            // Site akışı (WordPress plugin paired): the next due step of categorize → service ↔ page → cluster ↔ page.
            foreach (DigitalAsset::query()->where('brand_id', $brand->id)->where('type', 'website')->get() as $site) {
                SiteFlow::advance($site);
            }
            // Eksikler: what blocks the brand's AI work, into the work list (fixes run only on the operator's approval).
            app(BrandGaps::class)->sync($brand);
            // Marka çekirdeği: the context copies of services, priority and places follow the brand's own lists.
            app(BrandIntelligenceContextWriteService::class)->projectIdentityFields($brand);
            $dossier->build($brand);
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Brand '.$brand->id.': '.$exception->getMessage());
        }
    }
    $this->info('Dossiers built: '.$brands->count());
})->purpose('Rebuild the Marka dosyası of operational brands.');
Schedule::command('moxdop:brands:dossier')->dailyAt('05:40')->timezone('Europe/Istanbul')->name('brands-dossier')->withoutOverlapping(60);

// Marka rotası (yakup, 2026-11-09): every night the direction of each operational brand (services, ★, summary,
// positioning, audiences) is compared with the last one seen; a change realigns clusters, ideas, profile posts and demand.
// A realignment that did not finish (a failed run) is queued again.
Artisan::command('moxdop:brands:direction {brand? : brand id} {--force : the direction changed (major), realign now} {--reason= : why, shown on the brand page} {--pending : only queue realignments that have not finished}', function (): void {
    // A realignment queued while the old release's workers still ran (deploy) is lost; unfinished ones are queued again.
    $pending = BrandDirectionChange::query()->whereNull('applied_at')->where('created_at', '<', now()->subMinutes(5))->where('created_at', '>', now()->subDays(7))->pluck('id');
    $pending->each(fn ($id) => ApplyBrandDirectionJob::dispatch((int) $id));
    if ($this->option('pending')) {
        $this->info('Marka rotası: '.$pending->count().' yarım hizalama kuyruğa alındı.');

        return;
    }
    $brands = Brand::query()->operational()->when($this->argument('brand'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();
    $changed = 0;
    foreach ($brands as $brand) {
        $change = app(BrandDirection::class)->detect($brand, (bool) $this->option('force'), $this->option('force') ? 'operator' : 'auto', $this->option('reason') ?: null);
        $changed += $change !== null && $change->magnitude !== BrandDirectionChange::BASELINE ? 1 : 0;
    }
    $this->info('Marka rotası: '.$brands->count().' marka, '.$changed.' değişiklik.');
})->purpose('Compare each brand\'s direction with the last one seen; a change realigns its clusters, content ideas, profile posts and demand.');
Schedule::command('moxdop:brands:direction')->dailyAt('05:50')->timezone('Europe/Istanbul')->name('brands-direction')->withoutOverlapping(60);
Schedule::command('moxdop:brands:direction --pending')->everyTenMinutes()->name('brands-direction-pending')->withoutOverlapping(10)
    ->when(fn (): bool => Schema::hasTable('brand_direction_changes') && BrandDirectionChange::query()->whereNull('applied_at')->exists());

// Marka epikrizi: after the brand file, one queued pass per operational brand (rules every night; the AI reading of the
// key pages and the synthesis only when their basis changed or a month passed).
Artisan::command('moxdop:brands:epicrisis {brand? : brand id} {--force : read the site and write the synthesis again}', function (): void {
    $brands = Brand::query()->operational()->when($this->argument('brand'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();
    foreach ($brands as $brand) {
        RunBrandEpicrisisJob::dispatch((int) $brand->id, (bool) $this->option('force'));
    }
    $this->info('Epicrisis queued: '.$brands->count());
})->purpose('Queue the Marka epikrizi pass of the operational brands.');
Schedule::command('moxdop:brands:epicrisis')->dailyAt('05:55')->timezone('Europe/Istanbul')->name('brands-epicrisis')->withoutOverlapping(60);
// First fill right after the deploy: once, while no brand has a record yet.
Schedule::command('moxdop:brands:epicrisis')->hourlyAt(21)->name('brands-epicrisis-first')->withoutOverlapping(60)
    ->when(fn (): bool => Schema::hasTable('brand_epicrises') && ! BrandEpicrisis::query()->exists());

// Marka bakım ajanı: Sunday night, one queued review per active brand; a brand whose dossier did not change costs nothing.
Artisan::command('moxdop:brands:care {brand? : brand id} {--force : review even when nothing changed}', function (): void {
    $brands = Brand::query()->operational()->when($this->argument('brand'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();
    foreach ($brands as $brand) {
        BrandCare::queue($brand, (bool) $this->option('force'));
    }
    $this->info('Brand care queued: '.$brands->count());
})->purpose('Queue the weekly Marka bakım ajanı review of the active brands.');
Schedule::command('moxdop:brands:care')->weeklyOn(0, '21:13')->timezone('Europe/Istanbul')->name('brands-care')->withoutOverlapping(60)
    ->when(fn (): bool => AiBudget::automaticAllowed('brand.care'));

// AI harcama dökümü: where the money went (per operation, automatic vs operator), and today's automatic ceiling.
Artisan::command('moxdop:ai:costs {--hours=24 : Kaç saat geriye}', function (AiBudget $budget): void {
    $rows = $budget->breakdown((int) $this->option('hours'));
    $this->table(['İşlem', 'Çağrı', 'Toplam $', 'Otomatik $', 'Model'], array_map(fn (array $r): array => [
        $r['label'].' ('.$r['operation'].')', $r['calls'], number_format($r['cost'], 3), number_format($r['auto_cost'], 3), $r['model'] ?? '—',
    ], $rows));
    $this->info(sprintf('Toplam: $%.3f · bugün tüm AI: $%.3f / günlük tavan $%.2f', array_sum(array_column($rows, 'cost')), $budget->dailySpend(), $budget->dailyBudget()));
})->purpose('Show the AI spend per operation (automatic vs operator) and the daily automatic ceiling.');

// Takılı AI işleri: rows a dead worker left "Çalışıyor" (killed for timeout before the tracker closed them on failure).
Artisan::command('moxdop:ai:close-stuck {--minutes=30 : Bu kadar dakikadır çalışıyor görünenler (en uzun iş süresi 28 dk)}', function (): void {
    $before = now()->subMinutes(max(5, (int) $this->option('minutes')));
    $closed = AiLiveOperation::query()->where('status', AiLiveOperation::RUNNING)->where('started_at', '<', $before)
        ->update(['status' => AiLiveOperation::FAILED, 'error' => 'İş yarıda kaldı (zaman aşımı); kapatıldı.', 'finished_at' => now()]);
    $this->info($closed.' takılı AI satırı kapatıldı.');
})->purpose('Close AI job / call rows still marked running long after their worker died.');

// AI işleri geçmişi (admin denetimi 2026-11-07 T6): 30 günden eski bitmiş işler ve çağrıları her gece silinir.
Artisan::command('moxdop:ai:prune-jobs {--days=30 : Bu kadar günden eski bitmiş kayıtlar}', function (): void {
    $this->info(AiLiveOperations::pruneFinished((int) $this->option('days')).' AI işi kaydı silindi.');
})->purpose('Delete finished AI job / call rows older than the given days (default 30).');
Schedule::command('moxdop:ai:prune-jobs')->dailyAt('04:20')->withoutOverlapping(30)->name('ai-prune-jobs');

// Şef denetimi on demand (it also runs before every weekly plan): errors in what the AI did, rules only.
Artisan::command('moxdop:brands:chief-audit {brand? : brand id}', function (BrandAudit $audit): void {
    $brands = Brand::query()->operational()->when($this->argument('brand'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();
    foreach ($brands as $brand) {
        $this->line($brand->id.' '.$brand->name.': '.$audit->sync($brand).' açık hata');
    }
})->purpose('Şef denetimi: rule checks of the AI decisions of operational brands.');

Artisan::command('moxdop:brands:chief', function (): void {
    RunBrandChiefJob::dispatch();
    $this->info('Chief plan queued.');
})->purpose('Queue Şef\'s weekly plan.');
// Şef: Monday morning plan across the active brands, two hours after the weekly analysts (07:40) were queued.
Schedule::command('moxdop:brands:chief')->weeklyOn(1, '09:41')->timezone('Europe/Istanbul')->name('brands-chief')->withoutOverlapping(60)
    ->when(fn (): bool => AiBudget::automaticAllowed('brand.chief'));

// Geliştirme havuzu: sayfa taraması — every operator screen rendered as an Admin (status, time, queries, error, outline)
// for Claude to find broken / slow / confusing pages (MCP screen-checks). Also after each "Deploy tamamlandı".
Artisan::command('moxdop:screens:check', function (ScreenChecker $checker): void {
    $failed = $checker->run();
    $this->info('Taranan ekran: '.ScreenCheck::query()->count().' · hatalı: '.$failed);
})->purpose('Render every operator screen as an Admin and store status, time, queries, errors and an outline.');

Schedule::command('moxdop:screens:check')
    ->dailyAt('04:50')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(60)
    ->name('screens-check');

// WhatsApp inbox: received events → conversations, then reply suggestions (automatic or on click; the webhook and
// the button already dispatch right away, this minute tick is the fallback). Message texts past the KVKK retention
// are blanked nightly; new customer phones link their conversations hourly.
Artisan::command('moxdop:whatsapp:dispatch', function (): void {
    app(WhatsAppDispatch::class)->tick();
})->purpose('Process received WhatsApp events and prepare advisory reply drafts.');

Schedule::command('moxdop:whatsapp:dispatch')
    ->everyMinute()->withoutOverlapping(2)->name('whatsapp-assistant-dispatch');

Schedule::command('moxdop:whatsapp:retention')
    ->dailyAt('06:50')
    ->withoutOverlapping(30)
    ->name('whatsapp-retention-daily');

Schedule::call(fn () => app(WhatsAppContactLinker::class)->linkAll())
    ->hourly()->name('whatsapp-contact-link')->withoutOverlapping(30);

// "Baştan sona kontrol": the live WhatsApp chain is checked read-only every half hour while it is being set up, so the
// screen and Claude (system-health → whatsapp) see where it breaks without waiting for a click.
Schedule::call(function (): void {
    if (app(WhatsAppConnection::class)->integration() !== null) {
        app(WhatsAppDiagnosis::class)->run();
    }
})->everyThirtyMinutes()->name('whatsapp-diagnosis')->withoutOverlapping(10);

// A backup extraction cut off without its failure hook (worker killed, server restarted) is started again.
Schedule::call(fn () => app(WhatsAppBackupImporter::class)->recoverStalled())
    ->everyFiveMinutes()->name('whatsapp-backup-watchdog')->withoutOverlapping(10);

// Sorular ve yorumlar: every site of a brand with "Sitede yorum ve soru göster" on gets the day's Google reviews and its
// published questions; assigned pages with room get their questions asked; visitor questions whose answer could not be
// written are asked again.
Artisan::command('moxdop:showcase:daily', function (): void {
    $showcase = app(SiteShowcase::class);
    $sites = 0;
    Brand::query()->where('showcase_enabled', true)->orderBy('id')->each(function (Brand $brand) use ($showcase, &$sites): void {
        foreach ($showcase->siteIds($brand) as $siteId) {
            SyncSiteShowcaseJob::dispatch($siteId);
            $sites++;
        }
    });
    $retried = app(SiteQuestions::class)->retry();
    $this->info($sites.' site sıraya alındı · '.$retried.' soru yeniden soruldu.');
})->purpose('Send reviews and questions to the sites of brands with the showcase on.');

Schedule::command('moxdop:showcase:daily')
    ->dailyAt('05:20')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->name('showcase-daily');

// Satış (2026-11-04): at 08:30 Claude writes the text of every card due today, so Bugün opens with the messages ready.
// Yeni aday araştırması (yakup 2026-11-08): a new chat whose research did not start with its message starts here.
// Özellik dondurması (2026-11-09): no new scheduled job; the same round also keeps history-only chat cards out of the
// work ("ilk tam senkron bitmeden borç üretme": no debt, no "Cevap yaz", stale ones to Satış › Arşiv).
// Gelen kutusu (yakup 2026-11-09): a pushed chat still unanswered 30 minutes later is reminded once, in the same round.
Schedule::call(function (): void {
    app(SalesTidy::class)->sweep();
    LeadResearcher::sweep();
    app(InboxAlerts::class)->remindUnanswered();
    // Satış Düzeni 4.4: the weekly look at the silent prospects' sites rides here (runs once per week, 25 sites).
    rescue(fn () => app(WarmPoolWatch::class)->sweep(), report: true);
})
    ->everyTenMinutes()->name('sales-lead-research')->withoutOverlapping(10);
// Satış beyni (yakup 2026-11-08): every deal closed in the last 30 days is read once for lessons and questions.
Schedule::call(fn () => SalesBrain::sweep())
    ->hourly()->name('sales-brain-learn')->withoutOverlapping(30);
Schedule::call(fn () => app(SalesLeads::class)->draftDue())
    ->dailyAt('08:30')->timezone('Europe/Istanbul')->name('sales-morning-drafts')->withoutOverlapping(30);

// Satış (2026-11-05): forms that came in the quiet hours (22:00-08:00) are told in one push at 08:30; since 2026-11-09
// also who wrote on WhatsApp / Instagram in the night (their pushes came silently).
// Günlük Düzen 3.2: these are lines of the one morning plan now; the evening close says what was finished, who wrote
// and tomorrow's first job. Two summaries a day; what PushPolicy held in between is told in them.
Schedule::call(function (): void {
    rescue(fn () => app(LeadIntake::class)->morningSummary());
    rescue(fn () => app(InboxAlerts::class)->nightSummary());
    rescue(fn () => Artisan::call('moxdop:repair:digest'));
    app(DayDigest::class)->morning();
})
    ->dailyAt('08:30')->timezone('Europe/Istanbul')->name('morning-plan')->withoutOverlapping(10);
Schedule::call(fn () => app(DayDigest::class)->evening())
    ->dailyAt('19:00')->timezone('Europe/Istanbul')->name('evening-close')->withoutOverlapping(10);

// (The 10:00 "bugün N kişiye yazacaksın" push is gone since Satış Düzeni 2.6: a new person's first answer is pushed the
// moment it is ready, and the day's short list is the "Bugün 5 kişi" deck on Satış.)

// Pazarlama (Aşama 4, 2026-11-07): on the 1st, "geçen ay ne çalıştı" in a few sentences; the screen holds the funnel.
Schedule::call(function (): void {
    $month = now('Europe/Istanbul')->subMonth()->startOfMonth();
    $lines = app(MarketingFunnel::class)->summary(CarbonImmutable::instance($month));
    app(PushNotifier::class)->send(
        'marketing-month:'.$month->format('Y-m'), $month->locale('tr')->isoFormat('MMMM').' ayında ne çalıştı',
        mb_substr(implode(' ', array_slice($lines, 0, 3)), 0, 400), 'info', route('operator.marketing', ['ay' => $month->format('Y-m')]), 48, true,
    );
})->monthlyOn(1, '09:00')->timezone('Europe/Istanbul')->name('marketing-month-summary')->withoutOverlapping(10);

// Yedek AI: counted every morning, and proven with one tiny real request on Mondays.
Schedule::call(fn () => now('Europe/Istanbul')->isMonday() ? app(AiBackupDrill::class)->run() : app(AiBackupDrill::class)->warn())
    ->dailyAt('09:20')->timezone('Europe/Istanbul')->name('ai-backup-drill')->withoutOverlapping(10);

// ADR-083: Sosyal medya — onaylı gönderiler saatinde Instagram ve Facebook'a gider; Instagram'ın işlediği videolar
// bir sonraki turda yeniden yoklanır, LinkedIn "kopyala ve aç" olarak ekranda bekler.
Artisan::command('moxdop:social:publish', function (): void {
    $stats = app(SocialPublisher::class)->run();
    $this->info('Yayınlanan: '.$stats['published'].' · hata: '.$stats['failed'].' · hazırlanıyor: '.$stats['processing']);
})->purpose('Publish the Admin-approved social posts whose time has come.');

Schedule::command('moxdop:social:publish')
    ->everyFiveMinutes()
    ->withoutOverlapping(15)
    ->runInBackground()
    ->name('social-publish');

// Instagram ölçümü (büyüme yol haritası, yakup 2026-11-13): reach, saves, sends, likes, comments and views of every
// published Instagram post, every 3 hours in its first two days, then daily up to 30 days.
Artisan::command('moxdop:social:insights', function (): void {
    $stats = app(SocialInsights::class)->run();
    $this->info('Okunan: '.$stats['read'].' · okunamayan: '.$stats['failed']);
})->purpose('Read reach, saves, sends, likes, comments and views of published Instagram posts.');

Schedule::command('moxdop:social:insights')
    ->hourlyAt(17)
    ->withoutOverlapping(30)
    ->runInBackground()
    ->name('social-insights');

// ADR-083 (2. aşama): Instagram ve Facebook mesajları ile yorumları her 10 dakikada okunur; kişinin son sözü için
// cevap taslağı yazılır, Admin tek tıkla gönderir.
Artisan::command('moxdop:social:inbox', function (): void {
    $stats = app(SocialInbox::class)->sync();
    $this->info('Yeni konuşma: '.$stats['threads'].' · yeni mesaj: '.$stats['messages'].($stats['errors'] !== [] ? ' · '.implode(' | ', $stats['errors']) : ''));
})->purpose('Read Instagram and Facebook direct messages and comments into the social inbox.');

Schedule::command('moxdop:social:inbox')
    ->everyTenMinutes()
    ->withoutOverlapping(15)
    ->runInBackground()
    ->name('social-inbox');

// Finans (yakup 2026-11-12): every hour the mailbox is read for new invoices (the first runs walk back to 1 January a
// page at a time); between 09:00 and 20:00 the phone is told about today's payments, late ones, endings and renewals.
Artisan::command('moxdop:finance:tick', function (): void {
    $gmail = app(GmailInvoices::class);
    $read = ['messages' => 0, 'documents' => 0];
    for ($i = 0; $i < 3 && $gmail->linked(); $i++) {
        $result = $gmail->sync();
        $read['messages'] += $result['messages'];
        $read['documents'] += $result['documents'];
        if (! $result['ok'] || ! $result['more'] || $result['error'] !== null) {
            break;
        }
    }
    $hour = (int) now('Europe/Istanbul')->format('G');
    $told = $hour >= 9 && $hour < 20 ? app(FinanceReminders::class)->run() : ['due' => 0, 'late' => 0, 'coming' => 0];
    // Anlaşması olmayan marka: one to-do per served brand without an agreement, ticked once one is entered.
    $deals = app(MissingAgreements::class)->sync();
    // Fatura bilgisi eksik: one to-do per invoiced brand with a gap and one for our own company, ticked once filled.
    $billing = app(BillingInfo::class)->sync();
    $this->info('Fatura bilgisi: '.$billing['added'].' iş yazıldı, '.$billing['closed'].' kapandı');
    $this->info('Anlaşmasız marka: '.$deals['added'].' iş yazıldı, '.$deals['closed'].' kapandı, '.$deals['bound'].' iş markasına bağlandı');
    $this->info('Gmail: '.$read['messages'].' mesaj, '.$read['documents'].' belge · bildirim: '.$told['due'].' bugün, '.$told['late'].' geciken, '.$told['coming'].' yaklaşan');
})->purpose('Finans: read invoices from Gmail and tell the phone about payments due, late and coming.');

Schedule::command('moxdop:finance:tick')
    ->hourlyAt(12)
    ->withoutOverlapping(30)
    ->runInBackground()
    ->name('finance-tick');

// Müşteri paneli, Sürüm 2 (approved roadmap, yakup 2026-11-21): the daily look for brands letting the panel go: a
// staff member who stopped signing in, the Monday summary, a brand nobody opened for two weeks. Bell lines only.
Artisan::command('moxdop:panel:watch', function () {
    $done = app(PanelWatch::class)->run();
    $this->info('Panel: '.$done['idle_users'].' girmeyen kullanıcı, '.$done['summaries'].' haftalık özet, '.$done['idle_brands'].' sessiz marka, '.$done['silent_channels'].' sessiz kanal');
})->purpose('Müşteri paneli: warn a brand\'s manager about idle staff, send the Monday summary, flag silent brands.');

Schedule::command('moxdop:panel:watch')
    ->dailyAt('09:20')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30)
    ->runInBackground()
    ->name('panel-watch');

// Canlı soru işareti denetimi (yakup 2026-12-02, Burcu Kısa): published posts of every serviced site whose question
// title, SEO title or heading has no "?" get it back over the connector (only the mark changes; logged and undoable).
Artisan::command('moxdop:sites:soru-isareti {--site= : Only this website id} {--dry : List, write nothing}', function () {
    $sweep = app(LiveQuestionMarks::class);
    $dry = (bool) $this->option('dry');
    $done = $this->option('site') !== null
        ? ['sites' => 1] + $sweep->sweep((int) $this->option('site'), $dry)
        : $sweep->sweepAll($dry);
    foreach ($done['posts'] as $post) {
        $this->line('site '.$post['site'].' · '.$post['id'].': '.implode(' | ', $post['lines']));
    }
    foreach ($done['errors'] as $error) {
        $this->warn($error);
    }
    $this->info(($dry ? 'Bulunan' : 'Düzeltilen').': '.$done['fixed'].' içerik, '.$done['lines'].' satır ('.$done['checked'].' içerik okundu, '.$done['sites'].' site).');
})->purpose('Put the missing "?" back on titles, SEO titles and headings of published posts on serviced sites (soru işareti).');

Schedule::command('moxdop:sites:soru-isareti')
    ->dailyAt('04:40')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(240)
    ->runInBackground()
    ->name('sites-soru-isareti');

// Bağlantı Düzeni 2.4: a job the operator switched off on Ayarlar › Zamanlanmış işler is skipped (it stays on the
// schedule, so switching it on again needs no deploy). Keep this block at the end of the file: it covers every job above.
foreach (Schedule::events() as $scheduledEvent) {
    $scheduledEvent->skip(fn (): bool => ScheduledJobs::isOff($scheduledEvent));
}

// Müşteri paneli: Instagram and Facebook conversations of connected brands, read from Meta (yakup 2026-11-27: "yeni eski
// farketmez tüm mesajların gelmesi lazım"): old ones once in full, new ones every five minutes under the webhook.
Artisan::command('moxdop:panel:pull', function () {
    $this->info(app(PanelChannels::class)->pullAll().' kanal kuyruğa alındı.');
})->purpose('Müşteri paneli: read Instagram and Facebook conversations of connected brands from Meta.');

Schedule::command('moxdop:panel:pull')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('panel-pull');
