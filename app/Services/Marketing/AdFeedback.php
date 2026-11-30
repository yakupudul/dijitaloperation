<?php

namespace App\Services\Marketing;

use App\Models\Brand;
use App\Models\ConversionFeedback;
use App\Panel\Models\PanelBrandSetting;
use App\Panel\Models\PanelPerson;
use App\Panel\Models\PanelRequest;
use App\Panel\Support\PanelContext;
use App\Panel\Support\PanelStages;
use App\Services\Integrations\Google\GoogleApiClient;
use App\Services\Integrations\Google\GoogleMeasurement;
use App\Services\Measurement\MeasurementSetup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Reklama geri bildirim: a person who came from an ad and then got an appointment, or came, is told back to the ad
 * account as an offline conversion of the click that brought them, so the account learns from who really came and not
 * from who clicked. Only the click id and the time leave MoxDOP; no name, phone or message.
 *
 * Google Ads: two upload conversion actions are made in the brand's account the first time they are needed, both
 * secondary, so bidding does not change until the operator makes one of them primary. Meta clicks (WhatsApp ads) are
 * kept in the same book and wait; nothing is sent to Meta from here.
 */
final class AdFeedback
{
    public const int CLICK_DAYS = 90;

    public const int MAX_ATTEMPTS = 6;

    /** A click younger than this is not known to Google Ads yet. */
    public const int MIN_CLICK_AGE_HOURS = 24;

    public const int PER_RUN = 200;

    /** event => [name of the conversion action, Google's category] */
    public const array ACTIONS = [
        'appointment' => ['Randevu (panelden)', 'BOOK_APPOINTMENT'],
        'came' => ['Gelen kişi (panelden)', 'CONVERTED_LEAD'],
    ];

    public function __construct(
        private readonly PanelContext $panel,
        private readonly MeasurementSetup $setup,
        private readonly GoogleApiClient $google,
        private readonly GoogleMeasurement $measurement,
    ) {}

