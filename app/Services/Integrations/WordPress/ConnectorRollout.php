<?php

namespace App\Services\Integrations\WordPress;

use App\Models\CoreConnection;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\User;
use App\Services\ExternalWrites\ExternalWriteService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sending the connector version MoxDOP ships to the websites: to every site that can take it, and how the last send of
 * each site went. Used by Web siteleri and by Sistem › Site eklentisi.
 */
final class ConnectorRollout
{
    public function __construct(private readonly ExternalWriteService $writes, private readonly WordPressManagementService $management) {}

    /** @return array{queued: int, skipped: int} sites that cannot take it (up to date, too old, not paired) are counted, not failed */
    public function sendAll(User $actor): array
    {
        $queued = $skipped = 0;
        $siteIds = CoreConnection::query()->where('type', 'wordpress_connector')->where('enabled', true)->whereNotNull('digital_asset_id')->pluck('digital_asset_id');
        foreach (DigitalAsset::query()->whereIn('id', $siteIds)->get() as $site) {
            if (! $this->management->connectorUpdateState((int) $site->id)['available']) {
                $skipped++;

                continue;
            }
            try {
                $this->writes->requestConnectorUpdate($actor, $site);
                $queued++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /**
     * The newest send of this version per site.
     *
     * @param  list<int>  $siteIds
     * @return Collection<int, ExternalWriteAction> keyed by site id
     */
    public function lastSends(array $siteIds): Collection
    {
        $latest = ExternalWriteAction::query()->where('action', ExternalWriteAction::ACTION_CONNECTOR_UPDATE)->whereIn('digital_asset_id', $siteIds)
            ->groupBy('digital_asset_id')->selectRaw('max(id) as id')->pluck('id');

        return ExternalWriteAction::query()->whereIn('id', $latest)->get()
            ->filter(fn (ExternalWriteAction $action): bool => data_get($action->request_payload, 'to') === (string) config('moxdop-wordpress.connector_version'))
            ->keyBy('digital_asset_id');
    }
}
