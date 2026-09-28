=== ATS Moknah ===
Contributors: moknah
Tags: text-to-speech, tts, accessibility, audio, ai-voice
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Convert WordPress articles into engaging AI-powered speech with text highlighting and track listener engagement with advanced audio analytics.

== Description ==

ATS Moknah (Article to Speech) transforms your written content into high-quality AI voice narration using the Moknah TTS API. Each post can be converted to speech with synchronized text highlighting, providing enhanced accessibility and a better listening experience for your readers.

With **over 95 different AI voices** supporting **multiple Arabic dialects** and **multiple languages**, you can deliver content that resonates with your diverse audience in their preferred voice and language.

Now featuring a robust **Audio Analytics Dashboard**, you can track exactly how your audience is engaging with your generated audio directly from your WordPress admin panel.

= Key Features =

* 🎙️ **AI-Powered Text-to-Speech** - Convert articles to natural-sounding speech
* 🌍 **95+ AI Voices** - Choose from a vast library of professional AI voices
* 🗣️ **Multiple Arabic Dialects** - Support for various Arabic regional dialects (Gulf, Egyptian, Levantine, Maghrebi, and more)
* 🌐 **Multi-Language Support** - Generate speech in multiple languages
* 📝 **Text Highlighting** - Synchronized text highlighting follows the audio
* 📊 **Advanced Audio Analytics** - Track impressions, plays, completion rates, and listen times
* 📈 **Exportable Reports** - Generate structured, business-ready CSV reports with date filtering
* ⚙️ **Per-Post Control** - Enable/disable speech generation for individual posts
* 🗂️ **Any Post Type** - Enable ATS for posts, pages, and custom post types
* 📍 **Player Position per Post Type** - Top or bottom of content, or before/after any element (CSS selector)
* 🤖 **AI Preprocessing** - Clean and optimize text for better speech quality
* 🔐 **Secure API Integration** - Uses the Moknah TTS API for reliable voice generation
* 🎨 **Player Design Studio** - Live preview, colors, icons, presets, and publish site-wide
* ✨ **Pro Player Presets** - Aurora Card, Waveform, Editorial, Vinyl, and Island layouts
* 🧩 **Custom CSS** - Add your own CSS, or edit the player's full built-in stylesheet
* 🚗 **Car Mode** - Large-button, distraction-free listening mode
* 📧 **Email Notifications** - Get notified when audio generation is complete

= How It Works =

1. Install and activate the plugin
2. Get your API key from Moknah.io (contact sales@moknah.io)
3. Configure your settings and choose from 95+ voices
4. Enable speech generation for individual posts
5. Audio player automatically appears on the frontend
6. Monitor listener engagement via the built-in Analytics dashboard

= Perfect For =

* News websites and blogs
* Educational content
* Accessibility compliance
* Multilingual websites
* Arabic content creators
* Content publishers targeting diverse audiences

= API Key Required =

To use ATS Moknah, you need an API key from Moknah.io.

**Email**: sales@moknah.io
**Subject**: API Key Request for ATS Moknah Plugin

Include your website URL and intended usage in your request.

= Privacy & Data Usage =

ATS Moknah sends post title/content to the Moknah TTS API only when audio generation is requested.

ATS Moknah stores generated audio metadata and analytics events in your WordPress database.

Analytics may use anonymized identifiers (for example: salted visitor hash, salted IP hash, masked IP, truncated user-agent) to support deduplication and reporting.

When country headers are unavailable, the plugin may call `ipapi.co` to resolve a 2-letter country code.

For your site’s full policy text, WordPress provides a detailed template in **Settings → Privacy → Privacy Policy Guide**.

= Support =

For technical support, API questions, or feature requests:

