<?php

use App\Http\Controllers\Auth\OperatorForgotPasswordController;
use App\Http\Controllers\Auth\OperatorLoginController;
use App\Http\Controllers\Auth\OperatorResetPasswordController;
use App\Http\Controllers\Auth\OperatorTwoFactorChallengeController;
use App\Http\Controllers\Calendar\CalendarFeedController;
use App\Http\Controllers\Integrations\GoogleOAuthController;
use App\Http\Controllers\Integrations\LinkedInOAuthController;
use App\Http\Controllers\Integrations\MetaOAuthController;
use App\Http\Controllers\Integrations\ThreadsOAuthController;
use App\Http\Controllers\Integrations\WhatsAppBackupController;
use App\Http\Controllers\Integrations\WhatsAppExportController;
use App\Http\Controllers\Integrations\WhatsAppSignupController;
use App\Http\Controllers\LegacyRetiredPrefixController;
use App\Http\Controllers\Mcp\McpOAuthController;
use App\Http\Controllers\Operator\GbpReviewCardController;
use App\Http\Controllers\Operator\PushController;
use App\Http\Controllers\Operator\WebsiteHtmlSnapshotController;
use App\Http\Controllers\Ops\OpsHealthController;
use App\Http\Controllers\Public\AccessLinkController;
use App\Http\Controllers\Public\BrandReportController;
use App\Http\Controllers\Public\GbpReviewApprovalController;
use App\Http\Controllers\Public\LinkSurveyController;
use App\Http\Controllers\Public\OfferPageController;
use App\Http\Controllers\Sales\ShareController;
use App\Http\Middleware\EnsureDemoAppAccess;
use App\Livewire\Operator\AssetDataSourcesPage;
use App\Livewire\Operator\Integrations\WebsiteIntegrationIndex;
use App\Livewire\Operator\PublicDiscoveryIndex;
use App\Livewire\Operator\Website\PublicDiscoveryPage;
use App\Livewire\Operator\WhatsApp\Conversations as WhatsAppConversations;
use App\Livewire\Operator\WhatsApp\Inbox as WhatsAppInbox;
use Illuminate\Support\Facades\Route;

// Müşteri paneli first: its host-bound routes must win over the operator routes of the same path.
require __DIR__.'/panel.php';

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [OperatorLoginController::class, 'create'])->name('app.login');
    Route::post('/login', [OperatorLoginController::class, 'store'])->middleware('throttle:10,1')->name('app.login.store');
    Route::get('/two-factor-challenge', [OperatorTwoFactorChallengeController::class, 'create'])->name('app.login.two-factor');
    Route::post('/two-factor-challenge', [OperatorTwoFactorChallengeController::class, 'store'])->middleware('throttle:5,1')->name('app.login.two-factor.store');
    Route::get('/forgot-password', [OperatorForgotPasswordController::class, 'create'])->name('app.password.request');
    Route::post('/forgot-password', [OperatorForgotPasswordController::class, 'store'])->name('app.password.email');
    Route::get('/reset-password/{token}', [OperatorResetPasswordController::class, 'create'])->name('app.password.reset');
    Route::post('/reset-password', [OperatorResetPasswordController::class, 'store'])->name('app.password.update');
});

