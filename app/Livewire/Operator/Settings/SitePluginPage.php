<?php

namespace App\Livewire\Operator\Settings;

use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\SiteMeter;
use App\Services\ExternalWrites\ExternalWriteService;
use App\Services\Integrations\WordPress\ConnectorRollout;
use App\Services\Site\WebsiteConnections;
use App\Services\SiteAnalytics\SiteAnalyticsReport;
use App\Services\SiteAnalytics\SiteMeters;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Sistem › Site eklentisi (Admin): the MoxDOP connector on every website. Sends the shipped version to all sites or to
 * one, shows how each send went, and switches the site's own measurement (Analiz) on and off. Our demo copies are
 * updated too but stay unmeasured, because their visitors are us.
 */
#[Layout('operator.layouts.app')]
#[Title('Site eklentisi')]
final class SitePluginPage extends Component
{
    /** A measured site that sent nothing for this long is pointed out. */
    private const int SILENT_HOURS = 72;

    public string $message = '';

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function sendAll(ConnectorRollout $rollout): void
    {
        $this->authorizeAdmin();
        $sent = $rollout->sendAll(auth()->user());
        $this->message = $sent['queued'] > 0 ? '' : 'Güncellenecek site yok.';
    }

    public function send(int $siteId, ExternalWriteService $writes): void
    {
        $this->authorizeAdmin();
        try {
            $writes->requestConnectorUpdate(auth()->user(), DigitalAsset::query()->findOrFail($siteId));
            $this->message = '';
        } catch (ValidationException $exception) {
            $this->message = (string) collect($exception->errors())->flatten()->first();
        }
    }

    public function toggle(int $siteId, SiteMeters $meters): void
    {
        $this->authorizeAdmin();
        $site = DigitalAsset::query()->where('type', 'website')->findOrFail($siteId);
        $meters->switch($site, ! $meters->for($site)->is_enabled);
        $this->message = '';
    }

    public function render(ConnectorRollout $rollout, SiteMeters $meters): View
    {
        $this->authorizeAdmin();
        $sites = DigitalAsset::query()->with('brand.customer')->where('type', 'website')->orderBy('name')->get();
        $status = WebsiteConnections::plugins($sites);
        $sends = $rollout->lastSends($sites->pluck('id')->all());
        $all = $meters->forAll($sites->filter(fn (DigitalAsset $site): bool => $status[$site->id]['paired']));
        $live = $demo = $missing = [];
        $busy = $current = 0;
        foreach ($sites as $site) {
            $connection = $status[$site->id];
            if (! $connection['paired']) {
                if ($site->brand_id !== null && ! $meters->isDemo($site) && $meters->isServed($site)) {
                    $missing[] = ['id' => $site->id, 'name' => self::address($site), 'brand' => $site->brand?->name];
                }

                continue;
            }
            $send = $sends->get($site->id);
            $sending = $connection['outdated'] && in_array($send?->status, ['queued', 'running'], true);
            $busy += (int) $sending;
            $current += (int) ! $connection['outdated'];
            $isDemo = $meters->isDemo($site);
            $meter = $all[$site->id];
            $row = ['id' => $site->id, 'name' => self::address($site), 'brand' => $site->brand?->name ?? 'Markasız', 'version' => $connection['version'] ?: '?',
                'on' => $meter->is_enabled, 'can_send' => $connection['updatable'] && ! $sending,
                ...$this->state($connection, $send, $sending, $meter, $isDemo, $meters->isServed($site))];
            $isDemo ? $demo[] = $row : $live[] = $row;
        }

        return view('livewire.operator.settings.site-plugin', [
            'version' => (string) config('moxdop-wordpress.connector_version'),
            'live' => $live,
            'demo' => $demo,
            'missing' => $missing,
            'busy' => $busy,
            'current' => $current,
            'total' => count($live) + count($demo),
            'waiting' => count(array_filter([...$live, ...$demo], fn (array $row): bool => $row['can_send'])),
        ]);
    }

    /**
     * @param  array{version: string, outdated: bool, updatable: bool}  $connection
     * @return array{tone: string, state: string, detail: string}
     */
    private function state(array $connection, ?ExternalWriteAction $send, bool $sending, SiteMeter $meter, bool $isDemo, bool $served): array
    {
        $say = fn (string $tone, string $state, string $detail = ''): array => ['tone' => $tone, 'state' => $state, 'detail' => $detail];
        if ($sending) {
            return $say('wait', $send?->status === 'running' ? 'Güncelleniyor' : 'Sırada');
        }
        if ($connection['outdated']) {
            return match (true) {
                ! $connection['updatable'] => $say('bad', 'Bir kez elle yüklenmeli'),
                $send !== null && $send->status === 'failed' => $say('bad', 'Güncellenemedi', (string) $send->error),
                default => $say('wait', 'Güncelleme bekliyor'),
            };
        }
        if (! $meter->is_enabled || ! $served) {
            return $say('wait', $isDemo ? 'Güncel' : 'Güncel, ölçüm kapalı');
        }
        if ($meter->last_visit_at === null) {
            return $say('wait', 'Güncel, ilk ziyaret bekleniyor');
        }
        $last = CarbonImmutable::instance($meter->last_visit_at)->setTimezone(SiteAnalyticsReport::TZ);
        $when = $last->isToday() ? 'bugün '.$last->format('H:i') : $last->format('d.m.Y H:i');

        return $last->lt(now()->subHours(self::SILENT_HOURS)) ? $say('bad', 'Ziyaret gelmiyor, son '.$when) : $say('ok', 'Ölçüyor, son ziyaret '.$when);
    }

    /** Our demo copies share one domain, so the folder is part of the name. */
    private static function address(DigitalAsset $site): string
    {
        $folder = trim((string) parse_url((string) $site->primary_url, PHP_URL_PATH), '/');

        return ($site->domain ?: $site->name).($folder !== '' ? '/'.$folder : '');
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->is_active && auth()->user()?->hasRole(Roles::ADMIN), 403);
    }
}