* **Email**: sales@moknah.io
* **Website**: [https://moknah.io/](https://moknah.io/)

== Installation ==

= Automatic Installation =

1. Log in to your WordPress admin panel
2. Go to Plugins → Add New
3. Search for "ATS Moknah"
4. Click "Install Now" and then "Activate"
5. Navigate to Settings → ATS Moknah to configure

= Manual Installation =

1. Download the plugin files
2. Upload the `ats-moknah` folder to `/wp-content/plugins/` directory
3. Activate the plugin through the 'Plugins' menu in WordPress
4. Navigate to Settings → ATS Moknah to configure

= Configuration =

1. Go to **WordPress Dashboard → Settings → ATS Moknah**
2. Enter your Moknah API key in the provided field
3. Choose from **95+ AI voices**
4. Configure callback URL for API responses
5. Customize frontend display options
6. Click **Save Changes**

== Frequently Asked Questions ==

= Do I need an API key? =

Yes, you need a Moknah API key to use this plugin. Contact sales@moknah.io to request your API key.

= How much does the API cost? =

Contact sales@moknah.io for pricing information and plans.

= How does the Analytics tracking work? =

The plugin tracks player events (impressions, plays, duration listened, and completions) through a protected and rate-limited REST endpoint using a signed tracking token. Events are then aggregated in your WordPress database for reporting.

= What languages and dialects are supported? =

ATS Moknah supports multiple languages with over 95 different AI voices. We offer extensive support for Arabic dialects including Gulf, Egyptian, Levantine, Maghrebi, and more. Contact sales@moknah.io for a complete list of available languages, dialects, and voices.

= Can I use different voices for different posts? =

Yes! Each post can be configured with its own voice, language, and dialect settings.

= Does it work with all post types? =

Yes. In **Settings → ATS Moknah → Display Settings**, choose which public post types (posts, pages, custom post types) get ATS. You can also choose the player position for each post type: top of content, bottom of content, or before/after any element you choose by CSS selector (e.g. `.entry-meta`).

= Can I use this on multiple sites? =

API key usage terms depend on your agreement with Moknah. Contact sales@moknah.io for multi-site licensing.

= How do I enable speech for a post? =

1. Create or edit a post (or any enabled post type)
2. Find the **ATS Options** box in the editor sidebar
3. Turn on **Enable Text-to-Speech**
4. Turn on **AI preprocessing** if desired
5. Select your preferred **voice** and listen to the preview
6. Save your edits, then click **Generate Audio**
7. You'll be notified by email when the audio is ready (if enabled in settings)

= Can I customize the audio player design? =

Yes. Go to **ATS Moknah → Player Design**:

* Change colors (dark and light themes), texts, icons, default states, and Car Mode options with a live preview.
* Start from a built-in preset, including the **Pro** presets (Aurora Card, Waveform, Editorial, Vinyl, Island).
* Open **Custom CSS**:
  * **Additional CSS** – add your own rules on top of the player styles. One-click buttons insert selectors for common parts of the player.
  * **Player stylesheet** – click **Customize stylesheet** to edit or remove any built-in rule. Your copy replaces the plugin's stylesheet after you publish; **Reset to default** restores it.
* Save your design as a preset, then **Publish** to apply it on your site.

Tip: start rules with `#mk-mp-d1` so they only affect the player. While the player is playing, it has the class `mk-mp-is-playing`.

= Where do I put the player on the page? =

In **Settings → ATS Moknah → Display Settings**, each enabled post type has its own position:

* **Top of content** (default)
* **Bottom of content**
* **Before a custom element** / **After a custom element** – enter a CSS selector such as `.entry-meta`, `#post-title` or `.wp-block-post-featured-image`. The first match on the page is used. If nothing matches, the player shows at the top of the content.

= What happens when audio generation fails? =

The ATS Options box shows a clear error card: what went wrong (for example not enough credits, API key rejected, timed out, could not reach Moknah), what to do next, and the technical details. Existing audio stays live on the post, and you can click **Try Again**.

= Is there a limit on article length? =

Limitations depend on your API plan. Contact Moknah for details.

= How does the plugin handle multilingual posts? =

ATS Moknah does not automatically manage multilingual posts. Language detection and multilingual management are the responsibility of the site and its developers.

To prevent audio conflicts when multiple language versions share the same post ID, generate a unique TTS identifier per language. See the documentation for implementation details.

= Where is the audio stored? =

Audio files are generated by the Moknah TTS API and delivered via callback. Storage details depend on your API configuration.

= How long does audio generation take? =

Audio generation time depends on article length and API load. You'll receive an email notification when generation is complete (if enabled).

== Screenshots ==

1. Admin settings page - Configure API key and voice settings
2. Post editor meta box - Enable speech generation per post
3. Frontend audio player - Synchronized text highlighting
4. Analytics dashboard - Track impressions, plays, completion rates, and listen times
5. Frontend audio player (playback state) - Demonstrates active playback controls and highlighting context

== Changelog ==

= 1.4.0 =
* Added support for pages and custom post types – choose which post types get ATS in Display Settings.
* Added player position per post type: top of content, bottom of content, or before/after a custom element (CSS selector).
* Redesigned the ATS Options box in the post editor: status badge, clearer toggles, voice preview, generated audio section, and current player position.
* Added clear, actionable error messages for failed generations (credits, API key, timeout, connection, callback, and more) with technical details.
* Added Custom CSS to Player Design, with a code editor, live preview, and one-click selector buttons.
* Added "Player stylesheet" editing: customize or remove any built-in player style, with reset to default and a notice when a plugin update changes the default stylesheet.
* Added five Pro player presets: Aurora Card, Waveform, Editorial, Vinyl, and Island.
* Added the `mk-mp-is-playing` class on the player while audio is playing, for styling.
* Analytics now include all post types; heatmap post search covers enabled post types.
* Added filters: `ats_moknah_enabled_post_types`, `ats_moknah_player_position`, `ats_moknah_player_selector`.
* Fixed the "Generate Audio" button being invisible in the block editor.
* Removed the "After byline" position; existing sites now use "Top of content" (use "After a custom element" with `.byline` for the old behavior).

= 1.3.2 =
* Redesigned Listen Heatmap with a canvas-based chart featuring Y-axis, X-axis time labels, hover tooltip, and a retention curve line.
* Fixed heatmap bar colors — high-retention segments now correctly display green, low-retention segments red.
* Fixed heatmap search dropdown positioning so it floats above the form instead of shifting the layout.
* Added flatpickr date-range picker support to the heatmap tab.
* Fixed mute icon not updating visually when audio is muted via the volume icon button.
* Fixed volume slider dragged to zero not showing the mute icon (string-to-number type coercion).
* Fixed Car Mode autoplay advancing to the next article when Car Mode is not active.

= 1.3.1 =
* Fixed Car Mode title marquee animation for perfect RTL/LTR support.
* Fixed marquee animation speed calculation based on text length and container size.
* Fixed marquee looping to eliminate visual glitches and jarring jumps on all screen sizes.
* Improved animation performance with adaptive speeds (50px/sec on mobile, 120px/sec on desktop).
* Enhanced marquee duration calculation to ensure seamless infinite loops in both directions.

= 1.3.0 =
* Added Car Mode for an optimized listening experience while driving.
* Improved player UI/UX for better accessibility and usability.
* Enhanced frontend and admin player design controls.

= 1.2.0 =
* Added Player Design settings page with live preview and responsive viewport testing.
* Added built-in synced color presets and improved preset management flows.
* Added preset publish workflow for applying player design site-wide.
* Improved API key settings security (masked display, empty-field keep behavior).
* Added activation-time PHP version enforcement (requires PHP 8.2+).
* Added concise Privacy & Data Usage documentation for install-time transparency.
* Added explicit third-party geolocation disclosure for `ipapi.co` usage.

= 1.1 =
* Added comprehensive Audio Analytics Dashboard.
* Added daily engagement tracking (Impressions, Plays, Completions, Listen Time).
* Added structured Business CSV exports with custom date range filtering.
* Refactored plugin architecture (OOP/PSR-4) for improved performance and WordPress standards compliance.
* Enhanced UX/UI for settings and analytics with full RTL accessibility support.

= 1.0 =
* Initial release
* Article to speech conversion
* 95+ AI voices available
* Multiple Arabic dialects support
* Multi-language support
* Text highlighting synchronization
* Per-post generation control
* AI preprocessing option
* Email notification system
* Admin settings panel
* Frontend audio player integration

== Upgrade Notice ==

= 1.4.0 =
Custom post types, per-type player position (including custom CSS selectors), a redesigned post editor box with clear error messages, Custom CSS and stylesheet editing, and five new Pro player presets. Note: "After byline" was replaced by "Top of content" – set "After a custom element" with `.byline` to keep the old placement.

= 1.3.2 =
Bug fix and enhancement release: Redesigned heatmap analytics with canvas chart, fixed mute icon display, and fixed Car Mode autoplay running outside of Car Mode.

= 1.3.1 =
Bug fix release: Improves Car Mode title marquee animation with perfect RTL/LTR support, seamless looping on all screen sizes, and adaptive animation speeds.

= 1.3.0 =
Introduces Car Mode for an optimized audio listening experience while driving, with enhanced player UI/UX improvements.

= 1.2.0 =
Introduces Player Design controls, activation-time PHP safety checks, and updated Privacy & Data Usage transparency.

= 1.1 =
Major update introducing the Audio Analytics Dashboard, CSV reporting, and a refactored optimized architecture.

= 1.0 =
Initial release of ATS Moknah - Article to Speech plugin.

== Additional Information ==

= Multilingual Implementation Note =

ATS Moknah does **not automatically manage multilingual posts**.
Language detection and multilingual management are the responsibility of the site and its developers.

> ⚠️ Conflicts only occur if multiple language versions of a post share the same post ID.
> To prevent overwriting audio, generate a **unique TTS identifier per language**.

= Credits =

**Author**: Moknah.io
**Author URI**: [https://moknah.io/](https://moknah.io/)
**Plugin URI**: [https://moknah.io/](https://moknah.io/)

Made with ❤️ by [Moknah.io](https://moknah.io/)