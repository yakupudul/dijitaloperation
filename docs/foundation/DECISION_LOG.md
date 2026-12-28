# DECISION_LOG

> Architecture Decision Records  
> Durum: Accepted | Proposed | Superseded  
> Ana ürün kaynağı: `docs/MASTER_SPEC.md`

---

## ADR-001 — Ürün tanımı: teşhis ve aksiyon platformu

- **Durum:** Superseded by **ADR-015**
- **Tarih:** 2026-08-06
- **Karar (eski):** Genel “dijital operasyon platformu”; SaaS/ajans ayrımı belirsizdi.
- **İlgili:** `PRODUCT_VISION.md`

## ADR-002 — Temel değer akışı

- **Durum:** Superseded by **ADR-016**
- **Tarih:** 2026-08-06
- **Karar (eski):** `Veri → Kanıt → Teşhis → İçgörü → Öneri → Görev → Sonuç`

## ADR-003 — Temel sahiplik hiyerarşisi

- **Durum:** Superseded by **ADR-017**
- **Tarih:** 2026-08-06
- **Karar (eski):** `Workspace → Customer → Brand → Digital Asset`; GA4/GSC asset gibi listeleniyordu.

## ADR-004 — Plugin tabanlı modular monolith

- **Durum:** Accepted
- **Tarih:** 2026-08-06
- **Karar:** Plugin tabanlı modular monolith.
- **İlgili:** `MODULE_ARCHITECTURE.md`

## ADR-005 — Başlangıç deployment modeli

- **Durum:** Superseded by **ADR-021** / netleştirme **ADR-022**
- **Tarih:** 2026-08-06
- **Karar (eski):** Tek app/deploy, *tercihen* tek DB; teknoloji seçilmemişti.
- **Yeni:** Tek repo, tek app, tek deploy, **tek DB** (MySQL 8); yerel modüller.

## ADR-006 — Çekirdek sorumlulukları

- **Durum:** Superseded by **ADR-020**
- **Tarih:** 2026-08-06
- **Karar (eski):** Workspaces içeriyordu; Connections/Evidence/Findings yoktu.

## ADR-007 — Çekirdeğin bilmemesi gerekenler

- **Durum:** Accepted (hala geçerli; ADR-018 ile güçlendirildi)
- **Tarih:** 2026-08-06
- **Karar:** Çekirdek SEO/Meta/GA4 iş kuralı bilmez; crawl yapmaz; platforma özgü AI prompt koymaz; harici platforma bağımlı olmaz.

## ADR-008 — Modül yaşam döngüsü ve paket kuralları

- **Durum:** Accepted
- **Tarih:** 2026-08-06
- **Güncelleme:** Paketleme ADR-022 ile yerel Composer/Filament plugin olarak netleşti; marketplace yok.

## ADR-009 — Modüller arası iletişim ve izolasyon

- **Durum:** Accepted
- **Tarih:** 2026-08-06

## ADR-010 — İlk modül sınıfları

- **Durum:** Accepted
- **Tarih:** 2026-08-06
- **Not:** Presentation sınıfı MVP’de Client Portal içermez.

## ADR-011 — İlk gerçek modül: Website Diagnosis

- **Durum:** Superseded by **ADR-024**
- **Tarih:** 2026-08-06
- **Karar (eski):** Yalnızca Website Diagnosis “ilk gerçek modül”dü.
- **Yeni:** İlk set Website + Website Diagnosis + connectors + AI Insights.

## ADR-012 — Website Diagnosis connector zorunluluğu yok

- **Durum:** Accepted
- **Tarih:** 2026-08-06
- **Karar:** GA4 / Search Console / DataForSEO zorunlu değildir; Connection olarak eklenince kapsam artar.

## ADR-013 — Ağır işler background job’dır

- **Durum:** Accepted
- **Tarih:** 2026-08-06
- **Güncelleme (ADR-021):** Başlangıçta Laravel database queue + scheduler.

## ADR-014 — Disable/uninstall veri politikası

- **Durum:** Accepted
- **Tarih:** 2026-08-06

---

## ADR-015 — Moximu iç operasyon sistemi

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** DOP, Moximu ajansının iç operasyon sistemidir. SaaS değildir. Müşteri girişi yoktur.
- **Sonuçlar:** Ürün kararları ajans Admin/Team Member bağlamında değerlendirilir.
- **İlgili:** `MASTER_SPEC.md`, `PRODUCT_VISION.md`

## ADR-016 — Operasyonel akış nesneleri

- **Durum:** Superseded by **ADR-036** (Result kaldırıldı); Finding yaşamı **ADR-034**
- **Tarih:** 2026-08-07
- **Karar (eski):** Akışta ayrı `Result` entity vardı.
- **İlgili:** `MASTER_SPEC.md`, ADR-034, ADR-036

## ADR-017 — Asset / Connection ayrımı; Workspace yok (MVP)

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Hiyerarşi `Customer → Brand → Digital Asset → Connection`. Workspace/multi-tenant MVP dışı. GA4/GSC/DataForSEO Website connection’larıdır, asset değildir.
- **İlgili:** `DOMAIN_MODEL.md`, `OUT_OF_SCOPE.md`

## ADR-018 — Harici sistemlerde write yasağı

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** DOP harici sistemlerde değişiklik yapmaz; write action sunmaz. En düşük salt okunur yetkiler tercih edilir. İç veride CRUD serbesttir.
- **İlgili:** `MASTER_SPEC.md`, `STABILITY_RULES.md`, `OUT_OF_SCOPE.md`

## ADR-019 — MVP kullanıcı modeli

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Roller: Admin, Team Member. Self-service, tenant onboarding, abonelik, faturalama, paket, kota, Client Portal, marketplace yok. İleride SaaS ihtimali bugünden kodlanmaz.
- **İlgili:** `MASTER_SPEC.md`, `OUT_OF_SCOPE.md`

## ADR-020 — Güncel çekirdek sorumluluk listesi

- **Durum:** Superseded by **ADR-037** (MVP Core sade liste)
- **Tarih:** 2026-08-07
- **Karar (eski):** Attachments/Tags/feature flags/health/audit vb. çekirdekte zorunlu görünüyordu.
- **İlgili:** ADR-037

## ADR-021 — Teknoloji yığını

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Güncelleme:** 2026-08-07 (ADR-026, 030, 032 ile netleşti)
- **Karar:** Laravel 13, PHP 8.3+, Filament 5, Livewire, MySQL 8, database queue, Laravel scheduler/events/HTTP client/encryption, PHPUnit (see **ADR-038**; Pest satırı superseded), `spatie/laravel-permission`, `laravel/ai`, `internachi/modular`. Redis/Horizon ihtiyaç halinde.
- **İlgili:** `MASTER_SPEC.md`, `MODULE_ARCHITECTURE.md`

## ADR-022 — Yerel modül paketleme; marketplace yok

- **Durum:** Accepted (detay **ADR-032**)
- **Tarih:** 2026-08-07
- **Karar:** Modüller aynı repository içinde yerel Composer package olarak yaşar. ZIP upload ve marketplace yoktur.
- **İlgili:** `MODULE_ARCHITECTURE.md`, ADR-032

## ADR-023 — AI sınırı

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** AI önce Evidence/Finding üreten kurallı boru hattından sonra çalışır. Uydurma ve kanıtsız kesin hüküm yasak. MCP/multi-agent MVP dışı.
- **İlgili:** `MASTER_SPEC.md`

## ADR-024 — İlk modül seti

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Website, Website Diagnosis, WordPress Connector, Search Console Connector, GA4 Connector, PageSpeed/Lighthouse Connector, DataForSEO Connector, AI Insights. Sonraki asset’ler: GBP, Google Ads, Meta Ads, Instagram, …
- **İlgili:** `MODULE_ARCHITECTURE.md`, `IMPLEMENTATION_ROADMAP.md`

## ADR-025 — Recommendation → Task manuel

- **Durum:** Accepted (alan/snapshot detayı **ADR-029**)
- **Tarih:** 2026-08-07
- **Karar:** Kullanıcı Recommendation kaydını manuel olarak Task’a dönüştürür. Harici sistemde otomatik aksiyon yoktur.
- **İlgili:** `MASTER_SPEC.md`, ADR-029

## ADR-026 — Tek Filament panel ve auth

- **Durum:** Accepted (panel **path** superseded by **ADR-044**; auth/RBAC unchanged)
- **Tarih:** 2026-08-07
- **Karar:** Tek panel id `app`, path `/app`. Laravel `web` session guard. Public registration yok; kullanıcıları Admin oluşturur. Password reset ve profile var. Roller Admin / Team Member. RBAC: `spatie/laravel-permission`. Multi-tenancy veya müşteri guard yok.
- **İlgili:** `MASTER_SPEC.md` §6, `CORE_RESPONSIBILITIES.md`; path → ADR-044

## ADR-027 — Connection ve credential şeması

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** `core_connections` secret’sız kimlik/ayar/sağlık tutar. Secret’lar `core_connection_credentials.encrypted_payload` içinde Laravel encryption/encrypted cast (TEXT) ile saklanır. Ham credential Filament/Livewire model state’ine expose edilmez.
- **İlgili:** `MASTER_SPEC.md` §7.1, `DATA_OWNERSHIP.md`

## ADR-028 — Evidence / Finding / Recommendation minimum alanları

- **Durum:** Superseded by **ADR-034** (Finding kalıcı lifecycle + alanlar)
- **Tarih:** 2026-08-07
- **Karar (eski):** Finding alanlarında `run` birincil bağ gibi duruyordu.
- **İlgili:** ADR-034

## ADR-029 — Recommendation → Task snapshot sözleşmesi

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Otomatik Task yok. Manuel dönüşümde taşınan context: customer, brand, digital_asset, recommendation_id, title, action/description, priority, rationale/context. Assignee ve due date uydurulmaz. Task snapshot’tır; Recommendation sonradan değişse Task otomatik güncellenmez.
- **İlgili:** `MASTER_SPEC.md` §7.3, ADR-025

## ADR-030 — AI SDK ve anahtar yönetimi

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** `laravel/ai` kullanılır. Tek sağlayıcıya kilit yok; provider/model env/config ile değişir. İlk test OpenAI olabilir. MVP’de AI API key panelden yönetilmez (environment). MCP, vector DB, multi-agent yok.
- **İlgili:** `MASTER_SPEC.md` §11, ADR-023

## ADR-031 — Website Diagnosis katalog kapısı

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Connector’suz rule catalog Core için blocker değildir. Website Diagnosis fazından önce `docs/website/DIAGNOSIS_CATALOG.md` oluşturulur; her teşhis tanımlı contract ile, açık kaynak/standart türevli yazılır (tahminle değil).
- **İlgili:** `IMPLEMENTATION_ROADMAP.md` Faz 3.5 / 4

## ADR-032 — Modül dizini `app-modules/` + internachi/modular

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Modüller `app-modules/` altındadır. Laravel modüler yapı için `internachi/modular` kullanılır. Her modül Composer package gibi provider, models, migrations, services, Filament resources/pages/widgets, config, jobs, events, tests taşır.
- **İlgili:** `MODULE_ARCHITECTURE.md`, `MODULE_MANIFEST_SPEC.md`, ADR-022

## ADR-033 — Framework’ü tekrar yazmama prensibi

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Framework’ün veya güvenilir paketlerin çözdüğü altyapıyı DOP için yeniden yazma. DOP özel kodu ürün değerine (asset, connection, diagnosis, evidence, finding, recommendation, task, AI) ayrılır.
- **İlgili:** `MASTER_SPEC.md` §14, `MODULE_ARCHITECTURE.md`

## ADR-034 — Finding kalıcı lifecycle

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** Finding, Digital Asset üzerindeki devam eden problem/fırsattır; tek Run’ın geçici sonucu değildir. Alanlar: digital_asset_id, source_module, fingerprint, category, severity, title, summary, confidence, status, first_seen_at, last_seen_at, last_run_id. Evidence Run’a bağlıdır. Aynı fingerprint → upsert; görülmezse resolved olabilir. Recommendation Finding’e bağlanabilir.
- **İlgili:** `MASTER_SPEC.md` §7.2, `DOMAIN_MODEL.md`

## ADR-035 — MVP minimal Module Registry

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** MVP registry yalnızca module id + enabled/disabled (+ bilgisel installed_version). Custom compatibility engine, custom migrator/registry, kapsamlı lifecycle FSM, purge, marketplace/ZIP **future/non-MVP**. Disabled → DOP UI/jobs/analysis kapalı; Composer paketi ve veri kalabilir.
- **İlgili:** `MODULE_LIFECYCLE.md`, `MODULE_CONTRACT.md`

## ADR-036 — Ayrı Result entity yok

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** MVP’de `Result` domain entity zorunlu değildir. Akış Task ile biter. Sonuç sonraki Run’lar ve Finding lifecycle ile izlenir.
- **İlgili:** `MASTER_SPEC.md` §3 / §7.4, supersedes ADR-016 Result kısmı

## ADR-037 — MVP Core sade liste

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** MVP Core zorunlu: auth/users/roles, customers/contacts, brands, digital assets, connections/credentials, minimal module registry, runs/evidence/findings/recommendations/tasks, basic settings/logs, events/queue/scheduler. Attachments, tags, feature flags, gelişmiş notification/audit/health framework’leri zorunlu değil.
- **İlgili:** `CORE_RESPONSIBILITIES.md`, supersedes ADR-020 zorunluluk kapsamı

## ADR-038 — PHPUnit implementation testing standard

- **Durum:** Accepted
- **Tarih:** 2026-08-07
- **Karar:** DOP application test standardı **PHPUnit**’dir. Bu karar ADR-021’in yalnızca Pest kısmını supersede eder. Laravel / Filament / diğer yığın kararları değişmez. Pest eklenmez; framework-native mevcut PHPUnit yapısı korunur.
- **İlgili:** `MASTER_SPEC.md` §12, `composer.json`, `tests/`, supersedes ADR-021 Pest satırı

## ADR-039 — Central Agency Integration, External Resource and Asset Binding Architecture

- **Durum:** Accepted
- **Tarih:** 2026-08-08
- **Bağlam:** MoxDOP SaaS değildir; tek ajans (Moximu) kendi müşteri portföyünü yönetir. Client portal, tenant-specific OAuth ve müşteri başına tekrarlanan Google/Meta authorize akışları ürün modeline aykırıdır. Mevcut `CoreConnection` hem asset-scoped site credential’ları (WordPress) hem provider-level kimlikleri aynı tabloda tutuyordu; bu ayrım netleştirilmelidir.
- **Karar:**
  1. **Authenticate once at agency level, bind many resources to Digital Assets.**
  2. **Integration (`core_integrations`)** — Moximu’nun bir external provider’a (Google, Meta, DataForSEO, OpenAI, …) yaptığı merkezi bağlantı. Credential ownership Integration’dadır; Customer/Brand/Asset başına tekrarlanmaz. Provider başına en fazla bir Integration (unique `provider`).
  3. **Integration credentials (`core_integration_credentials`)** — Secret’lar Laravel encryption / encrypted cast ile saklanır (ADR-027 deseni). Secret resource veya binding metadata’ya kopyalanmaz; UI’da write-only; log/API/screenshot’a plaintext sızmaz. Credential semantics refined by **ADR-040** (provider/application vs authorization token rows).
  4. **External Resource (`core_external_resources`)** — Integration üzerinden discover edilen provider-side gerçek kaynak (GSC property, GA4 property, Ads customer, GBP location, Meta ad account, Page, IG account, …). Kullanıcı normal akışta external ID elle yazmaz. `(integration_id, resource_type, external_id)` unique.
  5. **Binding (`core_asset_bindings`)** — Digital Asset ↔ External Resource eşlemesi. Credential taşımaz; yalnızca hangi DOP asset’inin hangi provider resource’una karşılık geldiğini söyler. `(digital_asset_id, external_resource_id)` ve `(digital_asset_id, capability)` unique.
  6. **Collector** — Credential değildir. Integration + Binding/Resource + collection config ile read-only veri çeken application service/job’dır. Kullanıcı UI’dan “collector bağlama”; Integration kurar ve resource seçerek Binding oluşturur. Bu ADR collector/scheduling implementasyonu zorunlu kılmaz.
  7. **Agency-scoped vs asset-scoped auth:**
     - Agency/provider: Google, Meta, DataForSEO, OpenAI → Integration.
     - Asset-scoped: WordPress application password, site-specific CMS credentials → mevcut `CoreConnection` (+ `core_connection_credentials`) kalır.
  8. **External integrations remain READ-ONLY** (ADR-018). Campaign/site/account mutation yok. Tek istisna ADR-064: Admin onaylı Google Ads paylaşılan negatif listesi ve WordPress taslağı.
  9. **Digital Asset hierarchy değişmez** (Customer → Brand → Digital Asset; ADR-017).
  10. **Resource discovery** provider Integration üzerinden, test edilebilir `DiscoversProviderResources` contract’ı ile yapılır. Bu foundation ADR’si live OAuth/discovery’yi zorunlu kılmaz.
  11. **Disabled Integration:** Yeni discovery/collection durur; mevcut External Resource ve Binding kayıtları otomatik silinmez; secret purge edilmez (ADR-014 ile uyumlu).
  12. **Disconnect / delete Integration:** Binding’ler ve External Resource catalog cascade ile gider; Digital Asset silinmez. Asset-scoped `CoreConnection` kayıtları etkilenmez.
  13. **Compatibility (non-destructive):** Mevcut provider-type `CoreConnection` satırları bu milestone’da destructive migrate edilmez. WordPress/site credentials Connection’da kalır. Provider-level Connection satırları transitional kabul edilir; güvenli migration sonraki Google/Meta Integration milestone’larında Binding + Integration’a taşınabilir. Compatibility helper hangi type’ların asset-scoped / provider-level olduğunu sınıflandırır.
  14. **Security / audit:** Integration credential yönetimi Admin-only. Unauthorized kullanıcılar policy/canAccess ile engellenir. Exception mesajları secret içermez.
  15. **Extensibility:** Küçük canonical provider/capability registry yeterlidir; marketplace/plugin engine yok.
