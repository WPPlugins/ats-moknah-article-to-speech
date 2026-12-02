<?php
/**
 * ATS Moknah uninstall: runs only when the plugin is deleted from the Plugins page.
 *
 * Nothing is removed unless the site owner turned on Settings → Site setup → Plugin Data
 * ("Delete all data when the plugin is deleted"). By default everything is kept, so
 * reinstalling the plugin picks up where it left off. Deactivating never deletes data.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/** Whether this site asked for its data to be removed. */
function ats_moknah_uninstall_wanted(): bool
{
    return get_option('ats_moknah_delete_data_on_uninstall', '0') === '1';
}

/** Remove one site's ATS Moknah data. */
function ats_moknah_uninstall_site(): void
{
    global $wpdb;

    // Scheduled tasks.
    foreach (['ats_moknah_cleanup_rate_limit', 'ats_moknah_feedback_prune', 'ats_moknah_compute_duration'] as $hook) {
        wp_unschedule_hook($hook);
    }

    // Analytics and listener feedback tables.
    $tables = [
        'ats_moknah_stats', 'ats_moknah_stats_daily', 'ats_moknah_stats_daily_dimensions', 'ats_moknah_stats_events',
        'ats_moknah_stats_unique_visits', 'ats_moknah_stats_listen_heatmap', 'ats_moknah_stats_carmode', 'ats_rate_limit',
        'ats_moknah_feedback', 'ats_moknah_feedback_daily', 'ats_moknah_feedback_site', 'ats_moknah_feedback_posts',
    ];
    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    foreach ($tables as $table) {
        $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($wpdb->prefix . $table) . '`');
    }

    // Article audio, status and language (post meta).
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key = %s",
        $wpdb->esc_like('_ats_moknah_') . '%',
        '_moknah_preprocess_type'
    ));

    // Settings, published design, schema versions and cached data (options and transients).
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('ats_moknah_') . '%',
        $wpdb->esc_like('_transient_ats_moknah_') . '%',
        $wpdb->esc_like('_transient_timeout_ats_moknah_') . '%',
        $wpdb->esc_like('_transient_ats_fb_rl_') . '%',
        $wpdb->esc_like('_transient_timeout_ats_fb_rl_') . '%'
    ));
    // phpcs:enable
}

// Favorite voices are stored per user, and users are shared by all sites of a network:
// they follow the main site's choice (on a single site, that site's choice).
$ats_moknah_remove_users = is_multisite()
    ? (function () {
        switch_to_blog((int)get_main_site_id());
        $wanted = ats_moknah_uninstall_wanted();
        restore_current_blog();
        return $wanted;
    })()
    : ats_moknah_uninstall_wanted();

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $ats_moknah_site) {
        switch_to_blog((int)$ats_moknah_site);
        if (ats_moknah_uninstall_wanted()) {
            ats_moknah_uninstall_site();
        }
        restore_current_blog();
    }
} elseif (ats_moknah_uninstall_wanted()) {
    ats_moknah_uninstall_site();
}

if ($ats_moknah_remove_users) {
    delete_metadata('user', 0, 'ats_moknah_favorite_voices', '', true);
}

wp_cache_flush();
