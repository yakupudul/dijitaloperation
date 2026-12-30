=== MoxDOP Website Connector ===
Contributors: moxdop
Tags: moxdop, website, inventory, seo
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.42.3
License: GPLv2 or later

Siteyi MoxDOP'a bağlar; içerik, SEO ve bakım işleri panelden yönetilir.

== Description ==

The connector exposes authenticated snapshots of WordPress/PHP settings,
themes, plugins, update availability, content and public custom post types, media
metadata, taxonomies, Polylang language fields, and allowlisted SEO plugin fields.

Activity records include the acting WordPress user ID/display name, event type and changed field names.
At private/full access, the site administrator may explicitly enable tools that expose user, order, comment and form
data or administer WooCommerce, Elementor, languages and taxonomies. Passwords and media file contents are never exposed.

Since 1.6.0 it can also export the HTML of published public pages that a page-cache plugin already stored on disk,
so MoxDOP reads the site without making WordPress render pages. It only reads existing cache files.

Since 1.39.0 a site can be measured (switched on from MoxDOP): the page reports which page was opened, where the visitor
came from and which contact button was pressed. Form contents and messages are never read. The page keeps the visit in the
browser's own storage, no cookie is set and nothing is shared between sites.

It is not read-only. Its only changing operations are listed under "Remote actions" below; each
one is signed, logged on the site, and can be switched off by the site admin.

== Installation ==

1. Upload and activate the plugin.
2. In MoxDOP, open the Website integration and generate a one-time pairing code.
3. In WordPress, open the MoxDOP menu.
4. Enter the pairing code (the MoxDOP address is filled in).

== Security ==

Requests and responses are signed with HMAC-SHA256, expire after five minutes, and
use one-time nonces. The shared secret is encrypted at rest using Sodium or OpenSSL.

== Activity delivery ==

Content, SEO, maintenance and selected configuration changes are buffered locally.
About a minute after a save, up to 50 events are sent through WP-Cron (saves within that minute share one send),
with signed acknowledgements, deduplication and exponential retry. A 15-minute fallback schedule sends nothing
while the outbox is empty, except a heartbeat every 6 hours. Low traffic can delay WP-Cron; configure a host cron
for reliable timing. The local outbox retains up to 10,000 events and reports coverage gaps.
No historical activity is invented. Existing pairing survives plugin updates.
Incremental snapshot requests accept up to 50 object IDs and echo the accepted scope.
Daily inventory reconciliation complements activity delivery.

== Remote actions ==

* Drafts: create a draft (post_status=draft) and trash drafts that MoxDOP created. Publishing and editing existing
  content are not possible. On by default; disable with the option `moxdop_connector_allow_drafts` = 0 or the
  `moxdop_connector_allow_drafts` filter. Since 1.5.0 a draft can carry slug, excerpt, date, categories and tags
  (by name, created when missing), SEO title / description / focus keyword (Yoast, Rank Math, SEOPress or the
  connector's own fields), a Polylang language and the post it translates (the translation group is merged, and
  categories use or create the term of that language). Without Polylang the language fields are ignored.
* Scheduled drafts: when the site admin enables "Scheduled drafts" (`moxdop_connector_allow_schedule`, off by default)
  and the operator picked a future date, the draft is saved as scheduled. Otherwise it stays a draft.
* Tools > MoxDOP Polylang: after importing a MoxDOP export (WXR) file, links the imported language versions as
  Polylang translations using the `_moxdop_translation_key` / `_moxdop_language` fields. Shows a dry run first;
  admin only; running it again changes nothing already linked.
* One-click login: a single-use link valid for 60 seconds that signs in as the WordPress user the site admin chose
  in Settings > MoxDOP Connector. Off until a user is chosen (`moxdop_connector_login_user`).
* Approved updates: apply one WordPress-offered core, plugin or theme update per request, after an admin approves it
  in MoxDOP. Off by default; enable with the option `moxdop_connector_allow_updates` = 1 or the
  `moxdop_connector_allow_updates` filter. Updates are not rolled back automatically.
