<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * Listening outside the article page:
 *  - "Listen" buttons on article lists (home, categories, search…) that play in a small bottom player.
 *  - "Continue listening": that bottom player offers the article a reader left unfinished
 *    (and the article player resumes where they stopped).
 *
 * Only on pages that do not already show the full article player. Each feature can be
 * switched off under Settings → Display Settings.
 */
class Listen
{
    public const OPTION_CONTINUE = 'ats_moknah_continue_listening';
    public const OPTION_LISTS = 'ats_moknah_list_listen';
    public const OPTION_SUGGEST = 'ats_moknah_suggest';
    /** Admin picks: list of ['date' => 'Y-m-d', 'post' => id] (one per language per day). */
    public const OPTION_PICKS = 'ats_moknah_suggest_picks';
    private const SUGGEST_CACHE = 'ats_moknah_suggest_';
    private const SUGGEST_TTL = 600;

    /** Up to this many list items get a button on one page (keeps the page data small). */
    private const MAX_ITEMS = 60;

    /** @var array<int, true> posts with audio seen in the loops of this page */
    private static array $seen = [];

    public static function register(): void
    {
        add_action('admin_init', static function () {
            foreach ([self::OPTION_CONTINUE, self::OPTION_LISTS, self::OPTION_SUGGEST] as $option) {
                register_setting('ats_moknah_settings', $option, [
                    'type' => 'string',
                    'default' => '1',
                    'sanitize_callback' => static fn($v) => $v === '1' ? '1' : '0',
                ]);
            }
            register_setting('ats_moknah_settings', self::OPTION_PICKS, [
                'type' => 'array',
                'default' => [],
                'sanitize_callback' => [self::class, 'sanitizePicks'],
            ]);
        });
        add_action('update_option_' . self::OPTION_PICKS, [self::class, 'flushSuggestions']);
        add_action('rest_api_init', static function () {
            register_rest_route('ats-moknah/v1', '/suggestion', [
                'methods' => 'GET',
                'callback' => [self::class, 'restSuggestion'],
                'permission_callback' => '__return_true',
                'args' => [
                    'lang' => ['type' => 'string', 'default' => ''],
                    'exclude' => ['type' => 'integer', 'default' => 0],
                ],
            ]);
        });
        add_action('the_post', [self::class, 'collect']);
        // Before wp_print_footer_scripts (priority 20), so the script can still be enqueued.
        add_action('wp_footer', [self::class, 'enqueue'], 5);
    }

    public static function continueEnabled(): bool
    {
        return get_option(self::OPTION_CONTINUE, '1') === '1';
    }

    public static function listsEnabled(): bool
    {
        return get_option(self::OPTION_LISTS, '1') === '1';
    }

    public static function suggestEnabled(): bool
    {
        return get_option(self::OPTION_SUGGEST, '1') === '1';
    }

    // ------------------------------------------------------------------ suggested listening

    /** Picks from today on, valid dates and articles with audio only, by date. */
    public static function sanitizePicks($input): array
    {
        if (!is_array($input)) return [];
        $today = wp_date('Y-m-d');
        $clean = [];
        foreach ($input as $row) {
            if (!is_array($row)) continue;
            $date = sanitize_text_field((string)($row['date'] ?? ''));
            $post_id = (int)($row['post'] ?? 0);
            $d = \DateTime::createFromFormat('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date || $date < $today || !$post_id) continue;
            $post = get_post($post_id);
            if (!$post instanceof \WP_Post || !self::hasAudio($post)) continue;
            $clean[$date . '|' . $post_id] = ['date' => $date, 'post' => $post_id];
        }
        ksort($clean);
        return array_slice(array_values($clean), 0, 200);
    }

    /**
     * Articles with audio for the picks list, newest first, grouped by language label.
     *
     * @return array<string, array<int, string>> language label => [post id => title]
     */
    public static function pickChoices(int $limit = 300): array
    {
        $ids = get_posts([
            'post_type' => Admin::getEnabledPostTypes(),
            'post_status' => 'publish',
            'numberposts' => $limit,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_query' => [
                ['key' => '_ats_moknah_enabled', 'value' => '1'],
                ['key' => '_ats_moknah_audio_url', 'value' => '', 'compare' => '!='],
            ],
        ]);
        $groups = [];
        foreach ($ids as $post_id) {
            $lang = self::postLanguage((int)$post_id);
            $label = $lang !== '' ? Languages::label($lang) : __('Other', 'ats-moknah-article-to-speech');
            $title = trim(wp_strip_all_tags(html_entity_decode(get_the_title($post_id), ENT_QUOTES, 'UTF-8')));
            $groups[$label][(int)$post_id] = $title !== '' ? $title : __('Untitled article', 'ats-moknah-article-to-speech');
        }
        return $groups;
    }

