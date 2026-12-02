<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * Admin notices shown on ATS Moknah screens only:
 *  - Star rating card (see Rating), due after 5 generated audios or 14 days
 *  - "New version available" (uses WordPress' own update data, no extra requests)
 *  - "What's new" once after an update
 * Plus "Rate" / "Get API key" links on the Plugins screen.
 */
class Notices
{
    public const REVIEW_URL = 'https://wordpress.org/support/plugin/ats-moknah-article-to-speech/reviews/#new-post';
    public const REGISTER_URL = 'https://moknah.io/app/acc/register/';
    public const COMPANY_REQUEST_URL = 'https://moknah.io/en/app/acc/my-company/request/';
    public const CHANGELOG_URL = 'https://wordpress.org/plugins/ats-moknah-article-to-speech/#developers';

    private const OPT_INSTALLED = 'ats_moknah_installed_at';
    private const OPT_LAST_VERSION = 'ats_moknah_last_version';
    private const OPT_WHATS_NEW = 'ats_moknah_whats_new_seen';
    private const REVIEW_MIN_AUDIOS = 5;
    private const REVIEW_MIN_DAYS = 14;

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'trackVersion']);
        add_action('admin_notices', [self::class, 'render']);
        add_action('wp_ajax_atsmoknah_dismiss_notice', [self::class, 'ajaxDismiss']);
        add_filter('plugin_row_meta', [self::class, 'pluginRowMeta'], 10, 2);
    }

    public static function pluginFile(): string
    {
        return plugin_basename(ATS_MOKNAH_PATH . 'ats-moknah.php');
    }

    /** Remember install date and detect upgrades for the "What's new" notice. */
    public static function trackVersion(): void
    {
        if (!get_option(self::OPT_INSTALLED)) {
            update_option(self::OPT_INSTALLED, time(), false);
        }
        $last = (string)get_option(self::OPT_LAST_VERSION, '');
        if ($last !== ATS_MOKNAH_VERSION) {
            if ($last !== '') {
                // Upgraded from an older version: show "What's new" once.
                delete_option(self::OPT_WHATS_NEW);
            } else {
                // Fresh install (or first version with tracking): nothing to announce.
                update_option(self::OPT_WHATS_NEW, ATS_MOKNAH_VERSION, false);
            }
            update_option(self::OPT_LAST_VERSION, ATS_MOKNAH_VERSION, false);
        }
    }

    private static function isPluginScreen(): bool
    {
        if (!function_exists('get_current_screen')) return false;
        $screen = get_current_screen();
        if (!$screen) return false;
        return strpos((string)$screen->id, 'ats-moknah') !== false;
    }

    public static function render(): void
    {
        if (!self::isPluginScreen() || !current_user_can('manage_options')) return;

        $printed = false;
        $printed = self::renderUpdate() || $printed;
        $printed = self::renderWhatsNew() || $printed;
        if (!$printed && Rating::shouldShowBanner(self::reviewDue())) {
            Rating::renderCard('banner');
        }
        if ($printed) {
            self::printAssets();
        }
    }

    // ---------------------------------------------------------------- Update

    private static function renderUpdate(): bool
    {
        if (!current_user_can('update_plugins')) return false;
        $updates = get_site_transient('update_plugins');
        $file = self::pluginFile();
        if (!is_object($updates) || empty($updates->response[$file]->new_version)) return false;

        $new = (string)$updates->response[$file]->new_version;
        if (version_compare($new, ATS_MOKNAH_VERSION, '<=')) return false;

        $auto = function_exists('wp_is_auto_update_enabled_for_type')
            && wp_is_auto_update_enabled_for_type('plugin')
            && in_array($file, (array)get_site_option('auto_update_plugins', []), true);

        $update_url = wp_nonce_url(
            self_admin_url('update.php?action=upgrade-plugin&plugin=' . rawurlencode($file)),
            'upgrade-plugin_' . $file
        );
        $details_url = self_admin_url('plugin-install.php?tab=plugin-information&plugin=ats-moknah-article-to-speech&section=changelog&TB_iframe=true&width=772&height=600');
        ?>
        <div class="notice ats-notice ats-notice--update">
            <span class="ats-notice__icon dashicons dashicons-update" aria-hidden="true"></span>
            <div class="ats-notice__body">
                <strong>
                    <?php
                    /* translators: %s: new version number */
                    printf(esc_html__('ATS Moknah %s is available', 'ats-moknah-article-to-speech'), esc_html($new));
                    ?>
                </strong>
                <span>
                    <?php
                    if ($auto) {
                        esc_html_e('Auto-updates are on — it will update automatically soon.', 'ats-moknah-article-to-speech');
                    } else {
                        /* translators: %s: installed version number */
                        printf(esc_html__('You are using version %s. Update to get the latest features and fixes.', 'ats-moknah-article-to-speech'), esc_html(ATS_MOKNAH_VERSION));
                    }
                    ?>
                </span>
            </div>
            <div class="ats-notice__actions">
                <?php if (!$auto): ?>
                    <a class="button button-primary" href="<?php echo esc_url($update_url); ?>"><?php esc_html_e('Update now', 'ats-moknah-article-to-speech'); ?></a>
                <?php endif; ?>
                <a class="button thickbox open-plugin-details-modal" href="<?php echo esc_url($details_url); ?>"><?php esc_html_e("What's new", 'ats-moknah-article-to-speech'); ?></a>
            </div>
        </div>
        <?php
        add_thickbox();
        return true;
    }

    // ------------------------------------------------------------ What's new

    /**
     * Highlights per version, shown for the running version. Keep short: 3–5 items.
     * Written ahead of a release so they are ready when the version number changes.
     */
    private static function highlights(): array
    {
        $notes = [
            '1.5.0' => [
                __('Listen from article lists: a “Listen” button next to each article on your home page and archives plays it in a small bar at the bottom, without opening the article.', 'ats-moknah-article-to-speech'),
                __('Continue listening: readers pick up where they stopped, even after a refresh or on another page of your site.', 'ats-moknah-article-to-speech'),
                __('Suggested listening: returning visitors see a small popup with today’s most listened article, or the article you pick for the day.', 'ats-moknah-article-to-speech'),
                __('A redesigned admin: a searchable voice picker with favorites, an easier language picker, and new Settings, ATS Options, Player Design, Analytics and Listener Feedback screens.', 'ats-moknah-article-to-speech'),
                __('Each new listening feature can be turned off under Settings → Listening Features.', 'ats-moknah-article-to-speech'),
            ],
            '1.4.4' => self::highlights144(),
        ];
        return $notes[ATS_MOKNAH_VERSION] ?? [];
    }

    private static function highlights144(): array
    {
        return [
            __('Custom CSS from Player Design now reaches the player on your site, and the word highlighter has a security fix.', 'ats-moknah-article-to-speech'),
            __('Readers see how long the audio is before pressing play, also on iPhone.', 'ats-moknah-article-to-speech'),
            __('A loading spinner shows until the sound starts, with a one-tap retry if the audio cannot load.', 'ats-moknah-article-to-speech'),
            __('Bigger play button on phones, and the floating button of a pinned player now says “Listen” with the audio length.', 'ats-moknah-article-to-speech'),
            __('Analytics: Car Mode Uses now follows the selected date range.', 'ats-moknah-article-to-speech'),
            __('New texts appear translated even when WordPress uses a language pack for your language.', 'ats-moknah-article-to-speech'),
        ];
    }

    private static function renderWhatsNew(): bool
    {
        if (get_option(self::OPT_WHATS_NEW) === ATS_MOKNAH_VERSION) return false;
        // A version without written highlights (e.g. a small fix release) shows no box.
        if (!self::highlights()) return false;
        ?>
        <div class="notice ats-notice ats-notice--new" data-ats-notice="whats_new">
            <span class="ats-notice__icon dashicons dashicons-megaphone" aria-hidden="true"></span>
            <div class="ats-notice__body">
                <strong>
                    <?php
                    /* translators: %s: version number */
                    printf(esc_html__("What's new in ATS Moknah %s", 'ats-moknah-article-to-speech'), esc_html(ATS_MOKNAH_VERSION));
                    ?>
                </strong>
                <ul class="ats-notice__list">
                    <?php foreach (self::highlights() as $item): ?>
                        <li><?php echo esc_html($item); ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="<?php echo esc_url(self::CHANGELOG_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('Full changelog', 'ats-moknah-article-to-speech'); ?> <?php echo is_rtl() ? '&larr;' : '&rarr;'; ?></a>
            </div>
            <div class="ats-notice__actions">
                <button type="button" class="button" data-ats-dismiss="whats_new"><?php esc_html_e('Got it', 'ats-moknah-article-to-speech'); ?></button>
            </div>
        </div>
        <?php
        return true;
    }

    // ---------------------------------------------------------------- Review

    private static function generatedAudioCount(): int
    {
        $cached = get_transient('ats_moknah_audio_count');
        if ($cached !== false) return (int)$cached;

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $count = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
            '_ats_moknah_audio_url'
        ));
        set_transient('ats_moknah_audio_count', $count, 12 * HOUR_IN_SECONDS);
        return $count;
    }

    /** Rating card becomes due after 5 generated audios or 14 days, whichever comes first. */
    private static function reviewDue(): bool
    {
        $installed = (int)get_option(self::OPT_INSTALLED, time());
        $old_enough = (time() - $installed) >= self::REVIEW_MIN_DAYS * DAY_IN_SECONDS;
        return $old_enough || self::generatedAudioCount() >= self::REVIEW_MIN_AUDIOS;
    }

    public static function ajaxDismiss(): void
    {
        check_ajax_referer('atsmoknah_dismiss_notice', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error([], 403);
        }
        $what = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : '';
        switch ($what) {
            case 'whats_new':
                update_option(self::OPT_WHATS_NEW, ATS_MOKNAH_VERSION, false);
                break;
            default:
                wp_send_json_error([], 400);
        }
        wp_send_json_success();
    }

    // ------------------------------------------------------------ Plugins row

    public static function pluginRowMeta(array $links, string $file): array
    {
        if ($file !== self::pluginFile()) return $links;
        $links[] = '<a href="' . esc_url(self::REGISTER_URL) . '" target="_blank" rel="noopener">' . esc_html__('Get API key', 'ats-moknah-article-to-speech') . '</a>';
        $links[] = '<a href="' . esc_url(Rating::shareUrl()) . '" target="_blank" rel="noopener" aria-label="' . esc_attr__('Rate ATS Moknah on WordPress.org', 'ats-moknah-article-to-speech') . '">' . esc_html__('Rate', 'ats-moknah-article-to-speech') . ' <span style="color:#ffb900;letter-spacing:1px">★★★★★</span></a>';
        return $links;
    }

    /** The domain-email warning + links, reused on the settings page and in the post editor box. */
    public static function apiKeyHelpHtml(bool $compact = false): string
    {
        $warning = esc_html__('Register with an email on your website\'s domain (e.g. you@yourcompany.com for yourcompany.com). Company access can only be requested when the email domain matches the website.', 'ats-moknah-article-to-speech');
        $html = '<div class="ats-key-help' . ($compact ? ' ats-key-help--compact' : '') . '">';
        $html .= '<p class="ats-key-help__warn"><span class="dashicons dashicons-warning" aria-hidden="true"></span><span><strong>' . esc_html__('Important:', 'ats-moknah-article-to-speech') . '</strong> ' . $warning . '</span></p>';
        if (!$compact) {
            $html .= '<ol class="ats-key-help__steps">'
                . '<li><a href="' . esc_url(self::REGISTER_URL) . '" target="_blank" rel="noopener">' . esc_html__('Create a Moknah account', 'ats-moknah-article-to-speech') . '</a></li>'
                . '<li><a href="' . esc_url(self::COMPANY_REQUEST_URL) . '" target="_blank" rel="noopener">' . esc_html__('Request company access', 'ats-moknah-article-to-speech') . '</a></li>'
                . '<li>' . esc_html__('After approval, copy your API key from your Moknah account and paste it here.', 'ats-moknah-article-to-speech') . '</li>'
                . '</ol>';
        } else {
            $html .= '<p class="ats-key-help__links"><a href="' . esc_url(self::REGISTER_URL) . '" target="_blank" rel="noopener">' . esc_html__('Get an API key', 'ats-moknah-article-to-speech') . ' &rarr;</a></p>';
        }
        $html .= '</div>';
        return $html;
    }

    public static function apiKeyHelpCss(): string
    {
        return '.ats-key-help{margin-top:10px;max-width:560px}'
            . '.ats-key-help__warn{display:flex;gap:6px;align-items:flex-start;margin:0;padding:8px 10px;border-inline-start:3px solid #dba617;border-radius:4px;background:#fcf9e8;font-size:12px;line-height:1.5;color:#3c434a}'
            . '.ats-key-help__warn .dashicons{color:#b26200;flex-shrink:0;width:18px;height:18px;font-size:18px}'
            . '.ats-key-help__steps{margin:8px 0 0 18px;font-size:12px;line-height:1.7}'
            . '.ats-key-help__links{margin:6px 0 0;font-size:12px;font-weight:600}'
            . '.ats-key-help--compact .ats-key-help__warn{font-size:11.5px}';
    }

    // ---------------------------------------------------------------- Assets

    private static function printAssets(): void
    {
        $nonce = wp_create_nonce('atsmoknah_dismiss_notice');
        ?>
        <style>
            .ats-notice{display:flex;align-items:center;gap:14px;padding:12px 14px;border-inline-start-width:4px}
            .ats-notice--update{border-inline-start-color:#2271b1}
            .ats-notice--new{border-inline-start-color:#7c3aed;align-items:flex-start}
            .ats-notice--review{border-inline-start-color:#ffb900}
            .ats-notice__icon{flex-shrink:0;width:28px;height:28px;font-size:28px;color:#2271b1}
            .ats-notice--new .ats-notice__icon{color:#7c3aed}
            .ats-notice__stars{flex-shrink:0;color:#ffb900;font-size:18px;letter-spacing:2px}
            .ats-notice__body{flex:1;display:flex;flex-direction:column;gap:2px;min-width:0}
            .ats-notice__body strong{font-size:14px}
            .ats-notice__list{margin:6px 0;margin-inline-start:18px;list-style:disc}
            .ats-notice__list li{margin:2px 0}
            .ats-notice__actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
            @media (max-width:782px){.ats-notice{flex-wrap:wrap}.ats-notice__actions{width:100%}}
        </style>
        <script>
            (function () {
                document.addEventListener('click', function (e) {
                    var el = e.target.closest('[data-ats-dismiss]');
                    if (!el) return;
                    var box = el.closest('.ats-notice');
                    var body = new URLSearchParams({action: 'atsmoknah_dismiss_notice', nonce: <?php echo wp_json_encode($nonce); ?>, notice: el.getAttribute('data-ats-dismiss')});
                    fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {method: 'POST', credentials: 'same-origin', body: body});
                    if (box) box.style.display = 'none';
                    if (el.tagName !== 'A') e.preventDefault();
                });
            })();
        </script>
        <?php
    }
}
