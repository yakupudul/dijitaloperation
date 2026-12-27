<?php

namespace App\Support\Ai;

use App\Services\Ai\AiUsageRecorder;
use App\Services\Prompts\PromptRegistry;
use App\Services\Site\SiteOperations;
use Illuminate\Support\Str;
use Throwable;

/**
 * Short Turkish names of AI operations for live lists and the prompt info window. Unknown operations fall back to the
 * prompt registry purpose (shortened), then to the key itself.
 */
final class AiOperationLabels
{
    /** @var array<string, string> */
    private const array LABELS = [
        'brand_setup.assistant' => 'Marka kurulum asistanı',
        'brand.candidates' => 'Marka adaylarını grupla',
        'brand.services' => 'Sayfalardan hizmet çıkar',
        'queries.filter_rules' => 'Sorgu filtre kuralları',
        'queries.plan_sectors' => 'AI ile planla · sektörler',
        'queries.plan_services' => 'AI ile planla · hizmetler',
        'queries.plan_filters' => 'AI ile planla · filtreler',
        'queries.scan_filters' => 'Sorgularda filtre kelimesi tara',
        'queries.assign_services' => 'Sorgulara hizmet öner',
        'queries.triage' => 'Sorgu otomatik pilotu',
        'queries.cluster' => 'Sorgu kümeleme',
        'queries.cluster_review' => 'Küme gözden geçirme',
        'content.ideas' => 'Yeni içerik fikri',
        'site.content_recipe' => 'SEO analizi (reçete)',
        'compliance.forbidden_terms' => 'Yasaklı ifade önerisi',
        'gbp.review_reply' => 'Yorum yanıt taslağı',
        'gbp.services_compare' => 'İşletme Profili hizmet karşılaştırma',
        'gbp.description' => 'İşletme Profili açıklama önerisi',
        'gbp.profile_plan' => 'İşletme Profili kategori ve hizmet hazırlığı',
        'gbp.branch_services' => 'Şubeye hizmet açıklamaları',
        'gbp.post_queue' => 'İşletme Profili otomatik gönderileri',
        'gbp.branch_page' => 'Şube sayfası yaz',
        'brand.care' => 'Marka bakım ajanı',
        'brand.chief' => 'Haftalık plan',
        'whatsapp.brain' => 'WhatsApp: işletmenin yanıt biçimi',
        'whatsapp.reply' => 'WhatsApp yanıt taslağı',
        'sales.reply' => 'Satış mesajı',
        'social.reply' => 'Sosyal medya cevabı',
        'sales.analysis' => 'Aday analizi',
        'sales.lesson' => 'Anlaşmadan ders (Satış beyni)',
        'sales.research' => 'Yeni aday araştırması',
        'gbp.post_from_page' => 'Sayfadan gönderi yaz',
        'google_ads.search_terms' => 'Google Ads arama terimleri',
        'google_ads.structure' => 'Google Ads kampanya yapısı',
        'google_ads.ad_texts' => 'Google Ads reklam metni',
        'meta.creatives' => 'Meta kreatif önerisi',
        'meta.structure' => 'Meta kampanya yapısı',
        'meta.landing' => 'Meta form / açılış sayfası',
        'meta.campaign_services' => 'Meta kampanyalarına hizmet eşleştirme',
        'meta.strategy_plan' => 'Meta strateji planı taslağı',
        'insights.alert_cause' => 'Uyarı nedeni',
        'insights.technical_tasks' => 'Teknik görevler',
        'competitors.classify' => 'Rakip sınıflandırma',
        'competitors.analyze' => 'Rakip analizi',
        'backlinks.sources' => 'Backlink kaynak önerisi',
        'backlinks.pack' => 'Bağlantı başvurusu',
        'backlinks.quality' => 'Kaynak kalite kapısı',
        'site.page_categories' => 'Sayfaları sınıflandır',
        'site.service_pages' => 'Hizmet ↔ sayfa eşleme',
        'site.image_alts' => 'Görsel alt metni öner',
        'site.cluster_pages' => 'Küme ↔ sayfa eşleme',
        'site.cluster_match' => 'Küme ↔ içerik eşleştirme',
        'site.cluster_gaps' => 'Küme eksikleri',
        'queries.ai_queries' => 'AI asistanı sorguları',
        'site.page_summary' => 'Sayfa özeti',
        'site.url_analysis' => 'URL analizi',
        'site.apply_change' => 'AI ile yap (site değişikliği)',
        'site.seo_fields_batch' => 'Başlık ve açıklama (toplu hazırlık)',
        'site.standard_from_decision' => 'Karardan standart önerisi',
        'site.weekly_content' => 'Haftalık içerik önerisi',
        'site.content_discovery' => 'İçerik fırsatı keşfi',
        'site.write_article' => 'Makale taslağı',
        'content.review' => 'Otopilot kontrolü (yazı ve gönderi)',
        'content.topic_map' => 'Konu haritası (hizmet başına)',
        'content.brief' => 'Yazı özeti (Google ilk sonuçlar)',
        'brand.epicrisis_facts' => 'Marka epikrizi: sitedeki ve profildeki bilgiler',
        'brand.epicrisis_synthesis' => 'Marka epikrizi: konumlanma, ses, itirazlar',
        'repair.review' => 'Otomatik onarım kontrolü',
        'overlap.check' => 'Aynı konuyu anlatan sayfalar kontrolü',
        'site.doorway_check' => 'Kapı sayfası kontrolü (başka firma adı, hizmet dışı şehir)',
        'site.member_text_check' => 'Üye yazısı kurallar kontrolü (yazı sitesinin yayın kapısı)',
        'brand.direction_fit' => 'Marka rotası: küme ve yazı fikri uyum kontrolü',
        'site.translation_fix' => 'Bozuk çeviri onarımı',
        'site.setup' => 'Site hazırlığı (sayfa sınıflandırma, hizmet ↔ sayfa)',
        'site.weekly_refresh' => 'Site haftalık yenileme',
        AiUsageRecorder::TRIAL_ROUTE => 'Prompt denemesi (Örnekte dene)',
    ];

    public static function for(?string $operation, ?string $agent = null): string
    {
        if ($operation === null || $operation === '') {
            return $agent !== null && $agent !== '' ? 'AI · '.$agent : 'AI işlemi';
        }
        if (isset(self::LABELS[$operation])) {
            return self::LABELS[$operation];
        }
        if (str_starts_with($operation, 'site.') && isset(SiteOperations::LABELS[Str::after($operation, 'site.')])) {
            return 'Site · '.SiteOperations::LABELS[Str::after($operation, 'site.')];
        }
        if (str_starts_with($operation, 'analyst.')) {
            return 'Kanal analisti · '.Str::after($operation, 'analyst.');
        }
        try {
            $registry = app(PromptRegistry::class);
            if ($registry->has($operation)) {
                $purpose = trim($registry->definitions()[$operation]['purpose'] ?? '');
                if ($purpose !== '') {
                    return Str::limit($purpose, 80);
                }
            }
        } catch (Throwable) {
            // Label only: fall back to the key.
        }

        return $operation;
    }
}
