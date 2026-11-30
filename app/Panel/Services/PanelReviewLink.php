<?php

namespace App\Panel\Services;

use App\Models\Brand;
use App\Models\DigitalAsset;
use App\Panel\Models\PanelPreset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** The brand's own "write a review" address on Google, read from its connected business profile. */
final class PanelReviewLink
{
    public function for(int $brandId): ?string
    {
        $place = Cache::remember('panel:review-place:'.$brandId, now()->addHours(6), fn (): string => (string) $this->placeId($brandId));

        return $place !== '' ? 'https://search.google.com/local/writereview?placeid='.rawurlencode($place) : null;
    }

    /** The text the clinic sends to a person who became a customer; nothing is sent by the panel itself. */
    public function message(int $brandId, string $firstName): ?string
    {
        $link = $this->for($brandId);
        if ($link === null) {
            return null;
        }
        $text = $this->text($brandId);
        $text = str_contains($text, '{link}') ? $text : rtrim($text)."\n{link}";

        return trim(str_replace('{link}', $link, PanelPresets::fill($text, $firstName)));
    }

    /** The brand's own wording when it wrote one, otherwise the standard text; "{ad}" and "{link}" are filled when it is sent. */
    public function text(int $brandId): string
    {
        $own = PanelPreset::withoutGlobalScopes()->where('brand_id', $brandId)->where('kind', PanelPreset::REVIEW)->orderByDesc('id')->value('body');
        if (is_string($own) && trim($own) !== '') {
            return trim($own);
        }
        $brand = (string) Brand::query()->whereKey($brandId)->value('name');

        return "Merhaba {ad}, bizi tercih ettiğiniz için teşekkür ederiz. Deneyiminizi Google'da birkaç cümleyle paylaşırsanız çok seviniriz:\n{link}".($brand !== '' ? "\n\n".$brand : '');
    }

    private function placeId(int $brandId): ?string
    {
        try {
            $profiles = DigitalAsset::query()->with('assetBindings')->where('brand_id', $brandId)->where('type', 'google_business_profile')->orderBy('id')->get();
            $resources = $profiles->flatMap(fn (DigitalAsset $asset) => $asset->assetBindings->where('status', 'active')->pluck('external_resource_id'))->filter()->unique()->values()->all();
            if ($profiles->isEmpty()) {
                return null;
            }
            $place = DB::table('gbp_location_snapshots')->whereNotNull('place_id')
                ->where(fn ($q) => $q->whereIn('digital_asset_id', $profiles->pluck('id')->all())->orWhereIn('external_resource_id', $resources ?: [0]))
                ->orderByDesc('captured_at')->orderByDesc('id')->value('place_id');

            return is_string($place) && trim($place) !== '' ? trim($place) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