Route::post('/logout', [OperatorLoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('app.logout');

// Brand approval of prepared review replies (link without login; ADR-073 publishing stays with the Admin).
// Bağlantı kaynakları (Backlink hizmeti, 2026-11-06): the client's relations form, one standing link per brand.
Route::get('/erisim/{token}', [AccessLinkController::class, 'show'])->middleware('throttle:60,1')->name('access-link');
Route::post('/erisim/{token}', [AccessLinkController::class, 'store'])->middleware('throttle:20,1')->name('access-link.store');
Route::get('/rapor/{token}', [BrandReportController::class, 'show'])->middleware('throttle:60,1')->name('brand-report');
Route::get('/rapor/{token}/3-ay', [BrandReportController::class, 'quarter'])->middleware('throttle:60,1')->name('brand-report.quarter');
// Teklif sayfası: the offer as a link the operator sends; openings are counted.
Route::get('/teklif/{token}', [OfferPageController::class, 'show'])->middleware('throttle:60,1')->name('offer-page');
Route::get('/teklif/{token}/basla', [OfferPageController::class, 'start'])->middleware('throttle:20,1')->name('offer-page.start');
Route::get('/baglanti-kaynaklari/{token}', [LinkSurveyController::class, 'show'])->middleware('throttle:60,1')->name('link-survey');
Route::post('/baglanti-kaynaklari/{token}', [LinkSurveyController::class, 'store'])->middleware('throttle:20,1')->name('link-survey.store');
// Google yorum kartı, müşteriye gönderilen imzalı bağlantı (giriş yok); yakup 2026-11-19.
Route::get('/kart/yorum/{assetId}', GbpReviewCardController::class)->where('assetId', '[0-9]{1,18}')->middleware(['signed', 'throttle:60,1'])->name('gbp-review-card.public');
Route::get('/onay/yorum-yanitlari/{token}', [GbpReviewApprovalController::class, 'show'])->middleware('throttle:60,1')->name('gbp-review-approval');
Route::post('/onay/yorum-yanitlari/{token}', [GbpReviewApprovalController::class, 'store'])->middleware('throttle:20,1')->name('gbp-review-approval.store');
// claude.ai connector OAuth: the Admin approves the MCP connection (login first, then back here).
Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/mcp/oauth/authorize', [McpOAuthController::class, 'showAuthorize'])->name('mcp.oauth.authorize');
    Route::post('/mcp/oauth/authorize', [McpOAuthController::class, 'approve'])->middleware('throttle:10,1')->name('mcp.oauth.approve');
});
// Takvim (2026-11-05): read-only feed for Google Takvim; the secret address is the key, nothing is written back.
Route::get('/takvim/abone/{token}.ics', CalendarFeedController::class)->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:60,1')->name('calendar.feed');
Route::get('/up/liveness', [OpsHealthController::class, 'liveness'])->name('ops.liveness');
Route::get('/up/readiness', [OpsHealthController::class, 'readiness'])->name('ops.readiness');
// Satış (2026-11-04): the phone's share sheet (PWA share_target) drops a chat export, a site link or a number here.
Route::middleware(['web', 'auth'])->group(function (): void {
    Route::post('/paylas', ShareController::class)->middleware('throttle:30,1')->name('operator.share');
    Route::get('/paylas', fn () => redirect()->route('operator.sales'));
});
Route::middleware(['web', 'auth'])->prefix('push')->name('push.')->group(function (): void {
    Route::get('/key', [PushController::class, 'key'])->name('key');
    Route::post('/subscribe', [PushController::class, 'subscribe'])->middleware('throttle:20,1')->name('subscribe');
    Route::post('/unsubscribe', [PushController::class, 'unsubscribe'])->name('unsubscribe');
    Route::get('/latest', [PushController::class, 'latest'])->name('latest');
    Route::post('/test', [PushController::class, 'test'])->middleware('throttle:5,1')->name('test');
});
Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/integrations/google/callback', [GoogleOAuthController::class, 'callback'])
        ->name('integrations.google.callback');

    Route::get('/integrations/google/{integration}/authorize', [GoogleOAuthController::class, 'authorize'])
        ->name('integrations.google.authorize');

    Route::get('/integrations/meta/callback', [MetaOAuthController::class, 'callback'])
        ->name('integrations.meta.callback');

    Route::get('/integrations/meta/sosyal/authorize', [MetaOAuthController::class, 'authorizeSocial'])
        ->middleware('throttle:10,1')
        ->name('integrations.meta.social.authorize');

    // LinkedIn şirket sayfası (Sosyal › Hesaplar): this callback URL goes into the LinkedIn app's Auth settings.
    Route::get('/integrations/linkedin/authorize', [LinkedInOAuthController::class, 'authorize'])
        ->middleware('throttle:10,1')
        ->name('integrations.linkedin.authorize');

    Route::get('/integrations/linkedin/callback', [LinkedInOAuthController::class, 'callback'])
        ->name('integrations.linkedin.callback');

    // Threads (Sosyal › Hesaplar): this callback URL goes into the Threads use case of the Meta app.
    Route::get('/integrations/threads/authorize', [ThreadsOAuthController::class, 'authorize'])
        ->middleware('throttle:10,1')
        ->name('integrations.threads.authorize');

    Route::get('/integrations/threads/callback', [ThreadsOAuthController::class, 'callback'])
        ->name('integrations.threads.callback');

    Route::get('/integrations/meta/{integration}/authorize', [MetaOAuthController::class, 'authorize'])
        ->name('integrations.meta.authorize');

    Route::get('/ops/health-snapshot', [OpsHealthController::class, 'snapshot'])
        ->name('ops.health.snapshot');
});

// Register the concrete Website integration route before demo.php's /integrations/{provider} catch-all.
Route::middleware(['web', 'auth', EnsureDemoAppAccess::class])->group(function (): void {
    Route::livewire('/integrations/website/{assetId?}', WebsiteIntegrationIndex::class)
        ->where('assetId', '[0-9]{1,18}')
        ->name('operator.integrations.website');
});

