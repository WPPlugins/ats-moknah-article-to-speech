# ATS Moknah - Article to Speech WordPress Plugin

Convert your WordPress articles into engaging AI-powered speech with text highlighting and advanced listener analytics.

## Description

ATS Moknah (Article to Speech) is a WordPress plugin that transforms your written content into high-quality AI voice narration using the Moknah TTS API. Each post can be converted to speech with synchronized text highlighting, providing enhanced accessibility and a better listening experience for your readers.

With **over 95 different AI voices** supporting **multiple Arabic dialects** and **multiple languages**, you can deliver content that resonates with your diverse audience in their preferred voice and language. Now featuring a robust **Audio Analytics Dashboard**, you can track exactly how your audience is engaging with your generated audio.

---
## Features

- 🎙️ **AI-Powered Text-to-Speech** - Convert articles to natural-sounding speech
- 🌍 **95+ AI Voices** - Choose from a vast library of professional AI voices
- 🗣️ **Multiple Arabic Dialects** - Support for various Arabic regional dialects
- 🌐 **Multi-Language Support** - Generate speech in multiple languages
- 📝 **Text Highlighting** - Synchronized text highlighting follows the audio
- 📊 **Advanced Audio Analytics** - Track impressions, plays, completion rates, and listen times
- 📈 **Exportable Reports** - Generate structured, business-ready CSV reports with date filtering
- ⚙️ **Per-Post Control** - Enable/disable speech generation for individual posts
- 🔐 **Secure API Integration** - Uses the Moknah TTS API for reliable voice generation
- 🎨 **Frontend Display** - Automatically displays an accessible audio player on enabled posts

---
## Requirements

- **WordPress**: 5.8 or higher
- **PHP**: 8.2 or higher
- **Moknah API Key**: Required (see below)

---
## Installation

1. Download the plugin files
2. Upload the `ats-moknah` folder to `/wp-content/plugins/` directory
3. Activate the plugin through the 'Plugins' menu in WordPress
4. Navigate to **Settings → ATS Moknah** to configure

---
## Getting Your API Key

To use ATS Moknah, you need an API key from Moknah.io:

📧 **Email**: sales@moknah.io  
**Subject**: API Key Request for ATS Moknah Plugin

Include your website URL and intended usage in your request.

---
## Configuration

### 1. Enter Your API Key

1. Go to **WordPress Dashboard → Settings → ATS Moknah**
2. Enter your Moknah API key in the provided field
3. Click **Save Changes**

### 2. Configure Plugin Settings

- Choose from **95+ AI voices**
- Configure callback URL for API responses
- Customize frontend display options

---
## Usage

### Enabling Speech for a Post

1. Create or edit a post
2. In the post editor, locate the **ATS Moknah** meta box
3. Check the option to **Enable Speech Generation** for this post
4. Enable **AI Preprocessing** if you want the plugin to clean and optimize the text for better speech quality
5. Select your preferred **voice**
6. Click **Generate Audio** to send the article content to the Moknah TTS API for processing
7. You will be notified once the audio is generated and ready for playback by email if you allow it in settings
> Audio generation may take a few moments depending on article length and API load.

### Tracking Audio Performance (Analytics)

Monitor how readers interact with your audio through the built-in analytics dashboard:
1. Navigate to **ATS Moknah → Analytics** in your WordPress dashboard.
2. **Key Metrics**: Instantly view Total Impressions, Plays, Play Rate, Completion Rate, and Total Listen Time.
3. **Date Filtering**: Filter data by *Today*, *This Week*, *This Month*, or a *Custom Range*.
4. **CSV Export**: Click **Export CSV** to download a structured report compatible with Excel, complete with summary totals and active filters.

### Audio Player

Once generated, an audio player with text highlighting will automatically appear on your post's frontend, allowing visitors to:
- Play/pause the audio narration
- See synchronized text highlighting as the audio plays
- Enjoy an accessible reading experience (fully optimized for screen readers and RTL layouts)

---
## File Structure

```text
ats-moknah/
├── assets/                                 # CSS, JS, fonts, images, bundled vendor assets
│   ├── css/                                # Admin, analytics, and player styling
│   ├── js/                                 # Admin, player, and analytics scripts
│   └── vendor/                             # Bundled third-party libraries (e.g., fontawesome for icons)
├── includes/
│   ├── analytics/                          # Analytics bootstrap, DB, REST, admin UI
│   │   ├── class-ats-moknah-analytics-admin.php
│   │   ├── class-ats-moknah-analytics.php
│   │   ├── class-ats-moknah-analytics-db.php
│   │   └── class-ats-moknah-analytics-rest.php
│   ├── class-ats-moknah-admin.php          # Core Admin interface
│   ├── class-ats-moknah-callback.php       # Callback handler
│   ├── class-ats-moknah-client.php         # API client
│   └── class-ats-moknah-frontend.php       # Frontend display logic
│   └── class-ats-moknah-player-design-admin.php
├── languages/                              # i18n translation files
├── templates/                              # Frontend templates
├── views/                                  # Admin view templates
├── ats-moknah.php                          # Main plugin bootstrap file
├── composer.json                           # Composer configuration
├── composer.lock
├── LICENSE                                 # License file
├── readme.txt                              # WordPress plugin readme
└── README.md                               # Plugin documentation
```

