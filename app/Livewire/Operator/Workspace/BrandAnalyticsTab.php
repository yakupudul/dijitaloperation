<?php

namespace App\Livewire\Operator\Workspace;

use App\Models\Brand;
use App\Models\DigitalAsset;
use App\Services\Site\WebsiteConnections;
use App\Services\SiteAnalytics\SiteMeters;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Marka › Analiz: who reached the business from the brand's own websites, as the MoxDOP connector on each site measured
 * it (the same screen the site shows in its own MoxDOP menu), and under it the ad clicks, which only the panel shows.
 */
final class BrandAnalyticsTab extends Component
{
    #[Locked]
    public int $brandId;

    /** The website on screen; 0 = the first measured one. */
    #[Url(as: 'site', except: 0)]
    public int $site = 0;

    public function mount(int $brandId): void
    {
        $this->brandId = $brandId;
    }

    public function show(int $site): void
    {
        $this->site = $site;
    }

    public function render(SiteMeters $meters): View
    {
        $brand = Brand::query()->findOrFail($this->brandId);
        $all = DigitalAsset::query()->where('brand_id', $brand->id)->where('type', 'website')->orderBy('id')->get();
        $status = WebsiteConnections::plugins($all);
        // A site without the connector measures nothing and our own copies have no visitors; they are named only when the brand has no other.
        $sites = $all->filter(fn (DigitalAsset $site): bool => $status[$site->id]['paired'] && ! $meters->isDemo($site))->values();
        $sites = $sites->isNotEmpty() ? $sites : $all;
        $current = $sites->firstWhere('id', $this->site) ?? $this->busiest($sites, $meters);

        return view('livewire.operator.workspace.brand-analytics-tab', [
            'brand' => $brand,
            'sites' => $sites,
            'current' => $current,
            'connection' => $current !== null ? $status[$current->id] : null,
            'minimum' => (string) config('moxdop-wordpress.analytics_min_plugin_version'),
            'measured' => $current !== null && $status[$current->id]['paired'] && $meters->for($current)->is_enabled,
            'isAdmin' => (bool) auth()->user()?->hasRole(Roles::ADMIN),
        ]);
    }

    /** @param  Collection<int, DigitalAsset>  $sites */
    private function busiest(Collection $sites, SiteMeters $meters): ?DigitalAsset
    {
        return $sites->count() < 2 ? $sites->first() : $sites->sortByDesc(fn (DigitalAsset $site): int => (int) $meters->for($site)->last_visit_at?->getTimestamp())->first();
    }
}
