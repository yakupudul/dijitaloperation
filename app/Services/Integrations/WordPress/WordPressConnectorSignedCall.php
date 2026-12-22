<?php

namespace App\Services\Integrations\WordPress;

use App\Models\CoreConnection;
use App\Support\Integrations\WordPress\WordPressConnectorCanonicalJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A question a paired site asks MoxDOP: signed by the connector the same way as its events, used once, and answered
 * with a signature the connector checks.
 */
final class WordPressConnectorSignedCall
{
    /** @return array{connection: CoreConnection, secret: string, nonce: string} */
    public function accept(Request $request, string $path): array
    {
        abort_if(strlen($request->getContent()) > 65536, 413);
        $installation = (string) $request->header('X-MoxDOP-Installation', '');
        $client = (string) $request->header('X-MoxDOP-Client', '');
        $nonce = (string) $request->header('X-MoxDOP-Nonce', '');
        $timestamp = (string) $request->header('X-MoxDOP-Timestamp', '');
        $provided = strtolower((string) $request->header('X-MoxDOP-Signature', ''));
        abort_unless(preg_match('/^[a-f0-9-]{36}$/i', $installation) && preg_match('/^[a-f0-9-]{36}$/i', $nonce)
            && ctype_digit($timestamp) && preg_match('/^[a-f0-9]{64}$/', $provided), 401);
        abort_if(abs(time() - (int) $timestamp) > 300, 401);

        $connection = CoreConnection::query()->with('credential')->where('type', WordPressConnectorPairingService::CONNECTION_TYPE)
            ->where('enabled', true)->where('config->pairing_state', WordPressConnectorPairingService::PAIRED)->where('config->installation_id', $installation)->get()
            ->first(fn (CoreConnection $candidate): bool => hash_equals((string) data_get($candidate->credential?->encrypted_payload, 'client_id', ''), $client));
        $secret = data_get($connection?->credential?->encrypted_payload, 'shared_secret');
        abort_unless($connection !== null && is_string($secret), 401);
        $canonical = implode("\n", ['POST', $path, '', $timestamp, $nonce, hash('sha256', $request->getContent())]);
        abort_unless(hash_equals(hash_hmac('sha256', $canonical, $secret), $provided), 401);
        abort_if(DB::table('website_connector_nonces')->where('connection_id', $connection->id)->where('nonce', $nonce)->exists(), 409);
        DB::table('website_connector_nonces')->insert(['connection_id' => $connection->id, 'nonce' => $nonce, 'created_at' => now()]);

        return ['connection' => $connection, 'secret' => $secret, 'nonce' => $nonce];
    }

    /** @param  array<string, mixed>  $data */
    public function answer(array $data, string $secret, string $nonce): JsonResponse
    {
        $time = time();

        return response()->json(['data' => $data, 'meta' => [
            'server_time' => $time, 'request_nonce' => $nonce,
            'signature' => hash_hmac('sha256', implode("\n", [(string) $time, $nonce, hash('sha256', WordPressConnectorCanonicalJson::encode($data))]), $secret),
        ]]);
    }
}
