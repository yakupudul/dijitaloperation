<?php

namespace App\Http\Controllers\Integrations;

use App\Services\Integrations\WordPress\WordPressConnectorPairingService;
use App\Services\Integrations\WordPress\WordPressPairingRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class WordPressConnectorPairController
{
    public function __invoke(Request $request, WordPressConnectorPairingService $pairing): JsonResponse
    {
        // One sentence at a time: the connector (1.42.1+) shows `message` to the site admin as it is.
        $validated = Validator::make($request->all(), [
            'pairing_code' => ['required', 'string', 'max:64'],
            'site_url' => ['required', 'url:https', 'max:2048'],
            'home_url' => ['required', 'url:https', 'max:2048'],
            'status_url' => ['required', 'url:https', 'max:2048'],
            'snapshot_url' => ['required', 'url:https', 'max:2048'],
            'installation_id' => ['required', 'uuid'],
            'plugin_version' => ['required', 'string', 'max:32'],
        ], [
            'url' => 'Bu sitenin adresi https:// ile başlamıyor (:input). WordPress › Ayarlar › Genel\'de iki adresi de https:// yapıp yeniden dene.',
        ])->stopOnFirstFailure()->validate();

        try {
            $result = $pairing->complete($validated);
        } catch (WordPressPairingRefused $refused) {
            return response()->json(['message' => $refused->getMessage(), 'reason' => $refused->reason], 422);
        }

        return response()->json([
            'data' => [
                ...$result,
                'schema_version' => 1,
                'signature_algorithm' => 'hmac-sha256',
            ],
        ], 201);
    }
}