* Connector updates: MoxDOP can update this plugin only, only to a newer version, only from a ZIP on the paired
  MoxDOP host whose SHA-256 matches, after an admin approves it. On by default; disable with the option
  `moxdop_connector_allow_self_update` = 0 or the `moxdop_connector_allow_self_update` filter.
* IndexNow: after a published page changes, the site tells Bing / Yandex (api.indexnow.org). The key file is served
  at /{key}.txt. On by default, off while search engines are discouraged; option `moxdop_connector_indexnow`.

* Site building: when the site admin enables "Site building" (`moxdop_connector_allow_build`, off by default),
  `GET /build` describes the site (ACF, Elementor, post types, field groups, templates, menus, settings) and
  `POST /build` applies up to 25 operations: ACF export import (field groups, post types, taxonomies, options pages),
  pages / posts / custom posts (created or updated by `ref`, also published, with ACF values, Elementor data,
  featured image, terms and SEO title / description), Elementor library templates with display conditions (Pro),
  media from an https URL or base64, navigation menus with a theme location, and site title, tagline, front page,
  posts page, permalinks and Elementor post types. The builder never edits theme or plugin files (theme files go through the full-level theme tools, 1.34.0). Every operation that
  changed something returns a `change_id`; `POST /build/undo` puts it back (restores the previous fields, meta, terms,
  menu items, settings or ACF item, and trashes what was made), refusing values changed on the site since unless forced.

Every remote action is written to the site's MoxDOP management log.

== Changelog ==

= 1.42.3 =
* A scheduled post whose time has passed opens within 15 minutes even when WordPress has lost its scheduled event, with the date it was given. A scheduled post that has no event gets it back. Before, such a post stayed scheduled and nobody was told. A post that has waited for more than a week stays scheduled and is only listed.

= 1.42.2 =
* Writing theme files over the connection no longer empties PHP's code cache for the whole site; only the files that changed are read again. Before, every page was slow until the change and its site check had finished, and a busy site could answer 503 for a minute or more.
* The log entry and the undo number of a theme change are saved before the first file is written, so a change the server cuts off halfway can still be seen and undone.

= 1.42.1 =
* Pairing: a failed try says why (the code expired or was used, it belongs to another site, the site address is not https, the site cannot reach MoxDOP) instead of always asking to check the address and the code. The MoxDOP address is filled in.
* A new WordPress whose permalinks are still "Düz" can be paired; before, MoxDOP refused every code from such a site.

= 1.42.0 =
* Analiz: a third side, Google Harita. Calls, directions, website clicks and views of the business's Google profiles in the chosen days, profile by profile, with the weekdays, the searches they were shown for and the reviews. The site's own measurement cannot see these.
* Days chosen before the measurement began say so instead of showing zero.

= 1.41.0 =
* Analiz: a calendar instead of four fixed periods. Ready choices (today, yesterday, 7 days, 28 days, this month, last month, 3 months, 12 months, all) or any two days, with the days it is compared with. Days before the measurement began are left out.
* Fixed: the period buttons in the site's own menu always showed this month.

= 1.40.0 =
* Analiz: a second view, Ziyaretler. How many visits, how long they stayed, how many left after one page, from which source, campaign and device, which pages were read, on which day and hour, and how many had been here before.

= 1.39.0 =
* Analiz: the site measures its own visits and contacts (WhatsApp, phone, form) and the MoxDOP menu shows who reached the business, from where, over which page and how. A small script on the page reports straight to MoxDOP, so the hosting carries no load and cached pages are measured too. Bots and people who edit the site are not counted. Links and WhatsApp messages are never changed. MoxDOP switches it on and off per site.

= 1.38.2 =
* Short one-sentence plugin description in the plugin list.

= 1.38.1 =
* Akıllı tarih: the "geçmiş tarih yanıltabilir" warning comes only for a real amount (number + currency) or a real offer ("%20 indirim", "son gün", "kampanya süresince"); a post that only talks about prices or campaigns (a guide to the advertising rules) no longer gets it.

