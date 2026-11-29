# Changelog

All notable changes to Éclair CMS are recorded here. Release notes for each version, with screenshots and upgrade instructions, are published on [GitHub Releases](https://github.com/Jacckisback/eclair-cms/releases).

## 2.6.0 — 2026-11-29

**Your AI can now steer the whole site, not only write for it, and it still changes nothing without you.** Through the MCP connector, Claude or ChatGPT can propose a new look, rearrange the sections of a page, prepare menus, categories and redirects, and read Éclair's own analysis. Every one of these is a proposal that opens in the usual screen of the administration, where you check it and save it. This release also adds webhooks, a third role, a shareable preview link, and the precise business type in structured data. A site that turns none of this on behaves as in 2.5.0, and its public pages do not change by a byte.

### Added

- **Design through the MCP connector** (`get_design`, `propose_design`): the AI reads the current look and the allowed values (five colours, the heading typefaces, the layout choices, the shipped directions and the method), then proposes one art direction. Never CSS: only Éclair's own settings, validated by `Design::normalize`, which corrects the contrasts (WCAG) and tells the AI which colours it adjusted. The proposal opens in Settings › Appearance as the selected card, shown in the live preview on the real pages; it is applied only when the person saves. Administrators only.
- **Site structure through the connector** (`get_structure`, `propose_menu`, `propose_category`, `propose_redirect`): the proposal opens in Menus, Categories or Redirects with the usual form prefilled. A redirect is never proposed from the address of a published page or from a reserved address.
- **Separate rights per connection**: the consent screen now lists two optional rights next to writing, "Propose a new look" and "Propose menus, categories and redirects", as checkboxes ticked when the account holds the matching right. The rights of each connection are shown in Settings › AI assistant; an account that loses a right takes it away from its applications at once. A connection made before 2.6 has none of them: reconnect the application.
- **`update_sections`** (connector and built-in assistant): replace, insert, move or remove a section of an existing page or article (banner, features, FAQ, button, quote, video, divider…). `get_content` now returns the numbered outline of the sections. Same rule as `update_content`: a draft is updated (undoable), published content gets a proposal. A banner removed from the top brings the page title back as the H1.
- **`get_analysis`**: the SEO, GEO and Design scores of a content and every point to fix, as the editor shows them; without an id, the published contents with the lowest scores.
- **Linked translations**: `create_draft` takes `translation_of`, which links the draft to its original (hreflang once both are online).
- **Tools declared by features**: a feature's manifest can add tools to the connector (`mcp[]`: name, description, handler, right, declarative parameters cleaned by the core). Shipped: AI crawlers (`get_ai_visits`), Editorial calendar (`get_plan`, `add_plan_idea`) and Visits (`get_visits`). The names of the core tools are reserved.
- **Ready-made commands** (MCP prompts): New article, Improve a page, Site audit, New look, Finish the migration, each written for the tools the connection really holds.
- **Connector log**: Settings › AI assistant lists the latest things the connector wrote or proposed (application, account, time, link). Reads are not logged, and the text sent by the AI is never copied there.
- **Events for features** (`events[]` in the manifest): `content.published`, `content.updated`, `content.unpublished`, `content.scheduled`, `content.deleted`, `message.received`. Listeners are called after the response; nothing is read when no feature listens; a bulk import triggers nothing.
- **Webhooks** (shipped feature, off until added): a signed JSON `POST` (HMAC-SHA256 in `X-Eclair-Signature`) to a public `https://` address for each ticked event, for Make, Zapier, n8n or a script. One attempt, 5 seconds at most, redirects never followed, 120 deliveries per hour at most, never to the server itself or a private network. Scheduled articles are announced when they go online. The signing key is kept outside backups; the page lists the last 30 deliveries.
- **Internal links (site-wide audit)**: a new screen (Content right) checks the whole site at once, on top of the per-page analysis: broken internal links with their reason (no page, draft, scheduled, shop closed; anchors, parameters, trailing slashes, absolute URLs, redirects, `/?p=123` aliases and `.md` versions are understood, and broken menu links are reported too), orphan pages (pages you cannot reach from the home page or a menu by following the links the site displays), content no text ever links to, key phrases targeted by several contents of the same language, content without a key phrase or without an internal link, and the links received and given by each content. Translations never create false positives. A short dashboard card appears when there is something to fix; it only reads the stored result. `get_analysis` (connector) adds the audit to its site overview. Nothing is computed on public pages: the audit runs on demand (about 30 ms for 500 contents, 0.5 s for 10,000, measured locally), is stored, and goes stale when content, menus, redirects, categories, media or settings change. Limits: 10,000 contents, 20 seconds; beyond them the screen says the analysis was limited to the most recent contents.
- **Visits** (shipped feature, off until added): where visitors come from, and how many arrive from an AI assistant (ChatGPT, Perplexity, Claude, Gemini, Copilot…). `index.php` records each *arrival* on the site (no referrer, or an external one; never internal navigation, a prefetch, a declared robot or a signed-in person) with its hour, its page and its source: the referrer's host or the link's `utm_source`. Never the IP address, the user agent, a cookie, an identifier or the full referrer. Daily log capped at 256 KB, kept 13 months, outside backups; nothing is written or loaded until the feature is added. Screen for 7, 30 or 90 days, and the `get_visits` connector tool.
- **Passkeys (WebAuthn)**: sign in without a password from My profile › Passkeys (up to 5 per account: phone, computer, password manager, security key). User verification is required, so a passkey stands for both factors and no 2FA code is asked; the password keeps working. The server checks the challenge (single use, 5 minutes), the exact origin, the site identifier, the flags, the signature (ES256, RS256 or EdDSA, with PHP's own openssl or sodium) and the signature counter, with the same attempt limits as the password. No attestation, no library, no third party. Adding a passkey asks for the password again; a session opened with a passkey asks for it before sensitive actions; a password reset (administrator or FTP rescue) erases the account's passkeys. Needs `https://` on the site's official address, with a domain name.
- **Google Search Console** (shipped feature, off until added): the queries, clicks, impressions, CTR and average position of the site over the latest 28 days Google has data for, compared with the 28 days before; top queries, top pages, and the queries "within reach" (position 5 to 20). Read-only, through a Google service account whose JSON key is pasted once (kept in the feature's secrets, outside backups, never shown again); Éclair signs the token request itself (RS256, no library) and calls two Google hosts only. Figures are cached and refreshed at most every 12 hours; no public page and no dashboard view calls Google. The connector gets `get_search_performance` (overview from the cache, or the queries of one page, 10 page lookups an hour).
- **Contributor role**: writes and edits drafts and uploads images; cannot publish, schedule, change, unpublish or delete content that is online, change or delete an image, or see messages and settings. The rule lives in `Content::save`, so it holds on every path (editor, API, AI assistant, MCP connector, features). The editor hides "Publish" for this role.
- **Shareable preview link**: in the editor of a saved draft or scheduled content, "Share preview" creates a secret link valid for 7 days, shown once, revocable, one per content. Only the SHA-256 of the token is stored (outside backups); a wrong, expired or revoked token gets the site's ordinary 404; ten refused addresses in ten minutes block that network for fifteen; the page is never cached, `noindex`, `no-referrer`, without session or cookie. Not available to contributors.
- **Five showcase blocks**: testimonials, pricing (offers with their included points, one highlighted offer), gallery (media-library images as responsive WebP), numbered steps and key figures, in the block editor and in Visual mode. Semantic HTML, theme variables only (dark mode and art directions included), no script, no structured data (no `Review`, no `HowTo`). Their CSS (`app/theme/blocks.css`) is inserted only in the pages that contain the block: every other page keeps its bytes. The assistant and the connector can compose them (`create_draft` sections, `update_sections`) and rewrite their texts; testimonials, prices and figures only ever come from the person.
- **Precise business type**: Settings › SEO › Address and opening hours offers 24 activities (restaurant, bakery, plumber, hair salon…), emitted as the schema.org sub-type of `LocalBusiness`. Without a choice, nothing changes.

### Changed

- The AI-crawler log no longer records technical `/_eclair/…` addresses.
- The outbound-address check (https, public host, pinned IP) moved from `AiImage` to `Net::pin`, shared with webhooks.
- Admin notices that quote a long address or e-mail no longer overflow on a phone.
- The dashboard loads the internal-links audit only once an audit exists.
- **Budgets raised** (`tools/budgets.json`), for the features above: archive 920,000 → 1,075,000 bytes (measured 916,730 → 1,063,888, +147 KB compressed: Google Search Console 39 KB, Visits 14.4 KB and Webhooks 13.1 KB, three shipped features never loaded until a site adds them; core texts in 6 languages 25.8 KB; core code 33.5 KB; admin views and assets 11 KB), installed core size 1,510,000 → 1,565,000 (measured 1,548,132), cold home memory 2,500,000 → 2,600,000 (measured without OPcache, compiled code included: 2,238,928 → 2,292,568 on PHP 8.3, 2,537,024 on PHP 8.5). Public pages are byte-identical (HTML 22,287, CSS 17,541, JS 2,525 bytes), still served by 1 PHP file from the cache and 26 when generated; the dashboard loads the same 38 files and the login page the same 19 until an account has a passkey.

## 2.5.0 — 2026-11-20

**News sites can now be fed without you: the MCP connector can publish the articles it writes, if you allow it.** Scheduled tasks in Claude or ChatGPT research, write, illustrate and publish, while the site itself checks each article before it goes online. Off by default: a site that does not turn the option on behaves exactly as in 2.4.0.

### Added

- **Automatic publishing through the MCP connector (optional, off by default)**: for news sites fed by scheduled tasks in Claude or ChatGPT. Settings › AI assistant › Automatic publishing (password asked again), then each app must be reconnected: the consent screen announces the right to publish and always asks for the password. The new `publish_content` tool publishes or schedules (up to 30 days ahead) only an article, created through the connector by the same administrator account, with SEO and GEO scores of at least 70, 300 words, a summary, a featured image, an external source link and no placeholder left, within a number of articles per 24 hours (5 by default, 50 at most). Never a page or a product, never a deletion; published content is still changed by proposal only. Each publication is written to the security log (`mcp_published`) and announced to IndexNow.
- **Images through the MCP connector (optional, off by default)**: `generate_image` with the site's image key, only when a monthly AI budget is set, at most 30 images per 24 hours.
- **Guide**: the automatic publishing section, in the seven languages.

## 2.4.0 — 2026-11-14

**Modern navigation for every Éclair site, following [Modern Web Guidance](https://github.com/GoogleChrome/modern-web-guidance) (Chrome, Edge, Firefox and MDN teams).** Pages now change with a short cross-fade while the header stays in place, the next page loads before the click, and web fonts no longer shift the text while they load. This is the first intentional change to the public HTML since 1.6.0: the byte-for-byte reference moves to `tests/fixtures/public-2.4.0.json`.

### Added

- **Transitions between pages**: `@view-transition { navigation: auto }` with a 0.2 s cross-fade, the site header named `site-header` so it stays put. Only when the visitor accepts motion (`prefers-reduced-motion: no-preference`). Chrome and Edge 126, Safari 18.2; other browsers keep instant navigation.
- **Pages that open instantly**: speculation rules prefetch a same-site page when the visitor hovers a link (`moderate`) and prerender it when they start to click (`conservative`). Never the administration, `/_eclair/` addresses, files (`.xml`, `.txt`, `.pdf`, `.zip`, `.md`) or links marked `rel="nofollow"`, `download` or `data-no-prefetch`. The rules are the only script written in the page and are allowed by their exact SHA-256 in the Content-Security-Policy (no `unsafe-inline`); on pages with ads they carry the page nonce. Chrome and Edge; other browsers ignore them. Opt out: `define('ECLAIR_NO_SPECULATION', true);` in `eclair-config.php`.
- **Stable web fonts**: `body { font-size-adjust: from-font }`, so the fallback text takes the x-height of the site font while it loads (no layout shift). Chrome and Edge 127, Firefox 118, Safari 17.
- **Thierry Skill, reference 13 « Le web moderne au service de la direction »**: what an art director needs from the current web platform (page transitions, scroll-driven and entry animations, intrinsic-size disclosure, text wrapping, `contrast-color()`, container queries, `:has()`), each with browser support and a progressive-enhancement rule. Adapted from Modern Web Guidance (Apache 2.0).

### Changed

- Theme templates that replace `layout.php` can print the same rules with `<?= Theme::speculation((string) ($v['nonce'] ?? '')) ?>` before `</head>`; the policy already allows them.

## 2.3.1 — 2026-11-13

**Security hardening after a first audit of 2.3.0 (no critical or high-severity finding).** A save with no valid data no longer creates an empty draft, new sites installed over HTTPS get HSTS from the start, and the project now has a vulnerability-reporting policy (`SECURITY.md`). Nothing changes in what your pages show. Sites on 2.x update in one click from Administration › Updates, after a backup.


### Added

- **Thierry Skill ships with Éclair** (`skills/thierry-skill/`, formerly the separate `thierry-skills` repository): an art director for Claude Code that finds the idea specific to a business, derives a complete visual system from it, then reviews the rendering at three widths and scores it. Install: `npx skills@latest add Jacckisback/eclair-cms`. New mode **Deliver on Éclair** and reference `references/12-theme-eclair.md`: Éclair's own appearance settings first, then a site theme that follows contract 1 (variables of the contract, the theme's own dark mode between `/*dark*/` markers, Éclair's self-hosted fonts, no external resource), validated by `tools/validate.php`, packaged as a .zip and activated by a person. Starter theme `assets/eclair-theme/mon-theme`. The skill keeps its MIT licence (`skills/thierry-skill/LICENSE`); nothing in the CMS archive changes.

### Security

First light security audit (November 2026: code review of the risky areas, then hostile requests against a fresh install; no critical or high-severity finding). Fixes:

- **A save without valid data no longer creates an empty draft.** `api/save` answered 200 and created an empty "Untitled" draft when the request body was invalid JSON, empty, an empty object or a JSON list (a truncated upload, a buggy client). It now answers 400 and creates nothing. The request still needed a signed-in account, a valid CSRF token and the Content right: no privilege was gained, but drafts could pile up.
- **HSTS is on from the start for a site installed over HTTPS** (it was always off by default). Browsers then never fall back to `http://` for the site, one year. **Existing sites keep their setting** (browsers remember HSTS for a year, so it is never switched on by an update); it can be changed in Settings › Advanced.
- **`SECURITY.md`**: how to report a vulnerability privately, supported versions, scope and response targets (7 days to acknowledge, 30 days for a fix plan).
- **CI**: `actions/checkout` and `shivammathur/setup-php` are pinned to the exact commit they resolved to (v4.4.0, v2.40.0) instead of a movable tag, and Dependabot proposes updates to pinned actions weekly (`.github/dependabot.yml`).

### For maintainers

- New test `tests/hardening.php`: four kinds of invalid save bodies answer 400 and create no content, a normal save still works; HSTS is off for an HTTP install and on (setting and `Strict-Transport-Security` header) for an install behind HTTPS. It fails on 2.3.0 (4 empty drafts created, HSTS off).
- One new interface text ("Invalid data: nothing to save."), translated in the six languages.
- New test `tests/skills.php`: every shipped skill has a `SKILL.md` header readable by skill tools and every file it cites exists; the starter theme passes the theme validator, installs, activates, renders the contract variables and its dark mode, and that dark mode is removed when the site is set to "Always light".

## 2.3.0 — 2026-11-10

**A WordPress site moves to Éclair in one transfer.** Create a link key in Import WordPress, paste it in the Eclair Export plugin (1.1.0) and click "Start the migration": the package is sent straight to the site, whatever its size, with no download, no upload limit and no FTP. The site keeps its Search Console verification, its logo, its social profiles and the original modification dates of its contents. Sites on 2.x update in one click from Administration › Updates.

### Added

- **WordPress migration in one transfer.** The Import WordPress screen creates a link key; pasted in the Eclair Export plugin (1.1.0), it lets WordPress send its package straight to the site (`/_eclair/import`), in pieces, whatever its size: no download, no upload limit, no FTP. A transfer that was cut resumes where it stopped. The address only exists while a key is active (two hours, one transfer); only the fingerprint of the key is kept. The key gives one right: dropping ZIP archives named `eclair-export-*.zip` into the private folder of the package. It reads nothing and imports nothing: the import is still started by a signed-in person, after the manifest and every SHA-256 are checked. Wrong keys are rate-limited (10 in ten minutes per address), each archive is checked against its SHA-256 before it is accepted, and the transfer is recorded in the security log.
- **Site SEO settings taken over from WordPress** (package import, option "home page and site name"): Google Search Console and Bing verification codes, organisation name, X account, social profiles (LinkedIn, Facebook, Instagram, YouTube, TikTok, GitHub, X), logo, site icon and default sharing image, from Yoast or Rank Math. Never in place of a value already set in Éclair. The site stays verified in Search Console after the move.
- **Original modification dates kept.** An imported content keeps its WordPress "last modified" date (`dateModified`, `article:modified_time`, `lastmod` of the sitemap) instead of the day of the migration: search engines do not see the whole site as rewritten that day.
- A content without featured image takes the sharing image chosen in the SEO plugin (Open Graph), so that previews on social networks stay the same.
- **`get_migration` tool for the assistant and the MCP connector (Claude, ChatGPT)**, offered once a WordPress package has been imported: what was imported, the old addresses that no longer answer, the contents imported as drafts and what is left to finish by hand, with the reason for each. "Finish my WordPress migration" then works content by content, as proposals to accept. Read only.

### For maintainers

- Archive budget raised from 910,000 to 920,000 bytes (measured 904,009 → 910,660, +6.7 KB compressed): direct reception, site SEO settings, `get_migration` and their texts in 6 languages. Loaded only by the import screen and by `/_eclair/import` while a key is active; public pages unchanged (same 26 files).
- `Content::save` accepts `modified` (a date, from imports only) for the last modification date; never later than now, never earlier than the publication date.
- `tests/wordpress-package.php`: second part sent through `/_eclair/import` (address absent without a key, wrong key, names outside the package, content that is not an archive, resend of a piece, wrong fingerprint, key used once), site SEO settings, modification dates, `get_migration`.

## 2.2.0 — 2026-11-09

Result of a full review of the code (speed, SEO and GEO, WordPress migration, robustness), then of the work needed to host large sites. Nothing changes in what a page shows: the public rendering stays byte-identical to the reference (same test, now run a second time through the light index).

### Added

- **Up to 10,000 contents per site, instead of 3,000.** Public pages no longer read the whole index (`data/index.php`): from about 450 contents on, they read a light index (`data/index-lite.php`, one short line per content: address, status, date, category, author, title; three to five times smaller) and re-read only the few contents they actually display from their own file. Measured with `php tools/measure.php --pages=9900`: a page that is not in the cache is generated in 20 to 28 ms with 10 MB of memory at 10,000 contents, against 70 ms and 46 MB with the whole index; that is what a 3,000-content site cost before. At 3,000 contents, memory goes from 15 MB to 5.5 MB and a page from about 20 ms to 7–15 ms. Smaller sites keep reading the whole index: same files loaded, same memory as before. Pages served from the cache are unchanged (one PHP file, 0.1 ms).
- The light index is always derived from the index: written with it at every save, and rebuilt on its own, once, when the index changed without it (site updated from a version without it, backup restored, data sent by FTP, file edited by hand). It is recognised as current by the size, date and file number of `data/index.php`; on hosting without stable file numbers, the number is no longer compared instead of rebuilding at every page.
- `Content::find($id)`, `Content::brief($id)`, `Content::page($type, $where, $offset, $limit)`, `Content::tally($type)`, `Content::online($type)`, `Content::alternates($entry)` and `Content::peek($id)` for themes and features: one content, a page of a list, counts per category, every online content one by one, without loading the whole index or keeping every file in memory. `Content::index()` and `Content::published()` still return everything, as before.
- **WordPress export files (WXR) of any size.** The export is read as a stream, content by content, instead of being loaded whole: up to 10,000 contents and 512 MB per file (3,000 and 40 MB before), with the same refusal of any DOCTYPE or entity declaration, checked before the XML is read. Its contents wait in small files on disk, so the work file re-read at every batch no longer holds the whole export. A truncated or damaged file is reported instead of being imported halfway. An import started by a previous version is resumed as it is.
- **WXR import from the command line**, with no upload limit and no time limit: `php app/bundled/wordpress/lib/cli.php import export.xml [--drafts] [--no-images] [--user=EMAIL] [--json]`.
- `Content::batch()`: several saves in a row (an import) read and write the search index once for the group instead of once per content; the index of contents is still written at every save, and a change made meanwhile by another request is kept. Used by both WordPress imports. Measured on 3,500 articles from the command line: WXR import 227 s → 72 s; Eclair Export package 394 s → 210 s. A WXR export of 9,990 articles is imported in 10 min 40 s. An Eclair Export package of 9,990 articles (44 MB of `posts.json`) is imported with PHP limited to 128 MB (peak 80 MB): every address kept, 9,990 internal links rewritten, SEO taken over, no error.

### Fixed

- **SEO title damaged when a title starts with a typographic character.** `Seo::format` removed the separators around a title byte by byte: a title starting with `«`, `“`, `…` or `€` lost the first byte of that character, and the page's `<title>` started with `�`. Separators are now removed character by character. Same correction in `excerpt()` (a cut ending in `œ`, `Ó` or `À`) and in the migration report.
- **`304 Not Modified` never answered behind most servers.** The browser sends back the validator as the server or CDN transformed it: `W/"…"` (Nginx with gzip, Cloudflare), `"…-gzip"` or `"…-br"` (Apache), `"…;br"` (LiteSpeed). Éclair compared it strictly, so a returning visitor downloaded every page again in full. The fast path of `index.php` and `Site` now recognise these forms; any other value still gets the full page.
- A content file written by hand or by a tool without the fields a normal save guarantees no longer makes every page answer 500 when the index is rebuilt: it is left out and reported in the error log.

### Changed

- **The search index no longer blocks publishing.** When the 16 MB of searchable text are full, a content used to be refused ("the site's search index is full"). It is now always saved: only the beginning of its text (1,500 characters) enters the search index, or nothing when there is no room left; it stays findable by its title, its excerpt and its summary, and the error log says so once an hour. The search index still never exceeds 16 MB.
- **Site-wide outputs no longer read the whole index, nor keep every content file in memory**: the sitemap, `llms.txt`, `llms-full.txt` and the RSS feed go through the light index and read each content from its own file, one at a time. Measured on a site of 10,000 imported articles: sitemap 15 MB instead of 56 MB (290 ms); `llms.txt` 17 MB instead of 56 MB (240 ms); RSS feed 13 MB and 35 ms. Their output is byte-identical to before (new reference test). The rebuild of the index and the "where is this image used" scan no longer keep every file either (rebuild at 10,000 contents: 151 MB → 43 MB). The translations of each content are looked up in one pass per request instead of one pass per content.
- **Public search without the whole index.** `data/search.php` now also holds the excerpt and summary of each published content, everything in lower case (format marked `"~": 2`; a file from a previous version is upgraded at the first save, and until then the search works as before). A search reads the light index and this file only, then re-reads the 30 contents it displays: same results in the same order (checked against the previous search), about 90 ms and 39 MB at 10,000 contents with a full search index, against 110 ms and 57 MB. The time of a search still follows the size of the search index (16 MB at most), which is read whole.
- **Imports of large sites fit in memory**: the Eclair Export package's content files are read element by element (`Package::each`; a 44 MB `posts.json` took more than PHP's 128 MB once decoded whole), the SEO of each content travels with it in the import queue, queues are no longer kept in memory after being written, and neither are the contents read when links are rewritten or when a package is imported again. Large data files are written without a second copy in memory.
- **Large sites: lighter page generation.** `data/index.php` and `data/search.php` are written without indentation: on 3,000 contents the index goes from 2.43 MB to 1.77 MB and is decoded in 8.3 ms instead of 12.9 (existing files are rewritten at the next content save; both forms are read). The published lists and the address table are computed once per request instead of at every lookup (3 to 5 ms each on 3,000 contents; an article page asked for them five to eight times). Measured end to end on a 3,000-content site, a page that is not in the cache is generated about 10 % faster; the gain is negligible on a small site, and pages served from the cache are unchanged (one PHP file, 0.1 ms). 
- **WordPress import from a WXR export: closer to what WordPress displays.**
  - Classic-editor articles that mix free text and tags (a list, a quote, a title) get the paragraphs WordPress adds on display (`wpautop`); they used to arrive as a single paragraph, or cut at every bold word.
  - `[caption]` becomes an image block with its caption and link; `[embed]`, a YouTube or Vimeo address alone on its line and the Embed block become a video block; `[gallery ids="…"]` becomes the images of the gallery.
  - The items of a nested list follow their parent item instead of being dropped.
  - Lazy-loaded images (`data-src`, `data-lazy-src`) are found.
  - **SEO kept**: title, description, focus keyword, noindex and canonical entered in Yoast SEO, Rank Math, SEOPress or All in One SEO 3 are read from the export. A value that is only the plugin's template (`%%title%% %%sep%% %%sitename%%`) is not taken over; a canonical pointing to the old site is ignored.
  - The count of shortcodes "left as text" no longer includes those Éclair converts.

### For maintainers

- `php tools/i18n.php` and the translation freshness test compare the decompressed content of the `.json.gz` files, not their bytes: the bytes depend on the machine's zlib (zlib, zlib-ng), so up-to-date files looked stale and were rewritten for nothing when compiled elsewhere.
- `php tools/measure.php --pages=N` works again: its seeded contents lacked fields the index needs, and the home page of both measured installations answered 500.
- Cold home page memory budget raised from 2,400,000 to 2,500,000 bytes: the measure runs without OPcache and therefore counts compiled code; the longer `Content.php` adds about 84 KB (PHP 8.3: 2,144,200 → 2,228,672 bytes; PHP 8.5, which compiles larger: 2,452,120). Same 26 files loaded.
- Archive budget raised from 900,000 to 910,000 bytes for the light index (+3 KB compressed, of which 1.3 KB for the WXR import of this series). Public pages of a small site unchanged (same 26 PHP files; memory 2,144,200 → 2,203,208 bytes because `Content.php` is longer).
- New test `tests/index-lite.php`: the light index gives the same answers as the whole index (address → content, exact addresses, latest articles with equal dates, pages of lists, counts, translations, next scheduled article) without loading it; rebuilt when missing, when the index was changed in place, when it was replaced within the same second at the same size, once only on unstable file numbers; a content online in the index but draft in its file is never shown. The reference rendering of the four starter sites is captured a second time through the light index (`ECLAIR_LITE_FROM` set to 0) and must be byte-identical too.
- `tests/sec-B1.php`: the "search index full" scenario now checks the new behaviour (content saved, beginning of the text only, then nothing, index still under its limit) instead of the refusal; the content ceiling test follows `Content::MAX_ITEMS` (10,000).
- Known limits at 10,000 contents, measured: the administration and every save still read the whole index and the whole search index (dashboard about 35 MB and 90 ms; saving a published content about 270 ms and 86 MB when the search index is full); the public search page is not cached (about 90 ms per search). `llms-full.txt` holds the whole site in one file (34 MB for 10,000 articles of 500 words): it can be turned off in Settings. These are what keep the ceiling at 10,000.
- New reference `tests/fixtures/outputs-2.1.0.json`: sitemap, `llms.txt`, `llms-full.txt`, RSS and product feeds of the four starter sites, captured before the light index; compared byte for byte with the whole index, then with the light index.
- New checks: search without the whole index gives the results of the previous search; search index upgraded from a previous version; unpublished content removed from it; grouped saves (file untouched during the group, written at the end, concurrent change kept); WXR read as a stream equals WXR read in memory, DOCTYPE across two read chunks refused, truncated file reported; command-line WXR import end to end (120 articles, classic paragraphs, SEO, search, re-import without duplicate); import started by a previous version resumed; `Package::each` equal to `json_decode` on 120 generated lists.
- One new interface text ("Incomplete or damaged export file…"), translated in the six languages.
- New checks: validators transformed by the server (served from the cache and not), titles starting with `«`, `“`, `…`, `€`, classic-editor conversion (paragraphs, caption, videos, nested list, `<pre>`), block-editor Embed and lazy image, SEO read from Yoast, Rank Math and SEOPress, end to end on the imported page.

## 2.1.0 — 2026-11-09

**Move a whole WordPress site to Éclair without losing an address.** The WordPress import now takes the package made by the free [Eclair Export](https://github.com/Jacckisback/eclair-export) WordPress plugin: contents, images, PDF documents, SEO (Yoast, Rank Math, AIOSEO), menus, WooCommerce catalogue and redirections, with a simulation first and a migration report for your client. Tested end to end on a real WordPress of 500 posts with Elementor, Divi, WooCommerce and two languages: 635 old addresses checked, 0 errors 404. Sites on 2.0.x update in one click from Administration › Updates; the WordPress import is in Features › Add.

### Added

- **WordPress import from an Eclair Export package** (feature "WordPress import"): the package made by the [Eclair Export](https://github.com/Jacckisback/eclair-export) WordPress plugin (format `eclair-export` 1.x) is uploaded in one or several parts, or dropped by FTP into `data/import/`. Checked before anything is written (manifest, SHA-256 of every data file, missing parts, only the expected entries are read, sizes bounded). Imported in resumable steps: post and product categories, images (WebP media library), PDF and office documents (copied as is into `media/files/`, header checked), posts, pages, WooCommerce products (catalogue), custom content types (as pages at the same address), SEO title, description, keyword and noindex (Yoast, Rank Math, AIOSEO), home page and site name, menus (one level, 30 links), existing redirections and the ones the move needs (category, tag, author and date archives, feeds, attachment pages, WordPress posts page), `?p=`/`?page_id=`/`?attachment_id=` aliases, internal links and file addresses rewritten to the new ones. Every address is kept exactly; one that Éclair cannot serve is redirected with a 301. Authors are matched with existing accounts (e-mail or slug), otherwise attached to the importing account: no account is created. Re-importing the same package creates no duplicate.
- When WooCommerce products are imported, the Éclair shop (closed by default) is opened with the WooCommerce currency, so that product pages answer instead of returning 404.
- **Simulation**: the same import computes what it would create (contents, kept and changed addresses, media, redirections, items not migrated with their reason) without writing anything, then offers "Import for real".
- **Command line** for SSH migrations in series: `php app/bundled/wordpress/lib/cli.php import package.zip [part2.zip …] [--dry-run] [--drafts] [--no-site] [--no-menus] [--no-remote] [--user=EMAIL] [--json]`. Refuses to run outside the CLI.
- **Migration report for the client** (Import WordPress › Migration report): a standalone page in the Éclair colours, in French, Spanish or English whatever the admin language, to open and print as PDF or to download as HTML. Contents imported with their old and new address, every old public address of the package checked one by one (served, redirected, not found: "zero 404" stated when true), redirections created, media, items not migrated with their reason, SEO checklist (sitemap, robots.txt, verified domain, HTTPS, canonical, Search Console, Bing, noindex, 404) plus the launch-day steps, speed before/after measured with Google PageSpeed Insights (score, LCP, FCP, TBT, CLS, Speed Index, weight, files), and a "Prepared by" block. Served with its own restrictive Content-Security-Policy, no script.
- WXR and package conversion: tables become table blocks (12 columns at most), `<details>` question/answer pairs become one FAQ block, galleries give one image block per image (with their link), video and audio files become links.

### Changed

- `Site`: an old address that is redirected, requested with a trailing slash or in capitals, now goes to its target in **one** 301 instead of two (slash removal then redirection).
- `Redirects`: an internal target keeps its trailing slash when it is the exact address of a content taken over from an old site (`/our-story/`), so the redirection does not need a second hop.

### For maintainers

- Archive budget raised from 860,000 to 900,000 bytes: 885,000 (measured 852,871 → 878,433, +25.5 KB compressed): package reader, step importer with simulation, command line and translations in 6 languages. Loaded only by the import screen; public pages unchanged (all other budgets met). Then 900,000 for the migration report (878,433 → 896,263 bytes, +11.8 KB: report texts in three languages and admin strings in six).
- New test `tests/wordpress-package.php`: a two-part package built in the test, simulation without writing, real import (exact addresses, single 301, local image from a thumbnail address, PDF, rewritten links, FAQ and table, SEO, noindex, home page, menu, redirections, aliases), re-import without duplicate, command line, a hostile entry (`../../evil.php`) never extracted.

## 2.0.1 — 2026-11-08

Fix release. In 2.0.0, a regular expression added for exact addresses did not compile: pages were served normally, but every page not served from the cache wrote a PHP warning ("range out of order in character class") to the server's error log. Reported by a user; thank you. Sites on 2.0.0 update in one click from Administration › Updates.

### Fixed

- `app/lib/Site.php`: the control-character check before exact addresses is now the same, valid pattern as in canonicalisation. No change in what pages show or which addresses are served.

### For maintainers

- New check: every regular expression written literally in a `preg_*()` call of the code (305 patterns) must compile. It fails on 2.0.0 and passes on 2.0.1.

## 2.0.0 — 2026-11-08

A lighter, safer architecture, with no change to what visitors see: the public HTML of existing sites is byte-identical. **Your theme now belongs to your site** (`site/themes/`) and a core update can never overwrite it; customisations made directly to the 1.x templates are found and kept automatically. **Specialised features become optional** (Features › Add) and are no longer loaded by sites that do not use them: Old site, Google Drive backups, AI bots, Google Discover and trends, Affiliate links, Editorial calendar, and the new **WordPress import**, which keeps every old address working. Sites that used a feature keep it, with its data, after the update. Checked on PHP 8.1 to 8.5, on real Apache and Nginx servers, and with the real one-click updaters of 1.14.1 and 1.14.2. Upgrade guide: [`docs/UPGRADE-2.md`](docs/UPGRADE-2.md). **Before updating: Security › Download a backup.**

### Added

- **Site themes in `site/themes/<id>/`** (`Themes`, Administration › Themes): versioned rendering contract 1 (the 1.14.1 templates and variables, plus an `extension` template), `theme.json` manifest, full validation before activation (paths, symbolic links, undeclared scripts, PHP syntax read by the server's PHP, sizes), preview with the real content, activation, previous version kept and restored in one click, back to the base theme, ZIP import (Security right and password). A template error falls back to the core template and flags the theme; `ECLAIR_SAFE_THEME` in `eclair-config.php` is the emergency switch. Contract: `docs/THEME-CONTRACT.md`.
- **Migration from 1.x** (`Migrations`): identified, idempotent, logged migrations (`data/migrations.php`). Templates, theme CSS and `assets/site` files modified or added in a 1.x installation are found in the copy of the old code kept by the updater (or in `cache/legacy-app/` after an FTP update), copied raw to `site/themes/.legacy-originals/`, turned into an activated `legacy` theme; old asset URLs keep working. Tested with the real 1.14.1 archive and its own updater.
- **Optional features** (`Extensions`, Administration › Features): `extension.json` manifest (`eclair-extension/1`), validation (rights, routes, block namespaces, declared file fingerprints), dependencies, route conflicts, data migrations, public routes rendered in the theme with the core SEO and security headers, admin routes behind the core access control and CSRF, menu entries, dashboard cards, declarative settings, blocks with declared fields, published assets, scheduled tasks (`/_eclair/tasks/<token>`), impact analysis before deactivation, deactivation without data loss, code removal and data erasure as separate steps. Contract: `docs/EXTENSION-CONTRACT.md`; example `examples/extensions/bonjour`.
- **Blocks of a missing feature are kept**: an unknown block type is no longer dropped on save; it is kept bounded (32 KB of JSON), never rendered nor executed, shown in the editor as a "Kept block", and displayed again as soon as its feature is back.
- **Online restore** (Security › Restore a backup, `Backup::restore`): on this installation or another one; everything is checked before writing (only `data/`, `media/`, `site/`; safe paths; no symbolic link; no script in media); secrets, sessions, counters, service state and the protection files of the target are never restored; the target keeps its verified address; files are put in place one by one, and running the same restore again finishes an interrupted one. Backups now include `site/`.
- **For future skills**: `GET /<admin>/api/capabilities` (structured discovery, no secrets), JSON schemas in `docs/schemas/`, `php tools/validate.php <folder|zip> [--json]`, `docs/SKILLS-GUIDE.md`, examples in `examples/`.
- **CI** (`.github/workflows/tests.yml`): PHP 8.1 to 8.5, tests on the sources and on the archive built without a key, budgets.
- **Measurements and budgets**: `php tools/measure.php [--check] [--write] [--pages=N]` (archive, installed size, translations, PHP files loaded, memory and time per route, cold and warm cache, HTML/CSS/JS weight), `tools/budgets.json`, `docs/MEASURES.md`.
- Docs: `docs/ARCHITECTURE-2.md` (file ownership, request path, responsibilities, map of every existing protection to its test), `docs/UPGRADE-2.md` (one-click, FTP, rollback, Apache/LiteSpeed and Nginx rules).

- **Features shipped with Éclair** (`app/bundled/<id>/`): part of the signed archive but never loaded until the site adds them (Features › Add); updated with the core only if the site added them, never reinstalled once removed. **"Old site" (Wayback)** and **Google Drive backups** are now such features: sites that used them get them installed and activated by migration (data unchanged, the 1.x scheduled-task address `/_eclair/backup/<key>` still works); new sites no longer load them. Uses are now presets: choosing "revival" adds "Old site".
- **"AI bots" is now a shipped feature** (`app/bundled/ai-visits/`). Sites installed with 1.x that kept the measurement on (the 1.x default) get it installed by migration: the log in `data/ai/` is kept and logging continues without interruption. New 2.0 sites no longer load it; Settings › AI & GEO offers to add it. The log itself stays a few lines in `index.php` (cached pages included), enabled only through `cache/runtime.php` when the feature is active. AI crawler access rules (robots.txt) stay in the core.
- **"Google Discover" (readiness checks and today's trends) is now a shipped feature** (`app/bundled/discover/`). 1.x sites with a blog, a post-oriented use (blog, media, affiliate, revival) or trends already loaded get it by migration (country and data kept). New 2.0 sites load it only for the "media" use (preset, also applied at installation). **AdSense settings move to a core page, Administration › Ads** (administrators), with unchanged behaviour; the Discover page links to it.
- **"Affiliate" (link management and AI-written comparisons, reviews and buying guides) is now a shipped feature** (`app/bundled/affiliate/`). 1.x sites with saved links, a custom disclosure or the "affiliate" use get it by migration (data unchanged); new sites get it with the "affiliate" use. **Marking stays in the core on purpose**: pages with affiliate links keep their advertising disclosure (LCEN art. 20, LSSI art. 20), the Amazon Associates statement and `rel="sponsored nofollow"` even if the feature is removed, so removing a feature never strips a legally required notice from published pages.
- **"Editorial calendar" is now a shipped feature** (`app/bundled/planning/`). 1.x sites with planned ideas, automatic writing on, or a post-oriented use (blog, freelance, media, affiliate) get it by migration (data unchanged, the 1.x scheduled-task address `/_eclair/plan/<key>` still works). New sites get it with those uses. Without it, Discover still shows today's trends and offers to add the calendar instead of "Add to the planner".
- **Public pages no longer load the feature registry** unless an active feature declares a public route (index `data/ext-public.php`): with any feature active, the uncached home page used 2.53 MB instead of 2.11 MB (found by the memory budget, fixed).
- Build: the views and manifests of shipped features are compacted like the core's admin views (they were not after being moved).
- **Exact addresses from an old site.** A content item can keep the exact address it had elsewhere (`route`): `/2024/03/my-post/` with its trailing slash, `/page.html`, accented paths (`/café-crème/`). It is served as is, before canonicalisation; the address without the trailing slash, or in capitals, redirects once to it; sitemap, canonical and links use it, percent-encoded when accented. Reserved addresses (admin, media, assets, `.php`, sitemap…) and duplicates are refused. Existing sites are unchanged byte for byte (all Éclair addresses are ASCII).
- **WordPress import** (shipped feature `wordpress`, Features › Add): upload the export file (Tools › Export › All content). Posts, pages and categories are imported in short batches that can be resumed; each item keeps its WordPress address when it belongs to the old site, and its old `?p=` / `?page_id=` address redirects to it in one step. Images from the old site are copied into the media library (https, public host checked, originals preferred over thumbnails, each image once). HTML is converted to Éclair blocks (headings, paragraphs, lists, images with captions, quotes, code, separators, YouTube/Vimeo; tables become text); scripts, forms and unknown embeds are dropped and counted, shortcodes are reported. Re-importing the same export creates no duplicate. The file is read as data: no DOCTYPE or entities, no network access while reading, 3,000 items and 40 MB at most.
- **Translations per feature**: texts used only by a shipped feature are compiled into its own folder (`app/bundled/<id>/lang/`) and read only when that feature runs; the core language file read on every non-French admin page drops by 17%.
- Tests: the Discover and planner checks now compare dates in the site's time zone (they failed between 23:00 and midnight UTC).
- **Checked on real web servers** (new CI job, `tools/ci-servers.sh` + `tests/servers.php`): Apache 2.4 + mod_php with the shipped `.htaccess`, Apache with a kept 1.x `.htaccess`, and Nginx + PHP-FPM with the documented rules. Installation, cache, security headers, exact and accented addresses, and 23 checks on sensitive or planted files (never served, never executed) are verified in each case. The Nginx guide now says to adapt the PHP-FPM socket path (`/run/php/php8.3-fpm.sock` on Debian/Ubuntu).
- **Admin accessibility checked in a real browser** (`tools/a11y-audit.js`, axe-core, WCAG 2.1 A/AA, 13 screens): no violation left. Fixed: links inside running text are now underlined (they were distinguished by colour only), and long unbreakable hints (the scheduled-task address on the Features page) no longer make the page scroll sideways on phones.
- **WordPress parameter aliases** (`Aliases`): `/?p=`, `/?page_id=`, `/?attachment_id=` (also behind `/index.php`) resolved before the cache and before canonicalisation, in a single 301, never an open redirect; unknown alias: 404, never the home page. The page cache is only served for requests whose parameters are all marketing parameters (`utm_*`, `gclid`, `fbclid`…), which never create cache variants.

### Fixed

- **PHP 8.1 compatibility**: two closures in `Affiliate.php` declared a standalone `null` return type (PHP 8.2+). `Affiliate.php` is loaded when pages are rendered, so **on PHP 8.1, the announced minimum, 1.14.1 answers its public pages with an error 500** (only pages already in the cache are served). Found by the new CI, which runs the real 1.14.1 archive on PHP 8.1.
- **One-click update and AI assistant on PHP 8.1**: `CURLOPT_XFERINFOFUNCTION` only exists since PHP 8.2; on PHP 8.1 the update download, the post-update health check and the AI provider calls stopped on an undefined constant. Present in 1.14.1: **sites on PHP 8.1 cannot update 1.14.1 in one click** and must update by FTP (`docs/UPGRADE-2.md`). `curl_progress_option()` now picks the available option.
- Test isolation: the `unit` rate-limit key used by `tests/run.php` is now cleared after its test (it could be listed before the account expected by a security test, depending on the file order of the disk).

### Changed

- **Updates**: a core archive that writes to `site/`, `data/` or `media/` is refused as a whole; theme customizations in the kept copy of the old code are rescued before it is replaced.
- **`tools/build.php` signs only with `--sign`** (or `--resign`): a signing key left in the environment no longer turns a test build into an announced release.
- `.htaccess`: `site/themes/` and `site/extensions/` are never served (also enforced by their own `.htaccess`).
- Budgets raised for this version: archive 790,000 → 805,000 bytes, installed size 1,470,000 → 1,510,000 bytes (+20 KB compressed for site themes, the feature registry, migrations and online restore). The extraction of the specialised features (next stage) must bring them down. Archive budget then raised to 810,000 bytes: extracted features still ship in the signed archive, each with a manifest, entry point and migration (about +1.5 KB compressed each), while sites no longer load their code; the archive will shrink with separate language packs.

## 1.14.2 — 2026-11-07

Fix release for sites on **PHP 8.1**, the minimum Éclair supports: on PHP 8.1, version 1.14.1 answered its public pages with an error 500 (except pages already in the cache), and its one-click update and AI assistant did not work. Sites on PHP 8.2 or later are not affected, but get the same fixes.

**How to update on PHP 8.1:** the one-click update of 1.14.1 cannot run on PHP 8.1 (that is one of the fixed bugs). Either switch your hosting to PHP 8.2 or later (recommended: PHP 8.1 no longer receives security fixes), then use Administration › Updates; or update by FTP: upload the content of the `eclair` folder of the archive (contents, settings, accounts and images are in `data/` and `media/`, which the archive does not contain). Sites on PHP 8.2 or later update in one click, after a backup.

### Fixed

- **Public pages on PHP 8.1.** Two functions of the affiliate module declared a return type (`null` alone) that PHP only accepts since 8.2. The file is loaded when pages are rendered, so every page not already in the cache failed with an error 500.
- **One-click update and AI assistant on PHP 8.1.** The download of an update, the health check that follows it and the calls to AI providers used a cURL option (`CURLOPT_XFERINFOFUNCTION`) that only exists since PHP 8.2. They now use the equivalent option on PHP 8.1.

### Technical details

- New `curl_progress_option()` in `app/lib/helpers.php`: `CURLOPT_XFERINFOFUNCTION` on PHP 8.2+, `CURLOPT_PROGRESSFUNCTION` on PHP 8.1 (same useful arguments). Used by `Update.php` (download, health check) and `Ai.php`.
- `Affiliate.php`: the two closures passed to `change()` return `mixed`.
- New check in `tests/run.php`: no standalone `null`/`true`/`false` return type and no direct use of `CURLOPT_XFERINFOFUNCTION` in `app/`. The `unit` rate-limit key used by the tests is cleared after its test (depending on the file order of the disk, it could be listed before the account expected by a security test).
- New workflow `.github/workflows/tests.yml`: the test suite on PHP 8.1, 8.2, 8.3, 8.4 and 8.5, on the sources and on the archive built without a key. The suite passes on the source and on the built archive (1,160 checks).

## 1.14.1 — 2026-11-05

Fix release: the installation now stops with a clear message when the `.htaccess` file was not uploaded. Sites on 1.14.0 update in one click from Administration › Updates, after a backup.

### Changed

- **Installation: missing `.htaccess` detected.** On Apache or LiteSpeed, when the `.htaccess` file was not uploaded (its name starts with a dot, so it is often hidden on a Mac or skipped by an FTP client), the hosting check now stops the installation with a clear message: where the file is in the archive, how to show it, and where to upload it. Before, the installation went through, but only the home page worked and the administration ended in the server's 404 page.

### For maintainers

- New `Installer::htaccessMissing()`; 1 new check in `tests/usage.php`. The suite passes on the source and on the built archive (1,159 checks).
- Archive: 731 KB (+1 KB), 1.39 MB once unzipped. README banners and installation visuals show the new size in all 7 languages.

## 1.14.0 — 2026-11-04

Google Discover release: get your posts ready for Google's Discover feed, find ideas in today's trends, show compliant AdSense ads on posts, and let the dashboard adapt to what the site is for (media, affiliate, old site to relaunch, business site…). Nothing changes on public pages until ads are turned on, apart from the structured data of posts with a large featured image. Sites on 1.13.x update in one click from Administration › Updates, after a backup.

### Added

- **Google Discover (Administration › Discover).** One page for what Google recommends to appear in its Discover feed, without promising a placement Google does not offer: an indexed article is eligible on its own (developers.google.com/search/docs/appearance/google-discover).
  - **Ready for Discover:** site checks (open to search engines, HTTPS, publisher logo, "About" and "Contact" pages) and, for the 100 most recent posts, the featured image (at least 1200 px wide, never the site logo), visible signs of a sensational title (mostly capitals, "!!" or "?!", over 110 characters), an author with a bio, and length, with a link to fix each point.
  - **Today's trends:** the public "Trending now" feed of Google Trends for a chosen country (read at most once an hour; the official Trends API is in closed alpha), with the press headlines behind each trend. "Add to the planner" turns a trend into an idea dated today. With the AI assistant, "Suggest ideas for my site" keeps only the trends that match the site (often none) and adds at most 4 useful, lasting article ideas to the planner, dated today: never a news report, never a fact about the news itself. The cost is shown before and after, within the monthly AI budget.
- **Advertising with Google AdSense, on posts only.** Publisher ID, auto ads (set in AdSense) and/or a responsive ad unit that Éclair places between two blocks of the text: after the 2nd paragraph, in the middle of long posts, at the end; never inside a paragraph, list or callout, at least 3 paragraphs apart, nothing in a post of fewer than 3 paragraphs. Each unit carries one of the only labels Google allows, in the page's language ("Publicités", "Anuncios", "Advertisements", "Werbung", "Pubblicità", "Publicidade": support.google.com/adsense/answer/4533986), and reserved space so the page does not jump; a unit Google leaves empty is hidden. Ads cannot be turned on until the owner confirms that the European consent message is published in AdSense › Privacy & messaging: Google requires a certified consent platform (TCF) for visitors from the EEA, the UK and Switzerland, and its own is shown by the AdSense code (support.google.com/adsense/answer/13554116). Never on pages, in the preview, in the RSS feed or in the Markdown version; any post can opt out ("No ads on this post" in the editor). The page links to a test of the consent message (`?fc=alwaysshow&fctype=gdpr`) and recalls that clicking one's own ads is forbidden.
- **ads.txt and site verification.** As soon as a publisher ID is saved, `/ads.txt` serves Google's line (`google.com, pub-…, DIRECT, f08c47fec0942fa0`), then the owner's extra lines, and every page carries the `google-adsense-account` tag Google uses to verify the site. No ad and no Google script is loaded until ads are turned on.
- **Site purposes and an adapted dashboard.** Three new site types at installation, next to business site, blog, freelance and single page: **Media / Google Discover**, **Affiliate** and **Relaunch an old site** (a domain that already had a site). They start from a blog's content (a first article, "About", "Contact" and legal pages). The type becomes the site's **purpose** (Settings › General, editable; "Not specified" keeps the usual dashboard). The dashboard then opens with a card of that purpose's tools and their state: Discover readiness, today's trends, planner and advertising for a media site; affiliate links, AI-written articles, planner and Discover for an affiliate site; Wayback Machine search, redirects, drafts and Discover for an old site; messages, home page, AI bots and articles for a business site, and so on. "First steps" starts with the step that matters for the purpose (get a post ready for Discover, add a first affiliate link, find the domain's old addresses). Nothing changes on the public site.
- **Security and speed with ads.** Pages with ads use the strict policy Google documents for AdSense (a nonce on every script, `'strict-dynamic'`: support.google.com/adsense/answer/16283098) and `Cross-Origin-Opener-Policy: same-origin-allow-popups`; the nonce is drawn at each rendering and kept with the cached page, and any change empties the cache. Every other page keeps Éclair's strict policy. Google's scripts weigh on the pages that carry ads (Lighthouse will no longer show 100 there); nothing is loaded elsewhere, and Éclair's public CSS and JavaScript are unchanged (the ad styles are a separate file, added only while ads are on).

### Changed

- **Posts:** when the featured image is at least 1200 px wide, the `BlogPosting` structured data lists the original image first, uncropped, before the 1200×630 share image (Google Discover recommends large images, crops them itself and advises against an aspect ratio applied automatically). Pages, and posts with a smaller image or none, are unchanged.

### Still guaranteed

- **Your content does not move.** Discover, today's trends and site purposes only add advice, ideas in the planner and a dashboard card; ads appear only once you turn them on.
- **Public pages stay identical to the byte** while advertising is not set up, with one exception: posts whose featured image is at least 1200 px wide list the original image first in their structured data.
- **Every page without ads keeps Éclair's strict security policy**, and Éclair's public CSS and JavaScript are unchanged.
- **The AI never publishes on its own**: ideas drawn from the trends land in the planner, as ideas.
- **Automated checks** on the source and on the archive.
- The 1.13.x → 1.14.0 update is signed (Ed25519) and verified before anything is touched, with automatic rollback.

### For maintainers

- New files `app/lib/Ads.php`, `app/lib/Discover.php`, `app/lib/Trends.php`, `app/lib/AdminDiscover.php`, `app/admin/views/discover.php`, `app/theme/ads.css`; new data `data/trends.php` (latest feed read). New settings `ads` (`client`, `enabled`, `consent`, `auto`, `slot`, `positions`, `txt`) and `discover.geo`; new content option `options.noads`. New routes (`content` right; the advertising form needs the `settings` right): `GET /discover`, `POST /discover`, `POST /api/discover/trends`, `POST /api/discover/ideas`. `Security::headers()` takes an optional nonce; `Blocks::html()` accepts `$ctx['after']` (HTML inserted after a block); `Seo::pageType()` is now public. The Google Trends address (`https://trends.google.com`) can be replaced through `ECLAIR_AI_ENDPOINTS['trends']`, as the tests do with `tests/fake-trends.php`.
- Site purposes: new file `app/lib/Usage.php`; new setting `usage` (one of `Starter::TYPES`, saved at installation, editable in Settings › General); `Starter::TYPES` gains `media`, `affiliate` and `revival`, which create a blog's starter content.
- 59 new checks: `tests/discover.php` (44, with a fake Google Trends in `tests/fake-trends.php`) and `tests/usage.php` (15). The suite passes on the source and on the built archive (1,158 checks).
- Archive: 730 KB (+39 KB, of which 21 KB are translations), 1.39 MB once unzipped. README banners and installation visuals show the new size in all 7 languages.

## 1.13.0 — 2026-11-04

Netlinking and affiliate release: give the old addresses of your domain a page again with the Wayback Machine, and manage your affiliate links with the advertising disclosure added for you. Everything the AI writes stays a draft until you publish it. Sites without affiliate links keep their public pages identical to the byte. Sites on 1.12.x update in one click from Administration › Updates, after a backup.

### Added

- **Old site (Administration › Old site, administrators).** Find in the Wayback Machine the addresses this domain used to have and give each one a page again, so that the links still pointing to them lead somewhere again. Only the site's own domain is searched (Internet Archive's CDX index: HTML pages archived with a 200 answer, up to a chosen date). The home page, addresses with parameters, other domains and subdomains, addresses Éclair reserves and old `.php` addresses (refused by the `.htaccess`) are left out; listing pages (tags, categories, authors, pagination, cart…) start unticked. For each ticked address, the AI writes a brand-new page or article from the archived page's title alone: title, main heading, description and language are the only things read from the capture (fetched with `id_`, without the archive's banner), so neither the old text nor the old images are ever copied, and the old brand is never reused. The draft keeps the old address when Éclair can serve it as is; otherwise the old address redirects to the new page (301). One address at a time from the browser, within the monthly AI budget and the daily quota, with a stop button; the cost is shown before (per page) and after (tokens and dollars, per address and in total). Optionally, a brand-new cover image per page from the assistant's image generator. Nothing is published on its own: "Publish the reviewed drafts" publishes them in one go, except those that still contain "To complete" markers. The page recalls Google's expired-domain policy.
- **Affiliate links (Administration › Affiliate links).** All the site's affiliate links in one place, with the owner's notes about each product. On every page, article or product that contains one, and in the RSS feed, Éclair adds the advertising disclosure (advertising must be clearly identifiable as such: LCEN art. 20 in France, LSSI art. 20 in Spain) in the page's language, or the owner's own text; for an Amazon link it adds the statement required by the Amazon Associates Program, in the store's language (amazon.fr, .es, .com, .co.uk, .de, .it). The disclosure sits right after the opening banner, or above it when the banner itself holds an affiliate link. These links get `rel="sponsored nofollow"`. Once the feature is used, Amazon links carrying an Associate tag and amzn.to short links count as well. No cloaking, no redirect: every link goes straight to the merchant. Nothing changes until a first link is added, and pages without affiliate links stay identical to the byte.
- **Articles from affiliate links, written by the AI.** Tick links and choose a comparison (2 to 10 links), a product overview or a buying guide: the AI writes a draft from the products' names and the owner's notes only. It never sees the merchant's description, invents no price, rating, review or test result, never writes as if it had tested the product, and leaves "To complete" markers where the owner's own experience is needed. Links are placed through temporary addresses that are then replaced by the exact affiliate URLs; a product the AI did not link gets its own button. The cost is shown before and after, within the monthly AI budget; nothing is published.

### Changed

- Date fields in the admin (Planner, Old site) now look like the other fields.

### Still guaranteed

- **Your content does not move.** The old site and affiliate links only add drafts, redirects and links that you review.
- **Public pages stay identical to the byte** on sites without affiliate links; the disclosure and `rel="sponsored nofollow"` only appear where an affiliate link is.
- **The AI never publishes on its own**, and copies nothing from an archived page or a merchant: it writes new text from a title, a name and your notes.
- **Automated checks** on the source and on the archive.
- The 1.12.x → 1.13.0 update is signed (Ed25519) and verified before anything is touched, with automatic rollback.

### For maintainers

- Old site: new files `app/lib/Wayback.php`, `app/lib/AdminWayback.php`, `app/admin/views/wayback.php`; new data `data/wayback.php` (old addresses, their state and cost). New routes (`settings` right): `GET /wayback`, `POST /wayback`, `POST /api/wayback/scan`, `POST /api/wayback/build`. The archive address (`https://web.archive.org`) can be replaced through `ECLAIR_AI_ENDPOINTS['wayback']`, as the tests do.
- Affiliate links: new files `app/lib/Affiliate.php`, `app/lib/AdminAffiliate.php`, `app/admin/views/affiliate.php`; new data `data/affiliate.php`. New routes (`content` right): `GET /affiliate`, `POST /affiliate`, `POST /api/affiliate/write`. `Affiliate::mark()` is applied in `Site::single`, `Site::product` and `Seo::feed`; `AdminAi::composeItem` accepts `$fields['links']` (external links the brief allows); `Blocks::CALLOUTS` is now public. New theme strings `aff_title`, `aff_note`, `aff_button`.
- 65 new checks: `tests/wayback.php` (35, with a fake Wayback Machine in `tests/fake-wayback.php`) and `tests/affiliate.php` (30); the fake AI provider answers with temporary affiliate addresses when the brief holds them. The suite passes on the source and on the built archive (1,099 checks).
- Archive: 691 KB (+32 KB, of which 13 KB are translations), 1.33 MB once unzipped. README banners and installation visuals show the new size in all 7 languages.

## 1.12.0 — 2026-11-04

GEO and editorial release: see which AIs read your site and why, and plan your articles in a calendar where the AI suggests ideas and writes drafts, with the cost of every call shown in tokens and dollars. Nothing is ever published without you. Public pages stay identical to the byte. Sites on 1.11.x update in one click from Administration › Updates, after a backup.

### Added

- **Editorial calendar (Administration › Planner).** Your next articles, day by day, in a month calendar (published, scheduled, drafts and ideas) and an "Upcoming" list. Add ideas by hand (title, planned date, keyword, category, angle), or let the AI suggest 4 to 12 at a time from what the site already holds (business, categories, articles written, pages AI bots read most, an optional theme), placed on the next free days at the pace you choose. One click writes an idea as a complete draft, with the same engine as "Create your page with AI"; it never publishes. Every AI call shows its cost in tokens and dollars, on the idea and in a planner total, and counts towards the AI assistant's monthly budget; buttons show the estimated cost before you click. **Automatic writing** (administrators, off by default) writes the due ideas 1 to 14 days before their date, one at a time, within the budget, when an administrator opens the admin or through a secret scheduled-task address. "Schedule without review" is available but not recommended (Google penalises unreviewed bulk content), and an article that still contains "To complete" markers always waits for a human.
- **AI bots (Administration › AI bots).** See which AIs read your site, which pages and why, over 7, 30 or 90 days: on-demand lookups (ChatGPT-User, Claude-User, Perplexity-User… someone asked an AI and it came to read your page, a potential citation), answer-engine indexing (OAI-SearchBot, Claude-SearchBot, PerplexityBot…) and model training (GPTBot, ClaudeBot, CCBot, Bytespider…). Visits per day, per bot and per page, robots.txt reads, published pages no AI has read yet (with what to do about them), and a warning when training bots come despite a robots.txt that asks them not to. A summary card sits on the dashboard. Recorded by `index.php` before anything else, so cached pages are counted too: one regular expression on the user agent, then one line (time, bot, address without query string) appended to `data/ai/YYYY-MM.php`. No IP address, no human visitor, no cookie; each month's log is capped at 4 MB and deleted after 13 months. On by default, switchable in Settings › AI & GEO. Identity is as declared by each bot.

### Changed

- **"Create your page with AI"** and the planner now share the same writing engine (`AdminAi::composeItem`): same prompt, same safeguards, same draft. Behaviour is unchanged.
- The admin menu gains **Planner** and **AI bots**, between Redirects and the Administration group.

### Still guaranteed

- **Your content does not move**, and your public pages stay identical to the byte: AI bot tracking adds no tag, script or cookie, and runs before the page is served.
- **The AI never publishes on its own** unless an administrator explicitly turns on "Schedule without review", and even then not while "To complete" markers remain.
- **Automated checks** on the source and on the archive.
- The 1.11.x → 1.12.0 update is signed (Ed25519) and verified before anything is touched, with automatic rollback.

### For maintainers

- New files: `app/lib/AiVisits.php`, `app/lib/Plan.php`, `app/lib/AdminPlan.php`, `app/admin/views/ai-visits.php`, `app/admin/views/plan.php`. New data: `data/ai/YYYY-MM.php` (AI bot log, guarded PHP file, 4 MB a month, 13 months), `data/plan.php` (ideas and automatic-writing settings).
- `index.php` fast path: when `cache/runtime.php` carries `ai` and `ai_re` (written by `Cache::runtime()` while `geo.ai_log` is on), one regular expression on the user agent, then one appended line. New setting `geo.ai_log` (default `true`).
- New routes: `GET /plan`, `POST /plan`, `POST /api/plan/ideas`, `POST /api/plan/write`, `POST /api/plan/tick` (admin), `GET /ai-visits`, and the public secret address `/_eclair/plan/<key>` (scheduled task, rate-limited). `AiChat::ask()` now also returns `usage` (tokens). New helpers `month_names()` and `fmt_month()`; new icons `calendar` and `chevron-left`.
- 52 new checks: `tests/ai-visits.php` (22) and `tests/plan.php` (30, with the fake AI provider). The suite passes on the source and on the built archive (1,034 checks).
- Archive: 659 KB (+32 KB, of which about half is translations), 1.28 MB once unzipped. README banners and installation visuals show the new size in all 7 languages.

## 1.11.0 — 2026-11-04

Usability release for the page builder and the admin: undo and redo everywhere, deletions you can take back, the admin's own confirmation dialogs, a redrawn Visual mode toolbar, an orange that is no longer brown, and optional micro-animations. Existing public sites stay identical to the byte unless their owner turns the micro-animations on. Sites on 1.10.x update in one click from Administration › Updates, after a backup.

### Added

- **Undo and redo everywhere in the editor.** Ctrl/Cmd+Z, Ctrl/Cmd+Shift+Z (or Ctrl+Y) and two new ↶ ↷ buttons in the editor bar undo and redo every change, in Blocks mode as in Visual mode: blocks added, moved, duplicated or deleted, items removed from a FAQ, features, team or variants, settings, AI rewrites, restored versions. Typing in one field is one step until a 3-second pause; inside the field you are typing in, Ctrl/Cmd+Z stays the browser's own, letter by letter. Up to 60 steps.
- **Deletions can be undone from a notification.** Deleting a block or an item (FAQ question, feature, team member, variant, menu item) shows "Deleted · Undo"; the notification stays while the pointer or keyboard is on it.
- **Visual mode: Delete key.** After Esc, Delete or Backspace removes the selected block (and Ctrl/Cmd+Z brings it back).
- **Micro-animations.** In the admin: dialogs, menus and notifications appear and leave smoothly, and a block that is added, moved, duplicated or restored flashes briefly in the lightning yellow, so you see at once what changed. They can be turned off per browser in My profile › Interface, and the system's "reduce motion" setting always turns them off. On the public site, a new **Appearance › Micro-animations** switch makes cards, features, FAQ answers and images slide in on scroll and adds a few hover effects: CSS only (under 1 KB, no script), transforms only (no layout shift, and text is never faded, so its contrast holds at every instant), nothing animated on page load, off for visitors who prefer less motion. Measured with Lighthouse 12 on the demo site: 100 in all four categories, on mobile and desktop, with the animations on or off. On for new sites; existing sites keep their exact pages until the switch is turned on.

### Changed

- **Confirmations use the admin's own dialog** instead of the browser's `confirm()` and `prompt()`: red button for risky actions, focus on "Cancel" so Enter never deletes by mistake, Esc to close. Deleting a page or post now asks once, with the optional redirect of its address in the same dialog (and a hint to avoid a 404). Adding a custom menu link asks for its text and address in one dialog. Restoring a version no longer asks for confirmation: it can be undone.
- **Visual mode toolbar redrawn.** Drawn icons replace the text characters (↑ ↓ ⧉ ✕ +↑ +↓), which some fonts showed as small squares. Tools are grouped (move · add above, add below, duplicate · delete), the delete cross sits apart at the end and turns red on hover, and buttons are larger (32 px).
- **Blocks mode toolbar.** The delete button is now a cross, set apart from the other tools and red on hover, labelled "Delete block"; after a deletion, the keyboard focus goes to the previous block.
- **"Needs attention" colour no longer brown.** Average SEO/GEO scores, warnings and meters use a clear orange (text 4.7:1 on its background, fills 3:1) instead of a brown that showed above the fold of the dashboard and editor.
- **Content filters stay on one line** (All, Pages, Posts, Products, Drafts, Scheduled) and scroll sideways when space runs out, on phones included.
- **"Imagine my art direction" with AI** no longer defaults to brown, beige or sand palettes: they are kept for businesses literally made of them (wood, leather, coffee, clay, bread), in one direction at most.

### Fixed

- Dark mode: the "Recommended" tag of the installer and settings choices was a dark brown pill; it now uses the lightning yellow.

### Still guaranteed

- **Your content does not move**, and your public site stays identical to the byte as long as the micro-animations stay off (they are only on for sites installed with 1.11.0).
- **Automated checks** on the source and on the archive.
- The 1.10.x → 1.11.0 update is signed (Ed25519) and verified before anything is touched, with automatic rollback.

### For maintainers

- New file `app/theme/motion.css` (appended to the inline style only when `appearance.motion` is on, before the custom CSS). New setting `appearance.motion` (default `false`; set to `true` by the installer).
- 18 new checks: `tests/ux.php` (16), plus one in `tests/run.php` (new sites start with micro-animations) and one in `tests/design.php` (art-direction prompt); `tests/design.php` also posts the new `motion` field with the Appearance form. The suite passes on the source and on the built archive (982 checks).
- Archive: 627 KB (+6 KB), 1.22 MB once unzipped. README banners and installation visuals show the new size in all 7 languages.

## 1.10.4 — 2026-11-04

Security release. A second, deeper audit of 1.10.3 confirmed the 1.10.2 fixes held and surfaced a new, smaller set of issues, all closed here: one high-severity issue in the release tooling (not in any installed site), one medium-severity issue (Google Drive), four low-severity issues, and six host-dependent hardening items. One further lead on reserved redirects is fixed as a precaution. Sites on 1.10.0–1.10.3 update in one click from Administration › Updates, after a backup.

### Security fixes

High severity (release tooling, not installed sites):

- **`tools/build.php --resign=<version>` now signs only an archive already signed for that version** (its SHA-256 and size must match a key-verified announcement in the Git history of `dist/latest.json`), or one whose SHA-256 the maintainer supplies in `ECLAIR_EXPECT_SHA256`. An archive swapped into `dist/` by someone without the signing key can no longer be re-announced as authentic.

Medium severity:

- **A Google Drive connection made before 1.10.3 (or redone by 1.10.2) is now removed until an administrator reconnects it.** Éclair could not tell which administrator had established it, so an admin deleted or demoted before the update could keep receiving full site backups. The connection is now revoked and the Security page asks an administrator to reconnect Google Drive.

Low severity:

- **Restoring a backup no longer revives sessions or MCP connections cut by "Log out everyone", "Log out my other devices", a new password, a password reset (by an admin or via FTP) or account deletion:** they are now deleted, not just refused.
- **Unpublishing or deleting content now clears the page cache even when a later write fails** (full disk…), so the retracted page is no longer served to visitors.
- **Rolling back to the previous version no longer overwrites a `.htaccess` or folder-protection file changed since the update** (a host's rule…): it is kept, its previous version is saved in `cache/update`, and the page says so.
- **Rebuilding the content index can no longer republish content deleted before 1.10.3 whose file was left behind:** a file the index does not list comes back as a draft for review.
- **Editors can no longer change the target of an administrator's `/.well-known/` redirect** by redirecting the page it points to (redirect chain collapse).

Hardening (host- or configuration-dependent):

- Data files (accounts, keys, vault) and backup archives are created private from the start, never briefly readable by other accounts, and the data folder is tightened to `0700` where the host allows it.
- If `data/site.php` is lost, the installer now stays locked until `data/install-window.php` is deleted via FTP; the window is kept, closed, after installing. Reinstalling still keeps accounts, keys and content.
- Images rejected by the provider's safety filter (FLUX, Ideogram) or lost after submission now count toward the monthly AI budget.
- The share image of a very large photo is no longer decoded beyond the host's memory limit: the page renders and is cached with the original as the share image.
- The MCP connector's anonymous registration and token counters are grouped into at most 4,096 per kind, so invented IPv6 networks can no longer create one counter file each.
- Backup copies of never-saved content left by 1.10.2 (with no site or account) are erased instead of being given to the only account of the site; copies of existing content are still kept.

### Still guaranteed

- **Your content does not move**, and your public site stays identical to the byte.
- **Automated checks** on the source and on the archive, including one regression test per fix.
- The 1.10.0–1.10.3 → 1.10.4 update is signed (Ed25519) and verified before anything is touched, with automatic rollback.

## 1.10.3 — 2026-11-03

Security release. It fixes every issue found by a full security audit of 1.10.2: 15 confirmed flaws (3 of medium severity, none critical or high) and 8 leads that depend on the server or the browser, all closed in code. It also applies more than fifty of the audit's hardening recommendations. Sites running 1.10.0, 1.10.1 or 1.10.2 update in one click from Administration › Updates. On sites with several accounts, **save any open edits before updating**: their unsaved editor backups from 1.10.2 are not kept (see "Editor" below).

### Security fixes

Medium severity:

- **"Log out my other devices" and "Log out everyone" no longer renew the password confirmation.** They used to re-run the login, which reset the 15-minute password confirmation and the 48-hour session lifetime: someone holding a session without the password could then create an administrator or download a backup.
- **Editors can no longer redirect `/.well-known/` or Éclair's own `/_eclair/` addresses.** A redirect on `/.well-known/acme-challenge/…` could make a certificate authority validate the domain for someone else. Existing redirects from these addresses are disabled ("Désactivée") and can be deleted. Admins can still redirect other `/.well-known/` addresses, such as `change-password`.
- **The content store is capped.** An account, the AI assistant or an MCP client could create drafts until saving, deleting and visitor search failed. A site now holds at most 3,000 contents; the AI stops creating drafts at 500; the search index keeps only published text, up to 16 MB (more than 1,500 long articles). Existing contents always stay editable.

Low severity:

- Deleting an account now clears the page cache: the author's profile no longer stays public in cached pages, feeds and exports.
- The AI assistant and MCP clients edit directly only a draft that is still a draft: content published or unpublished during their work gets a proposal instead of a live change.
- Usual-device cookies are now tied to the password and the account's sessions: a new password, "Log out my other devices", "Log out everyone", an admin reset or the FTP reset make other browsers forget them.
- Anonymous logins no longer create one file per e-mail address tried, and the Security page can no longer be made to fail by them.
- Backups never contain the vault (API keys, Google Drive token), sessions, limits or the update state, even when `ECLAIR_DATA` is written with a trailing slash.
- A page rendered while its content was being unpublished can no longer stay in the page cache.
- Rebuilding the content index (translation link, repair) can no longer put a draft back online, and public pages, `.md` copies, RSS, `llms-full.txt`, the sitemap and the product feed check each content's own saved status.
- Anonymous login failures can no longer push real events out of the security log.
- The contact form can no longer add header lines to the notification e-mail through the visitor's address.
- Rate limits no longer refill early. The contact form's 100 messages per day for the whole site and the MCP connector's 60 changes per hour are now strict, and login limits never accept a second batch at the end of a window.
- Logging out can no longer be undone by a request of the same session still in progress.
- Update announcements now carry a signed serial number and expiry date: a channel replaying an older announcement can no longer hide a new version or offer a withdrawn one again.

Leads closed in code (they depended on the server or the browser):

- A login lock file that cannot be opened no longer lifts the limit on simultaneous password checks, and one check is now reserved for your usual devices and signed-in users: a flood of attempts can no longer keep the owner out.
- The data lock (`data/.lock`) is never bypassed any more: Éclair recreates an unusable lock file, or refuses to save with a clear message instead of saving without protection.
- Following a redirect no longer rewrites the whole redirect list under the site-wide lock, and redirects (5,000), images (10,000) and categories (1,000) are capped.
- The Markdown exports (`.md`, `llms.txt`, `llms-full.txt`) can no longer carry HTML, images or links typed as text; real links keep their checked address.
- Google Drive: the connection is tied to the admin session that starts it, and is removed if the admin who connected it is deleted or demoted.
- MCP consent: connecting an app other than Claude or ChatGPT always asks for the password, and the "Autoriser" button is protected against double-clickjacking.
- Editor backup copies belong to the signed-in account and are erased at logout.

### Changed

- **Login and 2FA.**
  - Two simultaneous password checks for unknown devices, plus one reserved for your usual devices and signed-in users.
  - After the update, each usual device becomes "usual" again at its next successful login.
  - While 2FA is on, it can no longer be re-enrolled from the profile: to change phones, disable it with the current password, then enable it again. Enabling it asks for the password when the login is older than 15 minutes, and wrong setup codes are limited to 10 per 15 minutes.
  - A wrong current password in the profile counts toward the same limit as the password confirmation (10 per 15 minutes).
  - Users › your own account no longer offers "Désactiver la 2FA": use My profile, which asks for the current password.
  - The FTP reset refuses the example password printed in the guides and a reset file dated in the future.
- **Contact form.** Once the 100 messages per day for the whole site are reached, the form refuses everyone until 24 hours after the first of them (it reopened after 6 hours before). E-mail addresses with quotes, backslashes, spaces or line breaks are refused everywhere.
- **MCP connector.** Unknown apps always need the password. On every consent page, "Autoriser" starts greyed out and turns on after a moment once you move the mouse, touch the screen or use the keyboard; JavaScript is required. Claude and ChatGPT show a "start this yourself" notice. Searches longer than 200 characters are refused.
- **Updates page.** "Tu as la dernière version" appears only after a successful check of a fresh signed announcement. An older announcement is refused and reported; an announcement not renewed for 180 days shows a warning (installing stays possible). If an automatic rollback cannot complete, the page says to restore `cache/update/previous` by FTP.
- **Google Drive.** The connection code is shown only in the session that started the connection, for 15 minutes after it starts; other admins see that a connection is in progress. The card shows who connected the account. Reconnecting another Google account revokes the previous connection. A connection made before 1.10.3 is flagged: disconnect and reconnect it so Éclair records who set it up.
- **Security page.** Real events and the latest anonymous login failures are shown together; anonymous failures are kept in their own file. Logs roll over to a previous segment instead of losing their older half. Blocked account counters show the accounts they cover.
- **Editor.** The local backup copy of unsaved work now belongs to the signed-in account and is erased at logout; another account in the same browser is never offered it. Copies saved by 1.10.2 are kept on a site with a single account, and erased when there are several accounts. Two Éclair sites on the same domain (one in a sub-folder) never touch each other's copies.
- **AI assistant.** It stops mid-request when the account is deleted, its password reset or its AI access removed. A proposal becomes outdated as soon as its content changes, even within the same second, and applying it never changes the publication state.
- **Public site.** An author page exists only for an account with at least one published article. Page numbers with leading zeros (`/blog/page/01`) return 404. The Markdown copies escape Markdown characters typed as text (`\[` in the raw file). Published pages are otherwise unchanged, byte for byte.
- **Dashboard.** The site-health list is shown to administrators only.
- **Media.** `media/` no longer serves `.js` or `.mjs` files (update the Nginx rules in the guide if you use Nginx).
- The archive grows from 602 KB to 619 KB (security code and translations). README, guides, banner and installation visual give the new size.
- **Data lock.** On storage without working file locks, Éclair refuses to save with a clear message instead of saving unprotected; the message is shown everywhere (pages, contact form, admin), not as a generic error.
- **Installer.** Re-running it after `data/site.php` was lost refuses the e-mail of an existing account instead of creating a duplicate, keeps the existing keys, and a failed installation never deletes accounts or content that were already there.
- **Redirects.** A list that already holds more than 5,000 redirects (from 1.10.2) is never cut in bulk: each new automatic redirect replaces the oldest one, and existing redirects stay editable.

### For maintainers

- `dist/latest.json` keeps its original signature, read by sites on 1.10.0 to 1.10.2, and gains a second one (`v2`) covering a serial number and a 180-day expiry. Re-sign the channel before it expires, even without a release: `ECLAIR_SIGNING_KEY=… php tools/build.php --resign`. A withdrawal announces an older archive again: `--resign=<version>`.
- Signed builds run only in a Git checkout, include only tracked files and record the source commit in the manifest. Translation sources (`i18n/*.php`) are read as data and must stay plain arrays of literal strings.
- Forks with their own update channel must publish announcements built by the 1.10.3 (or later) `tools/build.php`: 1.10.3 sites treat an announcement without the `v2` signature as a replay. Signed builds refuse symbolic links and mark the manifest `dirty` when tracked files have uncommitted changes.
- New security regression tests: `tests/sec-A.php`, `tests/sec-B1.php`, `tests/sec-B2.php`, `tests/sec-C1.php`, `tests/sec-C2.php` and `tests/sec-review.php` (918 checks in total). The CLA workflow no longer starts for plain issue comments.

## 1.10.2 — 2026-11-02

Sites running 1.10.0 or 1.10.1 update in one click from Administration › Updates.

### Fixed

- **Archive refused by some hosts' antivirus.** o2switch's file manager blocked the archive with `{HEX}Malware.Expert.php.unlink.file.get.contents…chmod.UNOFFICIAL FOUND`. It was a false positive on the one-click update code: one PHP file deleted, read, wrote and changed the permissions of files in the same order as some malware does. These file operations now live in a small separate class (`app/lib/Disk.php`), and a test checks that no shipped PHP file contains that sequence any more. Sites see no difference.
- **Google Drive backups now open for every site.** The connection relied on Google credentials built into the archive, which were never configured, so the Google Drive card stayed closed. Each site can now use its own Google app: Security › Google Drive shows a step-by-step guide (free, about ten minutes, once), then you paste the client ID and secret. The secret is encrypted on your server and never shown again. Credentials built into an archive or set in `eclair-config.php` still work.
- Dashboard: with the assistant open, the side column moves below the main column instead of squeezing it.
- Settings › Appearance: the "Site style", "Art direction" and "Theme" groups no longer show the browser's default frame.

### Changed

- Editor: the block list, the formatting bar, the AI menu, the block boxes and the save status use drawn icons instead of emoji. Emoji in your own content (for example in a Features block) are unchanged.
- The archive grows from 594 KB to 602 KB (Google app guide, drawn icons in the editor, translations).
- README and guides: the screenshots of the editor, the assistant, the visual mode, MCP, the art directions, the appearance settings, the product editor, the AI & GEO settings and the media library show the new design, in all 7 languages. The banner and the installation visual give the new archive size.

## 1.10.1 — 2026-11-02

First version released under the GNU Affero General Public License v3.0 only. Sites running 1.10.0 update in one click from Administration › Updates.

### Changed

- **New design for the administration**, following the typography, color, layout and onboarding guidelines of [Impeccable](https://github.com/pbakaus/impeccable):
  - One typeface, Schibsted Grotesk (SIL Open Font License 1.1), served by the site itself (no third-party request), on a fixed type scale with tabular figures for numbers.
  - A new OKLCH palette: an ink-violet navigation rail, a paper background, and the yellow of the lightning bolt kept for what needs attention (the next step, unread counts). Light and dark themes are designed separately, and every text meets WCAG AA contrast.
  - Dashboard in two columns: first steps, recent content and the AI prompt on the left; site figures, average SEO and GEO scores and site health on the right.
  - First steps: the next step is highlighted, each step says why it matters, and progress is shown step by step.
  - Installer: the five steps are listed on the left, with drawn icons for site types and AI choices. The login page is simpler.
  - Drawn icons replace emoji across the administration (notices, empty states, choices, assistant suggestions).
- The archive grows from 528 KB to 594 KB: the font file (47 KB) and the full text of the AGPL (11 KB more than the MIT License).
- **License: Éclair CMS is now licensed under the GNU Affero General Public License v3.0 only (AGPL-3.0-only)**, instead of the MIT License. Code up to and including commit `402be69` (tag `last-mit`, version 1.10.0) remains available under the MIT License. See [`NOTICE`](NOTICE) and [`LICENSE`](LICENSE).
- Every source file now starts with an SPDX license header (`AGPL-3.0-only`, copyright Thierry Gustin). The public site's pages are unchanged.
- The distributed archive now includes `NOTICE.txt` next to `LICENSE.txt` and `THIRD-PARTY-NOTICES.txt`.

### Fixed

- One-click updates: rolling back now also restores the files outside the code that an update replaces (folder protections, configuration template) and removes the ones it added. Before, they stayed in their new version and the integrity check reported them by mistake. Rolling back from 1.10.1 to 1.10.0 is handled too.
- Updates page: missing space after the date of the last check.

### Added

- [`TRADEMARK.md`](TRADEMARK.md): trademark policy for "Éclair CMS", "Éclair" applied to the software and the logo. The AGPL covers the code, not the name; forks must use another name and logo.
- [`CLA.md`](CLA.md): individual Contributor License Agreement. Contributors keep their copyright and grant a license that also allows commercial licensing (dual licensing).
- CLA Assistant workflow (`.github/workflows/cla.yml`): contributors sign the CLA with a comment on their pull request.
- [`CONTRIBUTING.md`](CONTRIBUTING.md): how to contribute, in English and French.
- A commercial license is available for products or services that cannot meet the AGPL's obligations: contact thierry.gustin@gmail.com.

## 1.10.0 — 2026-11-02

Last version released under the MIT License (tag `last-mit`). One-click signed updates with automatic rollback, and Google Drive backups. See the [release notes](https://github.com/Jacckisback/eclair-cms/releases/tag/1.10.0).
