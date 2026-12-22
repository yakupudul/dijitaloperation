<?php

use App\Http\Controllers\Calendar\QuickCaptureController;
use App\Http\Controllers\Demo\OperatorFileDownloadController;
use App\Http\Controllers\Integrations\WordPressConnectorDownloadController;
use App\Http\Controllers\Operator\BrandAnalyticsController;
use App\Http\Controllers\Operator\FinanceFilesController;
use App\Http\Controllers\Operator\GbpReviewCardController;
use App\Http\Controllers\Operator\GbpReviewRepliesPdfController;
use App\Http\Controllers\Operator\Links\LinkReportController;
use App\Http\Controllers\Operator\MetaLegacyPageRedirectController;
use App\Http\Controllers\Operator\QueriesExportController;
use App\Http\Controllers\Operator\RetiredAssetTypeRedirectController;
use App\Http\Controllers\Operator\StrategyAdsEditorController;
use App\Http\Controllers\Operator\WordPressLoginController;
use App\Http\Middleware\EnsureDemoAppAccess;
use App\Livewire\Demo\Dashboard;
use App\Livewire\Demo\Files\FilesIndex;
use App\Livewire\Demo\Gbp\OverviewPage as GbpOverviewPage;
use App\Livewire\Demo\Integrations\AiProviderIntegrationPage;
use App\Livewire\Demo\Integrations\ConnectorPage;
use App\Livewire\Demo\Integrations\GoogleAdsConnectorPage;
use App\Livewire\Demo\Integrations\GoogleIntegrationPage;
use App\Livewire\Demo\Integrations\IntegrationsIndex;
use App\Livewire\Demo\Integrations\MetaIntegrationPage;
use App\Livewire\Demo\Portfolio\AssetCreate;
use App\Livewire\Demo\Portfolio\AssetEdit;
use App\Livewire\Demo\Portfolio\AssetsIndex;
use App\Livewire\Demo\Portfolio\BrandCreate;
use App\Livewire\Demo\Portfolio\BrandEdit;
use App\Livewire\Demo\Portfolio\BrandsIndex;
use App\Livewire\Demo\Portfolio\CustomerCreate;
use App\Livewire\Demo\Portfolio\CustomerDetail;
use App\Livewire\Demo\Portfolio\CustomerEdit;
use App\Livewire\Demo\Portfolio\CustomersIndex;
use App\Livewire\Demo\ProfilePage;
use App\Livewire\Demo\SettingsPage;
use App\Livewire\Operator\AiJobsPage;
use App\Livewire\Operator\AiReach\AiReachPage;
use App\Livewire\Operator\Assets\AnalyticsPage;
use App\Livewire\Operator\Assets\SearchConsolePage;
use App\Livewire\Operator\Automatic\AutomaticPage;
use App\Livewire\Operator\Calendar\CalendarPage;
use App\Livewire\Operator\Delivery\DeliveryPage;
use App\Livewire\Operator\Finance\FinancePage;
use App\Livewire\Operator\Flow\FlowPage;
use App\Livewire\Operator\Gbp\Desk\BranchPagesPage as GbpBranchPagesPage;
use App\Livewire\Operator\Gbp\Desk\DeskPage as GbpDeskPage;
use App\Livewire\Operator\Gbp\Desk\PhotosPage as GbpPhotosPage;
use App\Livewire\Operator\Gbp\Desk\ProfileFieldsPage as GbpProfileFieldsPage;
use App\Livewire\Operator\Gbp\Desk\ReviewsPage as GbpReviewsPage;
use App\Livewire\Operator\Gbp\PostPlanPage as GbpPostPlanPage;
use App\Livewire\Operator\Goal\GoalPage;
use App\Livewire\Operator\GoogleAds\Desk\AdsPage as GoogleAdsDeskAdsPage;
use App\Livewire\Operator\GoogleAds\Desk\ChangesPage as GoogleAdsDeskChangesPage;
use App\Livewire\Operator\GoogleAds\Desk\DeskPage as GoogleAdsDeskPage;
use App\Livewire\Operator\GoogleAds\Desk\MeasurementPage as GoogleAdsDeskMeasurementPage;
use App\Livewire\Operator\GoogleAds\Desk\ServicesPage as GoogleAdsDeskServicesPage;
use App\Livewire\Operator\GoogleAds\Desk\TermsPage as GoogleAdsDeskTermsPage;
use App\Livewire\Operator\GoogleAds\OverviewPage as GoogleAdsOverviewPage;
use App\Livewire\Operator\Inbox\InboxPage;
use App\Livewire\Operator\Integrations\AccountsPage;
use App\Livewire\Operator\Integrations\BingIntegrationPage;
use App\Livewire\Operator\Integrations\ConnectionHealthPage;
use App\Livewire\Operator\Integrations\SiteConnectorShow;
use App\Livewire\Operator\Integrations\WebsiteDuplicatesPage;
use App\Livewire\Operator\Komuta\KomutaPage;
use App\Livewire\Operator\Library\QueriesPage;
use App\Livewire\Operator\Library\QueryPlanWizard;
use App\Livewire\Operator\Library\ServiceCatalogPage;
use App\Livewire\Operator\Library\WebsiteStandardsPage;
use App\Livewire\Operator\Links\LinkDeskPage;
use App\Livewire\Operator\Marketing\MarketingPage;
use App\Livewire\Operator\Meta\AdPage as MetaAdPage;
use App\Livewire\Operator\Meta\AssignPage as MetaAssignPage;
use App\Livewire\Operator\Meta\CampaignPage as MetaCampaignPage;
use App\Livewire\Operator\Meta\DeskPage as MetaDeskPage;
use App\Livewire\Operator\Meta\OverviewPage as MetaOverviewPage;
use App\Livewire\Operator\Meta\StrategyPage as MetaStrategyPage;
use App\Livewire\Operator\Pocket\PocketPage;
use App\Livewire\Operator\Portfolio\BrandSetupPage;
use App\Livewire\Operator\Portfolio\BrandShow;
use App\Livewire\Operator\Portfolio\PortfolioPage;
use App\Livewire\Operator\Repair\RepairDeskPage;
use App\Livewire\Operator\Sales\LeadCardPage;
use App\Livewire\Operator\Sales\SalesPage;
use App\Livewire\Operator\Settings\AiOperationsPage;
use App\Livewire\Operator\Settings\AiWorkersPage;
use App\Livewire\Operator\Settings\BooksPage;
use App\Livewire\Operator\Settings\ImprovementsPage;
use App\Livewire\Operator\Settings\McpKeysPage;
use App\Livewire\Operator\Settings\PanelSupportPage;
use App\Livewire\Operator\Settings\PanelUsersPage;
use App\Livewire\Operator\Settings\ReleasesPage;
use App\Livewire\Operator\Settings\RolesPage;
use App\Livewire\Operator\Settings\ScheduledJobsPage;
use App\Livewire\Operator\Settings\SectorPacksPage;
use App\Livewire\Operator\Settings\SecurityCardPage;
use App\Livewire\Operator\Settings\SettingChangesPage;
use App\Livewire\Operator\Settings\SitePluginPage;
use App\Livewire\Operator\Settings\SystemHealthPage;
use App\Livewire\Operator\Settings\UsersPage;
use App\Livewire\Operator\Social\SocialPage;
use App\Livewire\Operator\Strategy\StrategyPage as StrategyDetailPage;
use App\Livewire\Operator\Today\TodayPage;
use App\Livewire\Operator\Website\V2\WebsiteScreen;
use App\Livewire\Operator\Website\WebsitesIndex;
use App\Livewire\Operator\Winners\LibrariesPage;
use App\Livewire\Operator\Work\WorkPage;
use App\Models\SalesLead;
use App\Models\User;
use App\Panel\Models\PanelDocument;
use App\Panel\Models\PanelTicketMessage;
use App\Panel\Services\PanelDrive;
use App\Panel\Support\OperatorAccess;
use App\Panel\Support\PanelContext;
use App\Support\Ai\AiProviderCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// MoxDOP v2 (Faz 0): retired operator screens. Old bookmarks land on Bugün instead of a 404.
foreach ([
    '/opportunities', '/findings', '/recommendations', '/tasks', '/tasks/{taskId}', '/work/{workId}', '/work/{type}/{workId}',
    '/alerts', '/archive', '/activity', '/compliance', '/customers/discover',
    '/settings/background-operations', '/settings/costs', '/settings/ai-quality', '/settings/push',
    '/settings/ai/control-plane', '/settings/ai/agents', '/settings/ai/skills', '/integrations/site-connectors',
] as $retiredUri) {
    Route::redirect($retiredUri, '/');
}