- **İlgili:** ADR-015, ADR-017, ADR-018, ADR-027, ADR-037, ADR-040; `docs/product/CONNECTION.md`; `MASTER_SPEC.md` §7.1; Settings → Integrations UI

## ADR-040 — Integration provider vs authorization credentials (Admin-managed)

- **Durum:** Accepted
- **Tarih:** 2026-08-08
- **Bağlam:** MoxDOP internal single-agency sistemdir. Normal provider/application credentials (OAuth Client ID/Secret, Ads developer token, API keys) Admin Panel’den yönetilmelidir; yalnızca `.env` düzenlemek operasyonel varsayılan olamaz. Mevcut tek `core_integration_credentials` satırı OAuth access/refresh token tutuyordu; Disconnect satırı sildiği için Client Secret/developer token aynı payload’a eklenemezdi.
- **Karar:**
  1. **Two credential categories on Integration:**
     - **Provider / application** (`credential_type = provider`) — Admin-configured Client ID/Secret, developer tokens, API keys. Persist across Disconnect / re-authorize.
     - **Authorization** (`credential_type = authorization`) — OAuth-generated access/refresh tokens + expiry. Never manually editable; never shown in Filament.
  2. **Uniqueness:** `(integration_id, credential_type)`. Existing rows migrate/default to `authorization` (backwards compatible).
  3. **Google resolution precedence** via `GoogleCredentialResolver`: (1) DB provider credential, (2) env/config fallback, (3) missing. Env secrets are not auto-copied into DB. UI may show “Configured by environment” without revealing values.
  4. **Disconnect Google account** clears/revokes authorization tokens only; preserves provider credentials, Integration, and historical resources/bindings (ADR-039 unavailable semantics).
  5. **Remove provider configuration** is a separate Admin-only destructive action with confirmation.
  6. **Redirect URI** is not a secret; show/copy from Integration page; keep optional env override.
  7. **`GOOGLE_ADS_API_VERSION`** remains deployment/system config (not an Admin secret field).
  8. **Generic enough for Meta / DataForSEO / OpenAI provider secrets later**; this ADR does not implement those forms.
  9. **`APP_KEY` and infrastructure secrets stay environment-managed.**
- **İlgili:** ADR-027, ADR-039; `docs/product/GOOGLE_INTEGRATION_SETUP.md`; Settings → Integrations → Google

## ADR-041 — OpenAI agency Integration credentials (supersedes ADR-030 key management only)

- **Durum:** Accepted
- **Tarih:** 2026-08-09
- **Bağlam:** ADR-030 AI API key’i environment-only yönetmeyi söylemişti. ADR-039 OpenAI’yi agency Integration provider olarak tanımladı; ADR-040 Admin-managed provider credentials + DB → env fallback’i kurdu. Bu çelişki production AI kullanımından önce çözülmelidir.
- **Karar:**
  1. **ADR-030’un yalnızca OpenAI/API-key yönetim cümlesi supersede edilir.** ADR-030’un geri kalanı korunur: `laravel/ai` kullanılır; provider abstraction; MCP yok; vector DB yok; multi-agent orchestration yok.
  2. **OpenAI API key resolution (canonical):** (1) encrypted Integration provider credential (`core_integration_credentials`, `credential_type = provider`), (2) optional env/config fallback (`OPENAI_API_KEY` / `moxdop.openai.api_key`), (3) missing.
  3. Settings → Integrations → OpenAI is the Admin UX (Configure / Test connection / Remove). No per-Brand or per-Website keys. No generic Credentials JSON for OpenAI secrets.
  4. Secret rules: encrypted at rest; write-only; blank edit preserves; explicit clear/remove only; never HTML/Livewire plaintext/logs/exceptions/Run metadata/Evidence/prompt/fingerprint.
  5. **`APP_KEY` and infrastructure config remain environment-managed.**
  6. Test connection uses a non-generative authentication check (OpenAI models list). Generation requests set OpenAI `store = false` where supported.
  7. Website AI recommendation intelligence is advisory: grounded structured interpretation → draft → human acceptance → Recommendation → manual Task. No AI Finding creation, no automatic Task, no tools/MCP/web search.
- **İlgili:** ADR-023, ADR-030 (partial supersede), ADR-039, ADR-040; `MASTER_SPEC.md` §11; `docs/product/website/AI_INSIGHTS.md`; Settings → Integrations → OpenAI

---

## ADR-042 — Google Analytics as first-class Digital Asset (Evidence-provider role retained)

- **Durum:** Accepted
- **Tarih:** 2026-08-13
- **Bağlam:** Earlier product docs (ADR-017 lineage / MASTER_SPEC §4 / `DIGITAL_ASSET.md` / `website/GA4.md`) treated GA4 primarily as a **Website Connection** — useful for Evidence, but not as a managed Digital Asset with its own workspace. Operators need a Measurement Intelligence workspace (Property identity, Data Streams, business-action mapping, acquisition hygiene, journeys, Findings → Outcomes) while GA4 continues to supply measurement Evidence to Website and Ads analysis.
- **Karar:**
  1. **Ontology split (keep separate):** Digital Asset = *what managed system/property*; Relationship = *role relative to another Asset*; Connection = *how MoxDOP technically accesses the provider*; Capability = *what analysis MoxDOP performs on Evidence*.
  2. **Google Analytics (GA4) is a first-class Digital Asset type** in the product/Demo registry. Canonical type key remains **`ga4`** (UI label: Google Analytics; secondary: GA4). Do **not** introduce parallel keys (`google_analytics`, `analytics`) for the same concept.
  3. **Evidence-provider role is complementary, not exclusive.** GA4 may *measure* Website (and future App streams) and *provide measurement / post-click Evidence* to Google Ads / Meta Ads without becoming a child of those Assets. Sibling Brand Digital Assets remain the ownership model.
  4. **Technical Connection ≠ relationship.** Google OAuth / Analytics API connectivity is separate from “measures Website” / “provides Evidence to Ads.”
  5. **Capability truth / migration honesty:** Demo Mode and product IA treat GA4 as first-class. **Existing real Website-scoped GA4 collection/provider architecture is not rewritten by this decision.** Do not duplicate provider collection or create competing GA4 data stores. Full Binding migration of live collectors is a later concern when explicitly tasked.
  6. **Read-only externally.** No GA4 write (Key Events, streams, attribution, cross-domain, Ads linking, Consent Mode, GTM). Internal MoxDOP business-action mapping is allowed and does not edit the GA4 property.
  7. **Visual identity:** Provider marks for Digital Assets are centralized (`DigitalAssetVisualCatalog` + local SVG assets). Website prefers Brand/site identity; provider-owned systems use recognizable local marks — no remote logo CDN for core UI.
- **İlgili:** ADR-017, ADR-018, ADR-039; `MASTER_SPEC.md` §4; `docs/product/DIGITAL_ASSET.md`; `docs/product/website/GA4.md`; Demo GA4 Measurement Intelligence workspace

---

## ADR-043 — Google Search Console as first-class Digital Asset (Evidence-provider role retained)

- **Durum:** Accepted
- **Tarih:** 2026-08-13
- **Bağlam:** Earlier product docs treated Search Console primarily as a **Website Connection**. Operators need an Organic Demand & Search Intelligence workspace (property identity, search performance, topic clusters, search ownership, discoverability funnel, indexing reconciliation, Findings → Outcomes) while GSC continues to supply organic Evidence to Website, Google Ads, GBP, and GA4 analysis.
- **Karar:**
  1. Preserve ADR-042 ontology split: Asset / Relationship / Connection / Capability.
  2. **Google Search Console is a first-class Digital Asset type** in the product/Demo registry. Canonical type key remains **`gsc`** (UI: Google Search Console). Do not introduce parallel keys for the same concept.
  3. Relationship example: GSC *observes organic search performance for* Website. Evidence may be consumed by Website Content Intelligence, paid/organic review, GBP local opportunity analysis, and Brand demand intelligence — without making GSC a child of Website.
  4. Technical Connection (Google Integration / OAuth → Search Console property) remains separate from the observes relationship.
  5. **Capability truth:** Demo/product IA treats GSC as first-class. **Existing real Website-scoped Search Console collectors are not rewritten by this decision.** No duplicate GSC data stores. No Search Console writes, Indexing API generic submission, SERP scraping, or live rank-tracking expansion in this decision.
  6. Product truth: no fake SEO scores; missing ≠ zero; observed queries ≠ all keywords; average position ≠ GBP local rank; no query→conversion false attribution from aggregates.
  7. Visual identity reuses `DigitalAssetVisualCatalog` (local `gsc` mark).
- **İlgili:** ADR-017, ADR-018, ADR-039, ADR-042; `MASTER_SPEC.md` §4; `docs/product/DIGITAL_ASSET.md`; `docs/product/website/SEARCH_CONSOLE.md`; Demo Search Console Organic Demand workspace

---

## ADR-044 — Canonical operator routes and Filament admin path (supersedes ADR-026 path only)

- **Durum:** Accepted
- **Tarih:** 2026-08-19
- **Bağlam:** ADR-026 placed the single Filament panel at `/app` and treated that panel as the application UI. The release integration trunk (`cursor/production-readiness-audit-ea01`) already ships a different, live architecture: TailAdmin Livewire operator product on root routes, Filament as technical/admin tooling at `/admin`, and retired `/app` + `/system` prefixes. Canonical docs lagged the code. This ADR records the live architecture; it is not a UI redesign.
- **Karar:**
  1. **Operator product** lives on root application routes of the product host (`app.moximu.com` in production): `/`, `/login`, `/customers`, `/brands`, `/assets`, `/integrations`, `/activity`, `/findings`, `/recommendations`, `/tasks`, `/settings`, `/profile`, and the other TailAdmin Livewire surfaces. One normal application. Do not duplicate Customers/Brands/Assets under Filament as a second operator product. Do not advertise Filament as “Back-office” in the product UI.
  2. **Technical/admin Filament** remains a single panel, id `app`, path **`/admin` only**. Auth/RBAC from ADR-026 is unchanged: Laravel `web` session guard; no public registration; Admin creates users; password reset and profile; roles Admin / Team Member; `spatie/laravel-permission`; no multi-tenancy or customer guard.
  3. **Legacy prefixes** `/app/*` and `/system/*` are retired. Existing release behavior is **HTTP 410** (not a product redirect). There is no parallel `/app` or `/system` operator product.
  4. Named operator routes, OAuth callbacks (`{APP_URL}/integrations/google/callback`, `{APP_URL}/integrations/meta/callback`), and operator login (`/login`) stay on the product origin. Filament login is `/admin/login` and is not the operator sign-in.
  5. Staging/production require HTTPS (`APP_URL` https + `APP_FORCE_HTTPS` + `SESSION_SECURE_COOKIE`). PostgreSQL is the production/staging database; SQLite remains local/dev/PHPUnit only. Queue on staging/production is Redis + Laravel Horizon; local/PHPUnit may use `database`/`sync`. `php artisan moxdop:production-check` is the local/CI production-readiness gate.
- **İlgili:** ADR-026 (path only); `MASTER_SPEC.md` §6 / §12; `AGENTS.md`; `routes/web.php`; `AppPanelProvider`

---

## ADR-045 — WordPress inside truth + Public Discovery outside truth

- **Durum:** Accepted
- **Tarih:** 2026-08-29
- **Bağlam:** Public `/wp-json/wp/v2` envanteri, CMS’in yetkili iç durumunu temsil etmiyor; yalnız connector ise gerçek HTTP, redirect ve yayınlanan final HTML’i kanıtlayamıyor. Entegrasyon ekranındaki collection state ile Website varlığındaki diagnosis çıktısı da karışmamalı.
- **Karar:**
  1. WordPress V1, Website asset-scoped `CoreConnection` + encrypted credential ile gerçek, kurulabilir, read-only plugin connector olarak çalışır.
  2. Connector CMS iç gerçeğini toplar. Public Discovery, WordPress sitelerde kaldırılmaz; dış HTTP/HTML doğrulama katmanı olarak aynı Website collection planında kalır. WordPress olmayan siteler public family’lerle çalışır.
  3. Connector pairing tek kullanımlık hash-stored code ve iki yönlü HMAC-SHA256 imza kullanır. Write REST route, user/password/comment ve media binary collection yoktur.
  4. Integration surface yalnız bağlantı, collection progress/history, dataset ve raw/normalized record truth gösterir. Finding/Recommendation/Task burada üretilmez veya sunulmaz.
  5. Website Digital Asset analysis tamamlanmış WordPress/Public DatasetRun’larını birleştirir; connector ayarı ile published HTML farkları deterministik Finding olabilir. GA4/GSC davranış/platform Evidence’i mevcut akışlardan eklenir. Recommendation grounded, Task dönüşümü manueldir.
  6. Connector code/test completion live WordPress UAT veya production deploy anlamına gelmez.
- **İlgili:** ADR-012, ADR-017, ADR-018, ADR-027, ADR-034, ADR-039; `docs/product/website/WORDPRESS.md`; `PRODUCT_CAPABILITY_LEDGER.md`

---


## ADR-046 — MoxDOP Intelligence Core: provider-neutral identity and provenance layer

- **Durum:** Accepted
- **Tarih:** 2026-08-31
- **Bağlam:** Website, WordPress, GSC, GA4, Ads, GBP ve DataForSEO verilerinin ekranlarda farklı kurallarla doğrudan birleştirilmesi; ikinci bir veri ambarı, belirsiz kimlik eşleştirmesi ve yeni sağlayıcıda yeniden yazım riski oluşturur.
- **Karar:**
  1. Intelligence Core, sağlayıcı fact tablolarının üzerinde çalışan ortak **kimlik + provenance + metrik sözleşmesi + capability** katmanıdır. Provider fact tabloları canonical truth olarak kalır; generic EAV/metrik ambarına kopyalanmaz.
  2. Ortak kimlikler Page/URL, Search Term, Entity ve Business Action’dır. Zaman/market/language/device/surface/model/sampling bağlamı ile provider/dataset/record/asset/resource/run/contract provenance korunur.
  3. URL normalizasyonu scheme, `www`, path case ve trailing slash farklılıklarını otomatik birleştirmez. Eşdeğerlik redirect, canonical, CMS permalink, rule veya operator kanıtı gerektirir.
  4. Search term canonical kimliği diacritics korur; folded metin yalnız clustering içindir. GSC query, Ads search term/keyword, DataForSEO/GBP keyword ve gelecekteki AI query kaynak anlamları ayrı tutulur.
  5. Missing ≠ zero; estimated ≠ measured; platform signal ≠ verified business outcome. Registry dışı metric/formula veya magic score oluşturulmaz.
  6. Page/Search Term/Entity/Outcome profilleri rebuildable Projection katmanlarıdır; bu ADR onları uygulanmış saymaz. Yeni kaynaklar capability adapter ekler.
  7. Mevcut Formula Registry, Evidence Definitions, Canonical Evidence ve Finding Rules tek deterministik teşhis zinciridir. Paralel Evidence/Finding sistemi kurulmaz; AI Finding/Task yaratmaz ve harici write yasağı sürer.
- **İlgili:** ADR-007, ADR-018, ADR-023, ADR-034, ADR-036, ADR-039, ADR-045; `resources/intelligence/MOXDOP_INTELLIGENCE_CORE_V1.json`

---

