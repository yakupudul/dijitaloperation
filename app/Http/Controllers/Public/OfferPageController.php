<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\AgencySetting;
use App\Models\OfferPage;
use App\Services\Sales\OfferPages;
use App\Services\Sales\SalesLeads;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * A prospect's offer page (`/teklif/{token}`): no login, not indexed, opened only with the link the operator sends.
 * A signed-in operator's look is a preview and is not counted.
 */
final class OfferPageController extends Controller
{
    public function show(string $token, OfferPages $offers): View
    {
        $page = $this->page($token);
        if (! auth()->check()) {
            $offers->opened($page);
        }

        return view('public.offer-page', ['page' => $page, 'agency' => str_contains(mb_strtolower($name = (string) AgencySetting::query()->value('agency_name')), 'moxdop') || $name === '' ? 'Moximu' : $name]);
    }

    /** "Başlayalım": the moment is kept and the person lands in WhatsApp with the sentence ready. */
    public function start(string $token): RedirectResponse
    {
        $page = $this->page($token);
        if (! auth()->check() && $page->started_at === null) {
            $page->forceFill(['started_at' => now()])->save();
        }

        return redirect()->away('https://wa.me/90'.SalesLeads::OWN_PHONES[0].'?text='.rawurlencode('Merhaba, '.$page->name.' için gönderdiğiniz teklifi inceledim, başlayalım.'));
    }

    private function page(string $token): OfferPage
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);

        return OfferPage::query()->where('token', $token)->firstOrFail();
    }
}