require __DIR__.'/demo.php';

// Canonical production operator engine surfaces that are intentionally kept outside legacy demo.php.
Route::middleware(['web', 'auth', EnsureDemoAppAccess::class])->group(function (): void {
    Route::livewire('/public-discovery', PublicDiscoveryIndex::class)
        ->name('operator.public-discovery');

    // Canonical data-source management for every bindable Digital Asset type.
    Route::livewire('/assets/{assetId}/sources', AssetDataSourcesPage::class)
        ->where('assetId', '[0-9]{1,18}')
        ->name('operator.asset.sources');

    // Backward-compatible Website URL; same canonical component.
    Route::livewire('/assets/website/{assetId}/sources', AssetDataSourcesPage::class)
        ->where('assetId', '[0-9]{1,18}')
        ->name('operator.website.sources');

    Route::livewire('/assets/website/{assetId}/discovery', PublicDiscoveryPage::class)
        ->where('assetId', '[0-9]{1,18}')
        ->name('operator.website.discovery');

    Route::get('/assets/website/{assetId}/html/{rawObjectId}', [WebsiteHtmlSnapshotController::class, 'show'])
        ->where(['assetId' => '[0-9]{1,18}', 'rawObjectId' => '[0-9]{1,18}'])
        ->name('operator.website.html.show');

    // WhatsApp inbox (admins): read conversations, AI reply suggestions to copy; MoxDOP never sends.
    Route::get('/whatsapp/connect/{attempt}', [WhatsAppSignupController::class, 'show'])
        ->whereUuid('attempt')->name('operator.whatsapp.connect');
    Route::post('/whatsapp/connect/{attempt}', [WhatsAppSignupController::class, 'complete'])
        ->whereUuid('attempt')->middleware('throttle:10,1,wa-complete')->name('operator.whatsapp.complete');
    Route::post('/whatsapp/connect/{attempt}/phone', [WhatsAppSignupController::class, 'selectPhone'])
        ->whereUuid('attempt')->middleware('throttle:10,1,wa-phone')->name('operator.whatsapp.select-phone');
    Route::post('/whatsapp/connect/{attempt}/report', [WhatsAppSignupController::class, 'report'])
        ->whereUuid('attempt')->middleware('throttle:30,1,wa-report')->name('operator.whatsapp.report');
    Route::post('/whatsapp/backup', [WhatsAppBackupController::class, 'begin'])
        ->middleware('throttle:10,1,wa-backup')->name('operator.whatsapp.backup');
    Route::post('/whatsapp/backup/{import}/chunk', [WhatsAppBackupController::class, 'chunk'])
        ->whereUuid('import')->middleware('throttle:600,1,wa-backup-chunk')->name('operator.whatsapp.backup.chunk');
    Route::get('/whatsapp/backup/file', [WhatsAppBackupController::class, 'file'])
        ->middleware('throttle:10,1,wa-backup-file')->name('operator.whatsapp.backup.file');
    Route::get('/whatsapp/backup/key', [WhatsAppBackupController::class, 'key'])
        ->middleware('throttle:10,1,wa-backup-key')->name('operator.whatsapp.backup.key');
    Route::get('/whatsapp/backup/{import}/excel', [WhatsAppBackupController::class, 'excel'])
        ->whereUuid('import')->middleware('throttle:20,1,wa-backup-excel')->name('operator.whatsapp.backup.excel');
    Route::get('/whatsapp/export', WhatsAppExportController::class)
        ->middleware('throttle:10,1,wa-export')->name('operator.whatsapp.export');
    Route::get('/whatsapp/export/{token}/status', [WhatsAppExportController::class, 'status'])
        ->whereUuid('token')->middleware('throttle:120,1,wa-export-status')->name('operator.whatsapp.export.status');
    Route::get('/whatsapp/export/{token}/file', [WhatsAppExportController::class, 'file'])
        ->whereUuid('token')->middleware('throttle:10,1,wa-export-file')->name('operator.whatsapp.export.file');
    // WhatsApp konuşmaları (2026-11-13): every chat from every source, searched in the message text; read only.
    Route::livewire('/whatsapp/konusmalar', WhatsAppConversations::class)
        ->name('operator.whatsapp.conversations');
    Route::livewire('/whatsapp', WhatsAppInbox::class)
        ->name('operator.whatsapp');
});

Route::any('/app/{path?}', [LegacyRetiredPrefixController::class, 'app'])
    ->where('path', '.*');

Route::any('/system/{path?}', [LegacyRetiredPrefixController::class, 'system'])
    ->where('path', '.*');