    /** Called when a person's step changes; writes the waiting rows for the clicks that brought them. */
    public function record(PanelPerson $person, string $stage, ?CarbonImmutable $at = null): int
    {
        $events = match ($stage) {
            PanelStages::APPOINTMENT => ['appointment'],
            PanelStages::CAME, PanelStages::CUSTOMER => ['came'],
            default => [],
        };
        if ($events === []) {
            return 0;
        }
        $at ??= CarbonImmutable::now();
        $made = 0;
        foreach ($this->clicks($person, $at) as [$network, $clickId]) {
            foreach ($events as $event) {
                $row = ConversionFeedback::query()->firstOrCreate(
                    ['brand_id' => $person->brand_id, 'network' => $network, 'click_id' => $clickId, 'event' => $event],
                    ['person_id' => $person->id, 'happened_at' => $at, 'status' => ConversionFeedback::WAITING],
                );
                $made += $row->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $made;
    }

    /**
     * The newest ad click of each network among the person's requests of the last 90 days.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function clicks(PanelPerson $person, CarbonImmutable $at): array
    {
        $requests = $this->panel->system(fn (): Collection => PanelRequest::query()->where('brand_id', $person->brand_id)->where('person_id', $person->id)
            ->where('received_at', '>=', $at->subDays(self::CLICK_DAYS))->orderByDesc('received_at')->limit(20)->get(['id', 'meta', 'received_at']));
        $out = [];
        foreach ($requests as $request) {
            $gclid = trim((string) data_get($request->meta, 'gclid', ''));
            if ($gclid !== '' && ! isset($out['google']) && preg_match('/^[A-Za-z0-9_-]{20,200}$/', $gclid) === 1) {
                $out['google'] = ['google', $gclid];
            }
            $clid = trim((string) data_get($request->meta, 'ad.clid', ''));
            if ($clid !== '' && ! isset($out['meta'])) {
                $out['meta'] = ['meta', mb_substr($clid, 0, 255)];
            }
        }

        return array_values($out);
    }

    /**
     * Sends what waits to Google Ads, brand by brand. A brand that is switched off, or has no Google Ads account, keeps
     * its rows waiting.
     *
     * @return array{sent: int, failed: int, waiting: int}
     */
    public function send(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $out = ['sent' => 0, 'failed' => 0, 'waiting' => 0];
        // Conversion measurement, not a campaign write: the campaign switch (google_ads.enabled) does not close it.
        if (! (bool) config('moxdop-external-writes.enabled', true)) {
            return $out;
        }
        $rows = ConversionFeedback::query()->where('network', 'google')->where('status', ConversionFeedback::WAITING)
            ->where('happened_at', '<=', $now->subHours(self::MIN_CLICK_AGE_HOURS))->orderBy('id')->limit(self::PER_RUN)->get();
        foreach ($rows->groupBy('brand_id') as $brandId => $group) {
            $brand = Brand::query()->find($brandId);
            if ($brand === null || PanelBrandSetting::forBrand((int) $brandId)->ad_feedback === false) {
                $out['waiting'] += $group->count();

                continue;
            }
            try {
                $result = $this->upload($brand, $group);
            } catch (Throwable $e) {
                $result = ['sent' => 0, 'failed' => 0, 'waiting' => $group->count()];
                $this->miss($group, mb_substr($e->getMessage(), 0, 480));
            }
            foreach ($result as $key => $count) {
                $out[$key] += $count;
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, ConversionFeedback>  $rows
     * @return array{sent: int, failed: int, waiting: int}
     */
    private function upload(Brand $brand, Collection $rows): array
    {
        $ads = $this->setup->bindings($brand)['google_ads'] ?? null;
        $integration = $this->measurement->integration();
        if ($ads === null || $integration === null) {
            $this->miss($rows, 'Markaya bağlı Google Ads hesabı yok.', count: false);

            return ['sent' => 0, 'failed' => 0, 'waiting' => $rows->count()];
        }
        $actions = $this->actions($brand, $ads, $rows->pluck('event')->unique()->all());
        $rows = $rows->values();
        $conversions = $rows->map(fn (ConversionFeedback $row): array => [
            'gclid' => $row->click_id,
            'conversionAction' => $actions[$row->event],
            'conversionDateTime' => CarbonImmutable::instance($row->happened_at)->timezone('Europe/Istanbul')->format('Y-m-d H:i:sP'),
        ])->all();
        $response = $this->google->uploadAdsClickConversions($integration, $ads['customer_id'], $conversions, $ads['login_customer_id']);
        if (! $response->successful()) {
            $this->miss($rows, 'Google Ads: '.mb_substr((string) (data_get($response->json(), 'error.message') ?? $response->status()), 0, 460));

            return ['sent' => 0, 'failed' => 0, 'waiting' => $rows->count()];
        }
        $errors = [];
        foreach ((array) data_get($response->json(), 'partialFailureError.details.0.errors', []) as $error) {
            $index = data_get($error, 'location.fieldPathElements.0.index');
            if ($index !== null) {
                $errors[(int) $index] = mb_substr((string) (data_get($error, 'message') ?? 'Google Ads kabul etmedi.'), 0, 480);
            }
        }
        $out = ['sent' => 0, 'failed' => 0, 'waiting' => 0];
        foreach ($rows as $i => $row) {
            if (! isset($errors[$i])) {
                $row->forceFill(['status' => ConversionFeedback::SENT, 'sent_at' => now(), 'detail' => null, 'attempts' => $row->attempts + 1])->save();
                $out['sent']++;

                continue;
            }
            $this->miss(collect([$row]), $errors[$i]);
            $out[$row->fresh()->status === ConversionFeedback::FAILED ? 'failed' : 'waiting']++;
        }

        return $out;
    }

    /**
     * The upload conversion actions of the account by event, made when missing (secondary, one per click).
     *
     * @param  array{customer_id: string, login_customer_id: string}  $ads
     * @param  list<string>  $events
     * @return array<string, string> event => resource name
     */
    private function actions(Brand $brand, array $ads, array $events): array
    {
        $integration = $this->measurement->integration();
        $find = function () use ($integration, $ads): array {
            $response = $this->google->searchAds($integration, $ads['customer_id'], "SELECT conversion_action.resource_name, conversion_action.name FROM conversion_action WHERE conversion_action.type = 'UPLOAD_CLICKS' AND conversion_action.status = 'ENABLED'", $ads['login_customer_id']);
            if (! $response->successful()) {
                throw new \RuntimeException('Google Ads dönüşüm eylemleri okunamadı.');
            }

            return collect((array) ($response->json()['results'] ?? []))->mapWithKeys(fn (array $r): array => [(string) data_get($r, 'conversionAction.name') => (string) data_get($r, 'conversionAction.resourceName')])->all();
        };
        $have = $find();
        $missing = [];
        foreach ($events as $event) {
            [$label, $category] = self::ACTIONS[$event];
            if (! isset($have[MeasurementSetup::PREFIX.$label])) {
                $missing[] = ['name' => MeasurementSetup::PREFIX.$label, 'type' => 'UPLOAD_CLICKS', 'category' => $category, 'status' => 'ENABLED',
                    'primaryForGoal' => false, 'countingType' => 'ONE_PER_CLICK', 'valueSettings' => ['defaultValue' => 0, 'alwaysUseDefaultValue' => true]];
            }
        }
        if ($missing !== []) {
            $made = $this->google->createAdsUploadConversionActions($integration, $ads['customer_id'], $missing, $ads['login_customer_id']);
            if (! $made->successful()) {
                throw new \RuntimeException('Google Ads dönüşüm eylemi açılamadı: '.mb_substr((string) (data_get($made->json(), 'error.message') ?? $made->status()), 0, 300));
            }
            $have = $find();
        }
        $out = [];
        foreach ($events as $event) {
            $out[$event] = $have[MeasurementSetup::PREFIX.self::ACTIONS[$event][0]] ?? throw new \RuntimeException('Google Ads dönüşüm eylemi bulunamadı.');
        }

        return $out;
    }

    /** @param Collection<int, ConversionFeedback> $rows */
    private function miss(Collection $rows, string $why, bool $count = true): void
    {
        foreach ($rows as $row) {
            $attempts = $row->attempts + ($count ? 1 : 0);
            $row->forceFill(['attempts' => $attempts, 'detail' => $why, 'status' => $attempts >= self::MAX_ATTEMPTS ? ConversionFeedback::FAILED : ConversionFeedback::WAITING])->save();
        }
    }

    /**
     * The numbers of one brand for its page.
     *
     * @return array{on: bool, sent: int, waiting: int, failed: int, meta: int, last: ?string}
     */
    public function summary(int $brandId): array
    {
        $rows = ConversionFeedback::query()->where('brand_id', $brandId)->get(['network', 'status', 'detail', 'id']);
        $google = $rows->where('network', 'google');

        return [
            'on' => PanelBrandSetting::forBrand($brandId)->ad_feedback !== false,
            'sent' => $google->where('status', ConversionFeedback::SENT)->count(),
            'waiting' => $google->where('status', ConversionFeedback::WAITING)->count(),
            'failed' => $google->where('status', ConversionFeedback::FAILED)->count(),
            'meta' => $rows->where('network', 'meta')->count(),
            'last' => $google->where('status', '!=', ConversionFeedback::SENT)->sortByDesc('id')->first()?->detail,
        ];
    }
}
