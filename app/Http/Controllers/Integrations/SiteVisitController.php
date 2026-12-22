<?php

namespace App\Http\Controllers\Integrations;

use App\Services\SiteAnalytics\SiteMeters;
use App\Services\SiteAnalytics\VisitRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where the pages of a measured website report. The answer is always the same empty one: a visitor's browser does not
 * read it, and a stranger learns nothing about which keys exist.
 */
final class SiteVisitController
{
    public function __invoke(Request $request, string $key, SiteMeters $meters, VisitRecorder $recorder): Response
    {
        $answer = response()->noContent()->withHeaders(['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store']);
        $body = $request->getContent();
        if ($body === '' || strlen($body) > 8192) {
            return $answer;
        }
        $ping = json_decode($body, true, 6);
        $meter = is_array($ping) ? $meters->open($key) : null;
        $from = SiteMeters::host((string) ($request->headers->get('Origin') ?: $request->headers->get('Referer', '')));
        if ($meter === null || ! in_array($from, $meter['hosts'], true)) {
            return $answer;
        }
        $recorder->record($meter, $ping, (string) $request->ip(), (string) $request->userAgent());

        return $answer;
    }
}
