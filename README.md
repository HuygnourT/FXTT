# FX Trading Today: WordPress theme + Core plugin

Production build of Prototype V3, packaged as two parts:

| Gói | Vai trò |
|---|---|
| `fx-trading-today` (theme) | Presentation only: `theme.json`, CSS, PHP templates, header/footer, patterns, block styles |
| `fxt-core` (plugin) | Data and logic: CPTs, taxonomies, meta, settings, 12 blocks, REST render, country picker, demo importer |

Data stays in the plugin, so content survives a theme change. The theme never reads meta keys directly; it calls the plugin's template API (`fxt_core_*`).

Requirements: WordPress 6.5+ (tested on 6.7), PHP 7.4+ (tested on 8.4). No build step, no page builder, no third-party plugins, no external requests (fonts are self-hosted).

---

## 1. Installation (5 steps)

1. **Plugins > Add New > Upload**: upload `fxt-core.zip` and activate it.
2. **Appearance > Themes > Add New > Upload**: upload `fx-trading-today.zip` and activate it.
3. **Appearance > Import Demo**: click **Import demo content**. To overwrite the current front page, menus and Reading settings, tick *Also replace the current front page…* first.
4. Open the site. The front page, Broker Reviews, Compare, Test Evidence, Methodology, and the author and review pages now match Prototype V3.
5. Edit content in Gutenberg (Pages, Posts, Broker Reviews) and edit configuration under **Settings > FX Trading Today**.

WP-CLI: `wp fxt demo import [--force]` and `wp fxt demo remove [--yes]`.

The importer:
- Imports **content + configuration + Gutenberg markup only**. All CSS stays in the theme.
- Is **idempotent**: every object carries the marker `_fxt_demo_key`. Running it again updates items instead of duplicating them.
- Can be undone with **Remove demo content**, which deletes only objects carrying the marker. Settings are kept.
- Never overwrites content the user created themselves. If permalinks are set to "Plain", it switches them to `/%postname%/`.
- Moves the default "Hello world!" post to the Trash only if nobody has edited it.

## 2. Where to edit what (single source for each kind of data)

| Item to change | Location | Automatically updates |
|---|---|---|
| **Broker name** (short brand name used on buttons, tables, headings; empty = post title without "review…") | Broker Reviews > *broker* > Broker data: research summary > **Broker name** | Affiliate and compare buttons, entity map, directory, cards, compare, menus. A custom post title becomes the H1 |
| Broker: name, logo (featured image), description (excerpt), status, **category scores**, last reviewed, min deposit, currencies, costs, trading conditions, payments, accounts, legal entities, **conditions by country**, affiliate URL + button label | Broker Reviews > *broker*: panels **below the editor** (sidebar: "Broker data > Edit broker data") | Homepage (country hero, cards, compare), directory, compare page, review, mega menu, evidence |
| Overall score | **Calculated** from category scores × weights; the "Overall score override" field is for exceptions only | Everywhere scores appear |
| Broker review copy (verdict, pros/cons, notes, method) | Gutenberg in the broker post | Review page |
| Display order when scores tie / "manual" order | The "Order" field (Page Attributes) of each broker | Lists and the hero block when set to manual order |
| **Countries** (all 250, A–Z) | Broker Reviews > Countries: rename, set "Research status". The "Add missing countries" button restores deleted countries | Country selector, availability, directory, evidence, mega menu |
| Regulators, Platforms, Account types | Broker Reviews > Regulators / Platforms / Account Types. Platforms have "Full name" (review tile) and "Show in compact lists" (card) | Comparison rows, review tiles, directory filters |
| **Score categories** (add / edit / delete / reorder, weight, description, evidence used) | **Settings > FX Trading Today > Score categories**. Weights must total 100; an invalid set is rejected | Homepage methodology, Methodology page, review score card, every broker score |
| Directory "Minimum deposit" filter amounts | Settings > FX Trading Today > General > Minimum deposit filter | Directory |
| **Broker Reviews filter text**: filter labels, placeholders, descriptions, order, show/hide, option names, panel title, sort labels, result heading, result note, empty-result text, clear buttons | **Settings > FX Trading Today > Broker Reviews filters**. Placeholders `{count}` and `{country}`; empty fields use the default wording | Broker Reviews page only. Broker data, filter keys and filtering logic never change with these labels |
| **Country context on reviews** (heading, description, "Change country" link, accepting / accepting without entity / not accepting / unknown messages) and the default **Trader verdict for countries not accepted** | **Settings > FX Trading Today > Review page**. Placeholders `{broker}`, `{country}`, `{entity}`, `{regulator}`, `{jurisdiction}` | Country context box and verdict on every review |
| **No country selected** (1.4.9): heading, message (e.g. "Select your country to check if this broker accepts residents from your location."), button text, and the status labels **Accepting residents / Not accepting residents / Unknown** | **Settings > FX Trading Today > Review page** (section "Country context"). Placeholder `{broker}` | Country box on every review, compare page, quick facts, "Brokers available in your country" block |
| **Test Evidence pages: methodology link (link 2)** (1.5.0): small label (default "Methodology") and link text (default "How we run payment tests") | **Settings > FX Trading Today > General**, "Test Evidence pages: methodology link". Empty = default. The address stays the Research Methodology page, section `#testing` | End of every Test Evidence page |
| **XML sitemap** (1.5.0): on / off | **Settings > FX Trading Today > General** > "XML sitemap at /sitemap_index.xml" | `/sitemap_index.xml`, `robots.txt` |
| **Hide one page from search engines** (1.5.0) | Editor sidebar, **Summary** panel: "Hide from search engines" | That page: `noindex, follow` and left out of the sitemap |
| **Countries on the Test Evidence index** (1.5.0, hidden by default) | Edit the Test Evidence page > select the "Test evidence index" block > sidebar "Show countries" | Test Evidence index |
| **Page H1, SEO title, meta description** (1.5.1): homepage, About and every other page | Pages > *page*: box **Page: H1, SEO title and meta description** below the editor. Empty H1 = page title; empty SEO title = "{H1} - FX Trading Today" | The page heading, `<title>`, `<meta name="description">` |
| **Comparison footnote** (1.5.1) | Edit the Compare page > the "Broker comparison" block > type in the line right under the table preview (bold, italic, links). Empty = hidden | Under the comparison table |
| **How to read this comparison** (1.5.1) | Ordinary blocks in the Compare page content (group, heading, list, paragraph): edit, add, remove, reorder like any content | Compare page |
| **Broker Posts** (1.5.2): articles about one broker at `/{broker-slug}/{post-slug}/` | **Broker Posts** menu > Add New. Box **Broker Post: broker and breadcrumb** (Broker, Breadcrumb topic) and **Broker Post: H1, SEO title and meta description**; slug in the sidebar (Summary > URL); featured image and author in the sidebar | The post page, breadcrumb, `/broker-posts-sitemap.xml`, the author page |
| **Author page hidden from search engines** (1.5.2) | Users > *user* > FX Trading Today author profile > "Hide this author page from search engines" | noindex on the author page, `/author-sitemap.xml` |
| **Content export / import** (1.4.9): copy all content from production to staging | **Tools > Content export / import** (administrators) | The whole site that receives the file |
| Country-specific messages (all brokers in one country) | Broker Reviews > Countries > *country*: "Country context: …" (3 fields) | Overrides the Settings defaults for that country |
| Broker + country message and **Trader verdict for this country** | Broker Reviews > *broker* > Broker data: tested residents > *country*: "Country context message", "Trader verdict for this country" | Highest priority for that broker and country |
| Sections hidden when residents are not accepted | Gutenberg: wrap them in the **Country eligibility section** block (demo: Regulation and client protection, Deposit and withdrawal) | Review body |
| **Data sources** of each fact (Tested / Verified at source / Broker-stated), reference link, check date | Broker Reviews > *broker* > **Broker data: sources**; per legal entity: "Source of entity and licence data"; per country: "Availability source" | Source labels on the review page, directory rows, comparison table; eligible countries of the directory filter |
| Test evidence (broker × country): period, account, summary, timeline, **each deposit/withdrawal test** (method, amount, date, time, fee, result, status, steps, broker/bank status, masked details, **screenshot**, **verified by/on**, note); **spread, execution and customer support tests** (1.4.4: structured fields, other measurements, description, **several images**; 1.4.5: spread tests as **Account type > Session > Instrument**, images per session) | Broker Reviews > Test Evidence (sidebar: "Edit evidence data"); new box **Evidence: spread, execution and customer support tests** | Evidence page, evidence viewer, index, review "Research evidence", homepage snapshot |
| Author: name, photo, role, short/long bio, expertise, figures, principles, disclosure, **profile links** | Users > *user* > section "FX Trading Today author profile" | Bylines, author boxes, author page, Query Loop bylines, structured data |
| Header menu, mega menu, footer columns | Appearance > Menus | Header, mobile drawer, footer |
| Header button, banner, risk warning, affiliate disclosure, key pages | Settings > FX Trading Today | Header, footer, links in blocks |
| Section copy (hero, how it works, independence…) | Gutenberg: Pages > *page* | - |
| **Account types**: fields (add, remove, rename, reorder, type), values per account, row source label, **calculator values per 1.00 lot: spread cost and round-turn commission for EUR/USD and XAU/USD, Unit** | Broker Reviews > *broker* > **Broker data: account types** (box "Trading cost calculator: cost per 1.00 lot" in each account type) | Account types table, Quick Facts account list, Trading cost calculator |
| **Legal entity per country**: "Countries served (ISO codes) or key" of each legal entity, e.g. `VN,TH,ID` | Broker Reviews > *broker* > **Broker data: legal entities** | Quick Facts "Legal entity for {Country}", country message, client protection note |
| Which account fields the frontend table shows, their order, first column heading | **Broker data: account types display options** (box right below) | Account types table |
| **Source label display, site-wide** (1.4.6): show / hide, text before the label (default "Source:", or none), note after the label, a **custom name for each label** (Tested, Verified at source, Broker-stated, Not tested / Not verified, Needs review, Source not classified) | **Settings > FX Trading Today > Source labels** | Every "Source:" line and data label (review sections, Broker Reviews cards, compare table, country context) and Source label blocks. Display only: the source chosen per fact, its colour and the "Needs review" rule stay |
| Source label display **for one section** (1.4.6): show / hide; for Account types, Deposits and withdrawals, Platforms also text before, custom source name and note after | Gutenberg: select the **Broker data** block > sidebar **Source labels in this section** (+ the three text fields) | That block (empty fields use the site settings) |
| **General summary** of a review (1.4.6): paragraphs, links, bold, italic, lists | Broker Reviews > *broker* > box **Review: general summary** (WordPress editor, Visual / Text) | Review page, right under the author line, above the rest of the review header; hidden when empty |
| **ID of an H2** (1.4.6), e.g. `#fees` | Gutenberg: select the H2 > sidebar **Heading ID** (empty: made from the heading text) | Links to that section, table of contents |
| **Meta description** of a review (1.4.6), plain text, live counter (recommended 150 to 160 characters) | Broker Reviews > *broker* > box **Review: meta description (SEO)** | `<meta name="description">` in the page head; not shown on the page; not added when an SEO plugin manages descriptions |
| **Trading cost calculator footnote** (1.4.7): links, bold, italic | Broker Reviews > *broker* > box **Broker data: trading cost calculator footnote** (WordPress editor) | Directly under the calculator table of that review; hidden when empty |
| **Markdown import** (1.4.7): upload a .md file or paste Markdown, preview, append or replace the content | List row action **Import Markdown**, or **Broker Reviews > Markdown import** > choose the record; in the editor: Markdown button at the top right, ⋮ menu > Import Markdown…, or sidebar panel **Markdown import** | That post's content (`post_content`) only, as editable core blocks |
| **Markdown templates** (1.4.7): `broker-review-template.md`, `test-evidence-template.md` | **Broker Reviews > Markdown import** (download buttons and the Markdown to block table), or the links in the editor panel | Starting point for new imports |
| **Source label block with several labels** (1.4.8): per label source type (Tested, Verified at source, Broker-stated, Not tested / Not verified, Custom), name, link, new tab, text before / after, show / hide; add, remove, reorder | Gutenberg: select the **Source label** block > sidebar **Labels** | That line |
| **Affiliate CTA button** (1.4.8): label (default "Visit {broker}"), style, position, new tab | Gutenberg: block **Affiliate CTA button** (or `[[affiliate-cta]]` in Markdown import). The link is always the broker's **Affiliate URL** (Broker data: research summary) | Anywhere in a broker review; hidden while the broker has no Affiliate URL |
| **Evidence images per instrument** (1.4.8) | Test Evidence > *record* > box **Evidence: spread, execution and customer support tests** > Account type > Session > Instrument > **Evidence images (this instrument)**; older session images: **Unassigned evidence images** > "Assign to" | "View evidence" button in the instrument row, images in a dialog |
| Position of the source label in a data table (above, below, in each row, between rows after row N) | Gutenberg: select the **Broker data** block (Account types, Deposits and withdrawals, Platforms) > sidebar **Source label position** | That block |
| **Content under the author line** (default for the whole site) | **Settings > FX Trading Today > General > Content under the author line**: text (links, bold, italic and source labels allowed) + where it shows (broker reviews, test evidence, articles, pages) | Every page of the ticked types, directly below the author line at the top |
| Content under the author line for **one page** | Editor sidebar box **"Under the author line"**: Use the site default / Custom text for this page / Hide on this page | That page only |
| **Source labels inside the text** (Tested, Verified at source, Broker-stated, Not tested / Not verified) with an optional link | In any paragraph, list, heading or table cell: select text (or place the cursor), then the **Source label** button in the block toolbar (under the "More" arrow); or the **Source label** block for a "Source: [label] note" line | That page only |

