<?php

if (!defined('ABSPATH')) exit;

class AtsMoknahFrontend
{
    private const PLAYER_MESSAGE_STRING_KEY = 'ats_player_audio_message';

    private static function get_default_player_message(): string
    {
        return esc_html__('Listen to the article', 'ats-moknah-article-to-speech');
    }

    private static function register_player_message_string(string $message): void
    {
        if (function_exists('pll_register_string')) {
            pll_register_string(self::PLAYER_MESSAGE_STRING_KEY, $message, 'ATS Moknah');
        }

        // WPML listens to this action when String Translation is installed.
        do_action('wpml_register_single_string', 'ATS Moknah', self::PLAYER_MESSAGE_STRING_KEY, $message);
    }

    private static function resolve_player_message(array $published_preset): string
    {
        $message = !empty($published_preset['message'])
            ? (string)$published_preset['message']
            : self::get_default_player_message();
        // The unchanged default is shown in the visitor's language (the plugin translates it);
        // only a message the site owner wrote needs Polylang/WPML string translation.
        if (trim($message) === 'Listen to the article') {
            return self::get_default_player_message();
        }

        if (function_exists('pll__')) {
            $message = pll__($message);
        }

        $message = apply_filters('wpml_translate_single_string', $message, 'ATS Moknah', self::PLAYER_MESSAGE_STRING_KEY);
        $message = trim(wp_strip_all_tags((string)$message));

        return $message !== '' ? $message : self::get_default_player_message();
    }

    private static function get_published_player_preset(): array
    {
        $preset = get_option('ats_moknah_published_player_preset', []);
        if (!is_array($preset) || empty($preset)) {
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
            'defaultPin' => (($preset['defaultPin'] ?? 'unpinned') === 'pinned') ? 'pinned' : 'unpinned',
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
            // Player Design → Custom CSS (Additional CSS and the edited player stylesheet).
            // Sanitized again where they are printed.
            'customCss' => (string)($preset['customCss'] ?? ''),
            'baseCss' => (string)($preset['baseCss'] ?? ''),
            'baseCssVersion' => preg_replace('/[^a-f0-9]/', '', (string)($preset['baseCssVersion'] ?? '')),
        ] + \AtsMoknahPlugin\PlayerDesignAdmin::sanitizeHighlighter($preset);
    }

    /** Analytics token for one article (also used by the list player, see Listen). */
    public static function analyticsToken(int $post_id): string
    {
        return self::build_analytics_track_token($post_id);
    }

    /** The published Player Design (sanitized), or [] when none is published. */
    public static function publishedPreset(): array
    {
        return self::get_published_player_preset();
    }

    /** Whether this page shows the full article player. */
    public static function playerRendered(): bool
    {
        return self::$player_rendered;
    }

    private static function build_analytics_track_token(int $post_id): string
    {
        return hash_hmac('sha256', $post_id . '|' . wp_date('Y-m-d', null, wp_timezone()), wp_salt('nonce'));
    }

