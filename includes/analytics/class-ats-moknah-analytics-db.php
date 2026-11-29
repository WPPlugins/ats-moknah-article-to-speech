<?php


if (!defined('ABSPATH')) exit;

class AtsMoknahAnalyticsDb
{
    const TABLE_TOTALS = 'ats_moknah_stats';
    const TABLE_DAILY  = 'ats_moknah_stats_daily';
    const TABLE_DAILY_DIMENSIONS = 'ats_moknah_stats_daily_dimensions';
    const TABLE_EVENTS = 'ats_moknah_stats_events';
    const TABLE_UNIQUE_VISITS = 'ats_moknah_stats_unique_visits';
    const TABLE_LISTEN_HEATMAP = 'ats_moknah_stats_listen_heatmap';
    const TABLE_RATE_LIMIT = 'ats_rate_limit';
    const TABLE_CARMODE = 'ats_moknah_stats_carmode';
    const CRON_CLEANUP_HOOK = 'ats_moknah_cleanup_rate_limit';
    const SCHEMA_OPTION = 'ats_moknah_analytics_schema_version';
    const SCHEMA_VERSION = '2.3.0';
    const REPORT_LIMIT = 100;
    const EXPORT_MAX   = 5000;
    const LISTEN_CAP   = 3600;
    const RATE_LIMIT_WINDOW   = 60;
    const RATE_LIMIT_MAX_HITS = 240; // per IP per minute; shared IPs (offices, mobile networks) need room
    const HEATMAP_BUCKET_SIZE = 5; // Track in 5-second buckets

    public static function activate_hook(): void
    {
        register_activation_hook(dirname(__DIR__, 2) . '/ats-moknah.php', [self::class, 'on_activate']);
        register_deactivation_hook(dirname(__DIR__, 2) . '/ats-moknah.php', [self::class, 'on_deactivate']);
    }

    public static function on_activate(): void
    {
        self::maybe_create_tables();
        self::maybe_schedule_events();
    }

    public static function on_deactivate(): void
    {
        wp_clear_scheduled_hook(self::CRON_CLEANUP_HOOK);
    }

    public static function register_cron_hooks(): void
    {
        add_action(self::CRON_CLEANUP_HOOK, [self::class, 'cleanup_rate_limit_table']);
    }

    public static function maybe_schedule_events(): void
    {
        if (!wp_next_scheduled(self::CRON_CLEANUP_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::CRON_CLEANUP_HOOK);
        }
    }

