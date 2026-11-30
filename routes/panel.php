<?php

use App\Livewire\Panel\AccountPage;
use App\Livewire\Panel\HomePage;
use App\Livewire\Panel\ImportPage;
use App\Livewire\Panel\InboxPage;
use App\Livewire\Panel\LeadsPage;
use App\Livewire\Panel\MarketingPage;
use App\Livewire\Panel\PerformancePage;
use App\Livewire\Panel\PersonPage;
use App\Livewire\Panel\PresetsPage;
use App\Livewire\Panel\SupportPage;
use App\Livewire\Panel\UsersPage;
use App\Panel\Http\Controllers\PanelAuthController;
use App\Panel\Http\Controllers\PanelDownloadController;
use App\Panel\Http\Controllers\PanelImportController;
use App\Panel\Http\Controllers\PanelPushController;
use App\Panel\Http\Middleware\PanelAuthenticate;
use Illuminate\Support\Facades\Route;

// Müşteri paneli: these routes answer only on the panel host (config panel.domain); PanelHostBoundary refuses every
// other route there. Loaded inside the web group, before the operator routes.
Route::domain((string) config('panel.domain'))->name('panel.')->group(function (): void {
    Route::get('/giris', [PanelAuthController::class, 'create'])->name('login');
    Route::post('/giris', [PanelAuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    Route::post('/cikis', [PanelAuthController::class, 'destroy'])->name('logout');
    Route::get('/gir/{membership}/{operator}', [PanelAuthController::class, 'viewAs'])->whereNumber(['membership', 'operator'])->name('view-as');

    Route::middleware(PanelAuthenticate::class)->group(function (): void {
        Route::get('/sifre', [PanelAuthController::class, 'password'])->name('password');
        Route::post('/sifre', [PanelAuthController::class, 'updatePassword'])->name('password.store');
        Route::post('/marka', [PanelAuthController::class, 'brand'])->name('brand');
        Route::get('/bildirim/anahtar', [PanelPushController::class, 'key'])->name('push.key');
        Route::post('/bildirim/abone', [PanelPushController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
        Route::post('/bildirim/abone-sil', [PanelPushController::class, 'unsubscribe'])->name('push.unsubscribe');
        Route::get('/bildirim/son', [PanelPushController::class, 'latest'])->name('push.latest');
        Route::get('/dosya/{file}', [PanelDownloadController::class, 'file'])->whereNumber('file')->middleware(PanelAuthenticate::class.':files.view')->name('file');
        Route::get('/disa-aktar/adaylar', [PanelDownloadController::class, 'export'])->middleware(PanelAuthenticate::class.':manager')->name('export.leads');

        Route::livewire('/', HomePage::class)->name('home');
        Route::livewire('/adaylar', LeadsPage::class)->name('leads');
        Route::livewire('/adaylar/hazir-listeler', PresetsPage::class)->name('presets');
        Route::livewire('/adaylar/ice-aktar', ImportPage::class)->name('import');
        Route::get('/adaylar/ice-aktar/ornek', [PanelDownloadController::class, 'sample'])->middleware(PanelAuthenticate::class.':import.leads')->name('import.sample');
        Route::livewire('/adaylar/{person}', PersonPage::class)->whereNumber('person')->name('person');
        Route::livewire('/gelen-kutusu', InboxPage::class)->name('inbox');
        Route::post('/gelen-kutusu/yedek/{import}/parca', [PanelImportController::class, 'chunk'])->middleware(PanelAuthenticate::class.':manager')->name('inbox.backup.chunk');
        Route::livewire('/performans', PerformancePage::class)->name('performance');
        Route::livewire('/destek', SupportPage::class)->name('support');
        Route::livewire('/destek/dosyalar', SupportPage::class)->defaults('tab', 'dosyalar')->name('files');
        Route::livewire('/destek/toplantilar', SupportPage::class)->defaults('tab', 'toplantilar')->name('meetings');
        Route::livewire('/destek/duyurular', SupportPage::class)->defaults('tab', 'duyurular')->name('announcements');
        Route::get('/destek/belge/{document}', [PanelDownloadController::class, 'document'])->whereNumber('document')->middleware(PanelAuthenticate::class.':menu.support')->name('document');
        Route::get('/destek/dosya/{message}', [PanelDownloadController::class, 'ticketFile'])->whereNumber('message')->middleware(PanelAuthenticate::class.':menu.support')->name('support.file');
        Route::livewire('/kullanicilar', UsersPage::class)->name('users');

        Route::livewire('/pazarlama', MarketingPage::class)->name('report');
        Route::livewire('/pazarlama/yaptiklarimiz', MarketingPage::class)->defaults('tab', 'yaptiklarimiz')->name('work');
        Route::livewire('/pazarlama/yayinlanacaklar', MarketingPage::class)->defaults('tab', 'yayinlanacaklar')->name('upcoming');
        Route::livewire('/pazarlama/varliklar', MarketingPage::class)->defaults('tab', 'varliklar')->name('assets');

        Route::livewire('/hesap', AccountPage::class)->name('services');
        Route::livewire('/hesap/faturalar', AccountPage::class)->defaults('tab', 'faturalar')->name('invoices');
        Route::livewire('/hesap/odemeler', AccountPage::class)->defaults('tab', 'odemeler')->name('payments');
        Route::livewire('/hesap/yenilemeler', AccountPage::class)->defaults('tab', 'yenilemeler')->name('renewals');
        Route::get('/hesap/fatura/{invoice}', [PanelDownloadController::class, 'invoice'])->whereNumber('invoice')->middleware(PanelAuthenticate::class.':manager')->name('invoice');
    });
});
