# Audit for version 1.4.7 (calculator footnote, Markdown import, templates)

Add this section to the end of the AUDIT.md delivered with 1.4.6.

| Item | Before (1.4.6) | After (1.4.7) |
|---|---|---|
| Calculator footnote | Fixed calculation note only | Meta `fxt_cost_footnote` (field type `richtext` with `basic`: p, br, a, strong, em; `Fields::clean_rich( $html, true )`), box `fxt-cost-footnote`; `fxt_core_cost_footnote()`; `.cost-calc__footnote` right after the calculator's `.table-scroll` |
| Markdown | None | `includes/class-markdown.php` (converter, no dependency: Markdown to a tree of core blocks) and `includes/class-markdown-import.php` (REST `POST fxt/v1/markdown` with per-post `edit_post` check, editor assets, template download through `admin-post.php?action=fxt_markdown_template` with nonce, page Broker Reviews > Markdown import) |
| Editor | None | `assets/js/markdown-import.js` (PluginDocumentSettingPanel + Modal: file or paste, Append / Replace, BlockPreview, confirmation), `assets/css/markdown-import.css`; blocks created with `wp.blocks.createBlock`, inserted with `insertBlocks` / `replaceBlocks` (undoable; saved with the post) |
| Templates | None | `templates/markdown/broker-review-template.md`, `templates/markdown/test-evidence-template.md` |
| Lists in the editor | Bullets and numbers only inside `.prose` (site) | Same rules for `.editor-styles-wrapper` (editor, block previews) |
| Textarea fields | Stored with the line endings the browser sent (CRLF) | Line endings normalised to LF |
| Admin init | `term_schemas()` built at plugin load (translations loaded too early) | Taxonomy names only at load |

No data migration. Imports change `post_content` only; the importer never writes post meta or post settings. Demo: calculator footnotes for Exness and IC Markets (sample data).

# Audit for version 1.4.8 (multiple source labels, Affiliate CTA block, instrument evidence dialog)

| Item | Before (1.4.7) | After (1.4.8) |
|---|---|---|
| Source label block | One label: `kind`, `text`, `url`, `newTab` + `prefix`, `note`, `visibility` | + `labels[]` (kind incl. `custom`, name, url, newTab, before, after, hidden); `fxt_core_source_block_labels()` reads old blocks as one label; `fxt_core_source_block_tag()` (http/https/mailto only, `rel="noopener noreferrer"` in a new tab); editor list with add / remove / reorder; `fxt_core_label_markup()` accepts the custom kind |
| Affiliate CTA | Hero button only | Block `fxt/affiliate-cta` (label, brokerId, style, justify, newTab), link from `fxt_affiliate_url` only, `rel="sponsored nofollow"`, nothing without a URL; Markdown `[[affiliate-cta]]` (Broker Reviews) |
| Spread evidence data | Images per session | Images per instrument (`sessions[].instruments[].images`); `sessions[].images` kept as unassigned (admin only, field option `hide_empty`, `assign`; "Assign to" in admin.js); 1.4.4 rows give their images to their instrument |
| Spread evidence view | Thumbnails under each session | Column "Evidence" after Instrument, `View evidence (n)` with the images as JSON (no image loaded with the page); dialog in `assets/js/evidence-gallery.js` (`fxt-core-evidence-gallery`), styles `.evidence-gallery*` in pages.css |
| Markdown import entry points | Sidebar panel | + list row action, admin page record picker (`?fxt-md-import=1` opens the dialog), header button (PluginSidebar, pinned once), ⋮ menu item |
| Demo | No images | Generated sample PNGs (GD) for spread instruments, marker `_fxt_demo_key = image:*`, removed with the demo; Exness sample Affiliate URL; Source label block with two labels; Affiliate CTA block in every review |

Migration: none needed at save time. Unknown relationships are never guessed: session images stay unassigned until an editor assigns them.

# Audit for version 1.4.9 (no country on evidence pages, no default country, content export / import)