### Mega menu (built entirely from menu items)

The top-level item with the CSS class **`mega`** opens the mega menu. Each of its children is a column or card:

| Child item | Role | Fields used |
|---|---|---|
| Class `mega-auto-brokers` | Column of the highest-scoring brokers (automatic) | Navigation Label = heading; URL + **Description** = link below the list |
| Class `mega-auto-countries` | Column of researched countries (automatic) | Same as above; `%d` in the Description = number of countries |
| Class `mega-feature` | Featured card | Description = small label; Navigation Label = title; **Title Attribute** = call to action |
| Any other item | Link column | Navigation Label = heading; its child items = the links |

Turn on the **CSS Classes**, **Description** and **Title Attribute** fields in Appearance > Menus > Screen Options.

### Content inside the page header
On pages that use the theme's templates, consecutive blocks at the **top** of the content that carry the class `page-hero__extra` render inside the page header. Examples: the research-areas chips on the Broker Reviews page, and the principles on the Methodology page.

## 3. Blocks (category "FX Trading Today")

| Block | Purpose | Admin options (block sidebar) |
|---|---|---|
| Brokers in your country | Brokers available in the selected country | Number shown; order by score or manual |
| Broker cards | Broker review cards | **Choose brokers + reorder** (empty = automatic by score) |
| Broker comparison | Comparison widget | Layout, slots, **default brokers + order**, **rows/groups to show**, sync to URL |
| Broker data | One data section of a review (incl. **Score card**, 1.4.3) | Section; source label position for tables |
| Evidence data | One section of a test (1.4.4: + Spread tests, Execution tests, Customer support tests, each with its own heading, hidden when empty) | Section |
| Evidence snapshot | Key results for one broker in one country (homepage audience card) | Broker, country |
| Score weights | Score categories (bars or table) | Display style |
| Broker directory | Search + filters + sort | - |
| Test evidence index | Published evidence + tests in progress | All countries (with country filter) or only the selected country; headings; show/hide in progress |
| Post byline | Author + role + date + read time (inside Query Loop) | Show role, text before the date, read-time format |
| Trading cost calculator | LOT input (default 1.00, min 0.01, steps of 0.01) + spread cost, round-turn commission and total for EUR/USD and XAU/USD of every account type, recalculated as the visitor types | Title, broker (optional) |
| Source label | One line "Source: [label] note" | Label, show on the site (site default / show / hide), custom source name, text before the label, note, link, open in a new tab |

Every block is server-rendered; data is never copied into the post content.

## 3b. Version 1.2 rules

