=== Midground Builder ===
Contributors: midground
Tags: page builder, parallax, scroll animation, header footer, editor
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual page builder with parallax, scroll-driven motion, a header and footer, and readable HTML that stays when the plugin goes.

== Description ==

Midground Builder is a visual editor for pages, posts, the header and the footer. Build with drag and drop or tap and keyboard, see the result live, and add motion without code:

* 42 elements: layout (section, container, grid, columns, stack, spacer), content (heading, text, image, gallery, video, icon, button, divider), blocks (hero, card, banner, quote, price list, call to action, feature, icon box, icon boxes, reviews), navigation (menu, breadcrumbs, search, tabs, accordion, map, announcement bar), dynamic data (post list, post title, post content, featured image, post info, comments), a parallax section, and utilities (form, custom HTML, shortcode).
* Twelve motion effects with a strength slider and start and end on a visual scroll chart: rise, fade, slide and zoom in, parallax drift, effects that play once when an element appears, text whose words fade in one after another, and hover lift and zoom. Visitors who ask for reduced motion get a still page.
* Background videos (media library, video file links, YouTube, Vimeo) with a poster, a choice for phones and built-in consent – or your cookie plugin's.
* A text editor on the page and in the settings, resize and spacing handles, per-screen-size settings, fields that show the value that applies now, and sliders on every number.
* Layers panel, undo and redo, copy and paste, locking and hiding, global colours, fonts and type sizes with Google fonts served from your own site, autosave, revisions and a local backup when the connection drops.
* A header and footer for the whole site, made with the same editor, sticky or laid over the first section. One of each is created on first run.
* A library of ready-made sections and a business front page.
* Forms from Gravity Forms, Contact Form 7, WPForms, Fluent Forms and Ninja Forms; maps from OpenStreetMap or Google Maps; reviews written by you or from Google.
* Search engine settings that step aside for Yoast SEO, Rank Math and SEOPress.
* Converts existing block or classic content into elements, with a report and a preview; the original is kept and can be restored.
* A guided tour and a user guide in the editor's Help menu. English and Norwegian (Bokmål).

= Your content stays yours =

Every page is stored twice: as a versioned document (post meta, copied into revisions) and as a readable HTML copy in the post content. Deactivate or delete the plugin and your pages still show their text, images and links. Switch themes and Midground content keeps rendering. Nothing is ever deleted on deactivation.

= Midground Pro =

Midground Pro is a separate, paid add-on from https://midgroundwp.com/pricing/. It adds pinned scenes, depth groups, horizontal sequences, 3D models, sliders, countdowns, logo bands, popups, bookings, text that rises in letter by letter, pointer effects, templates for posts, archives, search, 404 and the shop with display rules, WooCommerce elements, reusable components, client mode, export and import, WPML and Polylang, an AI assistant with your own key, tools for AI agents and more starter sites. Midground Builder works fully without it, and nothing in this plugin is locked. Pages built with Pro keep their content if Pro is removed.

= Privacy =

Midground Builder does not track visitors, and it does not contact other services unless you turn on a feature that needs one. Features that use another company's service use your own API key (Google Maps, Google reviews) – Midground has no keys of its own. Videos and maps from other services load only after the visitor agrees; Midground can ask with its own small notice or let your cookie plugin decide. Google fonts are copied to your site once, so visitors never contact Google. See "External services" below.

== External services ==

Midground Builder only connects to these services when you use the feature named. Nothing is sent when you do not.

* **Google Fonts** (fonts.googleapis.com and fonts.gstatic.com) – when an administrator picks a Google font under Design, its font files are downloaded once and served from your own site: the whole file, and the same font in Google's language subsets (latin, cyrillic …) so pages load only what their text needs. Fonts added before version 1.4.3 get their subsets once, in the background, after the update. Only the font's name and the requested styles are sent. Terms: https://developers.google.com/fonts/terms – Privacy: https://policies.google.com/privacy
* **OpenStreetMap Nominatim** (nominatim.openstreetmap.org) – when an editor types an address in a map element and presses "Find", the address is sent to find its coordinates. Results are cached. Usage policy: https://operations.osmfoundation.org/policies/nominatim/ – Privacy: https://osmfoundation.org/wiki/Privacy_Policy
* **OpenStreetMap maps** (www.openstreetmap.org) – a map element set to OpenStreetMap shows an embedded map to visitors, after they agree to load it. The map's coordinates are sent. Terms: https://osmfoundation.org/wiki/Terms_of_Use – Privacy: https://osmfoundation.org/wiki/Privacy_Policy
* **Google Maps Embed API** (www.google.com/maps/embed) – a map element set to Google Maps shows a map with your own API key, after the visitor agrees. The place and your key are sent. Terms: https://cloud.google.com/maps-platform/terms – Privacy: https://policies.google.com/privacy
* **Google Places API** (places.googleapis.com) – a reviews element set to Google fetches your place's rating and reviews with your own API key. The place ID and site language are sent; results are cached. Terms: https://cloud.google.com/maps-platform/terms – Privacy: https://policies.google.com/privacy
* **YouTube** (www.youtube-nocookie.com, i.ytimg.com) and **Vimeo** (player.vimeo.com) – a video or background video from these services loads when the visitor agrees or presses play. The video's ID is sent. YouTube terms: https://www.youtube.com/t/terms – Privacy: https://policies.google.com/privacy – Vimeo terms: https://vimeo.com/terms – Privacy: https://vimeo.com/privacy

