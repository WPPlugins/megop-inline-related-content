=== Megop Inline Related Content ===
Contributors: hamuo1372
Tags: related posts, inline related posts, internal links, content marketing, persian
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Related-content boxes inside your articles, where readers decide whether to keep reading. Relevance scoring, stable targets, RTL-first, click stats.

== Description ==

Megop Inline Related Content inserts small "read next" boxes inside the body of your posts instead of a list at the bottom nobody reaches.

**Relevance, not chance.** Every post gets a precomputed, stable list of targets scored on several signals: shared categories (rare categories weigh more), title and heading overlap with Persian-aware normalization and IDF weighting, keyword phrases of the target found in the post (from Megop SEO), recency, and how few internal links the target already has, so orphan articles finally get traffic. The boxes count as internal links themselves, so a target that has collected its share stops taking the visible slots and the next orphan gets them.

**Placement that respects the text.** Boxes are spread evenly by word count and snapped to safe boundaries between top-level elements, ideally right before a section heading. Never inside lists, tables, quotes, code, figures or nested layouts; never directly after a heading or an image.

**Fast by design.** Targets are built when a post is published and refreshed in the background. A page view costs one cached lookup; no random queries, no external requests, no licensing, no tracking of your site.

**Looks like your site.** Four styles (card, line, button, bar), CSS variables for every color and size, separate font size, line height and title weight for desktop, tablet and phone, a live preview of a real post in your own theme at any of the three widths, RTL-first with logical properties, dark-mode aware, a single small stylesheet, semantic `<aside>` markup, lazy-loaded thumbnails.

**Measured.** An optional beacon counts impressions and clicks per position, style and target, even behind a page cache, so you can see which spot and which look actually get clicked.

**In your hands.** Per-post switches (no boxes, never a target, pinned or blocked targets), a `[megop_related]` shortcode, a block for the block editor, a classic editor button, a test tool that explains every decision, coverage reports, WP-CLI commands, and a shadow mode to try everything before visitors see a single box.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen.
2. Activate it. Targets for all published posts are queued and built in the background.
3. Open **Megop Related** in the admin menu. The plugin starts in shadow mode: check a few posts with the test tool or the preview, then press **Go live**.

== Frequently Asked Questions ==

= Where do the boxes go? =

Between top-level elements only, spread evenly by word count with minimum distances you control, and preferably right before a section heading. The test tool on the Overview tab shows the exact spots for any post and explains why a post gets fewer boxes.

= How are related posts chosen? =

By a weighted score of shared categories, title/heading overlap, keyword matches, recency and inbound link count. You can change the weights, exclude categories, tags and posts, skip noindex posts, pin or block targets per post.

= Does it slow my site down? =

No. Targets are computed in the background and stored with the post. Rendering reads that list and runs one cached query. The front end loads one small stylesheet and, if statistics are enabled, a tiny script.

= Does it work with page caches? =

Yes. Targets are stable, so cached pages stay correct. When targets change, the affected page is purged automatically on LiteSpeed Cache, WP Rocket, W3 Total Cache and WP Super Cache. The statistics beacon works from cached pages.

= Can I place a box manually? =

Yes: `[megop_related]`, `[megop_related posts="12,345" count="2" style="line" label="See also"]`, the "Megop related box" block, or the "Related" button in the classic editor. A post with a manual box gets no automatic boxes.

= Is it right-to-left friendly? =

It was built RTL-first and uses logical CSS properties, so it renders correctly in both directions.

== Screenshots ==

1. A card box inside an article.
2. Overview with index status, statistics and the test tool.
3. Appearance settings with live preview.
4. Statistics by position and style.

== Changelog ==

= 1.1.1 =
* Every database query that takes a list of IDs, post types or meta keys now passes each value through $wpdb->prepare() with its own placeholder, and table names use the %i identifier placeholder.
* Fixed: the reciprocal-link penalty was read before it was set, so it never took effect.

= 1.1.0 =
* Reciprocal links are now penalised: a target that already links back to the post loses score, so two articles stop pointing at each other for ever.
* New Report tab: how the rendered links are spread over targets, saturated targets, rescued orphans, reciprocal pairs and click-through rate per style.
* Optional A/B test of the box styles, scored from the impression and click counters that were already collected.
* Thumbnail aspect ratio is a setting (16:9, 3:2, 4:3, 1:1).
* Optional minimum score, so a weak target can be dropped instead of shown.
* The admin screens can be switched between English and Persian independently of the site language.

= 1.0.0 =
* First release: multi-signal relevance engine, background index, depth-aware placement, four styles, statistics beacon, shortcode, block, classic editor button, meta box, WP-CLI, shadow mode, import of Inline Related Posts settings.

== Upgrade Notice ==

= 1.1.1 =
Safer database queries and a working reciprocal-link penalty. Rebuild the target lists after updating.

= 1.1.0 =
Reciprocal-link penalty, internal-linking report, style A/B test. Rebuild the target lists after updating.

= 1.0.0 =
First release.
