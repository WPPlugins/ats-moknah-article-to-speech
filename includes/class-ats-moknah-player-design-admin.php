<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

class PlayerDesignAdmin
{
    private const PREVIEW_TEST_AUDIO_URL = 'https://api-storage.moknah.io/testing/120/85fa0c66-6b09-4498-ac9d-6c79834c4d12.mp3';
    private const PREVIEW_TEST_SRT_URL = 'https://api-storage.moknah.io/testing/120/1e2336f0-c8bc-4304-a716-0f9b408f8b40.srt';
    private const PLAYER_MESSAGE_STRING_KEY = 'ats_player_audio_message';

    private static function registerPlayerMessageString(string $message): void
    {
        if (function_exists('pll_register_string')) {
            pll_register_string(self::PLAYER_MESSAGE_STRING_KEY, $message, 'ATS Moknah');
        }

        do_action('wpml_register_single_string', 'ATS Moknah', self::PLAYER_MESSAGE_STRING_KEY, $message);
    }

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('wp_ajax_atsmoknah_publish_player_preset', [self::class, 'ajaxPublishPlayerPreset']);
        add_action('template_redirect', [self::class, 'renderThemePreviewFrame']);
    }

    public static function registerMenu(): void
    {
        add_submenu_page(
            'ats-moknah-article-to-speech',
            __('Player Design', 'ats-moknah-article-to-speech'),
            __('Player Design', 'ats-moknah-article-to-speech'),
            'manage_options',
            'ats-moknah-player-design',
            [self::class, 'renderPlayerPreviewPage']
        );
    }

    public static function renderPlayerPreviewPage(): void
    {
        Admin::renderPlayerPreviewPageLegacy();
    }

    private static function sanitizePlayerPresetPayload($preset): array
    {
        if (!is_array($preset)) {
            return [];
        }

        $hex = static function ($value, $fallback) {
            $color = sanitize_hex_color((string)$value);
            return $color ?: $fallback;
        };

        $legacy_bg_image = esc_url_raw((string)($preset['bgImageUrl'] ?? ''));
        $bg_image_use_same = (($preset['bgImageUseSame'] ?? '1') === '0') ? '0' : '1';
        $bg_image_dark = esc_url_raw((string)($preset['bgImageDarkUrl'] ?? $legacy_bg_image));
        $bg_image_light = esc_url_raw((string)($preset['bgImageLightUrl'] ?? ($bg_image_use_same === '1' ? $bg_image_dark : $legacy_bg_image)));
        $bg_image_min_width = max(0, min(2000, intval($preset['bgImageMinWidth'] ?? 712)));
        $floating_stop_location = (string)($preset['floatingStopLocation'] ?? 'bottom-left');
        if (!in_array($floating_stop_location, ['bottom-left', 'bottom-right', 'top-left', 'top-right'], true)) {
            $floating_stop_location = 'bottom-left';
        }
        $default_pin_raw = (string)($preset['defaultPin'] ?? 'unpinned');
        $default_speed_raw = (string)($preset['defaultSpeed'] ?? '1');
        $car_mode_columns_desktop_raw = (string)($preset['carModeColumnsDesktop'] ?? '2');
        $car_mode_columns_mobile_raw = (string)($preset['carModeColumnsMobile'] ?? '1');
        $car_mode_columns_desktop = in_array($car_mode_columns_desktop_raw, ['1', '2'], true) ? $car_mode_columns_desktop_raw : '2';
        $car_mode_columns_mobile = in_array($car_mode_columns_mobile_raw, ['1', '2'], true) ? $car_mode_columns_mobile_raw : '1';
        $car_mode_button_radius = max(0, min(48, intval($preset['carModeButtonRadius'] ?? 16)));
        $car_mode_button_min_height = max(44, min(240, intval($preset['carModeButtonMinHeight'] ?? 90)));
        $car_mode_main_button_min_height = max(84, min(320, intval($preset['carModeMainButtonMinHeight'] ?? 180)));

        return [
            'message' => sanitize_text_field((string)($preset['message'] ?? 'Listen to the article')),
            'darkBg' => $hex($preset['darkBg'] ?? '', '#000000'),
            'darkAccent' => $hex($preset['darkAccent'] ?? '', '#ea8606'),
            'darkText' => $hex($preset['darkText'] ?? '', '#ffffff'),
            'lightBg' => $hex($preset['lightBg'] ?? '', '#ffffff'),
            'lightAccent' => $hex($preset['lightAccent'] ?? '', '#ea8606'),
            'lightText' => $hex($preset['lightText'] ?? '', '#000000'),
            'defaultPin' => in_array($default_pin_raw, ['pinned', 'unpinned'], true) ? $default_pin_raw : 'unpinned',
            'defaultFollow' => (($preset['defaultFollow'] ?? '1') === '0') ? '0' : '1',
            'defaultTheme' => (($preset['defaultTheme'] ?? 'dark') === 'light') ? 'light' : 'dark',
            'defaultSpeed' => in_array($default_speed_raw, ['0.5', '0.75', '1', '1.25', '1.5', '1.75', '2'], true) ? $default_speed_raw : '1',
            'showPin' => (($preset['showPin'] ?? '1') === '0') ? '0' : '1',
            'showFollow' => (($preset['showFollow'] ?? '1') === '0') ? '0' : '1',
            'showTheme' => (($preset['showTheme'] ?? '1') === '0') ? '0' : '1',
            'showSpeed' => (($preset['showSpeed'] ?? '1') === '0') ? '0' : '1',
            'showFloatingStop' => (($preset['showFloatingStop'] ?? '1') === '0') ? '0' : '1',
            'floatingStopLocation' => $floating_stop_location,
            'visualizerEnabled' => (($preset['visualizerEnabled'] ?? '1') === '0') ? '0' : '1',
            'bgImageEnabled' => (($preset['bgImageEnabled'] ?? '0') === '1') ? '1' : '0',
            'bgImageUseSame' => $bg_image_use_same,
            'bgImageDarkUrl' => $bg_image_dark,
            'bgImageLightUrl' => $bg_image_light,
            'bgImageMinWidth' => (string)$bg_image_min_width,
            'bgImageUrl' => $bg_image_dark,
            'iconPlay' => sanitize_text_field((string)($preset['iconPlay'] ?? 'fas fa-play')),
            'iconPause' => sanitize_text_field((string)($preset['iconPause'] ?? 'fas fa-pause')),
            'iconVolume' => sanitize_text_field((string)($preset['iconVolume'] ?? 'fas fa-volume-up')),
            'iconPin' => sanitize_text_field((string)($preset['iconPin'] ?? 'fas fa-thumbtack')),
            'iconFollow' => sanitize_text_field((string)($preset['iconFollow'] ?? 'fas fa-highlighter')),
            'iconTheme' => sanitize_text_field((string)($preset['iconTheme'] ?? 'fas fa-moon')),
            'showCarModeToggle' => (($preset['showCarModeToggle'] ?? '1') === '0') ? '0' : '1',
            'carModeAutoFullscreen' => (($preset['carModeAutoFullscreen'] ?? '1') === '0') ? '0' : '1',
            'carModeAutoplayDefault' => (($preset['carModeAutoplayDefault'] ?? '0') === '1') ? '1' : '0',
            'carModeRememberAutoplay' => (($preset['carModeRememberAutoplay'] ?? '1') === '0') ? '0' : '1',
            'carModeExitOnEscape' => (($preset['carModeExitOnEscape'] ?? '1') === '0') ? '0' : '1',
            'carModeExitOnFullscreenExit' => (($preset['carModeExitOnFullscreenExit'] ?? '1') === '0') ? '0' : '1',
            'carModeShowPrevNext' => (($preset['carModeShowPrevNext'] ?? '1') === '0') ? '0' : '1',
            'carModeShowSpeed' => (($preset['carModeShowSpeed'] ?? '1') === '0') ? '0' : '1',
            'carModeShowAutoplay' => (($preset['carModeShowAutoplay'] ?? '1') === '0') ? '0' : '1',
            'carModeShowOff' => (($preset['carModeShowOff'] ?? '1') === '0') ? '0' : '1',
            'carModeOverlayBg' => $hex($preset['carModeOverlayBg'] ?? '', '#000000'),
            'carModeButtonBg' => $hex($preset['carModeButtonBg'] ?? '', '#2e2e2e'),
            'carModeButtonText' => $hex($preset['carModeButtonText'] ?? '', '#ffffff'),
            'carModeButtonBorder' => $hex($preset['carModeButtonBorder'] ?? '', '#ffffff'),
            'carModeMainButtonBg' => $hex($preset['carModeMainButtonBg'] ?? '', '#ea8606'),
            'carModeMainButtonText' => $hex($preset['carModeMainButtonText'] ?? '', '#ffffff'),
            'carModeButtonRadius' => (string)$car_mode_button_radius,
            'carModeButtonMinHeight' => (string)$car_mode_button_min_height,
            'carModeMainButtonMinHeight' => (string)$car_mode_main_button_min_height,
            'carModeColumnsDesktop' => $car_mode_columns_desktop,
            'carModeColumnsMobile' => $car_mode_columns_mobile,
        ];
    }

    public static function ajaxPublishPlayerPreset(): void
    {
        if (!check_ajax_referer('atsmoknah_player_design', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security check failed.', 'ats-moknah-article-to-speech')], 403);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You are not allowed to publish player design.', 'ats-moknah-article-to-speech')], 403);
        }

        $preset = isset($_POST['preset']) ? json_decode(wp_unslash((string)$_POST['preset']), true) : null;
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string)$_POST['name'])) : '';
        $sanitized = self::sanitizePlayerPresetPayload($preset);
        if (empty($sanitized)) {
            wp_send_json_error(['message' => __('Invalid preset payload.', 'ats-moknah-article-to-speech')], 400);
        }

        self::registerPlayerMessageString((string)($sanitized['message'] ?? ''));

        update_option('ats_moknah_published_player_preset', $sanitized, false);
        update_option('ats_moknah_published_player_preset_name', $name, false);
        wp_send_json_success(['message' => __('Preset published successfully.', 'ats-moknah-article-to-speech')]);
    }

    private static function allowedPlayerHtml(): array
    {
        return [
            'div' => ['class' => true, 'id' => true, 'style' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'data-article-title'=> true, 'data-prev-post-url' => true, 'data-next-post-url' => true, 'data-play-label' => true, 'data-pause-label' => true],
            'button' => ['class' => true, 'id' => true, 'type' => true, 'aria-label' => true, 'aria-disabled' => true, 'disabled' => true, 'data-on-label' => true, 'data-off-label' => true],
            'i' => ['class' => true, 'id' => true],
            'input' => ['type' => true, 'class' => true, 'id' => true, 'value' => true, 'step' => true, 'min' => true, 'max' => true],
            'span' => ['id' => true, 'class' => true],
            'audio' => ['id' => true, 'src' => true, 'controls' => true],
            'a' => ['href' => true, 'target' => true, 'rel' => true],
        ];
    }

    public static function renderThemePreviewFrame(): void
    {
        if (!isset($_GET['ats_moknah_theme_preview']) || $_GET['ats_moknah_theme_preview'] !== '1') {
            return;
        }

        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!is_user_logged_in() || !current_user_can('manage_options') || !wp_verify_nonce($nonce, 'ats_moknah_theme_preview')) {
            wp_die(esc_html__('You are not allowed to access this preview.', 'ats-moknah-article-to-speech'));
        }

        nocache_headers();

        $did_switch_locale = false;
        if (function_exists('switch_to_locale')) {
            $did_switch_locale = switch_to_locale('en_US');
        }

        wp_enqueue_style('ats-mini-icons', ATS_MOKNAH_URL . 'assets/vendor/fontawesome/style.css', [], '1.0');
        wp_enqueue_style('mk-mp-d1', ATS_MOKNAH_URL . 'assets/css/mk-mp-d1.css', [], filemtime(ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1.css'));
        wp_enqueue_script('moknah-highlighter', ATS_MOKNAH_URL . 'assets/js/moknah-highlighter.js', [], filemtime(ATS_MOKNAH_PATH . 'assets/js/moknah-highlighter.js'), true);
        wp_enqueue_script('mk-mp-d1', ATS_MOKNAH_URL . 'assets/js/mk-mp-d1.js', ['jquery'], filemtime(ATS_MOKNAH_PATH . 'assets/js/mk-mp-d1.js'), true);

        $template_path = ATS_MOKNAH_PATH . 'templates/mk-mp-player-template.html';
        $template = file_exists($template_path) ? (string) file_get_contents($template_path) : '';
        $player_html = '';
        if ($template !== '') {
            $template = str_replace(
                [
                    '{{audio_url}}',
                    '{{listen_to_article}}',
                    '{{prev_post_url}}',
                    '{{next_post_url}}',
                    '{{car_mode_on_label}}',
                    '{{car_mode_group_label}}',
                    '{{now_playing_label}}',
                    '{{play_audio_label}}',
                    '{{pause_audio_label}}',
                    '{{previous_post_label}}',
                    '{{next_post_label}}',
                    '{{previous_post_short_label}}',
                    '{{next_post_short_label}}',
                    '{{speed_label}}',
                    '{{autoplay_label}}',
                    '{{autoplay_on_label}}',
                    '{{autoplay_off_label}}',
                    '{{car_mode_off_label}}',
                    '{{car_mode_off_short_label}}',
                    '{{signature_prefix}}',
                    '{{signature_link_text}}',
                ],
                [
                    esc_url(self::PREVIEW_TEST_AUDIO_URL),
                    esc_html__('Listen to the article', 'ats-moknah-article-to-speech'),
                    '',
                    '',
                    esc_html__('Enable car mode', 'ats-moknah-article-to-speech'),
                    esc_html__('Car mode controls', 'ats-moknah-article-to-speech'),
                    esc_html__('Now Playing', 'ats-moknah-article-to-speech'),
                    esc_html__('Play audio', 'ats-moknah-article-to-speech'),
                    esc_html__('Pause audio', 'ats-moknah-article-to-speech'),
                    esc_html__('Go to previous post', 'ats-moknah-article-to-speech'),
                    esc_html__('Go to next post', 'ats-moknah-article-to-speech'),
                    esc_html__('Previous', 'ats-moknah-article-to-speech'),
                    esc_html__('Next', 'ats-moknah-article-to-speech'),
                    esc_html__('Playback speed', 'ats-moknah-article-to-speech'),
                    esc_html__('Autoplay', 'ats-moknah-article-to-speech'),
                    esc_html__('Autoplay On', 'ats-moknah-article-to-speech'),
                    esc_html__('Autoplay Off', 'ats-moknah-article-to-speech'),
                    esc_html__('Exit car mode', 'ats-moknah-article-to-speech'),
                    esc_html__('Exit', 'ats-moknah-article-to-speech'),
                    esc_html__('AI Voice Generated by', 'ats-moknah-article-to-speech'),
                    esc_html__('Moknah.io', 'ats-moknah-article-to-speech'),
                ],
                $template
            );
            $player_html = wp_kses($template, self::allowedPlayerHtml());
        }

        $skipped_selectors = get_option('ats_moknah_skipped_selectors', []);
        try {
            if (!is_array($skipped_selectors)) {
                $skipped_selectors = explode(',', (string)$skipped_selectors);
            }
            $skipped_selectors = array_map(function ($selector) {
                return sanitize_html_class(ltrim(trim((string)$selector), '.'));
            }, $skipped_selectors);
            $skipped_selectors = array_values(array_filter($skipped_selectors));
            $skipped_selectors[] = 'highlighter-skip';
            $skipped_selectors = array_values(array_unique($skipped_selectors));
        } catch (\Exception $e) {
            $skipped_selectors = ['highlighter-skip'];
        }

        $preview_inline_config = [
            'srtSrc' => esc_url_raw(self::PREVIEW_TEST_SRT_URL),
            'contentSelector' => '.post',
            'audioID' => 'mk-mp-d1-audio',
            'skipClasses' => $skipped_selectors,
            'debug' => false,
            'styles' => [
                'baseColor' => '#333',
                'highlightColor' => '#f6a21f',
                'highlightTextColor' => '#000',
                'underlineHeight' => '3px',
                'underlineOffset' => '-2px',
                'animationDuration' => '0.3s',
            ],
        ];
        $preview_inline_js = 'window.MoknahTTS.init(' . wp_json_encode($preview_inline_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');';
        wp_add_inline_script('mk-mp-d1', $preview_inline_js);

        $preview_body_classes = get_body_class('ats-moknah-theme-preview');
        $preview_body_classes = array_values(array_filter($preview_body_classes, function ($class) {
            return $class !== 'rtl';
        }));
        $preview_paragraphs = [
            __('This extended preview article helps you test how the pinned player behaves during long reading sessions.', 'ats-moknah-article-to-speech'),
            __('Scroll down until the player leaves the viewport, then verify the floating play/pause rescue button appears in the configured screen position.', 'ats-moknah-article-to-speech'),
            __('Use this area to validate spacing, contrast, and readability across dark and light theme modes with your current design preset.', 'ats-moknah-article-to-speech'),
            __('The preview runs inside your active WordPress setup so theme styles, typography, and global CSS can affect the player as they do on real pages.', 'ats-moknah-article-to-speech'),
            __('Try different device widths from the toolbar to confirm controls remain reachable and do not overlap article text on mobile breakpoints.', 'ats-moknah-article-to-speech'),
            __('If your site uses aggressive sticky headers or custom animations, this longer content makes those interactions easier to catch before publishing.', 'ats-moknah-article-to-speech'),
            __('Keep scrolling to reach the footer section and validate that the floating rescue button remains visible while the main player is out of view.', 'ats-moknah-article-to-speech'),
            __('After testing, return to Design Controls to adjust visibility options and preferred corner position for the floating button.', 'ats-moknah-article-to-speech'),
        ];

        ?>
        <!doctype html>
        <html lang="en-US" dir="ltr">
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <style>
                .ats-preview-main {
                    max-width: min(920px, 92vw);
                    margin: 32px auto;
                    padding: 0 16px;
                }
                .ats-preview-site-header,
                .ats-preview-site-footer {
                    max-width: min(1160px, 96vw);
                    margin: 0 auto;
                    padding: 16px;
                }
                .ats-preview-site-header {
                    border-bottom: 1px solid rgba(127, 127, 127, 0.25);
                    margin-top: 8px;
                }
                .ats-preview-site-footer {
                    border-top: 1px solid rgba(127, 127, 127, 0.25);
                    margin-top: 40px;
                    margin-bottom: 24px;
                }
                .ats-preview-site-footer .ats-preview-footer-columns {
                    display: grid;
                    gap: 16px;
                    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                }
            </style>
            <?php wp_head(); ?>
        </head>
        <body class="<?php echo esc_attr(implode(' ', $preview_body_classes)); ?>" dir="ltr">
        <?php wp_body_open(); ?>
        <div id="page" class="site ats-moknah-theme-preview-page">
            <header class="site-header ats-preview-site-header highlighter-skip">
                <strong><?php esc_html_e('Theme Preview Header', 'ats-moknah-article-to-speech'); ?></strong>
                <p><?php esc_html_e('This generic header helps simulate common theme structure while still using your active site styles.', 'ats-moknah-article-to-speech'); ?></p>
            </header>
            <div class="wp-site-blocks">
                <main id="primary" class="site-main ats-preview-main">
                    <article class="post type-post status-publish" style="direction: ltr!important;">
                        <header class="entry-header">
                            <h1 class="entry-title"><?php esc_html_e('Dummy Preview Article', 'ats-moknah-article-to-speech'); ?></h1>
                            <div class="entry-meta"><span class="byline"><?php esc_html_e('By ATS Moknah', 'ats-moknah-article-to-speech'); ?></span></div>
                        </header>

                        <?php if ($player_html !== ''): ?>
                            <div class="mk-mp-player-wrapper">
                                <?php echo $player_html; ?>
                            </div>
                        <?php endif; ?>

                        <div class="entry-content">
                            <?php foreach ($preview_paragraphs as $paragraph): ?>
                                <p><?php echo esc_html($paragraph); ?></p>
                            <?php endforeach; ?>
                        </div>
                    </article>
                </main>
                <footer class="site-footer ats-preview-site-footer highlighter-skip">
                    <div class="ats-preview-footer-columns">
                        <section>
                            <h2><?php esc_html_e('Footer Area', 'ats-moknah-article-to-speech'); ?></h2>
                            <p><?php esc_html_e('Use this section to test long-scroll behavior and confirm floating controls remain easy to reach.', 'ats-moknah-article-to-speech'); ?></p>
                        </section>
                        <section>
                            <h2><?php esc_html_e('Preview Tips', 'ats-moknah-article-to-speech'); ?></h2>
                            <p><?php esc_html_e('Pin the player, scroll down, and verify the floating play/pause button appears only when the player is out of view.', 'ats-moknah-article-to-speech'); ?></p>
                        </section>
                    </div>
                </footer>
            </div>
        </div>
        <?php wp_footer(); ?>
        </body>
        </html>
        <?php
        if ($did_switch_locale && function_exists('restore_previous_locale')) {
            restore_previous_locale();
        }
        exit;
    }
}
