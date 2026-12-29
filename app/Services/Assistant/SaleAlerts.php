<?php

namespace App\Services\Assistant;

use App\Mcp\Tools\Todos;
use App\Models\DigitalAsset;
use App\Models\Reminder;
use App\Services\Calendar\QuickCapture;
use App\Services\Sales\LeadIntake;
use Throwable;

/**
 * Kasa sesi (yakup 2026-11-14, "ikas'taki gibi sipariş gelince ses"): the agency's own shop (hesap.moximu.com, theme
 * moximu-hesap) writes two events into the connector outbox: `commerce.order_paid` (a paid order) and
 * `commerce.application` (a free ön değerlendirme). Each becomes one phone notification. A paid order always rings
 * (also in izin modu and above the daily limit, PushPolicy OWN) and carries the cash register sound; an application
 * carries a soft chime and is silent at night. The sound itself is played by the open panel (public/sw.js →
 * resources/js/operator.js); with the app closed the phone's own notification sound rings.
 *
 * Sayfa talebi (yakup 2026-12-14, "page claim gelmiş ya neden söylemiyorsun bana?"): a directory site (hospika.com,
 * theme hospika) writes `listing.claim` when a clinic asks to manage its page. It rings like an application and puts
 * one job on Yapılacaklar, because only he decides. How a claim is verified stands beside it on the site's own screen
 * (Klinik başvuruları), never here: that rule is the site's and changes there. The site ends the title with how far the
 * claim is (CLAIM_STATES) and writes a new event when that changes; the newer job then takes the older one's place.
 */
final class SaleAlerts
{
    public const string PAID = 'sale:paid:';

    public const string LEAD = 'sale:lead:';

    public const string CLAIM = 'sale:claim:';

    public const array TYPES = ['commerce.order_paid', 'commerce.application', 'listing.claim'];

    /** What the directory site puts behind a claim's title: ready to approve, code awaited, own e-mail not confirmed. */
    private const array CLAIM_STATES = ['(onaya hazır)', '(kodunu bekle)', '(kendi e-postasını doğrulamadı)'];

    public function __construct(private readonly PushNotifier $push) {}

    /** The sound a notification carries, by its dedupe key ('' = none). */
    public static function soundOf(string $dedupeKey): string
    {
        return str_starts_with($dedupeKey, self::PAID) ? 'kasa'
            : (str_starts_with($dedupeKey, self::LEAD) || str_starts_with($dedupeKey, self::CLAIM) ? 'zil' : '');
    }

    /** @param  list<array<string, mixed>>  $events  events just stored for this site */
    public function fromEvents(int $assetId, array $events): int
    {
        $sent = 0;
        foreach ($events as $event) {
            $type = (string) ($event['type'] ?? '');
            if (! in_array($type, self::TYPES, true)) {
                continue;
            }
            $site = $this->siteName($assetId);
            $title = trim((string) ($event['title'] ?? ''));
            $url = filled($event['url'] ?? null) && str_starts_with((string) $event['url'], 'https://') ? (string) $event['url'] : null;
            $id = $assetId.':'.(string) $event['object_id'];
            if ($type === 'commerce.order_paid') {
                $sent += $this->push->browser(self::PAID.$id, 'Yeni sipariş geldi', ($title !== '' ? $title : 'Ödeme alındı').' · '.$site, 'high', $url);

                continue;
            }
            if ($type === 'listing.claim') {
                $sent += $this->push->browser(self::CLAIM.$id, 'Yeni sayfa sahiplenme talebi', ($title !== '' ? $title : 'Bir tesis sayfasını istiyor').' · '.$site,
                    LeadIntake::quiet() ? 'low' : 'high', $url);
                $this->claimJob($site, $title, $url);

                continue;
            }
            $sent += $this->push->browser(self::LEAD.$id, 'Yeni ön değerlendirme başvurusu', ($title !== '' ? $title : 'Ücretsiz başvuru').' · '.$site,
                LeadIntake::quiet() ? 'low' : 'high', $url);
        }

        return $sent;
    }

    /** Sends the notification of a test order, the same way a real one goes (Bildirim › Kasa sesini dene). */
    public function test(int $userId): int
    {
        return $this->push->browser(self::PAID.'test:'.$userId.':'.now()->format('YmdHis'), 'Yeni sipariş geldi',
            'Deneme: Mevzuat denetimi · 3.000 ₺ · hesap.moximu.com', 'high', null);
    }

    /**
     * One open job per claim on Yapılacaklar. The outbox may deliver the same event twice (nothing changes then), and a
     * claim comes again when its state changes: the new job is opened and the older one of that claim is closed.
     */
    private function claimJob(string $site, string $title, ?string $url): void
    {
        $user = Todos::operator();
        if ($user === null) {
            return;
        }
        $title = $title !== '' ? str_replace(["\r", "\n"], ' ', $title) : 'yeni talep';
        $claim = trim(str_replace(self::CLAIM_STATES, '', $title));
        $head = fn (string $title): string => 'Sayfa talebini doğrula ('.$site.'): '.$title;
        $stored = fn (string $title): string => QuickCapture::parse($head($title))['title'];
        $open = Reminder::query()->where('user_id', $user->id)->where('kind', 'task')->whereNull('done_at')
            ->whereIn('title', array_map($stored, [$title, $claim, ...array_map(fn (string $state): string => $claim.' '.$state, self::CLAIM_STATES)]))->get();
        if ($open->contains('title', $stored($title))) {
            return;
        }
        try {
            app(QuickCapture::class)->capture($user, $head($title)."\nKlinik başvuruları ekranını aç. Nasıl doğrulanacağı talebin yanında yazıyor; sonra onayla ya da reddet.", $url);
            $open->each(fn (Reminder $older) => app(ReminderService::class)->complete($older));
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function siteName(int $assetId): string
    {
        $asset = DigitalAsset::query()->find($assetId);
        $host = (string) ($asset?->domain ?: (parse_url((string) $asset?->primary_url, PHP_URL_HOST) ?: $asset?->name));

        return $host !== '' ? (string) preg_replace('/^www\./', '', $host) : 'site';
    }
}
