<?php

use App\Http\Controllers\Calendar\QuickCaptureController;
use App\Http\Controllers\Integrations\SiteVisitController;
use App\Http\Controllers\Integrations\WhatsAppWebhookController;
use App\Http\Controllers\Integrations\WordPressConnectorAnalyticsController;
use App\Http\Controllers\Integrations\WordPressConnectorCommandsController;
use App\Http\Controllers\Integrations\WordPressConnectorEventsController;
use App\Http\Controllers\Integrations\WordPressConnectorPairController;
use App\Http\Controllers\Integrations\WordPressConnectorReleaseController;
use App\Http\Controllers\Integrations\WordPressConnectorTextCheckController;
use App\Http\Controllers\Integrations\WordPressThemeReleaseController;
use App\Http\Controllers\Operator\FinanceFilesController;
use App\Http\Controllers\Sales\LeadFormController;
use App\Http\Controllers\Sales\PhoneBackupController;
use App\Panel\Http\Controllers\PanelChannelWebhookController;
use App\Panel\Http\Controllers\PanelIntakeController;
use Illuminate\Support\Facades\Route;

Route::post('/connectors/wordpress/pair', WordPressConnectorPairController::class)
    ->middleware('throttle:10,1')
    ->name('api.connectors.wordpress.pair');

Route::post('/connectors/wordpress/events', WordPressConnectorEventsController::class)
    ->middleware('throttle:120,1')
    ->name('api.connectors.wordpress.events');

// 1.13.0: a site whose host refuses MoxDOP's requests fetches them here itself and returns the answers.
Route::post('/connectors/wordpress/commands', WordPressConnectorCommandsController::class)
    ->middleware('throttle:240,1')
    ->name('api.connectors.wordpress.commands');

// 1.39.0: the Analiz screen in the site's own admin asks for its numbers (signed by the connector, answer signed back).
Route::post('/connectors/wordpress/analytics', WordPressConnectorAnalyticsController::class)
    ->middleware('throttle:120,1')
    ->name('api.connectors.wordpress.analytics');

// A writing site's publishing gate asks whether a member's text breaks its content rules (signed by the connector, answer signed back).
Route::post('/connectors/wordpress/text-check', WordPressConnectorTextCheckController::class)
    ->middleware('throttle:120,1')
    ->name('api.connectors.wordpress.text-check');

// 1.39.0: what the pages of a measured website report (a page opened, WhatsApp, phone or form used). One address can be
// a whole mobile network, so the limit is wide.
Route::post('/site/{key}', SiteVisitController::class)->where('key', '[a-z0-9]{24}')->middleware('throttle:1200,1')->name('api.site.visit');

// 1.4.1: short-lived signed link to one built connector ZIP, fetched by the plugin during an approved self-update.
Route::get('/connectors/wordpress/releases/{file}', WordPressConnectorReleaseController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->where('file', 'moxdop-wordpress-connector-[0-9.]+-[a-f0-9]{16}\.zip')
    ->name('api.connectors.wordpress.release');

// 1.33.0: short-lived signed link to one theme ZIP built from this repository, fetched during a site build.
Route::get('/connectors/wordpress/themes/{file}', WordPressThemeReleaseController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->where('file', '[a-z0-9][a-z0-9-]{1,40}-[a-f0-9]{16}\.zip')
    ->name('api.connectors.wordpress.theme');

// Finans: a day-long signed link to one mail paper no rule could read, for the Claude subscription round that reads it
// (MCP tool `finance`, action unread_papers). Only papers still waiting to be read are served.
Route::get('/finance/papers/{document}', [FinanceFilesController::class, 'paper'])
    ->middleware(['signed', 'throttle:60,1'])
    ->where('document', '[0-9]{1,18}')
    ->name('finance.paper');

Route::get('/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify'])
    ->middleware('throttle:30,1')->name('api.whatsapp.webhook');
Route::post('/whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'])
    ->middleware('throttle:300,1')->name('api.whatsapp.receive');

// Müşteri paneli, Sürüm 3: Meta's events for the brands' own channels (WhatsApp, Instagram, Messenger, lead forms).
Route::get('/panel/kanal/webhook', [PanelChannelWebhookController::class, 'verify'])
    ->middleware('throttle:30,1')->name('api.panel.channels.webhook');
Route::post('/panel/kanal/webhook', [PanelChannelWebhookController::class, 'receive'])
    ->middleware('throttle:600,1')->name('api.panel.channels.receive');

// Telefon bağlantısı (2026-11-04): a tiny WebDAV folder the phone (FolderSync) puts its WhatsApp backup on every morning.
Route::match(['OPTIONS', 'GET', 'HEAD', 'PUT', 'PROPFIND', 'PROPPATCH', 'MKCOL', 'DELETE', 'MOVE', 'COPY', 'LOCK', 'UNLOCK'], '/telefon-yedek/{path?}', PhoneBackupController::class)
    ->where('path', '.*')->middleware('throttle:120,1,phone-backup')->name('api.phone-backup');

// Satış (2026-11-05): site forms (moximu.com) posted server-to-server with the Form bağlantısı token.
Route::post('/satis/form', LeadFormController::class)->middleware('throttle:30,1')->name('api.sales.form');

// Hızlı not (2026-11-10): the browser extension's "+"; the capture key in the Authorization header is the login.
Route::get('/hizli-not', [QuickCaptureController::class, 'index'])->middleware('throttle:60,1')->name('api.quick-capture.index');
Route::post('/hizli-not', [QuickCaptureController::class, 'store'])->middleware('throttle:30,1')->name('api.quick-capture.store');
Route::post('/hizli-not/{reminder}/tik', [QuickCaptureController::class, 'toggle'])->whereNumber('reminder')->middleware('throttle:60,1')->name('api.quick-capture.toggle');

// Müşteri paneli: a brand's site form posts here (no session, no CSRF); the secret token in the address names the brand.
Route::domain((string) config('panel.domain'))->group(function (): void {
    Route::post('/f/{token}', PanelIntakeController::class)->where('token', '[A-Za-z0-9]{32,64}')->middleware('throttle:30,1')->name('panel.intake');
    Route::options('/f/{token}', [PanelIntakeController::class, 'options'])->where('token', '[A-Za-z0-9]{32,64}')->name('panel.intake.options');
});