    /** @return array<int, array{date: string, post: int}> */
    public static function picks(): array
    {
        $picks = get_option(self::OPTION_PICKS, []);
        return is_array($picks) ? $picks : [];
    }

    public static function flushSuggestions(): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_' . self::SUGGEST_CACHE) . '%',
            $wpdb->esc_like('_transient_timeout_' . self::SUGGEST_CACHE) . '%'
        ));
    }

    /** Language of a post's audio ('' when not known). */
    private static function postLanguage(int $post_id): string
    {
        $audio = Languages::normalize(get_post_meta($post_id, '_ats_moknah_audio_language', true));
        return $audio !== '' ? $audio : Languages::forPost($post_id);
    }

    /**
     * The article to suggest today in the visitor's language:
     * the admin's pick for today, else today's most played, else this week's, else the newest.
     *
     * @return array{post: \WP_Post, kind: string}|null
     */
    public static function suggestion(string $lang, int $exclude = 0): ?array
    {
        $lang = Languages::normalize($lang);
        $today = wp_date('Y-m-d');
        $ok = static function ($post_id) use ($lang, $exclude): ?\WP_Post {
            $post_id = (int)$post_id;
            if (!$post_id || $post_id === $exclude) return null;
            $post = get_post($post_id);
            if (!$post instanceof \WP_Post || !self::hasAudio($post)) return null;
            // Same language as the page (a post without a known language fits any page).
            $post_lang = self::postLanguage($post_id);
            if ($lang !== '' && $post_lang !== '' && $post_lang !== $lang) return null;
            return $post;
        };

        foreach (self::picks() as $pick) {
            if (($pick['date'] ?? '') === $today && ($post = $ok($pick['post'] ?? 0))) {
                return ['post' => $post, 'kind' => 'pick'];
            }
        }

        global $wpdb;
        $daily = \AtsMoknahAnalyticsDb::qt($wpdb, \AtsMoknahAnalyticsDb::TABLE_DAILY);
        $week_start = wp_date('Y-m-d', time() - 6 * DAY_IN_SECONDS);
        $queries = [
            'today' => $wpdb->prepare("SELECT post_id FROM {$daily} WHERE day = %s AND plays > 0 ORDER BY plays DESC, listen_seconds DESC LIMIT 50", $today),
            'week' => $wpdb->prepare("SELECT post_id FROM {$daily} WHERE day BETWEEN %s AND %s AND plays > 0 GROUP BY post_id ORDER BY SUM(plays) DESC, SUM(listen_seconds) DESC LIMIT 50", $week_start, $today),
        ];
        foreach ($queries as $kind => $sql) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
            foreach ((array)$wpdb->get_col($sql) as $post_id) {
                if ($post = $ok($post_id)) return ['post' => $post, 'kind' => $kind];
            }
        }

        $recent = get_posts([
            'post_type' => Admin::getEnabledPostTypes(),
            'post_status' => 'publish',
            'numberposts' => 30,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_query' => [
                ['key' => '_ats_moknah_enabled', 'value' => '1'],
                ['key' => '_ats_moknah_audio_url', 'value' => '', 'compare' => '!='],
            ],
        ]);
        foreach ($recent as $post_id) {
            if ($post = $ok($post_id)) return ['post' => $post, 'kind' => 'new'];
        }
        return null;
    }

    public static function restSuggestion(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!self::suggestEnabled()) {
            return new \WP_REST_Response(['item' => null], 200);
        }
        $lang = Languages::normalize((string)$request->get_param('lang'));
        $exclude = max(0, (int)$request->get_param('exclude'));
        $key = self::SUGGEST_CACHE . md5(wp_date('Y-m-d') . '|' . $lang . '|' . $exclude);
        $data = get_transient($key);
        if (!is_array($data)) {
            $found = self::suggestion($lang, $exclude);
            $data = ['day' => wp_date('Y-m-d'), 'item' => $found ? self::item($found['post'], true) + ['kind' => $found['kind']] : null];
            set_transient($key, $data, self::SUGGEST_TTL);
        }
        $response = new \WP_REST_Response($data, 200);
        // Same answer for everyone today: let browsers and proxies keep it briefly.
        $response->header('Cache-Control', 'public, max-age=300');
        return $response;
    }

    /** Remember every post with audio that a loop on this page shows. */
    public static function collect($post): void
    {
        if (is_admin() || wp_doing_ajax() || is_feed() || !self::listsEnabled()) return;
        if (!$post instanceof \WP_Post || count(self::$seen) >= self::MAX_ITEMS) return;
        if (isset(self::$seen[$post->ID]) || !self::hasAudio($post)) return;
        self::$seen[$post->ID] = true;
    }

    private static function hasAudio(\WP_Post $post): bool
    {
        if ($post->post_status !== 'publish' || post_password_required($post)) return false;
        if (!Admin::isPostTypeEnabled((string)$post->post_type)) return false;
        if (get_post_meta($post->ID, '_ats_moknah_enabled', true) !== '1') return false;
        return (string)get_post_meta($post->ID, '_ats_moknah_audio_url', true) !== '';
    }

    /** What the bottom player needs to play one article. */
    private static function item(\WP_Post $post, bool $track): array
    {
        $seconds = Duration::forPlayer((int)$post->ID);
        $title = trim(wp_strip_all_tags(html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8')));
        $item = [
            'id' => (int)$post->ID,
            'title' => $title !== '' ? $title : __('Untitled article', 'ats-moknah-article-to-speech'),
            'url' => (string)get_permalink($post),
            'audio' => esc_url_raw((string)get_post_meta($post->ID, '_ats_moknah_audio_url', true)),
            'duration' => $seconds > 0 ? round($seconds, 2) : 0,
            /* translators: %s: number of minutes */
            'minutes' => $seconds > 0 ? sprintf(__('%s min', 'ats-moknah-article-to-speech'), number_format_i18n(Duration::minutes($seconds))) : '',
        ];
        if ($track) {
            $item['token'] = \AtsMoknahFrontend::analyticsToken((int)$post->ID);
            $item['voice'] = sanitize_text_field((string)get_post_meta($post->ID, '_ats_moknah_voice_id', true));
        }
        return $item;
    }

    public static function enqueue(): void
    {
        if (is_admin() || is_feed() || is_embed()) return;
        // The article page has the full player (and its own "continue listening").
        if (\AtsMoknahFrontend::playerRendered()) return;

        $lists = self::listsEnabled();
        $continue = self::continueEnabled();
        $suggest = self::suggestEnabled();
        if (!$lists && !$continue && !$suggest) return;

        $current = is_singular() ? (int)get_queried_object_id() : 0;
        // Signed-in users (editors checking the site) are not counted, as on the article page.
        $track = !(is_user_logged_in() && apply_filters('ats_moknah_analytics_exclude_logged_in', true, get_current_user_id()));

        $items = [];
        if ($lists) {
            foreach (array_keys(self::$seen) as $post_id) {
                if ($post_id === $current) continue;
                $post = get_post($post_id);
                if ($post instanceof \WP_Post) {
                    $items[] = self::item($post, $track);
                }
            }
        }
        // Nothing to show: no list items, no continue offer and no suggestion possible.
        if (!$items && !$continue && !$suggest) return;

        $preset = \AtsMoknahFrontend::publishedPreset();
        $theme = ($preset['defaultTheme'] ?? 'dark') === 'light' ? 'light' : 'dark';

        wp_enqueue_style('ats-moknah-listen', ATS_MOKNAH_URL . 'assets/css/ats-listen.css', [], filemtime(ATS_MOKNAH_PATH . 'assets/css/ats-listen.css'));
        // The bar uses the player's default theme; the list buttons sit on the page itself,
        // which is light on most sites, so they use the light theme's accent.
        $vars = sprintf(
            '.ats-listen,.ats-suggest{--ats-l-bg:%s;--ats-l-accent:%s;--ats-l-text:%s}.ats-listen-btn{--ats-l-accent:%s}',
            $preset[$theme . 'Bg'] ?? ($theme === 'light' ? '#ffffff' : '#000000'),
            $preset[$theme . 'Accent'] ?? '#ea8606',
            $preset[$theme . 'Text'] ?? ($theme === 'light' ? '#000000' : '#ffffff'),
            $preset['lightAccent'] ?? '#ea8606'
        );
        wp_add_inline_style('ats-moknah-listen', $vars);

        wp_enqueue_script('ats-moknah-listen', ATS_MOKNAH_URL . 'assets/js/ats-listen.js', [], filemtime(ATS_MOKNAH_PATH . 'assets/js/ats-listen.js'), true);
        $config = [
            'items' => $items,
            'lists' => $lists,
            'continue' => $continue,
            'suggest' => $suggest ? [
                'rest' => esc_url_raw(rest_url('ats-moknah/v1/suggestion')),
                'exclude' => $current,
            ] : null,
            'theme' => $theme,
            'speed' => (string)($preset['defaultSpeed'] ?? '1'),
            'analytics' => $track ? [
                'script' => ATS_MOKNAH_URL . 'assets/js/player-analytics.js?ver=' . filemtime(ATS_MOKNAH_PATH . 'assets/js/player-analytics.js'),
                'restUrl' => esc_url_raw(rest_url('ats-moknah/v1/analytics')),
                'bucketSize' => \AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE,
            ] : null,
            'i18n' => [
                'listen' => __('Listen', 'ats-moknah-article-to-speech'),
                'playing' => __('Playing', 'ats-moknah-article-to-speech'),
                'paused' => __('Paused', 'ats-moknah-article-to-speech'),
                'continue' => __('Continue listening', 'ats-moknah-article-to-speech'),
                'play' => __('Play', 'ats-moknah-article-to-speech'),
                'pause' => __('Pause', 'ats-moknah-article-to-speech'),
                'close' => __('Close', 'ats-moknah-article-to-speech'),
                'seek' => __('Audio position', 'ats-moknah-article-to-speech'),
                'speed' => __('Playback speed', 'ats-moknah-article-to-speech'),
                'open' => __('Open the article', 'ats-moknah-article-to-speech'),
                /* translators: %s: article title */
                'listenTo' => __('Listen to “%s”', 'ats-moknah-article-to-speech'),
                'error' => __('Couldn’t load the audio. Tap play to try again.', 'ats-moknah-article-to-speech'),
                'region' => __('Audio player', 'ats-moknah-article-to-speech'),
                'suggestRegion' => __('Suggested listening', 'ats-moknah-article-to-speech'),
                'kindPick' => __('Today’s pick', 'ats-moknah-article-to-speech'),
                'kindToday' => __('Most listened today', 'ats-moknah-article-to-speech'),
                'kindWeek' => __('Popular this week', 'ats-moknah-article-to-speech'),
                'kindNew' => __('New to listen', 'ats-moknah-article-to-speech'),
                'listenNow' => __('Listen now', 'ats-moknah-article-to-speech'),
                /* translators: %s: number of minutes */
                'minutes' => __('%s min', 'ats-moknah-article-to-speech'),
                'notNow' => __('Not now', 'ats-moknah-article-to-speech'),
            ],
        ];
        wp_add_inline_script('ats-moknah-listen', 'window.atsMoknahListen=' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';', 'before');
    }
}