= 1.38.0 =
* Ready SEOPress setup (apply_setup name "seopress", setup_guide seo picks it when SEOPress is the SEO plugin): title separator and title / description templates filled only where empty, organisation schema (name, logo, type), author and date archives off, attachment pages redirected to their post, XML site map with images, ?replytocom removed; with SEOPress Pro the "404 → home page" redirect is switched off and the local business type is set when given. Never writes a noindex. Site-checked, put back when the site broke, undoable as one change.
* SEOPress site map index: each single-page child map gets the newest publish or edit date of its post type (SEOPress caches the index for 12 hours and reads only the edit date, so bulk rewrites and scheduled posts did not move it).
* plugin_settings no longer hides option values whose name contains "author".

= 1.37.0 =
* Speed recipe ("Hız turu"): new site fix type `speed` switches parts that trim what visitors download without touching design, content, theme or plugin files: emoji / head links off, jQuery Migrate off, BetterDocs editor files off, first images not lazy-loaded, uploaded JPG / PNG served as WebP copies made next to them, Google Tag Manager and Clarity started after load, BetterDocs sidebars capped, Elementor Google Fonts served locally. Caches are emptied and the home page is checked; a broken page gets the previous setting back. Logged and undoable. /status reports the parts.

= 1.36.0 =
* Content snapshot carries each post's Excerpt (Özet) field.
* SEO fixes: new change type `excerpt` writes a post's Excerpt (logged, WordPress revision, undoable like the other fixes).

= 1.35.0 =
* Drafts MoxDOP made say what they are in Posts / Pages: "MoxDOP · Yeni yazı", "MoxDOP · Çeviri (EN)", "MoxDOP · Güncelleme → page" (a new version of a live page) and "MoxDOP · 301 ile birleştirildi"; list views "MoxDOP güncellemeleri" and "MoxDOP yeni yazıları".
* An update copy is never published as a second page: Publish keeps it a draft; the editor offers "Canlı sayfaya uygula" (the live page takes its title and text, undoable from MoxDOP). /content-drafts/apply answers again for a copy already applied.

= 1.34.0 =
* Full level: theme files. list_themes, list_theme_files, read_theme_file; write_theme_files writes, adds and deletes files of any installed theme or makes a new one (PHP syntax-checked first, old files backed up in wp-content/moxdop-backups, undoable, the active theme is site-checked and rolled back when it broke); switch_theme (guarded, undoable); delete_theme (inactive only, confirm="DELETE_THEME", undoable).

= 1.33.0 =
* Site build "theme": installs a theme MoxDOP keeps in its own repository, downloaded only from the paired MoxDOP host behind a short-lived signed link and checked against its SHA-256; activation can be undone (the previous theme comes back).
* Site build media: SVG files are cleaned (no scripts, event handlers, external links or entities) and then accepted for site building.

= 1.32.0 =
* Site check before and after every guarded change: a page that was already broken no longer rolls back the change, so an activation or update can repair a broken site (and the answer says whether it did).
* install_plugin upgrade=true brings an installed WordPress.org plugin to the directory version even when WordPress offers no update; run_update always asks WordPress.org afresh instead of trusting a check up to 12 hours old.
* delete_plugins: deletes inactive plugins (never an active one or the connector), dry run first, confirm="DELETE_PLUGINS".
* delete_users: dry run by default (list and count of who would go), only_roles, and expected_count must match before anything is deleted; at most limit users (default 200, max 500) per call, the answer says how many remain.
* delete_terms: dry run by default; each deleted term is snapshotted and undo_change restores it with its meta, assigned objects and child terms.
* update_terms: rename terms, change slugs, descriptions and parents (undoable); changed URLs are listed for 301 redirects.
* update_product_prices: a product with a sale price is refused unless sale_price is sent (no sale price left in an old currency), the sale price must be lower than the regular price, a variable parent is refused (its variations hold the prices), the active price follows WooCommerce's scheduled-sale rule, simple-product transients are cleared.
* update_elementor_data: the tree shape is validated (id, elType, widgetType, settings, elements), an empty tree needs allow_empty, the page is checked after the write and the old tree returns when it broke; undo also restores the edit mode.
* install_language: also installs the WordPress.org translations of the installed plugins and themes (WooCommerce, Elementor…); the language switch is guarded by a site check; list_languages shows plugin / theme translation files.
* trash_orders undo uses WooCommerce's own untrash when available.