- **Result heading** of the Broker Reviews page is the only H2 there: "{n} forex brokers reviewed" (singular for one), counted from the same filtered list as the cards and refreshed with every filter change. "Filter brokers" and "Select your country" are plain text (same look, not headings).
- **Directory country filter** starts at "Select a country" (the visitor's saved country is not applied there and choosing one does not change it). It offers only countries with published research, A to Z: published test evidence with completed tests for a published broker, or a published broker's availability classified as Tested or Verified at source. The list has no counts or markers, so test-account countries cannot be told apart. Availability is disabled until a country is chosen.
- **"Deposit & withdrawal tests: n methods tested"** replaces "Countries researched N of M" on directory rows and broker cards. Methodology: a payment method counts once per broker when at least one deposit or withdrawal test row with status "Completed" uses it in a published evidence set; methods are matched by name (case and spacing ignored), so the same method used for deposit and withdrawal, or in several countries, counts once. Tests in progress, failed tests and broker-stated methods are not counted.
- **Source labels**: Tested (our documented test), Verified at source (checked against an official or primary source), Broker-stated (published by the broker, not checked). Unclassified facts show "Source not classified". A fact marked Tested without published completed tests for that broker (and country, where it applies) shows "Needs review" and the broker screen lists it in a warning. A Verified or Tested label with an http(s) reference links to it; the check date is in the tooltip and screen-reader text.
- **Score pending**: shown wherever a score is not complete yet (directory, cards, review, comparison, mega menu). No number and no "Research score" caption is shown with it.

## 3c. Version 1.3 rules

- **Country selector works the same on every page.** Choosing a country stores it (cookie) and refreshes every country-dependent region in place through REST: homepage blocks, comparison, broker reviews (badges, country context and the whole review body), evidence index. Nothing reloads. When a page comes from a full-page cache rendered for another country, the page corrects itself on load to the saved country, so the choice is kept while navigating.
- **Eligibility** per review = the broker's "Availability" for the visitor's country. Only "Not accepting residents" is restricted: content inside **Country eligibility section** blocks is hidden, the table of contents follows, and the **Trader verdict** block shows the country row's verdict or the default verdict from Settings. "Availability pending" (unknown/unverified) never hides anything.
- **Priority of texts**: broker + country row > country (Broker Reviews > Countries) > Settings > Review page > built-in default. Admin text is plain text; HTML is removed.
- **Trader verdict** block: the verdict written in the block is the default; a country row verdict replaces it for that country (keeping the block's quote style; the "Most relevant for" line is kept only for accepted countries).
- **Test Evidence pages** show "Last updated {date}" (post modification date) instead of Country and Test period; the evidence index shows "Last updated" too. Country, period and all relations stay in the record.
- **Affiliate button** shows only "Affiliate button label" (default "Visit {broker}"). The link keeps `rel="sponsored nofollow"`, and the affiliate disclosure stays in the footer.
- **Broker Reviews filter** uses its own parameter `?market=XX`, so it never changes or reads the site-wide `?country=`.

## 3d. Version 1.4 rules: Accepting residents and Tested residents

Each broker has two independent country sections:

| Section | What it holds | Used for |
|---|---|---|
| **Broker data: accepting residents** | Checklist of all countries (search, "show selected only", select/clear shown, live count) + one **Availability source** (with reference and date) for the whole list | The only source of availability: hero badge, Quick Facts, country message, hidden sections and verdict, homepage "Brokers available in…", comparison, directory filter. Unticked countries = **Not accepting residents** (once at least one country is ticked; with none ticked, eligibility shows as pending everywhere) |
| **Broker data: tested residents** | Only countries researched in detail: Entity key, local payments, deposit/withdrawal/platform/support test status, last tested, optional country message and verdict | Country-specific legal entity (Quick Facts, regulation chain, comparison, country message), payments, test status, evidence. Adding a country here never makes it "accepting" |

Quick Facts: **"Legal entity for {country name}"** is shown only for Tested residents; **Country availability** shows the badge for the visitor's country, the Accepting residents source label and "Available in {n} countries" = number of ticked countries.

Upgrading from 1.3: brokers keep working without re-saving. Until a broker is saved, its accepted countries are read from the old rows marked "Available" (and their shared source). Saving the broker stores the checklist and removes the old availability fields from its country rows; rows that only held availability can then be removed from Tested residents.

## 3e. Version 1.4.1 rules: content under the author line, source labels

- **Content under the author line** sits directly below the author line at the top of reviews, evidence pages, articles and pages. The site default is set in Settings > General (with on/off per content type); each page can use the default, use its own text or hide it (sidebar box "Under the author line"). Allowed HTML: links, `<strong>`, `<em>`, `<br>`, `<code>` and source labels; scripts and other tags are removed on save and on output.
- **Source labels** are the same four labels used by the broker data: **Tested**, **Verified at source**, **Broker-stated**, **Not tested / Not verified**. Two ways to add them:
  - **Inline**: select words (they become the label text) or place the cursor (the label name, or your own text, is inserted), then the **Source label** toolbar button. Choose the label, an optional **link** and **Open in a new tab**. Clicking an existing label opens the same popover to change or remove it.
  - **Block** "Source label": a line "Source: [label] note", with its own link and new-tab option.
- A label **with a link** is a link to that URL (a small arrow marks it; new tab adds `rel="noopener"`); a label **without a link** is plain text. Labels use the site label styles; "Not tested / Not verified" has a dashed outline.
- In the author-line text the label can also be written by hand: `<span class="fxt-source-label" data-kind="tested">Tested</span>` (kinds: `tested`, `verified`, `stated`, `unverified`), or `<a class="fxt-source-label" data-kind="verified" href="…">Verified at source</a>` for a link.
- Article and page layout: when a page has no headings (no table of contents), the content now uses the full width instead of the narrow TOC column.

## 3f. Version 1.4.2 rules

- **Broker name** (new field) is used for the affiliate button ("Visit {name}", or the "Affiliate button label" with `{broker}` replaced), the compare button, the entity map heading and every list. When it is empty the post title is used without " review" and anything after ":" or " - ". When the post title differs from the broker name it is the H1; otherwise the H1 stays "{name} review". The affiliate URL and `rel="sponsored nofollow"` are unchanged.
- **Source labels in tables**
  - Broker data tables (Account types, Deposits and withdrawals, Platforms): block sidebar **Source label position** = above (default), below, in each row, or **between rows** after row N (a full-width row; 0 = before the first row). Trading costs keep one label per row (each fact has its own source).
  - Account rows can have their **own source** (Broker data: account types > a row > "Row source label…"); it is shown in that row whatever the position.
  - Core **Table** block: the Source label toolbar button works in any cell (inline). A row whose only content is a source label (other cells empty) becomes a full-width label row, so a label can sit between any two rows. Table styles are unchanged.
- **Score card**: no clipped text at any width (320 to 1440 px checked on all reviews). The hero no longer grows wider than the screen on phones (long broker names wrap), the score value has room for its glyphs, long labels wrap, and "Score pending" uses a smaller size.
- **Regulation and entities**: the regulatory chain (brand, legal entity, regulator, licence, jurisdiction) and the client protection note are shown only when the visitor's country is a Tested resident whose legal entity is named and **Verified at source** (or Tested with published evidence). Otherwise nothing is shown (no placeholders). Data and country links are unchanged.
- **Entity map**: columns Entity, Regulator, Jurisdiction, **Licence number** (from the legal entity). Empty or placeholder values (TBD, N/A, Research pending…) show "Not available". The heading uses the broker name.
- **Account types fields**
  - Each field has a **stable internal ID** (built-in: `min_deposit`, `spread`, `commission`, `execution`, `best_for`; new fields get an ID like `f_mva6el0am6w`). Renaming a label never changes values, display options or calculations.
  - Field types: Text, Number (with unit), **Spread (pips)** (pips for the calculator + optional display text, linked to one instrument), **Commission** (model: none / per lot per side / per lot round turn, amount in USD per lot, optional display text). Empty display text is generated from the numbers.
  - The editing order (box "account types") and the frontend order (box "display options") are separate.
  - Upgrading from 1.4.1: nothing to do. Brokers without field definitions use the built-in set with the same keys, so tables look the same; calculator numbers are read from the old texts ("From 1.0 pips", "$7 per lot round turn", "None") until the broker is saved. Texts that cannot be read ("Tiered", "Reduced", "TBD") stay N/A until numbers are entered.
- **Trading cost calculator**: replaced in 1.4.3 (see 3g). The 1.4.2 volume / instrument settings are no longer used.
- *(1.4.2 calculator, for reference)*
  - pip value per lot (USD) = units per lot x pip size x USD per 1 unit of the quote currency; spread cost = pips x pip value x lots; commission per side x 2 (round trip) or x 1 (opening), round turn x 1 (round trip) or x 0.5 (opening); total = spread + commission. The spread is paid once in both cases.
  - Spreads come from the account field of type Spread for the block's instrument; commission from the Commission field for that instrument, else the one for any instrument. Cent and other accounts can set "Units per lot for this account".
  - **N/A** whenever a needed value is missing: no spread field or pips for that instrument, commission model not set, non-USD quote without a USD rate. Nothing is guessed. Swaps, slippage, deposit fees and conversion are not included (stated under the table).
  - Values are calculated on every page view from the account data and settings, so the table always matches them.

## 3g. Version 1.4.3 rules

- **Score card in the Broker data block**: Broker data > Section **Score card** shows the same card as the review header anywhere in the review body. It uses the same data and calculation (category scores in Broker data: research summary x weights in Settings > Score categories), so both cards always match. Styling and responsive behaviour are the same (max width 32rem in the text column).
- **Cost per lot fields**: each account type (Broker data: account types) has **EUR/USD spread cost per 1.00 lot**, **XAU/USD spread cost per 1.00 lot** (numbers, decimals allowed, stored as numbers) and **Unit** (text, default `$`). Empty = N/A; **0 is a valid cost**.
- **Trading cost calculator** (block): one **LOT** input (default 1.00, minimum 0.01, steps of 0.01, positive only) and one row per account type of the broker, in the order of Broker data: account types.
  - **Total cost = cost per lot x LOT**, the same LOT for every account type, recalculated as the visitor types (no reload). Calculated in hundredths of a lot and rounded to cents (no float errors).
  - Invalid input (0, negative, more than two decimals) is marked and the last results stay; leaving the field rounds it to 0.01 steps (minimum 0.01).
  - The unit is shown before symbols (`$8.00`) and after letter codes (`8.00 USD`).
  - Without JavaScript the table shows the costs for 1.00 lot.
- **Upgrading from 1.4.2**: existing account data is unchanged. Rows saved before 1.4.3 are pre-filled once with the EUR/USD cost the 1.4.2 calculator showed for 1 lot round trip (spread pips x $10, or the account's own lot size, + commission); XAU/USD stays empty (N/A) because there was no gold data. Check the values in Broker data: account types and save. The Settings tab "Cost calculator" is gone (its saved values are left in the database, unused).

## 3h. Version 1.4.4 rules

- **Commission in the calculator**: each account type has, per instrument (EUR/USD, XAU/USD), a **spread cost per 1.00 lot** and a **commission per 1.00 lot, round turn** (opening + closing together; for a per-side commission enter twice the per-side amount), plus the Unit. Spread cost = spread cost per lot x LOT; commission = commission per lot x LOT; **total = spread cost + commission** (each rounded to cents first). 0 is a valid value; a missing value shows N/A, and a total needs both parts. Desktop: one row per account type, three columns per instrument (Spread, Commission round turn, Total). Phones: one card per account type with labelled values.
  - Upgrading from 1.4.3: the old "cost per lot" is kept as the spread cost. When it equals the value 1.4.3 pre-filled (spread + commission) it is split into its two parts; accounts without commission get commission 0; other commissions stay N/A until entered.
- **List styles** (List block > Styles): **Risk list** (warning icon per item) and **Numbered list** (styled numbers, nested lists continue as 2.1, 2.2). Both keep `ul` / `ol` / `li`, support nested lists and phones. Use an ordered list for numbered content.
- **Source labels in lists**: icon lists no longer make each item a flex container, so a label keeps its own size whatever the item length, the list length or nesting (check, lock, pros, cons, risk, numbered).
- **Legal entity mapping**: Tested residents are keyed by ISO code. A legal entity's "Countries served (ISO codes) or key" can list several codes, e.g. `VN,TH,ID` (trimmed, upper-cased, exact two-letter codes; "VNM" never matches "VN"). For a country in Tested residents the entity listing its code is used; otherwise the Tested residents row's "Entity key (optional)" link; brokers with a single entity and no ISO codes keep their pre-1.4.4 behaviour. Countries outside Tested residents never show legal entity details.
- **Regulation and entities** (hotfix after 1.4.4): the brand / legal entity / regulator / licence chain is removed. The section shows one table, **Entity map for {Broker name}**, with **every legal entity of the broker** (Entity, Regulator with its source label, Jurisdiction, Licence number), whatever the visitor's country. Placeholder licences show "Not available". The client protection note of the entity serving the visitor's country is added under the table only when that country is a Tested resident with verified entity data. As before, the whole section is hidden for countries whose residents the broker does not accept (Country eligibility section). Admin data is unchanged.
- **Test Evidence intro**: the paragraph under the title follows the hero width up to 64rem (it used the 44rem article measure and broke into a short second line on large screens); hero grid items can shrink, so long words or links wrap.
- **Images in Test Evidence**: the native media library is loaded explicitly on broker and evidence edit screens (the block editor does not always load it). "Choose image" uploads or picks an image and pre-selects the current one when replacing; "Remove" clears it. New gallery field for several images (add, remove), used by the new evidence categories. Existing screenshots are unchanged.
- **New evidence categories** (box "Evidence: spread, execution and customer support tests"; add, edit, remove rows):
  - Spread tests: date and time, instrument, account, session / conditions, lowest / average / highest spread, samples, status, other measurements, description, images.
  - Execution tests: date and time, instrument, order type, volume, conditions, execution time, slippage, status, other measurements, description, images.
  - Customer support tests: date and time, channel, language, question, first response, resolution time, result, agent name and ticket ID (masked on save), other measurements, description, images.
  - Shown by the Evidence data block (sections Spread tests / Execution tests / Customer support tests) with their own heading; a category without rows prints nothing. Deposit and withdrawal records are unchanged.
- Small fix: form fields (e.g. the comment box) no longer overflow on phones.

## 3i. Version 1.4.5 rules

- **Numbered list is a real ordered list**: the Numbered list style (List block > Styles) is always saved and shown as `<ol>` / `<li>`, nested lists included. In the editor, choosing the style switches the list (and its nested lists) to ordered automatically; lists saved earlier as `<ul>` with this style are printed as `<ol>` on the site without editing. Styling (numbers, nested 2.1, 2.2) is unchanged.
- **Spread tests: Account type > Session > Instrument** (box "Evidence: spread, execution and customer support tests"):
  - Account type: name, optional note (e.g. how commission is charged), sessions.
  - Session: session / market conditions, date and time, description, instruments, **Evidence images (this session)**.
  - Instrument: instrument, lowest / average / highest spread, samples, status, other measurements.
  - Each level has Add, Move up / Move down and Remove. Session images: Add images (upload or pick from the library, several at once), **Replace**, reorder with the arrow buttons, Remove.
- **Spread tests on the site**: per account type a heading "{Account} account", then each session as a card (name, date, description), the instruments table and the session's images under it. Empty fields, columns, sessions and account types are not shown; there is no shared image section any more.
- **Upgrading from 1.4.4**: flat spread rows are grouped when read: by account (same name, case ignored), then by session + date, one instrument per row; descriptions are kept and each row's images move to its session. Nothing is deleted (attachments stay in the media library) and the new structure is saved the next time the evidence post is updated.
- **Test Evidence index intro**: fixed the paragraph that broke into one word per line on large screens. Cause: its right padding used `100%` (the parent width), so it grew with the window. It now uses the content width (`min(wide size, 100%) - 44rem`): the text keeps a readable measure on wide screens and fills the width on tablets and phones.
- Theme and plugin version 1.4.5.

## 3j. Version 1.4.6 rules

- **Source labels: customisation** (Settings > FX Trading Today > **Source labels**):
  - **Show / Hide** every source label of the site: "Source:" lines, rows between table rows, labels in each row, labels next to facts (Quick facts, costs, regulation, Broker Reviews cards, compare table, country context) and Source label blocks.
  - **Text before the label** (default "Source:"; "No text before the label" removes it) and an optional **Note after the label** on "Source:" lines.
  - **Custom name** for each label: Tested, Verified at source, Broker-stated, Not tested / Not verified, Needs review, Source not classified. Empty: the default name. Also used by the editor (Source label block and toolbar button).
  - Display only: the source stored for each fact, its kind (`source-tag--tested` etc.), its colour, its link and the "Needs review" rule do not change.
  - Per block: **Broker data** block > "Source labels in this section" (site default / show / hide); for Account types, Deposits and withdrawals and Platforms also text before, custom source name (that section only) and note after. **Source label** block: "Show on the site" (site default / show / hide) and "Custom source name". Empty block fields use the site settings.
  - Labels typed inside text with the Source label toolbar button are part of the sentence: they keep the text you typed and are not hidden.
- **General summary** (box **Review: general summary** on each broker review): the WordPress editor (Visual / Text) with paragraphs, bold, italic, underline, strikethrough, lists, quotes and links (scripts and other markup removed on save). Shown on the review page right under the author line (and its "Under the author line" note), above the rest of the review header (intro, country context, buttons); same width as the header text (44rem), body text size, full width on phones. Empty: nothing is output. Each review has its own summary; it is not used as the meta description.
- **Meta description** (box **Review: meta description (SEO)**): plain text on one line (line breaks become spaces, HTML removed), a live counter (recommended about 150 to 160 characters: short / good / long). Output as one `<meta name="description" content="...">` in the head of that review only, escaped. Empty: no tag (nothing is generated from the summary, excerpt or content). When an SEO plugin is active (Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO, Squirrly), its own tag is kept and this plugin prints none; for Yoast, Rank Math, AIOSEO and SEOPress the review's description is offered to the SEO plugin only when it has none for that page. Developers: filter `fxt_core_seo_plugin_active`.
- **Entity map caption** (Regulation and entities): "Entity map for {Broker name}" is now the table's `<caption>` (shown above the table, left aligned, same style as other table captions) instead of a separate H3 that only introduced the table. Content and rules unchanged.
- **IDs of H2 headings**:
  - Select an H2 in the editor: sidebar panel **Heading ID**. Type the ID (spaces become "-", only letters, numbers, "-" and "_" are kept), or click "Use the heading text". The placeholder shows the ID the site will use when the field is empty. A warning appears when another block of the page already uses the same ID. It is the Heading block's own anchor (same value as Advanced > HTML anchor), saved as `<h2 id="...">`.
  - H2s without an ID get one made from their text when the page is built (accents removed, e.g. "Phí giao dịch & đòn bẩy" becomes `phi-giao-dich-don-bay`). Repeated text or an ID already used on the page gets `-2`, `-3`... IDs set by editors are never changed, and the stored content is not modified. The table of contents links to these IDs.
- Theme and plugin version 1.4.6.

## 3k. Version 1.4.7 rules

- **Trading cost calculator footnote**: each broker review has its own footnote (box **Broker data: trading cost calculator footnote**, WordPress editor with bold, italic and links; other markup and scripts are removed on save). It is shown directly under the calculator table, before the standard calculation note, in the calculator's small text style, and wraps on phones. Empty: no container is output.
- **Markdown import** (Broker Reviews and Test Evidence only):
  1. Open the import dialog, any of these ways:
     - **Broker Reviews** or **Test Evidence** list: **Import Markdown** under the post name (opens the editor with the dialog).
     - **Broker Reviews > Markdown import**: choose the record, then **Open editor and import**.
     - In the editor: the **Markdown button (M↓)** at the top right (opens the Markdown import sidebar), the **⋮ menu > Import Markdown…**, or the panel **Markdown import** in the sidebar (Post tab).
  2. Upload a `.md` file (also `.markdown` or `.txt`, UTF-8, up to 1 MB) or paste Markdown; the file text can be edited before importing.
  3. Choose **Append to existing content** (default, added at the end) or **Replace existing content**.
  4. **Preview**: a summary (e.g. "41 blocks: 15 headings, 16 paragraphs…"), the blocks with the site styles, notes (skipped images, H1 imported as H2) and where the blocks will go.
  5. **Import**. Replacing asks for confirmation first: it says how many blocks will be removed (and how many are site blocks such as Broker data or Evidence data, whose data stays in the boxes), and the **Replace content** button stays disabled until "I understand…" is ticked.
  6. Check the content and save the post as usual. Nothing is saved before that, and Undo restores the previous content.
- **What becomes which block** (core blocks only, never one Custom HTML block): `##` to `######` Heading H2 to H6 (`#` becomes H2, since the post title is the H1); paragraphs; `**bold**`, `*italic*`, `~~strike~~`, `` `code` ``, links and `<https://…>` inside text; lists `-`/`*`/`+` and `1.` with nesting (2 spaces) and a start number; `>` Quote (paragraphs and lists inside); pipe tables with a header row and column alignment as Table with the theme style **Data table**; `---`, `***`, `___` Separator; `![alt](url "caption")` on its own line as Image; fenced code as Code. YAML front matter at the top is skipped.
- **Safety**: only users who can edit that post can convert Markdown (REST `fxt/v1/markdown`, checked per post; other post types refused). HTML written in the Markdown is shown as text, links keep http(s), mailto, tel, relative and `#anchor` targets only (`javascript:` links become plain text), and every converted text passes through `wp_kses`. Images are imported only when they exist: an image of the media library (linked to the attachment), a file in the uploads folder, or a remote address that answers with an image; others are listed in the preview and skipped. An image inside a sentence becomes a link to the image.
- **Only the post content changes**: Broker data, Test Evidence data, the summary, meta description, footnote, custom fields and post settings are not touched. Imported headings get IDs on the site like any H2 and join the table of contents.
- **Templates**: `broker-review-template.md` (introduction, H2/H3 sections, lists, tables, links, FAQ, conclusion) and `test-evidence-template.md` (test overview, testing methodology, account registration, deposit and withdrawal tests, spread tests, execution tests, customer support tests, evidence notes, conclusion). Placeholders are in square brackets and the example values are marked as sample; each ends with a "Template guide" section (Markdown to block table) to delete before publishing. Download them from **Broker Reviews > Markdown import** or from the editor panel. Files: `fxt-core/templates/markdown/`.
- Plain lists also show their bullets and numbers in the block editor (and in the import preview), as on the site.
- Small fixes: line breaks typed in multi-line fields are stored the same way whatever the browser sends; translations are no longer loaded before WordPress is ready in the admin (notice in the PHP log).
- Theme and plugin version 1.4.7.

## 3l. Version 1.4.8 rules

- **Source label block, several labels**: one block can hold several labels on the same line, e.g. "Sources: [Broker-stated] for entity and licence details, checked as described in our [Methodology]".
  - Block: text before the labels (e.g. "Source:"), the labels, note after the labels, show / hide (site default, show, hide).
  - Each label: **source type** (Tested, Verified at source, Broker-stated, Not tested / Not verified, or **Custom**), **label name** (empty: the name of the type from Settings > Source labels; Custom without a name shows "Source"), **link** (http, https or mailto; other addresses such as `javascript:` are ignored) with **Open in a new tab** (`target="_blank" rel="noopener noreferrer"`), **text before** and **text after** (text between two labels), **show / hide** (a hidden label and its texts are not output).
  - Add, remove and reorder labels in the block sidebar. The source type sets the class and colour (`source-tag--tested`, `data-kind="custom"`...); the name only changes the text.
  - Blocks saved before 1.4.8 (one label) look the same; editing one stores it as a list of labels.
- **Affiliate CTA button** (block "Affiliate CTA button", category FX Trading Today):
  - Insert it anywhere in a broker review. The link is always the broker's **Affiliate URL** (Broker data: research summary); the block has no address field, so changing the URL updates every button.
  - `rel="sponsored nofollow"` (plus `noopener` and `target="_blank"` when "Open in a new tab" is on, the default).
  - Label: the block's own text, else the broker's "Affiliate button label", else "Visit {broker}"; `{broker}` is replaced with the broker name.
  - Theme button styles (primary or secondary), position left, center, right or full width; full width on phones.
  - No Affiliate URL: nothing is output (no empty or "#" link); the editor shows a note. Outside a broker review the block needs a broker chosen in its settings.
  - Markdown import: a line `[[affiliate-cta]]` or `[[affiliate-cta label="Open an account with {broker}"]]` becomes the block (Broker Reviews only).
- **Evidence images per instrument** (Test Evidence > spread tests): Account type > Session > Instrument > **Evidence images (this instrument)**: upload or choose from the Media Library, replace, reorder (arrows), remove. Images belong to one instrument in one session and are never mixed.
  - Images saved per session by 1.4.5 to 1.4.7 are kept as **Unassigned evidence images** (the instrument is not known): a notice lists them, they are not shown on the site, and **Assign to** under each image moves it to an instrument of the same session (then save). Rows saved by 1.4.4 (one instrument per row) give their images to that instrument automatically. No attachment is deleted.
- **Evidence dialog** on the evidence page:
  - The session's instrument table gets an **Evidence** column (right after Instrument, so it is in view on phones) with **View evidence (n)** for each instrument that has images. Without images there is no button; a table where no instrument has images has no Evidence column. The images under each session are gone.
  - The dialog shows that instrument's images one at a time, with the title (instrument and session), **Previous** / **Next**, the position ("2 / 5", also announced to screen readers), the caption and "Open full size".
  - Close with the close button, Escape or a click outside. Left / Right arrow keys and swiping on touch screens change the image. Focus moves into the dialog and back to the "View evidence" button when it closes; the page behind does not scroll.
  - Images load only when shown (large size with srcset, plus the next one), keep their aspect ratio and fit the screen on phones.
- **Markdown import is easier to find** (answer to "where do I import?"): "Import Markdown" under each post in the Broker Reviews / Test Evidence lists; Broker Reviews > Markdown import > choose the record > "Open editor and import"; in the editor the Markdown button at the top right, the ⋮ menu > Import Markdown…, or the "Markdown import" panel.
- Demo: Exness has a sample Affiliate URL (example.com) and a Source label block with two labels; every review has an Affiliate CTA block (shown only where an Affiliate URL exists); Exness Vietnam evidence has six generated sample images per instrument, clearly marked "Sample data, not a real screenshot". Removing the demo deletes them.
- Theme and plugin version 1.4.8.

## 3m. Version 1.4.9 rules

- **Test Evidence pages show no country field**: the "Other test countries for {broker}" chips below the meta strip are gone. The meta strip keeps Account type, Research status and Tested by. The country of each evidence set stays in admin unchanged (no record is modified). The evidence title and intro are the editor's own text and show as written.
- **No country selected by default**:
  - A first visit shows no country: the header chip reads "Country" (dashed border; globe only on phones), nothing is preselected (no Vietnam, no location lookup).
  - Review: the country box shows the heading, the message and a **Select your country** button (all editable in Settings > FX Trading Today > Review page; `{broker}` allowed in the message). Default message (1.5.0): "Select your country to check whether this broker accepts residents from your country."
  - After a choice (country selector, `?country=XX`), the box shows **Accepting residents**, **Not accepting residents** or **Unknown** (broker without an accepting list), followed by that country's message; country sections, quick facts, verdict and other country-dependent parts follow the choice. The choice is kept across pages (cookie `fxt_country`) as before.
  - Compare page, quick facts and the "Brokers available in your country" block ask the visitor to select a country instead of showing data for a default one.
  - The setting "Default country" was removed from the settings page: it is no longer used. No content or other setting is touched.
- **Content export / import** (Tools > Content export / import, administrators only; detailed steps in section 3n).
- Theme and plugin version 1.4.9.

## 3n. Copying production content to staging (Content export / import)

Both sites need FX Trading Today 1.4.9 (theme and plugin). Content is copied from the site where you click **Export** to the site where you **Import**.

1. **On production**: Tools > Content export / import > **Export all content**. The progress bar runs while the file is built (in steps, so large sites do not time out). Click **Download the export file** (`fxt-content-export-<site>-<date>.zip`). Exporting changes nothing on production.
2. **On staging**: Tools > Content export / import > choose the file > **Upload and preview** (uploaded in parts, so the server's upload limit does not matter; up to 4 GB).
3. Read the **preview**: how many records will be **created**, **updated** or **skipped** (unchanged), records **changed on staging since the last import**, and items that exist **only on staging** (kept). "Show every record" lists them all.
4. Options:
   - **Update existing content** (on by default): records already on staging get the production version. Off: only new records are added, nothing on staging is overwritten.
   - **Also import FX Trading Today settings, menu locations, logo and front page** (on by default).
   - **Move staging-only items to the Trash** (off by default; only with this box ticked).
   - Overwriting needs the confirmation box ticked; **Import now** stays disabled until then.
5. The import runs in steps with a progress bar. At the end: summary, **Download the import log**, **Roll back this import**.

What the file contains: posts, pages, Broker Reviews, Test Evidence, menus, reusable blocks and every other content type (with status, slug, publication and modification dates, Gutenberg content, all custom fields: broker data, account types, accepting countries, legal entities, score breakdown, sources, evidence data, source labels...), categories, tags and the plugin's taxonomies (countries with their messages, regulators, platforms, account types), authors with their profile, FX Trading Today settings (score weights, source labels, country texts, key pages...), menu locations, logo, front page, and the media files the content uses (with their sizes). Tick "Include the whole Media Library" to add unused files too.

How it stays safe:
- **No duplicates**: each record carries a stable export identifier. A repeated import updates the same post, media file and term; an unchanged record is skipped. The first import onto a site that is a copy of production matches records by their WordPress GUID and date, then by address (slug). Meta is replaced, never appended.
- **IDs and links**: post, media, author, term and menu IDs are remapped (featured images, galleries, evidence images, the broker of an evidence set, Broker Reviews block broker IDs, image blocks and `wp-image-N` classes, menu items, key pages, front page, author photos). Production addresses become staging addresses (also inside JSON); other addresses, affiliate links and sources are kept. A host is only replaced as a whole (`prod.com` never matches `prod.com.example`).
- **Media**: a file at the same path with different content on staging is never overwritten; the imported file goes to a `sync-xxxxxxxx` sub-folder and the links follow.
- **Authors** are matched by login, then e-mail. A missing author is created without a password you know and never as an administrator.
- **Checks**: administrators only (nonce + `manage_options`); the archive must be an FX Trading Today export; unsafe names (`..`, absolute paths), unexpected files, PHP and other script files, double extensions and abnormal compression are refused before anything changes; every media file must match its type (a script renamed `.png` is not written); data is read as JSON only. Importing a file on the site that made it is refused.
- **Roll back**: before a record changes, its previous version is saved. Roll back deletes what the import created and restores what it changed or trashed (posts, meta, terms, settings). If an import stops with an error, the message says what failed and Roll back is offered. Logs, export files and roll-back data are kept for 14 days in `wp-content/uploads/fxt-sync/` (blocked from the web), listed under **History**.
- The import never connects to production; production is only read during the export.

Notes: plugins that store their own data in separate database tables (form entries, SEO plugin tables) are not part of the file. Users other than authors of the exported content are not copied. After an import, clear any page cache on staging.

## 3o. Version 1.5.0 rules

- **Test Evidence index without countries** (privacy of where tests are run):
  - The "Test evidence index" block no longer shows a country filter, country labels on the cards, a country in the headings, the Country column of "Testing in progress", or `?country=` in its links. `?evidence_country=XX` addresses still open the index (they now show everything).
  - Cards read "{broker} test evidence" with the number of payment tests and the update date, instead of the post title (titles often name the test country). The evidence pages themselves still show their own title.
  - Country data stays in admin unchanged. To show countries again on a page, switch on **Show countries** in the block's sidebar.
  - Other pages keep their country information (reviews, compare, country selector).
- **Country selector**: unchanged from 1.4.9 (nothing preselected: no IP or browser location, no old default; cookie only after the visitor picks). New default message: "Select your country to check whether this broker accepts residents from your country." A site that still had the old default text stored gets the new one once; a message an administrator wrote is kept.
- **Link 2 on Test Evidence pages**: small label "Methodology", text "How we run payment tests" (shown together as "Methodology / How we run payment tests"), editable in Settings > FX Trading Today > General. Address and style unchanged.
- **XML sitemap** (see 3p).
- **Content export / import**: as in 1.4.9 (section 3n). The new settings and "Hide from search engines" are part of the export.
- Theme and plugin version 1.5.0.

## 3p. XML sitemap

- **Index**: `/sitemap_index.xml`. **Child sitemaps**: `/post-sitemap.xml`, `/page-sitemap.xml`, `/broker-reviews-sitemap.xml`, `/test-evidence-sitemap.xml`, `/broker-posts-sitemap.xml`, `/author-sitemap.xml` (any other public content type gets its own), then `-sitemap2.xml`, `-sitemap3.xml`... beyond 1000 addresses per file (filter `fxt_sitemap_max_urls`).
- **Contains**: published content of public types, with its canonical address (permalink) and last modification date. The home page appears once.
- **Left out**: drafts, pending, scheduled, private and password-protected content, media pages, and noindex content: "Hide from search engines" in the editor (Summary panel; also adds `noindex, follow` to that page), or the noindex setting of Yoast SEO, Rank Math or SEOPress.
- **Always current**: built from the database on every request, so publishing, editing, trashing or deleting shows up at once. The responses tell page caches not to store them (`Cache-Control: no-cache`, `X-LiteSpeed-Cache-Control: no-cache`, `DONOTCACHEPAGE`), and publishing, unpublishing or deleting listed content, changing noindex or a Broker Post's broker, or deleting a user purges every sitemap address from LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache and SiteGround Optimizer (hook `fxt_sitemap_purge` for others). A CDN cache (Cloudflare, Hostinger CDN) is purged there.
- **Status and refresh** (Settings > FX Trading Today > **XML sitemap**, 1.5.2 update): the on/off switch (moved from General, value kept), who provides the sitemap (this one, an SEO plugin, or WordPress), a robots.txt file or "Discourage search engines" warning, a table of child sitemaps with links, address counts and last change, **published Broker Posts not listed and why** (no broker, broker not published, reserved broker slug, password, noindex) with edit links, the number of unpublished Broker Posts, **authors with content not listed and why** (profile or SEO plugin noindex, or all their content hidden). **Refresh sitemap** rebuilds the sitemap address rules and purges the caches above.
- **Format**: sitemap protocol 0.9, UTF-8, `Content-Type: application/xml; charset=UTF-8`, `X-Robots-Tag: noindex, follow` (the file itself is not a search result).
- **robots.txt**: adds `Sitemap: https://your-site/sitemap_index.xml` when the site is visible to search engines (Settings > Reading). A physical `robots.txt` file on the server replaces WordPress' virtual one: add the line there by hand.
- **One sitemap only**: while it is on, the WordPress sitemap is off and `/wp-sitemap.xml` and `/sitemap.xml` redirect (301) to `/sitemap_index.xml`. When Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or Squirrly provides a sitemap, this one stays off and leaves those addresses to the plugin. Switch it off in Settings > FX Trading Today > XML sitemap to use the WordPress sitemap. With an SEO plugin, Broker Posts and author pages are listed by that plugin: include the content type "Broker Posts" and the author sitemap in its settings.
- **Permalinks**: with "Post name" or other pretty permalinks the addresses above are used; with plain permalinks the sitemap is at `/?fxt_sitemap=index` (robots.txt points there). Rewrite rules are refreshed automatically after an update or a change of these settings.

## 3q. Version 1.5.1 rules

- **Pages: H1, SEO title, meta description** (homepage, About and every other page, also the page holding the latest posts):
  - Box **Page: H1, SEO title and meta description** below the editor, with character counters (SEO title 50 to 60, description 150 to 160).
  - **H1**: the visible heading; empty = the page title. The breadcrumb keeps the page title. On the homepage it replaces the text of the hero heading.
  - **SEO title**: the `<title>`; empty = "{H1} - FX Trading Today" (the site name from Settings > General).
  - **Meta description**: one `<meta name="description">`; empty = no tag.
  - One H1 per page: when the content itself has an H1 block, the page header title keeps its look but is not a second H1. (Fixes the homepage, which had two H1s.)
  - With an SEO plugin (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO, Squirrly): its title and description are kept; the saved description is offered to the plugin only when it has none. The H1 field still works.
- **Compare brokers**:
  - **Founded**: the year from Broker data: research summary > Founded (the fixed "unverified" marker is gone; an empty value leaves the cell empty).
  - **Regulation** (Legal entity, Regulator, Licence, Jurisdiction, Client protection): shown only when at least one compared broker has **verified** data for the selected country (Tested resident + named legal entity whose source is "Verified at source", or "Tested" backed by published evidence; same rule as the review page). Other brokers get an empty cell in that row, so columns stay aligned. No "TBD". Group regulators stays.
  - **Local payments**: shown only when at least one broker has local payment methods for the country (Broker data: tested residents); others get an empty cell.
  - **Research**: heading "Research" (no country). Rows: Last tested, Deposit tested, Withdrawal tested, **Test Evidence** with **View Test Evidence** to the broker's published evidence page (the one for the selected country when it exists, otherwise the latest). Counts = distinct payment methods with a "Completed" test in the broker's published Test Evidence (in progress, failed and broker-stated methods are not counted); Last tested = the latest completed test date. Computed on every request, so they follow the evidence.
  - Country changes refresh the table in place; rows appear and disappear with the data.
  - **Comparison footnote**: block setting, edited right under the table preview in the editor (bold, italic, links); shown under the table, empty = hidden. Blocks saved earlier show the previous note text until edited.
  - **How to read this comparison**: ordinary blocks in the page content. Pages that still referenced the theme pattern are converted once by the update (same blocks and look; a revision keeps the previous version).
- **Test timeline: time optional**: in Test Evidence > Evidence: summary and timeline, "Date and time" has a date box and a time box. Leave the time empty and the page shows the date only (no "TBD"). Before, a date without a time was not saved at all (the browser's combined date-time box needs both). Other date-time fields (spread, execution and support tests, withdrawal requested / received) are unchanged.
- Demo: SEO title and description for Home, description for About, H1 and description for Compare (sample texts), a sample comparison footnote.
- Content export / import: the new page fields and the footnote are part of the export.
- Theme and plugin version 1.5.1.

## 3r. Version 1.5.2 rules

- **Methodology**: the score table's third column reads "What I measure" (weights, content and calculation unchanged).
- **Author sitemap** `/author-sitemap.xml`, listed in `/sitemap_index.xml`:
  - Author pages of users with published, indexable articles, Broker Reviews, Test Evidence or Broker Posts; last change = newest of that content or the last profile update.
  - Left out: authors with no published content (or only drafts, or only noindex content), "Hide this author page from search engines" in the profile (also adds noindex to the author page), Yoast "noindex author" and Rank Math noindex.
  - Built on each request; off with the rest of the sitemap while an SEO plugin provides its own.
- **Broker Posts** (new content type `fxt_broker_post`, separate from the old theme's "Broker posts (old)", Broker Reviews and Test Evidence):
  - **Broker Posts** menu: create, edit, publish, delete; list with Broker and Address columns and a broker filter.
  - Gutenberg content (core blocks; the Broker data, Trading cost calculator and Affiliate CTA blocks use the linked broker automatically), featured image, author, excerpt as the lead.
  - **Address** `/{broker-slug}/{post-slug}/`: the broker slug comes from the linked Broker Review; the post slug is edited in the sidebar (Summary > URL), independently from the title, H1 and SEO title. The same slug can be used under different brokers (`/exness/account-types/`, `/vantage/account-types/`).
  - **No conflicts**: pages, reviews, evidence, categories, authors and other existing addresses always keep their address (an existing page at `/exness/faq/` wins; a Broker Post with that slug gets `faq-2`). First segments used by content types or taxonomies are never taken. Unknown addresses answer 404 (no guessed redirect).
  - **301 redirects**: when a published post's slug, its broker or the broker's slug changes, the previous addresses redirect to the new one (last 20 kept per post). `?p=ID` addresses redirect to the canonical address. Drafts use the plain preview address.
  - **Breadcrumb**: Home > {Broker} (link to the review) > {Breadcrumb topic}, with BreadcrumbList structured data. Breadcrumb topic: its own field, else the post title.
  - **SEO**: H1 (default: title), SEO title (default: "{H1} - FX Trading Today"), meta description, canonical URL; "Hide from search engines" in the Summary panel; SEO plugins keep control as on pages.
  - **Sitemap**: `/broker-posts-sitemap.xml` with published, indexable posts linked to a published broker.
  - Author pages list Broker Posts with the articles.
- **Markdown import** (1.5.2 update):
  - Also on **Broker Posts**: "Import Markdown" under each post in the list, the editor button, the ⋮ menu and the sidebar panel; **Broker Post template** (`broker-post-template.md`) on Broker Reviews > Markdown import (also linked in the Broker Posts menu); `[[affiliate-cta]]` uses the linked broker.
  - New choice **At the selected position** (Broker Reviews, Broker Posts, Test Evidence): click a block first, then open Import Markdown. The blocks go right after the selected block (after the last one of a multi-selection), inside the same group or column; after a whole list when a list item is selected; a selected empty paragraph is filled. It is the default when a block is selected. Without a selection the choice is not offered and the dialog explains how to use it. **At the end** and **Replace existing content** (with confirmation) work as before. Undo restores the previous content; nothing is saved until Update.
- Phones: long "sample data" notes wrap; the article / Broker Post content column never grows wider than the screen.
- Demo: three Broker Posts (sample data): `/exness/account-types/`, `/exness/deposit-and-withdrawal/`, `/icmarkets/trading-fees/`.
- Content export / import: Broker Posts, their broker link (remapped), breadcrumb, SEO fields and earlier addresses are exported; addresses on staging use the staging domain.
- Theme and plugin version 1.5.2.
- **Country content block** (1.5.2 update, block inserter: FX Trading Today > Country content): different content for the visitor's country situation.
  - Four fixed cases, each holding any blocks: **No country selected**; **Restricted** (the broker does not accept residents of the selected country: the country is not ticked in its "Accepting residents" list); **Accepted** (the country is ticked); **Not confirmed** (optional: the broker's list is not set yet, or no broker is linked; empty = nothing shown). The same rules as the review pages; a country is never shown as accepted without data.
  - **{nation}** anywhere in the text of a case shows the selected country's name (also inside attributes such as a link title). While no country is selected it shows the fallback text from the block settings ("your country" by default).
  - **Broker**: by default the Broker Review being shown, or the broker of a Broker Post; choose one in the block settings for other pages.
  - Only the visitor's case is visible. When the visitor picks another country the content switches at once without a reload, on every page type, and also when a page cache served the page for another country. Search engines (no country) see the "No country selected" case.
  - No wrapper element: the inner blocks are styled like the rest of the content (headings, spacing).
- **Asset versions** (1.5.2 update): theme and plugin CSS / JS addresses end with the version plus the file's change time (`?ver=1.5.2.1797353026`), so after installing an updated zip with the same version, browsers, LiteSpeed Cache and CDNs load the new files (new blocks appear in the editor without clearing caches).

## 4. Country, cache, privacy

- The country is a **preference**: `?country=XX` > cookie `fxt_country`. With neither, **no country is selected** (1.4.9: there is no default country any more). The site **never reads location** and never guesses a country.
- Changing country on the home page and the compare page refreshes the affected regions through REST (`/wp-json/fxt/v1/render`) without a page reload. Review, evidence and directory pages reload.
- **Full-page cache** (Varnish, WP Rocket, Cloudflare APO…): the cache must vary on the `fxt_country` cookie, or bypass cache when that cookie exists. Otherwise visitors see the cached country.
- Compare, directory and the country parameter all work **without JavaScript** (GET forms).
- Evidence data: the fields Trading account / Account holder / Bank / Reference are **masked automatically on save** (they keep only the last 4 digits and initials). The original value is never stored.

## 5. Developer notes

- Templates: `front-page.php`, `page.php`, `templates/page-wide.php` (tool pages), `templates/page-document.php` (TOC + byline), `single.php`, `single-fxt_broker.php`, `single-fxt_evidence.php`, `author.php`, `home.php`, `archive.php`, `search.php`, `404.php`.
- Override a plugin view from the theme: copy `fxt-core/views/<view>.php` to `fx-trading-today/fxt-core/<view>.php`.
- Data cache: transient `fxt_core_brokers_v1`, cleared automatically when a broker, term, meta or setting is saved.
- Security: every output is escaped; meta boxes, term fields and user fields use nonces + capability checks; settings use the Settings API; the REST endpoint is read-only and accepts only an allowlist of views and a same-site `base`.
- Structured data: BreadcrumbList, Review (`reviewRating` is emitted only when the Sample data label is off), ProfilePage/Person.

## 6. What was tested (WordPress 6.7, PHP 8.4, SQLite)

- `php -l` for every file; PHP debug log has no notices or warnings from the theme or plugin.
- All 23 demo posts and pages open in the **real Gutenberg editor** with every block valid (no "unexpected content").
- 47/47 Playwright checks pass: country picker (refreshes regions, cookie), compare (replace, remove, compare all, collapse, URL sync), directory (live search, filters, chip, country), TOC, evidence viewer (masking, Escape, focus return), mega menu, search button, mobile drawer, no horizontal scroll at 390px on 7 page types, and the no-JS paths.
- Remove demo content → import again: no duplicates, and no links pointing at deleted pages.
- Save round trip: meta box → front end → reload editor.
- Screenshots compared with Prototype V3 at 1440px and 390px.

## 6b. Acceptance checks (version 1.1)

22/22 automated checks through the admin screens pass: editing a broker updates the review, homepage and compare page; category scores recalculate the overall score; editing a weight updates the homepage, the Methodology page and the score card; an invalid total is rejected; adding test evidence updates the index, the country filter and the review, and sensitive values are masked on save; editing the author updates bylines and author boxes; editing the menu updates the header and mega menu; the country selector lists all 250 countries A–Z. Every demo page still opens valid in Gutenberg and all 47 interaction checks pass.

## 6c. Acceptance checks (version 1.2)

63/63 automated checks through the admin screens and the frontend pass (headings and outline, country filter default/eligibility/order/privacy/no-JS/REST, count and grammar, methods tested and its reaction to publishing or unpublishing evidence, source labels including "Needs review", label/heading/note/option edits, hidden filters, filter order, placeholder safety, tab saving, importer rerun). The 47 interaction journeys, the 22 version 1.1 checks and the block-validity check of all 23 demo items still pass; the PHP log stays empty. Computed styles of the former headings are identical to version 1.1.

Upgrading from 1.1: no re-import needed. Legal entities saved with the old "Verified on official register" checkbox read as "Verified at source" until saved again. Facts without a classification show "Source not classified" until an editor sets one. Filter text uses the defaults until the new settings tab is saved. The directory now uses its own country filter, so links such as "All brokers for Vietnam" only pre-select a country that qualifies.

## 6d. Acceptance checks (version 1.3)

53/53 checks through real admin screens and the browser pass: in-place country change on reviews (badges, context, sections, verdict, table of contents, author box kept), restore on accepted countries, unknown eligibility untouched, persistence across reviews / homepage / compare / evidence pages, `?country` in the URL, a page cached for another country corrected on load, directory `?market`, evidence Last updated, affiliate label, Review page settings, country and broker-country overrides with priority, section toggle in Gutenberg, block validity, importer rerun keeping admin text. The 63 version 1.2 checks, 47 interaction journeys, 22 version 1.1 checks and the block-validity check of all 23 demo items pass.

Upgrading from 1.2: no re-import needed for the selector, evidence and button changes. To hide sections on existing reviews, wrap them in a **Country eligibility section** block and put the verdict quote in a **Trader verdict** block (or re-import the demo for the demo reviews). Links to the directory with `?country=` should use `?market=`.

## 6e. Acceptance checks (version 1.4)

31/31 checks through the broker edit screen and the frontend: two separate boxes, full checklist with search / selected-only / select-clear / count, migrated ticks, accepted vs not accepting, availability source in Quick Facts, count of ticked countries only, entity named by country and shown only for tested residents, independence of the two sections in both directions, homepage / comparison / directory following the list, empty list = pending, importer restore. All earlier suites pass (v1.3 51/51, v1.2 63/63, journeys 47/47, v1.1 22/22) and every demo item is valid in Gutenberg.

## 6f. Acceptance checks (version 1.4.1)

20/20 checks: site default under the author line (reviews, evidence, articles when enabled), placement right after the author line, per-page custom / hide / back to default, links kept and scripts removed, inline label through the toolbar (four labels, selected text, cursor insert, link + new tab), frontend markup (link vs plain text), Source label block, blocks valid after reload. All earlier suites pass (v1.4 31/31, v1.3 51/51, v1.2 63/63, journeys 47/47, v1.1 22/22), every demo item is valid in Gutenberg and the PHP log is clean.

## 6g. Acceptance checks (version 1.4.2)

60/60 checks through the broker edit screen, Settings and the frontend: broker name on the buttons with a long SEO post title, `{broker}` placeholder, affiliate URL and rel kept; regulatory chain hidden for broker-stated data, shown for verified data in a tested country only; entity map licence numbers and neutral "Not available"; add / rename / reorder / remove account fields with stable IDs, display options (order, hidden column, heading), values kept; calculator figures checked by hand (1.0 pip x $10 = $10.00 per lot, $7 round turn, $3.50 per side x 2, opening only, cent lot size, gold contract size, USD/JPY with and without a rate, N/A for unknown data), volume presets edited and reordered; source label above / below / in each row / between rows, row source, core Table label row and inline label, toolbar button in table cells; score card and hero without overflow on 6 reviews x 5 widths; 1.4.1 data migration; importer restore. All earlier suites pass (1.4.1 20/20, 1.4 31/31 with the chain check updated to the 1.4.2 rule, 1.3 51/51, 1.2 63/63, journeys 47/47, 1.1 22/22), every demo item is valid in Gutenberg and the PHP log is clean.

## 6h. Acceptance checks (version 1.4.3)

46/46 checks: cost fields in every account type (numbers stored as numbers, 0 kept, empty = N/A, unit separate, other data preserved); LOT input position, default, min and step; brief example (Standard 8 / 24: 0.01 = $0.08 / $0.24, 0.10 = $0.80 / $2.40, 1.00 = $8.00 / $24.00, 10.00 = $80.00 / $240.00) plus 2.37, 1000 and 0.3 x 6.125; same LOT for all accounts; no page reload; invalid lots (0, -1, 0.005, 1.234) and normalisation; unit after letter codes; responsive at 360 px; still working after the review body is refreshed; new account type and edited costs appear without code changes; score card section with the same score as the header, updated by a category edit, responsive; 1.4.2 migration; demo import; version. All earlier suites pass (1.4.2 40/40 without its old calculator checks, 1.4.1 20/20, 1.4 31/31, 1.3 51/51, 1.2 63/63, journeys 47/47, 1.1 22/22), every demo item is valid in Gutenberg and the PHP log is clean.

## 6i. Acceptance checks (version 1.4.4)

60/60 checks (after the entity map hotfix): commission fields and storage (numbers, 0 kept, empty N/A); calculator headings, totals at 1.00 / 0.01 / 10 / 2.55 lots, N/A rules, unit on every value, no reload, invalid lot, phone cards; ISO entity keys (trim, case, exact match, KHM not KH, outside Tested residents, legacy link and single-entity brokers, normalisation); Entity map for {Broker name} with every entity and licence numbers, same for every country, broker-stated rows labelled, chain removed; Risk and Numbered list styles offered, semantic tags, icons and counters incl. nested, no bullets; source label size identical in tall, long and nested list items and at 360 px; evidence intro at 1440 / 1920 / 2560 / 360 px; media library loaded, Choose image, gallery add / remove, saved and shown, cleared; new categories shown, edited, hidden when empty, added back, masking; 1.4.3 migration split; demo import. Earlier suites pass with their 1.4.3 / 1.4.2 / 1.4 checks updated to the 1.4.4 rules where the brief changed them (calculator columns, entity map per country, ISO keys): 1.4.3 46/46, 1.4.2 40/40, 1.4.1 20/20, 1.4 31/31, 1.3 51/51, 1.2 63/63, journeys 47/47, 1.1 22/22. Every demo item is valid in Gutenberg and the PHP log is clean.

## 6j. Acceptance checks (version 1.4.5)

38/38 checks: Numbered list saved and shown as `ol`/`li` incl. nested lists, editor switch to ordered, legacy `ul` printed as `ol`, styling unchanged, valid blocks; spread box hierarchy (account > session > instrument), add / edit / reorder / remove at every level, session images add / replace / reorder / remove, saved and shown in order under the right session; frontend headings, tables with only used columns, empty fields and sections hidden, no global image section; 1.4.4 migration (grouping, descriptions, images kept, attachments not deleted, saved on update); index intro at 360 / 768 / 1024 / 1440 / 1920 / 2560 / 3840 px; demo import; version. Earlier suites pass: 1.4.4 60/60, 1.4.3 46/46, 1.4.2 40/40, 1.4.1 20/20, 1.4 31/31, 1.3 51/51, 1.2 63/63, journeys 47/47, 1.1 22/22. Every demo item is valid in Gutenberg and the PHP log is clean.

## 6k. Acceptance checks (version 1.4.6)

51/51 checks on WordPress 6.7 and 51/51 on WordPress 7.1, plus 21/21 on both versions for the entity map caption and H2 IDs:
- **Entity map caption:** `<caption>` as the first child of the table, no separate heading, visible above the table, same for every broker.
- **H2 IDs:**
  - Every H2 of a review has an ID; IDs set in the editor are kept; the table of contents uses them.
  - Generated IDs remove accents (Vietnamese) and are unique on the page (repeated text, IDs set further down); H3 untouched; stored content unchanged.
  - Editor panel: placeholder, cleaning, duplicate warning, "Use the heading text", no panel for H3, saved as core markup, blocks valid after reload, IDs used on the site.
- **Source labels:**
  - Settings tab saved from the admin form, other tabs kept.
  - Text before, custom names, note after on review lines, data labels, cards and the "Needs review" state.
  - Stored sources unchanged; inline labels keep their text.
  - "No text before the label"; site-wide hide (no lines, rows or labels).
  - Broker data and Source label block overrides (show, hide, custom name, text before, note).
  - Editor controls and names; valid blocks; 360 px.
- **General summary:**
  - Visual and Text editor in the box, saved through Gutenberg (paragraphs, bold, italic, link, list; script removed).
  - Placement author line > summary > hero; same width as the header text.
  - Independent per review; hidden when empty or blank; 360 and 768 px.
- **Meta description:**
  - Live counter short / good / long; one line of plain text.
  - One escaped tag in the head; not shown on the page; not generated from the summary.
  - Simulated SEO plugin: its own tag kept, our text offered only when it has none; no tag on other pages.
- **Other:**
  - Other broker data unchanged by a save.
  - Demo import (five reviews with summary and a 150 to 160 character description, FP Markets empty).
  - Version 1.4.6.

Earlier suites pass: 1.4.5 38/38, 1.4.4 60/60, 1.4.3 46/46, 1.4.2 40/40, 1.4.1 20/20, 1.4 31/31, 1.3 51/51, 1.2 63/63, journeys 47/47, 1.1 22/22. Every demo item is valid in Gutenberg and the PHP log is clean.

## 6l. Acceptance checks (version 1.4.7, WordPress 6.8.3, PHP 8.3, SQLite)

58/58 checks:
- **Footnote**:
  - Box with the WordPress editor and a basic toolbar.
  - Saved with links, bold and italic; lists, images and scripts removed; other broker data unchanged.
  - Shown directly under the calculator table, formatting kept; independent per review; hidden when empty.
  - Calculator still recalculates; 360 px wraps without horizontal scroll.
- **Templates**:
  - Admin page with both download buttons and the mapping table; files downloaded identical to the plugin files.
  - Not served without login or without the security token.
  - Required sections present, no em dashes.
- **Conversion and access**:
  - H1 to H6 (H1 as H2 with a note); paragraph formatting; raw HTML shown as text.
  - Nested and ordered lists, quote, table with alignment, separator.
  - Media library image with attachment and caption; missing image skipped with a note; `javascript:` link removed; core blocks only.
  - Over 1 MB and other post types refused; visitors refused, contributors refused on a published review.
- **Editor**:
  - Panel on Broker Review and Test Evidence, not on articles.
  - Empty and wrong-file messages; file upload into the text box; Append by default.
  - Preview with summary, rendered blocks and destination, nothing changed during the preview.
  - Append keeps existing blocks and adds at the end, with a snackbar.
  - Saved as native blocks; meta unchanged; valid after reload; edited and saved; theme styles, H2 ID and table of contents on the site; 360 px.
  - Replace on a test evidence record: preview counts, confirmation step (button disabled, data blocks explained), leaving without confirming changes nothing, only imported blocks after replace, evidence data unchanged, valid after reload, Undo restores the content.
- **Other**: demo footnotes; version 1.4.7.

Also run on this version:
- 1.4.6 suite: 51/51.
- 1.4.6 additions (entity map caption, H2 IDs): 21/21.
- A rebuilt regression smoke suite: every published item and archive renders without PHP errors, no horizontal scroll at 360 px on seven page types, table of contents and H2 IDs, numbered lists as `<ol>`, entity map caption, source labels, score card, summary, meta description, calculator at LOT 10 and invalid lot, country regions through the REST route, directory, compare, nested spread tests, Test Evidence index width, every demo item valid in Gutenberg, PHP log clean.

The per-version suites of 1.1 to 1.4.5 were not available in this build environment; their main behaviours are covered by the smoke suite.

## 6m. Acceptance checks (version 1.4.8, WordPress 6.8.3)

67/67 checks:
- **Source labels**:
  - Demo line with two labels.
  - Each label's own type and link; new tab with `noopener noreferrer`.
  - Custom name keeps the type; `javascript:` link ignored; text before, between and after in order; hidden label and its texts removed.
  - Blocks from before 1.4.8 unchanged; site-wide Hide still applies.
  - Editor: one panel per label, add, reorder, remove, edit, old block converted on edit, valid after reload, result on the site.
- **Affiliate CTA**:
  - Link from the broker's Affiliate URL with `rel="sponsored nofollow"`; theme button style.
  - No URL: no button and no placeholder link; changing the URL updates every button.
  - Default label "Visit {broker}"; options (label with `{broker}`, secondary, full width, same tab); nothing outside a broker review.
  - Editor: valid blocks, controls without an address field, preview.
  - Markdown `[[affiliate-cta]]` (Broker Reviews only); full width without horizontal scroll at 360 px.
- **Evidence**:
  - No session gallery and no image loaded with the page; Evidence column after Instrument with the right counts; no column when no instrument has images.
  - Dialog per instrument and session: title, 1 / 2, Previous / Next disabled at the ends, position announced, arrow keys, large image with its aspect ratio.
  - Escape, close button and click outside close it; focus inside, then back on the button; page scroll locked, then restored.
  - Images never mixed between instruments or sessions; 768 px and 390 px (button in view, dialog fits, swipe, no horizontal scroll).
- **Admin data**:
  - Session images from earlier versions not shown and not auto-assigned; notice and Unassigned gallery.
  - Gallery per instrument; "Assign to" lists only that session's instruments and moves the image.
  - Reorder; saved per instrument with order kept; attachments kept; 1.4.4 rows give images to their instrument.
  - Add from the Media Library; button shown on the site.
- **Markdown import entry points**: list row action opening the dialog, header button, ⋮ menu item, admin page record picker.
- **Demo and version**: six labelled sample images not duplicated on re-import, demo blocks, version 1.4.8.

Also on this version: 1.4.7 suite 58/58, 1.4.6 suite 51/51, 1.4.6 additions 21/21, regression smoke suite 13/13 (every demo item valid in Gutenberg, PHP log clean). Checks of earlier suites that read UI texts changed on purpose in 1.4.8 (Source label sidebar, Markdown import page buttons, the demo "Sources:" line) were updated.

## 6n. Acceptance checks (version 1.4.9, WordPress 6.8.3, two sites: production and staging)

62/62 checks:
- **Evidence page**: no "Other test countries" chips and no Country field; evidence data in admin unchanged.
- **Country selector**: no country without a cookie (prompt, empty header chip, nothing inferred); compare page asks for a country; edited prompt from Settings shown with `{broker}`; Thailand chosen in the dialog shows "Accepting residents" without reload and is kept on the next page; Afghanistan shows "Not accepting residents"; a broker without an accepting list shows "Unknown"; REST refresh with no country returns the prompt; prompt fits at 360 px.
- **Export**: administrators only, progress and one .zip download; manifest, data and media; every content type; broker data, settings and menus; status, slug, dates and identifiers; production content unchanged (fingerprint before and after); import on the same site refused.
- **Import** (staging): preview with create / update / skip / staging-only and every record listed; confirmation required; batches with progress; dates, status, author, categories and tags; media file and sizes identical; a different staging file at the same path kept; attachment IDs in blocks, classes and featured image; image URLs; internal links to staging, external, look-alike host and affiliate links kept; broker ID in blocks; URLs in custom fields (also JSON-escaped); author photo, evidence > broker, key pages, front page, menus; identifiers stored; staging-only content kept; new author not an administrator.
- **Parity**: 9 pages x 4 country states (none, Thailand, Vietnam, Afghanistan) identical on production and staging apart from IDs and host.
- **Repeated imports**: same file again creates and updates nothing; counts of posts, media, meta, terms, users and files unchanged, no duplicate meta; production change and staging edit shown as updates; "Update existing content" off keeps staging; on brings the production version.
- **Trash and roll back**: staging-only content trashed only when ticked, restored by roll back; a simulated failure mid-import is reported, roll back returns staging to its exact previous counts; history and logs.
- **Security**: PHP file, path traversal, double extension, unexpected file, foreign format and non-zip refused; a script disguised as an image not written; editors and visitors refused (page, steps, downloads); private folder protected.
- **Gutenberg and layout**: imported QA post, review, evidence and home valid in the editor; Tools page without horizontal scroll at 390 px; version 1.4.9; PHP logs clean on both sites.

Also on this version: 1.4.8 suite 67/67, 1.4.7 suite 58/58, 1.4.6 suite 51/51, 1.4.6 additions 21/21, regression smoke suite 13/13. The 1.4.8 version check now accepts later versions.

## 6o. Acceptance checks (version 1.5.0, WordPress 6.8.3, production + staging)

46/46 checks:
- **Test Evidence index**: no country name, filter, Country column or country link (no country, Thailand selected, old `?evidence_country=VN` link); cards "{broker} test evidence" with tests and date; tests in progress keep broker, deposit, withdrawal, date; evidence data in admin unchanged; reviews keep their country information; "Show countries" brings countries back; Gutenberg valid with the switch off by default.
- **Country selector**: nothing selected by default with the new message; old default text updated once, custom text kept and shown.
- **Link 2**: default "Methodology / How we run payment tests" with the same address; edited in Settings and shown; empty falls back to the default; saving the tab keeps other settings.
- **Sitemap**: index and every child sitemap 200, `application/xml; charset=UTF-8`, valid against the sitemap 0.9 structure (xmllint); every published URL is the canonical permalink with its exact modified date; home once; drafts, private, scheduled, password-protected, noindex (own and Yoast) left out; non-ASCII address and special characters valid; publish / edit / trash / delete reflected at once; several child sitemaps with 404 beyond; robots.txt line once, absent when the site is hidden; `/wp-sitemap.xml` and `/sitemap.xml` 301; steps aside for an SEO plugin; switched off: WordPress sitemap in use; plain permalinks; editor "Hide from search engines" saves and updates the sitemap; titles, canonical, meta description and robots intact; every sitemap URL answers 200.
- **Sync**: after export and import, staging serves its own sitemap with staging addresses, the noindex page left out, the Link 2 text and the index without countries.
- Phone 360 px without horizontal scroll; version 1.5.0; PHP logs clean on both sites.

Also on this version: 1.4.9 suite 62/62, 1.4.8 67/67, 1.4.7 58/58, 1.4.6 51/51, 1.4.6 additions 21/21, regression 13/13 (version checks now accept later versions).

The sitemap schema check uses the element structure of the sitemaps.org 0.9 schemas re-typed for the test (the official schema files could not be downloaded in the test environment).

## 6p. Acceptance checks (version 1.5.1, WordPress 6.8.3, production + staging)

37/37 checks:
- **Pages**: defaults (H1 = title, "{H1} - FX Trading Today"); editor box with counters; custom H1 (breadcrumb keeps the title), custom SEO title, one description; clearing each field; homepage H1 field replaces the hero text; content with its own H1 keeps one H1; every page, review, evidence and blog page has one H1, one title and at most one description; with an SEO plugin its title is kept and one description is printed.
- **Compare**: Founded from Broker data; regulation rows hidden without verified data, shown with aligned empty cells when one broker is verified, hidden again for a country without data, updated in place when the country changes; Local payments shown or hidden with aligned empty cells; Research heading without country, "Test Evidence" row and "View Test Evidence" link to the evidence page; deposit and withdrawal counts equal the completed methods and follow changes (in-progress not counted, same method counted once); no-country state.
- **Footnote and read guide**: demo footnote under the table with bold and link; earlier blocks keep the previous note; kept after a country change; edited in the editor with bold and italic; empty = hidden; the read guide is valid core blocks, edited as a block; a page still holding the pattern reference is converted with a revision.
- Phone 360 px; export / import carries the page fields and blocks to staging; version 1.5.1; PHP logs clean.

Test timeline (6/6): separate date and time inputs with existing values split, also in new rows; a step saved without a time keeps its date, other steps unchanged; the page shows the date only for it (no TBD) and date + time for the others; sanitizing keeps date only or date + time and drops a time without a date; other date-time fields still need a time; PHP log clean.

Regression: every demo item renders without PHP errors in three country states and is valid in Gutenberg (24), no horizontal scroll on key pages at 360 px.

## 6q. Acceptance checks (version 1.5.2, WordPress 6.8.3, production + staging)

40/40 checks:
- Methodology column "What I measure", weights total unchanged.
- Author sitemap: in the index, valid; author with content and its last change; new author, draft-only author and admin left out; added when content is published (also Broker Posts only); profile option hides it and adds noindex; Yoast noindex respected; back after unticking.
- Broker Posts: demo address 200 with canonical; breadcrumb Home > Exness (review link) > Account Types and valid BreadcrumbList; one H1, SEO title, one description; broker data and calculator from the linked broker; custom H1 and default SEO title; existing addresses unchanged; unknown addresses 404 without guessed redirects.
- Admin: menu, list columns and broker filter; new post with broker, H1, description, featured image and author; same slug under another broker; breadcrumb topic edited independently; slug change and broker change with 301 from every earlier address; editor URL panel `/{broker}/` + editable slug; valid blocks; broker slug change moves posts with a 301; page at the same path wins (`faq-2`); drafts use the preview address; `?p=` 301 to the canonical address.
- Sitemaps: Broker Posts sitemap exactly the published, indexable posts with a broker; noindex Broker Post; index valid; SEO plugin present: sitemaps and title left to it.
- Export / import to staging: Broker Posts with broker link, addresses, breadcrumb and sitemap; staging author sitemap.
- Phone 360 px; demo marking; version 1.5.2; PHP logs clean.

Markdown import update (13/13): Broker Posts row action, menu link, help page picker and template; `[[affiliate-cta]]` in Broker Posts; default "At the selected position" naming the block; insertion right after a selected heading with the rest unchanged; inside a group; after a list for a selected list item; empty paragraph filled; no selection: choice not offered, default "At the end"; "At the end" with a selection; saved content valid and in order on the page; Replace with confirmation; same choice on Broker Reviews; PHP log clean.

Sitemap status update (9/9): no-cache headers; XML sitemap tab with switch, index link and per-sitemap counts (Broker Posts, Authors); left-out Broker Posts with reasons and edit links, drafts counted; switch value kept after the move; left-out author with reason; publishing a Broker Post from the editor lists it at once and purges the index, Broker Posts and author sitemap addresses; Refresh sitemap rebuilds missing rules (author sitemap 200 again) and purges; SEO plugin message; PHP log clean. Re-run after it: 1.5.2 suite 40/40, Markdown import 13/13, regression 4/4.

Country content block update (17/17): no country: only that case, {nation} = fallback; no wrapper (H2 keeps the content style); empty optional case prints nothing; Vietnam picked in the dialog: accepted case with "Vietnam" without reload; Singapore: restricted; reload renders the saved country on the server; {nation} in a link title; page cache copy for "no country" switched on load; broker review body re-rendered for Indonesia: restricted; page with a chosen broker (FP Markets) and its own fallback; page without broker: "Not confirmed"; phone 360 px; editor: block in the inserter, four labelled cases, saved and valid after reload; PHP log clean. Re-run after it: 1.5.2 suite 40/40, sitemap 9/9, Markdown import 13/13, regression 4/4.

Also on this version: 1.5.1 suite 37/37, Test timeline 6/6, regression 4/4 (24 demo items in three country states, Gutenberg validity, phones).

## 7. Known differences from the prototype

- The prototype pointed the "Visit broker (affiliate link)" button at its own page. The demo leaves `Affiliate URL` empty, so the button is hidden until a real link is entered.
- Reading time is estimated from word count. The prototype used fixed numbers.
- Overall scores are calculated from the weights. Pepperstone's demo category scores were adjusted slightly so the calculated score (4.4) and the order match V3.
- The audience card ("Vietnam, Exness") is now read from the real Test Evidence, so its row labels follow the data ("Local bank transfer withdrawal", "Customer support").
- "Latest research" uses the **Query Loop** block over Posts, so it lists articles. The prototype mixed in reviews and evidence pages, which have their own blocks.