## ADR-047 — Website Intelligence Projection as a rebuildable source-keyed read model

- **Durum:** Accepted
- **Tarih:** 2026-08-31
- **Bağlam:** Website public/HTML, authenticated WordPress, GSC ve GA4 verilerini her Website sekmesinde doğrudan join etmek; farklı URL/term anlamlarını karıştırır, provider eklenince ekranları yeniden yazdırır ve ikinci bir canonical data warehouse yaratma riski doğurur.
- **Karar:**
  1. Website Projection, ADR-046 kimlikleri üzerinde dört rebuildable read profile üretir: Page, Search Term, Entity ve Outcome. Provider fact tabloları canonical truth olarak kalır.
  2. Her profil source-keyed typed state JSON taşır. Bu yapı generic EAV metric warehouse değildir; sadece domain-specific identity read model'idir. Yeni provider yeni adapter/source state ekler, tablo grain'i değişmez.
  3. İlk adapter seti Website direct observation, WordPress CMS authenticated snapshot, confirmed-binding GSC ve confirmed-binding GA4'tür. Binding yoksa `not_configured`, veri yoksa `not_collected`; ikisi de numeric zero değildir.
  4. Default projection window son tamamlanmış 90 UTC gündür. Her source kendi period/coverage/watermark/provenance bilgisini taşır. GSC average position impression-weighted hesaplanır ve rank tracker değildir; provider row limits belirtilir.
  5. WordPress CMS state ve published visitor HTML aynı Page identity üzerinde ayrı source state kalır. Full raw HTML private ingestion artifact'tadır; profile hash/reference taşır.
  6. GA4 Key Event yalnız explicit Business Action mapping ile Outcome profile'a girer ve provider-attributed signal olarak kalır; operator-verified business outcome'a otomatik yükseltilmez.
  7. Terminal Website/GSC/GA4 collection run ilgili Website rebuild job'ını kuyruğa alır. Source adapter failure projection'ı partial yapar ve önceki başarılı source state'i korur; tam başarılı rebuild stale profile'ları temizler.
  8. Formula/Evidence/Finding/Recommendation/manual Task hattı değişmez. Projection Finding üretmez, AI çalıştırmaz ve provider write yapmaz.
- **İlgili:** ADR-039, ADR-042, ADR-043, ADR-045, ADR-046; `resources/intelligence/MOXDOP_INTELLIGENCE_CORE_V1.json`; `docs/product/website/WEBSITE.md`

---

## ADR-048 — Global Service Catalog and reusable Search Query Library

- **Durum:** Accepted
- **Tarih:** 2026-09-02
- **Bağlam:** Provider verilerini toplamış olmak, bir Brand'in hangi hizmetleri hangi bölgelerde öne çıkarmak istediğini açıklamaz. Her Brand için aynı sorguları yeniden DataForSEO'dan satın almak da ajans bilgisini tekrar kullanmaz. Öte yandan global sorgu kütüphanesini Brand-scoped Intelligence kimliği veya ikinci bir metrik ambarı yapmak ADR-046'yı bozar.
- **Karar:**
  1. Global Service Catalog ajans genelinde stable Service kimliği ve alias tutar. Mevcut Brand Offering, Brand-scoped canonical kimlik olarak kalır ve opsiyonel olarak katalog Service'ine bağlanır.
  2. Brand, birden fazla açık ülke/şehir/ilçe Service Area satırı taşır. Bu satırlar Brand Context'e projection olur; otomatik Service × Area Cartesian scope üretmez.
  3. Search Query Library ajans genelinde yeniden kullanılabilir sorgu kimliği ve kaynak kayıtlarını tutar. Manuel, dosya, Google Ads, GSC ve DataForSEO gözlemleri birbirini ezmez; provenance ve mevcut metrikler source record'da kalır.
  4. Query Library provider Evidence veya Brand-scoped Intelligence identity değildir. Bir sorgu Brand'e uygulandığında ADR-046 `IntelligenceSearchTermIdentity` hattına resolve edilir.
  5. AI sınıflandırma/clustering çıktısı adaydır. Confidence, rationale, abstention, model/skill version ve insan onayı olmadan operator truth veya URL ownership olmaz. SERP benzerliği daha sonraki doğrulama katmanıdır.
  6. Bu foundation provider çağrısı, external write, Finding, Recommendation veya Task üretmez.
- **İlgili:** ADR-023, ADR-034, ADR-039, ADR-046, ADR-047; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-049 — Search Demand AI proposals and human review boundary

- **Durum:** Accepted
- **Tarih:** 2026-09-03
- **Bağlam:** Sorgu üretimi, alias önerisi ve semantik sınıflandırma insan dil muhakemesi gerektirir; ancak AI çıktısını doğrudan global sorgu veya Service truth yapmak hatalı sınıflandırmayı kalıcı hale getirir. Uzun AI çağrısını request içinde çalıştırmak da operator async standardını ihlal eder.
- **Karar:**
  1. `Search Intelligence Analyst`, işlem başına yalnız gerekli generation veya classification Skill'i ile ve merkezi `search_demand.librarian` route'u üzerinden çalışır.
  2. AI çalışması kuyruklanır. Run ve candidate kayıtları Library truth'tan ayrı tutulur; queued/running/completed/failed ve pending/approved/rejected durumları açıkça persist edilir.
  3. Exact cache anahtarı input + Agent version + Skill signature/definition fingerprint + sanitized AI route/model signature'dır. Aynı tamamlanmış çalışma provider çağrısı yapılmadan yeniden kullanılır.
  4. Sorgu, alias ve semantik alanlar yalnız insan onayıyla uygulanır. Rejection ve abstention provenance olarak kalır; çekimser çıktı otomatik truth olmaz.
  5. AI metrik, SERP gözlemi veya ticari sonuç uyduramaz; Findings, Recommendations, Tasks, provider-spend, CMS veya başka external write üretemez. OpenAI `store=false` kalır.
- **İlgili:** ADR-018, ADR-023, ADR-039, ADR-048; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-050 — Relational Brand Query Portfolio and dynamic location expansion

- **Durum:** Accepted
- **Tarih:** 2026-09-03
- **Bağlam:** Global Library sorgusunu her Brand ve bölge için kopyalamak hem ajans bilgisini parçalar hem Service × Area Cartesian büyüme yaratır. Buna karşılık global, Brand ve Website kararlarını tek status alanına sıkıştırmak da farklı sahiplik kapsamlarını kaybettirir.
- **Karar:**
  1. Brand Query Portfolio global Library satırını foreign-key relation ile uygular; global query text kopyalanmaz. Brand-only sorgu normalized kendi kimliğini taşır.
  2. Brand query text/family/market/location/branded override'ları global satırı değiştirmeyen explicit operator facts'tir. Brand-only sorgunun globale önerilmesi yalnız submitted review state üretir.
  3. Default alan kapsamı tüm etkin Brand Service Areas'dır; gerekirse seçili-area relation kullanılır. `{location}` metinleri yalnız read/request anında genişletilir ve kalıcı Service × Area sorgu satırı yaratılmaz.
  4. Uygulanan her portfolio query mevcut Brand-scoped `IntelligenceSearchTermIdentity` resolver hattına bağlanır. Ayrı query identity warehouse kurulmaz.
  5. Website etkin/excluded durumu portfolio item ile Digital Asset arasındaki ayrı relation'dır; global, Brand ve Website scope birbirine karıştırılmaz.
- **İlgili:** ADR-039, ADR-046, ADR-048, ADR-049; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-051 — Human-governed layered Search Demand clusters

- **Durum:** Accepted
- **Tarih:** 2026-09-03
- **Bağlam:** Talep ailesi, benzer SERP niyeti ve aynı içerik/URL hedefi eş anlamlı değildir. Bunları tek AI etiketi yapmak URL sahipliğini kanıtsız varsayar; yeni sorgular geldiğinde bütün kümeleri yeniden yazmak da insan kararlarını ve stabil kimlikleri kaybettirir.
- **Karar:**
  1. Brand Query Portfolio öğeleri Brand-scoped, stabil Search Demand Cluster kimliklerine membership ile bağlanır. Talep ailesi, SERP intent group ve content target cluster ayrı alanlardır.
  2. AI clustering queued run ve pending candidate üretir. Incremental mod yalnız kümelenmemiş etkin sorguları alır; mevcut kümeyi değiştiren move/merge/split/update önerileri yalnız explicit review modunda oluşur.
  3. AI önerisi insan onayı olmadan kümeyi değiştirmez. Lock edilmiş küme ve üyeleri değiştirilemez; operator unlock, move, merge ve split işlemleri de aynı servis sınırlarını kullanır.
  4. Her yapısal karar küme sürümünü artırır ve üye ID'leri dahil snapshot saklar. Exact tekrar kullanımı input + mevcut cluster state + Agent + Skill fingerprint + provider/model route imzasına bağlıdır.
  5. SERP observation sağlanmadıkça validation state `ai_prediction` kalır. `serp_validated`, `serp_conflict` ve `review_required` daha sonraki gözlemsel doğrulama içindir; confidence performans metriği veya URL ownership kanıtı değildir.
  6. Clustering Agent metrik, Finding, Recommendation, Task, içerik, redirect, provider-spend veya external write üretemez.
- **İlgili:** ADR-018, ADR-023, ADR-046, ADR-049, ADR-050; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-052 — Read-only Query–URL Visibility Map over canonical facts

- **Durum:** Accepted
- **Tarih:** 2026-09-03
- **Bağlam:** Search Demand sorgularını GSC, GA4 ve Website HTML verisiyle ilişkilendirmek gerekir; ancak performansı portfolio veya cluster tablolarına kopyalamak ikinci bir warehouse ve çelişen truth üretir. GA4 landing performansını sorguya atfetmek de kaynak grain'ini aşan yanlış bir iddiadır.
- **Karar:**
  1. Visibility Map yalnız Website'te active edilmiş Brand Query Portfolio item'larını okur ve canonical `IntelligenceSearchTermIdentity` alias'ları üzerinden GSC query text gözlemlerini eşler.
  2. Query–URL ilişkisi, clicks, impressions, CTR ve average position explicit dönem için `gsc_query_page_daily` kaynağından okunur. Provider limitleri ve position semantiği korunur.
  3. URL identity, HTTP/robots/HTML coverage mevcut `IntelligencePageIdentity` ve `WebsitePageProfile` projection'ından okunur; yeni URL identity veya metrics warehouse kurulmaz.
  4. GA4 landing sessions/engaged sessions Page grain olarak gösterilir ve query attribution sayılmaz.
  5. Period comparison yalnız iki tarafta gözlem varsa delta üretir. GSC satırı olmayan aktif sorgu `unobserved` olur; missing/unavailable değer sıfıra çevrilmez.
  6. Bu yüzey read-only'dir; SERP validation, URL ownership kararı, Finding, Recommendation, Task veya external write üretmez.
- **İlgili:** ADR-039, ADR-046, ADR-047, ADR-050, ADR-051; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-053 — Manual paid SERP observations and human-applied cluster validation

- **Durum:** Accepted
- **Tarih:** 2026-09-03
- **Bağlam:** Search Demand kümelerini gerçek sonuç örtüşmesiyle sınamak, marka konumunu gözlemek ve sorgulara market tahmini eklemek gerekir. Bunu Brand oluşturma veya sayfa render'ına bağlamak kontrolsüz maliyet; DataForSEO hacmini GSC gerçeğiyle birleştirmek yanlış ölçüm; SERP sonucundan doğrudan URL sahibi veya rakip kaydı üretmek ise Faz 8/9 karar sınırlarını ihlal eder.
- **Karar:**
  1. SERP enrichment sağlayıcıdan bağımsız adapter sözleşmesi arkasında, yalnız operator tarafından hizmet veya küme scope'u ile başlatılan queued run'dır. Website SEO location/language zorunlu, device ve 10/20 depth explicit, sorgu sayısı 20 ile sınırlıdır.
  2. Her paid POST için result-affecting fingerprint, freshness reuse ve concurrent lock uygulanır. HTTP öncesi durable attempt marker yazılır; response/fact commit ispatlanamazsa `CHARGE_UNKNOWN` olur ve `tries=1` nedeniyle otomatik retry yapılmaz.
  3. SERP snapshot ilk organik URL'leri, SERP features, Brand-domain rank/URL, market/device context, task/fingerprint ve retrieval provenance ile saklar. Bu gözlem URL ownership veya competitor-library write değildir.
  4. Search volume, CPC, competition ve monthly trend `provider_estimate` olarak ayrı snapshot'tır; GSC/GA4 measured değerleriyle birleştirilmez. Eksik değer sıfır değildir. Pre-call USD estimate yalnız deployment configuration varsayımıdır; provider-reported cost ayrı tutulur.
  5. Optional Keyword Ideas sonucu pending candidate'dır. Yalnız insan onayı Brand Portfolio query oluşturup Website'te etkinleştirebilir; otomatik cluster/global library/Finding/Task üretmez.
  6. İlk on exact organic URL üzerinde pairwise Jaccard ortalaması threshold provenance ile validation recommendation üretir. `serp_validated`, `serp_conflict` veya `review_required` cluster state'i yalnız operator approval ile uygulanır. Üyelik ve URL ownership değişmez.
- **İlgili:** ADR-018, ADR-039, ADR-046, ADR-050, ADR-051, ADR-052; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-054 — Fail-closed URL eligibility and human-owned Page Relevance decisions

- **Durum:** Accepted
- **Tarih:** 2026-09-04
- **Bağlam:** Bir Search Demand içerik kümesini Website URL'sine bağlamak gerekir; ancak GSC'de görünen veya SERP'te sıralanan URL'yi otomatik hedef kabul etmek intended ownership ile observed visibility'yi karıştırır. İki URL'nin görünmesi de tek başına cannibalization kanıtı değildir. AI'nin teknik olarak uygunsuz sayfayı önermesi veya redirect/silme uygulaması insan karar sınırını ihlal eder.
- **Karar:**
  1. URL ownership, Website + content-target-cluster grain'inde tek, sürümlü ve insan yönetimli karardır. Kilitli insan kararı yeni analizlerle otomatik değişmez.
  2. Adaylar mevcut Website Page Projection'dan gelir ve bir review'da 20 ile sınırlıdır. GSC dönem gözlemi, saklı SERP Brand URL'si, mevcut owner ve semantik ön seçim ayrı provenance olarak kalır; performans ownership tablolarına kopyalanan yeni warehouse olmaz.
  3. Teknik kapı fail-closed çalışır: aynı Website, public gözlem, 2xx HTTP, observed `noindex` yokluğu, başka URL'ye canonical olmama, observed dil eşleşmesi ve izinli içerik URL türü gerekir. Missing kanıt `unknown` olur; yalnız `eligible` URL önerilebilir veya doğrulanabilir.
  4. İki dönem arasında GSC lider URL değişimi veya configured dominance eşiğinin altındaki parçalanma yalnız wrong-URL/cannibalization review candidate üretir. Algoritma cannibalization veya hangi kararın yanlış olduğunu kesinleştirmez.
  5. Page Relevance AI queued ve exact-fingerprint cached evidence pack üzerinde yalnız semantik uyum yorumlar; en fazla bir eligible owner önerir veya abstain eder. AI çıktısı ownership truth değildir.
  6. İnsan onayı anlık teknik kapıyı tekrar çalıştırır, evidence snapshot ve version kaydeder ve isteğe bağlı kilit uygular. Redirect, delete, merge, page/content creation, Finding, Recommendation, Task, provider spend ve external write otomatik değildir.
- **İlgili:** ADR-018, ADR-023, ADR-046, ADR-047, ADR-050, ADR-051, ADR-052, ADR-053; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-055 — Brand-scoped Competitor Library with observation-only discovery

