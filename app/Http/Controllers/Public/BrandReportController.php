<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\AgencySetting;
use App\Models\BrandSession;
use Illuminate\Contracts\View\View;

/**
 * The customer's one-page monthly report (`/rapor/{token}`, Marka Düzeni 2.6): no login, not indexed, opened only with
 * the link the operator sends himself. Shows what the session wrote for the customer and the start numbers beside the
 * last 30 full days as they were when the session was written; nothing internal (findings, plans, evidence) is on it.
 */
final class BrandReportController extends Controller
{
    public function show(string $token): View
    {
        return $this->page($token, false);
    }

    /** The same link with the last three approved months together: what was done month by month, the numbers as they stand, what comes next. */
    public function quarter(string $token): View
    {
        return $this->page($token, true);
    }

    private function page(string $token, bool $quarter): View
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);
        $session = BrandSession::query()->with('brand:id,name')->where('token', $token)->firstOrFail();
        $months = $quarter ? BrandSession::query()->where('brand_id', $session->brand_id)->where('status', 'approved')->where('month', '<=', $session->month)
            ->orderByDesc('month')->limit(3)->get()->reverse()->values() : collect();
        abort_if($quarter && $months->count() < 2, 404);

        return view('public.brand-report', ['session' => $session, 'months' => $months,
            'agency' => str_contains(mb_strtolower($name = (string) AgencySetting::query()->value('agency_name')), 'moxdop') || $name === '' ? 'Moximu' : $name]);
    }
}