    private static function get_playable_adjacent_post_url(\WP_Post $current_post, bool $previous): string
    {
        $date_query = $previous
            ? [['column' => 'post_date', 'before' => $current_post->post_date, 'inclusive' => false]]
            : [['column' => 'post_date', 'after' => $current_post->post_date, 'inclusive' => false]];

        $query = new \WP_Query([
            'post_type' => $current_post->post_type,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'post__not_in' => [(int)$current_post->ID],
            'orderby' => [
                'date' => $previous ? 'DESC' : 'ASC',
                'ID' => $previous ? 'DESC' : 'ASC',
            ],
            'date_query' => $date_query,
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => '_ats_moknah_enabled',
                    'value' => '1',
                    'compare' => '=',
                ],
                [
                    'key' => '_ats_moknah_audio_url',
                    'compare' => 'EXISTS',
                ],
                [
                    'key' => '_ats_moknah_audio_url',
                    'value' => '',
                    'compare' => '!=',
                ],
            ],
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
            'fields' => 'ids',
        ]);

        $post_id = !empty($query->posts) ? (int)$query->posts[0] : 0;
        wp_reset_postdata();
        return $post_id > 0 ? (string)get_permalink($post_id) : '';
    }

    /** Guard so the player is rendered only once per request . */
    private static bool $player_rendered = false;

    private static function get_enabled_post_types(): array
    {
        return \AtsMoknahPlugin\Admin::getEnabledPostTypes();
    }

    private static function is_enabled_singular(): bool
    {
        $types = self::get_enabled_post_types();
        return !empty($types) && is_singular($types);
    }

    public static function init()
    {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_filter('the_content', [__CLASS__, 'add_audio_player']);
        add_action('init', function () {
            $preset = self::get_published_player_preset();
            $message = !empty($preset['message'])
                ? (string)$preset['message']
                : self::get_default_player_message();
            self::register_player_message_string($message);
        });
    }

    public static function enqueue_assets()
    {
        if (!self::is_enabled_singular()) return;

        global $post;
        if (!$post) return;

        $enabled = get_post_meta($post->ID, '_ats_moknah_enabled', true);
        if ($enabled !== '1') return;

        $audio_url = get_post_meta($post->ID, '_ats_moknah_audio_url', true);
        if (empty($audio_url)) return;

        wp_enqueue_style(
            'ats-mini-icons',
            ATS_MOKNAH_URL . 'assets/vendor/fontawesome/style.css',
            [],
            '1.0'
        );

        $published_preset = self::get_published_player_preset();

        // Plugin CSS — or the site owner's edited copy of it (Player Design → Custom CSS → Player stylesheet).
        $base_css = \AtsMoknahPlugin\PlayerDesignAdmin::sanitizeCustomCss(
            (string)($published_preset['baseCss'] ?? ''),
            \AtsMoknahPlugin\PlayerDesignAdmin::BASE_CSS_MAX
        );
        if ($base_css !== '') {
            wp_register_style('mk-mp-d1', false, [], null);
            wp_enqueue_style('mk-mp-d1');
            wp_add_inline_style('mk-mp-d1', "/* ATS Moknah: edited player stylesheet */\n" . $base_css);
        } else {
            wp_enqueue_style(
                'mk-mp-d1',
                ATS_MOKNAH_URL . 'assets/css/mk-mp-d1.css',
                [],
                filemtime(ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1.css')
            );
        }

        wp_enqueue_style(
            'mk-mp-d1-engage',
            ATS_MOKNAH_URL . 'assets/css/mk-mp-d1-engage.css',
            ['mk-mp-d1'],
            filemtime(ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1-engage.css')
        );

        if (!empty($published_preset)) {
            $background_image_dark = !empty($published_preset['bgImageDarkUrl'])
                ? $published_preset['bgImageDarkUrl']
                : '';
            $background_image_light = !empty($published_preset['bgImageLightUrl'])
                ? $published_preset['bgImageLightUrl']
                : $background_image_dark;
            $inline_css = '#mk-mp-d1{' .
                '--mk-mp-d1-bg-dark:' . $published_preset['darkBg'] . ';' .
                '--mk-mp-d1-accent-dark:' . $published_preset['darkAccent'] . ';' .
                '--mk-mp-d1-text-primary-dark:' . $published_preset['darkText'] . ';' .
                '--mk-mp-d1-bg-light:' . $published_preset['lightBg'] . ';' .
                '--mk-mp-d1-accent-light:' . $published_preset['lightAccent'] . ';' .
                '--mk-mp-d1-text-primary-light:' . $published_preset['lightText'] . ';' .
                '--mk-mp-d1-bg-image-dark:url("' . esc_url_raw($background_image_dark) . '");' .
                '--mk-mp-d1-bg-image-light:url("' . esc_url_raw($background_image_light) . '");' .
                '--mk-mp-d1-bg-image:url("' . esc_url_raw($background_image_dark) . '");' .
            '}';
            wp_add_inline_style('mk-mp-d1', $inline_css);

            $custom_css = \AtsMoknahPlugin\PlayerDesignAdmin::sanitizeCustomCss((string)($published_preset['customCss'] ?? ''));
            if ($custom_css !== '') {
                wp_add_inline_style('mk-mp-d1', "/* ATS Moknah: custom player CSS */\n" . $custom_css);
            }
        }

        // Scripts
        wp_enqueue_script(
            'moknah-highlighter',
            ATS_MOKNAH_URL . 'assets/js/moknah-highlighter.js',
            [],
            filemtime(ATS_MOKNAH_PATH . 'assets/js/moknah-highlighter.js'),
            true
        );

        wp_enqueue_script(
            'mk-mp-d1',
            ATS_MOKNAH_URL . 'assets/js/mk-mp-d1.js',
            ['jquery'],
            filemtime(ATS_MOKNAH_PATH . 'assets/js/mk-mp-d1.js'),
            true
        );

        // Custom element position: move the player next to the chosen element.
        // Footer scripts run after the whole body is parsed, so the target exists anywhere on the page.
        wp_add_inline_script('mk-mp-d1', '(function(){'
            . 'var w=document.querySelector(".mk-mp-player-wrapper[data-ats-target]");if(!w){return;}'
            . 'var t=null;try{t=document.querySelector(w.getAttribute("data-ats-target"));}catch(e){}'
            . 'if(t&&t.parentNode&&!w.contains(t)){t.parentNode.insertBefore(w,w.getAttribute("data-ats-where")==="before"?t:t.nextSibling);}'
            . 'else if(window.console){console.warn("[ATS Moknah] Player target not found:",w.getAttribute("data-ats-target"));}'
            . 'w.style.display="";'
            . '})();', 'before');

        if (!empty($published_preset)) {
            // The CSS is already printed as a stylesheet; the script only needs the settings.
            $preset_json = wp_json_encode(array_diff_key($published_preset, array_flip(['customCss', 'baseCss', 'baseCssVersion'])), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            $before_js = 'window.atsMoknahPublishedPreset=' . $preset_json . ';' .
                'window.mkMpD1IconOverrides=window.mkMpD1IconOverrides||{};' .
                'window.mkMpD1IconOverrides.play=window.atsMoknahPublishedPreset.iconPlay;' .
                'window.mkMpD1IconOverrides.pause=window.atsMoknahPublishedPreset.iconPause;' .
                'window.mkMpD1IconOverrides.volumeUp=window.atsMoknahPublishedPreset.iconVolume;' .
                'window.mkMpD1IconOverrides.volumeDown=window.atsMoknahPublishedPreset.iconVolume;' .
                'window.mkMpD1IconOverrides.volumeOff=window.atsMoknahPublishedPreset.iconVolume;' .
                'window.mkMpD1IconOverrides.themeDark=window.atsMoknahPublishedPreset.iconTheme;' .
                'window.mkMpD1IconOverrides.themeLight=window.atsMoknahPublishedPreset.iconTheme;' .
                'window.mkMpD1IconOverrides.followOn=window.atsMoknahPublishedPreset.iconFollow;' .
                'window.mkMpD1IconOverrides.followOff=window.atsMoknahPublishedPreset.iconFollow;' .
                'try{' .
                'localStorage.setItem("mk_mp_d1_pin_state",window.atsMoknahPublishedPreset.defaultPin);' .
                'localStorage.setItem("mk_mp_d1_follow_highlighter",window.atsMoknahPublishedPreset.defaultFollow);' .
                'localStorage.setItem("mk_mp_d1_theme",window.atsMoknahPublishedPreset.defaultTheme);' .
                '}catch(e){}';
            wp_add_inline_script('mk-mp-d1', $before_js, 'before');

            $after_js = 'document.addEventListener("DOMContentLoaded",function(){' .
                'var preset=window.atsMoknahPublishedPreset||null;' .
                'if(!preset){return;}' .
                'var speedBtn=document.getElementById("mk-mp-d1-speed-btn");' .
                'var audioEl=document.getElementById("mk-mp-d1-audio");' .
                'var root=document.getElementById("mk-mp-d1");' .
                'if(speedBtn){speedBtn.textContent=preset.defaultSpeed+"×";}' .
                'if(audioEl){audioEl.playbackRate=parseFloat(preset.defaultSpeed||"1");}' .
                'if(root){' .
                'root.classList.toggle("mk-mp-hide-pin",preset.showPin==="0");' .
                'root.classList.toggle("mk-mp-hide-follow",preset.showFollow==="0");' .
                'root.classList.toggle("mk-mp-hide-theme",preset.showTheme==="0");' .
                'root.classList.toggle("mk-mp-hide-speed",preset.showSpeed==="0");' .
                'root.classList.toggle("mk-mp-hide-floating-stop",preset.showFloatingStop==="0");' .
                'root.classList.toggle("mk-mp-hide-car-mode-toggle",preset.showCarModeToggle==="0");' .
                'root.classList.toggle("mk-mp-car-hide-prev-next",preset.carModeShowPrevNext==="0");' .
                'root.classList.toggle("mk-mp-car-hide-speed",preset.carModeShowSpeed==="0");' .
                'root.classList.toggle("mk-mp-car-hide-autoplay",preset.carModeShowAutoplay==="0");' .
                'root.classList.toggle("mk-mp-car-hide-off",preset.carModeShowOff==="0");' .
                'root.classList.toggle("mk-mp-no-visualizer",preset.visualizerEnabled==="0");' .
                'root.classList.toggle("mk-mp-no-bg-image",preset.bgImageEnabled==="0");' .
                'root.classList.remove("mk-mp-floating-stop-bottom-left","mk-mp-floating-stop-bottom-right","mk-mp-floating-stop-top-left","mk-mp-floating-stop-top-right");' .
                'var stopLocation=(preset.floatingStopLocation||"bottom-left").toLowerCase();' .
                'if(["bottom-left","bottom-right","top-left","top-right"].indexOf(stopLocation)===-1){stopLocation="bottom-left";}' .
                'root.classList.add("mk-mp-floating-stop-"+stopLocation);' .
                'root.dataset.bgImageMinWidth=(preset.bgImageMinWidth||"712");' .
                'root.dataset.carModeAutoFullscreen=(preset.carModeAutoFullscreen||"1");' .
                'root.dataset.carModeAutoplayDefault=(preset.carModeAutoplayDefault||"0");' .
                'root.dataset.carModeRememberAutoplay=(preset.carModeRememberAutoplay||"1");' .
                'root.dataset.carModeExitOnEscape=(preset.carModeExitOnEscape||"1");' .
                'root.dataset.carModeExitOnFullscreenExit=(preset.carModeExitOnFullscreenExit||"1");' .
                'root.style.setProperty("--mk-mp-d1-car-overlay-bg",preset.carModeOverlayBg||"#000000");' .
                'root.style.setProperty("--mk-mp-d1-car-button-bg",preset.carModeButtonBg||"#2e2e2e");' .
                'root.style.setProperty("--mk-mp-d1-car-button-text",preset.carModeButtonText||"#ffffff");' .
                'root.style.setProperty("--mk-mp-d1-car-button-border",preset.carModeButtonBorder||"#ffffff");' .
                'root.style.setProperty("--mk-mp-d1-car-main-button-bg",preset.carModeMainButtonBg||"#ea8606");' .
                'root.style.setProperty("--mk-mp-d1-car-main-button-text",preset.carModeMainButtonText||"#ffffff");' .
                'root.style.setProperty("--mk-mp-d1-car-button-radius",(preset.carModeButtonRadius||"16")+"px");' .
                'root.style.setProperty("--mk-mp-d1-car-button-min-height",(preset.carModeButtonMinHeight||"90")+"px");' .
                'root.style.setProperty("--mk-mp-d1-car-main-button-min-height",(preset.carModeMainButtonMinHeight||"180")+"px");' .
                'root.style.setProperty("--mk-mp-d1-car-columns-desktop",preset.carModeColumnsDesktop||"2");' .
                'root.style.setProperty("--mk-mp-d1-car-columns-mobile",preset.carModeColumnsMobile||"1");' .
                '}' .
            '});';
            wp_add_inline_script('mk-mp-d1', $after_js, 'after');
        }
        $srt_url = get_post_meta($post->ID, '_ats_moknah_srt_url', true);
        $article_selector = (string)get_option('ats_moknah_article_selector', '');
        if ($article_selector === '') {
            $article_selector = '.wp-site-blocks';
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
        $inline_config = [
            'srtSrc' => !empty($srt_url) ? esc_url_raw($srt_url) : null,
            'contentSelector' => sanitize_text_field($article_selector),
            'audioID' => 'mk-mp-d1-audio',
            'skipClasses' => $skipped_selectors,
            'debug' => false,
            'styles' => \AtsMoknahPlugin\PlayerDesignAdmin::highlighterStyles(is_array($published_preset ?? null) ? $published_preset : []),
        ];
        $inline_js = 'window.MoknahTTS.init(' . wp_json_encode($inline_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');';

        wp_add_inline_script('mk-mp-d1', $inline_js);
        // Analytics tracker: real visitors only. Signed-in users (editors checking their articles) are not counted.
        if (is_user_logged_in() && apply_filters('ats_moknah_analytics_exclude_logged_in', true, get_current_user_id())) {
            return;
        }
        wp_enqueue_script(
            'ats-moknah-player-analytics',
            ATS_MOKNAH_URL . 'assets/js/player-analytics.js',
            [],
            filemtime(ATS_MOKNAH_PATH . 'assets/js/player-analytics.js'),
            true
        );

        wp_localize_script('ats-moknah-player-analytics', 'atsmoknahAnalytics', [
            'restUrl' => esc_url_raw(rest_url('ats-moknah/v1/analytics')),
            'postId' => (int)$post->ID,
            'voiceId' => sanitize_text_field((string)get_post_meta($post->ID, '_ats_moknah_voice_id', true)),
            'trackToken' => self::build_analytics_track_token((int)$post->ID),
            'audioSelector' => '#mk-mp-d1-audio',
            'bucketSize' => \AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE,
        ]);

    }

    public static function add_audio_player($content)
    {
        if (is_admin() || !self::is_enabled_singular() || !is_main_query()) return $content;
        // Only inject into the main post's content (not related-post excerpts, etc.).
        if ((int)get_the_ID() !== (int)get_queried_object_id()) return $content;
        if (self::$player_rendered) return $content;

        $post_type = (string)get_post_type();
        $position = \AtsMoknahPlugin\Admin::getPlayerPosition($post_type);

        $target = '';
        if (\AtsMoknahPlugin\Admin::positionNeedsSelector($position)) {
            $target = \AtsMoknahPlugin\Admin::getPlayerSelector($post_type);
        }

        $wrapped = self::get_player_markup($target, $position === 'before_element' ? 'before' : 'after');
        if ($wrapped === '') return $content;
        self::$player_rendered = true;

        if ($position === 'after_content') {
            return $content . "\n" . $wrapped;
        }
        // Top of content, and the fallback spot for element positions
        // (the frontend script moves it next to the custom element).
        return $wrapped . $content;
    }

    /**
     * Builds the wrapped player HTML for the current queried post, or '' when unavailable.
     */
    private static function get_player_markup(string $target_selector = '', string $where = 'after'): string
    {
        $post = get_queried_object();
        if (!$post instanceof \WP_Post) return '';
        if (!\AtsMoknahPlugin\Admin::isPostTypeEnabled((string)$post->post_type)) return '';

        $enabled = get_post_meta($post->ID, '_ats_moknah_enabled', true);
        if ($enabled !== '1') return '';

        $audio_url = get_post_meta($post->ID, '_ats_moknah_audio_url', true);
        if (empty($audio_url)) return '';

        $article_title = $post->post_title;
        $template_path = ATS_MOKNAH_PATH . 'templates/mk-mp-player-template.html';
        $template = file_exists($template_path) ? (string)file_get_contents($template_path) : '';
        if ($template === '') return '';

        $published_preset = self::get_published_player_preset();
        $listen_label = self::resolve_player_message($published_preset);
        $previous_post_url = self::get_playable_adjacent_post_url($post, true);
        $next_post_url = self::get_playable_adjacent_post_url($post, false);

         $track_token = self::build_analytics_track_token((int)$post->ID);
         $voice_id = sanitize_text_field((string)get_post_meta($post->ID, '_ats_moknah_voice_id', true));
         $duration = \AtsMoknahPlugin\Duration::forPlayer((int)$post->ID);
         /* translators: %s: number of minutes of audio, e.g. 4 */
         $minutes_label = __('%s min', 'ats-moknah-article-to-speech');
         $pill_listen = __('Listen', 'ats-moknah-article-to-speech');
         $listen_time = $duration > 0 ? sprintf($minutes_label, number_format_i18n(\AtsMoknahPlugin\Duration::minutes($duration))) : '';
         
         $player_html = str_replace(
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
                 '{{article_title}}',
                 '{{car_mode_off_label}}',
                 '{{car_mode_off_short_label}}',
                 '{{signature_prefix}}',
                 '{{signature_link_text}}',
                 '{{post_id}}',
                 '{{voice_id}}',
                 '{{track_token}}',
                 '{{resume_enabled}}',
                 '{{resume_label}}',
                 '{{duration_text}}',
                 '{{listen_time}}',
                 '{{listen_pill_text}}',
                 '{{minutes_label}}',
                 '{{listen_label}}',
                 '{{error_label}}',
             ],
             [
                 esc_url($audio_url),
                 esc_html($listen_label),
                 esc_url($previous_post_url),
                 esc_url($next_post_url),
                 esc_html__('Enable car mode', 'ats-moknah-article-to-speech'),
                 esc_html__('Car Mode', 'ats-moknah-article-to-speech'),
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
                 esc_html($article_title),
                 esc_html__('Exit car mode', 'ats-moknah-article-to-speech'),
                 esc_html__('Exit', 'ats-moknah-article-to-speech'),
                 esc_html__('AI Voice Generated by', 'ats-moknah-article-to-speech'),
                 esc_html__('Moknah.io', 'ats-moknah-article-to-speech'),
                 (int)$post->ID,
                 esc_attr($voice_id),
                 esc_attr($track_token),
                 \AtsMoknahPlugin\Listen::continueEnabled() ? '1' : '0',
                 esc_attr__('Continue listening', 'ats-moknah-article-to-speech'),
                 esc_html($duration > 0 ? \AtsMoknahPlugin\Duration::clock($duration) : '0:00'),
                 esc_html($listen_time),
                 esc_html($listen_time !== '' ? $pill_listen . ' · ' . $listen_time : $pill_listen),
                 esc_attr($minutes_label),
                 esc_attr($pill_listen),
                 esc_attr__('Couldn’t load the audio. Tap play to try again.', 'ats-moknah-article-to-speech'),
             ],
             $template
         );
        $player_html = wp_kses($player_html, self::allowed_player_html());

        if ($target_selector !== '') {
            // Hidden until the mover script places it (avoids a jump); the script un-hides it
            // in place if the selector matches nothing.
            return sprintf(
                "<div class='mk-mp-player-wrapper' data-ats-target='%s' data-ats-where='%s' style='display:none'>\n%s\n</div>\n",
                esc_attr($target_selector),
                $where === 'before' ? 'before' : 'after',
                $player_html
            );
        }
        return "<div class='mk-mp-player-wrapper'>\n{$player_html}\n</div>\n";
    }

     private static function allowed_player_html(): array
     {
         return [
             'div' => ['class' => true, 'id' => true, 'style' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'data-article-title'=> true, 'data-prev-post-url' => true, 'data-next-post-url' => true, 'data-play-label' => true, 'data-pause-label' => true, 'data-post-id' => true, 'data-voice-id' => true, 'data-track-token' => true, 'data-resume' => true, 'data-resume-label' => true, 'data-minutes-label' => true, 'data-listen-label' => true, 'data-error-label' => true],
             'button' => ['class' => true, 'id' => true, 'type' => true, 'aria-label' => true, 'aria-disabled' => true, 'disabled' => true, 'data-on-label' => true, 'data-off-label' => true],
             'i' => ['class' => true, 'id' => true],
             'input' => ['type' => true, 'class' => true, 'id' => true, 'value' => true, 'step' => true, 'min' => true, 'max' => true],
             'span' => ['id' => true, 'class' => true, 'role' => true, 'aria-live' => true],
             'audio' => ['id' => true, 'src' => true, 'controls' => true, 'preload' => true],
             'a' => ['href' => true, 'target' => true, 'rel' => true],
         ];
     }
}