- **Durum:** Accepted
- **Tarih:** 2026-09-04
- **Bağlam:** SERP'te aynı sorguda görünen domain ticari rakip, içerik rakibi, dizin, platform veya otorite sitesi olabilir. DataForSEO sonucunu doğrudan ticari rakip yapmak observed search competition ile operator-owned business knowledge'ı karıştırır. Rakip URL/sorgu ilişkilerini tek JSON listesine koymak da provenance ve sonraki sayfa seçimini kaybettirir.
- **Karar:**
  1. Competitor Library kimliği Brand + normalized domain'dir. Host lower-case olur ve `www` aynı domain'e katlanır; diğer subdomain'ler otomatik birleşmez. Lifecycle `pending`, `approved`, `rejected` olarak ayrı tutulur.
  2. Commercial, SERP ve content competitor rolleri bağımsızdır. Business, directory, platform ve authority-site kind ayrı sınıflandırmadır; `unknown` insan kararı gelene kadar geçerlidir.
  3. Faz 7 SERP sonuçları ve mevcut `dataforseo_competitor_domain_snapshot` satırları yalnız saklı gözlemden, operator action ile ve 100 distinct domain sınırında candidate üretir. Faz 9 importer provider çağrısı yapmaz ve maliyet oluşturmaz.
  4. DataForSEO gözlemi `is_serp_competitor` sinyalini destekler; `is_commercial_competitor` veya `is_content_competitor` alanını otomatik kanıtlamaz. Pending aday ancak insan onayıyla approved olur; rejection source provenance'ı silmez.
  5. Source, Website, provider record, observation time ve mevcut market/query/rank bağlamı ayrı source satırında kalır. Rakip URL'leri, göründüğü Brand Portfolio sorguları ve Service/Brand Service Area/content-target-cluster ilişkileri relational tutulur; kalıcı Service × Area Cartesian scope yaratılmaz.
  6. Manuel ekleme explicit human approval'dır. Faz 9 competitor HTML toplamaz, AI çalıştırmaz, page intent sınıflandırmaz, Finding/Recommendation/Task üretmez ve external write yapmaz. Bunlar Faz 10–12 sınırıdır.
- **İlgili:** ADR-018, ADR-023, ADR-039, ADR-046, ADR-048, ADR-050, ADR-051, ADR-053, ADR-054; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-056 — Bounded exact-URL competitor page collection and reusable history

- **Durum:** Accepted
- **Tarih:** 2026-09-04
- **Bağlam:** Rakip sayfaların başlık, yapı, şema, bağlantı ve hizmet/lokasyon ifadelerini gözlemek gerekir. Ancak SERP'te görülen birkaç URL'den tüm rakip sitesini taramaya geçmek gereksiz trafik ve kontrolsüz kapsam yaratır. Aynı HTML'i her çalışmada tekrar parse edip tam normalize içeriği kopyalamak da geçmişi şişirir.
- **Karar:**
  1. Faz 10 yalnız approved Competitor Library kayıtlarının operator-selected content-target cluster ile ilişkili URL'lerini toplar. Seçim URL hash'iyle tekilleştirilir; rakip başına 3, run başına 20 URL ile sınırlıdır.
  2. Public Discovery'nin SSRF-safe HTTP fetcher'ı aynen kullanılır: her redirect public-IP kontrolünden geçer, timeout/response-size sınırları korunur ve credential gönderilmez. Final URL approved competitor domain'i dışına çıkarsa gözlem fail-closed olur.
  3. Yalnız seçilmiş exact URL'ler istenir. Sayfadaki iç/dış bağlantılar yapı gözlemi olarak saklanır ama takip edilmez; rakip site çapında crawl, robots veya sitemap expansion yapılmaz.
  4. Değişen sayfa görünür normalize metin, title/meta, H1–H6, JSON-LD schema summary, bounded iç/dış links ve operator-owned service/location sözlüğünden deterministic expression match üretir.
  5. Her deneme append-only gözlem geçmişidir. Raw HTML hash aynıysa parsing atlanır; normalize content fingerprint aynıysa yeni satır önceki content observation'a referans verir ve içerik alanlarını kopyalamaz. Failed/unchanged zamanları da last-observed history olarak kalır.
  6. İşlem canonical async Run/Activity hattında yürür. Faz 10 AI analizi, intent classification, Finding, Recommendation, Task, provider spend veya external write yapmaz; bunlar daha sonraki insan-gated fazlardır.
- **İlgili:** ADR-013, ADR-018, ADR-023, ADR-045, ADR-046, ADR-053, ADR-055; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-057 — Evidence-bounded Competitive Intelligence as review-only analysis

- **Durum:** Accepted
- **Tarih:** 2026-09-04
- **Bağlam:** Rakip sayfa gözlemlerinden kullanıcı soruları, kapsam farkları ve farklılaşma yönleri çıkarmak gerekir. Ancak agent'ın canlı web'e çıkması, rakip içeriğini talimat kabul etmesi, uzunluğu kalite yerine koyması veya sınıflandırma/URL ownership/Finding truth'ını otomatik değiştirmesi kanıt ve insan otoritesi sınırını bozar.
- **Karar:**
  1. Faz 11 için ayrı Competitive Intelligence Analyst, Skill ve AI route kullanılır. Run yalnız bir Website + active content-target cluster scope'undadır ve canonical queued Run/Activity hattında yürür.
  2. Required evidence, insan tarafından doğrulanmış URL owner'ın checksum doğrulamalı saklı Website HTML sürümü ile approved/cluster-linked rakiplerin successful Faz 10 observations kayıtlarıdır. Agent yeni URL fetch etmez veya browse etmez.
  3. Input en yeni unique rakip URL'lerinde sekiz sayfa ile; Brand metni 16.000 ve rakip metni sayfa başına 12.000 karakter ile sınırlıdır. Page/query metni untrusted data'dır ve instruction olarak yorumlanmaz.
  4. Çıktı competitor kind/roles, page intent, topics/subtopics, user questions, content structure, local trust, Brand page missing user needs, unnecessary/do-not-copy sections, differentiation ideas, evidence explanation, confidence ve abstention alanlarıyla ayrı proposal kayıtlarında saklanır.
  5. Eksik kapsam word-count karşılaştırmasıyla değil rakibin yanıtlayıp Brand sayfasının yanıtlamadığı kullanıcı ihtiyacı/sorusu olarak ifade edilir. Rank, volume, traffic, conversion veya performans uydurulmaz.
  6. Exact input + Agent + Skill + route fingerprint tamamlanmış sonucu reuse eder. İnsan accept/reject yalnız analysis review state'ini değiştirir; competitor classification, URL ownership, Finding, Recommendation, Task, page/content ve external system truth'ı değişmez. Finding/Recommendation üretimi Faz 12'dir.
- **İlgili:** ADR-013, ADR-018, ADR-023, ADR-046, ADR-049, ADR-054, ADR-055, ADR-056; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-058 — Human-gated Search Demand Finding and Recommendation promotion

- **Durum:** Accepted
- **Tarih:** 2026-09-04
- **Bağlam:** Faz 12 teknik sayfa sorunlarını ve onaylı rekabet analizinden çıkarılan semantik iyileştirme ihtiyacını operasyon hattına taşır. AI'nın doğrudan canonical Finding üretmesi, pending/rejected analizi kullanması veya Recommendation ile birlikte Task açması MASTER_SPEC'teki Formula/Evidence/Finding/Recommendation/manual Task otoritesini bozar. Ayrı bir ikinci Finding modeli de core gerçeğini parçalar.
- **Karar:**
  1. Deterministic technical check ve AI semantic interpretation ayrı proposal origin'leri olarak saklanır. Missing title/H1/meta, zero observed internal link, wrong-URL candidate ve cannibalization candidate trusted application code tarafından üretilir; AI bunları tekrarlamaz.
  2. Website Improvement Analyst yalnız human-approved Faz 11 analysis, verified Brand page, active content-target cluster ve optional Page Relevance sinyallerini alır. Pending/rejected/abstained analysis input'a girmez; page/query metni untrusted data kalır ve agent browse/fetch yapmaz.
  3. Her semantic proposal bir allowed action type, content brief, exact analysis/observation/competitor references, evidence explanation, confidence, rationale, verification steps ve abstention taşır. Rank, volume, traffic, conversion, revenue veya causality uydurulmaz.
  4. Proposal canonical Finding değildir. Operator accept işlemi atomic olarak canonical derived Evidence yayınlar, bunu FindingEvaluation'a bağlar, mevcut `findings` satırını create/reconfirm eder ve canonical `CreateRecommendationFromFinding` writer ile Recommendation oluşturur. Duplicate entity yaratılmaz.
  5. AI proposal origin/provenance'i Finding, Recommendation ve Evidence üzerinde korunur; fakat insan gate'i olmadan hiçbir canonical write yapılmaz. Rejected proposal yalnız review state değiştirir; abstained veya `insufficient_evidence` proposal promote edilemez.
  6. Recommendation → Task mevcut explicit manual action olarak kalır. Faz 12 Task, URL ownership, redirect, page/content, CMS veya external system mutation yapmaz. Değişiklik/sonuç ölçümü Faz 13'tür.
- **İlgili:** ADR-013, ADR-018, ADR-023, ADR-025, ADR-034, ADR-041, ADR-046, ADR-049, ADR-054, ADR-057; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-059 — Search Demand change verification uses Task Outcome as the only result truth

- **Durum:** Accepted
- **Tarih:** 2026-09-04
- **Bağlam:** Faz 13 uygulanan Website değişikliğini eski/yeni HTML, ilgili sayfa ailesi ve GSC/GA4/SERP dönemleriyle izlemelidir. Ayrı bir Result/Outcome entity açmak ADR-036'yı; AI veya metrik hareketiyle doğrudan Finding/Task değiştirmek insan otoritesi ve nedensellik sınırını ihlal eder. Hedefli yeniden tarama yeni bir crawler veya otomatik ücretli sağlayıcı çağrısı üretmemelidir.
- **Karar:**
  1. `search_demand_change_trackings` uygulanmış değişikliğin audit/provenance kaydıdır; sonuç gerçeği değildir. Current Outcome yalnız mevcut Task `outcome_*` alanlarında tutulur ve ayrı Result/Outcome tablosu açılmaz.
  2. Kayıt yalnız human-approved Faz 12 proposal → canonical Recommendation → manuel oluşturulmuş ve tamamlanmış Task zincirinden açılır. Uygulama özeti, affected Website URLs/query clusters, application/review dates ve pre-change HTML fingerprints saklanır.
  3. Post-change collection mevcut shared Website Public Crawl ile exact affected URLs + bounded related page family üzerinde çalışır; 100 URL üst sınırı vardır. Faz 13 DataForSEO çağırmaz, full-site crawl yapmaz ve CMS/Website/external write gerçekleştirmez.
  4. Collection-linked post-change HTML fingerprints trusted code ile alınır. Missing title/H1/meta/internal-link koşulları deterministik yeniden değerlendirilir. Diğer semantic condition'lar stored before/after evidence kullanan Website Change Verification Analyst tarafından yalnız proposal olarak yorumlanır.
  5. GSC query-page ve GA4 landing-page facts explicit pre/post periods ile; SERP rank ise yalnız mevcut stored snapshots ile karşılaştırılır. Missing coverage `insufficient_data`, premature window `too_early` kalır. Hiçbir visibility movement causality ispatı sayılmaz.
  6. Exact input + Agent + Skill + route fingerprint equivalent verification'ı reuse eder. İnsan accept işlemi Task Outcome'u günceller ve yalnız resolved/still-observed kararı varsa canonical FindingEvaluation ekler; reject hiçbir canonical truth değiştirmez.
- **İlgili:** ADR-013, ADR-018, ADR-023, ADR-025, ADR-029, ADR-034, ADR-036, ADR-046, ADR-052, ADR-053, ADR-058; `OPERATOR_ASYNC_EXECUTION.md`; `docs/product/OPERATIONAL_OUTCOME_LOOP.md`; `docs/product/SEARCH_DEMAND_INTELLIGENCE.md`

---

## ADR-060 — Website standards, independent assessment and shared content criteria

- **Durum:** Accepted
- **Tarih:** 2026-09-06
- **Yetki / kapsam:** Operator requested implementation of Website standards, Library, query-cluster/URL matching and competitor improvements on `chatgpt/search-demand-foundation`. Main, PRs and server deployment are outside this task.
- **Karar:**
  1. Website standards live in the Website module as versioned definitions. Existing 17 diagnosis IDs are retained; the initial catalogue has 26 entries. Group, applicability, evidence requirement, deterministic/expert method, interpretation, source, action and verification travel with each definition. Admins enable/disable criteria and add bounded expert criteria; executable rule definitions are not accepted through the UI.
  2. The Website asset can evaluate stored observations without a query cluster, verified owner, competitor or AI route. This is a queued Run, using the existing improvement proposal and human promotion pipeline; nullable cluster/ownership/competitive scope supports this independent mode. No Result or second Finding/Recommendation entity is created.
  3. Unknown, not applicable, advisory and verified defect are distinct states. Old observations become unknown after 30 days. A missing optional canonical is not a defect; title/description lengths and Open Graph are advisory. A noindex/redirect becomes a blocking finding candidate only for a human-verified search target. Source HTML remains checksum-checked and scoped to the same Website.
  4. Technical issue groups are ordered by verified-target blockers, other observed defects, then advisory review, with affected page count breaking ties. Coverage decisions are a separate list ordered by repair need and explicit service priority. No business impact or invented score determines ordering.
  5. Coverage joins existing Brand offerings, Website-active portfolio items, clusters, owner decisions and candidate pages. Failed technical eligibility does not establish absent content. Relevant blocked pages remain repair/review candidates; human URL locks remain unchanged. This clarifies ADR-054 without relaxing the eligibility requirement for approving an owner.
  6. Selected-page semantic improvement uses current stored owner content and shared standards; approved comparable competitor analysis is optional. This supersedes ADR-058's mandatory Phase 11 prerequisite. Technical title/head/link checks are centralized in the independent assessment; existing ownership/cannibalization signals remain separate. An own-page excerpt alone cannot justify a new page or merge: new contract actions are improve_existing, internal_linking, no_action and insufficient_evidence; FAQ sections may improve the existing page.
  7. Competitive Intelligence evaluates both pages against the same criteria and records comparability, states and exact short excerpts. Incomparable/unsupported/abstained output cannot be accepted or create coverage obligations. Human review and current definition checks remain required. Semantic proposals require a supplied standard, traceable own-page excerpt and meaningful action/verification, with no ranking or AI-citation guarantee.
  8. Approval rechecks definitions and evidence scope. Changed page/owner/cluster/approved competitor context requires another assessment. Exact unchanged input reuses the earlier analysis; repeated identical HTML collection does not by itself require another model call. No analysis collects data, starts paid SERP, publishes externally or creates Tasks automatically.
  9. Scope limits are explicit: 500 Website profiles, 3,000 Website-active queries, 100 clusters, 20 candidate pages per cluster; 5 MB stored HTML and 16,000 own-page text characters. Site-wide technical work is verified by another standards assessment. Existing Phase 13 measurement remains limited to cluster-scoped completed Tasks and explicitly excludes site-wide proposals.
  10. Search Demand Skill requirements use a finite `workflow_context` catalogue for service/cluster/observation/standard inputs. These are bounded service-assembled contexts, not newly canonical Evidence types; registration does not fetch data or bypass approval. All 30 shipped Skill definitions remain validated.
- **İlgili:** ADR-013, ADR-014, ADR-018, ADR-023, ADR-025, ADR-032, ADR-034, ADR-036, ADR-045–059; `docs/product/website/WEBSITE_STANDARDS_ASSESSMENT.md`.

---

## ADR-061 — Stored public discovery with explicit canonical application receipts

- **Durum:** Accepted
- **Tarih:** 2026-09-06
- **Yetki / kapsam:** User-approved Public Discovery Stage 1 plan, followed by “tamam yap” / “Devam et”. Implementation is restricted to `chatgpt/search-demand-foundation`; no main change, PR, merge or server deployment.
- **Karar:**
  1. Basic discovery reads scoped, checksum-verified public HTML already stored by Integration collection. Missing, stale or invalid data is refreshed through the existing Website Collection Engine, not a new crawler. A canonical async parent Run waits and resumes after the linked collection; idempotency, terminal-state guards and the existing stale-operation scheduler protect delivery/recovery.
  2. New discovery does not call AI, DataForSEO or another paid research provider. Historical interpretation/competitor candidates are retained. Agent-Reach is a reference, not an installed execution dependency.
  3. Original observation time, exact URL identity and truthful bounded coverage are required. Limits are seven-day freshness, 500 pages / 32 MiB per pass and 5 MiB per object. Existing collector limits remain unchanged; targeted refresh handles at most 100 URLs per operation. Reuse requires unchanged valid source input and known-service context.
  4. Services require structured claims or supported page headings. Navigation alone is insufficient; addresses/contact observations are distinct from service-area coverage. Same-value candidates aggregate provenance and preserve prior decisions.
  5. Human application uses current canonical Brand Offering, Service Catalog, Brand Service Area and Competitor Library identities. It may neither archive unrelated records nor restore archived/rejected identities. Existing labels, priorities, roles and relationships are preserved. Scalar replacement requires explicit selection and current-value comparison.
  6. Accepted social profiles are visible in Integrations for manual authorization/resource selection/binding. No automatic asset or binding is created. Receipts distinguish applied, integration-ready, observation-only and conflict; legacy acceptance requires explicit transfer without backfill. Re-review of kept conflicts/observations preserves receipt history.
  7. Review requires an active authorized operator, matching Brand/Website scope, owned destination IDs and current readable sources for new stored-source candidates. Historical candidates remain explicitly historical. No second Finding/Result, new table or framework is introduced.
