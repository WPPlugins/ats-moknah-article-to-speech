<?php
/*
Plugin Name: ATS Moknah – Text to Speech, AI Voice & Audio Player
Description: Turn posts into natural AI voice audio. Text to speech in Arabic, English and more, with an audio player, word highlighting and listener analytics.
Version: 1.5.0
Requires PHP: 8.2
Requires at least: 5.8
Author: Moknah.io
Author URI: https://moknah.io/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: ats-moknah-article-to-speech
Domain Path: /languages
Plugin URI: https://github.com/Moknahio/Moknah-ATS
*/

if (!defined('ABSPATH')) exit;

register_activation_hook(__FILE__, function () {
    if (version_compare(PHP_VERSION, '8.2', '<')) {
        if (!function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            'ATS Moknah requires PHP 8.2 or higher. Please upgrade PHP and try again.',
            'Plugin Activation Blocked',
            ['back_link' => true]
        );
    }
});

define('ATS_MOKNAH_PATH', plugin_dir_path(__FILE__));
define('ATS_MOKNAH_URL', plugin_dir_url(__FILE__));
define('ATS_MOKNAH_VERSION', '1.5.0');

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {

    $settings_link = '<a href="' . admin_url('admin.php?page=ats-moknah-article-to-speech') . '">Settings</a>';

    array_unshift($links, $settings_link);

    return $links;
});

add_action('plugins_loaded', function () {
    load_plugin_textdomain(
        'ats-moknah-article-to-speech',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages'
    );
});

// A WordPress.org language pack (wp-content/languages/plugins) is used instead of the
// translations shipped in /languages. Packs follow the released version, so strings added
// since then would show in English: load the shipped file too, behind the pack, to fill them.
add_action('load_textdomain', function ($domain, $mofile) {
    static $loading = false;
    if ($loading || $domain !== 'ats-moknah-article-to-speech' || !is_string($mofile)) {
        return;
    }
    $own_dir = wp_normalize_path(ATS_MOKNAH_PATH . 'languages/');
    if (strpos(wp_normalize_path($mofile), $own_dir) === 0) {
        return;
    }
    $shipped = $own_dir . basename($mofile);
    if (!is_readable($shipped)) {
        return;
    }
    $loading = true;
    load_textdomain($domain, $shipped);
    $loading = false;
}, 10, 2);

// Register privacy policy guidance shown in Settings -> Privacy.
add_action('admin_init', function () {
    if (!function_exists('wp_add_privacy_policy_content')) {
        return;
    }

    $content = '<p>' . esc_html__('ATS Moknah sends post content to the Moknah TTS API to generate audio files.', 'ats-moknah-article-to-speech') . '</p>'
        . '<p>' . esc_html__('The analytics module stores playback events and aggregated totals in your WordPress database.', 'ats-moknah-article-to-speech') . '</p>'
        . '<p>' . esc_html__('For abuse prevention and deduplication, ATS Moknah stores a salted visitor hash, a salted IP hash, an anonymized IP value, and a truncated user-agent string. An anonymous first-party cookie (ats_vid) may be set for visitor deduplication.', 'ats-moknah-article-to-speech') . '</p>'
        . '<p>' . esc_html__('Analytics data retention is controlled by your site policy; a common retention window is 30 to 90 days for raw event data.', 'ats-moknah-article-to-speech') . '</p>'
        . '<p>' . esc_html__('When GeoIP headers are unavailable, ATS Moknah may send the visitor IP to ipapi.co (third-party geolocation service) to resolve a 2-letter country code and cache it locally.', 'ats-moknah-article-to-speech') . '</p>'
        . '<p>' . esc_html__('If an administrator chooses to send feedback from the plugin, the message, star rating, site URL, plugin/WordPress/PHP versions and (only if allowed) the administrator\'s email are emailed to Moknah.', 'ats-moknah-article-to-speech') . '</p>'
        . '<p>' . esc_html__('If listener feedback is enabled, visitors can rate the audio in the player. Their vote, chosen reasons, optional comment, the voice and device type are stored in this site\'s database with a salted visitor hash (no IP address). Nothing is sent to Moknah.', 'ats-moknah-article-to-speech') . '</p>';

    wp_add_privacy_policy_content(
        __('ATS Moknah', 'ats-moknah-article-to-speech'),
        wp_kses_post($content)
    );
});




$ats_moknah_autoload = ATS_MOKNAH_PATH . 'vendor/autoload.php';
if (file_exists($ats_moknah_autoload)) {
    require_once $ats_moknah_autoload;
}

require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-languages.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-errors.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-duration.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-client.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-admin.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-player-design-admin.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-callback.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-notices.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-rating.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-feedback.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-cache.php';

require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-frontend.php';
\AtsMoknahFrontend::init();
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-listen.php';
\AtsMoknahPlugin\Listen::register();

// Register admin page
\AtsMoknahPlugin\Admin::register();
\AtsMoknahPlugin\PlayerDesignAdmin::register();
\AtsMoknahPlugin\Notices::register();
\AtsMoknahPlugin\Rating::register();
\AtsMoknahPlugin\Feedback::register();
\AtsMoknahPlugin\Cache::register();
\AtsMoknahPlugin\Duration::register();
register_deactivation_hook(__FILE__, ['\\AtsMoknahPlugin\\Feedback', 'deactivate']);

// Register REST callback
add_action('plugins_loaded', function () {
    \AtsMoknahPlugin\Callback::register();
});
require_once ATS_MOKNAH_PATH . 'includes/analytics/class-ats-moknah-analytics.php';
