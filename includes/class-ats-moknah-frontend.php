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

    private static function build_analytics_track_token(int $post_id): string
    {
        return hash_hmac('sha256', $post_id . '|' . wp_date('Y-m-d', null, wp_timezone()), wp_salt('nonce'));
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
        if (!is_singular('post')) return;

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

        // Plugin CSS
        wp_enqueue_style(
            'mk-mp-d1',
            ATS_MOKNAH_URL . 'assets/css/mk-mp-d1.css',
            [],
            filemtime(ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1.css')
        );

        $published_preset = self::get_published_player_preset();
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

        if (!empty($published_preset)) {
            $preset_json = wp_json_encode($published_preset, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            $before_js = 'window.atsMoknahPublishedPreset=' . $preset_json . ';' .
                'window.mkMpD1IconOverrides=window.mkMpD1IconOverrides||{};' .
                'window.mkMpD1IconOverrides.play=window.atsMoknahPublishedPreset.iconPlay;' .
                'window.mkMpD1IconOverrides.pause=window.atsMoknahPublishedPreset.iconPause;' .
                'window.mkMpD1IconOverrides.volumeUp=window.atsMoknahPublishedPreset.iconVolume;' .
                'window.mkMpD1IconOverrides.volumeDown=window.atsMoknahPublishedPreset.iconVolume;' .
                'window.mkMpD1IconOverrides.volumeOff=window.atsMoknahPublishedPreset.iconVolume;' .
                'window.mkMpD1IconOverrides.volumeMute=window.atsMoknahPublishedPreset.iconVolume;' .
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
                'root.classList.toggle("mk-mp-no-visualizer",preset.visualizerEnabled==="0");' .
                'root.classList.toggle("mk-mp-no-bg-image",preset.bgImageEnabled==="0");' .
                'root.dataset.bgImageMinWidth=(preset.bgImageMinWidth||"712");' .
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
            'styles' => [
                'baseColor' => '#333',
                'highlightColor' => '#f6a21f',
                'highlightTextColor' => '#000',
                'underlineHeight' => '3px',
                'underlineOffset' => '-2px',
                'animationDuration' => '0.3s',
            ],
        ];
        $inline_js = 'window.MoknahTTS.init(' . wp_json_encode($inline_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');';

        wp_add_inline_script('mk-mp-d1', $inline_js);
        // Analytics tracker
        wp_enqueue_script(
            'ats-moknah-player-analytics',
            ATS_MOKNAH_URL . 'assets/js/player-analytics.js',
            [],
            filemtime(ATS_MOKNAH_PATH . 'assets/js/player-analytics.js'),
            true
        );

        wp_localize_script('ats-moknah-player-analytics', 'atsmoknahAnalytics', [
            'restUrl' => esc_url_raw(rest_url('ats-moknah/v1/analytics')),
            'nonce' => wp_create_nonce('wp_rest'),
            'postId' => (int)$post->ID,
            'voiceId' => sanitize_text_field((string)get_post_meta($post->ID, '_ats_moknah_voice_id', true)),
            'trackToken' => self::build_analytics_track_token((int)$post->ID),
            'audioSelector' => '#mk-mp-d1-audio',
            'playButtonSelector' => '#mk-mp-d1-play-pause',
        ]);

    }

    public static function add_audio_player($content)
    {
        if (is_admin() || !is_singular('post') || !is_main_query()) return $content;
        global $post;
        if (!$post) return $content;

        $enabled = get_post_meta($post->ID, '_ats_moknah_enabled', true);
        if ($enabled !== '1') return $content;

        $audio_url = get_post_meta($post->ID, '_ats_moknah_audio_url', true);
        if (empty($audio_url)) return $content;

        $post_id = get_the_ID();

        // Get dynamic audio URL from post meta (or generate from post ID)
        $audio_url = get_post_meta($post_id, '_ats_moknah_audio_url', true);

        $template_path = ATS_MOKNAH_PATH . 'templates/mk-mp-player-template.html';
        $template = file_exists($template_path) ? (string)file_get_contents($template_path) : '';
        if ($template === '') return $content;

        $published_preset = self::get_published_player_preset();
        $listen_label = self::resolve_player_message($published_preset);

        $player_html = str_replace('{{audio_url}}', esc_url($audio_url), $template);
        $player_html = str_replace('{{listen_to_article}}', esc_html($listen_label), $player_html);
        $player_html = wp_kses($player_html, self::allowed_player_html());

        // Insert after featured image
        if (preg_match('/(<span class="byline">.*?<\/span>)/i', $content, $matches)) {
            $content = str_replace($matches[1], $matches[1] . "\n<div class='mk-mp-player-wrapper'>\n{$player_html}\n</div>\n", $content);
        } else {
            $content = "<div class='mk-mp-player-wrapper'>\n{$player_html}\n</div>\n" . $content;
        }
        return $content;

    }

    private static function allowed_player_html(): array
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
}