| Item | Before (1.4.8) | After (1.4.9) |
|---|---|---|
| Evidence page meta | Meta strip + chips "Other test countries for {broker}" | Chips removed from `views/evidence/meta.php`; data in admin untouched |
| Current country | `?country` > cookie > setting `default_market` (default VN) | `?country` > cookie > none (`Repository::current_market()` returns `''`); setting field `default_market` removed (`default_market()` kept, unused); importer no longer writes it |
| No country | Not possible | `eligibility()` / `availability()` return `none`; `country_context()` returns the prompt (`none_heading`, `none_message`, `none_button`); views `broker/country-context.php`, `broker/quick-facts.php`, `blocks/compare.php`, `blocks/country-brokers.php` show a "Select your country" button (`data-open-country`); `fxt_core_badge()` prints nothing for `none`; header chip `.country-chip.is-empty` with `data-empty-label`, `country.js` toggles it |
| Status after selection | Message only | `status_label` (`status_accepting`, `status_restricted`, `status_unknown`, editable) shown as `.country-context__status .badge` |
| Settings > Review page | Country context texts | + 6 fields: no-country heading, message, button; three status labels (defaults in `Schema::default_country_context()`) |
| Content export / import | None | `includes/class-sync.php` (`FXT\Core\Sync`), `assets/js/sync.js`, `assets/css/sync.css`; Tools > Content export / import (`manage_options`); one AJAX action `fxt_sync` (nonce `fxt_sync`) with steps `export_start`, `export_run`, `upload` (chunks), `analyze` (validation + preview), `import_run` (phases terms > attachments > posts > relink > options > trash > finish, 10 s per request), `rollback`; downloads through `admin-post.php?action=fxt_sync_download` (nonce) |
| Sync storage | None | `uploads/fxt-sync/<job>/` with `.htaccess` (deny), `index.php`, `web.config`; `job.json`, `export.zip` or `archive.zip`, `plan.json`, `staging-only.json`, `log.txt`, `checkpoint/` (posts, terms, options before change); removed after 14 days |
| Sync meta on imported records | None | `_fxt_sync_uid` (stable identifier `<site key>:<source ID>`, kept along chains), `_fxt_sync_hash` (content hash, skip when unchanged), `_fxt_sync_modified` (detects edits made on staging); never exported |
| Matching | None | identifier > GUID path + `post_date_gmt` (copied sites) > type + slug (attachments: `_wp_attached_file`); each target claimed once |
| Remapping | None | Schema-driven (`media`, `gallery`, `post` fields in groups and repeaters, also nested) for Broker / Evidence meta and settings; `_thumbnail_id`, `fxt_broker_id`, menu item meta (`_menu_item_object_id` by type, parent), block attributes (`core/image`, `cover`, `file`, `video`, `audio`, `media-text`, `gallery`, `core/block` ref, `fxt/*` `brokerId` / `brokers`), `wp-image-N`, author `fxt_avatar_id`, menu locations, logo, front page, posts page, sticky posts; term order of sortable taxonomies (regulators, platforms, account types) written explicitly |
| URL replacement | None | Source home, site and uploads URL (both schemes, also `\/`-escaped) to this site, host boundary checked; renamed media mapped per file; strings inside arrays (meta, settings, block attributes) walked recursively, values never unserialized from the archive |
| Hook | None | `do_action( 'fxt_sync_import_post', $record, $job_id )` before each post is written (throwing stops the import) |

No migration. Revisions are not created while importing (the checkpoint holds the previous version). Known limits: tables of other plugins and users who are not authors of exported content are not copied.

# Audit for version 1.5.0 (evidence index privacy, Link 2 label, XML sitemap)

| Item | Before (1.4.9) | After (1.5.0) |
|---|---|---|
| Test Evidence index (`views/blocks/evidence-list.php`) | Country filter chips, country in card labels and headings, post titles (often naming the country), Country column, `?country=` in links | All hidden unless the block attribute `showCountry` is true (new, default false in `blocks/evidence-list/block.json`, sanitized in `Blocks::evidence_list_args()`, toggle "Show countries" in `blocks-editor.js`); cards "{broker} test evidence"; `?evidence_country` ignored while hidden |
| Country prompt default | "...if this broker accepts residents from your location." | "...whether this broker accepts residents from your country." (`Schema::default_country_context()`); one-time update in `fxt-core.php` (`init`, option `fxt_core_db_version`) replaces the stored text only when it equals the old default |
| Link 2 on evidence pages (`single-fxt_evidence.php`) | Fixed strings | Setting group `evidence_links` (`method_label`, `method_text`, General tab), defaults "Methodology" / "How we run payment tests", empty falls back field by field (`Repository::settings()`); URL `methodology` page + `#testing` unchanged |
| XML sitemap | WordPress core `/wp-sitemap.xml` | `includes/class-sitemap.php` (`FXT\Core\Sitemap`): rewrite rules `sitemap_index.xml`, `{key}-sitemap{N}.xml`, `wp-sitemap.xml` and `sitemap.xml` (301), query vars `fxt_sitemap`, `fxt_sitemap_page`; served at `template_redirect` priority 0; `wp_sitemaps_enabled` false while active; `robots_txt` line; steps aside for Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Squirrly (`fxt_sitemap_provider` filter) |
| Noindex | None | Post meta `fxt_noindex` (boolean, REST, every public type), `assets/js/noindex.js` (Summary panel checkbox), `wp_robots` adds `noindex, follow`; sitemap also skips Yoast `_yoast_wpseo_meta-robots-noindex`, Rank Math `rank_math_robots`, SEOPress `_seopress_robots_index` |
| Settings | - | `sitemap_enabled` (default true), `evidence_links` |
| Rewrite flush | Activation only | Option `fxt_core_rewrite` (version, sitemap on/off, permalink structure): rules refreshed once when it changes |
| Filters | - | `fxt_sitemap_enabled`, `fxt_sitemap_post_types`, `fxt_sitemap_exclude`, `fxt_sitemap_max_urls`, `fxt_sitemap_provider` |

