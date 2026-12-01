<?php

namespace App\Services\Operator;

use App\Panel\Models\PanelBrandSetting;
use App\Services\Repair\RepairAutopilot;
use App\Services\Sales\FollowUpSequence;
use App\Services\Work\ContentAutopilot;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;

/**
 * Kendiliğinden olanlar: what the system does without being asked, in the operator's words, with whether it is on,
 * where it is turned off and where its work is undone. And what it never does by itself.
 */
final class AutomaticRules
{
    /**
     * @return array{groups: list<array{title: string, rules: list<array{key: string, what: string, when: string, state: string, state_label: string, url: ?string, link: ?string}>}>, never: list<string>}
     */
    public function page(): array
    {
        $repairOn = RepairAutopilot::autoOn();
        $contentOn = ContentAutopilot::autoOn();
        $from = CarbonImmutable::parse(RepairAutopilot::AUTO_FROM, 'Europe/Istanbul');
        $waits = $from->isFuture() ? ' İlk gönderim '.$from->locale('tr')->isoFormat('D MMMM HH:mm').'.' : '';
        $feedback = SchemaState::hasColumn('panel_brand_settings', 'ad_feedback') ? PanelBrandSetting::query()->where('ad_feedback', true)->count() : 0;
        $rule = fn (string $key, string $what, string $when, ?bool $on, ?string $url = null, ?string $link = null, ?string $label = null): array => [
            'key' => $key, 'what' => $what, 'when' => $when, 'state' => $on === null ? 'always' : ($on ? 'on' : 'off'),
            'state_label' => $label ?? ($on === null ? 'Hep açık' : ($on ? 'Açık' : 'Kapalı')), 'url' => $url, 'link' => $link,
        ];

        return [
            'groups' => [
                ['title' => 'Sitelere ve profillere yazılanlar', 'rules' => [
                    $rule('repair', 'Düşük riskli site onarımları (başlık ve açıklama alanları, görsel alt metni, web düzeltmesi) kendiliğinden gider.',
                        'Kontrolden geçip '.RepairAutopilot::AUTO_AFTER_HOURS.' saat boyunca dokunulmadığında.'.$waits, $repairOn, route('operator.repair'), 'Onarım masasında aç ya da kapat'),
                    $rule('content', 'Hazır yazılar, bizim en az '.ContentAutopilot::AUTO_TRUST_POSTS.' yazımızı taşıyan sitelerde kendiliğinden yayınlanır. Hassas konular (gebelik, kanser, risk) seni bekler.',
                        'Kontrolden geçip '.RepairAutopilot::AUTO_AFTER_HOURS.' saat beklediğinde.'.$waits, $contentOn, route('operator.content'), 'İçerik ekranında aç ya da kapat'),
                    $rule('posts', 'İşletme Profili gönderileri gününde yayınlanır. Kontrolde takılan gönderi seni bekler.', 'Her gün, gönderinin günü geldiğinde.', null, route('operator.gbp-desk'), 'Gönderileri gör'),
                    $rule('feedback', 'Panelde "Randevu verildi" ya da "Geldi" olan reklam kişisi Google Ads\'e dönüşüm olarak bildirilir. Yalnız tıklama kimliği ve saat gider; teklif ve bütçe değişmez.',
                        'Ertesi gün.', $feedback > 0, null, null, $feedback > 0 ? $feedback.' markada açık' : 'Hiçbir markada açık değil'),
                ]],
                ['title' => 'Senin için hazırlananlar', 'rules' => [
                    $rule('report', 'Geçen ayın müşteri raporu taslak olarak hazırlanır. Onaylamadan müşteriye görünmez.', 'Ayın ilk '.Deliveries::REPORT_DAY.' günü, sabah 06:20.', null, route('operator.delivery'), 'Teslim ekranı'),
                    $rule('morning', 'Sabah bildirimi günün ilk üç işini ve dün gelen parayı söyler.', 'Her sabah 08:30.', null, route('operator.dashboard'), 'Bugün'),
                    $rule('drill', 'Yedek yapay zekâ sağlayıcısı denenir; çalışmıyorsa bildirim gelir.', 'Her pazartesi.', null, route('operator.settings.ai-workers'), 'AI sağlayıcıları'),
                ]],
                ['title' => 'Satışta kendiliğinden kapananlar', 'rules' => [
                    $rule('declined', 'Olumsuz dönen kişinin kartı kapanır, planlı takibi düşer.', 'Cevabı okunduğunda.', null, route('operator.sales'), 'Satış'),
                    $rule('no-contact', '"Yazmayın", "aramayın", "numaramı silin" diyen kişinin kartı kapanır ve o kişi için metin yazılmaz.', 'Mesajı geldiğinde.', null, route('operator.sales'), 'Satış'),
                    $rule('silent', 'Son mesajımıza '.FollowUpSequence::SILENT_CLOSE_DAYS.' gün cevap vermeyen kişinin kartı "Sessiz kaldı" olarak kapanır; yazarsa yeniden açılır.', 'Her gece.', null, route('operator.sales'), 'Satış'),
                ]],
            ],
            'never' => [
                'Yorum yanıtları: her yanıt senin ya da müşterinin onayıyla gider.',
                'Silme: sayfa, kayıt ya da dosya senin onayın olmadan silinmez.',
                'Müşteriye ya da adaya mesaj: metin hazırlanır, gönderen sensin.',
                'Reklam bütçesi, teklif ve hedefleme: hiçbir reklam hesabına yazılmaz.',
                'Dizin dışı bırakma (noindex): hiçbir sayfa kendiliğinden kapatılmaz.',
            ],
        ];
    }
}
