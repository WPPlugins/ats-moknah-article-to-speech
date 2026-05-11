<?php

namespace AtsMoknahPlugin;

// Prevent direct file access
if (!defined('ABSPATH')) exit;

function ats_moknah_sanitize_checkbox($input)
{
    return ($input === '1') ? '1' : '0';
}

class Admin
{
    private static $errors = [];
    private static $notices = [];

    public static function getVoices(): array
    {
        $voices = get_transient('ats_moknah_voices');

        if ($voices === false || !is_array($voices) || empty($voices)) {
            $result = voice_list();

            if (isset($result['error'])) {
                self::addError($result['error']);
                return [];
            }

            $voices = $result;

            if (!empty($voices) && is_array($voices)) {
                set_transient('ats_moknah_voices', $voices, 360000);
            } else {
                self::addError(__('Failed to load voices. Please check your API key and try again.', 'ats-moknah-article-to-speech'));
            }
        }

        return $voices ?: [];
    }

    public static function register()
    {
        add_action('admin_menu', function () {
            add_menu_page(
                    __('ATS Moknah', 'ats-moknah-article-to-speech'),
                    __('ATS Moknah', 'ats-moknah-article-to-speech'),
                    'manage_options',
                    'ats-moknah-article-to-speech',
                    null,
                    'dashicons-format-audio',
                    100
            );
            add_submenu_page(
                    'ats-moknah-article-to-speech',
                    __('Settings', 'ats-moknah-article-to-speech'),
                    __('Settings', 'ats-moknah-article-to-speech'),
                    'manage_options',
                    'ats-moknah-article-to-speech',
                    [self::class, 'settingsPage']
            );
        });
        add_action('wp_ajax_atsmoknah_get_audio', [Callback::class, 'ajaxGetAudioUrl']);

        add_action('admin_init', function () {

            // Text fields
            register_setting('ats_moknah_settings', 'ats_moknah_api_key', [
                    'sanitize_callback' => [self::class, 'sanitizeApiKeySetting']
            ]);
            register_setting('ats_moknah_settings', 'ats_moknah_callback_url', [
                    'sanitize_callback' => 'esc_url_raw'
            ]);
            register_setting('ats_moknah_settings', 'ats_moknah_voice_id', [
                    'sanitize_callback' => 'sanitize_text_field'
            ]);
            register_setting('ats_moknah_settings', 'ats_moknah_article_selector', [
                    'sanitize_callback' => 'sanitize_text_field'
            ]);
            register_setting('ats_moknah_settings', 'ats_moknah_skipped_selectors', [
                    'sanitize_callback' => 'sanitize_text_field'
            ]);

        });

        add_action('add_meta_boxes', [self::class, 'registerMetaBoxes']);
        add_action('save_post', [self::class, 'savePostMeta'], 10, 2);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAdminAssets']);
        add_action('wp_ajax_atsmoknah_generate', [self::class, 'ajaxGenerate']);
        add_action('admin_notices', [self::class, 'displayAdminNotices']);
        add_action('update_option', [self::class, 'maybeResetVoicesCache'], 10, 3);
    }

    public static function maybeResetVoicesCache($option, $old_value, $value)
    {
        static $done = false;

        if ($done) {
            return;
        }

        if (
                isset($_POST['option_page']) &&
                $_POST['option_page'] === 'ats_moknah_settings'
        ) {
            delete_transient('ats_moknah_voices');
            $done = true;
        }
    }

    public static function sanitizeApiKeySetting($input)
    {
        $current_key = (string)get_option('ats_moknah_api_key', '');
        $new_key = trim((string)$input);

        // Empty submit means "keep current key" to avoid accidental credential loss.
        if ($new_key === '') {
            return $current_key;
        }

        return sanitize_text_field($new_key);
    }

    public static function displayAdminNotices()
    {
        foreach (self::$errors as $error) {
            echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html__('ATS Moknah:', 'ats-moknah-article-to-speech') . '</strong> ' . esc_html($error) . '</p></div>';
        }

        foreach (self::$notices as $notice) {
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__('ATS Moknah:', 'ats-moknah-article-to-speech') . '</strong> ' . esc_html($notice) . '</p></div>';
        }
    }

    private static function addError($message)
    {
        self::$errors[] = $message;
    }

    private static function addNotice($message)
    {
        self::$notices[] = $message;
    }