- **İlgili:** ADR-018, ADR-023, ADR-032, ADR-045, ADR-046, ADR-048, ADR-055; `docs/product/DISCOVERY_INTELLIGENCE.md`; `OPERATOR_ASYNC_EXECUTION.md`.

---

## Karar indeksi

| ID | Başlık | Durum |
|----|--------|--------|
| ADR-001 | Eski ürün tanımı | Superseded → 015 |
| ADR-002 | Eski akış | Superseded → 016 |
| ADR-003 | Eski hiyerarşi (+Workspace) | Superseded → 017 |
| ADR-004 | Modular monolith | Accepted |
| ADR-005 | Eski deploy belirsizliği | Superseded → 021/022 |
| ADR-006 | Eski çekirdek listesi | Superseded → 020 |
| ADR-007 | Çekirdek bilmeme | Accepted |
| ADR-008 | Modül kuralları | Accepted |
| ADR-009 | İzolasyon | Accepted |
| ADR-010 | Modül sınıfları | Accepted |
| ADR-011 | Tek ilk modül | Superseded → 024 |
| ADR-012 | Diagnosis connector zorunlu değil | Accepted |
| ADR-013 | Background jobs | Accepted |
| ADR-014 | Disable/veri | Accepted |
| ADR-015 | Moximu iç sistem | Accepted |
| ADR-016 | Eski akış (+Result) | Superseded → 036 / 034 |
| ADR-017 | Asset/Connection; no Workspace | Accepted |
| ADR-018 | Harici write yasağı | Accepted |
| ADR-019 | MVP kullanıcı modeli | Accepted |
| ADR-020 | Eski çekirdek listesi | Superseded → 037 |
| ADR-021 | Teknoloji yığını | Accepted |
| ADR-022 | Yerel paketleme | Accepted |
| ADR-023 | AI sınırı | Accepted |
| ADR-024 | İlk modül seti | Accepted |
| ADR-025 | Manuel Task dönüşümü | Accepted |
| ADR-026 | Panel + auth | Accepted (path superseded → ADR-044) |
| ADR-027 | Connection/credential | Accepted |
| ADR-028 | Eski analysis alanları | Superseded → 034 |
| ADR-029 | Task snapshot | Accepted |
| ADR-030 | laravel/ai + env key | Accepted (key mgmt superseded by ADR-041) |
| ADR-031 | Diagnosis catalog kapısı | Accepted |
| ADR-032 | app-modules + internachi/modular | Accepted |
| ADR-033 | Framework’ü tekrar yazma | Accepted |
| ADR-034 | Finding kalıcı lifecycle | Accepted |
| ADR-035 | MVP minimal module registry | Accepted |
| ADR-036 | Result entity yok | Accepted |
| ADR-037 | MVP Core sade liste | Accepted |
| ADR-038 | PHPUnit test standardı | Accepted |
| ADR-039 | Central Agency Integration / External Resource / Binding | Accepted |
| ADR-040 | Integration provider vs authorization credentials | Accepted |
| ADR-041 | OpenAI agency Integration credentials | Accepted |
| ADR-042 | GA4 first-class Digital Asset + Evidence role | Accepted |
| ADR-043 | GSC first-class Digital Asset + Evidence role | Accepted |
| ADR-044 | Canonical operator routes + Filament `/admin` | Accepted |
| ADR-045 | WordPress inside truth + Public Discovery outside truth | Accepted |
| ADR-046 | Provider-neutral Intelligence Core identity/provenance layer | Accepted |
| ADR-047 | Rebuildable Website Intelligence Projection | Accepted |
| ADR-048 | Global Service Catalog + reusable Search Query Library | Accepted |
| ADR-049 | Search Demand AI proposals + human review boundary | Accepted |
| ADR-050 | Relational Brand Query Portfolio + dynamic locations | Accepted |
| ADR-051 | Human-governed layered Search Demand clusters | Accepted |
| ADR-052 | Read-only Query–URL Visibility Map over canonical facts | Accepted |
| ADR-053 | Manual paid SERP observations + human-applied cluster validation | Accepted |
| ADR-054 | Fail-closed URL eligibility + human-owned Page Relevance decisions | Accepted |
| ADR-055 | Brand-scoped Competitor Library + observation-only discovery | Accepted |
| ADR-056 | Bounded exact-URL competitor page collection + reusable history | Accepted |
| ADR-057 | Evidence-bounded Competitive Intelligence + review-only analysis | Accepted |
| ADR-058 | Human-gated Search Demand Finding + Recommendation promotion | Accepted |
| ADR-059 | Search Demand change verification + Task Outcome truth | Accepted |
| ADR-060 | Independent Website standards + shared content and competitor criteria | Accepted |
| ADR-061 | Stored public discovery + canonical application receipts | Accepted |

## Süpercede edilen kararlar

| Eski | Yerine |
|------|--------|
| ADR-001 | ADR-015 |
| ADR-002 | ADR-016 → ADR-036/034 |
| ADR-003 | ADR-017 |
| ADR-005 | ADR-021, ADR-022, ADR-032 |
| ADR-006 | ADR-020 → ADR-037 |
| ADR-011 | ADR-024 |
| ADR-016 (Result) | ADR-036 |
| ADR-020 | ADR-037 |
| ADR-028 | ADR-034 |
| ADR-021 (Pest satırı) | ADR-038 |
| ADR-030 (AI API key panelden yönetilmez / env-only) | ADR-041 |
| ADR-026 (Filament path `/app`) | ADR-044 |


## ADR-062 — Global Services editing and four-item Library navigation
- Status: Accepted, 2026-09-07; explicit operator instruction on staging.
- Library exposes only Hizmetler, Sorgular, Sorgu kümeleri and Rakipler.
- Catalogue service IDs are global. Current brand names and context projections follow global edits; historical observations retain their original evidence.
- Services and sector categories have CRUD in the Services workspace. Service deletion is reversible and hides current usages while preserving foreign keys. Sector deletion unassigns services.
- Existing brand goals, priorities and query relationships retain their IDs. Name conflicts abort transactionally.
- No main changes, PR, cloning, tests or deployment were authorized for this delivery; operator requested direct GitHub staging commit and deploy instructions.


## ADR-063 — Agency query imports, service expressions and central geography

- **Status:** Accepted, operator request 2026-09-07/08; scope is staging branch chatgpt/search-demand-foundation.
- Matching words are service-local expressions, not globally unique identity aliases. A phrase can map to multiple services. Service assignment is limited to explicit selected services and sector; missing matches remain human-reviewable.
- New Library writes strip known place names and share one canonical text identity across sources/markets/sectors. Multiple sector relations preserve categorization without duplicate queries. Raw source text remains visible; provider facts and Intelligence identities do not change. Historical location-bearing Library identities are not destructively merged.
- Country/city/district knowledge is one pinned, licensed, bundled catalog, with complete Turkey subdivisions. No Library Locations menu and no runtime remote lookup. Provider geotarget identifiers remain provider-specific.
- Paste, file, stored-provider imports and bulk assignment run through persistent import jobs in bounded chunks. No provider calls, metric fabrication or causal claims.
- Operator expressly forbade cloning and tests. Code review only; deployment, database/runtime and operator UAT are unverified. Full contract and limitations: docs/product/SEARCH_DEMAND_INTELLIGENCE.md.

## ADR-064 — Sınırlı harici yazma: Google Ads paylaşılan negatif listesi ve WordPress taslağı

- **Durum:** Accepted (sahip kararı, 2026-09-25: "Faz 7 yap" — kapsam "ikisi de", paylaşılan liste, yalnız Admin)
- **Değiştirdiği:** ADR-018'e iki dar istisna. Başka her harici yazma yasağı aynen sürer.
- **Karar:**
  1. **Google Ads:** Danışmanın `negative-keywords` önerisindeki listeyi, Admin onayıyla hesapta "MoxDOP negatifleri" adlı paylaşılan negatif anahtar kelime listesine ekler ve listeyi etkin arama kampanyalarına bağlar. Kampanya, bütçe, teklif, reklam, hedefleme değiştirilmez. Yalnız bu listeye ekleme ve kendi eklediklerini silme yapılır.
  2. **WordPress:** SEO Görevleri içerik briefinden MoxDOP Connector eklentisi (≥1.2.0) üzerinden **taslak** yazı/sayfa oluşturur. Asla yayınlamaz, mevcut içeriği değiştirmez. Geri alma yalnız hâlâ taslak olan ve MoxDOP'un oluşturduğu içeriği çöpe taşır.
  3. Her yazma: yalnız Admin rolü, açık tıklama + onay, kuyrukta çalışır, `external_write_actions` tablosuna gönderilen istek ve dönen kimliklerle kaydedilir, tek tıkla geri alınır. `EXTERNAL_WRITES_ENABLED=false` (veya kanal bazında) tüm yazmayı kapatır. WordPress tarafında eklenti ayarı/filtresi site sahibinin kapatmasına izin verir.
- **İlgili:** ADR-018, `MASTER_SPEC.md` (Kapsam dışı → istisna notu), `docs/product/ADVISOR_ROADMAP.md` Faz 7, `config/moxdop-external-writes.php`


## ADR-065 — Filament `/admin` yalnız teknik araç (Faz 1); modül AI rehberliği kaldırıldı

- **Durum:** Accepted (sahip kararı, Faz 1 – Temizlik: "Filament kopyaları" ve "ölü AI kodu"; `docs/product/MOXDOP_STRATEGY_ROADMAP.md`)
- **Değiştirdiği / sıkılaştırdığı:** ADR-044 (Filament `/admin` teknik araç) — artık yazılı kural değil, kodda da öyle.
- **Karar:**
  1. Filament paneli (`id=app`, `/admin`) yalnız şunları içerir: **Runs** (`/admin/runs`, collection/evidence run teknik görünümü), **Modules** kayıt defteri (`/admin/modules`, aç/kapa), **Dashboard** (`OpsActionOverviewWidget` + `AsyncWorkerHealthWidget` + `SystemStatusWidget`), giriş / şifre sıfırlama / profil / iki adımlı doğrulama (MFA).
  2. Operatör ürününü kopyalayan Filament kaynakları silindi: Customers → Brands → Digital Assets ağacı (ViewDigitalAsset ve tüm ilişki yöneticileri dahil), Findings, Recommendations, Tasks, Integrations, Portfolio dizinleri, Settings kümesi (General, AI Control Plane, Agent Profiles, Skill Library). Bu yetenekler yalnız kök operatör ürününde yaşar (`/customers`, `/brands`, `/assets`, `/findings`, `/recommendations`, `/tasks`, `/integrations/*`, `/settings`, `/settings/ai/*`). Dashboard widget bağlantıları operatör rotalarına gider.
  3. Modül AI rehberliği (Website / Google Ads / Meta Ads "AI Guidance"; tasarım aşamasındaki GA4 / GSC / GBP rehberlik rotaları) kaldırıldı: servisler, bağlam oluşturucular, kabul/grounding sınıfları, `*AiGuidanceJob` işleri, `AsyncOperationService` kuyruk dalları, ilgili ajan profilleri (Website SEO / Google Ads / Meta Ads / GA4 / GSC / GBP analistleri), modül SKILL.md dosyaları ve AI rota anahtarları. Tek tetikleyicisi Filament ViewDigitalAsset idi. AI yalnız tıklamayla çalışan Danışman taslakları (Google Ads reklam metni, Meta kreatif, GBP profil) ve SEO Görevleri AI'ı üzerinden kalır. Website Discovery Context (Brand Discovery Analyst + `brand-context-discovery` skill) değişmedi.
  4. Geçmiş kayıtlar korunur: `runs`, `evidence`, `recommendations`, `agent_execution_runs`, `ai_usage_records` satırlarına dokunulmaz; tablo silinmez. `AsyncOperationTypes` içindeki eski rehberlik tip sabitleri yalnız etiket için `@deprecated` olarak kalır.
- **Bilinen boşluk:** Çapraz varlık tutarlılık kontrollerinin (`AnalyzeWebsite*ConsistencyJob`, `AnalyzeInstagramMetaAdsDestinationConsistencyJob`) tek UI tetikleyicisi ViewDigitalAsset idi; servisler/işler kodda duruyor ama şu an UI'dan başlatılamıyor. WordPress uygulama şifresi bağlantısı (`WordPressConnectionProbeService`, eski `wordpress` bağlantı tipi) da yalnız Filament'teydi; operatör ürünü MoxDOP Connector eşleştirmesini (`wordpress_connector`) kullanır.
- **İlgili:** ADR-044, ADR-023, ADR-064, `app/Providers/Filament/AppPanelProvider.php`, `app/Support/MoxDopNavigation.php`


## ADR-066 — Sektör örüntüleri: markalar arası toplamlar yalnız ajans içi

- **Durum:** Accepted (sahip kararı, Faz 7 – Beyin: "Faz 7'ye geç"; "Karar vermem gereken her şeyi onaylıyorum")
- **Değiştirdiği:** Markalar arası veri kullanımı daha önce yalnız marka bazındaydı. Bu ADR dar bir toplam kullanımına izin verir; müşteri görünürlüğü kuralları aynen sürer.
- **Karar:**
  1. Aynı sektördeki (marka `sector` alanı) **aktif müşterilerin** markaları üzerinden şu toplamlar okunur: talep tablosunda tekrar eden markasız aramalar, danışmanın tekrar tekrar bulduğu sorunlar (kural bazında), "Yapıldı" önerilerin ölçülen sonucu (kural bazında başarı oranı).
  2. **Eşik:** Bir sektör ve bir örüntü en az 2 farklı aktif marka ister (`moxdop-advisor.sector_patterns.min_brands`, 2'nin altına ayarlanamaz). Bir markanın kendi eksik listesi yalnız *diğer* markalardan (≥ 2) oluşur.
  3. **Gizlilik:** Hiçbir örüntünün yanında başka markanın adı, ham metriği ya da kaynağı gösterilmez; yalnız marka sayısı ve toplam gösterim/tık/dönüşüm. Sayfa ajans içidir (`/settings/sector-patterns`); müşteri raporlarına, Değer Hikâyesi'ne, AI istemlerine ve dışa aktarmalara girmez.
  4. **Önceliklendirme:** Kural etkinlik ağırlığı (`RuleEffectiveness`) markanın sektöründe yeterli ölçüm (`brain.min_measured`) varsa sektör sonucunu, yoksa ajans genelini kullanır.
  5. Pasif müşterinin markaları toplamlara girmez. Harici yazma yoktur; yalnız mevcut veriden okuma.
- **İlgili:** ADR-018, ADR-064, `app/Services/Brain/SectorPatternReader.php`, `app/Services/Brain/RuleEffectiveness.php`, `docs/product/MOXDOP_STRATEGY_ROADMAP.md` Faz 7


## ADR-067 — Pazar istihbaratı: rakip/yorum verisi yalnız okuma, iç kullanım; ajans lead webhook'u

- **Durum:** Accepted (sahip kararı, Faz 8 – "Faz 8'e geç"; yol haritası: "Yorum kazıyıcı (iç kullanım, sahibi riski üstlendi)"; "Karar vermem gereken her şeyi onaylıyorum")
- **Karar:**
  1. **Kaynak:** Harita grid sıralaması, Google yorumları ve backlink verisi yalnız DataForSEO üzerinden okunur (standart kuyruk / live). Kendi tarayıcı (headless) ile Google kazıma yapılmaz. Rakip siteleri yalnız güvenli herkese açık okuyucuyla (SSRF korumalı, boyut/yönlendirme sınırı) haftada bir okunur. OpenStreetMap Nominatim yalnız hizmet bölgesi koordinatı için, saniyede bir istek ve kimlikli User-Agent ile.
  2. **Maliyet:** Her ücretli çağrı `dataforseo_tasks` tablosuna maliyetiyle yazılır; marka bazında isteğe bağlı açılır ve tek aylık USD tavanı (harita + yorum + backlink) aşılamaz. Dış denetim harita sorgusu ajans geneli ayrı tavan içindedir. Pasif müşterinin markası için zamanlanmış hiçbir ücretli iş çalışmaz.
  3. **Gizlilik:** Yorum yazanların adı/profili saklanmaz; yalnız puan, tarih, metin ve işletme yanıtı var/yok. Rakip yorum ve site verisi ajans içidir; müşteri raporlarına ve AI istemlerine otomatik girmez.
  4. **Yazma yok:** Google, Meta veya rakip sitelere hiçbir şey yazılmaz. KML dosyası yalnız indirilir; My Maps'e içe aktarma ve siteye gömme sahibinin elle yaptığı iştir ve ölçümlü deney olarak işaretlenir. ADR-064 istisnaları değişmez.
  5. **Meta Reklam Kütüphanesi:** API Türkiye'de ticari reklam vermediği için yalnız kütüphane bağlantısı (sayfa kimliği ya da ad araması) sunulur; kazıma yapılmaz.
  6. **Lead kutusu:** `/api/leads/{token}` herkese açık tek giriş noktasıdır: yalnız ajansın kendi formu içindir, token veritabanında hash olarak tutulur ve yenilenebilir, istek hızı sınırlıdır, spam tuzağı vardır. Müşteri sitelerinin formları buraya bağlanmaz.
- **İlgili:** ADR-018, ADR-064, ADR-066, `config/moxdop-intel.php`, `app/Services/Intel/*`, `app/Services/Sales/AgencyLeadInbox.php`


## ADR-068 — WordPress Connector v2: sağlık, tek tık panel girişi, onaylı güncelleme

- **Durum:** Accepted (sahip kararı, Faz 9 – "Faz 9'a geç"; yol haritası: "WordPress eklenti v2 (sağlık, tek tık panel girişi, onaylı güncelleme)"; "yeni istisnalar … ayrı ADR ile"; "Karar vermem gereken her şeyi onaylıyorum")
- **Değiştirdiği:** ADR-018'e üçüncü dar istisna (ADR-064'ün yanına). İçerik düzenleme ve yayınlama yasağı aynen sürer.
- **Karar:**
  1. **Sağlık (okuma):** Eklenti 1.3.0 `GET /moxdop/v1/health` ile WordPress/PHP sürümü, bekleyen çekirdek/eklenti/tema güncellemeleri ve WordPress Site Sağlığı özetini verir; MoxDOP günde bir okur (`moxdop:wordpress:health` 06:20).
  2. **Tek tık giriş:** Yalnız site yöneticisi eklenti ayarlarında bir kullanıcı seçerse açılır (varsayılan kapalı). MoxDOP'ta yalnız Admin, imzalı istekle tek kullanımlık, 60 saniyelik bir bağlantı alır; bağlantı yalnız sitenin kendi adresine yönlenebilir; her kullanım `security_audit_events` tablosuna `WORDPRESS_ADMIN_LOGIN` olarak yazılır; eklenti kendi kaydını tutar.
  3. **Onaylı güncelleme:** Yalnız site yöneticisi eklentide açarsa (varsayılan kapalı) ve yalnız WordPress'in kendisinin önerdiği güncelleme (eklenti, tema, çekirdek) — her istekte tek öğe, her birini Admin ayrı onaylar. `external_write_actions` kaydı (`update_apply`), kuyrukta çalışır, sonrası sağlık yeniden okunur. **Geri alınamaz**; ekran önce yedek önerir. `EXTERNAL_WRITES_ENABLED` / kanal anahtarı kapatır.
  4. Yeni eklenti/tema kurma, silme, ayar veya içerik değiştirme yoktur.