= 1.31.0 =
* Full-access MCP tools for WooCommerce product/variation prices, including direct updates with undo and variable-product resynchronisation.
* Complete Elementor data read/update tools with cache clearing and undo.
* Private user and WooCommerce order listing; guarded bulk user deletion with content reassignment and guarded order trashing.
* Taxonomy term listing and guarded permanent deletion, with default-category and in-use protections.
* WordPress language-pack listing/installation and optional site-language switching.
* Destructive MCP annotations now reflect permanent or bulk-delete operations.

= 1.30.1 =
* Ready Rank Math setup also marks the setup wizard as done: before that Rank Math printed no SEO title, description or schema.

= 1.30.0 =
* Site build: post and elementor_template operations take `language` (a Polylang language slug) and `translation_of` (id or ref of the post they translate), so a second language is built and linked with the same operations.

= 1.29.0 =
* One MoxDOP menu in the admin with tabs (Genel, Gelen sorular, Sorular ve yorumlar, Görünüm ve metinler, Claude / ChatGPT, Yönlendirmeler, Polylang). Old Settings/Tools links redirect.
* Gelen sorular: answer, edit, take off or delete visitor questions in the admin; the answer shows on the site at once, the asker gets an e-mail and MoxDOP is told (qa.answered / qa.hidden).
* Görünüm ve metinler: answerer name, role and photo, every fixed text of the question and review blocks and the asker e-mail, accent colour and font (Elementor kit by default).
* New question and review design: site font instead of the browser serif, eyebrow, highlighted heading word, soft cards, answer box with the answerer.

= 1.28.0 =
* Sorular ve yorumlar (Settings › Sorular ve yorumlar): choose pages, post types and taxonomies; each gets a question page at <page>/sorular/ (a real post, so SEO plugins, sitemaps and Polylang see it; noindex until 3 answered questions).
* Elementor widget "MoxDOP Sizden gelenler" (questions, Google reviews or the rating badge) and shortcodes [moxdop_sorular], [moxdop_yorumlar], [moxdop_yorumlar gorunum="rozet"]. Nothing is inserted into pages automatically.
* Ask form: honeypot, 3-second minimum, 3 questions an hour per visitor, no links. Questions are kept under WordPress › Sorular, mailed to the chosen address through the site's own mail settings and sent to MoxDOP without the visitor's name or contact. The asker sees the question in their own browser until it is answered and gets an e-mail then.
* "İşe yaradı mı?" anonymous votes; the most helpful answers come first.
* MoxDOP sends the published questions and the brand's Google reviews (signed GET/POST /showcase); switching the brand off removes them, removing the plugin removes everything.

= 1.27.0 =
* Claude / ChatGPT connection, "Tam yetki" level: publishing and scheduling (Akıllı tarih days too), trash (undoable, never a permanent delete), the site builder's operations (pages, posts, custom posts, ACF, Elementor pages and templates, media, menus, site and Elementor kit settings), technical SEO (301, noindex, canonical, schema, llms.txt), plugins from the WordPress.org directory only (search, install, activate, deactivate, update), theme and core updates, plugin settings (secrets masked; a few options that could lock the site refused), ready professional setups (Rank Math, Yoast, LiteSpeed Cache, Autoptimize, Cache Enabler), setup guides, cache purge and a site check.
* Site guard: a plugin activation, a setting, a setup or a settings build is followed by a site check; when the home page breaks, the change is put back at once.
* Comments (read, reply, approve / hold / spam) and stored form messages (Flamingo, Elementor Pro) behind their own personal-data switch.
* MoxDOP can use the same tools (signed POST /ai/tool) within the level the site admin chose.

