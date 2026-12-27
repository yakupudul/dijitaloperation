<?php

namespace App\Http\Controllers\Integrations;

use App\Models\DigitalAsset;
use App\Services\Integrations\WordPress\WordPressConnectorSignedCall;
use App\Services\Site\MemberTextCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A writing site's publishing gate asks here whether a member's text breaks its content rules (signed with the
 * connector's secret, answer signed back). 503: no verdict now; the site keeps the text waiting or checks it later.
 */
final class WordPressConnectorTextCheckController
{
    public const string PATH = '/api/connectors/wordpress/text-check';

    public function __invoke(Request $request, WordPressConnectorSignedCall $call, MemberTextCheck $check): JsonResponse
    {
        ['connection' => $connection, 'secret' => $secret, 'nonce' => $nonce] = $call->accept($request, self::PATH);
        $input = Validator::make($request->json()->all(), [
            'kind' => ['required', Rule::in(MemberTextCheck::KINDS)],
            'genre' => ['nullable', 'string', 'max:40'],
            'title' => ['nullable', 'string', 'max:300', 'required_without:text'],
            'text' => ['nullable', 'string', 'max:'.MemberTextCheck::TEXT_LIMIT, 'required_without:title'],
            'part' => ['nullable', 'integer', 'min:1', 'max:8'],
            'parts' => ['nullable', 'integer', 'min:1', 'max:8'],
        ])->validate();
        $site = DigitalAsset::query()->findOrFail((int) $connection->digital_asset_id);
        $verdict = $check->verdict($site, $input);
        abort_if($verdict === null, 503);

        return $call->answer($verdict, $secret, $nonce);
    }
}