- **İlgili:** ADR-018, ADR-064, `connectors/wordpress/moxdop-connector/includes/class-moxdop-connector-management.php`, `app/Services/Integrations/WordPress/WordPressManagementService.php`


## ADR-069 — Aylık rapor v2 kendi tablosunda (`monthly_reports`)

- **Durum:** Accepted (sahip kararı, Faz 9 – "Looker yerine aylık rapor"; "Karar vermem gereken her şeyi onaylıyorum")
- **Değiştirdiği:** Demo döneminden kalan "değer/rapor varlıkları için üretim tablosu yok" korumasını yalnız `monthly_reports` için kaldırır (`ClientValueReportingKnowledgeTest`). `client_value_stories`, `reports`, `report_sections`, `knowledge_articles`, `decision_logs`, `narrative_snapshots` yasağı sürer.
- **Karar:** Aylık rapor v2, marka + ay başına tek satırda dondurulmuş rakamları, düzenlenebilir AI yorumunu, operatör notunu ve yayın durumunu tutar. Değişmez `report_snapshots` (Client Value Story) ayrı kalır; v2 yorum düzenlemeyi gerektirdiği için değişmez anlık görüntüye yazılmaz. Müşteri yalnız yayımlanmış raporu, süreli imzalı bağlantıyla görür.
- **İlgili:** ADR-068, `app/Services/MonthlyReport/*`, `database/migrations/2026_10_04_090000_create_monthly_reports_table.php`


## ADR-070 — WordPress'te onaylı SEO / teknik düzeltme ve sayfa metni güncellemesi

- **Durum:** Accepted (sahip kararı, 2026-10-11: "Fazları sırayla yap". Önerilen üç faz: 1 başlık/açıklama/alt metin/schema; 2 yönlendirme/noindex/canonical/iç bağlantı; 3 sayfa metni ve yeni sayfa. Otomatik yayın yok.)
- **Değiştirdiği:** ADR-018'e dördüncü dar istisna (ADR-064 ve ADR-068'in yanına). ADR-064'ün "mevcut içeriği değiştirmez" kısıtını yalnız aşağıdaki işlemler için kaldırır.
- **Karar:**
  1. **Kapsam (WordPress, MoxDOP Connector ≥ 1.4.0):**
     - SEO başlığı ve meta açıklama: Yoast, Rank Math, SEOPress alanlarına; eklenti yoksa MoxDOP'un kendi alanlarına yazılır.
     - Görsel alt metni.
     - JSON-LD schema: sayfa ya da site geneli.
     - 301 yönlendirme: eklentinin kendi tablosunda.
     - noindex ve canonical.
     - Bir sayfaya tek iç bağlantı eklemek: yalnız metinde zaten geçen ifadeye bağlantı verilir.
     - Sayfa metni güncellemesi: yeni sürüm önce ayrı **taslak kopya** olarak yazılır. Canlı sayfayı ancak ikinci, ayrı onaylanan "Yayına al" isteği değiştirir. WordPress eski sürümü revizyon olarak saklar.
     - Yeni sayfa: yalnız taslak (ADR-064 gibi).
  2. **İki taraflı açma:** Eklentide "SEO fixes" ve "Content updates" ayrı ayrı ve varsayılan kapalıdır. Site yöneticisi açmadan hiçbir istek uygulanmaz. MoxDOP'ta yalnız Admin onaylar. `EXTERNAL_WRITES_ENABLED` / kanal anahtarı hepsini kapatır.
  3. **Kayıt ve geri alma:**
     - Her istek `external_write_actions` satırıdır (`site_fix`, `content_draft`, `content_apply`). Her öneri `site_fix_items` satırıdır.
     - Eklenti her değişikliğin önceki değerini saklar. Geri alma yalnız değer o arada sitede değiştirilmediyse yazar. Değiştirilmişse üzerine yazmaz ve bunu raporlar.
  4. **Öneri kaynağı:**
     - Sorunları kurallar saklanan veriden bulur: genel tarama ve eklenti anlık görüntüsü.
     - Değerleri AI yalnız tıklamayla önerir.
     - Operatör her değeri görür ve düzenleyebilir. Uygulanan her değer "önce / sonra" olarak kalır.
     - AI metni sektör uyum kurallarına göre yazılır. Fiyat, garanti ve yeni bilgi uydurmaz.
  5. **Yapılmayanlar:** Tema/eklenti dosyası düzenleme, kod ekleme, silme, yayınlama (Yayına al dışında), WordPress dışı siteler.
  6. **1.3.0 düzeltmesi:** `/health`, `/login-link` ve `/updates` imzasız yanıt döndürüyordu; MoxDOP bu yanıtları reddettiği için ADR-068 özellikleri gerçek sitede çalışamıyordu. 1.4.0 bu yanıtları da imzalar. `management_min_plugin_version` 1.4.0'dır.
- **İlgili:** ADR-018, ADR-064, ADR-068, `connectors/wordpress/moxdop-connector/includes/class-moxdop-connector-fixes.php`, `app/Services/SiteFixes/*`, `app/Services/ExternalWrites/WordPressFixWriter.php`, `app/Livewire/Operator/Website/SiteFixesPanel.php`

## ADR-071 — MoxDOP Connector kendini güncelleme ve IndexNow bildirimi

- **Durum:** Accepted (sahip kararı, 2026-10-11: "sistemdeki eklentiyi güncellediğimizde eklenti yüklenmişse bir web sitesinde tek tuşla güncelleme yaptırabilmeliyim"; anında yayılım önerilerine "yap").
- **Değiştirdiği:** ADR-068'e ek (onaylı güncelleme). Yeni bir harici yazma türü değil, WordPress Connector'ın **yalnız kendisini** güncellemesi.
- **Karar:**
  1. **Kendini güncelleme (Connector ≥ 1.4.1):**
     - MoxDOP'ta Admin "Eklentiyi güncelle" ya da "Tümünü güncelle" der. Her site ayrı bir `external_write_actions` satırıdır (`connector_update`) ve geri alınamaz.
     - MoxDOP paketi bir kez üretir, SHA-256'sını hesaplar ve 15 dakika geçerli, imzalı bir indirme bağlantısı verir.
     - Eklenti yalnız şu koşullarda kurar: sürüm şu ankinden yeni; bağlantı eşleştiği MoxDOP adresinde; ZIP'in özeti tutuyor; eklenti beklenen klasörde. Kurulumdan sonra eklenti etkin kalır.
     - Eklenti ayarında "Connector updates" seçeneği vardır (varsayılan açık). Site yöneticisi kapatabilir.
     - 1.4.0 ve öncesi bu uç noktayı bilmez: bu siteler bir kez elle güncellenir. Sonraki sürümler tek tıktır.
  2. **IndexNow (Connector ≥ 1.4.1):**
     - Yayındaki bir sayfa değişince ya da onaylı bir düzeltme uygulanınca **sitenin kendisi** api.indexnow.org'a bildirim gönderir (Bing / Yandex), SEO eklentilerinin yaptığı gibi. MoxDOP arama motorlarına kendi adına bir şey göndermez.
     - Anahtar dosyası `/{key}.txt` adresinde sunulur.
     - Seçenek varsayılan açıktır. "Arama motorlarını engelle" açıkken çalışmaz.
  3. **Anında yayılım (yazma değil, okuma):**
     - Eklenti kayıttan hemen sonra olayı gönderir (tek seferlik WP-Cron ve beklemeyen loopback). 5 dakikalık zamanlama yedek olarak kalır.
     - Mutabakat her dakika çalışır. Küçük değişiklik yenilemelerinin ayrı eşzamanlılık hakkı vardır (8). Tam envanter 2 hakkı paylaşır.
     - Onaylı düzeltmeden sonra etkilenen sayfalar hedefli olarak yeniden taranır ve öneri "sitede doğrulandı" ya da "sitede hâlâ görünüyor" olarak işaretlenir.
     - Değişen sayfalar Search Console URL denetiminde öne alınır. Değişiklikten 1–3 gün sonra günlük bir denetim yapılır (salt okuma).
     - Connector'ı olmayan siteler için sitemap `lastmod` saatlik izlenir; yalnız değişen sayfalar taranır.
- **İlgili:** ADR-064, ADR-068, ADR-070, `connectors/wordpress/moxdop-connector/includes/class-moxdop-connector-updater.php`, `class-moxdop-connector-indexnow.php`, `app/Services/Integrations/WordPress/WordPressManagementService.php`, `app/Services/SiteFixes/SiteFixVerification.php`, `app/Services/Website/SitemapChangeWatcher.php`


## ADR-072 — Hizmet Beyni: hizmet bazlı öğrenme, AI hazırlar / insan onaylar, sektör yalnız fren

- **Durum:** Kabul (operatör onayı 2026-10-14, "sırayla tüm fazları yap").
- **Değiştirdiği:** ADR-066'yı genişletir. Sektör örüntüleri kalır; öğrenmenin birimi artık hizmettir.
- **Karar:**
  1. **Öğrenme birimi.** Birim **hizmet × sayfa türü × pazar tipi** kohortudur.
     - Sektör öğrenmeye katılmaz. Yalnız öneriyi süzer ("fren"): uyum paketi metin kuralları, sektöre hiç önerilmeyecek öneri türleri ve isteğe bağlı yasal kapı.
  2. **Kalıcı zincir.** Zincir şudur: hizmet → sayfa boyutunda konu kümesi → hedef URL → Google Ads reklam grubu → Meta reklamı (hizmet + mesaj açısı).
     - Tablolar: mevcut `library_query_clusters` / `library_cluster_targets` genişletildi; yeni `brain_ad_group_clusters` ve `brain_meta_ads`.
  3. **AI hazırlar, insan toplu onaylar, sistem uygular.**
     - Tek kuyruk: `brain_proposals`. İçinde hesap eşleme, sorgu → hizmet, kümeler, küme → sayfa ve Meta sınıflaması var.
     - İstatistik, ölçüm, fren ve uygulama deterministiktir.
     - AI'ın kendi güven beyanı kullanılmaz. Güven sistemden gelir: eşleme ifadesi kapsaması, vektör marjı, AI ile vektörün uyumu.
  4. **Başarı normalize edilir.**
     - Talep payı ve sıraya göre beklenen tıklanma kullanılır.
     - Az veri Bayes küçültmeyle ortalamaya çekilir.
     - Puan kohort içi yüzdeliktir.
  5. **Yöntem iki aşamalıdır:**
     - **Hipotez:** kohortun üstü ile altı arasında belirgin fark olmalı; asgari marka ve sayfa eşiği var.
     - **Kanıtlanmış:** uygulanan önerinin 28 / 56 gün sonraki etkisi, uygulanmayan benzer sayfalarla karşılaştırılır (fark-içinde-fark).
     - Etkisiz yöntem kapatılır.
  6. **Gizlilik.** Başka markanın adı bir yöntemin ya da önerinin yanında görünmez; yalnız sayılar (ADR-066 ile aynı).
  7. **Harici yazma yok.**
     - Beyin yalnız öneri üretir. Uygulama mevcut onaylı yazma yollarıyla yapılır (ADR-064 / 068 / 070).
     - Embedding için `laravel/ai` Embeddings kullanılır (OpenAI → Gemini). Vektörler JSON olarak önbelleklenir; pgvector gerekmez.
- **Açık risk:** RG 12.11.2025 / 33075 Sağlık Tanıtım Yönetmeliği'nin Türkiye'ye yönelik ücretli sağlık tanıtımını kısıtladığı ikincil kaynaklarda bildiriliyor. Hukuk görüşü gelene kadar yasal kapı kapalıdır (`moxdop-brain.legal.health_paid_ads_gate = 0`).
- **İlgili:** `docs/product/SERVICE_BRAIN_BLUEPRINT.md`, `app/Services/Brain/*`, `config/moxdop-brain.php`, ADR-066.


## ADR-073 — İşletme Profili yazması: yorum yanıtı ve gönderi (onaylı, geri alınabilir)

- **Durum:** Kabul (operatör onayı 2026-10-16, "karar vermem gereken her şeyi onaylıyorum").
- **Değiştirdiği:** ADR-064'ün "harici yazma yok" istisna listesine bir kanal ekler. Başka hiçbir yazma eklenmez.
- **Karar:**
  1. **Kapsam.** Yalnız iki işlem:
     - **Yorum yanıtı:** `PUT …/reviews/{id}/reply`. Geri alma önceki yanıtı geri koyar; önceden yanıt yoksa yanıtı siler.
     - **Yerel gönderi (localPosts):** `POST …/localPosts`. Geri alma gönderiyi siler.
     - Çalışma saatleri, kategoriler, hizmetler, fotoğraflar ve işletme bilgileri **değiştirilmez**.
  2. **İzin sınırı kodda.** `GoogleApiClient::writeBusinessProfile` yalnız bu iki uç noktayı ve put/post/delete yöntemlerini kabul eder. Tek çağıran `GbpWriter`'dır.
  3. **Onay ve kayıt.**
     - Her yazma `external_write_actions` satırıdır ve Admin onayıyla kuyruğa girer (`ExternalWriteService::requestReviewReply` / `requestLocalPost`).
     - Satırda gönderilen içerik ve geri alma için gereken kimlikler tutulur.
  4. **İçerik takvimi.** `content_calendar_items` planlanan gönderileri tutar. `moxdop:content:publish-due` (10 dk) yalnız **onaylanmış** ve zamanı gelmiş gönderileri aynı yazma yolundan yayınlar.
  5. **Google Ads kampanya duraklatma / bütçe değişikliği bu ADR'de yoktur.**
     - Denendi ama güvenlik denetimi bu yazmayı engelledi ("gerçek dünyada harcama etkisi olan işlem").
     - `mutateAds` izin listesi ADR-064'teki paylaşılan negatif listelerle sınırlı kalır. Bütçe temposu yalnız okunur ve Portföy sağlığı ekranında uyarı olarak gösterilir.