    public static function cleanup_rate_limit_table(): int
    {
        global $wpdb;
        $table = self::qt($wpdb, self::TABLE_RATE_LIMIT);
        $now = time();

        $deleted_rows = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE reset_at < %d",
            $now
        ));

        return max(0, (int) $deleted_rows);
    }

    public static function maybe_run_cleanup_fallback(int $sample_rate = 100): void
    {
        $sample_rate = max(1, $sample_rate);

        try {
            $roll = random_int(1, $sample_rate);
        } catch (\Exception $e) {
            $roll = mt_rand(1, $sample_rate);
        }

        if ($roll !== 1) {
            return;
        }

        self::cleanup_rate_limit_table();
    }

    public static function maybe_create_tables(): void
    {
        // Only run dbDelta when the schema changes (this is called on every request).
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) {
            return;
        }
        global $wpdb;
        $totals = self::qt($wpdb, self::TABLE_TOTALS);
        $daily  = self::qt($wpdb, self::TABLE_DAILY);
        $daily_dimensions = self::qt($wpdb, self::TABLE_DAILY_DIMENSIONS);
        $events = self::qt($wpdb, self::TABLE_EVENTS);
        $unique_visits = self::qt($wpdb, self::TABLE_UNIQUE_VISITS);
        $rate_limit = self::qt($wpdb, self::TABLE_RATE_LIMIT);
        $collate = $wpdb->get_charset_collate();

        $sql_totals = "CREATE TABLE IF NOT EXISTS {$totals} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            impressions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            plays BIGINT UNSIGNED NOT NULL DEFAULT 0,
            completions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            listen_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY post_id (post_id)
        ) {$collate};";

        $sql_daily = "CREATE TABLE IF NOT EXISTS {$daily} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            impressions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            plays BIGINT UNSIGNED NOT NULL DEFAULT 0,
            completions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            listen_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY post_day (post_id, day),
            KEY day_idx (day)
        ) {$collate};";

        $sql_daily_dimensions = "CREATE TABLE IF NOT EXISTS {$daily_dimensions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            voice_id VARCHAR(120) NOT NULL DEFAULT 'unknown',
            country_code CHAR(2) NOT NULL DEFAULT 'ZZ',
            device_type VARCHAR(20) NOT NULL DEFAULT 'unknown',
            impressions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            plays BIGINT UNSIGNED NOT NULL DEFAULT 0,
            completions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            listen_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_day_dimensions (post_id, day, voice_id, country_code, device_type),
            KEY day_idx (day),
            KEY post_idx (post_id),
            KEY voice_idx (voice_id),
            KEY country_idx (country_code),
            KEY device_idx (device_type)
        ) {$collate};";

        $sql_events = "CREATE TABLE IF NOT EXISTS {$events} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            event VARCHAR(20) NOT NULL,
            listen_seconds INT UNSIGNED NOT NULL DEFAULT 0,
            voice_id VARCHAR(120) NOT NULL DEFAULT 'unknown',
            country_code CHAR(2) NOT NULL DEFAULT 'ZZ',
            device_type VARCHAR(20) NOT NULL DEFAULT 'unknown',
            visitor_hash CHAR(64) NOT NULL,
            ip_hash CHAR(64) NOT NULL,
            ip_anonymized VARCHAR(64) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY day_idx (day),
            KEY post_idx (post_id),
            KEY event_idx (event),
            KEY voice_idx (voice_id),
            KEY country_idx (country_code),
            KEY device_idx (device_type),
            KEY visitor_idx (visitor_hash),
            KEY created_idx (created_at)
        ) {$collate};";

        $sql_unique_visits = "CREATE TABLE IF NOT EXISTS {$unique_visits} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            voice_id VARCHAR(120) NOT NULL DEFAULT 'unknown',
            country_code CHAR(2) NOT NULL DEFAULT 'ZZ',
            device_type VARCHAR(20) NOT NULL DEFAULT 'unknown',
            visitor_hash CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_daily_visit (post_id, day, voice_id, country_code, device_type, visitor_hash),
            KEY day_idx (day),
            KEY post_idx (post_id),
            KEY visitor_idx (visitor_hash)
        ) {$collate};";

        $sql_rate_limit = "CREATE TABLE IF NOT EXISTS {$rate_limit} (
            ip_hash CHAR(64) NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            reset_at INT UNSIGNED NOT NULL,
            updated_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (ip_hash),
            KEY reset_at_idx (reset_at)
        ) {$collate};";

        $listen_heatmap = self::qt($wpdb, self::TABLE_LISTEN_HEATMAP);
        $sql_listen_heatmap = "CREATE TABLE IF NOT EXISTS {$listen_heatmap} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            time_bucket INT UNSIGNED NOT NULL,
            visitor_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_post_day_bucket (post_id, day, time_bucket),
            KEY day_idx (day),
            KEY post_idx (post_id),
            KEY bucket_idx (time_bucket)
        ) {$collate};";

        // Car mode: how many times readers turned it on, per article per day.
        $carmode = self::qt($wpdb, self::TABLE_CARMODE);
        $sql_carmode = "CREATE TABLE IF NOT EXISTS {$carmode} (
            post_id BIGINT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            uses BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (post_id, day),
            KEY day_idx (day)
        ) {$collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_carmode);
        dbDelta($sql_totals);
        dbDelta($sql_daily);
        dbDelta($sql_daily_dimensions);
        dbDelta($sql_events);
        dbDelta($sql_unique_visits);
        dbDelta($sql_listen_heatmap);
        dbDelta($sql_rate_limit);

        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
    }

    /**
     * Car mode uses for the report's filters: the date range (stored per day) and the
     * article title search, like the other report figures.
     * 'since' is the first day with a use ever ('' if none yet), for the all-time note.
     */
    public static function carmode_totals(string $range = 'all', string $from = '', string $to = '', string $search = ''): array
    {
        global $wpdb;
        self::maybe_create_tables();
        $table = self::qt($wpdb, self::TABLE_CARMODE);

        $where = "WHERE p.post_type <> %s AND p.post_status <> %s";
        $params = ['revision', 'trash'];
        if ($search !== '') {
            $where .= ' AND p.post_title LIKE %s';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }
        [$start, $end] = self::date_range_bounds($range, $from, $to);
        if ($range !== 'all' && $start && $end) {
            $where .= ' AND c.day BETWEEN %s AND %s';
            $params[] = $start;
            $params[] = $end;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        $uses = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(c.uses),0) FROM {$table} c JOIN {$wpdb->posts} p ON p.ID = c.post_id {$where}",
            $params
        ));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
        $first_day = (string) $wpdb->get_var("SELECT MIN(day) FROM {$table}");

        return [
            'uses' => $uses,
            'since' => $first_day,
            'all_time' => !($range !== 'all' && $start && $end),
        ];
    }

    public static function qt($wpdb, string $suffix): string
    {
        $name = $wpdb->prefix . $suffix;
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            wp_die(esc_html__('Invalid table name.', 'ats-moknah-article-to-speech'), 500);
        }
        return '`' . esc_sql($name) . '`';
    }

    public static function date_range_bounds(string $range, string $from, string $to): array
    {
        $tz = wp_timezone();
        $now = new \DateTime('now', $tz);
        $start = $end = null;

        switch ($range) {
            case 'today':
                $start = (clone $now)->setTime(0,0,0);
                $end   = (clone $now)->setTime(23,59,59);
                break;
            case 'yesterday':
                $start = (clone $now)->modify('-1 day')->setTime(0,0,0);
                $end   = (clone $now)->modify('-1 day')->setTime(23,59,59);
                break;
            case 'this_week':
                $start = (clone $now)->modify('monday this week')->setTime(0,0,0);
                $end   = (clone $start)->modify('+6 days')->setTime(23,59,59);
                break;
            case 'last_week':
                $start = (clone $now)->modify('monday last week')->setTime(0,0,0);
                $end   = (clone $start)->modify('+6 days')->setTime(23,59,59);
                break;
            case 'this_month':
                $start = (clone $now)->modify('first day of this month')->setTime(0,0,0);
                $end   = (clone $now)->modify('last day of this month')->setTime(23,59,59);
                break;
            case 'last_month':
                $start = (clone $now)->modify('first day of last month')->setTime(0,0,0);
                $end   = (clone $now)->modify('last day of last month')->setTime(23,59,59);
                break;
            case 'this_year':
                $start = (clone $now)->modify('first day of january this year')->setTime(0,0,0);
                $end   = (clone $now)->modify('last day of december this year')->setTime(23,59,59);
                break;
            case 'last_year':
                $start = (clone $now)->modify('first day of january last year')->setTime(0,0,0);
                $end   = (clone $now)->modify('last day of december last year')->setTime(23,59,59);
                break;
            case 'last_3_months':
                // Backward-compatible key for older links/bookmarks.
                $start = (clone $now)->modify('first day of -2 month')->setTime(0,0,0);
                $end   = (clone $now)->modify('last day of this month')->setTime(23,59,59);
                break;
            case 'custom':
                if ($from && $to) {
                    $start = new \DateTime($from . ' 00:00:00', $tz);
                    $end   = new \DateTime($to . ' 23:59:59', $tz);
                }
                break;
            default:
                break; // all time
        }

        return [
            $start ? $start->format('Y-m-d') : null,
            $end   ? $end->format('Y-m-d')   : null,
        ];
    }
}