Route::middleware(['web', 'auth', EnsureDemoAppAccess::class])
    ->group(function (): void {
        // Aşama 5 (2026-10-22): Komuta is the home screen — one decision box for every brand. The old Bugün cockpit
        // stays one click away as the day's summary.
        // Arayüz kararı (2026-11-17): the home screen is Bugün (brands by urgency); the decision box moved to /onay.
        Route::livewire('/', TodayPage::class)->name('operator.dashboard');
        Route::livewire('/onay', KomutaPage::class)->name('operator.komuta');
        Route::livewire('/cep', PocketPage::class)->name('operator.pocket');
        Route::livewire('/hedef', GoalPage::class)->name('operator.goal');
        Route::livewire('/teslim', DeliveryPage::class)->name('operator.delivery');
        Route::livewire('/kendiliginden', AutomaticPage::class)->name('operator.automatic');
        Route::livewire('/yapay-zeka-gorunurlugu', AiReachPage::class)->name('operator.ai-reach');
        Route::livewire('/bugun', Dashboard::class)->name('operator.today');
        Route::livewire('/portfoy', PortfolioPage::class)->name('operator.portfolio');

        Route::livewire('/customers', CustomersIndex::class)->name('operator.customers');
        Route::livewire('/customers/create', CustomerCreate::class)->name('operator.customer.create');
        Route::livewire('/customers/{customerId}/edit', CustomerEdit::class)->name('operator.customer.edit');
        Route::livewire('/customers/{customerId}', CustomerDetail::class)->name('operator.customer');

        Route::livewire('/brands', BrandsIndex::class)->name('operator.brands');
        Route::livewire('/brands/create', BrandCreate::class)->name('operator.brand.create');
        Route::livewire('/brands/{brandId}/edit', BrandEdit::class)->name('operator.brand.edit');
        Route::livewire('/brands/{brand}', BrandShow::class)->name('operator.brand');

        Route::livewire('/library/website-standards', WebsiteStandardsPage::class)->name('operator.library.website-standards');

        Route::livewire('/library/services', ServiceCatalogPage::class)->name('operator.library.services');
        Route::livewire('/library/queries', QueriesPage::class)->name('operator.library.queries');
        Route::livewire('/library/queries/plan', QueryPlanWizard::class)->name('operator.library.queries.plan');
        Route::get('/library/queries/export', QueriesExportController::class)->name('operator.library.queries.export');
        // Old per-rescan review links (notifications): every proposal now lives in the Sorgular › Silinecekler tab.
        Route::redirect('/library/queries/review/{review}', '/settings/query-rules?tab=deletions')->where('review', '[0-9]{1,18}')->name('operator.library.queries.review');

        Route::livewire('/assets', AssetsIndex::class)->name('operator.assets');
        Route::livewire('/assets/create', AssetCreate::class)->name('operator.asset.create');
        Route::livewire('/assets/{assetId}/edit', AssetEdit::class)->where('assetId', '[0-9]{1,18}')->name('operator.asset.edit');

        Route::livewire('/integrations', IntegrationsIndex::class)->name('operator.integrations');
        Route::livewire('/integrations/google', GoogleIntegrationPage::class)->name('operator.integrations.google');
        Route::livewire('/integrations/meta', MetaIntegrationPage::class)->name('operator.integrations.meta');
        Route::livewire('/integrations/accounts', AccountsPage::class)->name('operator.integrations.accounts');
        Route::redirect('/integrations/discovered', '/integrations/accounts');
        Route::livewire('/integrations/connection-health', ConnectionHealthPage::class)->name('operator.integrations.connection-health');
        Route::livewire('/onarim', RepairDeskPage::class)->name('operator.repair');
        // Aşama 4 (2026-10-22): every piece of work of today, live.
        Route::livewire('/akis', FlowPage::class)->name('operator.flow');
        // DataForSEO is never used (yakup 2026-10-11); its settings page was removed 2026-10-20, the name stays for old links.
        Route::get('/integrations/dataforseo', fn () => abort(410))->name('operator.integrations.dataforseo');
        Route::livewire('/integrations/bing', BingIntegrationPage::class)->name('operator.integrations.bing');
        Route::livewire('/integrations/site-connectors/{connector}', SiteConnectorShow::class)->name('operator.integrations.site-connector');
        Route::get('/integrations/site-connectors/{connector}/download', WordPressConnectorDownloadController::class)
            ->name('operator.integrations.site-connector.download');
        Route::livewire('/integrations/connectors/google-ads', GoogleAdsConnectorPage::class)->name('operator.integrations.google-ads.connector');
        Route::livewire('/integrations/connectors/{connector}', ConnectorPage::class)->name('operator.integrations.connector');
        Route::livewire('/integrations/{provider}', AiProviderIntegrationPage::class)->where('provider', implode('|', AiProviderCatalog::supported()))->name('operator.integrations.ai');

        Route::livewire('/files', FilesIndex::class)->name('operator.files');
        Route::get('/files/{file}/download', OperatorFileDownloadController::class)->name('operator.files.download');
        Route::livewire('/profile', ProfilePage::class)->name('operator.profile');

        Route::livewire('/assets/meta/{assetId?}', MetaOverviewPage::class)->name('operator.meta.overview');
        // Old per-entity Meta pages: kept as named redirects into the matching asset-page tab.
        Route::get('/assets/meta/{assetId}/campaigns', MetaLegacyPageRedirectController::class)->defaults('tab', 'campaigns')->name('operator.meta.campaigns');
        Route::livewire('/assets/meta/{assetId}/campaigns/{campaignId}', MetaCampaignPage::class)->name('operator.meta.campaign');
        Route::livewire('/assets/meta/{assetId}/campaigns/{campaignId}/ads/{adId}', MetaAdPage::class)->name('operator.meta.campaign-ad');
        Route::livewire('/assets/meta/{assetId}/eslestir', MetaAssignPage::class)->name('operator.meta.assign');
        Route::livewire('/meta', MetaDeskPage::class)->name('operator.meta-desk');
        Route::livewire('/google-ads', GoogleAdsDeskPage::class)->name('operator.google-ads-desk');
        Route::livewire('/google-ads/arama-terimleri', GoogleAdsDeskTermsPage::class)->name('operator.google-ads-terms');
        Route::livewire('/google-ads/ayarlar-ve-butce', GoogleAdsDeskChangesPage::class)->name('operator.google-ads-changes');
        Route::livewire('/google-ads/reklamlar', GoogleAdsDeskAdsPage::class)->name('operator.google-ads-ads');
        Route::livewire('/google-ads/olcum', GoogleAdsDeskMeasurementPage::class)->name('operator.google-ads-measurement');
        Route::livewire('/google-ads/hizmetler', GoogleAdsDeskServicesPage::class)->name('operator.google-ads-services');
        Route::livewire('/meta/strateji', MetaStrategyPage::class)->name('operator.meta-strategy');
        Route::redirect('/stratejiler', '/brands');
        Route::redirect('/markalar', '/brands'); // the Turkish name of the screen, typed by hand
        Route::livewire('/stratejiler/{strategyId}', StrategyDetailPage::class)->where('strategyId', '[0-9]{1,18}')->name('operator.strategy');
        Route::get('/stratejiler/{strategyId}/ads-editor.{format}', StrategyAdsEditorController::class)->where(['strategyId' => '[0-9]{1,18}', 'format' => 'csv|xlsx'])->name('operator.strategy.ads-editor');
        Route::livewire('/kutuphaneler', LibrariesPage::class)->name('operator.libraries');
        // Aşama 11 (code removed 2026-10-29): Kazananlar lives in Komuta's sector cards.
        Route::redirect('/kazananlar/{any?}', '/')->where('any', '.*');
        Route::get('/assets/meta/{assetId}/adsets', MetaLegacyPageRedirectController::class)->defaults('tab', 'campaigns')->defaults('level', 'adsets')->name('operator.meta.adsets');
        Route::get('/assets/meta/{assetId}/adsets/{adSetId}', MetaLegacyPageRedirectController::class)->defaults('tab', 'campaigns')->defaults('level', 'adsets')->name('operator.meta.adset');
        Route::get('/assets/meta/{assetId}/ads', MetaLegacyPageRedirectController::class)->defaults('tab', 'campaigns')->defaults('level', 'ads')->name('operator.meta.ads');
        Route::get('/assets/meta/{assetId}/ads/{adId}', MetaLegacyPageRedirectController::class)->defaults('tab', 'campaigns')->defaults('level', 'ads')->name('operator.meta.ad');
        Route::get('/assets/meta/{assetId}/creatives', MetaLegacyPageRedirectController::class)->defaults('tab', 'creatives')->name('operator.meta.creatives');
        Route::get('/assets/meta/{assetId}/breakdowns', MetaLegacyPageRedirectController::class)->defaults('tab', 'audience')->name('operator.meta.breakdowns');
        Route::get('/assets/meta/{assetId}/insights', MetaLegacyPageRedirectController::class)->defaults('tab', 'overview')->name('operator.meta.insights');

        Route::livewire('/assets/google-ads/{assetId?}', GoogleAdsOverviewPage::class)->name('operator.google-ads.overview');
        Route::livewire('/websites', WebsitesIndex::class)->name('operator.websites');
        Route::livewire('/assets/website/{assetId?}', WebsiteScreen::class)->name('operator.website');
        Route::livewire('/assets/gbp/{assetId?}', GbpOverviewPage::class)->name('operator.gbp');
        Route::livewire('/assets/analytics/{assetId?}', AnalyticsPage::class)
            ->where('assetId', '[0-9]{1,18}')
            ->name('operator.analytics');
        Route::livewire('/assets/search-console/{assetId?}', SearchConsolePage::class)
            ->where('assetId', '[0-9]{1,18}')
            ->name('operator.search-console');
        Route::get('/assets/domain/{assetId?}', RetiredAssetTypeRedirectController::class)->name('operator.domain');
        Route::get('/assets/hosting/{assetId?}', RetiredAssetTypeRedirectController::class)->name('operator.hosting');
        Route::get('/assets/instagram/{assetId?}', RetiredAssetTypeRedirectController::class)->name('operator.instagram');

        Route::livewire('/brands/{brand}/setup', BrandSetupPage::class)->name('operator.brand.setup');
        Route::get('/brands/{brand}/analiz/{site}', BrandAnalyticsController::class)->whereNumber(['brand', 'site'])->name('operator.brand.analytics');

        Route::livewire('/ai-jobs', AiJobsPage::class)->name('operator.ai-jobs');
        Route::livewire('/settings', SettingsPage::class)->name('operator.settings');
        Route::livewire('/settings/system-health', SystemHealthPage::class)->name('operator.settings.system-health');
        Route::livewire('/settings/ai-operations', AiOperationsPage::class)->name('operator.settings.ai-operations');
        Route::livewire('/settings/users', UsersPage::class)->name('operator.settings.users');
        Route::livewire('/settings/roles', RolesPage::class)->name('operator.settings.roles');
        Route::livewire('/settings/panel-users', PanelUsersPage::class)->name('operator.settings.panel-users');
        Route::livewire('/settings/panel-support', PanelSupportPage::class)->name('operator.settings.panel-support');
        Route::get('/settings/panel-support/file/{message}', function (string $message) {
            abort_unless(strlen($message) <= 18, 404);
            $user = auth()->user();
            abort_unless($user instanceof User && OperatorAccess::allowsSection($user, 'client_panel'), 403);
            $row = app(PanelContext::class)->system(fn () => PanelTicketMessage::query()->whereNotNull('attachment_path')->findOrFail((int) $message));

            return Storage::disk((string) config('panel.files_disk'))->download($row->attachment_path, $row->attachment_name);
        })->whereNumber('message')->name('operator.settings.panel-support.file');
        Route::get('/settings/panel-support/belge/{document}', function (string $document) {
            $user = auth()->user();
            abort_unless($user instanceof User && OperatorAccess::allowsSection($user, 'client_panel') && strlen($document) <= 18, 403);
            $row = app(PanelContext::class)->system(fn () => PanelDocument::query()->findOrFail((int) $document));
            $bytes = app(PanelDrive::class)->bytes($row);
            abort_if($bytes === null, 404);

            return response($bytes, 200, [
                'Content-Type' => (string) ($row->mime ?: 'application/octet-stream'),
                'Content-Disposition' => 'attachment; filename="'.addcslashes(Str::ascii((string) $row->name), '"\\').'"; filename*=UTF-8\'\''.rawurlencode((string) $row->name),
                'X-Content-Type-Options' => 'nosniff',
            ]);
        })->whereNumber('document')->name('operator.settings.panel-support.document');
        Route::livewire('/settings/mcp', McpKeysPage::class)->name('operator.settings.mcp');
        Route::livewire('/settings/security', SecurityCardPage::class)->name('operator.settings.security');
        Route::livewire('/settings/jobs', ScheduledJobsPage::class)->name('operator.settings.jobs');
        Route::livewire('/settings/books', BooksPage::class)->name('operator.settings.books');
        Route::livewire('/settings/changes', SettingChangesPage::class)->name('operator.settings.changes');
        Route::livewire('/settings/ai', AiWorkersPage::class)->name('operator.settings.ai-workers');
        Route::livewire('/settings/query-rules', QueriesPage::class)->name('operator.settings.query-rules');
        Route::livewire('/settings/improvements', ImprovementsPage::class)->name('operator.settings.improvements');
        Route::livewire('/settings/releases', ReleasesPage::class)->name('operator.settings.releases');
        Route::livewire('/settings/site-plugin', SitePluginPage::class)->name('operator.settings.site-plugin');
        Route::livewire('/icerik', WorkPage::class)->name('operator.content');
        // Satış (2026-11-04): every prospect on one card; Bugün = whose next step is today, the text ready.
        // Takvim (2026-11-05): own tasks and meetings, prospects' next steps and the brands' work on one calendar.
        Route::livewire('/takvim', CalendarPage::class)->name('operator.calendar');
        // Hızlı not eklentisi (2026-11-10): the Chrome extension ZIP with this panel's address and the user's key.
        Route::get('/takvim/hizli-not-eklentisi.zip', [QuickCaptureController::class, 'download'])->middleware('throttle:10,1')->name('operator.calendar.extension');
        Route::livewire('/satis', SalesPage::class)->name('operator.sales');
        // Finans (2026-11-12): who agreed what, who paid, what remains; invoices, expenses and dekonts kept as files.
        Route::livewire('/finans', FinancePage::class)->name('operator.finance');
        Route::get('/finans/belge/{document}', [FinanceFilesController::class, 'show'])->where('document', '[0-9]{1,18}')->name('operator.finance.document');
        Route::get('/finans/levha/{owner}', [FinanceFilesController::class, 'certificate'])->where('owner', 'sirket|[0-9]{1,18}')->name('operator.finance.certificate');
        Route::get('/finans/zip', [FinanceFilesController::class, 'zip'])->middleware('throttle:20,1')->name('operator.finance.zip');
        // Gelen kutusu (Aşama 2, 2026-11-07): WhatsApp, Instagram / Facebook, forms and today's steps in one queue.
        Route::livewire('/gelen-kutusu', InboxPage::class)->name('operator.inbox');
        // Bağlantılar (Backlink hizmeti, 2026-11-06): every brand's link desk, targets and the shared source pool.
        Route::livewire('/baglantilar', LinkDeskPage::class)->name('operator.links');
        Route::get('/baglantilar/rapor/{brand}/{month?}', LinkReportController::class)->where(['brand' => '[0-9]{1,18}', 'month' => '[0-9]{4}-[0-9]{2}'])->name('operator.links.report');
        Route::livewire('/satis/{lead}', LeadCardPage::class)->where('lead', '[0-9]{1,18}')->name('operator.sales.lead');
        // İlk cevap hızı (Satış Düzeni 2.6): the push's tap lands here and goes on to WhatsApp with the ready text in the box.
        Route::get('/satis/{lead}/ilk-cevap', function (SalesLead $lead) {
            $number = $lead->waNumber();
            if ($number === null || ! filled($lead->draft)) {
                return redirect()->route('operator.sales.lead', ['lead' => $lead->id]);
            }

            return redirect()->away('https://wa.me/'.$number.'?text='.rawurlencode(trim((string) $lead->draft)));
        })->where('lead', '[0-9]{1,18}')->name('operator.sales.first-answer');
        // Genel işler is the "Diğer işler" section of the Onarım masası since 2026-10-10 (one work list); old links keep their tab.
        Route::get('/work', fn (Request $request) => redirect()->route('operator.repair', array_filter([
            'bolum' => 'diger', 'marka' => $request->query('marka'), 'sekme' => $request->query('sekme'), 'durum' => $request->query('durum'), 'adim' => $request->query('adim'),
        ], fn ($v): bool => $v !== null && $v !== '')))->name('operator.work');
        Route::livewire('/gbp-posts', GbpPostPlanPage::class)->name('operator.gbp-posts');
        // Sosyal medya (ADR-083): Moximu's own Instagram, Facebook and LinkedIn; weekly approval, published at its time.
        Route::livewire('/sosyal', SocialPage::class)->name('operator.social');
        // Pazarlama (Aşama 4, 2026-11-07): the funnel by source against the monthly target; our own channels as tabs.
        Route::livewire('/pazarlama', MarketingPage::class)->name('operator.marketing');
        Route::livewire('/gbp', GbpDeskPage::class)->name('operator.gbp-desk');
        Route::livewire('/gbp/sube-sayfalari', GbpBranchPagesPage::class)->name('operator.gbp-branch-pages');
        Route::livewire('/gbp/aciklama-ve-saatler', GbpProfileFieldsPage::class)->name('operator.gbp-profile-fields');
        Route::livewire('/gbp/fotograflar', GbpPhotosPage::class)->name('operator.gbp-photos');
        Route::livewire('/gbp/yorumlar', GbpReviewsPage::class)->name('operator.gbp-reviews');
        Route::get('/gbp/yorumlar/pdf', GbpReviewRepliesPdfController::class)->middleware('throttle:20,1')->name('operator.gbp-review-replies-pdf');
        Route::get('/gbp/yorum-karti/{assetId}', GbpReviewCardController::class)->where('assetId', '[0-9]{1,18}')->name('operator.gbp-review-card');
        Route::livewire('/settings/sector-packs', SectorPacksPage::class)->name('operator.settings.sector-packs');
        Route::redirect('/data-center', '/integrations'); // Veri merkezi removed 2026-10-29 (Aşama 11)
        Route::redirect('/integrations/wordpress-sites', '/websites');
        Route::livewire('/integrations/website-duplicates', WebsiteDuplicatesPage::class)->name('operator.integrations.website-duplicates');
        Route::match(['GET', 'POST'], '/integrations/wordpress-sites/{site}/login', WordPressLoginController::class)->where('site', '[0-9]{1,18}')->middleware('throttle:10,1')->name('operator.integrations.wordpress-login');
    });