== Installation ==

1. Install Midground Builder under Plugins → Add New, and activate it.
2. Optional: activate the Midground theme, and install the Midground Demo Content plugin for a starter site.
3. Open a page and choose "Edit with Midground", or use Midground → Start → New page with Midground. A short tour shows you around.
4. Optional: with Midground Demo Content active, import the starter site under Midground → Starter sites.

== Frequently Asked Questions ==

= What happens if I deactivate the plugin? =

Pages keep their HTML copy, so the text, images and links stay. Motion, 3D and exact styling return when you activate the plugin again. The Midground theme styles the copy so it stays tidy.

= Who can edit what? =

Anyone who can edit a page can build it. The header, footer and global design values need the "edit_theme_options" capability (administrators). The Custom HTML element is cleaned for everyone: post HTML, embedded frames, video and audio stay; scripts, style blocks and event attributes are removed.

= Is there a WP-CLI command? =

`wp midground status` shows what Midground manages; `wp midground refresh` re-renders the HTML copies and CSS from the stored documents.

= I used Kulisse 1.0. What happens to my site? =

Midground is the new name. Deactivate Kulisse Builder and activate Midground Builder: pages, templates, settings and design values are moved over automatically. If you used the Kulisse theme, switch to the Midground theme yourself under Appearance → Themes; its settings are already copied.

= What happens to pages built with Midground Pro if Pro is removed? =

They keep working. Content inside Pro's containers (depth groups, scenes, horizontal sequences, sliders) shows as a plain stack, Pro's effects stop moving, and popups stay hidden. Everything is kept, and comes back when Pro is active again. The editor marks what comes with Pro.

== Screenshots ==

1. The editor: add elements on the left, build on the page itself, change the style on the right.
2. Motion for one element, with strength and timing.
3. The library of ready-made sections.
4. Colors, fonts and type sizes for the whole site in one place.
5. The phone view, in the same editor.
6. The page as a visitor sees it, made with the free builder.

== Changelog ==

= 1.4.3 =
* Google fonts are copied in their language subsets (Latin, Latin Extended, Cyrillic, Greek …), so a page downloads only the alphabets its text needs. Fonts already on a site are split once after the update.

= 1.4.2 =
* Reviews from Trustpilot are removed: Trustpilot does not allow plugins to use its API. A Reviews element that was set to Trustpilot now shows the reviews typed into it. Reviews from Google stay.

= 1.4.1 =
* The full-width page layout escapes what it prints in block themes (the theme's header and footer parts and the page); in classic themes WordPress prints the theme's header itself.
* Inline styles are escaped where they are added (wp_strip_all_tags).
* `wp midground doc export --file` writes only .json files, and only into wp-content/uploads/midground-exports/.

= 1.4.0 =
* Names Midground stores (post types, post meta, options and cached data) now start with "midground". The update moves what is already there, once.
* Rendered pages are escaped with the HTML Midground's elements write; shortcodes in them (forms, say) run afterwards, as in any block. Structured data for FAQs and breadcrumbs is printed at the end of the page.
* Scripts and styles Midground needs in the page are added through WordPress (wp_enqueue_script, wp_add_inline_script, wp_add_inline_style). A section shown after the page's head has its styles printed with the other late styles.
* Template rules other than "the whole site", reusable components and Midground Pro's parts of the editor (the AI assistant, export, the depth view, 3D and booking fields) are now entirely in Midground Pro. Midground Builder offers documented extension points for them: settings, field types, library tabs, element menus, field tools and more.
* Font preloading goes through WordPress (wp_preload_resources); header and footer templates are escaped like pages.
* Moving a Kulisse site no longer switches the theme: the notice says how to switch to the Midground theme.
* Translations come from translate.wordpress.org.

= 1.3.1 =
* The Custom HTML element is cleaned for everyone: post HTML, embedded frames, video and audio stay; scripts, style blocks and event attributes are removed. HTML that is already saved, or not changed, is kept. Midground Pro keeps HTML as written for users who may post unfiltered HTML.
* The note for sites from before 1.3 can be dismissed.
* The agent skill moved to Midground Pro, with the tools for AI agents.

= 1.3.0 =
* Midground Builder is now free. Midground Pro, a separate add-on, brings pinned scenes, depth, 3D, sliders, countdowns, logo bands, popups, bookings, pointer effects, the shop, site templates beyond the header and footer, components, client mode, export and import, WPML and Polylang, the AI assistant and the tools for AI agents. Sites that have Midground Pro work as before.
* Without Pro, content made with it keeps showing: the content of its containers as a plain stack, with a note in the editor. Nothing is deleted.
* The editor lists Pro's elements and effects, marked Pro.
* One starter site (the agency) comes with Midground Demo Content; Pro adds Skumring and five more.
* Sites that bought Midground before 1.3 are told to install Midground Pro from their account; their licence includes it.

Earlier versions (1.0–1.2, when Midground was one paid plugin) are in changelog.txt.

== Development ==

The editor and the frontend scripts are written in the src/ folder and bundled with esbuild into assets/ (the minified files there are built from src/). The PHP is not minified. Translations come from translate.wordpress.org.

== Third-party software ==

Lucide icons (ISC), and the fonts Schibsted Grotesk and Newsreader (SIL Open Font License 1.1, see assets/fonts/LICENSE.md). Full texts in THIRD-PARTY-LICENSES.txt.
