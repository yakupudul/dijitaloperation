<?php

namespace App\Support\Demo;

use App\Models\AgencySetting;
use App\Models\Brand;
use App\Models\DigitalAsset;
use App\Support\Roles;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Canonical operator navigation for the TailAdmin operator shell (the class name is legacy).
 *
 * MoxDOP v2 (Faz 0): the sidebar is exactly Bugün · Onarım masası · İçerik · İşletme profilleri · Google Ads · Meta reklamları ·
 * (Kazananlar · Stratejiler · Sorgular left with Aşama 11, 2026-10-22) · Markalar (Müşteriler merged in, 2026-10-19) · Web siteleri (Dijital varlıklar left the menu 2026-10-20: every asset is on its brand page, under Entegrasyonlar too) · WhatsApp (admins) ·
 * Entegrasyonlar · Ayarlar: Çalışma (no heading), Kanallar, Büyüme, Portföy, and Sistem pinned at the bottom (menu
 * prototype approved 2026-10-20).
 * Ayarlar carries the settings screens as tabs: AI işlemleri ve promptlar, Standartlar, Sektör ve hizmet kataloğu,
 * Kullanıcılar, Sistem. Every other screen is reached from a brand / asset page or a direct link.
 */
final class DemoMenu
{
    /**
     * The sidebar holds one entry per job; related screens are its children and show as tabs on each other (W7).
     *
     * @return list<array{label: string, pinned: bool, items: list<array{label: string, route: string, icon: string, children: list<array{label: string, route: string}>, active: list<string>}>}>
     */
    public static function groups(): array
    {
        $tr = app()->getLocale() === 'tr';

        $item = static fn (string $label, string $route, string $icon, array $children = [], array $active = []): array => ['label' => $label, 'route' => $route, 'icon' => $icon, 'children' => $children, 'active' => $active];
        // A child may name its group (Ayarlar: Ajans / Kurallar / Makine): the page's tabs then show the groups first, the group's own screens under them.
        $child = static fn (string $label, string $route, ?string $group = null): array => ['label' => $label, 'route' => $route] + ($group !== null ? ['group' => $group] : []);

        $group = static fn (string $label, array $items, bool $pinned = false): array => ['label' => $label, 'items' => $items, 'pinned' => $pinned];
        $own = self::agencyBrand();

        // Menü düzeni 2026-11-09 (yakup "yap", thread "MoxDOP panel menüsünü iyileştir"): order follows the work's weight.
        // Günüm (the day) · Moximu (money in) · Müşteri işleri (brands and the work done for them) · Kanallar · Sistem
        // pinned. Portföy and Web siteleri are tabs of Markalar (three lists of the same brands were three entries);
        // Akış left the menu: the top bar's "N çalışıyor" pill opens it. The flattened order is locked by
        // PanelDesignFreezeTest.
        $admin = (bool) auth()->user()?->hasRole(Roles::ADMIN);
        $moximu = $own['name'] ?? 'Moximu';

        // Arayüz kararı (yakup 2026-11-17): the menu is four entries. Bugün (which brand needs me), Markalar (the brand
        // page is the one workplace; the work-type and channel desks are its tabs and open from a brand's assets),
        // the agency's own business, Sistem. No screen was deleted: every former entry is a tab of one of the four.
        return [
            $group('', [
                $item($tr ? 'Bugün' : 'Today', 'operator.dashboard', 'dashboard', [
                    $child($tr ? 'Onay kutusu' : 'Approvals', 'operator.komuta'),
                    $child($tr ? 'Takvim' : 'Calendar', 'operator.calendar'),
                    $child($tr ? 'Hedef' : 'Goal', 'operator.goal'),
                    $child($tr ? 'Cep' : 'Pocket', 'operator.pocket'),
                ], ['operator.today']),
                $item(__('operator.nav.brands'), 'operator.brands', 'brands', [
                    $child($tr ? 'Portföy' : 'Portfolio', 'operator.portfolio', $tr ? 'Markalar' : 'Brands'),
                    $child($tr ? 'Web siteleri' : 'Websites', 'operator.websites', $tr ? 'Markalar' : 'Brands'),
                    // Müşteriler (yakup 2026-11-27 "müşteriler alanına menüden ulaşamıyorum"): the paying side of the brands, with fatura bilgileri.
                    $child($tr ? 'Müşteriler' : 'Customers', 'operator.customers', $tr ? 'Markalar' : 'Brands'),
                    $child($tr ? 'Teslim' : 'Delivery', 'operator.delivery', $tr ? 'Markalar' : 'Brands'),
                    $child($tr ? 'Onarım masası' : 'Repair desk', 'operator.repair', $tr ? 'İşler' : 'Work'),
                    $child($tr ? 'İçerik' : 'Content', 'operator.content', $tr ? 'İşler' : 'Work'),
                    $child($tr ? 'Bağlantılar' : 'Links', 'operator.links', $tr ? 'İşler' : 'Work'),
                    $child($tr ? 'İşletme profilleri' : 'Business profiles', 'operator.gbp-desk', $tr ? 'Kanallar' : 'Channels'),
                    $child('Google Ads', 'operator.google-ads-desk', $tr ? 'Kanallar' : 'Channels'),
                    $child($tr ? 'Meta reklamları' : 'Meta ads', 'operator.meta-desk', $tr ? 'Kanallar' : 'Channels'),
                    $child($tr ? 'Yapay zekâ görünürlüğü' : 'AI reach', 'operator.ai-reach', $tr ? 'Kanallar' : 'Channels'),
                ], ['operator.brand', 'operator.customers', 'operator.customer', 'operator.customer.create', 'operator.customer.edit', 'operator.website', 'operator.work',
                    'operator.gbp-posts', 'operator.gbp-branch-pages', 'operator.gbp-profile-fields', 'operator.gbp-photos', 'operator.gbp-reviews', 'operator.gbp',
                    'operator.google-ads-terms', 'operator.google-ads-changes', 'operator.google-ads-ads', 'operator.google-ads-measurement', 'operator.google-ads-services', 'operator.google-ads.overview',
                    'operator.meta.overview', 'operator.meta.campaign', 'operator.meta.assign', 'operator.meta-strategy', 'operator.meta.campaign-ad']) + ['head' => $tr ? 'Tüm markalar' : 'All brands'],
                $item($moximu, 'operator.sales', 'prospects', [
                    ...($admin ? [$child($tr ? 'Finans' : 'Finance', 'operator.finance')] : []),
                    ...($admin ? [$child($tr ? 'Gelen kutusu' : 'Inbox', 'operator.inbox')] : []),
                    $child($tr ? 'Pazarlama' : 'Marketing', 'operator.marketing'),
                    $child($tr ? 'Sosyal medya' : 'Social', 'operator.social'),
                    ...($own !== null && $own['website'] !== null ? [$child($tr ? 'Web sitemiz' : 'Our website', 'operator.website') + ['params' => ['assetId' => $own['website']]]] : []),
                    ...($own !== null ? [$child($tr ? 'Marka kartımız' : 'Our brand', 'operator.brand') + ['params' => ['brand' => $own['id']]]] : []),
                ], ['operator.sales.lead', 'operator.finance.document', 'operator.whatsapp', 'operator.whatsapp.conversations']) + ['head' => $tr ? 'Satış' : 'Sales'],
            ]),
            $group($tr ? 'Sistem' : 'System', [
                $item($tr ? 'Sistem' : 'System', 'operator.integrations', 'settings', [
                    $child($tr ? 'Hesaplar' : 'Accounts', 'operator.integrations.accounts', $tr ? 'Bağlantılar' : 'Connections'),
                    $child($tr ? 'Bağlantı sağlığı' : 'Connection health', 'operator.integrations.connection-health', $tr ? 'Bağlantılar' : 'Connections'),
                    $child($tr ? 'Dijital varlıklar' : 'Digital assets', 'operator.assets', $tr ? 'Bağlantılar' : 'Connections'),
                    ...($admin ? [$child($tr ? 'Site eklentisi' : 'Site plugin', 'operator.settings.site-plugin', $tr ? 'Bağlantılar' : 'Connections')] : []),
                    $child($tr ? 'Genel ayarlar' : 'General settings', 'operator.settings', $tr ? 'Ajans' : 'Agency'),
                    $child($tr ? 'Kullanıcılar' : 'Users', 'operator.settings.users', $tr ? 'Ajans' : 'Agency'),
                    ...($admin ? [$child($tr ? 'Roller' : 'Roles', 'operator.settings.roles', $tr ? 'Ajans' : 'Agency')] : []),
                    $child($tr ? 'Müşteri paneli' : 'Client panel', 'operator.settings.panel-users', $tr ? 'Ajans' : 'Agency'),
                    $child($tr ? 'Standartlar' : 'Standards', 'operator.library.website-standards', $tr ? 'Kurallar' : 'Rules'),
                    $child($tr ? 'Sektör ve hizmet kataloğu' : 'Sector & service catalog', 'operator.library.services', $tr ? 'Kurallar' : 'Rules'),
                    $child($tr ? 'Sorgu kuralları' : 'Query rules', 'operator.settings.query-rules', $tr ? 'Kurallar' : 'Rules'),
                    $child($tr ? 'Kitaplar' : 'Books', 'operator.settings.books', $tr ? 'Kurallar' : 'Rules'),
                    $child($tr ? 'AI sağlayıcıları' : 'AI providers', 'operator.settings.ai-workers', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'AI işlemleri ve promptlar' : 'AI operations & prompts', 'operator.settings.ai-operations', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'MCP anahtarları' : 'MCP keys', 'operator.settings.mcp', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'Güvenlik karnesi' : 'Security card', 'operator.settings.security', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'Sistem' : 'System', 'operator.settings.system-health', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'Kendiliğinden olanlar' : 'Automatic', 'operator.automatic', $tr ? 'Kurallar' : 'Rules'),
                    $child($tr ? 'Zamanlanmış işler' : 'Scheduled jobs', 'operator.settings.jobs', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'Değişiklik kaydı' : 'Change log', 'operator.settings.changes', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'Geliştirme havuzu' : 'Improvements', 'operator.settings.improvements', $tr ? 'Makine' : 'Machine'),
                    $child($tr ? 'Sürümler' : 'Releases', 'operator.settings.releases', $tr ? 'Makine' : 'Machine'),
                ]) + ['head' => __('operator.nav.integrations')],
            ], true),
        ];
    }

    /**
     * The agency's own brand (named like Ayarlar › Genel's agency name, else "Moximu") and its first website, for the
     * Moximu group's shortcuts; null when there is none. Cached for a minute (the menu renders on every screen).
     *
     * @return array{id: int, name: string, website: ?int}|null
     */
    public static function agencyBrand(): ?array
    {
        try {
            return Cache::remember('demo-menu.agency-brand', 60, function (): ?array {
                $name = trim((string) (AgencySetting::query()->value('agency_name') ?? '')) ?: 'Moximu';
                $brand = Brand::query()->where('name', $name)->first(['id', 'name'])
                    ?? Brand::query()->where('name', 'Moximu')->first(['id', 'name']);
                if ($brand === null) {
                    return null;
                }
                $website = DigitalAsset::query()->where('type', 'website')->where('brand_id', $brand->id)->orderBy('id')->value('id');

                return ['id' => (int) $brand->id, 'name' => (string) $brand->name, 'website' => $website !== null ? (int) $website : null];
            });
        } catch (Throwable) {
            return null;
        }
    }
}