---
## Supporting Multilingual Posts in ATS Moknah

ATS Moknah does **not automatically manage multilingual posts**.  
Language detection and multilingual management are the responsibility of the site and its developers.

> ⚠️ Conflicts only occur if multiple language versions of a post share the same post ID.  
> To prevent overwriting audio, generate a **unique TTS identifier per language**.

---
## Frequently Asked Questions

### How much does the API cost?
Contact sales@moknah.io for pricing information and plans.

### Can I use this on multiple sites?
API key usage terms depend on your agreement with Moknah. Contact sales@moknah.io for multi-site licensing.

### How does the Analytics tracking work?
The plugin tracks player events (impressions, plays, duration listened, and completions) via a rate-limited REST API endpoint protected with a signed tracking token. Events are stored in your WordPress database and aggregated for dashboard reporting.

### Can I customize the audio player design?
Yes, the frontend display can be customized through CSS and WordPress hooks.

### What languages are supported?
ATS Moknah supports **multiple languages** with **over 95 different AI voices**. We offer extensive support for **Arabic dialects** including Gulf, Egyptian, Levantine, Maghrebi, and more. Contact sales@moknah.io for a complete list of available languages, dialects, and voices.

### Can I use different voices for different posts?
Yes! Each post can be configured with its own voice, language, and dialect settings.

### Is there a limit on article length?
Limitations depend on your API plan. Contact Moknah for details.

---
## Support

For technical support, API questions, or feature requests:

- **Email**: sales@moknah.io
- **Website**: https://moknah.io/

---
## License

This plugin is licensed under the GPLv2 or later.

```text
This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 2 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.
```

---
## Credits

**Author**: Moknah.io  
**Author URI**: https://moknah.io/  
**Plugin URI**: https://moknah.io/

---
## Changelog

### Version 1.3.1
- Fixed Car Mode title marquee animation for perfect RTL/LTR support.
- Fixed marquee animation speed calculation based on text length and container size.
- Fixed marquee looping to eliminate visual glitches and jarring jumps on all screen sizes.
- Improved animation performance with adaptive speeds (50px/sec on mobile, 120px/sec on desktop).
- Enhanced marquee duration calculation to ensure seamless infinite loops in both directions.

### Version 1.3.0
- Added Car Mode for optimized listening experience while driving.
- Improved player UI/UX for better accessibility and usability.
- Enhanced frontend and admin player design controls.

### Version 1.2.0
- Added Player Design settings page with live preview and responsive viewport testing.
- Added built-in synced color presets and improved preset management.
- Added site-wide preset publish workflow for frontend player design.
- Hardened API key settings UX (masked value display and safe empty-save behavior).
- Added activation-time PHP version enforcement (requires PHP 8.2+).
- Added concise Privacy & Data Usage documentation for install-time transparency.
- Added explicit third-party geolocation disclosure for `ipapi.co` usage.

### Version 1.1.0
- Added comprehensive Audio Analytics Dashboard.
- Added daily engagement tracking (Impressions, Plays, Completions, Listen Time).
- Added structured Business CSV exports with custom date range filtering.
- Refactored plugin architecture (OOP/PSR-4) for improved performance and WordPress standards compliance.
- Enhanced UX/UI for settings and analytics with full RTL accessibility support.

### Version 1.0.0
- Initial release
- Article to speech conversion
- 95+ AI voices available
- Multiple Arabic dialects support
- Multi-language support
- Text highlighting synchronization
- Per-post generation control
- Admin settings panel
- Frontend audio player integration

---
## Privacy & Data Usage

- The plugin sends post title/content to the Moknah TTS API when you generate audio.
- The plugin stores generated audio metadata and analytics events in your WordPress database.
- Analytics may store anonymized identifiers (for example: salted visitor hash, salted IP hash, masked IP, truncated user-agent) to support deduplication and reporting.
- When country headers are unavailable, the plugin may call `ipapi.co` to resolve a 2-letter country code.
- WordPress provides a fuller site-owner privacy template in **Settings → Privacy → Privacy Policy Guide**; use that guide for your final policy text.

---
**Made with ❤️ by [Moknah.io](https://moknah.io/)**

