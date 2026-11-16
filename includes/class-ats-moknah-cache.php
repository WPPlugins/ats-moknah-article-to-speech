<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Save and clear cache" for the Settings page.
 *
 * After settings are saved, cached pages still show the old player until the page cache is cleared.
 * The Settings page asks whether to clear it; this class detects the caching plugins / hosts in use,
 * clears them, and shows what was cleared.
 */
class Cache
{
    public const FIELD = 'ats_moknah_flush_cache';
    private const PENDING = 'ats_moknah_flush_pending_';
    private const RESULT = 'ats_moknah_flush_result_';
    private const SETTINGS_PAGE = 'ats-moknah-article-to-speech';

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'onAdminInit']);
        add_action('admin_notices', [self::class, 'notice']);
    }

    /**
     * Known page caches: label, "is it active?" check, and how to clear everything.
     * @return array<string, array{0:string,1:callable,2:callable}>
     */
    private static function providers(): array
    {
        return [
            'wp_rocket' => ['WP Rocket', static fn() => function_exists('rocket_clean_domain'), static function () { rocket_clean_domain(); }],
            'litespeed' => ['LiteSpeed Cache', static fn() => defined('LSCWP_V') || class_exists('\LiteSpeed\Purge'), static function () { do_action('litespeed_purge_all'); }],
            'w3tc' => ['W3 Total Cache', static fn() => function_exists('w3tc_flush_all'), static function () { w3tc_flush_all(); }],
            'wp_super_cache' => ['WP Super Cache', static fn() => function_exists('wp_cache_clear_cache'), static function () { wp_cache_clear_cache(); }],
            'wp_fastest_cache' => ['WP Fastest Cache', static fn() => function_exists('wpfc_clear_all_cache'), static function () { wpfc_clear_all_cache(true); }],
            'sg_optimizer' => ['SiteGround Optimizer', static fn() => function_exists('sg_cachepress_purge_cache'), static function () { sg_cachepress_purge_cache(); }],
            'hummingbird' => ['Hummingbird', static fn() => defined('WPHB_VERSION'), static function () { do_action('wphb_clear_page_cache'); }],
            'breeze' => ['Breeze', static fn() => defined('BREEZE_VERSION'), static function () { do_action('breeze_clear_all_cache'); }],
            'cache_enabler' => ['Cache Enabler', static fn() => class_exists('Cache_Enabler') && method_exists('Cache_Enabler', 'clear_complete_cache'), static function () { \Cache_Enabler::clear_complete_cache(); }],
            'comet_cache' => ['Comet Cache', static fn() => class_exists('comet_cache') && method_exists('comet_cache', 'clear'), static function () { \comet_cache::clear(); }],
            'autoptimize' => ['Autoptimize', static fn() => class_exists('autoptimizeCache') && method_exists('autoptimizeCache', 'clearall'), static function () { \autoptimizeCache::clearall(); }],
            'nginx_helper' => ['Nginx Helper', static fn() => defined('NGINX_HELPER_BASEPATH') || class_exists('Nginx_Helper'), static function () { do_action('rt_nginx_helper_purge_all'); }],
            'wp_engine' => ['WP Engine', static fn() => class_exists('WpeCommon'), static function () {
                if (method_exists('WpeCommon', 'purge_memcached')) \WpeCommon::purge_memcached();
                if (method_exists('WpeCommon', 'purge_varnish_cache')) \WpeCommon::purge_varnish_cache();
            }],
            'kinsta' => ['Kinsta', static fn() => isset($GLOBALS['kinsta_cache']->kinsta_cache_purge) && method_exists($GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_complete_caches'), static function () {
                $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_caches();
            }],
        ];
    }

    /** Names of the caching plugins / hosts found on this site. */
    public static function detected(): array
    {
        $names = [];
        foreach (self::providers() as $p) {
            try {
                if (($p[1])()) $names[] = $p[0];
            } catch (\Throwable $e) {
                continue;
            }
        }
        return $names;
    }

    /** Clear every detected cache plus the WordPress object cache. Returns what was cleared. */
    public static function flushAll(): array
    {
        $cleared = [];
        foreach (self::providers() as $p) {
            try {
                if (!($p[1])()) continue;
                ($p[2])();
                $cleared[] = $p[0];
            } catch (\Throwable $e) {
                continue; // one failing cache plugin must not stop the others
            }
        }
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
            $cleared[] = __('WordPress object cache', 'ats-moknah-article-to-speech');
        }
        /** Hosts or custom setups can hook in here to clear their own cache. */
        do_action('ats_moknah_flush_cache');
        return $cleared;
    }

    public static function onAdminInit(): void
    {
        if (!current_user_can('manage_options')) return;
        $user = get_current_user_id();

        // 1) The settings form was submitted: remember the choice for after the save.
        if (isset($_POST['option_page']) && $_POST['option_page'] === 'ats_moknah_settings') { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            check_admin_referer('ats_moknah_settings-options');
            $flush = isset($_POST[self::FIELD]) && sanitize_key(wp_unslash($_POST[self::FIELD])) === '1';
            set_transient(self::PENDING . $user, $flush ? 'flush' : 'save', 5 * MINUTE_IN_SECONDS);
            return;
        }

        // 2) Back on the Settings page after saving (settings are already stored): clear the cache if asked.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $pending = $page === self::SETTINGS_PAGE ? get_transient(self::PENDING . $user) : false;
        if ($pending) {
            delete_transient(self::PENDING . $user);
            set_transient(self::RESULT . $user, $pending === 'flush' ? self::flushAll() : 'saved', MINUTE_IN_SECONDS);
        }
    }

    public static function notice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page !== self::SETTINGS_PAGE) return;
        $user = get_current_user_id();
        $result = get_transient(self::RESULT . $user);
        if ($result === false) return;
        delete_transient(self::RESULT . $user);
        ?>
        <div class="notice notice-success is-dismissible"><p>
            <?php
            if (is_array($result)) {
                /* translators: %s: list of caches, e.g. "WP Rocket, WordPress object cache" */
                printf(esc_html__('Settings saved and the cache was cleared: %s.', 'ats-moknah-article-to-speech'), esc_html(implode(', ', $result)));
            } else {
                esc_html_e('Settings saved successfully.', 'ats-moknah-article-to-speech');
            }
            ?>
        </p></div>
        <?php
    }

    /** The choice dialog shown when "Save Settings" is pressed. */
    public static function renderSaveDialog(): void
    {
        $detected = self::detected();
        ?>
        <input type="hidden" name="<?php echo esc_attr(self::FIELD); ?>" id="ats-flush-cache-field" value="0">
        <div class="ats-flush-modal" id="ats-flush-modal" hidden>
            <div class="ats-flush-modal__backdrop" data-ats-flush="cancel"></div>
            <div class="ats-flush-modal__box" role="dialog" aria-modal="true" aria-labelledby="ats-flush-title">
                <h2 id="ats-flush-title"><?php esc_html_e('Save settings', 'ats-moknah-article-to-speech'); ?></h2>
                <p><?php esc_html_e('Clear the site cache too, so visitors see the changes right away?', 'ats-moknah-article-to-speech'); ?></p>
                <p class="ats-flush-modal__detected">
                    <?php
                    if ($detected) {
                        /* translators: %s: list of caching plugins */
                        printf(esc_html__('Detected: %s', 'ats-moknah-article-to-speech'), '<strong>' . esc_html(implode(', ', $detected)) . '</strong>');
                    } else {
                        esc_html_e('No caching plugin detected. The WordPress object cache will be cleared.', 'ats-moknah-article-to-speech');
                    }
                    ?>
                </p>
                <div class="ats-flush-modal__actions">
                    <button type="button" class="button button-primary" data-ats-flush="1"><?php esc_html_e('Save and clear cache', 'ats-moknah-article-to-speech'); ?></button>
                    <button type="button" class="button" data-ats-flush="0"><?php esc_html_e('Save only', 'ats-moknah-article-to-speech'); ?></button>
                    <button type="button" class="button-link" data-ats-flush="cancel"><?php esc_html_e('Cancel', 'ats-moknah-article-to-speech'); ?></button>
                </div>
            </div>
        </div>
        <style>
            .ats-flush-modal { position: fixed; inset: 0; z-index: 100000; display: flex; align-items: center; justify-content: center; }
            .ats-flush-modal[hidden] { display: none; }
            .ats-flush-modal__backdrop { position: absolute; inset: 0; background: rgba(0, 0, 0, .45); }
            .ats-flush-modal__box { position: relative; background: #fff; border-radius: 12px; padding: 22px 24px; width: min(440px, calc(100vw - 32px)); box-shadow: 0 20px 50px rgba(0, 0, 0, .25); }
            .ats-flush-modal__box h2 { margin: 0 0 8px; font-size: 18px; }
            .ats-flush-modal__box p { margin: 0 0 10px; color: #3c434a; }
            .ats-flush-modal__detected { font-size: 12.5px; color: #646970 !important; }
            .ats-flush-modal__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 16px; }
            .ats-flush-modal__actions .button-link { margin-inline-start: auto; }
        </style>
        <script>
            (function () {
                var modal = document.getElementById('ats-flush-modal');
                var field = document.getElementById('ats-flush-cache-field');
                var form = field && field.form;
                if (!modal || !form) return;
                var confirmed = false;
                var lastFocus = null;
                function close() { modal.hidden = true; if (lastFocus) lastFocus.focus(); }
                form.addEventListener('submit', function (e) {
                    if (confirmed) return;
                    e.preventDefault();
                    lastFocus = document.activeElement;
                    modal.hidden = false;
                    modal.querySelector('[data-ats-flush="1"]').focus();
                });
                modal.addEventListener('click', function (e) {
                    var btn = e.target.closest('[data-ats-flush]');
                    if (!btn) return;
                    var choice = btn.getAttribute('data-ats-flush');
                    if (choice === 'cancel') { close(); return; }
                    field.value = choice;
                    confirmed = true;
                    btn.disabled = true;
                    // keep the "submit" button name/value that options.php expects
                    if (form.requestSubmit) form.requestSubmit(form.querySelector('[type="submit"][name="submit"]') || undefined);
                    else form.submit();
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && !modal.hidden) close();
                });
            })();
        </script>
        <?php
    }
}
