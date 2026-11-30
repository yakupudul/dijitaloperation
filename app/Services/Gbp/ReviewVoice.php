<?php

namespace App\Services\Gbp;

use App\Models\Brand;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Yorum sesi: what the brand's reviews talk about, month by month, counted by word stems (no AI). A topic is counted
 * once per review, apart for low-star reviews (three stars and below) and the rest. A topic whose low-star count rose
 * two months in a row is a warning. For the operator only: nothing here is written to a profile or shown to a customer.
 */
final class ReviewVoice
{
    public const string TZ = 'Europe/Istanbul';

    public const int MONTHS = 3;

    /** topic => stems searched in the lower-cased review text */
    public const array TOPICS = [
        'Bekleme süresi' => ['bekle', 'gecik', 'saatinde', 'randevu saat', 'sıra'],
        'İlgi ve iletişim' => ['ilgi', 'güler yüz', 'güleryüz', 'kaba', 'nazik', 'samimi', 'umursa', 'sekreter', 'personel', 'asistan'],
        'Açıklama ve bilgilendirme' => ['açıkla', 'anlat', 'bilgi ver', 'bilgilendir', 'sorularım', 'dinle'],
        'Ücret' => ['fiyat', 'ücret', 'pahalı', 'para', 'uygun fiyat'],
        'Sonuç' => ['sonuç', 'memnun', 'iyileş', 'ağrı', 'acı', 'başarılı', 'pişman'],
        'Temizlik ve ortam' => ['temiz', 'hijyen', 'steril', 'ortam', 'ferah'],
        'Ulaşma ve randevu' => ['ulaş', 'telefon', 'aradım', 'açmıyor', 'dönüş yap', 'randevu al'],
    ];

    private const array LOW = ['ONE', 'TWO', 'THREE', '1', '2', '3'];

    /**
     * @return array{months: list<string>, topics: list<array{topic: string, low: list<int>, rest: list<int>, rising: bool}>, reviews: int, warnings: list<string>}|null
     */
    public function of(Brand $brand, ?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $from = $now->startOfMonth()->subMonthsNoOverflow(self::MONTHS);
        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $months[] = $from->addMonthsNoOverflow($i)->format('Y-m');
        }
        $rows = DB::table('gbp_reviews')->whereIn('external_resource_id', DB::table('core_asset_bindings as b')->join('digital_assets as a', 'a.id', '=', 'b.digital_asset_id')
            ->where('a.brand_id', $brand->id)->where('b.status', 'active')->select('b.external_resource_id'))
            ->whereNotNull('comment')->where('comment', '!=', '')->whereBetween('create_time', [$from->utc(), $now->startOfMonth()->utc()])->get(['comment', 'star_rating', 'create_time']);
        if ($rows->isEmpty()) {
            return null;
        }
        $empty = array_fill_keys($months, 0);
        $count = [];
        foreach ($rows as $row) {
            $month = CarbonImmutable::parse($row->create_time)->setTimezone(self::TZ)->format('Y-m');
            if (! isset($empty[$month])) {
                continue;
            }
            // Google's own translation is appended after the original; only the original is read.
            $text = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], (string) preg_replace('/\(Translated by Google\).*$/su', '', (string) $row->comment)));
            $side = in_array(strtoupper((string) $row->star_rating), self::LOW, true) ? 'low' : 'rest';
            foreach (self::TOPICS as $topic => $stems) {
                foreach ($stems as $stem) {
                    if (str_contains($text, $stem)) {
                        $count[$topic] ??= ['low' => $empty, 'rest' => $empty];
                        $count[$topic][$side][$month]++;
                        break;
                    }
                }
            }
        }
        $topics = [];
        $warnings = [];
        foreach ($count as $topic => $sides) {
            $low = array_values($sides['low']);
            $rising = $low[2] > $low[1] && $low[1] > $low[0];
            $topics[] = ['topic' => $topic, 'low' => $low, 'rest' => array_values($sides['rest']), 'rising' => $rising];
            if ($rising) {
                $warnings[] = $topic.' konusunda düşük yıldızlı yorum iki aydır artıyor ('.implode(' → ', $low).').';
            }
        }
        usort($topics, fn (array $a, array $b): int => [array_sum($b['low']), array_sum($b['rest'])] <=> [array_sum($a['low']), array_sum($a['rest'])]);

        return ['months' => $months, 'topics' => $topics, 'reviews' => $rows->count(), 'warnings' => $warnings];
    }
}