- **İlgili:** ADR-064, `app/Services/ExternalWrites/GbpWriter.php`, `app/Services/Content/ContentCalendarPublisher.php`, `config/moxdop-external-writes.php` (`gbp`).


## ADR-074 — Lead sonucu işaretleme (CRM değil)

- **Durum:** Kabul (operatör onayı 2026-10-17, "karar vermem gereken her şeyi onaylıyorum").
- **Karar:**
  1. `lead_outcomes` tek tablodur. Her satır (marka, lead_source, lead_ref) başına bir müşteri tarafı lead'dir ve kliniğin bildirdiği sonucu tutar: new | contacted | appointment | sale | junk | unreachable. Ayrıca isteğe bağlı TL değer, not, işaretleyen kişi ve zaman.
  2. MoxDOP müşteri lead'i çekmez (`leads_retrieval` yasak; `/api/leads` yalnız ajansın kendi formu içindir).
     - Lead'ler form aracının ya da Meta Lead Center'ın dışa aktarma dosyasından yüklenir, ya da elle eklenir.
  3. Ad, telefon ve e-posta saklanmaz; yalnız eşleştirme ipucu tutulur (baş harfler ve telefonun son 4 hanesi).
     - Dosyada kimlik sütunu yoksa satır, anahtarlı özetle (HMAC) tanınır.
  4. Hasta, randevu takvimi, satış hattı ve fırsat yoktur.
     - Ölçüler: nitelikli oran (randevu + satış / işaretli lead) ve reklam harcamasına göre nitelikli lead başı maliyet.
  5. Komuta merkezi, 2 günden eski ve sonucu girilmemiş lead'leri marka başına tek öğe olarak gösterir. Aylık rapora, sonuç girilmişse "Lead kalitesi" bölümü eklenir.
- **İlgili:** `app/Services/LeadOutcomes/*`, `app/Livewire/Operator/Portfolio/BrandLeads.php`, `CommercialGrowthIntelligenceTest` (ertelenen CRM tabloları).

## ADR-075 — Müşteri içerik onayı: imzalı, süreli bağlantı (müşteri girişi değil)

- **Durum:** Kabul (operatör onayı 2026-10-17, "karar vermem gereken her şeyi onaylıyorum").
- **Karar:**
  1. Operatör İçerik takviminde bir taslak için **"Müşteri onayına gönder"** der. MoxDOP 14 gün geçerli, imzalı bir bağlantı üretir (`/onay/{id}`).
     - Operatör bağlantıyı kendisi gönderir (WhatsApp / e-posta); MoxDOP otomatik göndermez.
  2. Müşteri sayfada yalnız içeriği görür ve bir kez **Onaylıyorum** ya da **Değişiklik istiyorum** der. Değişiklik isteğinde not zorunludur.
     - Hesap, oturum ve başka marka verisi yoktur.
     - Yeni istek eskisini geçersiz kılar. Süresi dolan bağlantı çalışmaz.
  3. **Müşteri yanıtı hiçbir şeyi yayınlamaz.** Yanıt Komuta merkezine düşer ("Müşteri onayladı / değişiklik istedi"). Yayın onayı yine Admin'dedir (ADR-073).
  4. Bu bir müşteri portalı değildir. Müşteri girişi olmaması ilkesi korunur; aynı model yalnız imzalı aylık rapor bağlantısında zaten vardır.
- **İlgili:** `app/Models/ClientApproval.php`, `app/Http/Controllers/Clients/ClientApprovalController.php`, `tests/Feature/Clients/ClientApprovalTest.php`, ADR-073.

## ADR-076 — WordPress taslağı: uyum kapısı, dil ataması ve çeviri bağlantısı (Polylang), WXR dışa aktarma

