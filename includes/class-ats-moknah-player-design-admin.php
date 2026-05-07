<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

class PlayerDesignAdmin
{
    private const PREVIEW_TEST_AUDIO_URL = 'https://api-storage.moknah.io/testing/120/69ef982e-bffb-4460-b489-308106032258.mp3';
    private const PREVIEW_TEST_SRT_URL = 'https://api-storage.moknah.io/testing/120/f89b224f-cee0-458a-9f7f-7ef63288eefc.srt';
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

        return [
            'message' => sanitize_text_field((string)($preset['message'] ?? 'Listen to the article')),
            'darkBg' => $hex($preset['darkBg'] ?? '', '#000000'),
            'darkAccent' => $hex($preset['darkAccent'] ?? '', '#ea8606'),
            'darkText' => $hex($preset['darkText'] ?? '', '#ffffff'),
            'lightBg' => $hex($preset['lightBg'] ?? '', '#ffffff'),
            'lightAccent' => $hex($preset['lightAccent'] ?? '', '#ea8606'),
            'lightText' => $hex($preset['lightText'] ?? '', '#000000'),
            'defaultPin' => in_array(($preset['defaultPin'] ?? 'unpinned'), ['pinned', 'unpinned'], true) ? $preset['defaultPin'] : 'unpinned',
            'defaultFollow' => (($preset['defaultFollow'] ?? '1') === '0') ? '0' : '1',
            'defaultTheme' => (($preset['defaultTheme'] ?? 'dark') === 'light') ? 'light' : 'dark',
            'defaultSpeed' => in_array((string)($preset['defaultSpeed'] ?? '1'), ['0.5', '0.75', '1', '1.25', '1.5', '1.75', '2'], true) ? (string)$preset['defaultSpeed'] : '1',
            'showPin' => (($preset['showPin'] ?? '1') === '0') ? '0' : '1',
            'showFollow' => (($preset['showFollow'] ?? '1') === '0') ? '0' : '1',
            'showTheme' => (($preset['showTheme'] ?? '1') === '0') ? '0' : '1',
            'showSpeed' => (($preset['showSpeed'] ?? '1') === '0') ? '0' : '1',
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
            'div' => ['class' => true, 'id' => true, 'style' => true],
            'button' => ['class' => true, 'id' => true, 'type' => true],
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
            $template = str_replace('{{audio_url}}', esc_url(self::PREVIEW_TEST_AUDIO_URL), $template);
            $template = str_replace('{{listen_to_article}}', esc_html__('Listen to the article', 'ats-moknah-article-to-speech'), $template);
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

        ?>
        <!doctype html>
        <html lang="en-US" dir="ltr">
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <?php wp_head(); ?>
        </head>
        <body class="<?php echo esc_attr(implode(' ', $preview_body_classes)); ?>" dir="ltr">
        <?php wp_body_open(); ?>
        <main id="primary" class="site-main" style="max-width: 920px; margin: 32px auto; padding: 0 16px;">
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
                    <p><?php esc_html_e('This is a dummy article preview so you can see how the audio player appears inside your active website theme.', 'ats-moknah-article-to-speech'); ?></p>
                    <p><?php esc_html_e('Switch desktop, tablet, and mobile in the admin preview page to verify spacing, typography, and visibility behavior exactly as frontend users will see it.', 'ats-moknah-article-to-speech'); ?></p>
                </div>
            </article>
        </main>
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