= 1.26.0 =
* Claude / ChatGPT connection (Settings › Claude / ChatGPT, off by default): the site is an MCP server a site admin adds to Claude (custom connector) or ChatGPT (developer mode connector) with one address. Sign-in is OAuth 2.1 with PKCE: only Claude and ChatGPT redirect addresses can register, the admin approves on a wp-admin screen, keys are stored hashed and "Bağlantıyı kes" removes them. Levels: read (posts, pages, SEO fields, media), draft (also new drafts and draft edits) or edit (also SEO title / description, alt texts, internal links and classic / block editor content). Nothing is published or deleted, builder pages are read only, every write is listed on the settings page and can be undone.

= 1.25.0 =
* Akıllı tarih schedules ahead: the editor box always lists the next free Monday, Wednesday and Friday ahead under the free past days ("İleri tarih (zamanlanır)"), not only once the last 60 days are full. The bulk screen has a second mode, "İleriye zamanla", that gives each selected draft a different free publishing day ahead (09:00–11:30); WordPress publishes them on their day. Days are looked up 90 days ahead.

= 1.24.0 =
* 301s never chain: a redirect whose target already redirects is refused, and redirects that pointed at the old address now point at the new one (MoxDOP's list and Rank Math).
* Links follow a 301: published posts (content and Elementor data) that linked the old address link the new one; each post is logged and can be undone on its own.
* JSON-LD is printed with < and > escaped, so a "</script>" inside a schema value can never break the page head.

= 1.23.0 =
* Akıllı tarih: the button works in the classic editor again (sites whose SEO plugin loads the block editor's scripts on classic pages took the block path, saved nothing and left the button disabled). Today is offered only once its publishing hour has come, so at night the box no longer offers "today, 00:49"; a scheduled day ahead always lies in the future.

= 1.22.0 =
* One-click login can open a given admin screen (for example one post's editor) instead of the dashboard: MoxDOP sends a relative wp-admin path with the login request; anything that is not a plain wp-admin path opens the dashboard as before.

= 1.21.0 =
* IndexNow stays off while MoxDOP says the site has no brand (a site only connected to be built gets no SEO service). MoxDOP says it with every answer to the site's ask; waiting IndexNow notices are dropped. Once the site is given a brand, IndexNow works as before.

= 1.20.0 =
* Posts › Bulk actions › "MoxDOP · Akıllı tarihle yayınla": up to 20 selected drafts open a confirmation screen where each gets a different free Monday, Wednesday or Friday (nearest to today first, else scheduled ahead) that can be changed per row; selected translations share their post's day and posts mentioning a year, price or campaign are flagged. One Yayınla click publishes or schedules them with their dates.

= 1.19.0 =
* Post editor box "MoxDOP · Akıllı tarih" (block and classic editor): lists the free Monday, Wednesday and Friday publishing days of the last 60 days, nearest to today first, or the next free ones ahead when none is left, each with a time between 09:00 and 11:30 that differs per post. A day is taken by a published or scheduled post or a dated draft in the same language. The button only fills the editor's own date and presses its own Publish / Schedule; not yet published Polylang translations get the same date. A text mentioning this year, a price or a campaign is flagged before a past date. Off with the `moxdop_connector_smart_date` filter.

= 1.18.0 =
* A site whose host refuses MoxDOP's requests no longer waits for visitors to send its approved work: while MoxDOP says work is still on its way, the site starts its next ask itself right away (a request to its own admin-ajax that it does not wait for, carrying a token only the site knows), so one visit, one open MoxDOP screen or one WP-Cron run sends everything waiting. At most 240 such asks an hour; visits and WP-Cron stay the fallback.

= 1.17.0 =
* Changes reach MoxDOP right away instead of waiting for WP-Cron: after the request that saved something has answered, the site starts a separate request to its own admin-ajax without waiting for it, which sends the change log (at most every 10 seconds). Where the host blocks that, the next admin or visitor page carries a tiny beacon doing the same; WP-Cron stays the fallback.
* An event about a post MoxDOP made carries the post's state (status, date, link), so publishing, scheduling, moving back to draft, trashing or deleting it shows in MoxDOP within seconds.
* Removing a row under Tools › MoxDOP yönlendirmeleri is reported to MoxDOP.

= 1.16.0 =
* When the host refuses MoxDOP's requests and the site fetches its work itself, the site no longer depends on WP-Cron alone (a page cache serves most visits without PHP, so WP-Cron rarely ran): while work comes this way, pages carry a tiny beacon that lets a visit start the ask (at most once a minute for the whole site, after the visitor already has the answer).
* Each ask tells MoxDOP how it started (WP-Cron or a visit), whether WP-Cron is disabled and the last failure the site saw, shown on MoxDOP's connector page.

= 1.15.2 =
* Site building: `elementor_template` takes an optional `id` to take over an existing Elementor template (header, footer, loop item, single, archive) that was not built here; undoable.

= 1.15.1 =
* Site building: GET /build lists the Elementor global colors and fonts with their ids (`elementor_globals`); the `settings` operation writes Elementor Site Settings (`elementor_kit`), undoable.
* Site building: `settings` with `render_preview` (1-4 paths) makes the next GET /build return those pages rendered (gzip + base64 HTML and CSS) for design checks.
* Site building: `post` and `media` take an optional `id` to take over an existing page or image that was not built here; `post` also takes `schema` (JSON-LD for that page's head). Undoable like any build.

= 1.14.0 =
* Drafts (`/drafts`) accept `featured_media_id`: an image already in the site's media library becomes the post's featured image (nothing is uploaded).
* `GET /posts/status?ids=` tells where the posts MoxDOP made stand now: status (draft, future, publish, trash or missing), date, last change, link and featured image.
* `POST /posts/{id}/date` dates a post MoxDOP made after an admin approved it in MoxDOP: a draft is dated, or scheduled when "Scheduled drafts" is on; a published post gets a past date when "Content updates" is on. The previous date and status come back so MoxDOP can undo it. Other posts are refused.

= 1.13.0 =
* For a host that refuses requests from the MoxDOP server: the site asks MoxDOP for its work itself (every 15 minutes, every minute once MoxDOP sends work this way) and runs each request through the connector's own signed REST routes, then returns the signed answer. Nothing changes for sites MoxDOP can reach.

= 1.12.0 =
* Every approved 301 (`redirect`, `merge_redirect`) is kept by the connector only, never written into an SEO plugin, and listed under Tools › MoxDOP yönlendirmeleri (each row can be removed). It is served before the SEO plugins redirect. 301s written into an SEO plugin before 1.12.0 stay there and are still removed by undo; the connector no longer switches SEO plugin redirect modules on.

= 1.11.0 =
* Drafts (`/drafts`) accept `author` (login or e-mail of a user who can write posts: the brand's expert becomes the post author; otherwise the first administrator stays) and `schema` (JSON-LD, for example the article's FAQPage), kept in `_moxdop_schema` and printed in the page head like approved schema fixes.
* `llms_txt` fix (needs "SEO fixes"): the approved llms.txt text is served at `/llms.txt`, unless a real llms.txt file or the llms.txt of Rank Math / Yoast already answers (the status reports which: `llms_txt`). Undo puts the previous text back.

= 1.10.0 =
* Redirects (`merge_redirect` and `redirect`) are written only into the site's SEO plugin: Rank Math, SEOPress Pro (new), Yoast SEO Premium or the Redirection plugin. Rank Math's Redirections module or SEOPress's Redirections feature is switched on when it is off. Without such a plugin the change fails instead of landing in the connector's own list. Redirects already kept in that list move into the SEO plugin (from wp-admin after the update, and before the next redirect request); entries that cannot move keep working. Undo removes the redirect from both places.

= 1.9.0 =
* "301 ile birleştir" (`merge_redirect` in `/fixes`, needs "SEO fixes"): the 301 is written into the site's SEO plugin (Rank Math with its Redirections module, Yoast SEO Premium, or the Redirection plugin; the connector's own redirect list only where none of them can), and the redirected post becomes a draft instead of being deleted. The redirected URL is purged from page caches. Undo removes the redirect and restores the post status. The response says which plugin holds the redirect (`provider`).

= 1.8.0 =
* Site building (`/build`, off until the site admin enables it): describe the site, then import ACF JSON, create or update pages / custom posts with ACF and Elementor data, Elementor templates (header, footer, …) with display conditions, media, menus and basic settings. Everything built carries a `ref`, so a repeated request updates instead of duplicating. Every change can be undone (`/build/undo`).

= 1.7.0 =
* Content export (`/content-export`, read-only): the rendered content of published pages without the theme (Elementor builder content, otherwise the content filters with blocks and WPBakery / Divi shortcodes), with SEO title, description, canonical and language. MoxDOP reads a whole site in a few requests instead of loading every page.

= 1.6.0 =
* Page cache export: a new signed, read-only route `GET moxdop/v1/page-cache?page=&per_page=` (at most 50 per page) returns, for published public URLs, the HTML a page-cache plugin already stored on disk (WP Rocket, WP Super Cache, W3 Total Cache disk-enhanced, WP Fastest Cache, Cache Enabler). Files are only read, gzip-compressed and base64-encoded (about 4 MB per response at most); nothing is rendered. URLs without a cache file come back as `not_cached` and MoxDOP reads those over HTTP.
* LiteSpeed Cache keeps pages in the web server's cache, which PHP cannot read: reported as unsupported.
* The URL list is one paginated query of IDs and slugs (no post content loaded). The export shares the one-at-a-time snapshot lock (429 + Retry-After: 30).
* `/status` reports the detected cache plugin and whether its files are readable (`cache`, capability `page_cache`).

= 1.5.1 =
* Gentle on small shared hosts. A save no longer starts a loopback request: one send is scheduled about a minute later and shared by the saves in that minute.
* The fallback schedule runs every 15 minutes (was 5; existing installs are moved automatically) and makes no request while the outbox is empty, except a heartbeat every 6 hours.
* Table and schedule setup run once per plugin version, not on every request; the outbox size check runs at most once an hour.
* Snapshot pages are capped at 50 items and only one snapshot is built at a time; a concurrent request gets 429 with Retry-After: 30.
* Front-end page views read no extra options (IndexNow key only on its own URL, redirects / schema options autoloaded).

= 1.5.0 =
* Rich drafts: slug, excerpt, date, categories and tags by name, SEO title / description / focus keyword, Polylang language and translation link (merged into the existing group; language-appropriate category terms).
* The site snapshot and status list the Polylang languages (slug, name, locale, default, home URL).
* Optional scheduled drafts (off by default); MoxDOP can trash a scheduled MoxDOP post like a draft.
* Tools > MoxDOP Polylang: link translations after importing a MoxDOP WXR export (dry run, then apply).
* Older MoxDOP payloads keep working unchanged.

= 1.4.1 =
* Activity is sent right after a save (one-off WP-Cron with a non-blocking loopback); the 5-minute schedule stays as the fallback.
* One-click connector update from MoxDOP (hash-checked, newer versions only, can be switched off).
* IndexNow notice for published / changed pages and for pages changed by approved fixes.

= 1.4.0 =
* Optional, admin-approved SEO fixes (ADR-070): SEO title and description (Yoast, Rank Math, SEOPress or the plugin's own fields), image alt text, JSON-LD schema, 301 redirects, noindex / canonical, one internal link per change. Off by default; every change is logged and can be undone while nobody changed it since.
* Optional content updates: a new page version is saved as a draft copy and replaces the live page only after a second approval; WordPress keeps the old version as a revision. Off by default.
* Health, login-link and update responses are now signed like every other response.

= 1.3.0 =
* Added a health endpoint (WordPress / PHP versions, pending updates, Site Health counts).
* Added optional single-use admin login links and admin-approved updates (ADR-068); both off by default.

= 1.2.0 =
* Added signed draft creation and removal of MoxDOP-created drafts (ADR-064). Never publishes.

= 1.1.0 =
* Added signed activity outbox, delivery status and bounded object snapshots.
* Added safe health facts and selected branch/business fields.
* Excluded non-public internal post types such as form entry stores.