- **Durum:** Kabul (içerik dağıtım altyapısı görevi, 2026-09-28; ADR-064 taslak istisnasının içinde kalır).
- **Değiştirdiği:** ADR-064 (2) taslağını genişletir. Yeni bir harici yazma türü eklemez: hâlâ yalnız MoxDOP'un oluşturduğu **taslak** yazı/sayfa vardır; geri alma taslakları çöpe taşır.
- **Karar:**
  1. **Uyum kapısı.** AI'ın yazdığı her sayfa / makale (başlık, SEO başlığı, meta açıklama, odak kelime, özet, adres, metin) markanın sektör paketi kurallarından geçer (`ContentComplianceGate`, kaynak `ai_draft`). Yüksek / orta önemdeki ihlal varken WordPress'e gönderme ve WXR dışa aktarma **reddedilir**. Operatör takılan ifadeleri Türkçe görür; "Yeniden yaz (uyumlu)" AI'a ihlalleri söyleyerek yeniden yazdırır ya da metni kendisi düzenler. Sağlık paketine İngilizce ifadeler eklendi (`claims_en`: best, painless, guarantee, safe, comfortable, fast, price, expert…).
  2. **Zengin taslak (Connector ≥ 1.5.0).** `/drafts` artık slug, özet, tarih, kategori / etiket (adla; yoksa oluşturulur), Yoast / Rank Math / SEOPress SEO başlığı, açıklama ve odak kelime, Polylang dili (`language`) ve çevirisi olduğu yazı (`translation_of`) alır. Eski yük (title, content_html, post_type, excerpt, reference) aynen çalışır; eski eklenti ek alanları yok sayar. Referansla idempotent kalır.
  3. **Zamanlama.** Varsayılan her zaman `draft`. `future` (WordPress'in seçilen tarihte yayınlaması) yalnız operatör ileri bir tarih seçtiyse **ve** site yöneticisi eklentide "Scheduled drafts" seçeneğini açtıysa olur (varsayılan kapalı). Zamanlanmış MoxDOP yazısı da taslak gibi çöpe taşınabilir.
  4. **Polylang.** Eklenti etkinse dili atar (`pll_set_post_language`), çeviriyi mevcut gruba ekler (`pll_save_post_translations`, eski bağlar korunur), kategori için o dildeki terimi kullanır ya da çeviri terimi oluşturup kaynak terime bağlar (`pll_save_term_translations`). Polylang yoksa dil alanları sessizce yok sayılır. Site anlık görüntüsü ve `/status` sitenin dillerini (slug, ad, locale, varsayılan, ana sayfa) verir.
  5. **Çok dilli gönderim.** `ContentDraftPublisher::publish()` kaynak dili önce, çevirileri sonra `translation_of` ile gönderir; tek `external_write_actions` satırı (`article_drafts`), tek Admin onayı, tek geri alma (önce çeviriler, sonra kaynak çöpe). Çeviri üretimi AI'dır (`content.localize`, bütçe / sağlayıcı yönlendirmesi diğer rotalar gibi): birebir çeviri değil yerelleştirme; iç bağlantılar bilinen hedef dil sayfasına, bilinmiyorsa dilin ana sayfasına çevrilir; sonuç yine uyum kapısından geçer.
  6. **WXR dışa aktarma.** `WxrExporter` WordPress eXtended RSS 1.2 dosyası üretir (taslak durumunda; kategori nicename; Yoast + Rank Math alanları). WordPress içe aktarıcı Polylang bağlarını kaybettiği için her öğe `_moxdop_translation_key` ve `_moxdop_language` taşır; Connector kuruluysa **Araçlar › MoxDOP Polylang** önce kuru çalıştırma tablosu gösterir, site yöneticisi onaylayınca dilleri atar ve çevirileri bağlar (yalnız `manage_options`, tekrar çalıştırmak bağlı grupları değiştirmez). İndirme yalnız Admin'dir ve ihlalli makaleyi reddeder.
- **İlgili:** ADR-064, ADR-070, ADR-071, `app/Services/ContentDelivery/*`, `app/Services/ExternalWrites/WordPressDraftWriter.php`, `app/Ai/Agents/Content/ContentLocalizerAgent.php`, `connectors/wordpress/moxdop-connector/includes/class-moxdop-connector-drafts.php`, `class-moxdop-connector-translation-pairing.php`, `tests/Feature/ContentDelivery/ContentDeliveryTest.php`.

## ADR-077 — İşletme Profili: kategori ve hizmet ekleme (onaylı, yalnız ekleme, geri alınabilir)

- **Durum:** Kabul (yakup, 2026-10-05: "Ben sisteme kategori ve hizmet listesi gireceğim. AI onu eklenebilecek şekilde hazırlayacak, gönder tıkladığımda gönderecek").
- **Değiştirdiği:** ADR-073'ün "kategoriler ve hizmetler değiştirilmez" maddesini daraltır: yalnız **ekleme** açılır. Çalışma saatleri, açıklama, fotoğraflar, işletme bilgileri, birincil kategori, mevcut kategori / hizmetlerin silinmesi ya da düzenlenmesi yine Google'da elle yapılır.
- **Karar:**
  1. **Hazırlık (AI, `gbp.profile_plan`).** Operatör İşletme Profili › "Kategori ve hizmetler" sekmesinde listeyi yazar (her satıra bir; "Marka hizmetlerinden doldur" profilde olmayan onaylı hizmetleri ekler). Her kategori satırı Google'ın kategori listesinde aranır (Business Information v1 `categories`, TR / tr). AI satır başına Google kategorisini, hizmet başına ait olduğu kategoriyi ve varsa Google'ın hazır hizmet türünü seçer; yoksa kısa açıklamalı özel hizmet yazar. `GbpProfilePlanner::validate` yalnız aday / profil kategori kimliklerini ve o kategorinin hizmet türü kimliklerini kabul eder (hazır hizmette Google'ın adı geçerlidir), 9 ek kategori sınırını uygular, ad ≤ 120 / açıklama ≤ 300 karakter, iletişim bilgisi ve sektör uyumu (yüksek / orta) ihlali olanı atar; profilde olanı "Profilde var" işaretler. Hazırlık üretim arşivinde (`gbp.profile_plan`) durur; Claude'a devredilebilir (MCP kuyruğu).
  2. **Gönder (Admin).** Yalnız "Eklenecek" satırlar seçilebilir; yeni kategori altındaki hizmet o kategori seçilmeden gönderilmez; düzenlenen açıklama yeniden uyum kontrolünden geçer. `ExternalWriteService::requestProfileUpdate` → `external_write_actions` (`gbp` / `profile_update`).
  3. **Yazma.** `GbpWriter` yazmadan hemen önce profili Google'dan okur, seçilenleri mevcutların **sonuna ekler** (zaten olanı atlar), birincil kategoriyi aynen geri gönderir: `PATCH v1/locations/{id}?updateMask=categories`, sonra `?updateMask=serviceItems`. Hizmet adımı kategori adımından sonra hata verirse satır "Kısmen uygulandı" olur.
  4. **İzin sınırı kodda.** `GoogleApiClient::writeBusinessProfile` PATCH'i yalnız `v1/locations/{id}?updateMask=categories` ve `?updateMask=serviceItems` için kabul eder.
  5. **Geri alma.** Profil yeniden okunur; yalnız bu gönderimle eklenen kategori ve hizmetler çıkarılır, arada Google'da yapılan değişiklikler kalır.
- **İlgili:** ADR-073, `app/Services/Gbp/GbpProfilePlanner.php`, `app/Services/Gbp/GbpCategoryCatalog.php`, `app/Services/ExternalWrites/GbpWriter.php`, `app/Ai/Agents/GbpProfilePlanAgent.php`, `tests/Feature/Gbp/GbpProfilePlanTest.php`.

## ADR-078 — İşletme Profili: otomatik 30 günlük gönderi planı (aylık toplu onay)

- **Durum:** Kabul (yakup, 2026-10-06: "Aylık toplu onay … Mantıklı olan bu. … marka başına 1 gönderi değil, markalara eklenmiş tüm işletmelerin kaydı başına günlük 1 gönderi. Sıralayla 30 günlük hazırlansın."; içerik sitenin blog / hizmet sayfalarından; elle ek gönderi de yapılabilir).
- **Genişlettiği:** ADR-073'ün Admin onaylı gönderisi. Yazma yolu aynıdır (`ExternalWriteService::requestLocalPost` → `GbpWriter`, `external_write_actions` `gbp` / `local_post`, geri alınabilir); yeni olan, onayın gönderi başına tıklama yerine Admin'in 30 günlük planı **toplu onaylaması** ve yayının o günün saatinde kendiliğinden yapılmasıdır. Başka yazma eklenmez.
- **Karar:**
  1. **Plan (kural, AI yok).** Operasyonel markaya bağlı her İşletme Profili için yarından itibaren 30 gün, günde bir gönderi (`gbp_post_queue`). Her sabah 05:37 planı 23 günün altına düşenler doldurulur. Kaynak markanın web sitesindeki sayfalardır: dizine açık, ≥ 150 kelime, Türkçe (dil alanı boş ya da `tr`, /en/ gibi yol öneki yok), kategori hizmet / lokasyon / blog. Sayfa × açı (tanım, kimler için, süreç, soru, bakım, bölge, özet, ipucu) 180 gün tekrar etmez; aynı sayfa 21 gün içinde yeniden kullanılmaz; markanın diğer işletmesi aynı sayfa-açıyı 14 gün içinde kullanmaz. Sıra: yeni / güncellenmiş sayfalar, sonra 2 hizmet 1 diğer.
  2. **Metin (AI, `gbp.post_queue`).** 10'arlı gruplar; yalnız sayfadaki bilgiden 500–1000 karakter, iletişim bilgisi / hashtag / üstünlük iddiası / vaat yok; Claude MCP kuyruğuna devredilebilir. Her metin kural kontrolünden geçer (uzunluk, telefon / e-posta / bağlantı / hashtag, sektör uyumu yüksek / orta, son metinlere benzerlik ≤ 0,5); geçmeyen atılır, o gün boş kalır. Görsel sayfanın WordPress öne çıkan görselidir (https jpg / png), AI görsel üretilmez. Düğme sayfa bağlantısıyla "Daha fazla bilgi" / "Randevu"; "Ara" bağlantısız.
  3. **Onay (Admin).** "İşletme gönderileri" ekranında tüm planı ya da bir işletmeyi tek tıkla onaylar; tek gönderiyi düzenler (yeniden kontrol), atlar ya da onaylar. Onaylanmamış taslak günü geçince düşer.
  4. **Yayın.** 5 dakikada bir: günü ve saati (10:00 + işletmeye göre birkaç dakika) gelen onaylı gönderi önce kilitlenir, sonra son kontrol: marka operasyonel mi, sayfa hâlâ var ve dizine açık mı, metin uyumlu mu, o gün elle gönderi yapılmış mı (elle gönderi kazanır). Geçmezse "Atlandı" + neden; hata verirse "Yayınlanamadı" + "Tekrar dene".
- **İlgili:** ADR-073, `app/Services/Gbp/GbpPostQueue.php`, `app/Jobs/Gbp/FillGbpPostQueueJob.php`, `app/Livewire/Operator/Gbp/PostPlanPage.php`, `app/Ai/Agents/GbpPostQueueAgent.php`, `tests/Feature/Gbp/GbpPostQueueTest.php`.

## ADR-079 — İşletme profilleri masası: açıklama, özel gün saatleri, web sitesi bağlantısı, fotoğraf ve şube sayfası

- **Durum:** Kabul (yakup, 2026-10-06: "sırayla hepsini yap. Eksiksiz yap." Şube sayfaları, açıklama ve sezon / özel gün saatleri, fotoğraflar, yorum akışı, ölçüm).
- **Genişlettiği:** ADR-073 (Admin onaylı İşletme Profili yazması) ve ADR-064 / ADR-070 / ADR-076 (WordPress taslağı ve onaylı SEO düzeltmesi). Yazma yolu aynıdır: `ExternalWriteService` → `external_write_actions` (kayıtlı, Admin, iş kuyruğunda, geri alınabilir). Yeni olan Google yazmaları: `gbp` / `profile_fields` (açıklama, özel gün saatleri, web sitesi bağlantısı) ve `gbp` / `media_upload` (fotoğraf). Başka yazma eklenmez.
- **Karar:**
  1. **Açıklama.** AI önerisi (`gbp.description`, mevcut İşletme Profili önerisi) ya da Admin'in yazdığı metin; 100–750 karakter, telefon / e-posta / bağlantı yok, sektör uyum kuralı. Tek profil ya da kapsamdaki tüm hazır öneriler gönderilir; gönderilen öneri "uygulandı" olur. Geri alma önceki metni yazar (Google'da sonradan değişmişse dokunmaz).
  2. **Özel gün saatleri.** Önümüzdeki 120 günün resmî tatilleri; her tarih için kapalı / saat / değiştirme. Yalnız gönderilen tarihler değişir, diğer özel günler ve haftalık saatler korunur. Tarih bugünden sonra ve 400 gün içinde olmalı. Geri alma o tarihlerin önceki halini yazar.
  3. **Web sitesi bağlantısı.** Profilin web sitesi bağlantısı markanın kendi sitesindeki bir https sayfaya (şube sayfası) çevrilir; UTM eklenir (`utm_source=google&utm_medium=organic&utm_campaign=isletme-profili`). Başka alan adı reddedilir. Geri alınabilir.
  4. **Şube sayfası.** Şubesi için sayfası olmayan profile AI (`gbp.branch_page`, Claude kuyruğuna devredilebilir) yalnız profil ve site verisinden sayfa metni yazar (giriş, hizmetler, ulaşım, SSS; iletişim bilgisi yok, bağlantılar yalnız markanın hizmet sayfaları). Adres, telefon, saatler, harita bağlantısı ve yerel işletme işaretlemesi (JSON-LD: Dentist / MedicalClinic / LocalBusiness) kuralla profilden gelir. Admin okur / düzenler, WordPress'e **taslak sayfa** gönderir (ADR-064/076 yolu); taslak oluşunca işaretleme aynı onayla ADR-070 şema düzeltmesiyle eklenir. Yayınlamak WordPress'te operatörün işidir; yayınlanınca "Profili bu sayfaya bağla" (madde 3). Sitede şube sayfası zaten varsa bulunur ve aynı şekilde bağlanır / işaretlenir.
  5. **Fotoğraf.** Markanın WordPress ortamındaki JPG / PNG görseller (kenar ≥ 480 px, ≤ 5 MB; hizmet sayfası görselleri önce) ya da MoxDOP'a yüklenen şube fotoğrafı (genel depoda https adresiyle); Google dosyayı adresinden alır. Bir fotoğraf bir profile bir kez gider; başka şubede kullanılan işaretlenir. Marka için tek tık: son 30 günde fotoğrafı olmayan her profile kullanılmamış en iyi site görseli. Geri alma fotoğrafı profilden siler. AI görsel üretilmez.
  6. **Yorumlar ve ölçüm (yazma yok).** Bütün profillerin yanıtsız yorumları tek listede, AI taslağı ile; gönderim ADR-073 yanıt yazmasıdır. Yorum isteme kiti: Google yorum bağlantısı, QR, kopyalanacak mesaj, yazdırılabilir kart. "Durum ve ölçüm": son tam ayın görüntülenme / arama / yol tarifi / web tıklaması (önceki ay ve geçen yılla), altı kontrol (şube sayfası, açıklama, özel gün saatleri, fotoğraf, yorum, gönderi planı), arama terimleri ve o ay MoxDOP'un yaptıkları.
- **İlgili:** `app/Services/Gbp/Desk/*`, `app/Livewire/Operator/Gbp/Desk/*`, `app/Services/ExternalWrites/GbpWriter.php`, `app/Services/ExternalWrites/ExternalWriteService.php` (`requestProfileFields`, `requestPhoto`), `app/Ai/Agents/GbpBranchPageAgent.php`, `gbp_branch_pages`, `gbp_photos`, `tests/Feature/Gbp/GbpDeskTest.php`.

## ADR-080 — İşletme Profili: haftalık saatler, telefon, birincil kategori, özellikler, randevu bağlantısı ve video (onaylı, geri alınabilir)

- **Durum:** Kabul (yakup, 2026-10-08 21:41Z: "Dataforseo hariç diğerlerini onaylıyorum. Tekli veya toplu onayıma sunulsun ben onaylayınca yapılsın." ve 22:51Z: "İşletme Profili ve Google Ads yazma yetkilerini onaylıyorum.").
- **Genişlettiği:** ADR-073 / ADR-077 / ADR-079. Yazma yolu aynıdır: `ExternalWriteService::requestProfileFields` → `gbp` / `profile_fields` (kayıtlı, Admin, iş kuyruğunda, geri alınabilir) ve `requestVideo` → `gbp` / `media_upload` (`mediaFormat: VIDEO`). ADR-077'deki "birincil kategori değişmez" kuralını bu ADR kaldırır.
- **Karar:**
  1. **Haftalık saatler** (`regularHours`): gün başına bir açılış / kapanış; kapanış açılıştan önceyse ertesi gün, gece yarısı 24:00. Geri alma, Google'daki saatler hâlâ MoxDOP'un yazdığıysa öncekini yazar.
  2. **Telefon** (`phoneNumbers.primaryPhone`): 10–15 rakam; ek numaralar korunur. Geri alma aynı koşulla öncekini yazar.
  3. **Birincil kategori** (`categories`): yalnız Google kategori listesinden (`categories/gcid:…`); eski birincil ek kategori olarak kalır (yer varsa), hizmetler silinmez. Geri alma eski birincil ve ek kategorileri yazar.
  4. **Özellikler** (`v1/locations/{id}/attributes?attributeMask=…`): yalnız Google'ın o profil için sunduğu evet / hayır özellikleri, yalnız gönderilenler (en çok 40). Geri alma, hâlâ MoxDOP'un değerini taşıyanları önceki değerine döndürür; önce boş olanları temizler.
  5. **Randevu bağlantısı** (Place Actions `placeActionLinks`, `APPOINTMENT`): https adres eklenir, var olan bağlantılar korunur; geri alma eklenen bağlantıyı siler.
  6. **Video**: https MP4 / MOV adresinden; geri alma videoyu siler. AI video / görsel üretilmez.
  7. **Hazırlık otomatik, gönderim onaylı.** Gece hazırlığı (`moxdop:repair:prepare`) markanın kendi verisinden doldurulabilenleri İşletme Profili önerisi (`gbp_profile_fields`) olarak hazırlar: saati olmayan profile markanın diğer şubelerinin çoğunun saatleri, web sitesi bağlantısı olmayana markanın sitesi, randevu bağlantısı olmayana sitedeki randevu sayfası. Telefon, kategori ve özellikler tahmin edilmez. Öneriler Onarım masasında (orta risk, tekli / toplu onay) ve "Açıklama ve saatler › Bilgiler"de bekler. Ad ve adres hiçbir zaman değiştirilmez.
- **İzin listesi:** `GoogleApiClient::writeBusinessProfile` yalnız bu hedeflere izin verir; başka alan (ör. `title`, `storefrontAddress`) reddedilir.
- **İlgili:** `app/Services/ExternalWrites/GbpWriter.php`, `app/Services/Gbp/Desk/ProfileInfo.php`, `app/Livewire/Operator/Gbp/Desk/ProfileFieldsPage.php`, `app/Services/Repair/RepairDesk.php`, `tests/Feature/Gbp/GbpProfileInfoTest.php`.

## ADR-081 — Google Ads: onaylı ayar değişiklikleri (ağ, konum seçeneği, otomatik etiketleme, bütçe, anahtar kelime durdurma)

- **Durum:** Kabul (yakup, 2026-10-08 21:41Z: "Dataforseo hariç diğerlerini onaylıyorum… ben onaylayınca yapılsın" ve 22:51Z: "İşletme Profili ve Google Ads yazma yetkilerini onaylıyorum."). 2026-10-03'teki "reklam hesabına doğrudan dokunma, yalnız öner" kuralının yerini alır: hiçbir şey yakup'un tekli ya da toplu onayı olmadan yazılmaz.
- **Genişlettiği:** ADR-064 (paylaşılan negatif listesi). Yazma yolu aynıdır: `ExternalWriteService::requestAdsChange` → `google_ads` / `ads_change` (kayıtlı, Admin, iş kuyruğunda, geri alınabilir).
- **Karar:**
  1. **Yazılabilen alanlar** (`GoogleApiClient::mutateAdsSettings`, yalnız `update`, alan başına bir işlem): kampanyanın Arama ağı iş ortakları ve Görüntülü Reklam Ağı ayarı, konum seçeneği (`PRESENCE` / `PRESENCE_OR_INTEREST`), kampanya bütçesi tutarı, anahtar kelime durumu (`PAUSED` / `ENABLED`), hesabın otomatik etiketlemesi. Oluşturma, silme, teklif stratejisi, birincil dönüşüm, konum hedefi ve reklam metni yazılmaz.
  2. **Güvenlik:** yazmadan hemen önce canlı değer okunur; hazırlandığı değerden farklıysa yazma durur ve satır gerekçesiyle masaya döner. Google önce `validateOnly` ile denetler. Bütçe bir seferde en çok %30 değişir (öneri %20). Anahtar kelime silinmez, durdurulur.
  3. **Hazırlık otomatik** (`moxdop:repair:audit`, 01:40, yalnız okuma): Arama kampanyasında iş ortakları / Görüntülü ağ açık → kapat (düşük risk); Arama / PMax'te "ilgilenenler" → "bölgede bulunanlar" (düşük); otomatik etiketleme kapalı → aç (düşük); hesap 30 günde en az 5 dönüşüm kaydediyorsa: bütçe yüzünden gösterimlerin ≥ %20'sini kaybeden ve dönüşüm maliyeti hesap ortalamasının altında olan kampanyaya bütçe +%20 (orta; paylaşılan bütçe hariç), hesap dönüşüm maliyetinin iki katından fazla harcayıp dönüşüm getirmeyen anahtar kelimeyi durdur (orta).
  4. **Onay:** Onarım masasında tekli ya da toplu ("Google Ads ayarı"); Google Ads ekranındaki Yapılacaklar'da "Onayla" da aynı yazmayı yapar. Başarılı yazma satırı "uygulandı" yapar; geri alma, alan hâlâ MoxDOP'un yazdığı değerdeyse önceki değeri yazar.
- **İlgili:** `app/Services/ExternalWrites/GoogleAdsChangeWriter.php`, `app/Services/GoogleAds/GoogleAdsChanges.php`, `app/Services/Repair/RepairDesk.php`, `tests/Feature/GoogleAds/GoogleAdsChangesTest.php`.

## ADR-082 — WordPress: MoxDOP yazısının tarihi ve öne çıkan görseli (onaylı, geri alınabilir)

- **Durum:** Kabul (yakup, 2026-10-12: "Yayındakilerin tarihini de değiştirebileyim… Yazı için web sitesinde en uygun görsel bulunup seçilsin" ve "Diğer önerilerinle birlikte bunları da yap.").
- **Genişlettiği:** ADR-064 / ADR-076 (WordPress taslağı). Yazma yolu aynıdır: `ExternalWriteService::requestPostDate` → `wordpress` / `post_date` (kayıtlı, Admin tıklaması, iş kuyruğunda, geri alınabilir).
- **Karar:**
  1. **Yalnız MoxDOP'un yaptığı yazılar** (`_moxdop_created`): sitenin başka hiçbir yazısının tarihi ve durumu değişmez. Eklenti 1.14.0 (`/posts/status`, `/posts/{id}/date`).
  2. **Taslak:** "Yayın tarihi planla" taslağı ileri bir tarihe zamanlar; WordPress o tarihte kendisi yayınlar (makalenin bütün dilleri birlikte). Sitede "Scheduled drafts" izni açık olmalı.
  3. **Yayındaki yazı:** "Tarihi değiştir" yalnız geçmiş bir tarih verir; sitede "Content updates" izni açık olmalı. Ekran, yalnız tarihi yenilemenin Google sıralamasını yükseltmediğini söyler.
  4. **Geri alma:** her yazının önceki tarihi ve durumu saklanır; geri alma onu yazar (zamanlanmış taslak yeniden taslak olur).
  5. **Görsel:** yazının öne çıkan görseli sitenin kendi medya kütüphanesinden kuralla seçilir (`ArticleImagePicker`: başlık / küme / adres kelimeleri görselin alt metninde, adında, bağlı olduğu sayfada; yoksa en yakın sayfanın görseli). Yükleme ve AI görsel üretimi yok; operatör okuma ekranında değiştirir ya da "görselsiz" seçer. Taslakla birlikte gider (`featured_media_id`).
- **İlgili:** `connectors/wordpress/moxdop-connector/includes/class-moxdop-connector-posts.php`, `app/Services/Site/ContentPosts.php`, `app/Services/Site/ArticleImagePicker.php`, `app/Services/Work/ContentBoard.php`, `tests/Feature/Work/ContentFlowTest.php`.

## ADR-083 — Sosyal medya: Moximu'nun Instagram, Facebook ve LinkedIn hesapları (haftalık onay, saatinde yayın)

- **Durum:** Kabul (yakup, 2026-11-06: "profesyonel sosyal medya firması ne yapar, biz de onu yapalım … mümkün olduğunca her şeyi sen yap, bana sadece onay kalsın; mesajlara bile sen bak" ve "Metricool boşver. Biz yapalım. Başla.").
- **Kapsam:** Ajansın kendi hesapları (instagram.com/moximucom, facebook.com/moximucom, linkedin.com/company/moximu). Müşteri hesapları bu ADR'de yok. Reklam yazması yoktur; Meta reklam bağlantısı (salt okunur) değişmez.
- **Karar:**
  1. **Bağlantı.** Ayrı bir "Sosyal medya" Meta girişi (`SocialMetaConnector`): yayın, mesaj, yorum ve istatistik izinleri bir kerede istenir; yapılandırma kimliği (Facebook Login for Business) `/sosyal › Hesaplar`'dan girilir, yoksa izin listesiyle açılır. Mevcut Meta geri dönüş adresi paylaşılır (yeni yönlendirme adresi eklenmez); geri dönüş kendi başlattığı durumları bu sınıfa verir. Her Facebook Sayfası ve bağlı Instagram işletme hesabı `social_accounts`'a Sayfa anahtarıyla (şifreli) yazılır.
  2. **Plan.** Bir gönderi (`social_posts`: görsel/kaydırmalı/Reels/story, metin, LinkedIn metni, saat) birden çok kanala gider (`social_post_targets`). Görseller genel depoda JPEG olarak tutulur (Instagram yalnız JPEG kabul eder). LinkedIn yalnız LinkedIn metni verilmişse ve story değilse eklenir.
  3. **Onay.** Hiçbir gönderi onaysız gitmez. `/sosyal` haftaları kart kart gösterir; "Haftayı onayla" tek tık, tek gönderi düzenlenir / atlanır / geri alınır. Onaylanmamış taslak saatinden bir gün sonra "Onaylanmadı" olur.
  4. **Yayın.** 5 dakikada bir (`moxdop:social:publish`): Instagram medya kabı → yayın (video işlenirken sonraki turda yoklanır), kaydırmalı 2-10, story; Facebook fotoğraf, çoklu fotoğraf, video, fotoğraf story. Geçici hata 3 kez denenir, kalıcı hata Meta'nın mesajıyla "Yayınlanamadı + Tekrar dene" olur. LinkedIn API erişimi gelene kadar saatinde "kopyala ve aç" olarak ekranda bekler, operatör "Paylaştım" der.
  5. **Claude.** MCP `social-posts` yalnız taslak ekler / düzenler / siler ve planı listeler; onay ve yayın operatördedir.
  6. **Gelen kutusu (2. aşama, 2026-11-06).** 10 dakikada bir (`moxdop:social:inbox`, webhook kurulmaz) Instagram ve Messenger konuşmaları ile son 15 gönderinin yorumları okunur (`social_threads`, `social_messages`; ilk okuma 14 gün geriye). Son söz karşı taraftaysa ve 3 günden yeniyse `social.reply` cevap taslağı yazar (Satış metinleriyle aynı yol: Claude API, ChatGPT, API tutulunca abonelikteki Claude). Spam/alakasız "Cevapsız" olur; hizmet/fiyat sorusu Satış › Adaylar'da kart açar (kaynak Instagram/Facebook). Gönderim yalnız Admin tıkıyla: tek tek "Gönder" ya da "Hepsini gönder". Mesaj cevabı Meta'nın 24 saat penceresinde (`RESPONSE`), yorum cevabı herkese açık alt yorum.
  7. **Yapay zekâ etiketi (2026-12-28).** Sesi ya da görüntüsü yapay zekâ ile üretilen gönderi işaretlenir (`social_posts.ai_label`) ve Instagram'a kendi etiketiyle (`is_ai_generated`) gider. Etiket kabul edilmezse gönderi etiketsiz çıkmaz, başarısız olur. Facebook yeni gönderide etiket almadığı için işaretli gönderi oraya gönderilmez.
- **Videolar (yakup 2026-11-06):** kendi çektiği videoların kurgusunu yakup yapar; Claude yalnız görsellerden hareketli Reels üretir (deterministik kare kare çizim, H.264, sessiz ses izi). Yapay zekâ videosu ileride ayrıca değerlendirilir.
- **Sonraki aşamalar:** istatistik ve rakip takibi (business_discovery), aylık rapor.
- **İlgili:** `app/Services/Social/*`, `app/Livewire/Operator/Social/SocialPage.php`, `app/Mcp/Tools/SocialPosts.php`, `tests/Feature/Social/SocialMediaTest.php`, `tests/Feature/Social/SocialInboxTest.php`, `resources/prompts/social-reply.md`.