Database changes: new options `fxt_core_db_version`, `fxt_core_rewrite`; new keys in `fxt_settings` (`sitemap_enabled`, `evidence_links`) written only when the settings page is saved; new post meta `fxt_noindex` only when an editor ticks it; `country_context.none_message` updated once only if it still held the old default text. No table, no content and no evidence record changed.

# Audit for version 1.5.1 (page SEO fields, comparison rows, footnote, read guide as blocks)

| Item | Before (1.5.0) | After (1.5.1) |
|---|---|---|
| Page fields | None (meta description on broker reviews only) | `Schema::page_seo()`: post meta `fxt_h1`, `fxt_seo_title`, `fxt_meta_description` on `page` (registered with REST), box `fxt-page-seo` (`Admin::boxes()`, `Admin::schema_for()`); text fields accept `counter` (`Fields::render_control()`) |
| Title / description | Core `<title>`; description on reviews | `Seo::document_title()` (`pre_get_document_title`), `Seo::current_id()` (reviews, pages, static homepage, posts page), `Seo::h1()`, `Seo::title()`; description tag and SEO-plugin fallback for pages; nothing changes while an SEO plugin is active |
| H1 | Hero always `<h1>`; homepage checked raw content (two H1s with the hero pattern) | `fxt_tt_the_page_hero()` uses `fxt_tt_page_h1()` and arg `tag` (`p` when the content has an H1, `fxt_tt_has_h1()`); `front-page.php` checks the rendered content and puts the H1 field into the hero heading; `home.php` uses the posts page H1 |
| Compare rows (`views/blocks/compare.php`) | Founded with fixed "unverified"; regulation, local payments shown with TBD; Research "for {country}", country codes, "View VN evidence", country test status badges | Rows may carry a visibility rule (third item); `$keep` drops rows no broker fills and empty groups; empty cells `.cmp__na`; regulation via `Repository::entity_is_verified()`; Research from `Repository::test_counts()` and `Repository::evidence_page()` |
| Test statistics | `test_stats()` methods and markets | + per direction (`deposit`, `withdrawal`) and `last` completed test date |
| Comparison footnote | Fixed text in the view | Block attribute `footnote` (default: the previous text), `Blocks::footnote_html()` (a, strong, b, em, i, br; `rel="noopener noreferrer"` on new-tab links), RichText under the preview in the editor; `compare.js` keeps the footnote when the table is re-rendered |
| Read guide | `<!-- wp:pattern {"slug":"fx-trading-today/compare-read-guide"} /-->` where not expanded | `Importer::expand_pattern_references()` run once by the update routine (`fxt_core_db_version` 1.5.1, revision saved, retried while the theme pattern is unavailable) |
| Test timeline date and time (1.5.1 update) | One `datetime-local` input: a date without a time was dropped on save and the page showed "TBD" | Field option `time_optional` (timeline `at` only): date and time inputs (`Fields::render_control()`), `Fields::sanitize()` accepts `{date, time}` and keeps `YYYY-MM-DD` when the time is empty; `fxt_core_datetime()` prints the date only for such values; `.fxt-datetime` in admin.css. Stored format unchanged for values with a time |
| Demo | - | `pages[].seo` in `demo/data.json` (sample texts), footnote in `demo/pages/compare.html` |

Database changes: post meta `fxt_h1`, `fxt_seo_title`, `fxt_meta_description` on pages only when filled; option `fxt_core_db_version` = 1.5.1; post content of pages still holding the read-guide pattern reference (with a revision). No table and no other content changed. Export / import needs no change: page meta and block attributes are exported with the content.

# Audit for version 1.5.2 (author sitemap, Broker Posts, methodology column)

