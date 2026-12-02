<?php

if (!defined('ABSPATH')) {
    exit;
}

class AtsMoknahAnalyticsAdmin
{
    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin_assets']);
        add_action('admin_post_atsmoknah_export_csv', [self::class, 'export_csv']);
        add_action('wp_ajax_ats_moknah_heatmap_search_posts', [self::class, 'ajax_search_heatmap_posts']);
    }

    public static function menu(): void
    {
        add_submenu_page(
            'ats-moknah-article-to-speech',
            __('Analytics', 'ats-moknah-article-to-speech'),
            __('Analytics', 'ats-moknah-article-to-speech'),
            'manage_options',
            'ats-moknah-analytics',
            [self::class, 'render_page']
        );
    }

    public static function enqueue_admin_assets($hook): void
    {
        if ($hook !== 'ats-moknah_page_ats-moknah-analytics') {
            return;
        }
        $css_path = ATS_MOKNAH_PATH . 'assets/css/admin-analytics.css';
        $js_path = ATS_MOKNAH_PATH . 'assets/js/admin-analytics.js';
        $css_ver = file_exists($css_path) ? (string) filemtime($css_path) : '1.0.0';
        $js_ver = file_exists($js_path) ? (string) filemtime($js_path) : '1.0.0';

        // Shared Moknah header and colours (same as Settings and Player Design).
        wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/css/admin.css'));
        wp_enqueue_style('ats-moknah-admin-analytics', ATS_MOKNAH_URL . 'assets/css/admin-analytics.css', ['ats-moknah-admin'], $css_ver);

        wp_enqueue_style(
            'ats-moknah-flatpickr',
            ATS_MOKNAH_URL . 'assets/vendor/flatpickr/flatpickr.min.css',
            [],
            '4.6.13'
        );

        wp_enqueue_style(
            'ats-moknah-flatpickr-theme',
            ATS_MOKNAH_URL . 'assets/vendor/flatpickr/themes/light.css',
            ['ats-moknah-flatpickr'],
            '4.6.13'
        );

        wp_enqueue_script(
            'ats-moknah-flatpickr',
            ATS_MOKNAH_URL . 'assets/vendor/flatpickr/flatpickr.min.js',
            [],
            '4.6.13',
            true
        );
        wp_enqueue_script('ats-moknah-admin-analytics', ATS_MOKNAH_URL . 'assets/js/admin-analytics.js', ['ats-moknah-flatpickr'], $js_ver, true);

        wp_localize_script('ats-moknah-admin-analytics', 'atsMoknahAnalyticsAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'heatmapSearchNonce' => wp_create_nonce('ats_moknah_heatmap_search_posts'),
            'i18n' => [
                'searchPlaceholder' => __('Search posts by title…', 'ats-moknah-article-to-speech'),
                'searchHint' => __('Type at least 2 characters to search any post.', 'ats-moknah-article-to-speech'),
                'searching' => __('Searching…', 'ats-moknah-article-to-speech'),
                'noResults' => __('No posts found.', 'ats-moknah-article-to-speech'),
                'loadMore' => __('Load more results', 'ats-moknah-article-to-speech'),
            ],
        ]);
    }

    private static function normalize_group_by($raw): string
    {
        $group_by = sanitize_key((string) $raw);
        return in_array($group_by, ['post', 'voice', 'country', 'device'], true) ? $group_by : 'post';
    }

    private static function get_group_title(string $group_by): string
    {
        if ($group_by === 'voice') {
            return __('Voice', 'ats-moknah-article-to-speech');
        }
        if ($group_by === 'country') {
            return __('Country', 'ats-moknah-article-to-speech');
        }
        if ($group_by === 'device') {
            return __('Device', 'ats-moknah-article-to-speech');
        }
        return __('Post Title', 'ats-moknah-article-to-speech');
    }

    private static function get_unique_visitors_note(string $group_by): string
    {
        if ($group_by === 'voice') {
            return __('Voice view counts unique visitors per voice preference: one visitor can be counted once in each voice they used.', 'ats-moknah-article-to-speech');
        }
        if ($group_by === 'country' || $group_by === 'device') {
            return __('Country and device views use website-wide unique visitors: each visitor is counted once in totals for the selected filters.', 'ats-moknah-article-to-speech');
        }

        return __('Post view counts unique visitors per post: one visitor is counted once per post they visited.', 'ats-moknah-article-to-speech');
    }

    private static function should_show_segment_unique_visitors(string $group_by): bool
    {
        return in_array($group_by, ['country', 'device'], true);
    }

    private static function get_dimension_field(string $group_by, string $alias): string
    {
        if ($group_by === 'voice') {
            return "{$alias}.voice_id";
        }
        if ($group_by === 'country') {
            return "{$alias}.country_code";
        }
        return "{$alias}.device_type";
    }

    private static function human_dimension_label(string $group_by, string $raw): string
    {
        if ($group_by === 'country') {
            $cc = strtoupper($raw);
            return ($cc === '' || $cc === 'ZZ') ? __('Unknown', 'ats-moknah-article-to-speech') : $cc;
        }

        return ($raw === '' || $raw === 'unknown') ? __('Unknown', 'ats-moknah-article-to-speech') : $raw;
    }

    private static function get_voice_label_map(): array
    {
        static $map = null;
        if (is_array($map)) {
            return $map;
        }

        $map = [];

        if (class_exists('\\AtsMoknahPlugin\\Admin') && method_exists('\\AtsMoknahPlugin\\Admin', 'getVoices')) {
            $voices = \AtsMoknahPlugin\Admin::getVoices();
            if (is_array($voices)) {
                foreach ($voices as $voice_id => $info) {
                    $label = '';
                    if (is_array($info) && isset($info['label'])) {
                        $label = sanitize_text_field((string) $info['label']);
                    }
                    if ($label !== '') {
                        $map[(string) $voice_id] = $label;
                    }
                }
            }
        }

        return $map;
    }

    private static function resolve_voice_label(string $voice_id): string
    {
        $map = self::get_voice_label_map();
        $key = (string) $voice_id;

        if ($key === '' || $key === 'unknown') {
            return __('Unknown', 'ats-moknah-article-to-speech');
        }

        return $map[$key] ?? $key;
    }

    private static function fetch_report_data(
        string $search,
        string $range,
        string $from,
        string $to,
        string $group_by,
        int $per,
        int $offset,
        bool $need_counts
    ): array {
        global $wpdb;

        AtsMoknahAnalyticsDb::maybe_create_tables();

        $totals_table = AtsMoknahAnalyticsDb::qt($wpdb, AtsMoknahAnalyticsDb::TABLE_TOTALS);
        $daily_table = AtsMoknahAnalyticsDb::qt($wpdb, AtsMoknahAnalyticsDb::TABLE_DAILY);
        $daily_dim_table = AtsMoknahAnalyticsDb::qt($wpdb, AtsMoknahAnalyticsDb::TABLE_DAILY_DIMENSIONS);
        $unique_table = AtsMoknahAnalyticsDb::qt($wpdb, AtsMoknahAnalyticsDb::TABLE_UNIQUE_VISITS);

        [$date_start, $date_end] = AtsMoknahAnalyticsDb::date_range_bounds($range, $from, $to);

        $rows = [];
        $total_rows = 0;
        $totals = (object) ['impressions' => 0, 'plays' => 0, 'completions' => 0, 'listen_seconds' => 0];
        $unique_map = [];
        $total_unique_visits = 0;

        if ($group_by === 'post') {
            $where = "WHERE p.post_type <> %s AND p.post_status <> %s";
            $params = ['revision', 'trash'];
            if ($search !== '') {
                $where .= " AND p.post_title LIKE %s";
                $params[] = '%' . $wpdb->esc_like($search) . '%';
            }

            if ($range !== 'all' && $date_start && $date_end) {
                $where_daily = $where . " AND d.day BETWEEN %s AND %s";
                $params_daily = array_merge($params, [$date_start, $date_end]);

                if ($need_counts) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $total_rows = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM (
                            SELECT d.post_id
                            FROM {$daily_table} d
                            JOIN {$wpdb->posts} p ON p.ID = d.post_id
                            {$where_daily}
                            GROUP BY d.post_id
                        ) sub",
                        $params_daily
                    ));
                }

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT d.post_id AS group_key,
                            SUM(d.impressions) AS impressions,
                            SUM(d.plays) AS plays,
                            SUM(d.completions) AS completions,
                            SUM(d.listen_seconds) AS listen_seconds,
                            MAX(d.updated_at) AS updated_at,
                            (CASE WHEN SUM(d.impressions) > 0 THEN ROUND(SUM(d.plays)*100/SUM(d.impressions),2) ELSE 0 END) AS play_rate,
                            (CASE WHEN SUM(d.plays) > 0 THEN ROUND(SUM(d.completions)*100/SUM(d.plays),2) ELSE 0 END) AS completion_rate
                     FROM {$daily_table} d
                     JOIN {$wpdb->posts} p ON p.ID = d.post_id
                     {$where_daily}
                     GROUP BY d.post_id
                     ORDER BY updated_at DESC
                     LIMIT %d OFFSET %d",
                    array_merge($params_daily, [$per, $offset])
                ));

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $totals = $wpdb->get_row($wpdb->prepare(
                    "SELECT SUM(d.impressions) AS impressions,
                            SUM(d.plays) AS plays,
                            SUM(d.completions) AS completions,
                            SUM(d.listen_seconds) AS listen_seconds
                     FROM {$daily_table} d
                     JOIN {$wpdb->posts} p ON p.ID = d.post_id
                     {$where_daily}",
                    $params_daily
                ));

                $where_unique = "WHERE p.post_type <> %s AND p.post_status <> %s AND u.day BETWEEN %s AND %s";
                $params_unique = ['revision', 'trash', $date_start, $date_end];
                if ($search !== '') {
                    $where_unique .= " AND p.post_title LIKE %s";
                    $params_unique[] = '%' . $wpdb->esc_like($search) . '%';
                }
            } else {
                if ($need_counts) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $total_rows = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$totals_table} t
                         JOIN {$wpdb->posts} p ON p.ID = t.post_id
                         {$where}",
                        $params
                    ));
                }

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT t.post_id AS group_key,
                            t.impressions,
                            t.plays,
                            t.completions,
                            t.listen_seconds,
                            t.updated_at,
                            (CASE WHEN t.impressions > 0 THEN ROUND(t.plays*100/t.impressions,2) ELSE 0 END) AS play_rate,
                            (CASE WHEN t.plays > 0 THEN ROUND(t.completions*100/t.plays,2) ELSE 0 END) AS completion_rate
                     FROM {$totals_table} t
                     JOIN {$wpdb->posts} p ON p.ID = t.post_id
                     {$where}
                     ORDER BY t.updated_at DESC
                     LIMIT %d OFFSET %d",
                    array_merge($params, [$per, $offset])
                ));

                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $totals = $wpdb->get_row($wpdb->prepare(
                    "SELECT SUM(t.impressions) AS impressions,
                            SUM(t.plays) AS plays,
                            SUM(t.completions) AS completions,
                            SUM(t.listen_seconds) AS listen_seconds
                     FROM {$totals_table} t
                     JOIN {$wpdb->posts} p ON p.ID = t.post_id
                     {$where}",
                    $params
                ));

                $where_unique = "WHERE p.post_type <> %s AND p.post_status <> %s";
                $params_unique = ['revision', 'trash'];
                if ($search !== '') {
                    $where_unique .= " AND p.post_title LIKE %s";
                    $params_unique[] = '%' . $wpdb->esc_like($search) . '%';
                }
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $unique_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.post_id AS group_key, COUNT(DISTINCT u.visitor_hash) AS unique_visits
                 FROM {$unique_table} u
                 JOIN {$wpdb->posts} p ON p.ID = u.post_id
                 {$where_unique}
                 GROUP BY u.post_id",
                $params_unique
            ));

            foreach ($unique_rows as $ur) {
                $unique_map[(string) $ur->group_key] = (int) $ur->unique_visits;
            }

            // Website-wide unique visitors under the current filters.
            $total_unique_visits = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT u.visitor_hash)
                 FROM {$unique_table} u
                 JOIN {$wpdb->posts} p ON p.ID = u.post_id
                 {$where_unique}",
                $params_unique
            ));

            foreach ($rows as $row) {
                $row->group_label = get_the_title((int) $row->group_key);
                $row->unique_visits = $unique_map[(string) $row->group_key] ?? 0;
            }
        } else {
            $group_field_d = self::get_dimension_field($group_by, 'd');
            $group_field_u = self::get_dimension_field($group_by, 'u');

            $where_d = "WHERE p.post_type <> %s AND p.post_status <> %s";
            $params_d = ['revision', 'trash'];
            if ($date_start && $date_end) {
                $where_d .= " AND d.day BETWEEN %s AND %s";
                $params_d[] = $date_start;
                $params_d[] = $date_end;
            }
            if ($search !== '') {
                $where_d .= " AND {$group_field_d} LIKE %s";
                $params_d[] = '%' . $wpdb->esc_like($search) . '%';
            }

            if ($need_counts) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $total_rows = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM (
                        SELECT {$group_field_d}
                        FROM {$daily_dim_table} d
                        JOIN {$wpdb->posts} p ON p.ID = d.post_id
                        {$where_d}
                        GROUP BY {$group_field_d}
                    ) sub",
                    $params_d
                ));
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$group_field_d} AS group_key,
                        SUM(d.impressions) AS impressions,
                        SUM(d.plays) AS plays,
                        SUM(d.completions) AS completions,
                        SUM(d.listen_seconds) AS listen_seconds,
                        MAX(d.updated_at) AS updated_at,
                        (CASE WHEN SUM(d.impressions) > 0 THEN ROUND(SUM(d.plays)*100/SUM(d.impressions),2) ELSE 0 END) AS play_rate,
                        (CASE WHEN SUM(d.plays) > 0 THEN ROUND(SUM(d.completions)*100/SUM(d.plays),2) ELSE 0 END) AS completion_rate
                 FROM {$daily_dim_table} d
                 JOIN {$wpdb->posts} p ON p.ID = d.post_id
                 {$where_d}
                 GROUP BY {$group_field_d}
                 ORDER BY updated_at DESC
                 LIMIT %d OFFSET %d",
                array_merge($params_d, [$per, $offset])
            ));

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $totals = $wpdb->get_row($wpdb->prepare(
                "SELECT SUM(d.impressions) AS impressions,
                        SUM(d.plays) AS plays,
                        SUM(d.completions) AS completions,
                        SUM(d.listen_seconds) AS listen_seconds
                 FROM {$daily_dim_table} d
                 JOIN {$wpdb->posts} p ON p.ID = d.post_id
                 {$where_d}",
                $params_d
            ));

            $where_u = "WHERE p.post_type <> %s AND p.post_status <> %s";
            $params_u = ['revision', 'trash'];
            if ($date_start && $date_end) {
                $where_u .= " AND u.day BETWEEN %s AND %s";
                $params_u[] = $date_start;
                $params_u[] = $date_end;
            }
            if ($search !== '') {
                $where_u .= " AND {$group_field_u} LIKE %s";
                $params_u[] = '%' . $wpdb->esc_like($search) . '%';
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $unique_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$group_field_u} AS group_key, COUNT(DISTINCT u.visitor_hash) AS unique_visits
                 FROM {$unique_table} u
                 JOIN {$wpdb->posts} p ON p.ID = u.post_id
                 {$where_u}
                 GROUP BY {$group_field_u}",
                $params_u
            ));

            foreach ($unique_rows as $ur) {
                $unique_map[(string) $ur->group_key] = (int) $ur->unique_visits;
            }

            $total_unique_visits = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT u.visitor_hash)
                 FROM {$unique_table} u
                 JOIN {$wpdb->posts} p ON p.ID = u.post_id
                 {$where_u}",
                $params_u
            ));


            foreach ($rows as $row) {
                $key = (string) $row->group_key;
                if ($group_by === 'voice') {
                    $row->group_label = self::resolve_voice_label($key);
                } else {
                    $row->group_label = self::human_dimension_label($group_by, $key);
                }
                $row->unique_visits = $unique_map[$key] ?? 0;
            }
        }

        if (!$totals) {
            $totals = (object) ['impressions' => 0, 'plays' => 0, 'completions' => 0, 'listen_seconds' => 0];
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
            'total_rows' => $total_rows,
            'total_unique_visits' => $total_unique_visits,
            'date_start' => $date_start,
            'date_end' => $date_end,
        ];
    }

    private static function fetch_heatmap_data(int $post_id, string $range, string $from, string $to): array
    {
        global $wpdb;

        AtsMoknahAnalyticsDb::maybe_create_tables();

        $heatmap_table = AtsMoknahAnalyticsDb::qt($wpdb, AtsMoknahAnalyticsDb::TABLE_LISTEN_HEATMAP);
        [$date_start, $date_end] = AtsMoknahAnalyticsDb::date_range_bounds($range, $from, $to);

        $where = "WHERE h.post_id = %d";
        $params = [$post_id];

        if ($range !== 'all' && $date_start && $date_end) {
            $where .= " AND h.day BETWEEN %s AND %s";
            $params[] = $date_start;
            $params[] = $date_end;
        }

        $cache_key = 'ats_moknah_heatmap_' . md5(wp_json_encode([$post_id, $range, $date_start, $date_end]));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $duration = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(h.time_bucket)
             FROM {$heatmap_table} h
             {$where}",
            $params
        ));
        $duration = max(0, $duration + AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE);

        $max_points = 240;
        $native_bucket = max(1, (int) AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE);
        $target_bucket = $native_bucket;

        if ($duration > 0) {
            $target_bucket = (int) ceil($duration / $max_points);
            $target_bucket = max($native_bucket, $target_bucket);
            if ($target_bucket % $native_bucket !== 0) {
                $target_bucket = (int) (ceil($target_bucket / $native_bucket) * $native_bucket);
            }
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $heatmap_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT FLOOR(h.time_bucket / %d) * %d AS time_bucket, SUM(h.visitor_count) AS listener_count
             FROM {$heatmap_table} h
             {$where}
             GROUP BY FLOOR(h.time_bucket / %d)
             ORDER BY time_bucket ASC",
            array_merge([$target_bucket, $target_bucket], $params, [$target_bucket])
        ));

        $heatmap_data = [];
        $max_listeners = 0;
        if (!empty($heatmap_rows)) {
            foreach ($heatmap_rows as $row) {
                $bucket = max(0, (int) $row->time_bucket);
                $listeners = (int) $row->listener_count;
                $heatmap_data[$bucket] = $listeners;
                $max_listeners = max($max_listeners, $listeners);
                $duration = max($duration, $bucket + $target_bucket);
            }
        }

        $result = [
            'post_id' => $post_id,
            'heatmap' => $heatmap_data,
            'max_listeners' => $max_listeners,
            'duration' => $duration,
            'date_start' => $date_start,
            'date_end' => $date_end,
            'bucket_size' => $target_bucket,
            'points' => count($heatmap_data),
            'is_aggregated' => $target_bucket > $native_bucket,
        ];

        set_transient($cache_key, $result, 300);

        return $result;
    }

    /** "Last Month", "All Time" or "2026-11-01 – 2026-11-30" for the header chip. */
    public static function period_label(string $range, string $from = '', string $to = ''): string
    {
        $labels = [
            'all' => __('All Time', 'ats-moknah-article-to-speech'),
            'today' => __('Today', 'ats-moknah-article-to-speech'),
            'yesterday' => __('Yesterday', 'ats-moknah-article-to-speech'),
            'this_week' => __('This Week', 'ats-moknah-article-to-speech'),
            'last_week' => __('Last Week', 'ats-moknah-article-to-speech'),
            'this_month' => __('This Month', 'ats-moknah-article-to-speech'),
            'last_month' => __('Last Month', 'ats-moknah-article-to-speech'),
            'this_year' => __('This Year', 'ats-moknah-article-to-speech'),
            'last_year' => __('Last Year', 'ats-moknah-article-to-speech'),
        ];
        if ($range === 'custom') {
            if ($from !== '' && $to !== '') {
                $fmt = get_option('date_format');
                $a = strtotime($from);
                $b = strtotime($to);
                if ($a && $b) {
                    return date_i18n($fmt, $a) . ' – ' . date_i18n($fmt, $b);
                }
            }
            return __('Custom Range', 'ats-moknah-article-to-speech');
        }
        return $labels[$range] ?? $labels['all'];
    }

    /** Listening time as "45 min" or "240 h 20 min". */
    public static function format_listen_time(float $seconds): string
    {
        $minutes = (int)round(max(0, $seconds) / 60);
        if ($minutes < 60) {
            /* translators: %s: number of minutes */
            return sprintf(__('%s min', 'ats-moknah-article-to-speech'), number_format_i18n($minutes));
        }
        /* translators: 1: hours, 2: minutes */
        return sprintf(__('%1$s h %2$s min', 'ats-moknah-article-to-speech'), number_format_i18n(intdiv($minutes, 60)), number_format_i18n($minutes % 60));
    }

    /** Moknah header + Overview / Heatmap tabs, shared by both analytics views (1.5.0). */
    public static function render_header(string $tab, string $title, string $subtitle, array $chips = []): void
    {
        $logo = ATS_MOKNAH_URL . 'assets/images/logo-mark.svg';
        $tabs = [
            'overview' => [__('Overview', 'ats-moknah-article-to-speech'), admin_url('admin.php?page=ats-moknah-analytics'), 'dashicons-chart-bar'],
            'heatmap' => [__('Listen Heatmap', 'ats-moknah-article-to-speech'), admin_url('admin.php?page=ats-moknah-analytics&tab=heatmap'), 'dashicons-chart-area'],
        ];
        ?>
        <header class="ats-s-hero">
            <div class="ats-s-hero__brand">
                <img src="<?php echo esc_url($logo); ?>" alt="<?php esc_attr_e('Moknah Logo', 'ats-moknah-article-to-speech'); ?>" class="ats-settings-logo">
                <div>
                    <h1><?php echo esc_html($title); ?></h1>
                    <p class="ats-an-hero__sub"><?php echo esc_html($subtitle); ?></p>
                    <?php if ($chips): ?>
                        <div class="ats-s-status">
                            <?php foreach ($chips as $chip): ?>
                                <span class="ats-s-chip"><?php echo esc_html($chip); ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <nav class="ats-s-links" aria-label="<?php esc_attr_e('ATS Moknah', 'ats-moknah-article-to-speech'); ?>">
                <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-article-to-speech')); ?>"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><?php esc_html_e('Settings', 'ats-moknah-article-to-speech'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-player-design')); ?>"><span class="dashicons dashicons-art" aria-hidden="true"></span><?php esc_html_e('Player Design', 'ats-moknah-article-to-speech'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=' . \AtsMoknahPlugin\Feedback::PAGE_SLUG)); ?>"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e('Listener Feedback', 'ats-moknah-article-to-speech'); ?></a>
            </nav>
        </header>
        <hr class="wp-header-end">
        <nav class="ats-an-tabs" aria-label="<?php esc_attr_e('Analytics', 'ats-moknah-article-to-speech'); ?>">
            <?php foreach ($tabs as $key => [$label, $url, $icon]): ?>
                <a href="<?php echo esc_url($url); ?>" class="ats-an-tab<?php echo $key === $tab ? ' is-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
                    <span class="dashicons <?php echo esc_attr($icon); ?>" aria-hidden="true"></span><?php echo esc_html($label); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    public static function render_page(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $tab = sanitize_key($_GET['tab'] ?? 'overview');
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $range = sanitize_key($_GET['range'] ?? 'all');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $from = sanitize_text_field(wp_unslash($_GET['from'] ?? ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $to = sanitize_text_field(wp_unslash($_GET['to'] ?? ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $group_by = self::normalize_group_by($_GET['group_by'] ?? 'post');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $paged = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1;
        $per = AtsMoknahAnalyticsDb::REPORT_LIMIT;
        $offset = ($paged - 1) * $per;

        if ($tab === 'heatmap') {
            // Heatmap tab logic
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $post_id = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
            
            $selected_post_title = '';
            if ($post_id > 0) {
                $selected_post_title = get_the_title($post_id);
                if ($selected_post_title === '') {
                    $selected_post_title = sprintf(__('(no title) #%d', 'ats-moknah-article-to-speech'), $post_id);
                }
            }

            $heatmap_data = [];
            if ($post_id > 0) {
                $heatmap_data = self::fetch_heatmap_data($post_id, $range, $from, $to);
                $heatmap_data['post_title'] = $selected_post_title;
            }
            
            include dirname(__DIR__, 2) . '/views/views-ats-moknah-admin-heatmap.php';
        } else {
            // Overview tab (original logic)
            $report = self::fetch_report_data($search, $range, $from, $to, $group_by, $per, $offset, true);

            $rows = $report['rows'];
            $totals = $report['totals'];
            $total_rows = $report['total_rows'];
            $total_pages = max(1, (int) ceil($total_rows / $per));
            $total_unique_visits = $report['total_unique_visits'];

            $tot_play_rate = ($totals->impressions > 0) ? round($totals->plays * 100 / $totals->impressions, 2) : 0;
            $tot_completion_rate = ($totals->plays > 0) ? round($totals->completions * 100 / $totals->plays, 2) : 0;
            $carmode = AtsMoknahAnalyticsDb::carmode_totals($range, $from, $to, $search);
            $group_title = self::get_group_title($group_by);
            $unique_visitors_note = self::get_unique_visitors_note($group_by);
            $show_segment_unique_visitors = self::should_show_segment_unique_visitors($group_by);
            include dirname(__DIR__, 2) . '/views/views-ats-moknah-admin-analytics.php';
        }
    }

    public static function ajax_search_heatmap_posts(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You do not have permission.', 'ats-moknah-article-to-speech')], 403);
        }

        check_ajax_referer('ats_moknah_heatmap_search_posts', 'nonce');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $query = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = max(1, absint(wp_unslash($_GET['page'] ?? 1)));
        $per_page = 20;
        $offset = ($page - 1) * $per_page;

        $args = [
            'post_type' => \AtsMoknahPlugin\Admin::getEnabledPostTypes() ?: ['post'],
            'post_status' => 'publish',
            's' => $query,
            'posts_per_page' => $per_page + 1,
            'offset' => $offset,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
            'fields' => 'ids',
        ];

        if (mb_strlen($query) < 2) {
            $args['s'] = '';
        }

        $query_posts = new WP_Query($args);
        $ids = is_array($query_posts->posts) ? $query_posts->posts : [];
        $has_more = count($ids) > $per_page;
        if ($has_more) {
            $ids = array_slice($ids, 0, $per_page);
        }

        $results = [];
        foreach ($ids as $id) {
            $title = get_the_title((int) $id);
            if ($title === '') {
                $title = sprintf(__('(no title) #%d', 'ats-moknah-article-to-speech'), (int) $id);
            }
            $results[] = [
                'id' => (int) $id,
                'text' => $title,
            ];
        }

        wp_send_json_success([
            'results' => $results,
            'has_more' => $has_more,
            'page' => $page,
        ]);
    }

    public static function export_csv(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission.', 'ats-moknah-article-to-speech'), 403);
        }
        check_admin_referer('atsmoknah_export');

        $paged = isset($_POST['paged']) ? absint(wp_unslash($_POST['paged'])) : 1;
        $scope = sanitize_text_field(wp_unslash($_POST['export_scope'] ?? 'page'));
        $search = sanitize_text_field(wp_unslash($_POST['s'] ?? ''));
        $range = sanitize_key($_POST['range'] ?? 'all');
        $from = sanitize_text_field(wp_unslash($_POST['from'] ?? ''));
        $to = sanitize_text_field(wp_unslash($_POST['to'] ?? ''));
        $group_by = self::normalize_group_by($_POST['group_by'] ?? 'post');

        if (!in_array($scope, ['all', 'page'], true)) {
            $scope = 'page';
        }

        $per = ($scope === 'all') ? AtsMoknahAnalyticsDb::EXPORT_MAX : AtsMoknahAnalyticsDb::REPORT_LIMIT;
        $offset = ($scope === 'all') ? 0 : (($paged - 1) * AtsMoknahAnalyticsDb::REPORT_LIMIT);

        $report = self::fetch_report_data($search, $range, $from, $to, $group_by, $per, $offset, false);
        $rows = $report['rows'];
        $totals = $report['totals'];
        $total_unique_visits = $report['total_unique_visits'];
        $date_start = $report['date_start'];
        $date_end = $report['date_end'];

        $tot_play_rate = ($totals->impressions > 0) ? round($totals->plays * 100 / $totals->impressions, 2) : 0;
        $tot_completion_rate = ($totals->plays > 0) ? round($totals->completions * 100 / $totals->plays, 2) : 0;
        $tot_listen_min = round($totals->listen_seconds / 60, 1);
        $show_segment_unique_visitors = self::should_show_segment_unique_visitors($group_by);

        $date_label = ($range === 'all') ? 'All_Time' : (($date_start ?: 'Start') . '_to_' . ($date_end ?: 'End'));
        $filename = 'Audio_Analytics_' . $group_by . '_' . $date_label . '_' . wp_date('Ymd_His', null, wp_timezone()) . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['REPORT SUMMARY:', 'ATS Moknah Audio Analytics']);
        fputcsv($out, ['Generated On:', wp_date('Y-m-d H:i:s', null, wp_timezone()) . ' ' . wp_timezone_string()]);
        fputcsv($out, ['Grouped By:', $group_by]);

        $range_text = ($range === 'all') ? 'All Time' : sprintf('%s to %s', $date_start, $date_end);
        fputcsv($out, ['Date Range:', $range_text]);

        if (!empty($search)) {
            fputcsv($out, ['Search Query:', $search]);
        }
        fputcsv($out, ['Scope:', ($scope === 'all') ? 'All Records' : 'Current Page Only']);
        fputcsv($out, []);

        fputcsv($out, ['OVERALL KPIs']);
        fputcsv($out, ['Unique Visitors', 'Total Impressions', 'Total Plays', 'Overall Play Rate', 'Total Completions', 'Overall Completion Rate', 'Total Listen Time (min)']);
        fputcsv($out, [
            $total_unique_visits,
            (int) $totals->impressions,
            (int) $totals->plays,
            $tot_play_rate . '%',
            (int) $totals->completions,
            $tot_completion_rate . '%',
            $tot_listen_min,
        ]);
        fputcsv($out, []);

        $group_title = self::get_group_title($group_by);
        fputcsv($out, ['SEGMENT DATA']);
        $segment_headers = [$group_title, 'Impressions', 'Plays', 'Play Rate (%)', 'Completions', 'Completion Rate (%)', 'Listen Time (min)', 'Last Event (UTC)'];
        if ($show_segment_unique_visitors) {
            array_splice($segment_headers, 1, 0, ['Unique Visitors']);
        }
        fputcsv($out, $segment_headers);

        if (!empty($rows)) {
            foreach ($rows as $r) {
                $segment_row = [
                    (string) $r->group_label,
                    (int) $r->impressions,
                    (int) $r->plays,
                    number_format((float) $r->play_rate, 2),
                    (int) $r->completions,
                    number_format((float) $r->completion_rate, 2),
                    number_format(((float) $r->listen_seconds) / 60, 1),
                    (string) $r->updated_at,
                ];
                if ($show_segment_unique_visitors) {
                    array_splice($segment_row, 1, 0, [(int) $r->unique_visits]);
                }
                fputcsv($out, $segment_row);
            }
        } else {
            fputcsv($out, ['No data available for the selected criteria.']);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose($out);
        exit;
    }
}