    public static function ajaxGenerate()
    {
        try {
            if (!check_ajax_referer('atsmoknah_ajax', 'nonce', false)) {
                throw new \Exception(__('Security verification failed. Please refresh the page and try again.', 'ats-moknah-article-to-speech'));
            }

            $post_id = intval($_POST['post_id'] ?? 0);
            if (!$post_id) {
                throw new \Exception(__('Invalid post ID provided.', 'ats-moknah-article-to-speech'));
            }

            $post = get_post($post_id);
            if (!$post) {
                throw new \Exception(__('Post not found. It may have been deleted.', 'ats-moknah-article-to-speech'));
            }

            if (!current_user_can('edit_post', $post_id)) {
                throw new \Exception(__('You do not have permission to generate audio for this post.', 'ats-moknah-article-to-speech'));
            }

            // --- NEW: Backend Check to prevent generation if already queued/processing ---
            $current_status = get_post_meta($post_id, '_ats_moknah_status', true);
            $started_at = get_post_meta($post_id, '_ats_moknah_started_at', true);
            $timeout = 300; // 5 minutes

            if (
                    in_array($current_status, ['preprocessing', 'processing', 'queued'], true) &&
                    $started_at &&
                    (time() - (int)$started_at) < $timeout
            ) {
                throw new \Exception(__('Audio generation is currently in progress or queued. Please wait.', 'ats-moknah-article-to-speech'));
            }

// If timeout passed → auto reset status
            if (
                    in_array($current_status, ['preprocessing', 'processing', 'queued'], true) &&
                    $started_at &&
                    (time() - (int)$started_at) >= $timeout
            ) {
                update_post_meta($post_id, '_ats_moknah_status', 'failed');
                update_post_meta($post_id, '_ats_moknah_status_details', 'Processing timeout. You can retry.');
            }

            $enabled = isset($_POST['ats_moknah_enabled']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_enabled'])) : '0';
            update_post_meta($post_id, '_ats_moknah_enabled', $enabled);

            $preprocess = isset($_POST['ats_moknah_preprocessing']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_preprocessing'])) : '1';
            update_post_meta($post_id, '_ats_moknah_preprocessing', $preprocess);

            $voice = isset($_POST['ats_moknah_voice_id']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_voice_id'])) : '';

            if ($voice) {
                $voices = self::getVoices();
                if (empty($voices)) {
                    throw new \Exception(__('Unable to load available voices. Please check your API key in settings.', 'ats-moknah-article-to-speech'));
                }

                if (!array_key_exists($voice, $voices)) {
                    throw new \Exception(__('Selected voice is not available. Please choose a different voice.', 'ats-moknah-article-to-speech'));
                }

                update_post_meta($post_id, '_ats_moknah_voice_id', $voice);
            }

            if ($enabled !== '1') {
                throw new \Exception(__('Please enable Text-to-Speech before generating audio.', 'ats-moknah-article-to-speech'));
            }

            $api_key = get_option('ats_moknah_api_key');
            if (empty($api_key)) {
                throw new \Exception(__('API key not configured. Please add your Moknah API key in settings.', 'ats-moknah-article-to-speech'));
            }

            $content = trim(wp_strip_all_tags(strip_shortcodes($post->post_content)));
            if (empty($content)) {
                throw new \Exception(__('Post content is empty. Please add content before generating audio.', 'ats-moknah-article-to-speech'));
            }

            if (strlen($content) < 50) {
                throw new \Exception(__('Post content is too short. Please add at least 50 characters of content.', 'ats-moknah-article-to-speech'));
            }
            update_post_meta($post_id, '_ats_moknah_started_at', time());
            self::generateTTS($post_id);
            self::addNotice(__('Audio generation started. Notifications to post author are disabled.', 'ats-moknah-article-to-speech'));
            wp_send_json_success([
                    'message' => __('Audio generation started successfully. Notifications to post author are disabled.', 'ats-moknah-article-to-speech'),
                    'status' => 'processing'
            ]);


        } catch (\Exception $e) {
            wp_send_json_error([
                    'message' => $e->getMessage(),
                    'code' => 'generation_failed'
            ]);
        }
    }

    public static function enqueueAdminAssets($hook)
    {
        if (strpos((string)$hook, 'ats-moknah-player-design') !== false) {
            // Needed for the background image picker on player design page.
            wp_enqueue_media();
            return;
        }

        if ($hook === 'toplevel_page_ats-moknah-article-to-speech') {
            wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], '1.0');
            wp_enqueue_script('ats-moknah-settings', ATS_MOKNAH_URL . 'assets/js/settings.js', ['jquery'], '1.0', true);
            wp_localize_script('ats-moknah-settings', 'atsmoknahSettings', [
                    'ajaxUrl' => esc_url(admin_url('admin-ajax.php')),
                    'nonce' => wp_create_nonce('atsmoknah_settings_nonce')
            ]);
            $settings_inline_js = <<<'JS'
jQuery(document).ready(function($){
    $('#ats-settings-voice-select').on('change', function(){
        const sample = $(this).find(':selected').data('sample');
        const audioEl = $('#ats-settings-sample-audio');
        if (sample) {
            if (audioEl.length) {
                audioEl.attr('src', sample);
            } else {
                $(this).parent().append('<div class="ats-audio-wrapper" style="margin-top: 12px;"><audio id="ats-settings-sample-audio" controls src="' + sample + '"></audio></div>');
            }
        }
    });
});
JS;
            wp_add_inline_script('ats-moknah-settings', $settings_inline_js);
            return;
        }

        if ($hook === 'post.php' || $hook === 'post-new.php') {
            wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], '1.0');
            wp_enqueue_script(
                    'ats-moknah-admin',
                    ATS_MOKNAH_URL . 'assets/js/admin.js',
                    ['jquery', 'wp-i18n'],
                    '1.0',
                    true
            );
            wp_set_script_translations(
                    'ats-moknah-admin',
                    'ats-moknah-article-to-speech',
                    ATS_MOKNAH_PATH . 'languages'
            );
            wp_localize_script('ats-moknah-admin', 'atsmoknahAdmin', [
                    'ajaxUrl' => esc_url(admin_url('admin-ajax.php')),
                    'nonce' => wp_create_nonce('atsmoknah_ajax'),
                    'voices' => self::getVoices(),
                    'errors' => self::$errors
            ]);
        }
    }

    public static function renderPlayerPreviewPageLegacy()
    {
        $template_path = ATS_MOKNAH_PATH . 'templates/mk-mp-player-template.html';
        $template = file_exists($template_path) ? (string)file_get_contents($template_path) : '';

        if ($template !== '') {
            $template = str_replace('{{audio_url}}', '', $template);
            $template = str_replace('{{listen_to_article}}', esc_html__('Listen to the article', 'ats-moknah-article-to-speech'), $template);
            $template = wp_kses($template, self::allowedPlayerHtml());
        }

        $preview_url = add_query_arg([
                'ats_moknah_theme_preview' => '1',
                '_wpnonce' => wp_create_nonce('ats_moknah_theme_preview')
        ], home_url('/'));
        $published_preset_name = sanitize_text_field((string)get_option('ats_moknah_published_player_preset_name', ''));
        $published_preset_payload = get_option('ats_moknah_published_player_preset', []);
        if (!is_array($published_preset_payload)) {
            $published_preset_payload = [];
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Player Design', 'ats-moknah-article-to-speech'); ?></h1>
            <p class="description"><?php esc_html_e('Customize player text, colors, states, and icons with a live preview.', 'ats-moknah-article-to-speech'); ?></p>
            <div id="ats-design-toast" class="ats-design-toast" role="status" aria-live="polite"></div>
            <div id="ats-overwrite-modal" class="ats-overwrite-modal" hidden>
                <div class="ats-overwrite-dialog" role="dialog" aria-modal="true" aria-labelledby="ats-overwrite-title">
                    <h3 id="ats-overwrite-title"><?php esc_html_e('Overwrite preset?', 'ats-moknah-article-to-speech'); ?></h3>
                    <p id="ats-overwrite-message"></p>
                    <div class="ats-overwrite-actions">
                        <button type="button" class="button"
                                id="ats-overwrite-cancel"><?php esc_html_e('Cancel', 'ats-moknah-article-to-speech'); ?></button>
                        <button type="button" class="button button-primary"
                                id="ats-overwrite-confirm"><?php esc_html_e('Overwrite', 'ats-moknah-article-to-speech'); ?></button>
                    </div>
                </div>
            </div>
            <div id="ats-delete-modal" class="ats-overwrite-modal" hidden>
                <div class="ats-overwrite-dialog" role="dialog" aria-modal="true" aria-labelledby="ats-delete-title">
                    <h3 id="ats-delete-title"><?php esc_html_e('Delete preset?', 'ats-moknah-article-to-speech'); ?></h3>
                    <p id="ats-delete-message"></p>
                    <div class="ats-overwrite-actions">
                        <button type="button" class="button"
                                id="ats-delete-cancel"><?php esc_html_e('Cancel', 'ats-moknah-article-to-speech'); ?></button>
                        <button type="button" class="button button-primary"
                                id="ats-delete-confirm"><?php esc_html_e('Delete', 'ats-moknah-article-to-speech'); ?></button>
                    </div>
                </div>
            </div>

            <style>
                .ats-player-preview-layout {
                    display: grid;
                    grid-template-columns: minmax(520px, 1fr) minmax(420px, 1fr);
                    gap: 24px;
                    align-items: start;
                    margin-top: 16px;
                }

                .ats-player-preview-layout.is-preview-fullscreen {
                    grid-template-columns: 1fr;
                }

                .ats-player-preview-layout.is-preview-fullscreen #ats-design-controls-panel {
                    display: none;
                }

                .ats-player-preview-layout.is-preview-fullscreen .ats-player-preview-iframe {
                    min-height: calc(100vh - 210px);
                }

                .ats-player-preview-layout:not(.is-preview-fullscreen) #ats-live-preview-panel {
                    position: sticky;
                    top: 52px;
                    align-self: start;
                }

                .ats-panel {
                    background: #fff;
                    border: 1px solid #dcdcde;
                    border-radius: 10px;
                    padding: 16px;
                }

                .ats-panel h2 {
                    margin-top: 0;
                    margin-bottom: 10px;
                }

                .ats-section {
                    border-top: 1px solid #f0f0f1;
                    padding-top: 14px;
                    margin-top: 14px;
                }

                .ats-section:first-of-type {
                    border-top: 0;
                    padding-top: 0;
                    margin-top: 0;
                }

                .ats-section h3 {
                    margin: 0 0 10px;
                    font-size: 14px;
                }

                .ats-field-grid {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 10px 12px;
                }

                .ats-field-grid label {
                    display: flex;
                    flex-direction: column;
                    gap: 6px;
                    font-weight: 600;
                    font-size: 12px;
                    color: #1d2327;
                }

                .ats-field-grid input[type="text"],
                .ats-field-grid select {
                    min-height: 34px;
                }

                .ats-presets-row {
                    display: grid;
                    grid-template-columns: 1fr auto;
                    gap: 8px;
                    margin-top: 8px;
                }

                .ats-presets-actions {
                    display: flex;
                    gap: 8px;
                    flex-wrap: wrap;
                    margin-top: 8px;
                    align-items: center;
                }

                .ats-presets-actions #ats-preset-list {
                    min-width: 220px;
                }

                .ats-published-badge {
                    display: inline-flex;
                    align-items: center;
                    padding: 2px 8px;
                    border-radius: 999px;
                    font-size: 11px;
                    line-height: 1.6;
                    font-weight: 600;
                    background: #dff3e2;
                    color: #006a20;
                    border: 1px solid #98d4a3;
                }

                .ats-published-badge[hidden] {
                    display: none !important;
                }

                .ats-player-preview-viewport {
                    margin: 0 auto;
                    transition: width .2s ease;
                }

                .ats-player-preview-viewport.is-desktop {
                    width: 100%;
                    max-width: 1180px;
                }

                .ats-player-preview-viewport.is-mobile {
                    width: 390px;
                    max-width: 100%;
                }

                .ats-player-preview-iframe {
                    width: 100%;
                    min-height: 65vh;
                    border: 1px solid #dcdcde;
                    border-radius: 8px;
                    background: #fff;
                }

                .ats-preview-device-group {
                    display: flex;
                    gap: 6px;
                    align-items: center;
                }

                .ats-preview-device-btn {
                    min-width: 74px;
                    height: 36px;
                    padding: 0 12px;
                    border-radius: 10px;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    border-color: #c3c4c7;
                    background: #fff;
                }

                .ats-preview-device-btn:hover {
                    border-color: #2271b1;
                    color: #2271b1;
                }

                .ats-preview-device-btn.is-active {
                    background: #2271b1;
                    border-color: #2271b1;
                    color: #fff;
                    box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .1);
                }

                .ats-preview-width-row {
                    margin-top: 0;
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    flex-wrap: nowrap;
                }

                .ats-preview-width-row label {
                    font-weight: 600;
                    font-size: 12px;
                    color: #1d2327;
                }

                .ats-preview-width-row input[type="range"] {
                    width: 170px;
                }

                .ats-preview-width-row input[type="number"] {
                    width: 92px;
                }

                .ats-live-preview-header {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                    flex-wrap: wrap;
                }

                .ats-live-preview-header h2 {
                    margin: 0;
                }

                .ats-live-preview-toolbar {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    flex-wrap: wrap;
                    width: 100%;
                    box-sizing: border-box;
                    background: #f6f7f7;
                    border: 1px solid #dcdcde;
                    border-radius: 10px;
                    padding: 8px;
                }

                .ats-undock-btn {
                    padding: 6px 12px;
                    border-radius: 8px;
                    min-height: 36px;
                }

                .ats-muted-note {
                    color: #646970;
                    font-size: 12px;
                    margin: 6px 0 0;
                }

                .ats-design-toast {
                    position: fixed;
                    right: 24px;
                    bottom: 24px;
                    z-index: 99999;
                    min-width: 220px;
                    max-width: 420px;
                    padding: 10px 12px;
                    border-radius: 8px;
                    color: #fff;
                    background: #2271b1;
                    box-shadow: 0 8px 24px rgba(0, 0, 0, .2);
                    opacity: 0;
                    pointer-events: none;
                    transform: translateY(8px);
                    transition: opacity .2s ease, transform .2s ease;
                    font-size: 13px;
                }

                .ats-design-toast.is-show {
                    opacity: 1;
                    transform: translateY(0);
                }

                .ats-design-toast.is-success {
                    background: #008a20;
                }

                .ats-design-toast.is-error {
                    background: #d63638;
                }

                .ats-overwrite-modal {
                    position: fixed;
                    inset: 0;
                    z-index: 100000;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 16px;
                    background: rgba(0, 0, 0, 0.45);
                }

                .ats-overwrite-modal[hidden] {
                    display: none !important;
                }

                .ats-overwrite-dialog {
                    width: 100%;
                    max-width: 420px;
                    background: #fff;
                    border: 1px solid #dcdcde;
                    border-radius: 12px;
                    padding: 18px;
                    box-shadow: 0 16px 36px rgba(0, 0, 0, .24);
                }

                .ats-overwrite-dialog h3 {
                    margin: 0 0 8px;
                    font-size: 18px;
                }

                .ats-overwrite-dialog p {
                    margin: 0;
                    color: #3c434a;
                }

                .ats-overwrite-actions {
                    margin-top: 16px;
                    display: flex;
                    justify-content: flex-end;
                    gap: 8px;
                }

                .ats-bg-image-tools {
                    display: flex;
                    gap: 8px;
                    flex-wrap: wrap;
                    align-items: center;
                }

                .ats-bg-image-tools input[type="text"] {
                    flex: 1;
                    min-width: 240px;
                }

                .ats-bg-image-preview {
                    margin-top: 8px;
                    max-width: 180px;
                    border-radius: 8px;
                    border: 1px solid #dcdcde;
                }

                .ats-bg-image-group {
                    grid-column: 1 / -1;
                }

                .ats-bg-image-group[hidden] {
                    display: none !important;
                }

                .ats-accordion {
                    border: 1px solid #dcdcde;
                    border-radius: 10px;
                    background: #fff;
                    margin-top: 10px;
                    overflow: hidden;
                }

                .ats-accordion:first-of-type {
                    margin-top: 0;
                }

                .ats-accordion > summary {
                    list-style: none;
                    cursor: pointer;
                    padding: 11px 14px;
                    font-weight: 600;
                    font-size: 13px;
                    color: #1d2327;
                    background: #f6f7f7;
                    border-bottom: 1px solid transparent;
                    user-select: none;
                    display: flex;
                    align-items: center;
                    gap: 7px;
                }

                .ats-accordion > summary .ats-summary-icon {
                    font-size: 15px;
                    line-height: 1;
                    opacity: .75;
                }

                .ats-accordion > summary .ats-summary-chevron {
                    margin-left: auto;
                    font-size: 11px;
                    opacity: .45;
                    transition: transform .15s;
                }

                .ats-accordion[open] > summary .ats-summary-chevron {
                    transform: rotate(180deg);
                }

                .ats-accordion[open] > summary {
                    border-bottom-color: #e2e4e7;
                }

                .ats-accordion > summary::-webkit-details-marker {
                    display: none;
                }

                .ats-accordion-content {
                    padding: 14px;
                }

                .ats-subgroup {
                    margin-top: 14px;
                }

                .ats-subgroup:first-child {
                    margin-top: 0;
                }

                .ats-subgroup h4 {
                    margin: 0 0 8px;
                    font-size: 12px;
                    font-weight: 700;
                    text-transform: uppercase;
                    letter-spacing: .04em;
                    color: #646970;
                }

                .ats-help {
                    margin: 0 0 10px;
                    color: #646970;
                    font-size: 12px;
                }

                /* Dual-palette layout */
                .ats-palette-grid {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 12px;
                }

                .ats-palette-col {
                    background: #f9f9f9;
                    border: 1px solid #e2e4e7;
                    border-radius: 8px;
                    padding: 10px 12px;
                }

                .ats-palette-col h4 {
                    margin: 0 0 10px;
                    font-size: 12px;
                    font-weight: 700;
                    text-transform: uppercase;
                    letter-spacing: .04em;
                }

                .ats-palette-col.is-dark h4 {
                    color: #3c434a;
                }

                .ats-palette-col.is-light h4 {
                    color: #646970;
                }

                .ats-palette-col .ats-field-grid {
                    grid-template-columns: 1fr;
                    gap: 8px;
                }

                @media (max-width: 900px) {
                    .ats-palette-grid {
                        grid-template-columns: 1fr;
                    }
                }
            </style>

            <div class="ats-player-preview-layout" id="ats-player-preview-layout">
                <div class="ats-panel" id="ats-design-controls-panel">
                    <h2 style="margin-top:0;margin-bottom:14px;"><?php esc_html_e('Design Controls', 'ats-moknah-article-to-speech'); ?></h2>

                    <!-- 1. PRESETS -->
                    <details class="ats-accordion" open>
                        <summary><span
                                    class="ats-summary-icon">💾</span><?php esc_html_e('Presets', 'ats-moknah-article-to-speech'); ?>
                            <span class="ats-summary-chevron">▼</span></summary>
                        <div class="ats-accordion-content">
                            <div class="ats-presets-row">
                                <input type="text" id="ats-preset-name"
                                       placeholder="<?php esc_attr_e('Preset name…', 'ats-moknah-article-to-speech'); ?>">
                                <button type="button" class="button"
                                        id="ats-preset-save"><?php esc_html_e('Save', 'ats-moknah-article-to-speech'); ?></button>
                            </div>
                            <div class="ats-presets-actions">
                                <select id="ats-preset-list">
                                    <option value=""><?php esc_html_e('Select a preset…', 'ats-moknah-article-to-speech'); ?></option>
                                </select>
                                <span id="ats-published-badge" class="ats-published-badge"
                                      hidden><?php esc_html_e('Published', 'ats-moknah-article-to-speech'); ?></span>
                                <button type="button" class="button button-primary"
                                        id="ats-preset-publish"><?php esc_html_e('Publish', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="button"
                                        id="ats-preset-delete"><?php esc_html_e('Delete', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="button"
                                        id="ats-preset-export"><?php esc_html_e('Export', 'ats-moknah-article-to-speech'); ?></button>
                                <label class="button"
                                       for="ats-preset-import"><?php esc_html_e('Import', 'ats-moknah-article-to-speech'); ?></label>
                                <input type="file" id="ats-preset-import" accept="application/json"
                                       style="display:none;">
                            </div>
                        </div>
                    </details>

                    <!-- 2. APPEARANCE: Colors + Background Image -->
                    <details class="ats-accordion" open>
                        <summary><span
                                    class="ats-summary-icon">🎨</span><?php esc_html_e('Appearance', 'ats-moknah-article-to-speech'); ?>
                            <span class="ats-summary-chevron">▼</span></summary>
                        <div class="ats-accordion-content">

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Player Colors', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-palette-grid">
                                    <div class="ats-palette-col is-dark">
                                        <h4>🌑 <?php esc_html_e('Dark Theme', 'ats-moknah-article-to-speech'); ?></h4>
                                        <div class="ats-field-grid">
                                            <label><?php esc_html_e('Background', 'ats-moknah-article-to-speech'); ?>
                                                <input type="color" id="ats-design-bg-dark" value="#000000"></label>
                                            <label><?php esc_html_e('Accent', 'ats-moknah-article-to-speech'); ?><input
                                                        type="color" id="ats-design-accent-dark"
                                                        value="#ea8606"></label>
                                            <label><?php esc_html_e('Text', 'ats-moknah-article-to-speech'); ?><input
                                                        type="color" id="ats-design-text-dark" value="#ffffff"></label>
                                        </div>
                                    </div>
                                    <div class="ats-palette-col is-light">
                                        <h4>☀️ <?php esc_html_e('Light Theme', 'ats-moknah-article-to-speech'); ?></h4>
                                        <div class="ats-field-grid">
                                            <label><?php esc_html_e('Background', 'ats-moknah-article-to-speech'); ?>
                                                <input type="color" id="ats-design-bg-light" value="#ffffff"></label>
                                            <label><?php esc_html_e('Accent', 'ats-moknah-article-to-speech'); ?><input
                                                        type="color" id="ats-design-accent-light"
                                                        value="#ea8606"></label>
                                            <label><?php esc_html_e('Text', 'ats-moknah-article-to-speech'); ?><input
                                                        type="color" id="ats-design-text-light" value="#000000"></label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Background Image', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-field-grid">
                                    <label><?php esc_html_e('Enable Background Image', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-bg-image-enabled">
                                            <option value="1"><?php esc_html_e('Yes', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('No', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Image Mode', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-bg-image-use-same">
                                            <option value="1"><?php esc_html_e('Same for both themes', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Separate per theme', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Show Above Width (px)', 'ats-moknah-article-to-speech'); ?>
                                        <input type="number" id="ats-bg-image-min-width" min="0" max="2000" step="1"
                                               value="712"></label>
                                </div>
                                <div class="ats-bg-image-group" style="margin-top:10px;">
                                    <label><?php esc_html_e('Dark Theme Image', 'ats-moknah-article-to-speech'); ?></label>
                                    <div class="ats-bg-image-tools">
                                        <input type="text" id="ats-bg-image-dark-url"
                                               placeholder="<?php esc_attr_e('No image set', 'ats-moknah-article-to-speech'); ?>"
                                               readonly>
                                        <button type="button" class="button"
                                                id="ats-bg-image-dark-pick"><?php esc_html_e('Pick', 'ats-moknah-article-to-speech'); ?></button>
                                        <button type="button" class="button"
                                                id="ats-bg-image-dark-clear"><?php esc_html_e('Clear', 'ats-moknah-article-to-speech'); ?></button>
                                    </div>
                                    <img id="ats-bg-image-dark-preview" class="ats-bg-image-preview" alt="" hidden>
                                </div>
                                <div class="ats-bg-image-group" id="ats-bg-image-light-group" style="margin-top:10px;">
                                    <label><?php esc_html_e('Light Theme Image', 'ats-moknah-article-to-speech'); ?></label>
                                    <div class="ats-bg-image-tools">
                                        <input type="text" id="ats-bg-image-light-url"
                                               placeholder="<?php esc_attr_e('No image set', 'ats-moknah-article-to-speech'); ?>"
                                               readonly>
                                        <button type="button" class="button"
                                                id="ats-bg-image-light-pick"><?php esc_html_e('Pick', 'ats-moknah-article-to-speech'); ?></button>
                                        <button type="button" class="button"
                                                id="ats-bg-image-light-clear"><?php esc_html_e('Clear', 'ats-moknah-article-to-speech'); ?></button>
                                    </div>
                                    <img id="ats-bg-image-light-preview" class="ats-bg-image-preview" alt="" hidden>
                                </div>
                            </div>

                        </div>
                    </details>

                    <!-- 3. PLAYER SETTINGS: Defaults + Visible Controls -->
                    <details class="ats-accordion" open>
                        <summary><span
                                    class="ats-summary-icon">⚙️</span><?php esc_html_e('Player Settings', 'ats-moknah-article-to-speech'); ?>
                            <span class="ats-summary-chevron">▼</span></summary>
                        <div class="ats-accordion-content">

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Defaults', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-field-grid">
                                    <label style="grid-column:1/-1"><?php esc_html_e('Audio Message', 'ats-moknah-article-to-speech'); ?>
                                        <input type="text" id="ats-design-message"
                                               value="<?php echo esc_attr__('Listen to the article', 'ats-moknah-article-to-speech'); ?>"></label>
                                    <label><?php esc_html_e('Default Theme', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-default-theme">
                                            <option value="dark"><?php esc_html_e('Dark', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="light"><?php esc_html_e('Light', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Default Speed', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-default-speed">
                                            <option value="0.5">0.5×</option>
                                            <option value="0.75">0.75×</option>
                                            <option value="1" selected>1×</option>
                                            <option value="1.25">1.25×</option>
                                            <option value="1.5">1.5×</option>
                                            <option value="1.75">1.75×</option>
                                            <option value="2">2×</option>
                                        </select></label>
                                    <label><?php esc_html_e('Default Pin', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-default-pin">
                                            <option value="unpinned"><?php esc_html_e('Unpinned', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="pinned"><?php esc_html_e('Pinned', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Default Follow', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-default-follow">
                                            <option value="1"><?php esc_html_e('On', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Off', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                </div>
                            </div>

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Visible Controls', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-field-grid">
                                    <label><?php esc_html_e('Pin Button', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-show-pin">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Follow Button', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-show-follow">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Theme Toggle', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-show-theme">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Speed Control', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-show-speed">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Visualizer', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-visualizer-enabled">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Car Mode Button', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-show-car-mode-toggle">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Floating Button', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-show-floating-stop">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Floating Button Position', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-floating-stop-location">
                                            <option value="bottom-left"><?php esc_html_e('Bottom Left', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="bottom-right"><?php esc_html_e('Bottom Right', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="top-left"><?php esc_html_e('Top Left', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="top-right"><?php esc_html_e('Top Right', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                </div>
                            </div>

                        </div>
                    </details>

                    <!-- 4. CAR MODE -->
                    <details class="ats-accordion">
                        <summary><span
                                    class="ats-summary-icon">🚗</span><?php esc_html_e('Car Mode', 'ats-moknah-article-to-speech'); ?>
                            <span class="ats-summary-chevron">▼</span></summary>
                        <div class="ats-accordion-content">

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Behavior', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-field-grid">
                                    <label><?php esc_html_e('Default Autoplay', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-car-mode-autoplay-default">
                                            <option value="0"><?php esc_html_e('Off', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="1"><?php esc_html_e('On', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Previous / Next', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-car-mode-show-prev-next">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Speed Control', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-car-mode-show-speed">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Autoplay Toggle', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-car-mode-show-autoplay">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Exit Button', 'ats-moknah-article-to-speech'); ?><select
                                                id="ats-car-mode-show-off">
                                            <option value="1"><?php esc_html_e('Show', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Hide', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                </div>
                            </div>

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Colors', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-field-grid">
                                    <label><?php esc_html_e('Overlay', 'ats-moknah-article-to-speech'); ?><input
                                                type="color" id="ats-car-mode-overlay-bg" value="#000000"></label>
                                    <label><?php esc_html_e('Button Background', 'ats-moknah-article-to-speech'); ?>
                                        <input type="color" id="ats-car-mode-button-bg" value="#2e2e2e"></label>
                                    <label><?php esc_html_e('Button Text', 'ats-moknah-article-to-speech'); ?><input
                                                type="color" id="ats-car-mode-button-text" value="#ffffff"></label>
                                    <label><?php esc_html_e('Button Border', 'ats-moknah-article-to-speech'); ?><input
                                                type="color" id="ats-car-mode-button-border" value="#ffffff"></label>
                                    <label><?php esc_html_e('Play Button Background', 'ats-moknah-article-to-speech'); ?>
                                        <input type="color" id="ats-car-mode-main-button-bg" value="#ea8606"></label>
                                    <label><?php esc_html_e('Play Button Text', 'ats-moknah-article-to-speech'); ?>
                                        <input type="color" id="ats-car-mode-main-button-text" value="#ffffff"></label>
                                </div>
                            </div>

                        </div>
                    </details>

                    <!-- 5. ICONS (Advanced) -->
                    <details class="ats-accordion">
                        <summary><span
                                    class="ats-summary-icon">✏️</span><?php esc_html_e('Icons', 'ats-moknah-article-to-speech'); ?>
                            <span class="ats-summary-chevron">▼</span></summary>
                        <div class="ats-accordion-content">
                            <p class="ats-help"><?php esc_html_e('Font Awesome class names for each player icon (e.g. fas fa-play).', 'ats-moknah-article-to-speech'); ?></p>
                            <div class="ats-field-grid">
                                <label><?php esc_html_e('Play', 'ats-moknah-article-to-speech'); ?><input type="text"
                                                                                                          id="ats-icon-play"
                                                                                                          value="fas fa-play"></label>
                                <label><?php esc_html_e('Pause', 'ats-moknah-article-to-speech'); ?><input type="text"
                                                                                                           id="ats-icon-pause"
                                                                                                           value="fas fa-pause"></label>
                                <label><?php esc_html_e('Volume', 'ats-moknah-article-to-speech'); ?><input type="text"
                                                                                                            id="ats-icon-volume"
                                                                                                            value="fas fa-volume-up"></label>
                                <label><?php esc_html_e('Pin', 'ats-moknah-article-to-speech'); ?><input type="text"
                                                                                                         id="ats-icon-pin"
                                                                                                         value="fas fa-thumbtack"></label>
                                <label><?php esc_html_e('Follow', 'ats-moknah-article-to-speech'); ?><input type="text"
                                                                                                            id="ats-icon-follow"
                                                                                                            value="fas fa-highlighter"></label>
                                <label><?php esc_html_e('Theme', 'ats-moknah-article-to-speech'); ?><input type="text"
                                                                                                           id="ats-icon-theme"
                                                                                                           value="fas fa-moon"></label>
                            </div>
                        </div>
                    </details>
                </div>

                <div class="ats-panel" id="ats-live-preview-panel">
                    <div class="ats-live-preview-header">
                        <h2><?php esc_html_e('Live Preview', 'ats-moknah-article-to-speech'); ?></h2>
                        <div class="ats-live-preview-toolbar">
                            <div class="ats-preview-device-group"
                                 aria-label="<?php esc_attr_e('Preview Device', 'ats-moknah-article-to-speech'); ?>">
                                <button type="button" class="button button-secondary ats-preview-device-btn is-active"
                                        data-device="desktop"><?php esc_html_e('Desktop', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="button button-secondary ats-preview-device-btn"
                                        data-device="mobile"><?php esc_html_e('Mobile', 'ats-moknah-article-to-speech'); ?></button>
                            </div>
                            <div class="ats-preview-width-row">
                                <label for="ats-preview-width"><?php esc_html_e('Width', 'ats-moknah-article-to-speech'); ?></label>
                                <input type="range" id="ats-preview-width" min="280" max="1400" step="1" value="1180">
                                <input type="number" id="ats-preview-width-number" min="280" max="1400" step="1"
                                       value="1180">
                            </div>
                            <button type="button" class="button ats-undock-btn"
                                    id="ats-preview-undock"><?php esc_html_e('Fullscreen', 'ats-moknah-article-to-speech'); ?></button>
                        </div>
                    </div>
                    <div id="ats-player-preview-viewport" class="ats-player-preview-viewport is-desktop">
                        <?php if ($template !== ''): ?>
                            <iframe id="ats-player-preview-iframe" class="ats-player-preview-iframe"
                                    title="<?php esc_attr_e('Audio Player Preview Frame', 'ats-moknah-article-to-speech'); ?>"
                                    src="<?php echo esc_url($preview_url); ?>"></iframe>
                        <?php else: ?>
                            <div class="notice notice-error">
                                <p><?php esc_html_e('Player template not found.', 'ats-moknah-article-to-speech'); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <script>
				(function () {
					var viewport = document.getElementById('ats-player-preview-viewport');
					var previewLayout = document.getElementById('ats-player-preview-layout');
					var livePreviewPanel = document.getElementById('ats-live-preview-panel');
					var undockButton = document.getElementById('ats-preview-undock');
					var previewWidthRange = document.getElementById('ats-preview-width');
					var previewWidthNumber = document.getElementById('ats-preview-width-number');
					var iframe = document.getElementById('ats-player-preview-iframe');
					var toast = document.getElementById('ats-design-toast');
					var overwriteModal = document.getElementById('ats-overwrite-modal');
					var overwriteMessage = document.getElementById('ats-overwrite-message');
					var overwriteCancel = document.getElementById('ats-overwrite-cancel');
					var overwriteConfirm = document.getElementById('ats-overwrite-confirm');
					var deleteModal = document.getElementById('ats-delete-modal');
					var deleteMessage = document.getElementById('ats-delete-message');
					var deleteCancel = document.getElementById('ats-delete-cancel');
					var deleteConfirm = document.getElementById('ats-delete-confirm');
					var bgImageUseSameSelect = document.getElementById('ats-bg-image-use-same');
					var bgImageDarkUrlInput = document.getElementById('ats-bg-image-dark-url');
					var bgImageDarkPickButton = document.getElementById('ats-bg-image-dark-pick');
					var bgImageDarkClearButton = document.getElementById('ats-bg-image-dark-clear');
					var bgImageDarkPreview = document.getElementById('ats-bg-image-dark-preview');
					var bgImageLightGroup = document.getElementById('ats-bg-image-light-group');
					var bgImageLightUrlInput = document.getElementById('ats-bg-image-light-url');
					var bgImageLightPickButton = document.getElementById('ats-bg-image-light-pick');
					var bgImageLightClearButton = document.getElementById('ats-bg-image-light-clear');
					var bgImageLightPreview = document.getElementById('ats-bg-image-light-preview');
					var buttons = document.querySelectorAll('.ats-preview-device-btn');
					var publishAjaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
					var publishNonce = <?php echo wp_json_encode(wp_create_nonce('atsmoknah_player_design')); ?>;
					var publishedPresetName = <?php echo wp_json_encode($published_preset_name); ?>;
					var publishedPresetPayload = <?php echo wp_json_encode($published_preset_payload); ?>;
					var publishedBadgeText = <?php echo wp_json_encode(__('Published', 'ats-moknah-article-to-speech')); ?>;
					var atsDesignI18n = <?php echo wp_json_encode([
                            'listenToArticle' => __('Listen to the article', 'ats-moknah-article-to-speech'),
                            'selectPreset' => __('Select preset', 'ats-moknah-article-to-speech'),
                            'builtInSuffix' => __('(Built-in)', 'ats-moknah-article-to-speech'),
                            'overwritePresetMessage' => __('A preset named "%s" already exists. Do you want to overwrite it?', 'ats-moknah-article-to-speech'),
                            'deletePresetMessage' => __('Delete preset "%s"? This action cannot be undone.', 'ats-moknah-article-to-speech'),
                            'presetOverwritten' => __('Preset overwritten.', 'ats-moknah-article-to-speech'),
                            'presetSaved' => __('Preset saved.', 'ats-moknah-article-to-speech'),
                            'presetNotFound' => __('Preset not found.', 'ats-moknah-article-to-speech'),
                            'presetLoaded' => __('Preset loaded.', 'ats-moknah-article-to-speech'),
                            'mediaLibraryUnavailable' => __('Media library is not available.', 'ats-moknah-article-to-speech'),
                            'mediaSelectBackgroundTitle' => __('Select background image', 'ats-moknah-article-to-speech'),
                            'mediaUseImageButton' => __('Use this image', 'ats-moknah-article-to-speech'),
                            'enterPresetName' => __('Please enter a preset name.', 'ats-moknah-article-to-speech'),
                            'builtInPresetNamesReserved' => __('Built-in preset names are reserved.', 'ats-moknah-article-to-speech'),
                            'presetDeleted' => __('Preset deleted.', 'ats-moknah-article-to-speech'),
                            'selectPresetFirst' => __('Please select a preset first.', 'ats-moknah-article-to-speech'),
                            'builtInCannotDelete' => __('Built-in presets cannot be deleted.', 'ats-moknah-article-to-speech'),
                            'publishedCannotDelete' => __('Published preset cannot be deleted. Publish another preset first.', 'ats-moknah-article-to-speech'),
                            'presetExported' => __('Preset exported.', 'ats-moknah-article-to-speech'),
                            'presetImported' => __('Preset imported.', 'ats-moknah-article-to-speech'),
                            'invalidPresetFile' => __('Invalid preset file.', 'ats-moknah-article-to-speech'),
                            'publishedPresetOverwriteDenied' => __('The published preset cannot be overwritten. Publish a different preset first.', 'ats-moknah-article-to-speech'),
                            'failedToPublishPreset' => __('Failed to publish preset.', 'ats-moknah-article-to-speech'),
                            'presetPublishedSuccessfully' => __('Preset published successfully.', 'ats-moknah-article-to-speech'),
                            'presetLabelAuroraMint' => __('Aurora Mint', 'ats-moknah-article-to-speech'),
                            'presetLabelRoyalAmethyst' => __('Royal Amethyst', 'ats-moknah-article-to-speech'),
                            'presetLabelOceanTeal' => __('Ocean Teal', 'ats-moknah-article-to-speech'),
                            'presetLabelSunsetEmber' => __('Sunset Ember', 'ats-moknah-article-to-speech'),
                            'presetLabelCharcoalLime' => __('Charcoal Lime', 'ats-moknah-article-to-speech'),
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
					var currentPublishedPresetName = (publishedPresetName || '').trim();
					var currentPublishedPresetPayload = (publishedPresetPayload && typeof publishedPresetPayload === 'object') ? publishedPresetPayload : {};
					var publishedBadge = document.getElementById('ats-published-badge');
					var defaultBackgroundImageUrl = '';
					if (!viewport || !buttons.length) return;
					var isPreviewFullscreen = false;

					var toastTimer = null;

					function formatI18n(template, value) {
						return String(template || '').replace('%s', value);
					}

					function showToast(message, type) {
						if (!toast) return;
						toast.classList.remove('is-success', 'is-error', 'is-show');
						toast.textContent = message;
						toast.classList.add(type === 'error' ? 'is-error' : 'is-success');
						toast.classList.add('is-show');
						if (toastTimer) {
							clearTimeout(toastTimer);
						}
						toastTimer = setTimeout(function () {
							toast.classList.remove('is-show');
						}, 2400);
					}

					var pendingOverwriteName = '';

					function hideOverwriteModal() {
						if (!overwriteModal) return;
						overwriteModal.setAttribute('hidden', 'hidden');
						pendingOverwriteName = '';
					}

					function showOverwriteModal(name) {
						if (!overwriteModal || !overwriteMessage) {
							return;
						}
						pendingOverwriteName = name;
						overwriteMessage.textContent = formatI18n(atsDesignI18n.overwritePresetMessage, name);
						overwriteModal.removeAttribute('hidden');
					}

					var pendingDeleteName = '';

					function hideDeleteModal() {
						if (!deleteModal) return;
						deleteModal.setAttribute('hidden', 'hidden');
						pendingDeleteName = '';
					}

					function showDeleteModal(name) {
						if (!deleteModal || !deleteMessage) {
							return;
						}
						pendingDeleteName = name;
						deleteMessage.textContent = formatI18n(atsDesignI18n.deletePresetMessage, name);
						deleteModal.removeAttribute('hidden');
					}

					function updateBackgroundImagePreview(inputEl, previewEl) {
						if (!previewEl || !inputEl) {
							return;
						}
						var url = (inputEl.value || '').trim();
						if (!url) {
							previewEl.setAttribute('hidden', 'hidden');
							previewEl.removeAttribute('src');
							return;
						}
						previewEl.src = url;
						previewEl.removeAttribute('hidden');
					}

					function updateBackgroundImageModeState() {
						if (!bgImageUseSameSelect || !bgImageLightGroup) {
							return;
						}
						var useSame = bgImageUseSameSelect.value !== '0';
						if (useSame) {
							bgImageLightGroup.setAttribute('hidden', 'hidden');
						} else {
							bgImageLightGroup.removeAttribute('hidden');
						}
					}

					function setDevice(device) {
						viewport.classList.remove('is-desktop', 'is-mobile');
						viewport.classList.add('is-' + device);
						buttons.forEach(function (btn) {
							btn.classList.toggle('is-active', btn.getAttribute('data-device') === device);
						});
						if (device === 'desktop') {
							setPreviewWidth(1180);
						} else {
							setPreviewWidth(390);
						}
					}

					function clampWidth(value) {
						var width = parseInt(value, 10);
						if (!Number.isFinite(width)) {
							return 1180;
						}
						if (width < 280) return 280;
						if (width > 1400) return 1400;
						return width;
					}

					function setPreviewWidth(value) {
						var width = clampWidth(value);
						viewport.style.width = width + 'px';
						viewport.style.maxWidth = '100%';
						if (previewWidthRange) previewWidthRange.value = String(width);
						if (previewWidthNumber) previewWidthNumber.value = String(width);
					}

					function updateUndockButton(isFullscreen) {
						if (!undockButton) {
							return;
						}
						undockButton.textContent = isFullscreen
							? '<?php echo esc_js(__('Exit Fullscreen', 'ats-moknah-article-to-speech')); ?>'
							: '<?php echo esc_js(__('Fullscreen', 'ats-moknah-article-to-speech')); ?>';
					}

					function updatePreviewFullscreenLayout() {
						if (previewLayout) {
							previewLayout.classList.toggle('is-preview-fullscreen', isPreviewFullscreen);
						}
						updateUndockButton(isPreviewFullscreen);
					}

					function setPreviewFullscreen(enabled) {
						isPreviewFullscreen = !!enabled;
						updatePreviewFullscreenLayout();
					}

					function applyDesign() {
						if (!iframe || !iframe.contentDocument) return;
						var doc = iframe.contentDocument;
						var win = iframe.contentWindow;
						var root = doc.getElementById('mk-mp-d1');
						if (!root) return;

						var message = document.getElementById('ats-design-message').value || atsDesignI18n.listenToArticle;
						var darkBg = document.getElementById('ats-design-bg-dark').value || '#000000';
						var darkAccent = document.getElementById('ats-design-accent-dark').value || '#ea8606';
						var darkText = document.getElementById('ats-design-text-dark').value || '#ffffff';
						var lightBg = document.getElementById('ats-design-bg-light').value || '#ffffff';
						var lightAccent = document.getElementById('ats-design-accent-light').value || '#ea8606';
						var lightText = document.getElementById('ats-design-text-light').value || '#000000';
						var playIcon = document.getElementById('ats-icon-play').value || 'fas fa-play';
						var pauseIcon = document.getElementById('ats-icon-pause').value || 'fas fa-pause';
						var volumeIcon = document.getElementById('ats-icon-volume').value || 'fas fa-volume-up';
						var pinIcon = document.getElementById('ats-icon-pin').value || 'fas fa-thumbtack';
						var followIcon = document.getElementById('ats-icon-follow').value || 'fas fa-highlighter';
						var themeIcon = document.getElementById('ats-icon-theme').value || 'fas fa-moon';
						var defaultPin = document.getElementById('ats-default-pin').value || 'unpinned';
						var defaultFollow = document.getElementById('ats-default-follow').value || '1';
						var defaultTheme = document.getElementById('ats-default-theme').value || 'dark';
						var defaultSpeed = document.getElementById('ats-default-speed').value || '1';
						var showPin = document.getElementById('ats-show-pin').value || '1';
						var showFollow = document.getElementById('ats-show-follow').value || '1';
						var showTheme = document.getElementById('ats-show-theme').value || '1';
						var showSpeed = document.getElementById('ats-show-speed').value || '1';
						var showFloatingStop = document.getElementById('ats-show-floating-stop').value || '1';
						var floatingStopLocation = (document.getElementById('ats-floating-stop-location').value || 'bottom-left').toLowerCase();
						if (['bottom-left', 'bottom-right', 'top-left', 'top-right'].indexOf(floatingStopLocation) === -1) {
							floatingStopLocation = 'bottom-left';
						}
						var visualizerEnabled = document.getElementById('ats-visualizer-enabled').value || '1';
						var showCarModeToggle = document.getElementById('ats-show-car-mode-toggle').value || '1';
						var carModeAutoplayDefault = document.getElementById('ats-car-mode-autoplay-default').value || '0';
						var carModeShowPrevNext = document.getElementById('ats-car-mode-show-prev-next').value || '1';
						var carModeShowSpeed = document.getElementById('ats-car-mode-show-speed').value || '1';
						var carModeShowAutoplay = document.getElementById('ats-car-mode-show-autoplay').value || '1';
						var carModeShowOff = document.getElementById('ats-car-mode-show-off').value || '1';
						var carModeOverlayBg = document.getElementById('ats-car-mode-overlay-bg').value || '#000000';
						var carModeButtonBg = document.getElementById('ats-car-mode-button-bg').value || '#2e2e2e';
						var carModeButtonText = document.getElementById('ats-car-mode-button-text').value || '#ffffff';
						var carModeButtonBorder = document.getElementById('ats-car-mode-button-border').value || '#ffffff';
						var carModeMainButtonBg = document.getElementById('ats-car-mode-main-button-bg').value || '#ea8606';
						var carModeMainButtonText = document.getElementById('ats-car-mode-main-button-text').value || '#ffffff';
						var bgImageEnabled = document.getElementById('ats-bg-image-enabled').value || '0';
						var bgImageUseSame = bgImageUseSameSelect ? (bgImageUseSameSelect.value || '1') : '1';
						var bgImageMinWidthInput = document.getElementById('ats-bg-image-min-width');
						var bgImageMinWidth = bgImageMinWidthInput ? parseInt(bgImageMinWidthInput.value || '712', 10) : 712;
						if (!Number.isFinite(bgImageMinWidth) || bgImageMinWidth < 0) {
							bgImageMinWidth = 712;
						}
						var bgImageDarkRaw = bgImageDarkUrlInput ? (bgImageDarkUrlInput.value || '') : '';
						var bgImageLightRaw = bgImageLightUrlInput ? (bgImageLightUrlInput.value || '') : '';
						var bgImageDark = bgImageDarkRaw.trim() || defaultBackgroundImageUrl;
						var bgImageLight = bgImageUseSame === '1'
							? bgImageDark
							: (bgImageLightRaw.trim() || bgImageDark);

						try {
							win.localStorage.setItem('mk_mp_d1_pin_state', defaultPin);
							win.localStorage.setItem('mk_mp_d1_follow_highlighter', defaultFollow);
							win.localStorage.setItem('mk_mp_d1_theme', defaultTheme);
						} catch (e) {
						}

						root.style.setProperty('--mk-mp-d1-bg-dark', darkBg);
						root.style.setProperty('--mk-mp-d1-accent-dark', darkAccent);
						root.style.setProperty('--mk-mp-d1-text-primary-dark', darkText);
						root.style.setProperty('--mk-mp-d1-bg-light', lightBg);
						root.style.setProperty('--mk-mp-d1-accent-light', lightAccent);
						root.style.setProperty('--mk-mp-d1-text-primary-light', lightText);

						var title = doc.querySelector('.mk-mp-d1-title');
						if (title) title.textContent = message;

						root.classList.toggle('mk-mp-pinned', defaultPin === 'pinned');
						root.classList.toggle('mk-mp-unpinned', defaultPin !== 'pinned');
						root.classList.toggle('mk-mp-theme-light', defaultTheme === 'light');
						root.classList.toggle('mk-mp-theme-dark', defaultTheme !== 'light');
						root.classList.toggle('mk-mp-hide-pin', showPin !== '1');
						root.classList.toggle('mk-mp-hide-follow', showFollow !== '1');
						root.classList.toggle('mk-mp-hide-theme', showTheme !== '1');
						root.classList.toggle('mk-mp-hide-speed', showSpeed !== '1');
						root.classList.toggle('mk-mp-hide-floating-stop', showFloatingStop !== '1');
						root.classList.toggle('mk-mp-hide-car-mode-toggle', showCarModeToggle !== '1');
						root.classList.toggle('mk-mp-car-hide-prev-next', carModeShowPrevNext !== '1');
						root.classList.toggle('mk-mp-car-hide-speed', carModeShowSpeed !== '1');
						root.classList.toggle('mk-mp-car-hide-autoplay', carModeShowAutoplay !== '1');
						root.classList.toggle('mk-mp-car-hide-off', carModeShowOff !== '1');
						root.classList.toggle('mk-mp-no-visualizer', visualizerEnabled !== '1');
						root.classList.toggle('mk-mp-no-bg-image', bgImageEnabled !== '1');
						root.classList.remove('mk-mp-floating-stop-bottom-left', 'mk-mp-floating-stop-bottom-right', 'mk-mp-floating-stop-top-left', 'mk-mp-floating-stop-top-right');
						root.classList.add('mk-mp-floating-stop-' + floatingStopLocation);
						root.dataset.bgImageMinWidth = String(bgImageMinWidth);
						root.classList.toggle('mk-mp-bg-below-breakpoint', win.innerWidth < bgImageMinWidth);
						root.style.setProperty('--mk-mp-d1-bg-image-dark', 'url("' + bgImageDark.replace(/"/g, '\\"') + '")');
						root.style.setProperty('--mk-mp-d1-bg-image-light', 'url("' + bgImageLight.replace(/"/g, '\\"') + '")');
						root.style.setProperty('--mk-mp-d1-bg-image', 'url("' + bgImageDark.replace(/"/g, '\\"') + '")');
						root.style.setProperty('--mk-mp-d1-car-overlay-bg', carModeOverlayBg);
						root.style.setProperty('--mk-mp-d1-car-button-bg', carModeButtonBg);
						root.style.setProperty('--mk-mp-d1-car-button-text', carModeButtonText);
						root.style.setProperty('--mk-mp-d1-car-button-border', carModeButtonBorder);
						root.style.setProperty('--mk-mp-d1-car-main-button-bg', carModeMainButtonBg);
						root.style.setProperty('--mk-mp-d1-car-main-button-text', carModeMainButtonText);
						root.style.setProperty('--mk-mp-d1-car-button-radius', '16px');
						root.style.setProperty('--mk-mp-d1-car-button-min-height', '90px');
						root.style.setProperty('--mk-mp-d1-car-main-button-min-height', '180px');
						root.style.setProperty('--mk-mp-d1-car-columns-desktop', '2');
						root.style.setProperty('--mk-mp-d1-car-columns-mobile', '1');
						root.dataset.carModeAutoFullscreen = '1';
						root.dataset.carModeAutoplayDefault = carModeAutoplayDefault;
						root.dataset.carModeRememberAutoplay = '1';
						root.dataset.carModeExitOnEscape = '1';
						root.dataset.carModeExitOnFullscreenExit = '1';

						var followBtn = doc.getElementById('mk-mp-d1-follow-btn');
						if (followBtn) {
							followBtn.classList.toggle('is-active', defaultFollow === '1');
						}

						var playEl = doc.querySelector('#mk-mp-d1-play-pause i');
						if (playEl) playEl.className = playIcon;
						var volEl = doc.querySelector('#mk-mp-d1-volume-icon');
						if (volEl) volEl.className = 'mk-mp-d1-volume-icon ' + volumeIcon;
						var pinEl = doc.querySelector('#mk-mp-d1-pin-toggle i');
						if (pinEl) pinEl.className = pinIcon;
						var followEl = doc.querySelector('#mk-mp-d1-follow-btn i');
						if (followEl) followEl.className = followIcon;
						var themeEl = doc.querySelector('#mk-mp-d1-theme-toggle i');
						if (themeEl) themeEl.className = themeIcon;

						var speedBtn = doc.getElementById('mk-mp-d1-speed-btn');
						var audioEl = doc.getElementById('mk-mp-d1-audio');
						if (speedBtn) speedBtn.textContent = defaultSpeed + '×';
						if (audioEl) audioEl.playbackRate = parseFloat(defaultSpeed);

						win.mkMpD1IconOverrides = win.mkMpD1IconOverrides || {};
						win.mkMpD1IconOverrides.play = playIcon;
						win.mkMpD1IconOverrides.pause = pauseIcon;
						win.mkMpD1IconOverrides.volumeUp = volumeIcon;
						win.mkMpD1IconOverrides.volumeDown = volumeIcon;
						win.mkMpD1IconOverrides.volumeOff = volumeIcon;
						win.mkMpD1IconOverrides.volumeMute = volumeIcon;
						win.mkMpD1IconOverrides.themeDark = themeIcon;
						win.mkMpD1IconOverrides.themeLight = themeIcon;
						win.mkMpD1IconOverrides.followOn = followIcon;
						win.mkMpD1IconOverrides.followOff = followIcon;
					}

					function bindIframePreviewInteractions() {
						if (!iframe || !iframe.contentDocument) {
							return;
						}
						var doc = iframe.contentDocument;
						var themeToggle = doc.getElementById('mk-mp-d1-theme-toggle');
						if (!themeToggle || themeToggle.dataset.atsBound === '1') {
							return;
						}
						themeToggle.dataset.atsBound = '1';
						themeToggle.addEventListener('click', function () {
							// Let iframe runtime toggle classes first, then mirror the state to admin control.
							setTimeout(function () {
								var root = doc.getElementById('mk-mp-d1');
								var themeSelect = document.getElementById('ats-default-theme');
								if (!root || !themeSelect) {
									return;
								}
								themeSelect.value = root.classList.contains('mk-mp-theme-light') ? 'light' : 'dark';
							}, 0);
						});
					}

					var DEFAULT_PRESET_NAME = '__mk_aurora_mint';
					var DEFAULT_PRESET = {
						message: atsDesignI18n.listenToArticle,
						darkBg: '#000000',
						darkAccent: '#ea8606',
						darkText: '#ffffff',
						lightBg: '#ffffff',
						lightAccent: '#ea8606',
						lightText: '#000000',
						defaultPin: 'unpinned',
						defaultFollow: '1',
						defaultTheme: 'dark',
						defaultSpeed: '1',
						showPin: '1',
						showFollow: '1',
						showTheme: '1',
						showSpeed: '1',
						showFloatingStop: '1',
						floatingStopLocation: 'bottom-left',
						visualizerEnabled: '1',
						showCarModeToggle: '1',
						carModeAutoplayDefault: '0',
						carModeShowPrevNext: '1',
						carModeShowSpeed: '1',
						carModeShowAutoplay: '1',
						carModeShowOff: '1',
						carModeOverlayBg: '#000000',
						carModeButtonBg: '#2e2e2e',
						carModeButtonText: '#ffffff',
						carModeButtonBorder: '#ffffff',
						carModeMainButtonBg: '#ea8606',
						carModeMainButtonText: '#ffffff',
						bgImageEnabled: '0',
						bgImageUseSame: '1',
						bgImageDarkUrl: '',
						bgImageLightUrl: '',
						bgImageMinWidth: '712',
						bgImageUrl: '',
						iconPlay: 'fas fa-play',
						iconPause: 'fas fa-pause',
						iconVolume: 'fas fa-volume-up',
						iconPin: 'fas fa-thumbtack',
						iconFollow: 'fas fa-highlighter',
						iconTheme: 'fas fa-moon'
					};

					var BUILTIN_PRESETS = {};
					BUILTIN_PRESETS[DEFAULT_PRESET_NAME] = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#14342f',
						darkAccent: '#4dd4a8',
						darkText: '#f3fffb',
						lightBg: '#effcf6',
						lightAccent: '#1f9e77',
						lightText: '#14342f'
					});
					BUILTIN_PRESETS.__mk_royal_amethyst = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#2e2559',
						darkAccent: '#b18cff',
						darkText: '#f6f2ff',
						lightBg: '#f5f1ff',
						lightAccent: '#6f4ee8',
						lightText: '#2e2559'
					});
					BUILTIN_PRESETS.__mk_ocean_teal = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#0f2a43',
						darkAccent: '#2cc4c9',
						darkText: '#ebf7ff',
						lightBg: '#eef8fb',
						lightAccent: '#0f8f97',
						lightText: '#0f2a43'
					});
					BUILTIN_PRESETS.__mk_sunset_ember = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#3a1f2f',
						darkAccent: '#ff8a5b',
						darkText: '#fff5f1',
						lightBg: '#fff1e9',
						lightAccent: '#e55f2f',
						lightText: '#3a1f2f'
					});
					BUILTIN_PRESETS.__mk_charcoal_lime = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#1f2933',
						darkAccent: '#d5e24a',
						darkText: '#f4f7fa',
						lightBg: '#fafcec',
						lightAccent: '#8da000',
						lightText: '#1f2933'
					});

					var BUILTIN_PRESET_LABELS = {};
					BUILTIN_PRESET_LABELS[DEFAULT_PRESET_NAME] = atsDesignI18n.presetLabelAuroraMint;
					BUILTIN_PRESET_LABELS.__mk_royal_amethyst = atsDesignI18n.presetLabelRoyalAmethyst;
					BUILTIN_PRESET_LABELS.__mk_ocean_teal = atsDesignI18n.presetLabelOceanTeal;
					BUILTIN_PRESET_LABELS.__mk_sunset_ember = atsDesignI18n.presetLabelSunsetEmber;
					BUILTIN_PRESET_LABELS.__mk_charcoal_lime = atsDesignI18n.presetLabelCharcoalLime;

					function isBuiltInPresetName(name) {
						return !!(name && Object.prototype.hasOwnProperty.call(BUILTIN_PRESETS, name));
					}

					function getBuiltInPresetLabel(name) {
						return (BUILTIN_PRESET_LABELS[name] || name) + ' ' + atsDesignI18n.builtInSuffix;
					}

					function collectCurrentPreset() {
						return {
							message: document.getElementById('ats-design-message').value,
							darkBg: document.getElementById('ats-design-bg-dark').value,
							darkAccent: document.getElementById('ats-design-accent-dark').value,
							darkText: document.getElementById('ats-design-text-dark').value,
							lightBg: document.getElementById('ats-design-bg-light').value,
							lightAccent: document.getElementById('ats-design-accent-light').value,
							lightText: document.getElementById('ats-design-text-light').value,
							defaultPin: document.getElementById('ats-default-pin').value,
							defaultFollow: document.getElementById('ats-default-follow').value,
							defaultTheme: document.getElementById('ats-default-theme').value,
							defaultSpeed: document.getElementById('ats-default-speed').value,
							showPin: document.getElementById('ats-show-pin').value,
							showFollow: document.getElementById('ats-show-follow').value,
							showTheme: document.getElementById('ats-show-theme').value,
							showSpeed: document.getElementById('ats-show-speed').value,
							showFloatingStop: document.getElementById('ats-show-floating-stop').value,
							floatingStopLocation: document.getElementById('ats-floating-stop-location').value,
							visualizerEnabled: document.getElementById('ats-visualizer-enabled').value,
							showCarModeToggle: document.getElementById('ats-show-car-mode-toggle').value,
							carModeAutoplayDefault: document.getElementById('ats-car-mode-autoplay-default').value,
							carModeShowPrevNext: document.getElementById('ats-car-mode-show-prev-next').value,
							carModeShowSpeed: document.getElementById('ats-car-mode-show-speed').value,
							carModeShowAutoplay: document.getElementById('ats-car-mode-show-autoplay').value,
							carModeShowOff: document.getElementById('ats-car-mode-show-off').value,
							carModeOverlayBg: document.getElementById('ats-car-mode-overlay-bg').value,
							carModeButtonBg: document.getElementById('ats-car-mode-button-bg').value,
							carModeButtonText: document.getElementById('ats-car-mode-button-text').value,
							carModeButtonBorder: document.getElementById('ats-car-mode-button-border').value,
							carModeMainButtonBg: document.getElementById('ats-car-mode-main-button-bg').value,
							carModeMainButtonText: document.getElementById('ats-car-mode-main-button-text').value,
							bgImageEnabled: document.getElementById('ats-bg-image-enabled').value,
							bgImageUseSame: bgImageUseSameSelect ? bgImageUseSameSelect.value : '1',
							bgImageDarkUrl: bgImageDarkUrlInput ? bgImageDarkUrlInput.value : '',
							bgImageLightUrl: bgImageLightUrlInput ? bgImageLightUrlInput.value : '',
							bgImageMinWidth: document.getElementById('ats-bg-image-min-width').value || '712',
							bgImageUrl: bgImageDarkUrlInput ? bgImageDarkUrlInput.value : '',
							iconPlay: document.getElementById('ats-icon-play').value,
							iconPause: document.getElementById('ats-icon-pause').value,
							iconVolume: document.getElementById('ats-icon-volume').value,
							iconPin: document.getElementById('ats-icon-pin').value,
							iconFollow: document.getElementById('ats-icon-follow').value,
							iconTheme: document.getElementById('ats-icon-theme').value
						};
					}

					function applyPreset(preset) {
						if (!preset) return;
						document.getElementById('ats-design-message').value = preset.message || atsDesignI18n.listenToArticle;
						document.getElementById('ats-design-bg-dark').value = preset.darkBg || '#000000';
						document.getElementById('ats-design-accent-dark').value = preset.darkAccent || '#ea8606';
						document.getElementById('ats-design-text-dark').value = preset.darkText || '#ffffff';
						document.getElementById('ats-design-bg-light').value = preset.lightBg || '#ffffff';
						document.getElementById('ats-design-accent-light').value = preset.lightAccent || '#ea8606';
						document.getElementById('ats-design-text-light').value = preset.lightText || '#000000';
						document.getElementById('ats-default-pin').value = preset.defaultPin || 'unpinned';
						document.getElementById('ats-default-follow').value = preset.defaultFollow || '1';
						document.getElementById('ats-default-theme').value = preset.defaultTheme || 'dark';
						document.getElementById('ats-default-speed').value = preset.defaultSpeed || '1';
						document.getElementById('ats-show-pin').value = (preset.showPin === '0') ? '0' : '1';
						document.getElementById('ats-show-follow').value = (preset.showFollow === '0') ? '0' : '1';
						document.getElementById('ats-show-theme').value = (preset.showTheme === '0') ? '0' : '1';
						document.getElementById('ats-show-speed').value = (preset.showSpeed === '0') ? '0' : '1';
						document.getElementById('ats-show-floating-stop').value = (preset.showFloatingStop === '0') ? '0' : '1';
						var floatingStopLocation = (preset.floatingStopLocation || 'bottom-left').toLowerCase();
						if (['bottom-left', 'bottom-right', 'top-left', 'top-right'].indexOf(floatingStopLocation) === -1) {
							floatingStopLocation = 'bottom-left';
						}
						document.getElementById('ats-floating-stop-location').value = floatingStopLocation;
						document.getElementById('ats-visualizer-enabled').value = (preset.visualizerEnabled === '0') ? '0' : '1';
						document.getElementById('ats-show-car-mode-toggle').value = (preset.showCarModeToggle === '0') ? '0' : '1';
						document.getElementById('ats-car-mode-autoplay-default').value = (preset.carModeAutoplayDefault === '1') ? '1' : '0';
						document.getElementById('ats-car-mode-show-prev-next').value = (preset.carModeShowPrevNext === '0') ? '0' : '1';
						document.getElementById('ats-car-mode-show-speed').value = (preset.carModeShowSpeed === '0') ? '0' : '1';
						document.getElementById('ats-car-mode-show-autoplay').value = (preset.carModeShowAutoplay === '0') ? '0' : '1';
						document.getElementById('ats-car-mode-show-off').value = (preset.carModeShowOff === '0') ? '0' : '1';
						document.getElementById('ats-car-mode-overlay-bg').value = preset.carModeOverlayBg || '#000000';
						document.getElementById('ats-car-mode-button-bg').value = preset.carModeButtonBg || '#2e2e2e';
						document.getElementById('ats-car-mode-button-text').value = preset.carModeButtonText || '#ffffff';
						document.getElementById('ats-car-mode-button-border').value = preset.carModeButtonBorder || '#ffffff';
						document.getElementById('ats-car-mode-main-button-bg').value = preset.carModeMainButtonBg || '#ea8606';
						document.getElementById('ats-car-mode-main-button-text').value = preset.carModeMainButtonText || '#ffffff';
						document.getElementById('ats-bg-image-enabled').value = (preset.bgImageEnabled === '0') ? '0' : '1';
						if (bgImageUseSameSelect) {
							bgImageUseSameSelect.value = (preset.bgImageUseSame === '0') ? '0' : '1';
						}
						var presetDarkImage = preset.bgImageDarkUrl || preset.bgImageUrl || '';
						var presetLightImage = preset.bgImageLightUrl || presetDarkImage;
						document.getElementById('ats-bg-image-min-width').value = preset.bgImageMinWidth || '712';
						if (bgImageDarkUrlInput) {
							bgImageDarkUrlInput.value = presetDarkImage;
						}
						if (bgImageLightUrlInput) {
							bgImageLightUrlInput.value = presetLightImage;
						}
						updateBackgroundImageModeState();
						updateBackgroundImagePreview(bgImageDarkUrlInput, bgImageDarkPreview);
						updateBackgroundImagePreview(bgImageLightUrlInput, bgImageLightPreview);
						document.getElementById('ats-icon-play').value = preset.iconPlay || 'fas fa-play';
						document.getElementById('ats-icon-pause').value = preset.iconPause || 'fas fa-pause';
						document.getElementById('ats-icon-volume').value = preset.iconVolume || 'fas fa-volume-up';
						document.getElementById('ats-icon-pin').value = preset.iconPin || 'fas fa-thumbtack';
						document.getElementById('ats-icon-follow').value = preset.iconFollow || 'fas fa-highlighter';
						document.getElementById('ats-icon-theme').value = preset.iconTheme || 'fas fa-moon';
						applyDesign();
					}

					function getPresets() {
						var presets = {};
						Object.keys(BUILTIN_PRESETS).forEach(function (name) {
							presets[name] = BUILTIN_PRESETS[name];
						});

						try {
							var custom = JSON.parse(localStorage.getItem('ats_moknah_player_design_presets') || '{}');
							Object.keys(custom).forEach(function (name) {
								if (!isBuiltInPresetName(name)) {
									presets[name] = custom[name];
								}
							});
							if (currentPublishedPresetName && currentPublishedPresetName !== DEFAULT_PRESET_NAME && Object.keys(currentPublishedPresetPayload).length && !presets[currentPublishedPresetName]) {
								presets[currentPublishedPresetName] = currentPublishedPresetPayload;
							}
							return presets;
						} catch (e) {
							if (currentPublishedPresetName && currentPublishedPresetName !== DEFAULT_PRESET_NAME && Object.keys(currentPublishedPresetPayload).length && !presets[currentPublishedPresetName]) {
								presets[currentPublishedPresetName] = currentPublishedPresetPayload;
							}
							return presets;
						}
					}

					function setPresets(data) {
						var storable = {};
						Object.keys(data || {}).forEach(function (name) {
							if (!isBuiltInPresetName(name)) {
								storable[name] = data[name];
							}
						});
						localStorage.setItem('ats_moknah_player_design_presets', JSON.stringify(storable));
					}

					function savePresetByName(name, isOverwrite) {
						hideOverwriteModal();
						var presets = getPresets();
						presets[name] = collectCurrentPreset();
						setPresets(presets);
						refreshPresetList();
						document.getElementById('ats-preset-list').value = name;
						updatePresetButtonsState();
						showToast(isOverwrite ? atsDesignI18n.presetOverwritten : atsDesignI18n.presetSaved, 'success');
					}

					function refreshPresetList() {
						var list = document.getElementById('ats-preset-list');
						var current = list.value;
						var presets = getPresets();
						list.innerHTML = '<option value="">' + atsDesignI18n.selectPreset + '</option>';
						Object.keys(BUILTIN_PRESETS).forEach(function (name) {
							var option = document.createElement('option');
							option.value = name;
							option.textContent = getBuiltInPresetLabel(name);
							list.appendChild(option);
						});

						Object.keys(presets).filter(function (name) {
							return !isBuiltInPresetName(name);
						}).sort().forEach(function (name) {
							var option = document.createElement('option');
							option.value = name;
							option.textContent = name;
							list.appendChild(option);
						});
						if (current && presets[current]) {
							list.value = current;
						}
						updatePresetButtonsState();
					}

					function updatePresetButtonsState() {
						var selectedName = document.getElementById('ats-preset-list').value;
						var hasSelection = !!selectedName;
						var isPublishedSelection = !!selectedName && !!currentPublishedPresetName && selectedName === currentPublishedPresetName;
						var isBuiltInSelection = isBuiltInPresetName(selectedName);
						document.getElementById('ats-preset-publish').disabled = !hasSelection;
						document.getElementById('ats-preset-delete').disabled = !hasSelection || isPublishedSelection || isBuiltInSelection;
						document.getElementById('ats-preset-export').disabled = !hasSelection;
						if (publishedBadge) {
							if (isPublishedSelection) {
								publishedBadge.textContent = publishedBadgeText;
								publishedBadge.removeAttribute('hidden');
							} else {
								publishedBadge.setAttribute('hidden', 'hidden');
							}
						}
					}

					function loadPresetByName(name, options) {
						options = options || {};
						if (!name) {
							return;
						}
						var presets = getPresets();
						if (!presets[name]) {
							showToast(atsDesignI18n.presetNotFound, 'error');
							return;
						}
						applyPreset(presets[name]);
						document.getElementById('ats-preset-list').value = name;
						if (!isBuiltInPresetName(name)) {
							document.getElementById('ats-preset-name').value = name;
						}
						updatePresetButtonsState();
						if (!options.silent) {
							showToast(atsDesignI18n.presetLoaded, 'success');
						}
					}

					buttons.forEach(function (btn) {
						btn.addEventListener('click', function () {
							setDevice(btn.getAttribute('data-device'));
						});
					});

					if (previewWidthRange) {
						previewWidthRange.addEventListener('input', function () {
							setPreviewWidth(previewWidthRange.value);
						});
					}
					if (previewWidthNumber) {
						previewWidthNumber.addEventListener('input', function () {
							setPreviewWidth(previewWidthNumber.value);
						});
						previewWidthNumber.addEventListener('change', function () {
							setPreviewWidth(previewWidthNumber.value);
						});
					}
					if (undockButton) {
						undockButton.addEventListener('click', function () {
							setPreviewFullscreen(!isPreviewFullscreen);
						});
					}

					if (iframe) {
						iframe.addEventListener('load', function () {
							applyDesign();
							bindIframePreviewInteractions();
						});
					}

					function pickImageIntoInput(targetInput, targetPreview) {
						if (!targetInput) {
							return;
						}
						var mediaFrame = null;
						return function () {
							if (!window.wp || !wp.media) {
								showToast(atsDesignI18n.mediaLibraryUnavailable, 'error');
								return;
							}
							if (!mediaFrame) {
								mediaFrame = wp.media({
									title: atsDesignI18n.mediaSelectBackgroundTitle,
									button: {text: atsDesignI18n.mediaUseImageButton},
									library: {type: 'image'},
									multiple: false
								});
								mediaFrame.on('select', function () {
									var attachment = mediaFrame.state().get('selection').first().toJSON();
									if (!attachment || !attachment.url || !targetInput) {
										return;
									}
									targetInput.value = attachment.url;
									updateBackgroundImagePreview(targetInput, targetPreview);
									applyDesign();
								});
							}
							mediaFrame.open();
						};
					}

					if (bgImageDarkPickButton) {
						bgImageDarkPickButton.addEventListener('click', pickImageIntoInput(bgImageDarkUrlInput, bgImageDarkPreview));
					}
					if (bgImageLightPickButton) {
						bgImageLightPickButton.addEventListener('click', pickImageIntoInput(bgImageLightUrlInput, bgImageLightPreview));
					}
					if (bgImageDarkClearButton) {
						bgImageDarkClearButton.addEventListener('click', function () {
							if (bgImageDarkUrlInput) {
								bgImageDarkUrlInput.value = '';
							}
							updateBackgroundImagePreview(bgImageDarkUrlInput, bgImageDarkPreview);
							applyDesign();
						});
					}
					if (bgImageLightClearButton) {
						bgImageLightClearButton.addEventListener('click', function () {
							if (bgImageLightUrlInput) {
								bgImageLightUrlInput.value = '';
							}
							updateBackgroundImagePreview(bgImageLightUrlInput, bgImageLightPreview);
							applyDesign();
						});
					}
					if (bgImageUseSameSelect) {
						bgImageUseSameSelect.addEventListener('change', function () {
							updateBackgroundImageModeState();
							applyDesign();
						});
					}
					document.querySelectorAll('#ats-design-message,#ats-design-bg-dark,#ats-design-accent-dark,#ats-design-text-dark,#ats-design-bg-light,#ats-design-accent-light,#ats-design-text-light,#ats-default-pin,#ats-default-follow,#ats-default-theme,#ats-default-speed,#ats-show-pin,#ats-show-follow,#ats-show-theme,#ats-show-speed,#ats-show-floating-stop,#ats-floating-stop-location,#ats-visualizer-enabled,#ats-show-car-mode-toggle,#ats-car-mode-autoplay-default,#ats-car-mode-show-prev-next,#ats-car-mode-show-speed,#ats-car-mode-show-autoplay,#ats-car-mode-show-off,#ats-car-mode-overlay-bg,#ats-car-mode-button-bg,#ats-car-mode-button-text,#ats-car-mode-button-border,#ats-car-mode-main-button-bg,#ats-car-mode-main-button-text,#ats-bg-image-enabled,#ats-bg-image-use-same,#ats-bg-image-min-width,#ats-bg-image-dark-url,#ats-bg-image-light-url,#ats-icon-play,#ats-icon-pause,#ats-icon-volume,#ats-icon-pin,#ats-icon-follow,#ats-icon-theme').forEach(function (el) {
						el.addEventListener('input', applyDesign);
						el.addEventListener('change', applyDesign);
					});

					document.getElementById('ats-preset-save').addEventListener('click', function () {
						var name = document.getElementById('ats-preset-name').value.trim();
						if (!name) {
							showToast(atsDesignI18n.enterPresetName, 'error');
							return;
						}
						if (isBuiltInPresetName(name)) {
							showToast(atsDesignI18n.builtInPresetNamesReserved, 'error');
							return;
						}
						if (currentPublishedPresetName && name === currentPublishedPresetName) {
							showToast(atsDesignI18n.publishedPresetOverwriteDenied, 'error');
							return;
						}
						var presets = getPresets();
						if (presets[name]) {
							showOverwriteModal(name);
							return;
						}
						savePresetByName(name, false);
					});

					if (overwriteCancel) {
						overwriteCancel.addEventListener('click', hideOverwriteModal);
					}
					if (overwriteConfirm) {
						overwriteConfirm.addEventListener('click', function () {
							if (!pendingOverwriteName) {
								hideOverwriteModal();
								return;
							}
							savePresetByName(pendingOverwriteName, true);
							hideOverwriteModal();
						});
					}
					if (overwriteModal) {
						overwriteModal.addEventListener('click', function (event) {
							if (event.target === overwriteModal) {
								hideOverwriteModal();
							}
						});
					}
					if (deleteCancel) {
						deleteCancel.addEventListener('click', hideDeleteModal);
					}
					if (deleteConfirm) {
						deleteConfirm.addEventListener('click', function () {
							if (!pendingDeleteName) {
								hideDeleteModal();
								return;
							}
							var presets = getPresets();
							delete presets[pendingDeleteName];
							setPresets(presets);
							hideDeleteModal();
							refreshPresetList();
							document.getElementById('ats-preset-list').value = DEFAULT_PRESET_NAME;
							loadPresetByName(DEFAULT_PRESET_NAME, {silent: true});
							showToast(atsDesignI18n.presetDeleted, 'success');
						});
					}
					if (deleteModal) {
						deleteModal.addEventListener('click', function (event) {
							if (event.target === deleteModal) {
								hideDeleteModal();
							}
						});
					}
					document.addEventListener('keydown', function (event) {
						if (event.key === 'Escape') {
							hideOverwriteModal();
							hideDeleteModal();
						}
					});

					document.getElementById('ats-preset-name').addEventListener('input', hideOverwriteModal);

					document.getElementById('ats-preset-publish').addEventListener('click', function () {
						var name = document.getElementById('ats-preset-list').value;
						if (!name) {
							showToast(atsDesignI18n.selectPresetFirst, 'error');
							return;
						}
						var presets = getPresets();
						if (!presets[name]) {
							showToast(atsDesignI18n.presetNotFound, 'error');
							return;
						}

						var formData = new FormData();
						formData.append('action', 'atsmoknah_publish_player_preset');
						formData.append('nonce', publishNonce);
						formData.append('name', name);
						formData.append('preset', JSON.stringify(presets[name]));

						fetch(publishAjaxUrl, {
							method: 'POST',
							credentials: 'same-origin',
							body: formData
						})
							.then(function (response) {
								return response.json();
							})
							.then(function (result) {
								if (!result || !result.success) {
									var message = result && result.data && result.data.message ? result.data.message : atsDesignI18n.failedToPublishPreset;
									throw new Error(message);
								}
								currentPublishedPresetName = name;
								currentPublishedPresetPayload = presets[name] || {};
								refreshPresetList();
								document.getElementById('ats-preset-list').value = name;
								updatePresetButtonsState();
								showToast(result.data && result.data.message ? result.data.message : atsDesignI18n.presetPublishedSuccessfully, 'success');
							})
							.catch(function (error) {
								showToast(error && error.message ? error.message : atsDesignI18n.failedToPublishPreset, 'error');
							});
					});

					document.getElementById('ats-preset-list').addEventListener('change', function () {
						loadPresetByName(this.value);
					});

					document.getElementById('ats-preset-delete').addEventListener('click', function () {
						var name = document.getElementById('ats-preset-list').value;
						if (!name) {
							showToast(atsDesignI18n.selectPresetFirst, 'error');
							return;
						}
						if (isBuiltInPresetName(name)) {
							showToast(atsDesignI18n.builtInCannotDelete, 'error');
							return;
						}
						if (currentPublishedPresetName && name === currentPublishedPresetName) {
							showToast(atsDesignI18n.publishedCannotDelete, 'error');
							return;
						}
						showDeleteModal(name);
					});

					document.getElementById('ats-preset-export').addEventListener('click', function () {
						var name = document.getElementById('ats-preset-list').value || document.getElementById('ats-preset-name').value.trim();
						var presets = getPresets();
						var payload = name && presets[name] ? {name: name, preset: presets[name]} : {
							name: 'current',
							preset: collectCurrentPreset()
						};
						var blob = new Blob([JSON.stringify(payload, null, 2)], {type: 'application/json'});
						var url = URL.createObjectURL(blob);
						var a = document.createElement('a');
						a.href = url;
						a.download = 'ats-player-design-' + payload.name.replace(/\s+/g, '-').toLowerCase() + '.json';
						a.click();
						URL.revokeObjectURL(url);
						showToast(atsDesignI18n.presetExported, 'success');
					});

					document.getElementById('ats-preset-import').addEventListener('change', function (event) {
						var file = event.target.files && event.target.files[0];
						if (!file) return;
						var reader = new FileReader();
						reader.onload = function () {
							try {
								var parsed = JSON.parse(String(reader.result || '{}'));
								if (!parsed || !parsed.preset) {
									throw new Error('invalid');
								}
								var name = parsed.name || ('imported-' + Date.now());
								if (isBuiltInPresetName(name)) {
									name = name + '-imported-' + Date.now();
								}
								var presets = getPresets();
								presets[name] = parsed.preset;
								setPresets(presets);
								refreshPresetList();
								document.getElementById('ats-preset-list').value = name;
								loadPresetByName(name);
								showToast(atsDesignI18n.presetImported, 'success');
							} catch (error) {
								showToast(atsDesignI18n.invalidPresetFile, 'error');
							}
						};
						reader.readAsText(file);
						event.target.value = '';
					});

					refreshPresetList();
					var publishedInitName = currentPublishedPresetName;
					if (publishedInitName && publishedInitName !== DEFAULT_PRESET_NAME && Object.keys(currentPublishedPresetPayload).length) {
						loadPresetByName(publishedInitName, {silent: true});
					} else if (Object.keys(currentPublishedPresetPayload).length) {
						applyPreset(currentPublishedPresetPayload);
					} else {
						applyPreset(DEFAULT_PRESET);
					}
					setPreviewWidth(1180);
					setPreviewFullscreen(false);
					updateBackgroundImageModeState();
					updateBackgroundImagePreview(bgImageDarkUrlInput, bgImageDarkPreview);
					updateBackgroundImagePreview(bgImageLightUrlInput, bgImageLightPreview);
					updatePresetButtonsState();
				})();
            </script>
        </div>
        <?php
    }


    private static function allowedPlayerHtml(): array
    {
        return [
                'div' => ['class' => true, 'id' => true, 'style' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'data-article-title' => true, 'data-prev-post-url' => true, 'data-next-post-url' => true, 'data-play-label' => true, 'data-pause-label' => true],
                'button' => ['class' => true, 'id' => true, 'type' => true, 'aria-label' => true, 'aria-disabled' => true, 'disabled' => true, 'data-on-label' => true, 'data-off-label' => true],
                'i' => ['class' => true, 'id' => true],
                'input' => ['type' => true, 'class' => true, 'id' => true, 'value' => true, 'step' => true, 'min' => true, 'max' => true],
                'span' => ['id' => true, 'class' => true],
                'audio' => ['id' => true, 'src' => true, 'controls' => true],
                'a' => ['href' => true, 'target' => true, 'rel' => true],
        ];
    }

    public static function registerMetaBoxes()
    {
        add_meta_box(
                'ats-moknah-controls',
                __('ATS Options', 'ats-moknah-article-to-speech'),
                [self::class, 'renderControlsBox'],
                'post',
                'side',
                'high'
        );
    }

    public static function renderControlsBox($post)
    {
        wp_nonce_field('ats_moknah_meta', 'ats_moknah_nonce');

        $enabled = get_post_meta($post->ID, '_ats_moknah_enabled', true) === '1';
        $preprocessing = get_post_meta($post->ID, '_ats_moknah_preprocessing', true) === '1';
        $voice = get_post_meta($post->ID, '_ats_moknah_voice_id', true);
        $audioUrl = get_post_meta($post->ID, '_ats_moknah_audio_url', true);
        $status = get_post_meta($post->ID, '_ats_moknah_status', true);
        $status_details = get_post_meta($post->ID, '_ats_moknah_status_details', true);
        $defaultVoice = get_option('ats_moknah_voice_id');
        $current = $voice ?: $defaultVoice;

        // --- NEW: Check if generation is currently locked ---
        $is_locked = in_array($status, ['preprocessing', 'processing', 'queued'], true);

        $buttonLabel = $audioUrl ? __('Regenerate Audio', 'ats-moknah-article-to-speech') : __('Generate Audio', 'ats-moknah-article-to-speech');

        // Change label if locked
        if ($is_locked) {
            $buttonLabel = __('Processing...', 'ats-moknah-article-to-speech');
        }

        $voices = self::getVoices();
        $hasVoices = !empty($voices);
        if ($hasVoices && is_array($voices)) {
            uasort($voices, function ($a, $b) {
                return strcmp($a['label'], $b['label']);
            });
        }
        $hasApiKey = !empty(get_option('ats_moknah_api_key'));
        ?>

        <div class="ats-moknah-meta-box">

            <?php if (!$hasApiKey) : ?>
                <div class="notice notice-error inline" style="margin: 0 0 15px 0; padding: 10px;">
                    <p style="margin: 0;">
                        <strong><?php esc_html_e('API Key Required:', 'ats-moknah-article-to-speech'); ?></strong>
                        <?php
                        printf(
                        /* translators: %s: link to the settings page */
                                esc_html__('Please configure your Moknah API key in %s first.', 'ats-moknah-article-to-speech'),
                                '<a href="' . esc_url(admin_url('admin.php?page=ats-moknah-article-to-speech')) . '">' . esc_html__('settings', 'ats-moknah-article-to-speech') . '</a>'
                        );
                        ?>
                    </p>
                </div>
            <?php elseif (!$hasVoices) : ?>
                <div class="notice notice-warning inline" style="margin: 0 0 15px 0; padding: 10px;">
                    <p style="margin: 0;">
                        <strong><?php esc_html_e('No Voices Available:', 'ats-moknah-article-to-speech'); ?></strong>
                        <?php
                        printf(
                        /* translators: %s: link to the settings page */
                                esc_html__('Unable to load voices. Please check your API key in %s.', 'ats-moknah-article-to-speech'),
                                '<a href="' . esc_url(admin_url('admin.php?page=ats-moknah-article-to-speech')) . '">' . esc_html__('settings', 'ats-moknah-article-to-speech') . '</a>'
                        );
                        ?>
                    </p>
                </div>
            <?php endif; ?>


            <?php if ($status === 'failed' && $status_details): ?>
                <div class="notice notice-error inline" style="margin: 0 0 15px 0; padding: 10px;">
                    <p style="margin: 0;">
                        <strong><?php esc_html_e('Generation Failed:', 'ats-moknah-article-to-speech'); ?></strong>
                        <?php echo esc_html($status_details); ?>
                    </p>
                </div>
            <?php endif; ?>

            <div class="ats-meta-row ats-toggle-row">
                <label class="ats-toggle">
                    <input type="checkbox" name="ats_moknah_enabled"
                           value="1" <?php checked($enabled); ?> <?php disabled(!$hasApiKey || !$hasVoices || $is_locked); ?>>
                    <span class="ats-toggle-slider"></span>
                    <span class="ats-toggle-label"><?php esc_html_e('Enable Text-to-Speech', 'ats-moknah-article-to-speech'); ?></span>
                </label>
                <br>
                <label class="ats-toggle">
                    <input type="checkbox" name="ats_moknah_preprocessing"
                           value="1" <?php checked($preprocessing); ?> <?php disabled(!$hasApiKey || !$hasVoices || $is_locked); ?>>
                    <span class="ats-toggle-slider"></span>
                    <span class="ats-toggle-label"><?php esc_html_e('Enable AI Preprocessing', 'ats-moknah-article-to-speech'); ?></span>
                </label>
            </div>

            <div class="ats-meta-row">
                <label class="ats-label">
                    <span class="ats-label-text"><?php esc_html_e('Voice', 'ats-moknah-article-to-speech'); ?></span>
                    <select name="ats_moknah_voice_id" id="ats-voice-select"
                            class="ats-select" <?php disabled(!$hasVoices || $is_locked); ?>>
                        <?php if ($hasVoices): ?>
                            <option value="" disabled selected>
                                <?php esc_html_e('Select a voice', 'ats-moknah-article-to-speech'); ?>
                            </option>
                            <?php foreach ($voices as $id => $info): ?>
                                <option value="<?php echo esc_attr($id); ?>"
                                        data-sample="<?php echo esc_attr($info['sample']); ?>"
                                        <?php selected($current, $id); ?>>
                                    <?php echo esc_html($info['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value=""><?php esc_html_e('No voices available', 'ats-moknah-article-to-speech'); ?></option>
                        <?php endif; ?>
                    </select>
                </label>
            </div>

            <?php if ($hasVoices && isset($voices[$current])): ?>
                <div class="ats-meta-row" id="ats-voice-sample">
                    <label class="ats-label">
                        <span class="ats-label-text"><?php esc_html_e('Voice Sample', 'ats-moknah-article-to-speech'); ?></span>
                        <div class="ats-audio-wrapper">
                            <audio id="ats-sample-audio" controls
                                   src="<?php echo esc_url($voices[$current]['sample'] ?? ''); ?>"></audio>
                        </div>
                    </label>
                </div>
            <?php endif; ?>

            <?php if ($audioUrl): ?>
                <div class="ats-meta-row">
                    <label class="ats-label">
                        <span class="ats-label-text"><?php esc_html_e('Generated Audio', 'ats-moknah-article-to-speech'); ?></span>
                        <div class="ats-audio-wrapper">
                            <audio controls src="<?php echo esc_url($audioUrl); ?>"></audio>
                        </div>
                    </label>
                </div>
                <?php
                $type = get_post_meta($post->ID, '_moknah_preprocess_type', true);
                ?>
                <div class="ats-meta-row">
                    <span class="ats-label-text"><?php esc_html_e('AI Preprocessing', 'ats-moknah-article-to-speech'); ?></span>
                    <span class="ats-label-text ats-status-badge <?php echo esc_html($type == '2' ? 'ats-status-completed' : 'ats-status-processing'); ?>">
                        <span class="dashicons dashicons-<?php
                        echo $type === '2' ? 'yes-alt' : 'warning';
                        ?>"></span>
                        <?php echo esc_html($type == '2' ? 'Used' : 'Not Used'); ?>
                    </span>
                </div>
            <?php endif; ?>

            <?php if ($status): ?>
                <div class="ats-meta-row">
                    <span class="ats-label-text"><?php esc_html_e('Status', 'ats-moknah-article-to-speech'); ?></span>
                    <div class="ats-status-badge ats-status-<?php echo esc_attr(strtolower(str_replace(' ', '-', $status))); ?>">
                        <span class="dashicons dashicons-<?php
                        echo $status === 'failed' ? 'warning' : ($audioUrl ? 'yes-alt' : 'clock');
                        ?>"></span>
                        <?php echo esc_html(ucfirst($status)); ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="ats-meta-row">
                <button type="button"
                        class="button components-button is-primary is-compact ats-generate-btn"
                        data-post-id="<?php echo esc_attr($post->ID); ?>"
                        <?php disabled(!$hasApiKey || !$hasVoices || $is_locked); ?>>
                    <?php echo esc_html($buttonLabel); ?>
                </button>
            </div>
        </div>

        <?php
    }

    public static function savePostMeta($post_id, $post)
    {
        if ($post->post_type !== 'post') return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!isset($_POST['ats_moknah_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ats_moknah_nonce'])), 'ats_moknah_meta')) return;
        if (!current_user_can('edit_post', $post_id)) return;

        update_post_meta($post_id, '_ats_moknah_enabled', isset($_POST['ats_moknah_enabled']) ? '1' : '0');

        $voice = isset($_POST['ats_moknah_voice_id']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_voice_id'])) : '';
        if ($voice && array_key_exists($voice, self::getVoices())) {
            update_post_meta($post_id, '_ats_moknah_voice_id', $voice);
        } else {
            delete_post_meta($post_id, '_ats_moknah_voice_id');
        }
    }

    public static function settingsPage()
    {
        $voices = self::getVoices();
        $hasVoices = !empty($voices);
        $current_api_key = (string)get_option('ats_moknah_api_key', '');
        $masked_api_key = '';
        if ($current_api_key !== '') {
            $masked_api_key = '********' . substr($current_api_key, -4);
        }
        if ($hasVoices && is_array($voices)) {
            uasort($voices, function ($a, $b) {
                return strcmp($a['label'], $b['label']);
            });
        }

        if (
                isset($_GET['settings-updated'], $_GET['_wpnonce']) &&
                wp_verify_nonce(
                        sanitize_text_field(wp_unslash($_GET['_wpnonce'])),
                        'ats_moknah_settings_updated'
                ) &&
                'true' === sanitize_text_field(wp_unslash($_GET['settings-updated']))
        ) {
            echo '<div class="notice notice-success is-dismissible"><p>' .
                    esc_html__('Settings saved successfully.', 'ats-moknah-article-to-speech') .
                    '</p></div>';
        }


        ?>
        <div class="wrap ats-settings-wrap">
            <div class="ats-settings-header">
                <h1>
                    <img src="<?php echo esc_url(ATS_MOKNAH_URL . 'assets/images/favicon.ico'); ?>"
                         alt="<?php esc_attr_e('Moknah Logo', 'ats-moknah-article-to-speech'); ?>"
                         class="ats-settings-logo">
                    <?php esc_html_e('ATS Moknah Settings', 'ats-moknah-article-to-speech'); ?>
                </h1>
                <p class="description"><?php esc_html_e('Configure your Article to Speech settings and default preferences.', 'ats-moknah-article-to-speech'); ?></p>
            </div>

            <?php if (!$hasVoices && get_option('ats_moknah_api_key')): ?>
                <div class="notice notice-warning">
                    <p>
                        <strong><?php esc_html_e('Warning:', 'ats-moknah-article-to-speech'); ?></strong>
                        <?php esc_html_e('Unable to load voices from Moknah API. Please verify your API key is correct and has the necessary permissions.', 'ats-moknah-article-to-speech'); ?>
                    </p>
                </div>
            <?php endif; ?>

            <form method="post" action="options.php" class="ats-settings-form">
                <?php settings_fields('ats_moknah_settings'); ?>

                <div class="ats-settings-container">

                    <div class="ats-settings-card">
                        <h2 class="ats-card-title">
                            <span class="dashicons dashicons-admin-network"></span>
                            <?php esc_html_e('API Configuration', 'ats-moknah-article-to-speech'); ?>
                        </h2>

                        <div class="ats-settings-row">
                            <label class="ats-settings-label">
                                <span class="ats-settings-label-text"><?php esc_html_e('Moknah API Key', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-settings-label-desc"><?php esc_html_e('Enter your Moknah API key to enable text-to-speech conversion.', 'ats-moknah-article-to-speech'); ?></span>
                            </label>
                            <div class="ats-settings-field">
                                <input type="password"
                                       name="ats_moknah_api_key"
                                       value=""
                                       autocomplete="new-password"
                                       class="ats-input ats-input-large"
                                       placeholder="<?php esc_attr_e('Enter a new API key to replace current key', 'ats-moknah-article-to-speech'); ?>">
                                <?php if ($masked_api_key !== ''): ?>
                                    <p class="description">
                                        <?php
                                        printf(
                                        /* translators: %s: masked API key suffix */
                                                esc_html__('Current key: %s', 'ats-moknah-article-to-speech'),
                                                esc_html($masked_api_key)
                                        );
                                        ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="ats-settings-row">
                            <label class="ats-settings-label">
                                <span class="ats-settings-label-text"><?php esc_html_e('Article Selector', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-settings-label-desc"><?php esc_html_e('Enter the innermost CSS selector that directly contains the post title and body.', 'ats-moknah-article-to-speech'); ?></span>
                            </label>
                            <div class="ats-settings-field">
                                <input type="text"
                                       name="ats_moknah_article_selector"
                                       value="<?php echo esc_attr(get_option('ats_moknah_article_selector')); ?>"
                                       class="ats-input ats-input-large"
                                       placeholder="exp: .wp-site-blocks" required>
                            </div>
                        </div>
                        <div class="ats-settings-row">
                            <label class="ats-settings-label">
                                <span class="ats-settings-label-text"><?php esc_html_e('Skipped Selectors', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-settings-label-desc"><?php esc_html_e('A list of CSS selectors inside "Article Selector" which you plan to ignore them from being highlighted', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-settings-label-note"><?php esc_html_e('\'.highlighter-skip\' Selector is included by default', 'ats-moknah-article-to-speech'); ?></span>
                            </label>
                            <div class="ats-settings-field">
                                <input type="text"
                                       name="ats_moknah_skipped_selectors"
                                       value="<?php echo esc_attr(get_option('ats_moknah_skipped_selectors')); ?>"
                                       class="ats-input ats-input-large"
                                       placeholder="exp: [.skip, .wp-caption-text]">
                            </div>
                        </div>
                        <div class="ats-settings-row">
                            <label class="ats-settings-label">
                                <span class="ats-settings-label-text"><?php esc_html_e('Callback url', 'ats-moknah-article-to-speech'); ?> <span
                                            class="ats-settings-label-tag"><?php esc_html_e('( optional )', 'ats-moknah-article-to-speech'); ?></span></span>
                                <span class="ats-settings-label-desc"><?php esc_html_e('Enter the callback URL to receive audio file notifications.', 'ats-moknah-article-to-speech'); ?></span>
                            </label>
                            <div class="ats-settings-field">
                                <input type="url"
                                       name="ats_moknah_callback_url"
                                       value="<?php echo esc_attr(get_option('ats_moknah_callback_url')); ?>"
                                       class="ats-input ats-input-large"
                                        <?php
                                        printf(
                                                'placeholder="%s"',
                                                esc_attr(
                                                        sprintf(
                                                        /* translators: %s: Default callback URL */
                                                                __('Default: %s', 'ats-moknah-article-to-speech'),
                                                                rest_url('ats-moknah/v1/callback')
                                                        )
                                                )
                                        );
                                        ?>
                                >
                            </div>
                        </div>
                    </div>

                    <div class="ats-settings-card">
                        <h2 class="ats-card-title">
                            <span class="dashicons dashicons-microphone"></span>
                            <?php esc_html_e('Voice Settings', 'ats-moknah-article-to-speech'); ?>
                        </h2>

                        <div class="ats-settings-row">
                            <label class="ats-settings-label">
                                <span class="ats-settings-label-text"><?php esc_html_e('Default Voice', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-settings-label-desc"><?php esc_html_e('Select the default voice for new articles.', 'ats-moknah-article-to-speech'); ?></span>
                            </label>
                            <div class="ats-settings-field">
                                <?php if ($hasVoices): ?>
                                    <select name="ats_moknah_voice_id" id="ats-settings-voice-select"
                                            class="ats-select">
                                        <option value="" disabled selected>
                                            <?php esc_html_e('Select a voice', 'ats-moknah-article-to-speech'); ?>
                                        </option>
                                        <?php
                                        $defaultVoice = get_option('ats_moknah_voice_id');
                                        foreach ($voices as $id => $info):
                                            ?>
                                            <option value="<?php echo esc_attr($id); ?>"
                                                    data-sample="<?php echo esc_attr($info['sample']); ?>"
                                                    <?php selected($defaultVoice, $id); ?>>
                                                <?php echo esc_html($info['label']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <?php if ($defaultVoice && isset($voices[$defaultVoice]['sample'])): ?>
                                        <div class="ats-audio-wrapper" style="margin-top: 12px;">
                                            <audio id="ats-settings-sample-audio" controls
                                                   src="<?php echo esc_url($voices[$defaultVoice]['sample']); ?>"></audio>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="description" style="color: #d63638;">
                                        <?php esc_html_e('Please save your API key first to load available voices.', 'ats-moknah-article-to-speech'); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="ats-settings-footer">
                    <?php submit_button(__('Save Settings', 'ats-moknah-article-to-speech'), 'primary', 'submit', false); ?>
                </div>
            </form>
        </div>

        <?php
    }

    private static function normalize_punctuation($text)
    {
        // Split by line breaks
        $lines = preg_split('/\r\n|\r|\n/', $text);

        foreach ($lines as &$line) {
            $line = trim($line);

            if ($line === '') continue;

            // If line does NOT end with punctuation
            if (!preg_match('/[.!?…؟!]$/u', $line)) {
                $line .= '.';
            }
        }

        return implode("\n", $lines);
    }

    public static function generateTTS($post_id)
    {
        if (get_post_meta($post_id, '_ats_moknah_processing', true)) {
            throw new \Exception('Audio generation is already in progress for this post.');
        }

        $current_status = get_post_meta($post_id, '_ats_moknah_status', true);
        $started_at = get_post_meta($post_id, '_ats_moknah_started_at', true);
        $timeout = 300; // 5 minutes

        if (
                in_array($current_status, ['preprocessing', 'processing', 'queued'], true) &&
                $started_at &&
                (time() - (int)$started_at) < $timeout
        ) {
            throw new \Exception('Audio generation is currently in progress or queued. Please wait.');
        }

        if (
                in_array($current_status, ['preprocessing', 'processing', 'queued'], true) &&
                $started_at &&
                (time() - (int)$started_at) >= $timeout
        ) {
            update_post_meta($post_id, '_ats_moknah_status', 'failed');
            update_post_meta($post_id, '_ats_moknah_status_details', 'Processing timeout. You can retry.');
        }

        update_post_meta($post_id, '_ats_moknah_processing', '1');

        try {
            $post = get_post($post_id);
            if (!$post || $post->post_type !== 'post') {
                throw new \Exception('Invalid post type. Only standard posts are supported.');
            }

            $enabled = get_post_meta($post_id, '_ats_moknah_enabled', true);
            if ($enabled !== '1') {
                throw new \Exception('Text-to-Speech is not enabled for this post.');
            }

            update_post_meta($post_id, '_ats_moknah_status', 'processing');
            update_post_meta($post_id, '_ats_moknah_status_details', 'Preparing content for audio generation...');

            $apiKey = get_option('ats_moknah_api_key');
            if (empty($apiKey)) {
                throw new \Exception('API key is not configured. Please add your Moknah API key in plugin settings.');
            }

            $callbackURL = get_option('ats_moknah_callback_url');
            if (empty($callbackURL)) {
                $callbackURL = rest_url('ats-moknah/v1/callback');
            }

            $voice_id = get_post_meta($post_id, '_ats_moknah_voice_id', true);
            if (!$voice_id) {
                $voice_id = get_option('ats_moknah_voice_id');
            }

            if (empty($voice_id)) {
                throw new \Exception('No voice selected. Please select a voice in post settings or configure a default voice.');
            }

            $client = new \AtsMoknahPlugin\MoknahClient(
                    'https://api.moknah.io/process-text',
                    $apiKey
            );

            $content = $post->post_title . "\n\n" . $post->post_content;

            $content = strip_shortcodes($content);

            $skip_phrases = ['Generated by Moknah.io'];
            foreach ($skip_phrases as $skip) {
                $content = str_replace($skip, '', $content);
            }

            $content = preg_replace('/<\/(p|h[1-6]|li|div)>/i', "\n", $content);

            $content = wp_strip_all_tags($content);

            $content = html_entity_decode($content, ENT_QUOTES, 'UTF-8');

            $content = preg_replace('/[ \t]+/', ' ', $content);
            $content = preg_replace('/\n+/', "\n", $content);
            $content = trim($content);

            $content = self::normalize_punctuation($content);

            if (empty($content)) {
                throw new \Exception('Post content is empty after processing. Please add content to your post.');
            }

            if (strlen($content) < 50) {
                throw new \Exception('Post content is too short (less than 50 characters). Please add more content.');
            }


            $preprocessing = get_post_meta($post_id, '_ats_moknah_preprocessing', true);

            $client->processText(
                    $content,
                    $post->post_title,
                    (string)$post_id,
                    $voice_id,
                    $callbackURL,
                    $preprocessing,
                    true
            );

            update_post_meta($post_id, '_ats_moknah_status', 'queued');
            update_post_meta($post_id, '_ats_moknah_status_details', 'Audio generation request sent successfully. Processing may take a few minutes.');

        } catch (\Exception $e) {
            $errorData = json_decode($e->getMessage(), true);
            $code = $errorData['code'] ?? null;

            switch ($code) {

                case 'AUTH_FAILED':
                    $error_message = __('API authentication failed. Please check your API key in settings.', 'ats-moknah-article-to-speech');
                    break;

                case 'VALIDATION_ERROR':
                    $error_message = __('Invalid request data. Please check your input and try again.', 'ats-moknah-article-to-speech');
                    break;

                case 'INVALID_VOICE_ID':
                    $error_message = __('The selected voice ID is invalid. Please choose a valid voice and try again.', 'ats-moknah-article-to-speech');
                    break;

                case 'TRIAL_LIMIT_EXCEEDED':
                    $error_message = __('Trial limit exceeded. Please contact api@moknah.io.', 'ats-moknah-article-to-speech');
                    break;

                case 'ACCESS_SUSPENDED':
                    $error_message = __('Your account is suspended or inactive. Please contact api@moknah.io.', 'ats-moknah-article-to-speech');
                    break;

                case 'ALREADY_PROCESSING':
                    $error_message = __('This article is already being processed. Please wait until it finishes.', 'ats-moknah-article-to-speech');
                    break;

                case 'PROCESSING_ERROR':
                    $error_message = __('An error occurred while processing your request. Please try again later.', 'ats-moknah-article-to-speech');
                    break;

                case 'CONNECTION_ERROR':
                    $error_message = __('Unable to connect to Moknah API. Please check your internet connection and try again.', 'ats-moknah-article-to-speech');
                    break;

                case 'TIMEOUT':
                    $error_message = __('Request timed out. Please try again later.', 'ats-moknah-article-to-speech');
                    break;

                case 'RATE_LIMIT':
                    $error_message = __('Too many requests. Please wait and try again.', 'ats-moknah-article-to-speech');
                    break;

                default:
                    $error_message = $e->getMessage();
                    break;
            }
            update_post_meta($post_id, '_ats_moknah_status', 'failed');
            update_post_meta($post_id, '_ats_moknah_status_details', $error_message);
            delete_post_meta($post_id, '_ats_moknah_processing');

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new \Exception($error_message);

        } finally {
            delete_post_meta($post_id, '_ats_moknah_processing');
        }

    }
}

function voice_list()
{
    try {
        $url = "https://moknah.io/api/v1/voices/";
        $apiKey = get_option('ats_moknah_api_key');

        if (empty($apiKey)) {
            return ['error' => 'API key is not configured'];
        }

        // Use WordPress HTTP API instead of cURL
        $response = wp_remote_post($url, [
                'timeout' => 30,
                'headers' => [
                        'Authorization' => 'Bearer ' . $apiKey,
                        'Accept-Language' => 'en'
                ],
                'sslverify' => true
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            return ['error' => 'Connection error: Unable to reach Moknah API. Please check your internet connection.'];
        }

        $httpCode = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($httpCode === 401 || $httpCode === 403) {
            return ['error' => 'Authentication failed. Please check your API key in settings.'];
        }

        if ($httpCode !== 200) {
            return ['error' => "API request failed (HTTP $httpCode). Please try again later."];
        }

        $voices = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['error' => 'Invalid response from Moknah API. Please try again later.'];
        }

        if (!is_array($voices)) {
            return ['error' => 'Unexpected response format from Moknah API.'];
        }

        if (empty($voices)) {
            return ['error' => 'No voices available. Please contact Moknah api@moknah.io.'];
        }

        $voicelist = [];

        foreach ($voices as $voice) {
            if (!is_array($voice)) {
                continue;
            }

            if (!isset($voice['voice_id'], $voice['voice_name'], $voice['voice_sample_url'])) {
                continue;
            }

            $voicelist[$voice['voice_id']] = [
                    "label" => $voice['voice_name'],
                    "sample" => $voice['voice_sample_url'],
            ];
        }

        if (empty($voicelist)) {
            return ['error' => 'No valid voices found in API response.'];
        }

        return $voicelist;

    } catch (\Exception $e) {
        return ['error' => 'Unexpected error loading voices: ' . $e->getMessage()];
    }
}