| Item | Before (1.5.1) | After (1.5.2) |
|---|---|---|
| Score table | Column "What we measure" | "What I measure" (`views/blocks/score-weights.php`); settings label unchanged |
| Author sitemap | None | `Sitemap::author_rows()`, `author_entries()`, `author_noindex()`; `/author-sitemap.xml` (same rewrite rule as other child sitemaps, key `author`); user meta `fxt_noindex` (profile checkbox, `Schema::author()`), `_fxt_profile_modified` (`profile_update`); `wp_robots` noindex on author pages; filter `fxt_sitemap_author_types` |
| Broker Posts | None | Post type `fxt_broker_post` (`Content_Types::register_broker_posts()`, rewrite and query var off), `Schema::broker_post()` (fxt_broker_id, fxt_breadcrumb + page SEO fields), boxes in `Admin::boxes()`, `includes/class-broker-posts.php` (`post_type_link`, `get_sample_permalink`, `wp_unique_post_slug` per broker and against page paths, routing in `parse_request` after WordPress' own parsing, reserved first segments, `redirect_canonical` without 404 guesses to Broker Posts, `_fxt_path` / `_fxt_old_paths` for 301s, list columns and filter) |
| Templates | - | `single-fxt_broker_post.php` (breadcrumb, H1, byline, image, TOC, content, review link, author box); `author.php` lists Broker Posts |
| SEO | Pages only | `Seo::has_seo_fields()` adds Broker Posts (H1, title, description, SEO plugin fallback) |
| Blocks | Broker data, calculator, CTA on reviews (or a chosen broker) | `fxt_core_block_broker_id()`: also the broker of the current Broker Post |
| Sitemap | Content types | + `broker-posts-sitemap.xml` (key mapping), excluded without a published broker (`fxt_sitemap_exclude`) |
| Sitemap status and caches (1.5.2 update) | Switch in General; no status; responses cacheable; no purge | Tab "XML sitemap" (`'tab' => 'sitemap'` on `sitemap_enabled`, value kept); `Sitemap::render_status()` (provider, robots.txt / visibility warnings, child sitemaps with counts and last change, Broker Posts left out with reasons, unpublished count, authors left out with reasons); `admin_post_fxt_sitemap_refresh` (nonce, `manage_options`): rules rebuilt, caches purged; `send()` adds `Cache-Control: no-cache`, `X-LiteSpeed-Cache-Control: no-cache`, `DONOTCACHEPAGE`; `purge_caches()` once per request on publish / unpublish / delete of listed types, noindex or broker change, user deletion (`litespeed_purge_url`, `rocket_clean_files`, `w3tc_flush_url`, `wpsc_delete_url_cache`, `sg_cachepress_purge_cache`, action `fxt_sitemap_purge`) |
| Country content block (1.5.2 update) | Only "Country eligibility section" (hide when restricted) | `fxt/country-content` (attributes `brokerId`, `nationFallback`; context `fxt/brokerId`, `fxt/nationFallback`) with four locked `fxt/country-case` children (`case`: none, restricted, accepting, unknown); `Country_Content`: `render_block_data` tags the top-level blocks of each case, `render_block` adds `data-fxt-case`, `data-fxt-broker`, `hidden` on the cases not matching `Repository::eligibility()` and fills `{nation}` (span `data-fxt-nation` in text, plain text in attributes; empty paragraphs dropped); `window.fxtCoreCases` (accepted countries of the brokers on the page) in the footer; `country.js` `applyCases()` on country change and page-cache sync; CSS `[data-fxt-case][hidden]` and editor case frames in the theme's `blocks.css` |
| Asset versions (1.5.2 update) | `?ver=1.5.2` on every CSS / JS file, so an updated zip with the same version kept old cached files (new block missing in the editor) | `fxt_core_asset_version()` / `fxt_tt_asset_version()`: version plus file modification time on every enqueued plugin and theme file |
| CSS | Document column `auto`; sample note one line | `.doc-layout` `minmax(0, 1fr)`; `p.is-style-sample` may wrap |
| Markdown import (1.5.2 update) | Broker Reviews and Test Evidence; Append or Replace | `Markdown_Import::post_types()` adds Broker Posts, template `templates/markdown/broker-post-template.md`, `[[affiliate-cta]]` allowed for Broker Posts, help page link in the Broker Posts menu; `markdown-import.js`: `selectionTarget()` read when the dialog opens (after the last selected block, same container if it accepts paragraphs, else the nearest ancestor that does; an empty selected paragraph is replaced), mode `selection` (default with a selection, not offered without one), `insertBlocks( blocks, index, rootClientId )` |
| Demo | - | `broker_posts` in `demo/data.json`, `demo/broker-posts/*.html`, removed with the demo |

Database changes: new posts of type `fxt_broker_post` only when created (demo: 3); post meta `fxt_broker_id`, `fxt_breadcrumb`, `fxt_h1`, `fxt_seo_title`, `fxt_meta_description`, `_fxt_path`, `_fxt_old_paths` on them; user meta `fxt_noindex` (when ticked) and `_fxt_profile_modified`; option `fxt_core_db_version` 1.5.2. No table and no existing content changed. Export / import needs no change: the new type and its meta are exported; `fxt_broker_id` is remapped like on Test Evidence.
