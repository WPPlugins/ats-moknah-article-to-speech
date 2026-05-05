<?php
/*
Plugin Name: ATS Moknah
Description: Convert WordPress articles to speech using Moknah TTS API.
Version: 1.1
Requires PHP: 8.2
Requires at least: 5.8
Author: Moknah.io
Author URI: https://moknah.io/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: ats-moknah-article-to-speech
Plugin URI: https://github.com/Moknahio/Moknah-ATS
*/

if (!defined('ABSPATH')) exit;

if (version_compare(PHP_VERSION, '8.2', '<')) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p>
            <strong>ATS Moknah</strong> requires PHP 8.2 or higher.
        </p></div>';
    });
    return;
}

define('ATS_MOKNAH_PATH', plugin_dir_path(__FILE__));
define('ATS_MOKNAH_URL', plugin_dir_url(__FILE__));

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




$ats_moknah_autoload = ATS_MOKNAH_PATH . 'vendor/autoload.php';
if (file_exists($ats_moknah_autoload)) {
    require_once $ats_moknah_autoload;
}

require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-client.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-admin.php';
require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-callback.php';

require_once ATS_MOKNAH_PATH . 'includes/class-ats-moknah-frontend.php';
\AtsMoknahFrontend::init();

// Register admin page
\AtsMoknahPlugin\Admin::register();

// Register REST callback
add_action('plugins_loaded', function () {
    \AtsMoknahPlugin\Callback::register();
});
require_once ATS_MOKNAH_PATH . 'includes/analytics/class-ats-moknah-analytics.php';
