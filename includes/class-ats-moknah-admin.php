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
        // Lists cached before 1.5.0 have no badges: load a fresh one for the voice picker.
        if (is_array($voices) && $voices && !array_key_exists('badges', (array)reset($voices))) {
            $voices = false;
        }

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

    /** Locales the voice names and badges may be cached in (see voicesLocalized()). */
    private const VOICE_LOCALES = ['ar', 'de_DE', 'es_ES', 'fa_IR', 'fr_FR', 'hi_IN', 'id_ID', 'it_IT', 'ja', 'ko_KR', 'pt_BR', 'ru_RU', 'tr_TR', 'ur', 'zh_CN'];

    /**
     * Voice names and badges in the admin user's language, for display only.
     * English (from getVoices()) when the language is English, not offered, or the request fails.
     *
     * @return array<string, array{label:string, badges:array}>
     */
    public static function voicesLocalized(): array
    {
        $voices = self::getVoices();
        $locale = function_exists('get_user_locale') ? (string)get_user_locale() : 'en_US';
        if (!in_array($locale, self::VOICE_LOCALES, true) || !$voices) {
            return $voices;
        }
        $key = 'ats_moknah_voices_' . strtolower($locale);
        $local = get_transient($key);
        if (!is_array($local)) {
            $result = voice_list($locale);
            $local = (is_array($result) && !isset($result['error'])) ? $result : [];
            // A failed request is retried after an hour rather than on every page.
            set_transient($key, $local, $local ? 360000 : HOUR_IN_SECONDS);
        }
        foreach ($voices as $id => $voice) {
            if (isset($local[$id])) {
                $voices[$id]['label'] = $local[$id]['label'] ?: $voice['label'];
                $voices[$id]['badges'] = ($local[$id]['badges'] ?? []) + ($voice['badges'] ?? []);
            }
        }
        return $voices;
    }

    /**
     * Article language code for a voice, from its English language badge
     * ("Arabic - Egyptian" -> "ar", "Chinese - Mandarin (Taiwan)" -> "zh"). '' when unknown.
     */
    private static function voiceLanguageCode(string $badge): string
    {
        static $byName = null;
        if ($badge === '') return '';
        if ($byName === null) {
            $byName = ['filipino' => 'tl'];
            $file = ATS_MOKNAH_PATH . 'includes/data/languages.php';
            $data = file_exists($file) ? include $file : [];
            foreach ((array)$data as $code => $names) {
                $byName[strtolower((string)$names[0])] = (string)$code;
            }
        }
        $base = strtolower(trim(preg_replace('/\s*\(.*$/', '', explode(' - ', $badge)[0])));
        return $byName[$base] ?? '';
    }

    /** The voice list for the voice picker (assets/js/voice-picker.js). */
    public static function voicePickerData(): array
    {
        static $cache = null;   // used by both pickers on the same screen
        if ($cache !== null) return $cache;
        $english = self::getVoices();
        $list = [];
        foreach (self::voicesLocalized() as $id => $voice) {
            $b = (array)($voice['badges'] ?? []);
            $code = self::voiceLanguageCode((string)($english[$id]['badges']['language'] ?? ''));
            $parts = explode(' - ', (string)($b['language'] ?? ''), 2);
            $list[] = [
                'id' => (string)$id,
                'name' => (string)$voice['label'],
                'sample' => (string)($voice['sample'] ?? ''),
                'lang' => $code,
                // Language name in the admin's language: ours for known codes, else Moknah's.
                'langLabel' => $code !== '' ? Languages::label($code) : trim($parts[0]),
                'accent' => isset($parts[1]) ? trim($parts[1]) : '',
                'gender' => (string)($b['gender'] ?? ''),
                'age' => (string)($b['age'] ?? ''),
                // "Narration, Audiobook" or with an Arabic / CJK comma ("سرد، كتاب صوتي").
                'tags' => array_values(array_filter(array_map('trim', (array)preg_split('/[,،、，]/u', (string)($b['use_case'] ?? ''))))),
            ];
        }
        return $cache = $list;
    }

    /** '1' = delete all ATS Moknah data when the plugin is deleted (uninstall.php). Off by default. */
    public const OPTION_DELETE_DATA = 'ats_moknah_delete_data_on_uninstall';

    /** Each user's favorite voices (voice ids), shown first and as a filter in the voice picker. */
    private const FAVORITES_META = 'ats_moknah_favorite_voices';
    private const FAVORITES_MAX = 100;

    /** @return string[] */
    public static function favoriteVoices(): array
    {
        $ids = get_user_meta(get_current_user_id(), self::FAVORITES_META, true);
        return is_array($ids) ? array_values(array_map('strval', $ids)) : [];
    }

    /** admin-ajax: save the whole favorites list of the current user. */
    public static function ajaxFavoriteVoices(): void
    {
        check_ajax_referer('atsmoknah_favorite_voices', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error([], 403);
        }
        $raw = isset($_POST['ids']) ? sanitize_text_field(wp_unslash($_POST['ids'])) : '';
        $known = self::getVoices();
        $ids = [];
        foreach (explode(',', $raw) as $id) {
            $id = trim($id);
            // Only real voices; a voice that disappeared from the list is dropped.
            if ($id !== '' && isset($known[$id]) && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        $ids = array_slice($ids, 0, self::FAVORITES_MAX);
        update_user_meta(get_current_user_id(), self::FAVORITES_META, $ids);
        wp_send_json_success(['ids' => $ids]);
    }

    /**
     * Article languages for the language picker (assets/js/language-picker.js):
     * every offered language with its name in the admin's language and in itself,
     * how many Moknah voices speak it, and the languages to suggest first.
     */
    public static function languagePickerData(): array
    {
        $voiceCounts = [];
        foreach (self::voicePickerData() as $voice) {
            if ($voice['lang'] !== '') {
                $voiceCounts[$voice['lang']] = ($voiceCounts[$voice['lang']] ?? 0) + 1;
            }
        }
        $list = [];
        foreach (Languages::choices() as $code => $label) {
            $native = '';
            if (class_exists('\Locale')) {
                $name = (string)\Locale::getDisplayLanguage($code, $code);
                if ($name !== '' && $name !== $code) {
                    $native = function_exists('mb_convert_case')
                            ? mb_convert_case(mb_substr($name, 0, 1), MB_CASE_UPPER) . mb_substr($name, 1)
                            : ucfirst($name);
                }
            }
            $list[] = [
                    'code' => (string)$code,
                    'label' => (string)$label,
                    'native' => $native !== $label ? $native : '',
                    'voices' => $voiceCounts[$code] ?? 0,
                    /* translators: %s: number of voices */
                    'voicesText' => isset($voiceCounts[$code]) ? sprintf(_n('%s voice', '%s voices', $voiceCounts[$code], 'ats-moknah-article-to-speech'), number_format_i18n($voiceCounts[$code])) : '',
                    'tashkeel' => Languages::supportsTashkeel($code),
            ];
        }
        return ['languages' => $list, 'suggested' => self::suggestedLanguages()];
    }

    /** The languages this site's articles use most, then the site's own language (at most 4). */
    private static function suggestedLanguages(): array
    {
        $used = get_transient('ats_moknah_language_usage');
        if (!is_array($used)) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col($wpdb->prepare(
                    "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' GROUP BY meta_value ORDER BY COUNT(*) DESC LIMIT 4",
                    Languages::META_KEY
            ));
            $used = array_values(array_filter(array_map([Languages::class, 'normalize'], (array)$rows)));
            set_transient('ats_moknah_language_usage', $used, 12 * HOUR_IN_SECONDS);
        }
        $site = Languages::normalize((string)get_locale());
        $codes = array_values(array_unique(array_merge($used, $site !== '' ? [$site] : [])));
        return array_slice($codes, 0, 4);
    }

    private static function enqueueLanguagePicker(): void
    {
        wp_enqueue_script('ats-moknah-language-picker', ATS_MOKNAH_URL . 'assets/js/language-picker.js', ['jquery'], (string)filemtime(ATS_MOKNAH_PATH . 'assets/js/language-picker.js'), true);
        wp_localize_script('ats-moknah-language-picker', 'atsMoknahLanguagePicker', self::languagePickerData() + [
                'i18n' => [
                        'title' => __('Article language', 'ats-moknah-article-to-speech'),
                        'select' => __('Select a language', 'ats-moknah-article-to-speech'),
                        'change' => __('Change', 'ats-moknah-article-to-speech'),
                        'close' => __('Close', 'ats-moknah-article-to-speech'),
                        'search' => __('Search languages', 'ats-moknah-article-to-speech'),
                        'suggested' => __('Suggested', 'ats-moknah-article-to-speech'),
                        'withVoices' => __('With Moknah voices', 'ats-moknah-article-to-speech'),
                        'other' => __('Other languages', 'ats-moknah-article-to-speech'),
                        /* translators: %s: number of voices */
                        'voices' => __('Voices: %s', 'ats-moknah-article-to-speech'),
                        'tashkeel' => __('Tashkeel', 'ats-moknah-article-to-speech'),
                        'none' => __('No language matches your search.', 'ats-moknah-article-to-speech'),
                        'selected' => __('Selected', 'ats-moknah-article-to-speech'),
                ],
        ]);
    }

    /** Styled, searchable voice picker over <select data-ats-voice-picker>. */
    private static function enqueueVoicePicker(): void
    {
        wp_enqueue_script('ats-moknah-voice-picker', ATS_MOKNAH_URL . 'assets/js/voice-picker.js', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/js/voice-picker.js'), true);
        wp_localize_script('ats-moknah-voice-picker', 'atsMoknahVoicePicker', [
                'voices' => self::voicePickerData(),
                'favorites' => self::favoriteVoices(),
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('atsmoknah_favorite_voices'),
                'i18n' => [
                        'choose' => __('Choose a voice', 'ats-moknah-article-to-speech'),
                        'change' => __('Change', 'ats-moknah-article-to-speech'),
                        'close' => __('Close', 'ats-moknah-article-to-speech'),
                        'search' => __('Search by name, language or style', 'ats-moknah-article-to-speech'),
                        'allLanguages' => __('All languages', 'ats-moknah-article-to-speech'),
                        'customVoices' => __('Custom voices', 'ats-moknah-article-to-speech'),
                        'anyGender' => __('Any', 'ats-moknah-article-to-speech'),
                        'allStyles' => __('All styles', 'ats-moknah-article-to-speech'),
                        /* translators: %s: number of voices */
                        'count' => __('Voices: %s', 'ats-moknah-article-to-speech'),
                        'none' => __('No voice matches. Try another language or clear the search.', 'ats-moknah-article-to-speech'),
                        'clear' => __('Clear filters', 'ats-moknah-article-to-speech'),
                        'selected' => __('Selected', 'ats-moknah-article-to-speech'),
                        'play' => __('Play', 'ats-moknah-article-to-speech'),
                        'pause' => __('Pause', 'ats-moknah-article-to-speech'),
                        'language' => __('Language', 'ats-moknah-article-to-speech'),
                        'gender' => __('Gender', 'ats-moknah-article-to-speech'),
                        'style' => __('Style', 'ats-moknah-article-to-speech'),
                        'articleLanguage' => __('article language', 'ats-moknah-article-to-speech'),
                        'favorites' => __('Favorites', 'ats-moknah-article-to-speech'),
                        'addFavorite' => __('Add to favorites', 'ats-moknah-article-to-speech'),
                        'removeFavorite' => __('Remove from favorites', 'ats-moknah-article-to-speech'),
                        'noFavorites' => __('No favorite voices yet. Tap the star next to a voice to add it.', 'ats-moknah-article-to-speech'),
                        'favoriteFailed' => __('Your favorites could not be saved. Please try again.', 'ats-moknah-article-to-speech'),
                ],
        ]);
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
                    self::menuIcon(),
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
        add_action('wp_ajax_atsmoknah_favorite_voices', [self::class, 'ajaxFavoriteVoices']);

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
            register_setting('ats_moknah_settings', 'ats_moknah_post_types', [
                    'type' => 'array',
                    'default' => ['post'],
                    'sanitize_callback' => [self::class, 'sanitizePostTypesSetting']
            ]);
            register_setting('ats_moknah_settings', 'ats_moknah_player_selectors', [
                    'type' => 'array',
                    'default' => [],
                    'sanitize_callback' => [self::class, 'sanitizePlayerSelectorsSetting']
            ]);
            register_setting('ats_moknah_settings', 'ats_moknah_player_positions', [
                    'type' => 'array',
                    'default' => [],
                    'sanitize_callback' => [self::class, 'sanitizePlayerPositionsSetting']
            ]);
            // Off by default: deleting the plugin keeps everything, so a reinstall picks up where it left off (see uninstall.php).
            register_setting('ats_moknah_settings', self::OPTION_DELETE_DATA, [
                    'type' => 'string',
                    'default' => '0',
                    'sanitize_callback' => static function ($v) {
                        return $v === '1' ? '1' : '0';
                    },
            ]);

        });

        add_action('add_meta_boxes', [self::class, 'registerMetaBoxes']);
        add_action('save_post', [self::class, 'savePostMeta'], 10, 2);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAdminAssets']);
        add_action('wp_ajax_atsmoknah_generate', [self::class, 'ajaxGenerate']);
        add_action('admin_notices', [self::class, 'displayAdminNotices']);
        // Runs on every Save of the settings form (even when nothing changed), unlike 'update_option'.
        add_filter('pre_update_option_ats_moknah_api_key', [self::class, 'resetVoicesOnSave'], 10, 1);
    }

    /**
     * The Moknah mark for the admin menu. WordPress recolours a single-colour SVG to
     * match the admin colour scheme (normal, hover and current states).
     */
    public static function menuIcon(): string
    {
        $svg = @file_get_contents(ATS_MOKNAH_PATH . 'assets/images/menu-icon.svg');
        return $svg ? 'data:image/svg+xml;base64,' . base64_encode($svg) : 'dashicons-format-audio';
    }

    /** Settings saved: forget the cached voice list so the page loads a fresh one from Moknah. */
    public static function resetVoicesOnSave($value)
    {
        delete_transient('ats_moknah_voices');
        foreach (self::VOICE_LOCALES as $locale) {
            delete_transient('ats_moknah_voices_' . strtolower($locale));
        }
        return $value;
    }

    /**
     * Post types that can be selected in settings (public, excluding attachments).
     *
     * @return array<string, string> post type slug => label
     */
    public static function getAvailablePostTypes(): array
    {
        $types = get_post_types(['public' => true], 'objects');
        $out = [];
        foreach ($types as $slug => $obj) {
            if ($slug === 'attachment') continue;
            $out[$slug] = $obj->labels->singular_name ?? $obj->label ?? $slug;
        }
        return $out;
    }

    /**
     * Post types the site owner enabled ATS for. Defaults to standard posts.
     *
     * @return string[]
     */
    public static function getEnabledPostTypes(): array
    {
        $saved = get_option('ats_moknah_post_types', ['post']);
        if (!is_array($saved)) {
            $saved = ['post'];
        }
        $saved = array_values(array_filter(array_map('sanitize_key', $saved), 'post_type_exists'));

        /** Filter: ats_moknah_enabled_post_types — adjust the post types ATS runs on. */
        return (array)apply_filters('ats_moknah_enabled_post_types', $saved);
    }

    public static function isPostTypeEnabled(string $post_type): bool
    {
        return in_array($post_type, self::getEnabledPostTypes(), true);
    }

    public static function getPlayerPositions(): array
    {
        return [
                'before_content' => __('Top of content (default)', 'ats-moknah-article-to-speech'),
                'after_content' => __('Bottom of content', 'ats-moknah-article-to-speech'),
                'before_element' => __('Before a custom element', 'ats-moknah-article-to-speech'),
                'after_element' => __('After a custom element', 'ats-moknah-article-to-speech'),
        ];
    }

    /** Positions that need a CSS selector. */
    public static function positionNeedsSelector(string $position): bool
    {
        return in_array($position, ['before_element', 'after_element'], true);
    }

    /**
     * Custom CSS selector used by the before/after element positions for a post type.
     */
    public static function getPlayerSelector(string $post_type = 'post'): string
    {
        $selectors = get_option('ats_moknah_player_selectors', []);
        $sel = is_array($selectors) && isset($selectors[$post_type]) ? (string)$selectors[$post_type] : '';
        return (string)apply_filters('ats_moknah_player_selector', $sel, $post_type);
    }

    public static function sanitizeSelector(string $selector): string
    {
        $selector = trim(wp_strip_all_tags($selector));
        // A CSS selector never needs these; strip anything that could break out of an attribute/script.
        $selector = str_replace(['<', '>', '{', '}', ';', '\\', '`'], '', $selector);
        return mb_substr($selector, 0, 200);
    }

    public static function sanitizePlayerSelectorsSetting($input): array
    {
        if (!is_array($input)) {
            return [];
        }
        $available = self::getAvailablePostTypes();
        $clean = [];
        foreach ($input as $type => $sel) {
            $type = sanitize_key((string)$type);
            if (!isset($available[$type])) continue;
            $sel = self::sanitizeSelector((string)$sel);
            if ($sel !== '') {
                $clean[$type] = $sel;
            }
        }
        return $clean;
    }

    /**
     * Player position for a given post type (each type has its own position).
     */
    public static function getPlayerPosition(string $post_type = 'post'): string
    {
        $positions = get_option('ats_moknah_player_positions', []);
        $pos = is_array($positions) && isset($positions[$post_type]) ? (string)$positions[$post_type] : 'before_content';
        $pos = (string)apply_filters('ats_moknah_player_position', $pos, $post_type);
        if (!array_key_exists($pos, self::getPlayerPositions())) {
            return 'before_content'; // includes legacy 'after_byline' / 'shortcode'
        }
        // An element position without a selector falls back to the top of the content.
        if (self::positionNeedsSelector($pos) && self::getPlayerSelector($post_type) === '') {
            return 'before_content';
        }
        return $pos;
    }

    public static function sanitizePostTypesSetting($input): array
    {
        if (!is_array($input)) {
            return [];
        }
        $available = array_keys(self::getAvailablePostTypes());
        $clean = array_map('sanitize_key', array_map('strval', $input));
        return array_values(array_unique(array_intersect($clean, $available)));
    }

    public static function sanitizePlayerPositionsSetting($input): array
    {
        if (!is_array($input)) {
            return [];
        }
        $available = self::getAvailablePostTypes();
        $allowed = self::getPlayerPositions();
        $clean = [];
        foreach ($input as $type => $pos) {
            $type = sanitize_key((string)$type);
            $pos = sanitize_key((string)$pos);
            if (isset($available[$type]) && isset($allowed[$pos])) {
                $clean[$type] = $pos;
            }
        }
        return $clean;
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
        $post_id = 0;
        try {
            if (!check_ajax_referer('atsmoknah_ajax', 'nonce', false)) {
                throw new GenerationException('session_expired');
            }

            $post_id = intval($_POST['post_id'] ?? 0);
            $post = $post_id ? get_post($post_id) : null;
            if (!$post) {
                throw new GenerationException('post_not_found');
            }

            if (!current_user_can('edit_post', $post_id)) {
                throw new GenerationException('permission_denied');
            }

            // A generation that is still running (or queued) cannot be started again.
            $current_status = get_post_meta($post_id, '_ats_moknah_status', true);
            $started_at = get_post_meta($post_id, '_ats_moknah_started_at', true);
            $timeout = 300; // 5 minutes

            if (in_array($current_status, ['preprocessing', 'processing', 'queued'], true) && $started_at) {
                if ((time() - (int)$started_at) < $timeout) {
                    throw new GenerationException('already_processing');
                }
                // Nothing came back in time: release the post so it can be retried.
                Errors::markFailed($post_id, 'generation_timeout');
            }

            $enabled = isset($_POST['ats_moknah_enabled']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_enabled'])) : '0';
            $enabled = $enabled === '1' ? '1' : '0';
            update_post_meta($post_id, '_ats_moknah_enabled', $enabled);
            if ($enabled !== '1') {
                throw new GenerationException('not_enabled');
            }

            // The article language is required: it decides which preprocessing is offered.
            $language_raw = isset($_POST['ats_moknah_language']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_language'])) : '';
            if ($language_raw === '') {
                throw new GenerationException('language_required');
            }
            $language = Languages::normalize($language_raw);
            if ($language === '') {
                throw new GenerationException('language_invalid', $language_raw);
            }
            update_post_meta($post_id, Languages::META_KEY, $language);

            // Tashkeel ("2") exists for Arabic only; any other language is sent without it.
            $preprocess = isset($_POST['ats_moknah_preprocessing']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_preprocessing'])) : '0';
            $preprocess = ($preprocess === '2' && Languages::supportsTashkeel($language)) ? '2' : '0';
            update_post_meta($post_id, '_ats_moknah_preprocessing', $preprocess);

            $api_key = get_option('ats_moknah_api_key');
            if (empty($api_key)) {
                throw new GenerationException('api_key_missing');
            }

            $voice = isset($_POST['ats_moknah_voice_id']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_voice_id'])) : '';

            if ($voice) {
                $voices = self::getVoices();
                if (empty($voices)) {
                    throw new GenerationException('voices_unavailable');
                }

                if (!array_key_exists($voice, $voices)) {
                    throw new GenerationException('voice_unavailable', $voice);
                }

                update_post_meta($post_id, '_ats_moknah_voice_id', $voice);
            }

            $content = trim(wp_strip_all_tags(strip_shortcodes($post->post_content)));
            if ($content === '') {
                throw new GenerationException('content_empty');
            }

            if (self::textLength($content) < 50) {
                throw new GenerationException('content_too_short');
            }
            update_post_meta($post_id, '_ats_moknah_started_at', time());
            self::generateTTS($post_id);
            wp_send_json_success([
                    'message' => __('Audio generation started. This usually takes a few minutes.', 'ats-moknah-article-to-speech'),
                    'status' => 'processing'
            ]);

        } catch (GenerationException $e) {
            $error = Errors::describe($e->getErrorCode(), $e->getDetails());
        } catch (\Throwable $e) {
            $error = Errors::describe('unknown', $e->getMessage());
        }

        // Tells the editor whether the post itself is now marked failed, or the request was only refused.
        $error['post_status'] = $post_id ? (string)get_post_meta($post_id, '_ats_moknah_status', true) : '';
        wp_send_json_error($error);
    }

    /** Characters, not bytes: Arabic letters are two bytes each. */
    private static function textLength(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }

    /** Styled play / seek / time player for admin <audio data-ats-player> elements. */
    private static function enqueueAudioPlayer(): void
    {
        wp_enqueue_script('ats-moknah-audio-player', ATS_MOKNAH_URL . 'assets/js/audio-player.js', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/js/audio-player.js'), true);
        wp_localize_script('ats-moknah-audio-player', 'atsMoknahAudioPlayer', [
                'i18n' => [
                        'play' => __('Play', 'ats-moknah-article-to-speech'),
                        'pause' => __('Pause', 'ats-moknah-article-to-speech'),
                        'position' => __('Audio position', 'ats-moknah-article-to-speech'),
                ],
        ]);
    }

    public static function enqueueAdminAssets($hook)
    {
        if (strpos((string)$hook, 'ats-moknah-player-design') !== false) {
            // Needed for the background image picker on player design page.
            wp_enqueue_media();
            // Highlighter styles for the live highlighter demo.
            wp_enqueue_script('moknah-highlighter', ATS_MOKNAH_URL . 'assets/js/moknah-highlighter.js', [], filemtime(ATS_MOKNAH_PATH . 'assets/js/moknah-highlighter.js'), true);
            // WordPress' built-in CodeMirror for the Custom CSS box (false if the user turned syntax highlighting off).
            $code_editor = function_exists('wp_enqueue_code_editor')
                    ? wp_enqueue_code_editor(['type' => 'text/css', 'codemirror' => ['lineWrapping' => true, 'indentUnit' => 2, 'tabSize' => 2]])
                    : false;
            $default_css_file = ATS_MOKNAH_PATH . 'assets/css/mk-mp-d1.css';
            wp_add_inline_script('jquery-core',
                    'window.atsMoknahCssEditorSettings=' . wp_json_encode($code_editor ?: null) . ';'
                    . 'window.atsMoknahDefaultPlayerCss=' . wp_json_encode(file_exists($default_css_file) ? (string)file_get_contents($default_css_file) : '', JSON_HEX_TAG) . ';'
                    . 'window.atsMoknahDefaultPlayerCssVersion=' . wp_json_encode(PlayerDesignAdmin::defaultPlayerCssVersion()) . ';');
            // 1.5.0 look: Moknah header, preset cards, switches and colour fields.
            wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/css/admin.css'));
            wp_enqueue_style('ats-moknah-player-design', ATS_MOKNAH_URL . 'assets/css/player-design.css', ['ats-moknah-admin'], (string)filemtime(ATS_MOKNAH_PATH . 'assets/css/player-design.css'));
            wp_enqueue_script('ats-moknah-player-design', ATS_MOKNAH_URL . 'assets/js/player-design.js', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/js/player-design.js'), true);
            wp_localize_script('ats-moknah-player-design', 'atsMoknahPlayerDesign', [
                    'i18n' => [
                            'builtIn' => __('Built-in presets', 'ats-moknah-article-to-speech'),
                            'mine' => __('Your presets', 'ats-moknah-article-to-speech'),
                            'published' => __('Published', 'ats-moknah-article-to-speech'),
                            'selected' => __('Selected', 'ats-moknah-article-to-speech'),
                    ],
            ]);
            return;
        }

        if ($hook === 'toplevel_page_ats-moknah-article-to-speech') {
            wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/css/admin.css'));
            wp_enqueue_script('ats-moknah-settings', ATS_MOKNAH_URL . 'assets/js/settings.js', ['jquery'], (string)filemtime(ATS_MOKNAH_PATH . 'assets/js/settings.js'), true);
            self::enqueueVoicePicker();
            wp_localize_script('ats-moknah-settings', 'atsmoknahSettings', [
                    'ajaxUrl' => esc_url(admin_url('admin-ajax.php')),
                    'nonce' => wp_create_nonce('atsmoknah_settings_nonce')
            ]);
            // Voice samples are played inside the voice picker, so there is no separate preview player.
            $settings_inline_js = "jQuery(function($){ $(document).on('change', '.ats-pt-toggle', function(){ $(this).closest('tr').toggleClass('is-enabled', this.checked).toggleClass('is-disabled', !this.checked); });"
                    . " $(document).on('change', '.ats-pt-position', function(){ var needs = this.value === 'before_element' || this.value === 'after_element'; var box = $(this).siblings('.ats-pt-selector'); box.toggleClass('is-hidden', !needs); if (needs) { box.find('input').trigger('focus'); } }); });";
            wp_add_inline_script('ats-moknah-settings', $settings_inline_js);
            return;
        }

        if ($hook === 'post.php' || $hook === 'post-new.php') {
            wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/css/admin.css'));
            self::enqueueAudioPlayer();
            self::enqueueVoicePicker();
            self::enqueueLanguagePicker();
            wp_enqueue_script(
                    'ats-moknah-admin',
                    ATS_MOKNAH_URL . 'assets/js/admin.js',
                    ['jquery', 'wp-i18n'],
                    (string)filemtime(ATS_MOKNAH_PATH . 'assets/js/admin.js'),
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
                    'errors' => self::$errors,
                    'tashkeelLanguages' => Languages::tashkeelLanguages(),
                    'errorCatalog' => Errors::all(),
                    'i18n' => [
                            'cancel' => __('Cancel', 'ats-moknah-article-to-speech'),
                            'confirmTitle' => __('Generate audio for this post?', 'ats-moknah-article-to-speech'),
                            'confirmBody' => __('The saved version of this post will be converted to audio. This usually takes a few minutes.', 'ats-moknah-article-to-speech'),
                            'confirmButton' => __('Generate audio', 'ats-moknah-article-to-speech'),
                            'summaryLanguage' => __('Language', 'ats-moknah-article-to-speech'),
                            'summaryVoice' => __('Voice', 'ats-moknah-article-to-speech'),
                            'summaryTashkeel' => __('Arabic Tashkeel', 'ats-moknah-article-to-speech'),
                            'on' => __('On', 'ats-moknah-article-to-speech'),
                            'off' => __('Off', 'ats-moknah-article-to-speech'),
                            'defaultVoice' => __('Default voice', 'ats-moknah-article-to-speech'),
                            'starting' => __('Starting…', 'ats-moknah-article-to-speech'),
                            'processing' => __('Processing...', 'ats-moknah-article-to-speech'),
                            'regenerate' => __('Regenerate Audio', 'ats-moknah-article-to-speech'),
                            'tryAgain' => __('Try Again', 'ats-moknah-article-to-speech'),
                            /* translators: %s: remaining time, e.g. 4:59 */
                            'retryIn' => __('Retry in %s', 'ats-moknah-article-to-speech'),
                            'completed' => __('Audio is ready.', 'ats-moknah-article-to-speech'),
                            'technicalDetails' => __('Technical details', 'ats-moknah-article-to-speech'),
                            'failed' => __('Failed', 'ats-moknah-article-to-speech'),
                    ],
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
        <div class="wrap ats-s ats-pd">
            <header class="ats-s-hero">
                <div class="ats-s-hero__brand">
                    <img src="<?php echo esc_url(ATS_MOKNAH_URL . 'assets/images/logo-mark.svg'); ?>"
                         alt="<?php esc_attr_e('Moknah Logo', 'ats-moknah-article-to-speech'); ?>"
                         class="ats-settings-logo">
                    <div>
                        <h1><?php esc_html_e('Player Design', 'ats-moknah-article-to-speech'); ?></h1>
                        <p class="ats-pd-hero__sub"><?php esc_html_e('Customize player text, colors, states, and icons with a live preview.', 'ats-moknah-article-to-speech'); ?></p>
                        <div class="ats-s-status">
                            <span class="ats-s-chip is-ok" id="ats-pd-published-chip"<?php echo $published_preset_name === '' ? ' hidden' : ''; ?>><span class="ats-s-dot" aria-hidden="true"></span><?php esc_html_e('Published', 'ats-moknah-article-to-speech'); ?>: <bdi id="ats-pd-published-name"><?php echo esc_html($published_preset_name); ?></bdi></span>
                        </div>
                    </div>
                </div>
                <nav class="ats-s-links" aria-label="<?php esc_attr_e('ATS Moknah', 'ats-moknah-article-to-speech'); ?>">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-article-to-speech')); ?>"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><?php esc_html_e('Settings', 'ats-moknah-article-to-speech'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-analytics')); ?>"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e('Analytics', 'ats-moknah-article-to-speech'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=' . Feedback::PAGE_SLUG)); ?>"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e('Listener Feedback', 'ats-moknah-article-to-speech'); ?></a>
                </nav>
            </header>
            <hr class="wp-header-end">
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
            <div id="ats-live-modal" class="ats-overwrite-modal" hidden>
                <div class="ats-overwrite-dialog ats-pd-live-dialog" role="dialog" aria-modal="true" aria-labelledby="ats-live-title" aria-describedby="ats-live-message">
                    <span class="ats-pd-live-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M12 3 2 20h20L12 3zm-1 6h2v6h-2V9zm0 8h2v2h-2v-2z"/></svg></span>
                    <h3 id="ats-live-title"><?php esc_html_e('This preset is live on your site', 'ats-moknah-article-to-speech'); ?></h3>
                    <p id="ats-live-message"></p>
                    <div class="ats-overwrite-actions">
                        <button type="button" class="button"
                                id="ats-live-cancel"><?php esc_html_e('Cancel', 'ats-moknah-article-to-speech'); ?></button>
                        <button type="button" class="button"
                                id="ats-live-copy"><?php esc_html_e('Save as a copy', 'ats-moknah-article-to-speech'); ?></button>
                        <button type="button" class="button button-primary"
                                id="ats-live-publish"><?php esc_html_e('Save and publish', 'ats-moknah-article-to-speech'); ?></button>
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

                .ats-hl-layout { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
                .ats-hl-demo { padding: 14px 16px; border-radius: 10px; font-size: 16px; line-height: 2; border: 1px solid #dcdcde; }
                .ats-hl-demo.is-light { background: #ffffff; color: #1d2327; }
                .ats-hl-demo.is-dark { background: #16181d; color: #e6e8eb; border-color: #16181d; font-family: Tahoma, Arial, sans-serif; margin-top: 8px; }
                .ats-hl-demo-wrap .ats-help { margin-top: 6px; }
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

                .ats-css-tabs { display: flex; gap: 4px; margin-bottom: 12px; border-bottom: 1px solid #dcdcde; }
                .ats-css-tab {
                    display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; margin-bottom: -1px;
                    border: 1px solid transparent; border-radius: 6px 6px 0 0; background: none;
                    font-size: 13px; font-weight: 600; color: #50575e; cursor: pointer;
                }
                .ats-css-tab.is-active { border-color: #dcdcde; border-bottom-color: #fff; background: #fff; color: #1d2327; }
                .ats-css-tab-badge { padding: 1px 7px; border-radius: 999px; background: #fcf0e3; color: #8a4b00; font-size: 10px; font-weight: 700; }
                .ats-base-css-bar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
                .ats-base-css-status { font-size: 12px; font-weight: 600; color: #50575e; }
                .ats-base-css-status.is-edited { color: #8a4b00; }
                .ats-base-css-actions { display: inline-flex; gap: 8px; align-items: center; }
                .ats-base-css-warning {
                    margin-bottom: 10px; padding: 8px 10px; border-inline-start: 3px solid #dba617;
                    border-radius: 4px; background: #fcf9e8; font-size: 12px; line-height: 1.45;
                }
                #ats-custom-css-accordion .ats-base-css-wrap.is-readonly .CodeMirror { background: #f6f7f7; }
                #ats-custom-css-accordion .ats-base-css-wrap .CodeMirror { height: 420px; }
                .ats-css-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 4px 0 10px; }
                .ats-css-chips-label { font-size: 12px; font-weight: 600; color: #50575e; margin-inline-end: 2px; }
                .ats-css-chip {
                    padding: 3px 9px; border: 1px solid #c3c4c7; border-radius: 999px; background: #fff;
                    font-size: 11px; line-height: 18px; color: #2c3338; cursor: pointer;
                }
                .ats-css-chip:hover, .ats-css-chip:focus-visible { border-color: #2271b1; color: #2271b1; outline: none; }
                .ats-custom-css {
                    width: 100%; min-height: 220px; font-family: Menlo, Consolas, monospace; font-size: 12px;
                    border-radius: 6px; direction: ltr; text-align: left;
                }
                #ats-custom-css-accordion .CodeMirror {
                    height: 260px; border: 1px solid #c3c4c7; border-radius: 6px; font-size: 12px; direction: ltr; text-align: left;
                }
                #ats-custom-css-accordion .CodeMirror-focused { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
                .ats-css-footer { display: flex; justify-content: space-between; gap: 12px; margin-top: 6px; }
                .ats-css-tip { margin: 0; }
                .ats-css-count { font-size: 11px; color: #8c8f94; white-space: nowrap; font-variant-numeric: tabular-nums; }
                .ats-css-count.is-over { color: #d63638; font-weight: 600; }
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
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M12 3 3 8l9 5 9-5-9-5z"/><path d="m3 13 9 5 9-5"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Presets', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('Start from a ready-made look, then save your own.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
                        <div class="ats-accordion-content">
                            <?php /* Filled by player-design.js from the preset list below: one card per preset. */ ?>
                            <div class="ats-pd-gallery" id="ats-pd-gallery" hidden></div>
                            <div class="ats-presets-actions">
                                <select id="ats-preset-list" aria-label="<?php esc_attr_e('Presets', 'ats-moknah-article-to-speech'); ?>">
                                    <option value=""><?php esc_html_e('Select a preset…', 'ats-moknah-article-to-speech'); ?></option>
                                </select>
                                <span id="ats-published-badge" class="ats-published-badge"
                                      hidden><?php esc_html_e('Published', 'ats-moknah-article-to-speech'); ?></span>
                                <button type="button" class="button button-primary"
                                        id="ats-preset-publish"><?php esc_html_e('Publish', 'ats-moknah-article-to-speech'); ?></button>
                                <span class="ats-pd-actions-end">
                                <button type="button" class="button"
                                        id="ats-preset-export"><?php esc_html_e('Export', 'ats-moknah-article-to-speech'); ?></button>
                                <label class="button"
                                       for="ats-preset-import"><?php esc_html_e('Import', 'ats-moknah-article-to-speech'); ?></label>
                                <input type="file" id="ats-preset-import" accept="application/json"
                                       style="display:none;">
                                <button type="button" class="button"
                                        id="ats-preset-delete"><?php esc_html_e('Delete', 'ats-moknah-article-to-speech'); ?></button>
                                </span>
                            </div>
                            <p class="ats-help ats-pd-publish-help"><?php esc_html_e('Publish puts the selected preset on your site. Save your changes as a preset first.', 'ats-moknah-article-to-speech'); ?></p>
                            <div class="ats-presets-row">
                                <label for="ats-preset-name" class="ats-pd-label"><?php esc_html_e('Save current design as', 'ats-moknah-article-to-speech'); ?></label>
                                <span class="ats-pd-saveas">
                                <input type="text" id="ats-preset-name"
                                       placeholder="<?php esc_attr_e('Preset name…', 'ats-moknah-article-to-speech'); ?>">
                                <button type="button" class="button"
                                        id="ats-preset-save"><?php esc_html_e('Save', 'ats-moknah-article-to-speech'); ?></button>
                                </span>
                            </div>
                        </div>
                    </details>

                    <!-- 2. APPEARANCE: Colors + Background Image -->
                    <details class="ats-accordion" open>
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M12 3.5s6 6.4 6 10.5a6 6 0 0 1-12 0c0-4.1 6-10.5 6-10.5z"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Appearance', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('Colors for the dark and light player, and an optional background image.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
                        <div class="ats-accordion-content">

                            <div class="ats-subgroup">
                                <h4><?php esc_html_e('Player Colors', 'ats-moknah-article-to-speech'); ?></h4>
                                <div class="ats-palette-grid">
                                    <div class="ats-palette-col is-dark">
                                        <h4><span class="ats-pd-dot is-dark" aria-hidden="true"></span><?php esc_html_e('Dark Theme', 'ats-moknah-article-to-speech'); ?></h4>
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
                                        <h4><span class="ats-pd-dot is-light" aria-hidden="true"></span><?php esc_html_e('Light Theme', 'ats-moknah-article-to-speech'); ?></h4>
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
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M4 6h9m4 0h3M4 12h3m4 0h9M4 18h11m4 0h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Player Settings', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('What readers see first, and which buttons the player shows.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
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

                    <!-- 3b. HIGHLIGHTER -->
                    <details class="ats-accordion" id="ats-hl-accordion">
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m14.5 4.5 5 5-9 9h-5v-5z"/><path d="M4 21h16"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Highlighter', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('How the word being read is marked in the article.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
                        <div class="ats-accordion-content">
                            <p class="ats-help"><?php esc_html_e('How the word being read is highlighted in your article. Each built-in preset comes with matching highlighter colors.', 'ats-moknah-article-to-speech'); ?></p>
                            <div class="ats-hl-layout">
                                <div class="ats-field-grid">
                                    <label><?php esc_html_e('Style', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-hl-style">
                                            <option value="underline"><?php esc_html_e('Underline', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="marker"><?php esc_html_e('Marker pen', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="pill"><?php esc_html_e('Pill', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="box"><?php esc_html_e('Outline box', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="glow"><?php esc_html_e('Glow', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="text"><?php esc_html_e('Text color only', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Animation', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-hl-animation">
                                            <option value="slide"><?php esc_html_e('Slide in', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="fade"><?php esc_html_e('Fade', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="pop"><?php esc_html_e('Pop', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="pulse"><?php esc_html_e('Slide in + pulse', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="none"><?php esc_html_e('None', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Speed', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-hl-speed">
                                            <option value="fast"><?php esc_html_e('Fast', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="normal"><?php esc_html_e('Normal', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="slow"><?php esc_html_e('Slow', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label><?php esc_html_e('Highlight color', 'ats-moknah-article-to-speech'); ?>
                                        <input type="color" id="ats-hl-color" value="#f6a21f"></label>
                                    <label id="ats-hl-text-mode-field"><?php esc_html_e('Highlighted text', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-hl-text-mode">
                                            <option value="page"><?php esc_html_e('Keep page text color', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="custom"><?php esc_html_e('Custom color', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label id="ats-hl-text-field"><?php esc_html_e('Highlighted text color', 'ats-moknah-article-to-speech'); ?>
                                        <input type="color" id="ats-hl-text" value="#000000"></label>
                                    <label><?php esc_html_e('Bold highlighted word', 'ats-moknah-article-to-speech'); ?>
                                        <select id="ats-hl-bold">
                                            <option value="1"><?php esc_html_e('On', 'ats-moknah-article-to-speech'); ?></option>
                                            <option value="0"><?php esc_html_e('Off', 'ats-moknah-article-to-speech'); ?></option>
                                        </select></label>
                                    <label id="ats-hl-thickness-field"><?php esc_html_e('Line thickness', 'ats-moknah-article-to-speech'); ?>
                                        <input type="range" id="ats-hl-thickness" min="1" max="6" step="1" value="3"></label>
                                </div>
                                <div class="ats-hl-demo-wrap" aria-hidden="true">
                                    <div class="ats-hl-demo is-light" dir="ltr"><span class="moknah-word">Readers</span> <span class="moknah-word">can</span> <span class="moknah-word">listen</span> <span class="moknah-word">to</span> <span class="moknah-word">every</span> <span class="moknah-word">article</span> <span class="moknah-word">while</span> <span class="moknah-word">they</span> <span class="moknah-word">read.</span></div>
                                    <div class="ats-hl-demo is-dark" dir="rtl"><span class="moknah-word">يستطيع</span> <span class="moknah-word">القرّاء</span> <span class="moknah-word">الاستماع</span> <span class="moknah-word">إلى</span> <span class="moknah-word">كل</span> <span class="moknah-word">مقال</span> <span class="moknah-word">أثناء</span> <span class="moknah-word">القراءة.</span></div>
                                    <p class="ats-help"><?php esc_html_e('Preview on a light and a dark page. Words are also highlighted in the article preview while audio plays.', 'ats-moknah-article-to-speech'); ?></p>
                                </div>
                            </div>
                        </div>
                    </details>

                    <!-- 4. CAR MODE -->
                    <details class="ats-accordion">
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M3.5 17v-4l2-6h13l2 6v4z"/><path d="M3.5 13h17"/><circle cx="7.5" cy="15.2" r=".6"/><circle cx="16.5" cy="15.2" r=".6"/><path d="M6 17v2m12-2v2"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Car Mode', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('The large full-screen player for listening on the go.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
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
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m12 3.5 2.5 5.3 5.8.8-4.2 4 1 5.7-5.1-2.7-5.1 2.7 1-5.7-4.2-4 5.8-.8z"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Icons', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('Font Awesome icons on the player buttons.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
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
                    <details class="ats-accordion" id="ats-custom-css-accordion">
                        <summary><span class="ats-summary-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m8.5 7-5 5 5 5m7-10 5 5-5 5"/></svg></span><span class="ats-summary-text"><span class="ats-summary-title"><?php esc_html_e('Custom CSS', 'ats-moknah-article-to-speech'); ?></span><span class="ats-summary-desc"><?php esc_html_e('Your own CSS on top of the player styles.', 'ats-moknah-article-to-speech'); ?></span></span><span class="ats-summary-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="m6 9 6 6 6-6"/></svg></span></summary>
                        <div class="ats-accordion-content">
                            <div class="ats-css-tabs" role="tablist">
                                <button type="button" class="ats-css-tab is-active" role="tab" aria-selected="true" data-css-tab="extra"><?php esc_html_e('Additional CSS', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-tab" role="tab" aria-selected="false" data-css-tab="base">
                                    <?php esc_html_e('Player stylesheet', 'ats-moknah-article-to-speech'); ?>
                                    <span class="ats-css-tab-badge" id="ats-base-css-badge" hidden><?php esc_html_e('Edited', 'ats-moknah-article-to-speech'); ?></span>
                                </button>
                            </div>

                            <div class="ats-css-panel" data-css-panel="extra">
                            <p class="ats-help"><?php esc_html_e('Add your own CSS on top of the player styles. It previews live and is saved with the preset; Publish to apply it on your site.', 'ats-moknah-article-to-speech'); ?></p>
                            <div class="ats-css-chips" aria-label="<?php esc_attr_e('Insert a selector', 'ats-moknah-article-to-speech'); ?>">
                                <span class="ats-css-chips-label"><?php esc_html_e('Insert:', 'ats-moknah-article-to-speech'); ?></span>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1"><?php esc_html_e('Player', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1.mk-mp-theme-dark"><?php esc_html_e('Dark theme', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1.mk-mp-theme-light"><?php esc_html_e('Light theme', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1.mk-mp-pinned"><?php esc_html_e('Pinned (sticky)', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1 .mk-mp-d1-play-pause"><?php esc_html_e('Play button', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1 .mk-mp-d1-title"><?php esc_html_e('Title', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1 .mk-mp-d1-progress-container"><?php esc_html_e('Progress bar', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1 .mk-mp-d1-visualizer"><?php esc_html_e('Visualizer', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1 .mk-mp-d1-icon-btn"><?php esc_html_e('Icon buttons', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="#mk-mp-d1 .mk-mp-d1-signature"><?php esc_html_e('Signature', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet=".mk-mp-d1-floating-stop"><?php esc_html_e('Floating button', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet=".mk-mp-d1-car-mode"><?php esc_html_e('Car mode', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet=".moknah-word.highlight"><?php esc_html_e('Highlighted word', 'ats-moknah-article-to-speech'); ?></button>
                                <button type="button" class="ats-css-chip" data-snippet="@media (max-width: 600px)"><?php esc_html_e('Mobile only', 'ats-moknah-article-to-speech'); ?></button>
                            </div>
                            <textarea id="ats-custom-css" class="ats-custom-css" rows="12" dir="ltr" spellcheck="false"
                                      placeholder="#mk-mp-d1 .mk-mp-d1-title {&#10;  font-size: 18px;&#10;  letter-spacing: .3px;&#10;}"></textarea>
                            <div class="ats-css-footer">
                                <span class="ats-help ats-css-tip"><?php esc_html_e('Tip: start rules with #mk-mp-d1 so they only affect the player. Use !important if a built-in style wins.', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-css-count" id="ats-custom-css-count">0 / 30000</span>
                            </div>
                            </div>

                            <div class="ats-css-panel" data-css-panel="base" hidden>
                                <p class="ats-help"><?php esc_html_e('The player\'s full built-in stylesheet. Customize it to change or remove any existing rule; your copy replaces the plugin\'s file on the site after you Publish.', 'ats-moknah-article-to-speech'); ?></p>
                                <div class="ats-base-css-bar">
                                    <span class="ats-base-css-status" id="ats-base-css-status"></span>
                                    <span class="ats-base-css-actions">
                                        <button type="button" class="button button-secondary" id="ats-base-css-edit"><?php esc_html_e('Customize stylesheet', 'ats-moknah-article-to-speech'); ?></button>
                                        <button type="button" class="button button-link-delete" id="ats-base-css-reset" hidden><?php esc_html_e('Reset to default', 'ats-moknah-article-to-speech'); ?></button>
                                    </span>
                                </div>
                                <div class="ats-base-css-warning" id="ats-base-css-outdated" hidden>
                                    <?php esc_html_e('The plugin\'s default stylesheet has changed (plugin update) since this copy was edited. New fixes won\'t apply until you reset or merge them in.', 'ats-moknah-article-to-speech'); ?>
                                </div>
                                <textarea id="ats-base-css" class="ats-custom-css ats-base-css" rows="18" dir="ltr" spellcheck="false" readonly></textarea>
                                <div class="ats-css-footer">
                                    <span class="ats-help ats-css-tip"><?php esc_html_e('While you use an edited copy, plugin updates to the player styles won\'t reach your site. Prefer "Additional CSS" for small changes.', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-css-count" id="ats-base-css-count"></span>
                                </div>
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
                            'baseCssDefault' => __('Using the plugin\'s default stylesheet (read-only).', 'ats-moknah-article-to-speech'),
                            'baseCssEdited' => __('Using your edited stylesheet.', 'ats-moknah-article-to-speech'),
                            'baseCssResetConfirm' => __('Discard your edited stylesheet and go back to the plugin default?', 'ats-moknah-article-to-speech'),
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
                            /* translators: %s: preset name */
                            'livePresetMessage' => __('“%s” is the preset your site uses now. Save your changes as a copy, or save and publish them so readers see them right away.', 'ats-moknah-article-to-speech'),
                            /* translators: %s: preset name */
                            'presetCopyName' => __('%s (copy)', 'ats-moknah-article-to-speech'),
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

					// Saving over the published preset: warn, then save as a copy or save and publish.
					var liveModal = document.getElementById('ats-live-modal');
					var pendingLiveName = '';

					function hideLiveModal() {
						if (!liveModal) return;
						liveModal.setAttribute('hidden', 'hidden');
						pendingLiveName = '';
					}

					function showLiveModal(name) {
						if (!liveModal) return;
						pendingLiveName = name;
						document.getElementById('ats-live-message').textContent = formatI18n(atsDesignI18n.livePresetMessage, name);
						liveModal.removeAttribute('hidden');
						document.getElementById('ats-live-publish').focus();
					}

					function copyPresetName(name) {
						var presets = getPresets();
						var base = formatI18n(atsDesignI18n.presetCopyName, name);
						var candidate = base;
						for (var i = 2; presets[candidate] || isBuiltInPresetName(candidate); i++) {
							candidate = base + ' ' + i;
						}
						return candidate;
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

					// ---- Custom CSS editor ----
					var customCssTextarea = document.getElementById('ats-custom-css');
					var customCssCount = document.getElementById('ats-custom-css-count');
					var customCssEditor = null;
					var CUSTOM_CSS_MAX = 30000;
					var customCssTimer = null;

					function getCustomCss() {
						if (customCssEditor) return customCssEditor.getValue();
						return customCssTextarea ? customCssTextarea.value : '';
					}

					function updateCustomCssCount() {
						if (!customCssCount) return;
						var len = getCustomCss().length;
						customCssCount.textContent = len + ' / ' + CUSTOM_CSS_MAX;
						customCssCount.classList.toggle('is-over', len > CUSTOM_CSS_MAX);
					}

					function setCustomCss(value) {
						value = value || '';
						if (customCssEditor) {
							if (customCssEditor.getValue() !== value) customCssEditor.setValue(value);
						} else if (customCssTextarea) {
							customCssTextarea.value = value;
						}
						updateCustomCssCount();
					}

					function onCustomCssChanged() {
						updateCustomCssCount();
						clearTimeout(customCssTimer);
						customCssTimer = setTimeout(function () { applyDesign(); }, 250);
					}

					function insertCssSnippet(selector) {
						var block = selector + ' {\n  \n}\n';
						if (customCssEditor) {
							var doc = customCssEditor.getDoc();
							var cur = doc.getCursor();
							var prefix = (cur.ch > 0 || doc.getLine(cur.line)) ? '\n' : '';
							doc.replaceRange(prefix + block, cur);
							var target = { line: cur.line + (prefix ? 1 : 0) + 1, ch: 2 };
							doc.setCursor(target);
							customCssEditor.focus();
						} else if (customCssTextarea) {
							var start = customCssTextarea.selectionStart || 0;
							var val = customCssTextarea.value;
							var pre = (start > 0 && val.charAt(start - 1) !== '\n') ? '\n' : '';
							customCssTextarea.value = val.slice(0, start) + pre + block + val.slice(start);
							var caret = start + pre.length + selector.length + 5;
							customCssTextarea.focus();
							customCssTextarea.setSelectionRange(caret, caret);
						}
						onCustomCssChanged();
					}

					function initCustomCssEditor() {
						if (customCssEditor || !customCssTextarea) return;
						if (!(window.wp && wp.codeEditor && window.atsMoknahCssEditorSettings)) return; // plain textarea fallback
						var cmInstance = wp.codeEditor.initialize(customCssTextarea, window.atsMoknahCssEditorSettings);
						customCssEditor = cmInstance && cmInstance.codemirror ? cmInstance.codemirror : null;
						if (!customCssEditor) return;
						customCssEditor.on('change', onCustomCssChanged);
						var cssAccordion = document.getElementById('ats-custom-css-accordion');
						if (cssAccordion) {
							cssAccordion.addEventListener('toggle', function () {
								if (cssAccordion.open) setTimeout(function () { customCssEditor.refresh(); }, 0);
							});
						}
					}

					if (customCssTextarea) {
						customCssTextarea.addEventListener('input', onCustomCssChanged);
						// Code editor scripts load in the footer, after this inline script.
						if (window.wp && wp.codeEditor) {
							initCustomCssEditor();
						} else {
							window.addEventListener('load', initCustomCssEditor);
						}
						document.querySelectorAll('.ats-css-chip').forEach(function (chip) {
							chip.addEventListener('click', function () {
								insertCssSnippet(chip.getAttribute('data-snippet'));
							});
						});
						updateCustomCssCount();
					}

					// ---- Player stylesheet (full base CSS) editor ----
					var DEFAULT_PLAYER_CSS = window.atsMoknahDefaultPlayerCss || '';
					var DEFAULT_PLAYER_CSS_VERSION = window.atsMoknahDefaultPlayerCssVersion || '';
					var BASE_CSS_MAX = 200000;
					var baseCssTextarea = document.getElementById('ats-base-css');
					var baseCssEditor = null;
					var baseCssEdited = false;      // true = site uses the edited copy
					var baseCssVersion = '';        // default-file hash at the time the copy was made
					var baseCssTimer = null;

					function getBaseCssValue() {
						if (baseCssEditor) return baseCssEditor.getValue();
						return baseCssTextarea ? baseCssTextarea.value : '';
					}
					function getBaseCss() {
						return baseCssEdited ? getBaseCssValue() : '';
					}
					function setBaseEditorValue(value) {
						if (baseCssEditor) {
							if (baseCssEditor.getValue() !== value) baseCssEditor.setValue(value);
						} else if (baseCssTextarea) {
							baseCssTextarea.value = value;
						}
					}
					function refreshBaseCssUi() {
						var status = document.getElementById('ats-base-css-status');
						var editBtn = document.getElementById('ats-base-css-edit');
						var resetBtn = document.getElementById('ats-base-css-reset');
						var badge = document.getElementById('ats-base-css-badge');
						var outdated = document.getElementById('ats-base-css-outdated');
						var count = document.getElementById('ats-base-css-count');
						var wrap = baseCssTextarea ? baseCssTextarea.parentNode : null;
						if (status) {
							status.textContent = baseCssEdited ? atsDesignI18n.baseCssEdited : atsDesignI18n.baseCssDefault;
							status.classList.toggle('is-edited', baseCssEdited);
						}
						if (editBtn) editBtn.hidden = baseCssEdited;
						if (resetBtn) resetBtn.hidden = !baseCssEdited;
						if (badge) badge.hidden = !baseCssEdited;
						if (outdated) outdated.hidden = !(baseCssEdited && baseCssVersion && DEFAULT_PLAYER_CSS_VERSION && baseCssVersion !== DEFAULT_PLAYER_CSS_VERSION);
						if (count) {
							var len = getBaseCssValue().length;
							count.textContent = baseCssEdited ? (len + ' / ' + BASE_CSS_MAX) : '';
							count.classList.toggle('is-over', len > BASE_CSS_MAX);
						}
						if (baseCssTextarea) baseCssTextarea.readOnly = !baseCssEdited;
						if (baseCssEditor) baseCssEditor.setOption('readOnly', !baseCssEdited);
						if (wrap) wrap.classList.toggle('is-readonly', !baseCssEdited);
					}
					function setBaseCss(value, version) {
						value = value || '';
						baseCssEdited = value !== '';
						baseCssVersion = baseCssEdited ? (version || '') : '';
						setBaseEditorValue(baseCssEdited ? value : DEFAULT_PLAYER_CSS);
						refreshBaseCssUi();
					}
					function onBaseCssChanged() {
						if (!baseCssEdited) return;
						refreshBaseCssUi();
						clearTimeout(baseCssTimer);
						baseCssTimer = setTimeout(function () { applyDesign(); }, 300);
					}
					function initBaseCssEditor() {
						if (baseCssEditor || !baseCssTextarea) return;
						if (!(window.wp && wp.codeEditor && window.atsMoknahCssEditorSettings)) return;
						var inst = wp.codeEditor.initialize(baseCssTextarea, window.atsMoknahCssEditorSettings);
						baseCssEditor = inst && inst.codemirror ? inst.codemirror : null;
						if (!baseCssEditor) return;
						baseCssEditor.on('change', onBaseCssChanged);
						refreshBaseCssUi();
					}

					if (baseCssTextarea) {
						baseCssTextarea.parentNode.classList.add('ats-base-css-wrap');
						baseCssTextarea.addEventListener('input', onBaseCssChanged);
						setBaseCss('', '');
						document.getElementById('ats-base-css-edit').addEventListener('click', function () {
							baseCssEdited = true;
							baseCssVersion = DEFAULT_PLAYER_CSS_VERSION;
							setBaseEditorValue(getBaseCssValue() || DEFAULT_PLAYER_CSS);
							refreshBaseCssUi();
							if (baseCssEditor) baseCssEditor.focus(); else baseCssTextarea.focus();
							applyDesign();
						});
						document.getElementById('ats-base-css-reset').addEventListener('click', function () {
							if (!window.confirm(atsDesignI18n.baseCssResetConfirm)) return;
							setBaseCss('', '');
							applyDesign();
						});
					}

					// Tabs (Additional CSS / Player stylesheet)
					document.querySelectorAll('.ats-css-tab').forEach(function (tab) {
						tab.addEventListener('click', function () {
							var which = tab.getAttribute('data-css-tab');
							document.querySelectorAll('.ats-css-tab').forEach(function (t) {
								var on = t === tab;
								t.classList.toggle('is-active', on);
								t.setAttribute('aria-selected', on ? 'true' : 'false');
							});
							document.querySelectorAll('.ats-css-panel').forEach(function (panel) {
								panel.hidden = panel.getAttribute('data-css-panel') !== which;
							});
							setTimeout(function () {
								if (which === 'base') {
									initBaseCssEditor();
									if (baseCssEditor) baseCssEditor.refresh();
								} else if (customCssEditor) {
									customCssEditor.refresh();
								}
							}, 0);
						});
					});

					function applyDesign() {
						applyHighlighterDemo();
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

						var customCssStyle = doc.getElementById('ats-custom-css-preview');
						if (!customCssStyle) {
							customCssStyle = doc.createElement('style');
							customCssStyle.id = 'ats-custom-css-preview';
							(doc.head || doc.documentElement).appendChild(customCssStyle);
						}
						customCssStyle.textContent = getCustomCss().replace(/<\/?\s*style/gi, '');

						var baseCssNow = getBaseCss();
						var baseLink = doc.getElementById('mk-mp-d1-css');
						var baseStyle = doc.getElementById('ats-base-css-preview');
						if (baseCssNow) {
							if (!baseStyle) {
								baseStyle = doc.createElement('style');
								baseStyle.id = 'ats-base-css-preview';
								customCssStyle.parentNode.insertBefore(baseStyle, customCssStyle);
							}
							baseStyle.textContent = baseCssNow.replace(/<\/?\s*style/gi, '');
							if (baseLink) baseLink.disabled = true;
						} else {
							if (baseStyle) baseStyle.parentNode.removeChild(baseStyle);
							if (baseLink) baseLink.disabled = false;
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

						// Highlighter: article preview inside the frame
						if (win.MoknahTTS && win.MoknahTTS.applyStyles) {
							win.MoknahTTS.injectBaseCss(doc);
							win.MoknahTTS.applyStyles(doc.documentElement, getHighlighterStyles());
						}
					}

					function getHighlighterStyles() {
						return {
							style: document.getElementById('ats-hl-style').value,
							animation: document.getElementById('ats-hl-animation').value,
							color: document.getElementById('ats-hl-color').value,
							textColor: document.getElementById('ats-hl-text-mode').value === 'page' ? '' : document.getElementById('ats-hl-text').value,
							bold: document.getElementById('ats-hl-bold').value,
							thickness: document.getElementById('ats-hl-thickness').value,
							speed: document.getElementById('ats-hl-speed').value
						};
					}

					// Highlighter demo next to the controls (light + dark page), cycling through the words.
					function applyHighlighterDemo() {
						var styles = getHighlighterStyles();
						var usesText = ['glow', 'text'].indexOf(styles.style) === -1;
						var usesLine = ['underline', 'box'].indexOf(styles.style) !== -1;
						var textField = document.getElementById('ats-hl-text-field');
						var lineField = document.getElementById('ats-hl-thickness-field');
						var modeField = document.getElementById('ats-hl-text-mode-field');
						if (modeField) modeField.style.display = usesText ? '' : 'none';
						if (textField) textField.style.display = (usesText && document.getElementById('ats-hl-text-mode').value === 'custom') ? '' : 'none';
						if (lineField) lineField.style.display = usesLine ? '' : 'none';
						if (!window.MoknahTTS || !window.MoknahTTS.applyStyles) return;
						window.MoknahTTS.injectBaseCss(document);
						document.querySelectorAll('.ats-hl-demo').forEach(function (box) {
							window.MoknahTTS.applyStyles(box, styles);
						});
					}
					(function () {
						var demos = document.querySelectorAll('.ats-hl-demo');
						var step = 0;
						if (!demos.length) return;
						setInterval(function () {
							demos.forEach(function (box) {
								var words = box.querySelectorAll('.moknah-word');
								words.forEach(function (w, i) { w.classList.toggle('highlight', i === step % words.length); });
							});
							step++;
						}, 650);
						['ats-hl-style', 'ats-hl-animation', 'ats-hl-color', 'ats-hl-text-mode', 'ats-hl-text', 'ats-hl-bold', 'ats-hl-thickness', 'ats-hl-speed'].forEach(function (id) {
							var el = document.getElementById(id);
							if (el) { el.addEventListener('input', applyHighlighterDemo); el.addEventListener('change', applyHighlighterDemo); }
						});
						window.addEventListener('load', applyHighlighterDemo);
						applyHighlighterDemo();
					})();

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
						iconTheme: 'fas fa-moon',
						hlStyle: 'underline',
						hlAnimation: 'pulse',
						hlColor: '#f6a21f',
						hlTextColor: '#000000',
						hlBold: '1',
						hlThickness: '3',
						hlSpeed: 'normal'
					};

					var BUILTIN_PRESETS = {};
					BUILTIN_PRESETS[DEFAULT_PRESET_NAME] = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#14342f',
						darkAccent: '#4dd4a8',
						darkText: '#f3fffb',
						lightBg: '#effcf6',
						lightAccent: '#1f9e77',
						lightText: '#14342f',
						hlStyle: 'marker',
						hlAnimation: 'slide',
						hlColor: '#4dd4a8',
						hlTextColor: '',
						hlBold: '0',
						hlThickness: '3',
						hlSpeed: 'normal'
					});
					BUILTIN_PRESETS.__mk_royal_amethyst = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#2e2559',
						darkAccent: '#b18cff',
						darkText: '#f6f2ff',
						lightBg: '#f5f1ff',
						lightAccent: '#6f4ee8',
						lightText: '#2e2559',
						hlStyle: 'underline',
						hlAnimation: 'slide',
						hlColor: '#6f4ee8',
						hlTextColor: '',
						hlBold: '0',
						hlThickness: '3',
						hlSpeed: 'normal'
					});
					BUILTIN_PRESETS.__mk_ocean_teal = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#0f2a43',
						darkAccent: '#2cc4c9',
						darkText: '#ebf7ff',
						lightBg: '#eef8fb',
						lightAccent: '#0f8f97',
						lightText: '#0f2a43',
						hlStyle: 'box',
						hlAnimation: 'fade',
						hlColor: '#0f8f97',
						hlTextColor: '',
						hlBold: '0',
						hlThickness: '2',
						hlSpeed: 'normal'
					});
					BUILTIN_PRESETS.__mk_sunset_ember = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#3a1f2f',
						darkAccent: '#ff8a5b',
						darkText: '#fff5f1',
						lightBg: '#fff1e9',
						lightAccent: '#e55f2f',
						lightText: '#3a1f2f',
						hlStyle: 'pill',
						hlAnimation: 'fade',
						hlColor: '#e55f2f',
						hlTextColor: '#ffffff',
						hlBold: '0',
						hlThickness: '3',
						hlSpeed: 'normal'
					});
					BUILTIN_PRESETS.__mk_charcoal_lime = Object.assign({}, DEFAULT_PRESET, {
						darkBg: '#1f2933',
						darkAccent: '#d5e24a',
						darkText: '#f4f7fa',
						lightBg: '#fafcec',
						lightAccent: '#8da000',
						lightText: '#1f2933',
						hlStyle: 'marker',
						hlAnimation: 'slide',
						hlColor: '#d5e24a',
						hlTextColor: '',
						hlBold: '0',
						hlThickness: '3',
						hlSpeed: 'normal'
					});

					var BUILTIN_PRESET_LABELS = {};
					BUILTIN_PRESET_LABELS[DEFAULT_PRESET_NAME] = atsDesignI18n.presetLabelAuroraMint;
					BUILTIN_PRESET_LABELS.__mk_royal_amethyst = atsDesignI18n.presetLabelRoyalAmethyst;
					BUILTIN_PRESET_LABELS.__mk_ocean_teal = atsDesignI18n.presetLabelOceanTeal;
					BUILTIN_PRESET_LABELS.__mk_sunset_ember = atsDesignI18n.presetLabelSunsetEmber;
					BUILTIN_PRESET_LABELS.__mk_charcoal_lime = atsDesignI18n.presetLabelCharcoalLime;

					// Pro presets: colours + a Custom CSS layer that re-lays-out the player (loads into "Additional CSS", fully editable).
					var MODERN_PRESETS = <?php echo wp_json_encode(PlayerDesignAdmin::modernPresets(), JSON_HEX_TAG | JSON_HEX_AMP); ?>;
					Object.keys(MODERN_PRESETS).forEach(function (key) {
						BUILTIN_PRESETS[key] = Object.assign({}, DEFAULT_PRESET, MODERN_PRESETS[key].preset);
						BUILTIN_PRESET_LABELS[key] = MODERN_PRESETS[key].label;
					});

					function isBuiltInPresetName(name) {
						return !!(name && Object.prototype.hasOwnProperty.call(BUILTIN_PRESETS, name));
					}

					function getBuiltInPresetLabel(name) {
						return (BUILTIN_PRESET_LABELS[name] || name) + ' ' + atsDesignI18n.builtInSuffix;
					}

					// Read-only hooks for player-design.js (preset cards, header chip).
					window.atsMoknahDesign = {
						getPresets: function () { return getPresets(); },
						isBuiltIn: isBuiltInPresetName,
						label: function (name) { return BUILTIN_PRESET_LABELS[name] || name; },
						published: function () { return currentPublishedPresetName; }
					};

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
							iconTheme: document.getElementById('ats-icon-theme').value,
							hlStyle: document.getElementById('ats-hl-style').value,
							hlAnimation: document.getElementById('ats-hl-animation').value,
							hlColor: document.getElementById('ats-hl-color').value,
							hlTextColor: document.getElementById('ats-hl-text-mode').value === 'page' ? '' : document.getElementById('ats-hl-text').value,
							hlBold: document.getElementById('ats-hl-bold').value,
							hlThickness: document.getElementById('ats-hl-thickness').value,
							hlSpeed: document.getElementById('ats-hl-speed').value,
							customCss: getCustomCss(),
							baseCss: getBaseCss(),
							baseCssVersion: baseCssEdited ? baseCssVersion : ''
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
						// Highlighter (older saved presets have no highlighter fields: keep the classic look)
						document.getElementById('ats-hl-style').value = preset.hlStyle || 'underline';
						document.getElementById('ats-hl-animation').value = preset.hlAnimation || 'pulse';
						document.getElementById('ats-hl-color').value = preset.hlColor || '#f6a21f';
						var hlText = (preset.hlTextColor === undefined) ? '#000000' : preset.hlTextColor;
						document.getElementById('ats-hl-text-mode').value = hlText ? 'custom' : 'page';
						document.getElementById('ats-hl-text').value = hlText || '#000000';
						document.getElementById('ats-hl-bold').value = (preset.hlBold === '0') ? '0' : '1';
						document.getElementById('ats-hl-thickness').value = preset.hlThickness || '3';
						document.getElementById('ats-hl-speed').value = preset.hlSpeed || 'normal';
						setCustomCss(preset.customCss || '');
						setBaseCss(preset.baseCss || '', preset.baseCssVersion || '');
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
						document.dispatchEvent(new CustomEvent('ats-design-presets-changed'));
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
					document.querySelectorAll('#ats-design-message,#ats-design-bg-dark,#ats-design-accent-dark,#ats-design-text-dark,#ats-design-bg-light,#ats-design-accent-light,#ats-design-text-light,#ats-default-pin,#ats-default-follow,#ats-default-theme,#ats-default-speed,#ats-show-pin,#ats-show-follow,#ats-show-theme,#ats-show-speed,#ats-show-floating-stop,#ats-floating-stop-location,#ats-visualizer-enabled,#ats-show-car-mode-toggle,#ats-car-mode-autoplay-default,#ats-car-mode-show-prev-next,#ats-car-mode-show-speed,#ats-car-mode-show-autoplay,#ats-car-mode-show-off,#ats-car-mode-overlay-bg,#ats-car-mode-button-bg,#ats-car-mode-button-text,#ats-car-mode-button-border,#ats-car-mode-main-button-bg,#ats-car-mode-main-button-text,#ats-bg-image-enabled,#ats-bg-image-use-same,#ats-bg-image-min-width,#ats-bg-image-dark-url,#ats-bg-image-light-url,#ats-icon-play,#ats-icon-pause,#ats-icon-volume,#ats-icon-pin,#ats-icon-follow,#ats-icon-theme,#ats-hl-style,#ats-hl-animation,#ats-hl-color,#ats-hl-text-mode,#ats-hl-text,#ats-hl-bold,#ats-hl-thickness,#ats-hl-speed').forEach(function (el) {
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
							showLiveModal(name);
							return;
						}
						var presets = getPresets();
						if (presets[name]) {
							showOverwriteModal(name);
							return;
						}
						savePresetByName(name, false);
					});

					if (liveModal) {
						document.getElementById('ats-live-cancel').addEventListener('click', hideLiveModal);
						liveModal.addEventListener('click', function (event) {
							if (event.target === liveModal) hideLiveModal();
						});
						document.getElementById('ats-live-copy').addEventListener('click', function () {
							var name = pendingLiveName;
							hideLiveModal();
							if (!name) return;
							var copy = copyPresetName(name);
							document.getElementById('ats-preset-name').value = copy;
							savePresetByName(copy, false);
						});
						document.getElementById('ats-live-publish').addEventListener('click', function () {
							var name = pendingLiveName;
							hideLiveModal();
							if (!name) return;
							savePresetByName(name, true);
							// savePresetByName selected it in the list; Publish sends the saved copy.
							document.getElementById('ats-preset-publish').click();
						});
					}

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
							hideLiveModal();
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
        foreach (self::getEnabledPostTypes() as $post_type) {
            add_meta_box(
                    'ats-moknah-controls',
                    __('ATS Options', 'ats-moknah-article-to-speech'),
                    [self::class, 'renderControlsBox'],
                    $post_type,
                    'side',
                    'high'
            );
        }
    }

    public static function renderControlsBox($post)
    {
        wp_nonce_field('ats_moknah_meta', 'ats_moknah_nonce');

        $enabled = get_post_meta($post->ID, '_ats_moknah_enabled', true) === '1';
        $language = Languages::forPost((int)$post->ID);
        $tashkeelOffered = Languages::supportsTashkeel($language);
        $preprocessing = $tashkeelOffered && get_post_meta($post->ID, '_ats_moknah_preprocessing', true) === '2';
        $voice = get_post_meta($post->ID, '_ats_moknah_voice_id', true);
        $audioUrl = get_post_meta($post->ID, '_ats_moknah_audio_url', true);
        $status = get_post_meta($post->ID, '_ats_moknah_status', true);
        $defaultVoice = get_option('ats_moknah_voice_id');
        $current = $voice ?: $defaultVoice;

        // --- NEW: Check if generation is currently locked ---
        $is_locked = in_array($status, ['preprocessing', 'processing', 'queued'], true);

        $buttonLabel = $audioUrl ? __('Regenerate Audio', 'ats-moknah-article-to-speech') : __('Generate Audio', 'ats-moknah-article-to-speech');

        if ($status === 'failed') {
            $buttonLabel = __('Try Again', 'ats-moknah-article-to-speech');
        }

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
        $controlsDisabled = !$hasApiKey || !$hasVoices || $is_locked;
        $settingsUrl = admin_url('admin.php?page=ats-moknah-article-to-speech');

        // Header state pill
        if ($is_locked) {
            $state = ['processing', __('Processing', 'ats-moknah-article-to-speech'), 'update'];
        } elseif ($status === 'failed') {
            $state = ['failed', __('Failed', 'ats-moknah-article-to-speech'), 'warning'];
        } elseif ($audioUrl) {
            $state = ['ready', __('Audio ready', 'ats-moknah-article-to-speech'), 'yes-alt'];
        } else {
            $state = ['idle', __('No audio yet', 'ats-moknah-article-to-speech'), 'minus'];
        }
        $preprocessType = $audioUrl ? (string)get_post_meta($post->ID, '_moknah_preprocess_type', true) : '';
        $audioLanguage = $audioUrl ? Languages::label(get_post_meta($post->ID, '_ats_moknah_audio_language', true)) : '';
        $position =self::getPlayerPosition((string)$post->post_type);
        $positionLabel = self::getPlayerPositions()[$position] ?? '';
        if (self::positionNeedsSelector($position)) {
            $positionLabel = ($position === 'before_element'
                            ? __('Before', 'ats-moknah-article-to-speech')
                            : __('After', 'ats-moknah-article-to-speech'))
                    . ' ' . self::getPlayerSelector((string)$post->post_type);
        }
        ?>

        <div class="ats-moknah-meta-box ats-mb ats-mb--v3">

            <div class="ats-mb-header">
                <span class="ats-mb-brand">
                    <img class="ats-mb-logo" src="<?php echo esc_url(ATS_MOKNAH_URL . 'assets/images/logo-mark.svg'); ?>" alt="" width="26" height="26">
                    <span><?php esc_html_e('Article to Speech', 'ats-moknah-article-to-speech'); ?></span>
                </span>
                <span id="ats-mb-pill" class="ats-mb-pill ats-mb-pill--<?php echo esc_attr($state[0]); ?>">
                    <span class="dashicons dashicons-<?php echo esc_attr($state[2]); ?>" aria-hidden="true"></span>
                    <?php echo esc_html($state[1]); ?>
                </span>
            </div>

            <?php if (!$hasApiKey) : ?>
                <div class="ats-mb-alert ats-mb-alert--error">
                    <strong><?php esc_html_e('API key required', 'ats-moknah-article-to-speech'); ?></strong>
                    <span>
                        <?php esc_html_e('Add your Moknah API key to start generating audio.', 'ats-moknah-article-to-speech'); ?>
                        <a href="<?php echo esc_url($settingsUrl); ?>"><?php esc_html_e('Open settings', 'ats-moknah-article-to-speech'); ?></a>
                        &middot;
                        <a href="<?php echo esc_url(Notices::REGISTER_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('Get an API key', 'ats-moknah-article-to-speech'); ?></a>
                    </span>
                    <span class="ats-mb-alert-note"><?php esc_html_e('Register with an email on your website\'s domain — company access requires a matching email domain.', 'ats-moknah-article-to-speech'); ?></span>
                </div>
            <?php elseif (!$hasVoices) : ?>
                <div class="ats-mb-alert ats-mb-alert--warning">
                    <strong><?php esc_html_e('No voices available', 'ats-moknah-article-to-speech'); ?></strong>
                    <span>
                        <?php esc_html_e('Voices could not be loaded. Check your API key.', 'ats-moknah-article-to-speech'); ?>
                        <a href="<?php echo esc_url($settingsUrl); ?>"><?php esc_html_e('Open settings', 'ats-moknah-article-to-speech'); ?></a>
                    </span>
                </div>
            <?php endif; ?>

            <div id="ats-mb-error-slot">
                <?php if ($status === 'failed'):
                    $err = Errors::forPost((int)$post->ID);
                    $failed_at = (int)get_post_meta($post->ID, '_ats_moknah_started_at', true);
                    ?>
                    <div class="ats-mb-error" role="alert">
                        <div class="ats-mb-error-head">
                            <span class="ats-mb-error-icon dashicons dashicons-warning" aria-hidden="true"></span>
                            <div class="ats-mb-error-text">
                                <strong class="ats-mb-error-title"><?php echo esc_html($err['title']); ?></strong>
                                <span class="ats-mb-error-hint"><?php echo esc_html($err['message']); ?></span>
                            </div>
                        </div>
                        <?php if ($audioUrl): ?>
                            <p class="ats-mb-error-note">
                                <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                <?php esc_html_e('Your previous audio is still live on the post.', 'ats-moknah-article-to-speech'); ?>
                            </p>
                        <?php endif; ?>
                        <?php if ($err['details'] !== ''): ?>
                            <details class="ats-mb-error-details">
                                <summary>
                                    <?php esc_html_e('Technical details', 'ats-moknah-article-to-speech'); ?>
                                    <?php if ($failed_at > 0): ?>
                                        <span class="ats-mb-error-time">
                                            <?php
                                            printf(
                                            /* translators: %s: human time difference, e.g. "5 mins" */
                                                    esc_html__('%s ago', 'ats-moknah-article-to-speech'),
                                                    esc_html(human_time_diff($failed_at, time()))
                                            );
                                            ?>
                                        </span>
                                    <?php endif; ?>
                                </summary>
                                <code><?php echo esc_html($err['details']); ?></code>
                            </details>
                        <?php endif; ?>
                        <?php if ($err['action'] !== ''): ?>
                            <a class="ats-mb-error-action" href="<?php echo esc_url($err['action_url'], ['http', 'https', 'mailto']); ?>"
                                    <?php echo str_starts_with($err['action_url'], 'http') ? 'target="_blank" rel="noopener"' : ''; ?>>
                                <?php echo esc_html($err['action']); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="ats-mb-body">
            <div class="ats-mb-section ats-mb-switches">
                <label class="ats-toggle ats-mb-switch ats-mb-power">
                    <span class="ats-mb-power__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="M4 9.5v5a1 1 0 0 0 1 1h3l4.3 3.6A1 1 0 0 0 14 18.3V5.7a1 1 0 0 0-1.7-.8L8 8.5H5a1 1 0 0 0-1 1zm12.5-2.2a1 1 0 0 1 1.4.1 7 7 0 0 1 0 9.2 1 1 0 1 1-1.5-1.3 5 5 0 0 0 0-6.6 1 1 0 0 1 .1-1.4z"/></svg>
                    </span>
                    <span class="ats-mb-switch-text">
                        <span class="ats-toggle-label"><?php esc_html_e('Enable Text-to-Speech', 'ats-moknah-article-to-speech'); ?></span>
                        <span class="ats-mb-desc"><?php esc_html_e('Generate audio and show the player on this post.', 'ats-moknah-article-to-speech'); ?></span>
                    </span>
                    <input type="checkbox" name="ats_moknah_enabled"
                           value="1" <?php checked($enabled); ?> <?php disabled($controlsDisabled); ?>>
                    <span class="ats-toggle-slider"></span>
                </label>
            </div>

            <div class="ats-mb-section ats-mb-field ats-mb-language">
                <div class="ats-mb-field-head">
                    <span class="ats-mb-step" aria-hidden="true">1</span>
                    <label class="ats-mb-field-label" for="ats-language-select"><?php esc_html_e('Article language', 'ats-moknah-article-to-speech'); ?></label>
                    <span class="ats-mb-required"><?php esc_html_e('Required', 'ats-moknah-article-to-speech'); ?></span>
                </div>
                <select name="ats_moknah_language" id="ats-language-select" data-ats-language-picker
                        class="ats-select ats-mb-select" aria-required="true"
                        aria-describedby="ats-language-help" <?php disabled($controlsDisabled); ?>>
                    <option value="" disabled <?php selected($language, ''); ?>>
                        <?php esc_html_e('Select a language', 'ats-moknah-article-to-speech'); ?>
                    </option>
                    <?php foreach (Languages::choices() as $code => $label): ?>
                        <option value="<?php echo esc_attr($code); ?>" <?php selected($language, $code); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="ats-mb-desc" id="ats-language-help"><?php esc_html_e('The language the article is written in. Audio cannot be generated without it.', 'ats-moknah-article-to-speech'); ?></span>

                <div class="ats-mb-tashkeel" id="ats-tashkeel-row" <?php echo $tashkeelOffered ? '' : 'hidden'; ?>>
                    <label class="ats-toggle ats-mb-switch">
                        <span class="ats-mb-switch-text">
                            <span class="ats-toggle-label"><?php esc_html_e('Arabic Tashkeel', 'ats-moknah-article-to-speech'); ?></span>
                            <span class="ats-mb-desc"><?php esc_html_e('Adds diacritics with AI for more accurate pronunciation. Uses twice the credits.', 'ats-moknah-article-to-speech'); ?></span>
                        </span>
                        <input type="checkbox" name="ats_moknah_preprocessing"
                               value="2" <?php checked($preprocessing); ?> <?php disabled($controlsDisabled); ?>>
                        <span class="ats-toggle-slider"></span>
                    </label>
                </div>
            </div>

            <div class="ats-mb-section ats-mb-field ats-mb-voice">
                <div class="ats-mb-field-head">
                    <span class="ats-mb-step" aria-hidden="true">2</span>
                    <label class="ats-mb-field-label" for="ats-voice-select"><?php esc_html_e('Voice', 'ats-moknah-article-to-speech'); ?></label>
                </div>
                <select name="ats_moknah_voice_id" id="ats-voice-select" data-ats-voice-picker
                        class="ats-select ats-mb-select" <?php disabled(!$hasVoices || $is_locked); ?>>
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

            </div>
            </div>

            <?php if ($audioUrl): ?>
                <div class="ats-mb-section ats-mb-result">
                    <div class="ats-mb-result-head">
                        <span class="ats-mb-field-label">
                            <svg class="ats-mb-result-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zm-1.3 13.1-3.4-3.4 1.4-1.4 2 2 4.6-4.6 1.4 1.4z"/></svg>
                            <?php esc_html_e('Generated audio', 'ats-moknah-article-to-speech'); ?>
                        </span>
                        <span class="ats-mb-chips">
                            <?php if ($audioLanguage !== ''): ?>
                                <span class="ats-mb-chip"><?php echo esc_html($audioLanguage); ?></span>
                            <?php endif; ?>
                            <?php if ($preprocessType === '2'): ?>
                                <span class="ats-mb-chip ats-mb-chip--on"><?php esc_html_e('Tashkeel', 'ats-moknah-article-to-speech'); ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <audio data-ats-player controls preload="metadata" src="<?php echo esc_url($audioUrl); ?>"></audio>
                    <?php $fb = Feedback::postSummary((int)$post->ID); if ($fb['up'] + $fb['down'] > 0): ?>
                        <a class="ats-mb-listeners" href="<?php echo esc_url(admin_url('admin.php?page=' . Feedback::PAGE_SLUG . '&range=all')); ?>">
                            <span><?php esc_html_e('Listeners', 'ats-moknah-article-to-speech'); ?></span>
                            <b class="is-up"><span class="dashicons dashicons-thumbs-up" aria-hidden="true"></span><?php echo esc_html(number_format_i18n($fb['up'])); ?></b>
                            <b class="is-down"><span class="dashicons dashicons-thumbs-down" aria-hidden="true"></span><?php echo esc_html(number_format_i18n($fb['down'])); ?></b>
                        </a>
                    <?php endif; ?>
                </div>
                <?php if (!$is_locked && $status !== 'failed' && Rating::shouldShowInEditor()) {
                    Rating::renderCard('editor');
                } ?>
            <?php endif; ?>

            <div class="ats-mb-footer">
                <button type="button"
                        class="button ats-generate-btn ats-mb-btn"
                        data-post-id="<?php echo esc_attr($post->ID); ?>"
                        data-locked="<?php echo $is_locked ? '1' : '0'; ?>"
                        <?php disabled($controlsDisabled); ?>><?php echo esc_html($buttonLabel); ?></button>
                <p class="ats-mb-hint">
                    <?php $audioUrl
                            ? esc_html_e('Regenerate after editing the post so the audio matches.', 'ats-moknah-article-to-speech')
                            : esc_html_e('Save your latest edits first — the saved content is converted.', 'ats-moknah-article-to-speech'); ?>
                </p>
                <?php /* A one-time site setting: shown small, changed on the Settings page. */ ?>
                <div class="ats-mb-place">
                    <span class="ats-mb-place-label"><?php esc_html_e('Player position', 'ats-moknah-article-to-speech'); ?></span>
                    <span class="ats-mb-place-value" dir="auto"><?php echo esc_html($positionLabel); ?></span>
                    <a class="ats-mb-place-change" href="<?php echo esc_url($settingsUrl); ?>"><?php esc_html_e('Change', 'ats-moknah-article-to-speech'); ?></a>
                </div>
            </div>
        </div>

        <?php
    }

    public static function savePostMeta($post_id, $post)
    {
        if (!self::isPostTypeEnabled((string)$post->post_type)) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!isset($_POST['ats_moknah_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ats_moknah_nonce'])), 'ats_moknah_meta')) return;
        if (!current_user_can('edit_post', $post_id)) return;

        update_post_meta($post_id, '_ats_moknah_enabled', isset($_POST['ats_moknah_enabled']) ? '1' : '0');

        // Only a valid choice is stored; a missing field (disabled while processing) keeps the saved language.
        $language = isset($_POST['ats_moknah_language']) ? Languages::normalize(sanitize_text_field(wp_unslash($_POST['ats_moknah_language']))) : '';
        if ($language !== '') {
            update_post_meta($post_id, Languages::META_KEY, $language);
        }

        $voice =isset($_POST['ats_moknah_voice_id']) ? sanitize_text_field(wp_unslash($_POST['ats_moknah_voice_id'])) : '';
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

        // The "saved" / "saved and cache cleared" message is shown by Cache::notice().

        // ---- What the page needs to know to open the right sections and write the summaries ----
        $defaultVoice = (string)get_option('ats_moknah_voice_id');
        $voiceCount = $hasVoices && is_array($voices) ? count($voices) : 0;
        $hasKey = $current_api_key !== '';
        if (!$hasKey) {
            $status = ['class' => 'is-warning', 'text' => __('API key needed', 'ats-moknah-article-to-speech')];
        } elseif (!$hasVoices) {
            $status = ['class' => 'is-error', 'text' => __('Voices could not be loaded', 'ats-moknah-article-to-speech')];
        } else {
            $status = ['class' => 'is-ok', 'text' => __('Connected to Moknah', 'ats-moknah-article-to-speech')];
        }

        $ats_enabled_types = self::getEnabledPostTypes();
        $ats_positions = self::getPlayerPositions();
        $ats_available_types = self::getAvailablePostTypes();
        $whereSummary = [];
        foreach ($ats_enabled_types as $ats_type) {
            if (isset($ats_available_types[$ats_type])) {
                $whereSummary[] = $ats_available_types[$ats_type] . ' · ' . ($ats_positions[self::getPlayerPosition($ats_type)] ?? '');
            }
        }

        $articleSelector = (string)get_option('ats_moknah_article_selector');
        $skipped = array_filter(array_map('trim', explode(',', (string)get_option('ats_moknah_skipped_selectors'))));
        $callback = (string)get_option('ats_moknah_callback_url');

        $today = wp_date('Y-m-d');
        $todayPicks = [];
        foreach (Listen::picks() as $ats_pick) {
            if (($ats_pick['date'] ?? '') === $today) {
                $todayPicks[] = trim(wp_strip_all_tags(html_entity_decode(get_the_title((int)$ats_pick['post']), ENT_QUOTES, 'UTF-8')));
            }
        }

        $openConnection = !$hasKey || !$hasVoices;
        $openWhere = !$whereSummary;
        $openHighlight = $articleSelector === '';
        ?>
        <div class="wrap ats-settings-wrap ats-s">
            <header class="ats-s-hero">
                <div class="ats-s-hero__brand">
                    <img src="<?php echo esc_url(ATS_MOKNAH_URL . 'assets/images/logo-mark.svg'); ?>"
                         alt="<?php esc_attr_e('Moknah Logo', 'ats-moknah-article-to-speech'); ?>"
                         class="ats-settings-logo">
                    <div>
                        <h1><?php esc_html_e('ATS Moknah Settings', 'ats-moknah-article-to-speech'); ?></h1>
                        <div class="ats-s-status">
                            <span class="ats-s-chip <?php echo esc_attr($status['class']); ?>"><span class="ats-s-dot" aria-hidden="true"></span><?php echo esc_html($status['text']); ?></span>
                            <?php if ($voiceCount): ?>
                                <span class="ats-s-chip">
                                    <?php
                                    /* translators: %s: number of voices */
                                    echo esc_html(sprintf(_n('%s voice', '%s voices', $voiceCount, 'ats-moknah-article-to-speech'), number_format_i18n($voiceCount)));
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <nav class="ats-s-links" aria-label="<?php esc_attr_e('ATS Moknah', 'ats-moknah-article-to-speech'); ?>">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-analytics')); ?>"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e('Analytics', 'ats-moknah-article-to-speech'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-player-design')); ?>"><span class="dashicons dashicons-art" aria-hidden="true"></span><?php esc_html_e('Player Design', 'ats-moknah-article-to-speech'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=' . Feedback::PAGE_SLUG)); ?>"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e('Listener Feedback', 'ats-moknah-article-to-speech'); ?></a>
                </nav>
            </header>
            <?php /* WordPress moves admin notices to just after this marker (otherwise into the header). */ ?>
            <hr class="wp-header-end">

            <form method="post" action="options.php" class="ats-settings-form">
                <?php settings_fields('ats_moknah_settings'); ?>

                <?php if (!$hasKey): ?>
                    <div class="ats-s-callout">
                        <span class="dashicons dashicons-flag" aria-hidden="true"></span>
                        <div>
                            <strong><?php esc_html_e('Finish setting up', 'ats-moknah-article-to-speech'); ?></strong>
                            <p><?php esc_html_e('Add your Moknah API key under Connection below, then choose a default voice.', 'ats-moknah-article-to-speech'); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- ============================================================ Used often -->
                <section class="ats-s-section ats-s-section--daily" aria-labelledby="ats-s-daily-title">
                    <div class="ats-s-section__head">
                        <span class="ats-s-kicker"><?php esc_html_e('Used often', 'ats-moknah-article-to-speech'); ?></span>
                        <h2 id="ats-s-daily-title"><?php esc_html_e('Everyday settings', 'ats-moknah-article-to-speech'); ?></h2>
                        <p><?php esc_html_e('The settings you are likely to change from time to time: today\'s suggestion, the default voice and the listening features.', 'ats-moknah-article-to-speech'); ?></p>
                    </div>

                    <div class="ats-s-grid">
                        <!-- Suggested listening -->
                        <div class="ats-s-card">
                            <div class="ats-s-card__head">
                                <span class="ats-s-icon dashicons dashicons-megaphone" aria-hidden="true"></span>
                                <div class="ats-s-card__title">
                                    <h3><label for="ats-suggest"><?php esc_html_e('Suggested Listening', 'ats-moknah-article-to-speech'); ?></label></h3>
                                    <p><?php esc_html_e('When a reader comes back to your site, a small popup suggests one article to listen to, at most once a day. It never covers the player and is not shown on the suggested article itself.', 'ats-moknah-article-to-speech'); ?></p>
                                </div>
                                <input type="hidden" name="<?php echo esc_attr(Listen::OPTION_SUGGEST); ?>" value="0">
                                <label class="ats-toggle ats-s-switch">
                                    <input type="checkbox" id="ats-suggest" name="<?php echo esc_attr(Listen::OPTION_SUGGEST); ?>" value="1" <?php checked(Listen::suggestEnabled()); ?>>
                                    <span class="ats-toggle-slider"></span>
                                    <span class="screen-reader-text"><?php esc_html_e('Suggest an article to returning visitors', 'ats-moknah-article-to-speech'); ?></span>
                                </label>
                            </div>
                            <div class="ats-s-today">
                                <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                                <span>
                                    <strong><?php esc_html_e('Today', 'ats-moknah-article-to-speech'); ?>:</strong>
                                    <?php
                                    if ($todayPicks) {
                                        echo esc_html(implode(' · ', $todayPicks));
                                    } else {
                                        esc_html_e('automatic — the most listened article in each visitor\'s language', 'ats-moknah-article-to-speech');
                                    }
                                    ?>
                                </span>
                            </div>
                            <?php
                            $ats_pick_choices = Listen::pickChoices();
                            $ats_picks = Listen::picks();
                            $ats_pick_options = static function (int $selected) use ($ats_pick_choices): void {
                                echo '<option value="">' . esc_html__('Choose an article…', 'ats-moknah-article-to-speech') . '</option>';
                                foreach ($ats_pick_choices as $ats_group => $ats_posts) {
                                    echo '<optgroup label="' . esc_attr((string)$ats_group) . '">';
                                    foreach ($ats_posts as $ats_pid => $ats_ptitle) {
                                        echo '<option value="' . esc_attr((string)$ats_pid) . '"' . selected($selected, $ats_pid, false) . '>' . esc_html($ats_ptitle) . '</option>';
                                    }
                                    echo '</optgroup>';
                                }
                            };
                            ?>
                            <div class="ats-picks">
                                <p class="ats-picks-title"><strong><?php esc_html_e('Your picks', 'ats-moknah-article-to-speech'); ?></strong></p>
                                <input type="hidden" name="<?php echo esc_attr(Listen::OPTION_PICKS); ?>" value="">
                                <div class="ats-picks-rows" data-next="<?php echo esc_attr((string)count($ats_picks)); ?>">
                                    <?php foreach ($ats_picks as $ats_i => $ats_pick): ?>
                                        <div class="ats-pick-row">
                                            <input type="date" class="ats-input" name="<?php echo esc_attr(Listen::OPTION_PICKS . '[' . (int)$ats_i . '][date]'); ?>" value="<?php echo esc_attr((string)$ats_pick['date']); ?>" min="<?php echo esc_attr($today); ?>" aria-label="<?php esc_attr_e('Day', 'ats-moknah-article-to-speech'); ?>">
                                            <select class="ats-select" name="<?php echo esc_attr(Listen::OPTION_PICKS . '[' . (int)$ats_i . '][post]'); ?>" aria-label="<?php esc_attr_e('Article', 'ats-moknah-article-to-speech'); ?>"><?php $ats_pick_options((int)$ats_pick['post']); ?></select>
                                            <button type="button" class="button-link ats-pick-remove"><?php esc_html_e('Remove', 'ats-moknah-article-to-speech'); ?></button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <template id="ats-pick-template">
                                    <div class="ats-pick-row">
                                        <input type="date" class="ats-input" name="<?php echo esc_attr(Listen::OPTION_PICKS); ?>[__i__][date]" value="<?php echo esc_attr($today); ?>" min="<?php echo esc_attr($today); ?>" aria-label="<?php esc_attr_e('Day', 'ats-moknah-article-to-speech'); ?>">
                                        <select class="ats-select" name="<?php echo esc_attr(Listen::OPTION_PICKS); ?>[__i__][post]" aria-label="<?php esc_attr_e('Article', 'ats-moknah-article-to-speech'); ?>"><?php $ats_pick_options(0); ?></select>
                                        <button type="button" class="button-link ats-pick-remove"><?php esc_html_e('Remove', 'ats-moknah-article-to-speech'); ?></button>
                                    </div>
                                </template>
                                <?php if ($ats_pick_choices): ?>
                                    <button type="button" class="button ats-pick-add"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('Add a pick', 'ats-moknah-article-to-speech'); ?></button>
                                <?php else: ?>
                                    <p class="description"><?php esc_html_e('Generate audio for an article to pick it here.', 'ats-moknah-article-to-speech'); ?></p>
                                <?php endif; ?>
                                <p class="description"><?php esc_html_e('On days without a pick, the popup suggests the article most listened to that day in the visitor\'s language, then the most listened this week, then the newest article with audio. On a multilingual site, add one pick per language for the same day. Past days are removed when you save.', 'ats-moknah-article-to-speech'); ?></p>
                            </div>
                        </div>

                        <!-- Default voice -->
                        <div class="ats-s-card">
                            <div class="ats-s-card__head">
                                <span class="ats-s-icon dashicons dashicons-microphone" aria-hidden="true"></span>
                                <div class="ats-s-card__title">
                                    <h3><label for="ats-settings-voice-select"><?php esc_html_e('Default Voice', 'ats-moknah-article-to-speech'); ?></label></h3>
                                    <p><?php esc_html_e('Select the default voice for new articles.', 'ats-moknah-article-to-speech'); ?></p>
                                </div>
                            </div>
                            <?php if ($hasVoices): ?>
                                <select name="ats_moknah_voice_id" id="ats-settings-voice-select" class="ats-select ats-s-full" data-ats-voice-picker>
                                    <option value="" disabled <?php selected($defaultVoice, ''); ?>><?php esc_html_e('Select a voice', 'ats-moknah-article-to-speech'); ?></option>
                                    <?php foreach ($voices as $id => $info): ?>
                                        <option value="<?php echo esc_attr($id); ?>" data-sample="<?php echo esc_attr($info['sample']); ?>" <?php selected($defaultVoice, (string)$id); ?>><?php echo esc_html($info['label']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="ats_moknah_voice_id" value="<?php echo esc_attr($defaultVoice); ?>">
                                <p class="ats-s-empty"><?php esc_html_e('Please save your API key first to load available voices.', 'ats-moknah-article-to-speech'); ?></p>
                            <?php endif; ?>
                            <p class="ats-s-hint"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><?php esc_html_e('You can still choose another voice for a single article in its ATS Options box.', 'ats-moknah-article-to-speech'); ?></p>
                        </div>

                        <!-- Listening features -->
                        <div class="ats-s-card ats-s-card--wide">
                            <div class="ats-s-card__head">
                                <span class="ats-s-icon dashicons dashicons-controls-volumeon" aria-hidden="true"></span>
                                <div class="ats-s-card__title">
                                    <h3><?php esc_html_e('Listening Features', 'ats-moknah-article-to-speech'); ?></h3>
                                    <p><?php esc_html_e('Turn each feature on or off for your whole site.', 'ats-moknah-article-to-speech'); ?></p>
                                </div>
                            </div>
                            <ul class="ats-s-features">
                                <li>
                                    <div>
                                        <label for="ats-list-listen" class="ats-s-feature__name"><?php esc_html_e('Listen from Article Lists', 'ats-moknah-article-to-speech'); ?></label>
                                        <p><?php esc_html_e('Add a "Listen · 4 min" button next to each article with audio on the home page, categories, search results and other lists. It plays the article in a small player at the bottom of the page, without opening it. Plays count in Analytics like plays on the article page.', 'ats-moknah-article-to-speech'); ?></p>
                                    </div>
                                    <input type="hidden" name="<?php echo esc_attr(Listen::OPTION_LISTS); ?>" value="0">
                                    <label class="ats-toggle ats-s-switch">
                                        <input type="checkbox" id="ats-list-listen" name="<?php echo esc_attr(Listen::OPTION_LISTS); ?>" value="1" <?php checked(Listen::listsEnabled()); ?>>
                                        <span class="ats-toggle-slider"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Show "Listen" buttons in article lists', 'ats-moknah-article-to-speech'); ?></span>
                                    </label>
                                </li>
                                <li>
                                    <div>
                                        <label for="ats-continue-listening" class="ats-s-feature__name"><?php esc_html_e('Continue Listening', 'ats-moknah-article-to-speech'); ?></label>
                                        <p><?php esc_html_e('Remember where each reader stopped. The article player starts from there next time, and other pages of the site offer the unfinished article in a small player at the bottom (for 7 days). Saved only in the reader\'s browser.', 'ats-moknah-article-to-speech'); ?></p>
                                    </div>
                                    <input type="hidden" name="<?php echo esc_attr(Listen::OPTION_CONTINUE); ?>" value="0">
                                    <label class="ats-toggle ats-s-switch">
                                        <input type="checkbox" id="ats-continue-listening" name="<?php echo esc_attr(Listen::OPTION_CONTINUE); ?>" value="1" <?php checked(Listen::continueEnabled()); ?>>
                                        <span class="ats-toggle-slider"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Let readers continue where they stopped', 'ats-moknah-article-to-speech'); ?></span>
                                    </label>
                                </li>
                                <li>
                                    <div>
                                        <label for="ats-listener-feedback" class="ats-s-feature__name"><?php esc_html_e('Listener Feedback', 'ats-moknah-article-to-speech'); ?></label>
                                        <p><?php esc_html_e('Ask listeners "How was this audio?" in the player after they listen to half of an article. Results appear under ATS Moknah → Listener Feedback.', 'ats-moknah-article-to-speech'); ?></p>
                                        <p class="ats-s-feature__more">
                                            <label for="ats-feedback-retention"><?php esc_html_e('Keep plain "Good" votes for', 'ats-moknah-article-to-speech'); ?></label>
                                            <select id="ats-feedback-retention" class="ats-select ats-select-sm" name="<?php echo esc_attr(Feedback::OPTION_RETENTION); ?>">
                                                <?php $ats_ret = (string)get_option(Feedback::OPTION_RETENTION, '90'); foreach (Feedback::retentionChoices() as $ats_k => $ats_l): ?>
                                                    <option value="<?php echo esc_attr((string)$ats_k); ?>" <?php selected($ats_ret, (string)$ats_k); ?>><?php echo esc_html($ats_l); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </p>
                                    </div>
                                    <input type="hidden" name="<?php echo esc_attr(Feedback::OPTION_ENABLED); ?>" value="0">
                                    <label class="ats-toggle ats-s-switch">
                                        <input type="checkbox" id="ats-listener-feedback" name="<?php echo esc_attr(Feedback::OPTION_ENABLED); ?>" value="1" <?php checked(Feedback::isEnabled()); ?>>
                                        <span class="ats-toggle-slider"></span>
                                        <span class="screen-reader-text"><?php esc_html_e('Show the feedback question in the player', 'ats-moknah-article-to-speech'); ?></span>
                                    </label>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- ============================================================ Set up once -->
                <section class="ats-s-section ats-s-section--setup" aria-labelledby="ats-s-setup-title">
                    <div class="ats-s-section__head">
                        <span class="ats-s-kicker ats-s-kicker--muted"><?php esc_html_e('Set up once', 'ats-moknah-article-to-speech'); ?></span>
                        <h2 id="ats-s-setup-title"><?php esc_html_e('Site setup', 'ats-moknah-article-to-speech'); ?></h2>
                        <p><?php esc_html_e('Usually set when you install the plugin. Open a section to change it.', 'ats-moknah-article-to-speech'); ?></p>
                    </div>

                    <!-- Connection -->
                    <details class="ats-s-fold" <?php echo $openConnection ? 'open' : ''; ?>>
                        <summary>
                            <span class="ats-s-icon dashicons dashicons-admin-network" aria-hidden="true"></span>
                            <span class="ats-s-fold__text">
                                <span class="ats-s-fold__title"><?php esc_html_e('Connection', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-s-fold__summary">
                                    <?php
                                    if ($hasKey) {
                                        /* translators: %s: last 4 characters of the API key */
                                        // <bdi dir="ltr"> keeps the key characters in order on right-to-left screens.
                                        echo wp_kses(
                                                sprintf(esc_html__('API key ending in %s', 'ats-moknah-article-to-speech'), '<bdi dir="ltr">' . esc_html(substr($current_api_key, -4)) . '</bdi>'),
                                                ['bdi' => ['dir' => true]]
                                        );
                                    } else {
                                        esc_html_e('No API key yet', 'ats-moknah-article-to-speech');
                                    }
                                    echo ' · ';
                                    echo $callback !== '' ? esc_html__('Custom callback URL', 'ats-moknah-article-to-speech') : esc_html__('Default callback URL', 'ats-moknah-article-to-speech');
                                    ?>
                                </span>
                            </span>
                            <span class="ats-s-fold__chev dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                        </summary>
                        <div class="ats-s-fold__body">
                            <div class="ats-settings-row">
                                <label class="ats-settings-label" for="ats-api-key">
                                    <span class="ats-settings-label-text"><?php esc_html_e('Moknah API Key', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-settings-label-desc"><?php esc_html_e('Enter your Moknah API key to enable text-to-speech conversion.', 'ats-moknah-article-to-speech'); ?></span>
                                </label>
                                <div class="ats-settings-field">
                                    <input type="password" id="ats-api-key" name="ats_moknah_api_key" value="" autocomplete="new-password" class="ats-input ats-input-large"
                                           placeholder="<?php esc_attr_e('Enter a new API key to replace current key', 'ats-moknah-article-to-speech'); ?>">
                                    <?php if ($masked_api_key !== ''): ?>
                                        <p class="description">
                                            <?php
                                            /* translators: %s: masked API key suffix */
                                            printf(esc_html__('Current key: %s', 'ats-moknah-article-to-speech'), esc_html($masked_api_key));
                                            ?>
                                        </p>
                                    <?php else: ?>
                                        <style><?php echo Notices::apiKeyHelpCss(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS ?></style>
                                        <?php echo Notices::apiKeyHelpHtml(false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?>
                                    <?php endif; ?>
                                    <?php if ($hasKey && !$hasVoices): ?>
                                        <p class="ats-s-empty"><?php esc_html_e('Unable to load voices from Moknah API. Please verify your API key is correct and has the necessary permissions.', 'ats-moknah-article-to-speech'); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="ats-settings-row">
                                <label class="ats-settings-label" for="ats-callback-url">
                                    <span class="ats-settings-label-text"><?php esc_html_e('Callback url', 'ats-moknah-article-to-speech'); ?> <span class="ats-settings-label-tag"><?php esc_html_e('( optional )', 'ats-moknah-article-to-speech'); ?></span></span>
                                    <span class="ats-settings-label-desc"><?php esc_html_e('Enter the callback URL to receive audio file notifications.', 'ats-moknah-article-to-speech'); ?></span>
                                </label>
                                <div class="ats-settings-field">
                                    <?php
                                    $default_callback_placeholder = sprintf(
                                    /* translators: %s: Default callback URL */
                                            __('Default: %s', 'ats-moknah-article-to-speech'),
                                            rest_url('ats-moknah/v1/callback')
                                    );
                                    ?>
                                    <input type="url" id="ats-callback-url" name="ats_moknah_callback_url" value="<?php echo esc_attr($callback); ?>" class="ats-input ats-input-large" dir="ltr"
                                           placeholder="<?php echo esc_attr($default_callback_placeholder); ?>">
                                </div>
                            </div>
                        </div>
                    </details>

                    <!-- Where the player appears -->
                    <details class="ats-s-fold" <?php echo $openWhere ? 'open' : ''; ?>>
                        <summary>
                            <span class="ats-s-icon dashicons dashicons-layout" aria-hidden="true"></span>
                            <span class="ats-s-fold__text">
                                <span class="ats-s-fold__title"><?php esc_html_e('Where the Player Appears', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-s-fold__summary"><?php echo $whereSummary ? esc_html(implode(' — ', $whereSummary)) : esc_html__('No content type enabled yet', 'ats-moknah-article-to-speech'); ?></span>
                            </span>
                            <span class="ats-s-fold__chev dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                        </summary>
                        <div class="ats-s-fold__body">
                            <p class="ats-s-fold__intro"><?php esc_html_e('Enable ATS per content type and choose where its player appears.', 'ats-moknah-article-to-speech'); ?></p>
                            <input type="hidden" name="ats_moknah_post_types[]" value="">
                            <table class="ats-pt-table">
                                <thead>
                                <tr>
                                    <th><?php esc_html_e('Post type', 'ats-moknah-article-to-speech'); ?></th>
                                    <th><?php esc_html_e('Enabled', 'ats-moknah-article-to-speech'); ?></th>
                                    <th><?php esc_html_e('Player position', 'ats-moknah-article-to-speech'); ?></th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                $ats_saved_positions = get_option('ats_moknah_player_positions', []);
                                foreach ($ats_available_types as $ats_pt_slug => $ats_pt_label):
                                    $ats_pt_on = in_array($ats_pt_slug, $ats_enabled_types, true);
                                    $ats_pt_pos = is_array($ats_saved_positions) && isset($ats_saved_positions[$ats_pt_slug], $ats_positions[$ats_saved_positions[$ats_pt_slug]])
                                            ? (string)$ats_saved_positions[$ats_pt_slug]
                                            : 'before_content';
                                    $ats_pt_sel = self::getPlayerSelector($ats_pt_slug);
                                    $ats_pt_id = 'ats-pt-' . $ats_pt_slug;
                                    ?>
                                    <tr class="<?php echo $ats_pt_on ? 'is-enabled' : 'is-disabled'; ?>">
                                        <td>
                                            <label for="<?php echo esc_attr($ats_pt_id); ?>" class="ats-pt-name">
                                                <?php echo esc_html($ats_pt_label); ?>
                                                <code><?php echo esc_html($ats_pt_slug); ?></code>
                                            </label>
                                        </td>
                                        <td>
                                            <label class="ats-toggle">
                                                <input type="checkbox" id="<?php echo esc_attr($ats_pt_id); ?>" class="ats-pt-toggle" name="ats_moknah_post_types[]" value="<?php echo esc_attr($ats_pt_slug); ?>" <?php checked($ats_pt_on); ?>>
                                                <span class="ats-toggle-slider"></span>
                                            </label>
                                        </td>
                                        <td>
                                            <select name="ats_moknah_player_positions[<?php echo esc_attr($ats_pt_slug); ?>]" class="ats-select ats-pt-position" aria-label="<?php esc_attr_e('Player position', 'ats-moknah-article-to-speech'); ?>">
                                                <?php foreach ($ats_positions as $ats_pos_key => $ats_pos_label): ?>
                                                    <option value="<?php echo esc_attr($ats_pos_key); ?>" <?php selected($ats_pt_pos, $ats_pos_key); ?>><?php echo esc_html($ats_pos_label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="ats-pt-selector<?php echo self::positionNeedsSelector($ats_pt_pos) ? '' : ' is-hidden'; ?>">
                                                <input type="text" class="ats-input ats-pt-selector-input" name="ats_moknah_player_selectors[<?php echo esc_attr($ats_pt_slug); ?>]" value="<?php echo esc_attr($ats_pt_sel); ?>" dir="ltr" spellcheck="false"
                                                       placeholder="<?php esc_attr_e('e.g. .entry-meta  or  #post-title  or  .wp-block-post-featured-image', 'ats-moknah-article-to-speech'); ?>">
                                                <span class="ats-pt-selector-help"><?php esc_html_e('CSS selector of the element (class, ID…). The first match on the page is used; if nothing matches, the player shows at the top of the content.', 'ats-moknah-article-to-speech'); ?></span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>

                    <!-- Text highlighting -->
                    <details class="ats-s-fold" <?php echo $openHighlight ? 'open' : ''; ?>>
                        <summary>
                            <span class="ats-s-icon dashicons dashicons-editor-textcolor" aria-hidden="true"></span>
                            <span class="ats-s-fold__text">
                                <span class="ats-s-fold__title"><?php esc_html_e('Text Highlighting', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-s-fold__summary">
                                    <?php
                                    if ($articleSelector === '') {
                                        esc_html_e('Article selector not set yet', 'ats-moknah-article-to-speech');
                                    } else {
                                        echo '<code>' . esc_html($articleSelector) . '</code>';
                                        if ($skipped) {
                                            echo ' · ';
                                            /* translators: %s: number of skipped selectors */
                                            echo esc_html(sprintf(_n('%s part skipped', '%s parts skipped', count($skipped), 'ats-moknah-article-to-speech'), number_format_i18n(count($skipped))));
                                        }
                                    }
                                    ?>
                                </span>
                            </span>
                            <span class="ats-s-fold__chev dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                        </summary>
                        <div class="ats-s-fold__body">
                            <div class="ats-settings-row">
                                <label class="ats-settings-label" for="ats-article-selector">
                                    <span class="ats-settings-label-text"><?php esc_html_e('Article Selector', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-settings-label-desc"><?php esc_html_e('Enter the innermost CSS selector that directly contains the post title and body.', 'ats-moknah-article-to-speech'); ?></span>
                                </label>
                                <div class="ats-settings-field">
                                    <input type="text" id="ats-article-selector" name="ats_moknah_article_selector" value="<?php echo esc_attr($articleSelector); ?>" class="ats-input ats-input-large" dir="ltr" spellcheck="false"
                                           placeholder="exp: .wp-site-blocks" required>
                                </div>
                            </div>
                            <div class="ats-settings-row">
                                <label class="ats-settings-label" for="ats-skipped-selectors">
                                    <span class="ats-settings-label-text"><?php esc_html_e('Skipped Selectors', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-settings-label-desc"><?php esc_html_e('A list of CSS selectors inside "Article Selector" which you plan to ignore them from being highlighted', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-settings-label-note"><?php esc_html_e('\'.highlighter-skip\' Selector is included by default', 'ats-moknah-article-to-speech'); ?></span>
                                </label>
                                <div class="ats-settings-field">
                                    <input type="text" id="ats-skipped-selectors" name="ats_moknah_skipped_selectors" value="<?php echo esc_attr(get_option('ats_moknah_skipped_selectors')); ?>" class="ats-input ats-input-large" dir="ltr" spellcheck="false"
                                           placeholder="exp: [.skip, .wp-caption-text]">
                                </div>
                            </div>
                        </div>
                    </details>

                    <!-- Plugin data: what happens when the plugin is deleted -->
                    <?php $deleteData = get_option(self::OPTION_DELETE_DATA, '0') === '1'; ?>
                    <details class="ats-s-fold">
                        <summary>
                            <span class="ats-s-icon dashicons dashicons-database" aria-hidden="true"></span>
                            <span class="ats-s-fold__text">
                                <span class="ats-s-fold__title"><?php esc_html_e('Plugin Data', 'ats-moknah-article-to-speech'); ?></span>
                                <span class="ats-s-fold__summary"><?php echo esc_html($deleteData
                                        ? __('Deleted when you delete the plugin', 'ats-moknah-article-to-speech')
                                        : __('Kept when you delete the plugin', 'ats-moknah-article-to-speech')); ?></span>
                            </span>
                            <span class="ats-s-fold__chev dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                        </summary>
                        <div class="ats-s-fold__body">
                            <div class="ats-settings-row ats-s-datarow">
                                <label class="ats-settings-label" for="ats-delete-data">
                                    <span class="ats-settings-label-text"><?php esc_html_e('Delete all data when the plugin is deleted', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-settings-label-desc"><?php esc_html_e('Off: your settings, the audio of every article, analytics and listener feedback stay in the database, so reinstalling the plugin picks up where you left off.', 'ats-moknah-article-to-speech'); ?></span>
                                    <span class="ats-settings-label-desc"><?php esc_html_e('On: deleting the plugin from the Plugins page removes all of it for good, and audio must be generated again (using credits). Deactivating the plugin never deletes anything.', 'ats-moknah-article-to-speech'); ?></span>
                                </label>
                                <div class="ats-settings-field">
                                    <input type="hidden" name="<?php echo esc_attr(self::OPTION_DELETE_DATA); ?>" value="0">
                                    <label class="ats-toggle ats-s-switch">
                                        <input type="checkbox" id="ats-delete-data" name="<?php echo esc_attr(self::OPTION_DELETE_DATA); ?>" value="1" <?php checked($deleteData); ?>>
                                        <span class="ats-toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </details>
                </section>

                <?php Cache::renderSaveDialog(); ?>
                <div class="ats-settings-footer ats-s-footer">
                    <span class="ats-s-footer__hint" id="ats-s-dirty" hidden><?php esc_html_e('You have unsaved changes.', 'ats-moknah-article-to-speech'); ?></span>
                    <?php submit_button(__('Save Settings', 'ats-moknah-article-to-speech'), 'primary', 'submit', false); ?>
                </div>
            </form>
        </div>
        <script>
            (function () {
                var form = document.querySelector('.ats-s .ats-settings-form');
                if (!form) return;
                // A required field inside a closed section: open it, or the browser cannot show the error.
                form.addEventListener('invalid', function (e) {
                    var fold = e.target.closest('details');
                    if (fold && !fold.open) fold.open = true;
                }, true);
                // "You have unsaved changes" next to the Save button.
                var hint = document.getElementById('ats-s-dirty');
                var mark = function () { if (hint) hint.hidden = false; };
                form.addEventListener('input', mark);
                form.addEventListener('change', mark);
                // Daily picks: add / remove rows.
                var box = form.querySelector('.ats-picks');
                if (box) {
                    var rows = box.querySelector('.ats-picks-rows');
                    var tpl = document.getElementById('ats-pick-template');
                    var add = box.querySelector('.ats-pick-add');
                    if (add) add.addEventListener('click', function () {
                        var i = parseInt(rows.getAttribute('data-next') || '0', 10);
                        rows.setAttribute('data-next', String(i + 1));
                        rows.insertAdjacentHTML('beforeend', tpl.innerHTML.split('__i__').join(String(i)));
                        var sel = rows.lastElementChild && rows.lastElementChild.querySelector('select');
                        if (sel) sel.focus();
                        mark();
                    });
                    rows.addEventListener('click', function (e) {
                        var btn = e.target.closest('.ats-pick-remove');
                        if (btn) { btn.closest('.ats-pick-row').remove(); mark(); }
                    });
                }
            })();
        </script>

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

    /**
     * Send the post to Moknah. On failure the post is marked "failed" with an
     * error code (see Errors) and a GenerationException is thrown.
     *
     * @throws GenerationException
     */
    public static function generateTTS($post_id)
    {
        $post_id = (int)$post_id;
        if (get_post_meta($post_id, '_ats_moknah_processing', true)) {
            throw new GenerationException('already_processing');
        }

        $current_status = get_post_meta($post_id, '_ats_moknah_status', true);
        $started_at = get_post_meta($post_id, '_ats_moknah_started_at', true);
        $timeout = 300; // 5 minutes

        if (in_array($current_status, ['preprocessing', 'processing', 'queued'], true) && $started_at) {
            if ((time() - (int)$started_at) < $timeout) {
                throw new GenerationException('already_processing');
            }
            Errors::markFailed($post_id, 'generation_timeout');
        }

        update_post_meta($post_id, '_ats_moknah_processing', '1');

        try {
            $post = get_post($post_id);
            if (!$post) {
                throw new GenerationException('post_not_found');
            }
            if (!self::isPostTypeEnabled((string)$post->post_type)) {
                throw new GenerationException('post_type_disabled');
            }

            $enabled = get_post_meta($post_id, '_ats_moknah_enabled', true);
            if ($enabled !== '1') {
                throw new GenerationException('not_enabled');
            }

            $language = Languages::normalize(get_post_meta($post_id, Languages::META_KEY, true));
            if ($language === '') {
                throw new GenerationException('language_required');
            }

            $apiKey = get_option('ats_moknah_api_key');
            if (empty($apiKey)) {
                throw new GenerationException('api_key_missing');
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
                throw new GenerationException('voice_required');
            }

            Errors::clear($post_id);
            update_post_meta($post_id, '_ats_moknah_status', 'processing');
            update_post_meta($post_id, '_ats_moknah_status_details', '');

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
                throw new GenerationException('content_empty');
            }

            if (self::textLength($content) < 50) {
                throw new GenerationException('content_too_short');
            }

            // Tashkeel is offered for Arabic only; the API rejects it for any other language.
            $preprocessing = get_post_meta($post_id, '_ats_moknah_preprocessing', true) === '2'
                    && Languages::supportsTashkeel($language) ? '2' : '0';

            $client->processText(
                    $content,
                    $post->post_title,
                    (string)$post_id,
                    (string)$voice_id,
                    $callbackURL,
                    $preprocessing,
                    true,
                    $language
            );

            update_post_meta($post_id, '_ats_moknah_audio_language', $language);
            update_post_meta($post_id, '_ats_moknah_status', 'queued');
            update_post_meta($post_id, '_ats_moknah_status_details', '');

        } catch (GenerationException $e) {
            Errors::markFailed($post_id, $e->getErrorCode(), $e->getDetails());
            throw $e;
        } catch (\Throwable $e) {
            Errors::markFailed($post_id, 'unknown', $e->getMessage());
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new GenerationException('unknown', $e->getMessage());
        } finally {
            delete_post_meta($post_id, '_ats_moknah_processing');
        }

    }
}

/**
 * Voices from the Moknah API: voice_id => [label, sample, badges].
 * $language ('en', 'ar', 'pt_BR'…) asks for names and badges in that language;
 * Moknah answers in English when it does not have it.
 */
function voice_list(string $language = 'en')
{
    try {
        $url = add_query_arg('language', rawurlencode($language), "https://moknah.io/api/v1/voices/");
        $apiKey = get_option('ats_moknah_api_key');

        if (empty($apiKey)) {
            return ['error' => 'API key is not configured'];
        }

        // Use WordPress HTTP API instead of cURL
        $response = wp_remote_post($url, [
                'timeout' => 30,
                'headers' => [
                        'Authorization' => 'Bearer ' . $apiKey,
                        'Accept-Language' => str_replace('_', '-', $language)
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
                    // Filter details for the voice picker: language ("Arabic - Egyptian"),
                    // gender, age and use_case ("Narration, Audiobook"). Strings only.
                    "badges" => array_map('sanitize_text_field', array_filter(
                            array_intersect_key((array)($voice['voice_badges'] ?? []), array_flip(['language', 'gender', 'age', 'use_case'])),
                            'is_scalar'
                    )),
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








