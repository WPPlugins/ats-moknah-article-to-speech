<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * Listener feedback on the frontend player ("How was this audio?" good / not good + reasons),
 * stored in the site's database and shown under ATS Moknah → Listener Feedback.
 *
 * Built to scale to very large sites:
 *  - Every vote also updates small running-total tables (per site per day, per article per day,
 *    per article lifetime). The dashboard reads totals from these, never by scanning raw votes.
 *  - Raw rows are kept for comments / "not good" details. Plain votes without details are pruned
 *    after a retention period (counts stay in the totals).
 *
 * Privacy: no IP address or account data is stored — only a salted visitor hash (one answer
 * per visitor per post), the vote, reasons, an optional comment, voice id and device type.
 */
class Feedback
{
    public const TABLE = 'ats_moknah_feedback';
    public const TABLE_DAILY = 'ats_moknah_feedback_daily';
    public const TABLE_SITE = 'ats_moknah_feedback_site';
    public const TABLE_POSTS = 'ats_moknah_feedback_posts';
    private const SCHEMA_OPTION = 'ats_moknah_feedback_schema';
    private const SCHEMA_VERSION = '1.1.0';
    public const OPTION_ENABLED = 'ats_moknah_listener_feedback';
    public const OPTION_RETENTION = 'ats_moknah_feedback_retention';
    private const CRON_PRUNE = 'ats_moknah_feedback_prune';
    private const RATE_MAX = 10;      // submissions per IP per minute
    private const COMMENT_MAX = 500;
    private const PER_PAGE = 25;
    public const PAGE_SLUG = 'ats-moknah-feedback';

    /** Reason key => bit. Keys are stored; never reorder bits. */
    private const REASON_BITS = ['pronunciation' => 1, 'voice' => 2, 'speed' => 4, 'text' => 8, 'player' => 16, 'other' => 32];

    public static function reasons(): array
    {
        return [
            'pronunciation' => __('Pronunciation', 'ats-moknah-article-to-speech'),
            'voice' => __('Voice quality', 'ats-moknah-article-to-speech'),
            'speed' => __('Too fast or too slow', 'ats-moknah-article-to-speech'),
            'text' => __('Wrong or missing text', 'ats-moknah-article-to-speech'),
            'player' => __('Player problem', 'ats-moknah-article-to-speech'),
            'other' => __('Other', 'ats-moknah-article-to-speech'),
        ];
    }

    public static function retentionChoices(): array
    {
        return [
            '30' => __('30 days', 'ats-moknah-article-to-speech'),
            '90' => __('90 days', 'ats-moknah-article-to-speech'),
            '180' => __('180 days', 'ats-moknah-article-to-speech'),
            '365' => __('1 year', 'ats-moknah-article-to-speech'),
            '0' => __('Forever', 'ats-moknah-article-to-speech'),
        ];
    }

    public static function register(): void
    {
        add_action('plugins_loaded', [self::class, 'maybeUpgrade']);
        add_action('rest_api_init', [self::class, 'registerRoutes']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueueFrontend'], 20);
        add_action('admin_menu', [self::class, 'registerMenu'], 20);
        // Shared Moknah header and colours (same as Settings, Analytics and Player Design).
        add_action('admin_enqueue_scripts', static function ($hook) {
            if (substr((string)$hook, -strlen(self::PAGE_SLUG)) !== self::PAGE_SLUG) return;
            wp_enqueue_style('ats-moknah-admin', ATS_MOKNAH_URL . 'assets/css/admin.css', [], (string)filemtime(ATS_MOKNAH_PATH . 'assets/css/admin.css'));
        });
        add_action('admin_post_atsmoknah_feedback_delete', [self::class, 'handleDelete']);
        add_action('admin_post_atsmoknah_feedback_export', [self::class, 'handleExport']);
        add_action(self::CRON_PRUNE, [self::class, 'prune']);
        add_action('admin_init', static function () {
            register_setting('ats_moknah_settings', self::OPTION_ENABLED, [
                'type' => 'string',
                'default' => '1',
                'sanitize_callback' => static function ($v) {
                    return $v === '1' ? '1' : '0';
                },
            ]);
            register_setting('ats_moknah_settings', self::OPTION_RETENTION, [
                'type' => 'string',
                'default' => '90',
                'sanitize_callback' => static function ($v) {
                    return array_key_exists((string)$v, self::retentionChoices()) ? (string)$v : '90';
                },
            ]);
        });
    }

    /** Plugin deactivation: stop the daily clean-up (it is scheduled again on the next load). */
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook(self::CRON_PRUNE);
    }

    public static function isEnabled(): bool
    {
        return get_option(self::OPTION_ENABLED, '1') === '1';
    }

    private static function t(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    private static function reasonCols(string $prefix = ''): array
    {
        return array_map(static function ($k) use ($prefix) {
            return $prefix . 'r_' . $k;
        }, array_keys(self::REASON_BITS));
    }

    // ------------------------------------------------------------- Schema

    public static function maybeUpgrade(): void
    {
        if (!wp_next_scheduled(self::CRON_PRUNE)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_PRUNE);
        }
        $current = (string)get_option(self::SCHEMA_OPTION, '');
        if ($current === self::SCHEMA_VERSION) return;

        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        $raw = self::t(self::TABLE);
        $daily = self::t(self::TABLE_DAILY);
        $site = self::t(self::TABLE_SITE);
        $posts = self::t(self::TABLE_POSTS);
        $rcols = '';
        foreach (array_keys(self::REASON_BITS) as $k) {
            $rcols .= "            r_{$k} int(11) NOT NULL DEFAULT 0,\n";
        }

        dbDelta("CREATE TABLE {$raw} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            vote tinyint(4) NOT NULL,
            reasons varchar(191) NOT NULL DEFAULT '',
            reason_mask smallint(5) unsigned NOT NULL DEFAULT 0,
            comment text NULL,
            has_comment tinyint(1) NOT NULL DEFAULT 0,
            has_detail tinyint(1) NOT NULL DEFAULT 0,
            voice_id varchar(64) NOT NULL DEFAULT '',
            device_type varchar(16) NOT NULL DEFAULT '',
            visitor_hash char(64) NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY post_visitor (post_id,visitor_hash),
            KEY updated_at (updated_at),
            KEY post_updated (post_id,updated_at),
            KEY detail_updated (has_detail,updated_at),
            KEY comment_updated (has_comment,updated_at)
        ) {$c};");

        dbDelta("CREATE TABLE {$daily} (
            day date NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            up int(11) NOT NULL DEFAULT 0,
            down int(11) NOT NULL DEFAULT 0,
            comments int(11) NOT NULL DEFAULT 0,
{$rcols}            PRIMARY KEY  (day,post_id),
            KEY post_day (post_id,day)
        ) {$c};");

        dbDelta("CREATE TABLE {$site} (
            day date NOT NULL,
            up int(11) NOT NULL DEFAULT 0,
            down int(11) NOT NULL DEFAULT 0,
            comments int(11) NOT NULL DEFAULT 0,
{$rcols}            PRIMARY KEY  (day)
        ) {$c};");

        dbDelta("CREATE TABLE {$posts} (
            post_id bigint(20) unsigned NOT NULL,
            up int(11) NOT NULL DEFAULT 0,
            down int(11) NOT NULL DEFAULT 0,
            total int(11) NOT NULL DEFAULT 0,
            comments int(11) NOT NULL DEFAULT 0,
            last_at datetime NULL,
            PRIMARY KEY  (post_id),
            KEY down (down,total),
            KEY total (total),
            KEY last_at (last_at)
        ) {$c};");

        // Data from the first (unreleased) schema: fill the new columns and build totals once.
        if ($current !== '') {
            self::backfill();
        }
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
    }

    /** Rebuild all running totals from raw rows (used once when upgrading the schema). */
    private static function backfill(): void
    {
        global $wpdb;
        $raw = self::t(self::TABLE);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $mask = 'CASE';
        foreach (self::REASON_BITS as $k => $bit) {
            $mask = $mask === 'CASE' ? "(FIND_IN_SET('{$k}', reasons) > 0) * {$bit}" : $mask . " + (FIND_IN_SET('{$k}', reasons) > 0) * {$bit}";
        }
        $wpdb->query("UPDATE {$raw} SET reason_mask = {$mask}, has_comment = (comment IS NOT NULL AND comment <> ''), has_detail = (vote = -1 OR reasons <> '' OR (comment IS NOT NULL AND comment <> ''))");
        $wpdb->query('TRUNCATE TABLE ' . self::t(self::TABLE_DAILY));
        $wpdb->query('TRUNCATE TABLE ' . self::t(self::TABLE_SITE));
        $wpdb->query('TRUNCATE TABLE ' . self::t(self::TABLE_POSTS));
        $rsel = '';
        foreach (self::REASON_BITS as $k => $bit) {
            $rsel .= ", SUM(vote = -1 AND (reason_mask & {$bit}) > 0)";
        }
        $cols = implode(', ', self::reasonCols());
        $wpdb->query('INSERT INTO ' . self::t(self::TABLE_DAILY) . " (day, post_id, up, down, comments, {$cols})
            SELECT DATE(created_at), post_id, SUM(vote = 1), SUM(vote = -1), SUM(has_comment){$rsel} FROM {$raw} GROUP BY DATE(created_at), post_id");
        $wpdb->query('INSERT INTO ' . self::t(self::TABLE_SITE) . " (day, up, down, comments, {$cols})
            SELECT DATE(created_at), SUM(vote = 1), SUM(vote = -1), SUM(has_comment){$rsel} FROM {$raw} GROUP BY DATE(created_at)");
        $wpdb->query('INSERT INTO ' . self::t(self::TABLE_POSTS) . " (post_id, up, down, total, comments, last_at)
            SELECT post_id, SUM(vote = 1), SUM(vote = -1), COUNT(*), SUM(has_comment), MAX(updated_at) FROM {$raw} GROUP BY post_id");
        // phpcs:enable
    }

    /**
     * Add (sign = 1) or remove (sign = -1) one vote's contribution to the running totals.
     */
    private static function applyTotals(string $day, int $post_id, int $vote, int $mask, int $has_comment, int $sign, string $now): void
    {
        global $wpdb;
        $up = $vote === 1 ? $sign : 0;
        $down = $vote === -1 ? $sign : 0;
        $com = $has_comment ? $sign : 0;
        $rvals = [];
        foreach (self::REASON_BITS as $bit) {
            $rvals[] = ($vote === -1 && ($mask & $bit)) ? $sign : 0;
        }
        $cols = self::reasonCols();
        $colList = implode(', ', $cols);
        $place = implode(', ', array_fill(0, count($cols), '%d'));
        $upd = implode(', ', array_map(static function ($col) {
            return "{$col} = {$col} + VALUES({$col})";
        }, $cols));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
        $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . self::t(self::TABLE_DAILY) . " (day, post_id, up, down, comments, {$colList}) VALUES (%s, %d, %d, %d, %d, {$place})
             ON DUPLICATE KEY UPDATE up = up + VALUES(up), down = down + VALUES(down), comments = comments + VALUES(comments), {$upd}",
            array_merge([$day, $post_id, $up, $down, $com], $rvals)
        ));
        $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . self::t(self::TABLE_SITE) . " (day, up, down, comments, {$colList}) VALUES (%s, %d, %d, %d, {$place})
             ON DUPLICATE KEY UPDATE up = up + VALUES(up), down = down + VALUES(down), comments = comments + VALUES(comments), {$upd}",
            array_merge([$day, $up, $down, $com], $rvals)
        ));
        $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . self::t(self::TABLE_POSTS) . ' (post_id, up, down, total, comments, last_at) VALUES (%d, %d, %d, %d, %d, %s)
             ON DUPLICATE KEY UPDATE up = up + VALUES(up), down = down + VALUES(down), total = total + VALUES(total), comments = comments + VALUES(comments), last_at = GREATEST(COALESCE(last_at, VALUES(last_at)), VALUES(last_at))',
            $post_id, $up, $down, $up + $down, $com, $now
        ));
        // phpcs:enable
    }

    /** Daily cron: remove plain "good" votes older than the retention period (totals are kept). */
    public static function prune(): void
    {
        $days = (int)get_option(self::OPTION_RETENTION, '90');
        if ($days <= 0) return;
        global $wpdb;
        $raw = self::t(self::TABLE);
        $cutoff = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        for ($i = 0; $i < 50; $i++) { // up to 250k rows per run, in small batches
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $n = (int)$wpdb->query($wpdb->prepare("DELETE FROM {$raw} WHERE has_detail = 0 AND updated_at < %s LIMIT 5000", $cutoff));
            if ($n < 5000) break;
        }
    }

    // ----------------------------------------------------------------- REST

    public static function registerRoutes(): void
    {
        register_rest_route('ats-moknah/v1', '/feedback', [
            'methods' => 'POST',
            'callback' => [self::class, 'handleSubmit'],
            'permission_callback' => [self::class, 'canSubmit'],
            'args' => [
                'post_id' => ['required' => true, 'sanitize_callback' => 'absint'],
                'track_token' => ['required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                // Not 'intval': the REST API passes 3 args and PHP 8 rejects them for internal functions.
                'vote' => ['required' => true, 'sanitize_callback' => static function ($value) {
                    return (int)$value;
                }],
            ],
        ]);
    }

    private static function makeToken(int $post_id, int $offset = 0): string
    {
        $day = wp_date('Y-m-d', time() - $offset, wp_timezone());
        return hash_hmac('sha256', $post_id . '|' . $day, wp_salt('nonce'));
    }

    /** Same signed daily token as the analytics tracker (valid today or yesterday). */
    public static function canSubmit(\WP_REST_Request $request): bool
    {
        if (!self::isEnabled()) return false;
        $post_id = (int)$request->get_param('post_id');
        $token = (string)$request->get_param('track_token');
        if (!$post_id || $token === '') return false;
        foreach ([0, DAY_IN_SECONDS] as $offset) {
            if (hash_equals(self::makeToken($post_id, $offset), $token)) return true;
        }
        return false;
    }

    private static function clientIp(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    private static function rateLimited(): bool
    {
        $key = 'ats_fb_rl_' . substr(hash_hmac('sha256', self::clientIp(), wp_salt('auth')), 0, 32);
        $hits = (int)get_transient($key);
        if ($hits >= self::RATE_MAX) return true;
        set_transient($key, $hits + 1, MINUTE_IN_SECONDS);
        return false;
    }

    private static function visitorHash(\WP_REST_Request $request): string
    {
        $vid = '';
        if (isset($_COOKIE['ats_vid']) && is_string($_COOKIE['ats_vid'])) {
            $vid = sanitize_text_field(wp_unslash($_COOKIE['ats_vid']));
        }
        if (!preg_match('/^[0-9a-f-]{36}$/i', $vid)) {
            $client = (string)$request->get_param('client_id');
            $vid = preg_match('/^[0-9a-f-]{36}$/i', $client) ? $client : wp_generate_uuid4();
        }
        return hash_hmac('sha256', strtolower($vid), wp_salt('auth'));
    }

    private static function deviceType(): string
    {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))) : '';
        if ($ua === '') return '';
        if (preg_match('/ipad|tablet/', $ua)) return 'tablet';
        if (preg_match('/mobi|android|iphone/', $ua)) return 'mobile';
        return 'desktop';
    }

    public static function handleSubmit(\WP_REST_Request $request): \WP_REST_Response
    {
        if (self::rateLimited()) {
            return new \WP_REST_Response(['error' => 'rate_limited'], 429);
        }
        $post_id = (int)$request->get_param('post_id');
        $post = get_post($post_id);
        if (!$post || get_post_status($post) !== 'publish') {
            return new \WP_REST_Response(['error' => 'invalid_post'], 400);
        }
        $vote = (int)$request->get_param('vote') >= 1 ? 1 : -1;

        $reasons = (array)$request->get_param('reasons');
        $reasons = array_values(array_intersect(array_keys(self::REASON_BITS), array_map('sanitize_key', array_map('strval', $reasons))));
        if ($vote === 1) $reasons = [];
        $mask = 0;
        foreach ($reasons as $r) {
            $mask |= self::REASON_BITS[$r];
        }
        $comment = mb_substr(trim(sanitize_textarea_field((string)$request->get_param('comment'))), 0, self::COMMENT_MAX);

        global $wpdb;
        $raw = self::t(self::TABLE);
        $hash = self::visitorHash($request);
        $now = current_time('mysql', true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $old = $wpdb->get_row($wpdb->prepare("SELECT id, vote, reason_mask, comment, has_comment, created_at FROM {$raw} WHERE post_id = %d AND visitor_hash = %s", $post_id, $hash));

        // Keep an earlier comment when only the details change; drop it when switching to "good".
        if ($comment === '' && $old && $vote === -1) {
            $comment = (string)$old->comment;
        }
        $has_comment = $comment !== '' ? 1 : 0;
        // Every "not good" vote is kept as an issue row; plain "good" votes can be pruned later.
        $has_detail = ($vote === -1 || $mask || $has_comment) ? 1 : 0;
        $voice = substr((string)preg_replace('/[^A-Za-z0-9_\-.]/', '', (string)get_post_meta($post_id, '_ats_moknah_voice_id', true)), 0, 64);

        if ($old) {
            $day = substr((string)$old->created_at, 0, 10);
            $wpdb->update($raw, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                'vote' => $vote, 'reasons' => implode(',', $reasons), 'reason_mask' => $mask, 'comment' => $comment,
                'has_comment' => $has_comment, 'has_detail' => $has_detail, 'updated_at' => $now,
            ], ['id' => (int)$old->id], ['%d', '%s', '%d', '%s', '%d', '%d', '%s'], ['%d']);
            self::applyTotals($day, $post_id, (int)$old->vote, (int)$old->reason_mask, (int)$old->has_comment, -1, $now);
            self::applyTotals($day, $post_id, $vote, $mask, $has_comment, 1, $now);
        } else {
            $inserted = $wpdb->insert($raw, [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                'post_id' => $post_id, 'vote' => $vote, 'reasons' => implode(',', $reasons), 'reason_mask' => $mask,
                'comment' => $comment, 'has_comment' => $has_comment, 'has_detail' => $has_detail, 'voice_id' => $voice,
                'device_type' => self::deviceType(), 'visitor_hash' => $hash, 'created_at' => $now, 'updated_at' => $now,
            ], ['%d', '%d', '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s']);
            if ($inserted) {
                self::applyTotals(substr($now, 0, 10), $post_id, $vote, $mask, $has_comment, 1, $now);
            }
        }
        return new \WP_REST_Response(['ok' => true], 200);
    }

    // ------------------------------------------------------------- Frontend

    public static function enqueueFrontend(): void
    {
        if (!self::isEnabled() || !wp_script_is('mk-mp-d1', 'enqueued')) return;
        $post = get_queried_object();
        if (!$post instanceof \WP_Post) return;

        $css = ATS_MOKNAH_PATH . 'assets/css/listener-feedback.css';
        $js = ATS_MOKNAH_PATH . 'assets/js/listener-feedback.js';
        wp_enqueue_style('ats-moknah-listener-feedback', ATS_MOKNAH_URL . 'assets/css/listener-feedback.css', [], file_exists($css) ? (string)filemtime($css) : ATS_MOKNAH_VERSION);
        wp_enqueue_script('ats-moknah-listener-feedback', ATS_MOKNAH_URL . 'assets/js/listener-feedback.js', ['mk-mp-d1'], file_exists($js) ? (string)filemtime($js) : ATS_MOKNAH_VERSION, true);
        wp_localize_script('ats-moknah-listener-feedback', 'atsMoknahFeedback', [
            'restUrl' => esc_url_raw(rest_url('ats-moknah/v1/feedback')),
            'postId' => (int)$post->ID,
            'trackToken' => self::makeToken((int)$post->ID),
            'reasons' => self::reasons(),
            'i18n' => [
                'question' => __('How was this audio?', 'ats-moknah-article-to-speech'),
                'good' => __('Good', 'ats-moknah-article-to-speech'),
                'bad' => __('Not good', 'ats-moknah-article-to-speech'),
                'close' => __('Close', 'ats-moknah-article-to-speech'),
                'whatWrong' => __('What could be better?', 'ats-moknah-article-to-speech'),
                'placeholder' => __('Optional: tell us more…', 'ats-moknah-article-to-speech'),
                'send' => __('Send', 'ats-moknah-article-to-speech'),
                'thanks' => __('Thanks for your feedback!', 'ats-moknah-article-to-speech'),
            ],
        ]);
    }

    // ---------------------------------------------------------------- Admin

    public static function registerMenu(): void
    {
        add_submenu_page(
            'ats-moknah-article-to-speech',
            __('Listener Feedback', 'ats-moknah-article-to-speech'),
            __('Listener Feedback', 'ats-moknah-article-to-speech'),
            'manage_options',
            self::PAGE_SLUG,
            [self::class, 'renderPage']
        );
    }

    /** ['up' => int, 'down' => int] lifetime totals for one post (single-row lookup). */
    public static function postSummary(int $post_id): array
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare('SELECT up, down FROM ' . self::t(self::TABLE_POSTS) . ' WHERE post_id = %d', $post_id));
        return ['up' => (int)($row->up ?? 0), 'down' => (int)($row->down ?? 0)];
    }

    /** Read and validate all filters from the query string. */
    private static function filters(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $g = static function ($k, $d = '') {
            return isset($_GET[$k]) ? sanitize_text_field(wp_unslash((string)$_GET[$k])) : $d;
        };
        $range = $g('range', '30');
        if (!in_array($range, ['7', '30', '90', 'all', 'custom'], true)) $range = '30';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $g('from')) ? $g('from') : '';
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $g('to')) ? $g('to') : '';
        if ($range === 'custom' && ($from === '' || $to === '')) $range = '30';
        if ($range === 'custom' && $from > $to) [$from, $to] = [$to, $from];
        if ($range !== 'custom' && $range !== 'all') {
            $from = gmdate('Y-m-d', time() - ((int)$range - 1) * DAY_IN_SECONDS);
            $to = gmdate('Y-m-d');
        }
        $tab = $g('tab') === 'comments' ? 'comments' : 'articles';
        $sort = $g('sort', 'down');
        if (!in_array($sort, ['down', 'total', 'sat_low', 'sat_high', 'recent'], true)) $sort = 'down';
        $reason = array_key_exists($g('reason'), self::REASON_BITS) ? $g('reason') : '';
        $device = in_array($g('device'), ['desktop', 'mobile', 'tablet'], true) ? $g('device') : '';
        $out = [
            'range' => $range,
            'from' => $range === 'all' ? '' : $from,
            'to' => $range === 'all' ? '' : $to,
            'tab' => $tab,
            'q' => mb_substr($g('q'), 0, 100),
            'post' => absint($g('post')),
            'sort' => $sort,
            'min' => min(100000, absint($g('min'))),
            'reason' => $reason,
            'device' => $device,
            'has_comment' => $g('has_comment') === '1',
            'search' => mb_substr($g('search'), 0, 100),
            'paged' => max(1, absint($g('paged', '1'))),
        ];
        // phpcs:enable
        return $out;
    }

    private static function url(array $f, array $changes = []): string
    {
        $q = array_merge($f, $changes);
        $args = ['page' => self::PAGE_SLUG];
        foreach ($q as $k => $v) {
            if ($v === '' || $v === 0 || $v === false || $v === null) continue;
            if ($k === 'paged' && (int)$v === 1) continue;
            if (in_array($k, ['from', 'to'], true) && $q['range'] !== 'custom') continue;
            $args[$k] = $v === true ? '1' : $v;
        }
        return add_query_arg($args, admin_url('admin.php'));
    }

    /** Post IDs whose title matches a search (or the ID itself). Capped for performance. */
    private static function matchPosts(string $q): array
    {
        if ($q === '') return [];
        if (ctype_digit($q)) return [(int)$q];
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE %s AND post_status = 'publish' ORDER BY ID DESC LIMIT 1000",
            '%' . $wpdb->esc_like($q) . '%'
        ));
        return array_map('intval', $ids ?: [0]);
    }

    private static function siteTotals(array $f): array
    {
        global $wpdb;
        $cols = self::reasonCols();
        $sum = implode(', ', array_map(static function ($c) {
            return "COALESCE(SUM({$c}),0) AS {$c}";
        }, $cols));
        // One article selected: read its own daily totals; otherwise the site totals.
        $table = $f['post'] ? self::t(self::TABLE_DAILY) : self::t(self::TABLE_SITE);
        $where = $f['range'] === 'all' ? '1=1' : $wpdb->prepare('day BETWEEN %s AND %s', $f['from'], $f['to']);
        if ($f['post']) $where .= $wpdb->prepare(' AND post_id = %d', $f['post']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = (array)$wpdb->get_row('SELECT COALESCE(SUM(up),0) AS up, COALESCE(SUM(down),0) AS down, COALESCE(SUM(comments),0) AS comments, ' . $sum . " FROM {$table} WHERE {$where}", ARRAY_A);
        // Trend: by day for ranges up to ~120 days, by month for longer / all time.
        if ($f['range'] === 'all') {
            // Use the real span of the data: a young site gets a daily chart, an old one a monthly chart.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $first = (string)$wpdb->get_var("SELECT MIN(day) FROM {$table} WHERE {$where}");
            $first = $first !== '' ? $first : gmdate('Y-m-d');
            $days = (int)((time() - strtotime($first . ' 00:00:00 UTC')) / DAY_IN_SECONDS) + 1;
            $row['span_from'] = $days < 14 ? gmdate('Y-m-d', time() - 13 * DAY_IN_SECONDS) : $first;
        } else {
            $days = (int)((strtotime($f['to']) - strtotime($f['from'])) / DAY_IN_SECONDS) + 1;
        }
        $bucket = $days > 120 ? "DATE_FORMAT(day, '%Y-%m')" : 'day';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $trend = $wpdb->get_results("SELECT {$bucket} AS b, SUM(up) AS up, SUM(down) AS down FROM {$table} WHERE {$where} GROUP BY b ORDER BY b ASC LIMIT 400");
        $row['trend'] = $trend ?: [];
        $row['monthly'] = $days > 120;
        return $row;
    }

    /** Paginated per-article totals with filters + sorting. */
    private static function articleRows(array $f): array
    {
        global $wpdb;
        $ids = $f['q'] !== '' ? self::matchPosts($f['q']) : [];
        $in = $ids ? ' AND post_id IN (' . implode(',', array_map('intval', $ids)) . ')' : '';
        $order = [
            'down' => 'down DESC, total DESC',
            'total' => 'total DESC',
            'sat_low' => 'up / GREATEST(total,1) ASC, total DESC',
            'sat_high' => 'up / GREATEST(total,1) DESC, total DESC',
            'recent' => 'last_at DESC',
        ][$f['sort']];
        $limit = self::PER_PAGE + 1;
        $offset = ($f['paged'] - 1) * self::PER_PAGE;
        if ($f['range'] === 'all') {
            $sql = 'SELECT post_id, up, down, total, comments, last_at FROM ' . self::t(self::TABLE_POSTS) . ' WHERE total >= %d' . $in . " ORDER BY {$order} LIMIT %d OFFSET %d";
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
            $rows = $wpdb->get_results($wpdb->prepare($sql, max(1, $f['min']), $limit, $offset));
        } else {
            $sql = 'SELECT post_id, SUM(up) AS up, SUM(down) AS down, SUM(up + down) AS total, SUM(comments) AS comments, MAX(day) AS last_at FROM ' . self::t(self::TABLE_DAILY)
                . ' WHERE day BETWEEN %s AND %s' . $in . " GROUP BY post_id HAVING total >= %d ORDER BY {$order} LIMIT %d OFFSET %d";
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
            $rows = $wpdb->get_results($wpdb->prepare($sql, $f['from'], $f['to'], max(1, $f['min']), $limit, $offset));
        }
        $rows = $rows ?: [];
        $more = count($rows) > self::PER_PAGE;
        return [array_slice($rows, 0, self::PER_PAGE), $more];
    }

    /** WHERE clause for the comments tab and the CSV export. */
    private static function commentsWhere(array $f, bool $detailsOnly = true): string
    {
        global $wpdb;
        $w = [];
        // The issues list only holds "not good" votes (with or without reasons / comment).
        if ($detailsOnly) $w[] = 'has_detail = 1 AND vote = -1';
        if ($f['range'] !== 'all') $w[] = $wpdb->prepare('updated_at BETWEEN %s AND %s', $f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59');
        if ($f['reason'] !== '') $w[] = '(reason_mask & ' . (int)self::REASON_BITS[$f['reason']] . ') > 0';
        if ($f['device'] !== '') $w[] = $wpdb->prepare('device_type = %s', $f['device']);
        if ($f['has_comment']) $w[] = 'has_comment = 1';
        if ($f['post']) {
            $w[] = $wpdb->prepare('post_id = %d', $f['post']);
        } elseif ($f['q'] !== '') {
            $w[] = 'post_id IN (' . implode(',', array_map('intval', self::matchPosts($f['q']))) . ')';
        }
        if ($f['search'] !== '') $w[] = $wpdb->prepare('comment LIKE %s', '%' . $wpdb->esc_like($f['search']) . '%');
        return $w ? implode(' AND ', $w) : '1=1';
    }

    private static function commentRows(array $f): array
    {
        global $wpdb;
        $where = self::commentsWhere($f);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::t(self::TABLE) . " WHERE {$where} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", self::PER_PAGE + 1, ($f['paged'] - 1) * self::PER_PAGE));
        $rows = $rows ?: [];
        return [array_slice($rows, 0, self::PER_PAGE), count($rows) > self::PER_PAGE];
    }

    private static function titles(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        _prime_post_caches($ids, false, false);
        $out = [];
        foreach ($ids as $id) {
            $t = get_the_title($id);
            $out[$id] = $t !== '' ? $t : '#' . $id;
        }
        return $out;
    }

    private static function pager(array $f, bool $more): void
    {
        if ($f['paged'] === 1 && !$more) return;
        echo '<div class="ats-fb__pager">';
        if ($f['paged'] > 1) {
            echo '<a class="button" href="' . esc_url(self::url($f, ['paged' => $f['paged'] - 1])) . '">' . (is_rtl() ? '&rarr;' : '&larr;') . ' ' . esc_html__('Previous', 'ats-moknah-article-to-speech') . '</a>';
        }
        /* translators: %d: page number */
        echo '<span>' . esc_html(sprintf(__('Page %d', 'ats-moknah-article-to-speech'), $f['paged'])) . '</span>';
        if ($more) {
            echo '<a class="button" href="' . esc_url(self::url($f, ['paged' => $f['paged'] + 1])) . '">' . esc_html__('Next', 'ats-moknah-article-to-speech') . ' ' . (is_rtl() ? '&larr;' : '&rarr;') . '</a>';
        }
        echo '</div>';
    }

    /** Small inline SVG icons (not affected by other plugins' dashicon CSS). */
    private static function icon(string $name, int $size = 16): string
    {
        $paths = [
            'download' => '<path d="M12 3v12m0 0-4.5-4.5M12 15l4.5-4.5"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
            'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>',
            'up' => '<path d="M7 11v9H4v-9h3Zm0 0 4-8a2 2 0 0 1 2 2v4h5.5a2 2 0 0 1 2 2.3l-1.2 6.5a2 2 0 0 1-2 1.7H7"/>',
            'down' => '<path d="M17 13V4h3v9h-3Zm0 0-4 8a2 2 0 0 1-2-2v-4H5.5a2 2 0 0 1-2-2.3l1.2-6.5a2 2 0 0 1 2-1.7H17"/>',
            'edit' => '<path d="M4 20h4L19 9l-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/>',
            'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/>',
            'people' => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3 19.5c.6-3 3-5 6-5s5.4 2 6 5"/><path d="M15.5 5.6a3 3 0 0 1 0 5.8M17.5 14.8c1.8.6 3.1 2.3 3.5 4.7"/>',
        ];
        return '<svg class="ats-fb__ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
    }

    /** Trend points with empty days / months filled in, so the chart keeps a real time axis. */
    private static function trendSeries(array $f, array $tot): array
    {
        $map = [];
        foreach ($tot['trend'] as $p) {
            $map[(string)$p->b] = [(int)$p->up, (int)$p->down];
        }
        if (!$map) return [];
        $keys = array_keys($map);
        $from = $f['range'] === 'all' ? (string)($tot['span_from'] ?? $keys[0]) : $f['from'];
        $to = $f['range'] === 'all' ? gmdate('Y-m-d') : $f['to'];
        if ($tot['monthly']) {
            $start = strtotime(substr($from, 0, 7) . '-01 00:00:00 UTC');
            $end = strtotime(substr($to, 0, 7) . '-01 00:00:00 UTC');
            $fmt = 'Y-m';
            $step = '+1 month';
        } else {
            $start = strtotime($from . ' 00:00:00 UTC');
            $end = strtotime($to . ' 00:00:00 UTC');
            $fmt = 'Y-m-d';
            $step = '+1 day';
        }
        $out = [];
        for ($t = $start, $i = 0; $t <= $end && $i < 400; $t = strtotime($step, $t), $i++) {
            $k = gmdate($fmt, $t);
            $out[$k] = $map[$k] ?? [0, 0];
        }
        return $out;
    }

    private static function deviceLabel(string $d): string
    {
        $l = ['desktop' => __('Desktop', 'ats-moknah-article-to-speech'), 'mobile' => __('Mobile', 'ats-moknah-article-to-speech'), 'tablet' => __('Tablet', 'ats-moknah-article-to-speech')];
        return $l[$d] ?? $d;
    }

    public static function renderPage(): void
    {
        if (!current_user_can('manage_options')) return;
        $f = self::filters();
        $reasons = self::reasons();
        $tot = self::siteTotals($f);
        $up = (int)$tot['up'];
        $down = (int)$tot['down'];
        $n = $up + $down;
        $pct = $n ? (int)round($up * 100 / $n) : 0;
        $rc = [];
        foreach (array_keys($reasons) as $k) {
            $rc[$k] = (int)($tot['r_' . $k] ?? 0);
        }
        arsort($rc);
        $sat_cls = $pct >= 80 ? 'is-good' : ($pct >= 50 ? 'is-mid' : 'is-bad');
        $ranges = ['7' => __('7 days', 'ats-moknah-article-to-speech'), '30' => __('30 days', 'ats-moknah-article-to-speech'), '90' => __('90 days', 'ats-moknah-article-to-speech'), 'all' => __('All time', 'ats-moknah-article-to-speech')];
        $base_keep = ['range' => $f['range'], 'from' => $f['from'], 'to' => $f['to']];
        ?>
        <div class="wrap ats-s ats-fb">
            <header class="ats-s-hero">
                <div class="ats-s-hero__brand">
                    <img src="<?php echo esc_url(ATS_MOKNAH_URL . 'assets/images/logo-mark.svg'); ?>" alt="<?php esc_attr_e('Moknah Logo', 'ats-moknah-article-to-speech'); ?>" class="ats-settings-logo">
                    <div>
                        <h1><?php esc_html_e('Listener Feedback', 'ats-moknah-article-to-speech'); ?></h1>
                        <p class="ats-fb-hero__sub"><?php esc_html_e('What your readers say about the audio, from the "How was this audio?" question in the player.', 'ats-moknah-article-to-speech'); ?></p>
                        <div class="ats-s-status">
                            <span class="ats-s-chip"><?php echo esc_html($f['range'] === 'custom' && $f['from'] && $f['to'] ? date_i18n(get_option('date_format'), strtotime($f['from'])) . ' – ' . date_i18n(get_option('date_format'), strtotime($f['to'])) : ($ranges[$f['range']] ?? $ranges['all'])); ?></span>
                        </div>
                    </div>
                </div>
                <nav class="ats-s-links" aria-label="<?php esc_attr_e('ATS Moknah', 'ats-moknah-article-to-speech'); ?>">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-article-to-speech')); ?>"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><?php esc_html_e('Settings', 'ats-moknah-article-to-speech'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-analytics')); ?>"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e('Analytics', 'ats-moknah-article-to-speech'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-player-design')); ?>"><span class="dashicons dashicons-art" aria-hidden="true"></span><?php esc_html_e('Player Design', 'ats-moknah-article-to-speech'); ?></a>
                </nav>
            </header>
            <hr class="wp-header-end">

            <?php if (!self::isEnabled()): ?>
                <div class="notice notice-warning inline"><p>
                    <?php esc_html_e('Listener feedback is turned off. Turn it on in Settings → Display Settings.', 'ats-moknah-article-to-speech'); ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=ats-moknah-article-to-speech')); ?>"><?php esc_html_e('Open settings', 'ats-moknah-article-to-speech'); ?></a>
                </p></div>
            <?php endif; ?>

            <form class="ats-fb__bar" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
                <input type="hidden" name="tab" value="<?php echo esc_attr($f['tab']); ?>">
                <nav class="ats-fb__range">
                    <?php foreach ($ranges as $k => $label): ?>
                        <a class="<?php echo $f['range'] === (string)$k ? 'is-active' : ''; ?>" href="<?php echo esc_url(self::url($f, ['range' => (string)$k, 'paged' => 1])); ?>"><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </nav>
                <span class="ats-fb__custom <?php echo $f['range'] === 'custom' ? 'is-active' : ''; ?>">
                    <input type="hidden" name="range" value="custom">
                    <label class="screen-reader-text" for="ats-fb-from"><?php esc_html_e('From', 'ats-moknah-article-to-speech'); ?></label>
                    <input type="date" id="ats-fb-from" name="from" value="<?php echo esc_attr($f['from']); ?>" required>
                    <span>–</span>
                    <label class="screen-reader-text" for="ats-fb-to"><?php esc_html_e('To', 'ats-moknah-article-to-speech'); ?></label>
                    <input type="date" id="ats-fb-to" name="to" value="<?php echo esc_attr($f['to']); ?>" required>
                    <button class="button"><?php esc_html_e('Apply', 'ats-moknah-article-to-speech'); ?></button>
                </span>
                <a class="button ats-fb__export" href="<?php echo esc_url(wp_nonce_url(add_query_arg(array_merge(['action' => 'atsmoknah_feedback_export'], array_filter($f, static function ($v) { return $v !== '' && $v !== false && $v !== 0; })), admin_url('admin-post.php')), 'atsmoknah_feedback_export')); ?>"><?php echo self::icon('download'); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e('Export CSV', 'ats-moknah-article-to-speech'); ?></span></a>
            </form>

            <div class="ats-fb__tiles">
                <div class="ats-fb__tile"><i class="ats-fb__tile-ic" aria-hidden="true"><?php echo self::icon('people', 18); // phpcs:ignore WordPress.Security.EscapeOutput ?></i><span><?php esc_html_e('Responses', 'ats-moknah-article-to-speech'); ?></span><strong><?php echo esc_html(number_format_i18n($n)); ?></strong></div>
                <div class="ats-fb__tile ats-fb__tile--sat <?php echo esc_attr($n ? $sat_cls : ''); ?>">
                    <i class="ats-fb__tile-ic" aria-hidden="true"><?php echo self::icon('up', 18); // phpcs:ignore WordPress.Security.EscapeOutput ?></i>
                    <span><?php esc_html_e('Satisfaction', 'ats-moknah-article-to-speech'); ?></span>
                    <strong><?php echo esc_html($n ? $pct . '%' : '—'); ?></strong>
                    <?php if ($n): ?><span class="ats-fb__split" aria-hidden="true"><i class="is-up" style="width:<?php echo esc_attr((string)$pct); ?>%"></i><i class="is-down"></i></span><?php endif; ?>
                    <em><span class="is-up"><?php echo self::icon('up', 14); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html(number_format_i18n($up)); ?></span><span class="is-down"><?php echo self::icon('down', 14); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html(number_format_i18n($down)); ?></span></em>
                </div>
                <div class="ats-fb__tile"><i class="ats-fb__tile-ic" aria-hidden="true"><?php echo self::icon('chat', 18); // phpcs:ignore WordPress.Security.EscapeOutput ?></i><span><?php esc_html_e('Comments', 'ats-moknah-article-to-speech'); ?></span><strong><?php echo esc_html(number_format_i18n((int)$tot['comments'])); ?></strong></div>
            </div>

            <?php if ($n): ?>
                <div class="ats-fb__grid">
                    <section class="ats-fb__card">
                        <h2><?php echo esc_html($tot['monthly'] ? __('Responses by month', 'ats-moknah-article-to-speech') : __('Responses by day', 'ats-moknah-article-to-speech')); ?></h2>
                        <?php
                        $series = self::trendSeries($f, $tot);
                        $tmax = 1;
                        foreach ($series as $v) { $tmax = max($tmax, $v[0] + $v[1]); }
                        $skeys = array_keys($series);
                        $lbl = static function ($k) use ($tot) {
                            return $tot['monthly'] ? date_i18n('M Y', strtotime($k . '-01')) : date_i18n(get_option('date_format'), strtotime($k));
                        };
                        ?>
                        <div class="ats-fb__chart">
                            <span class="ats-fb__ymax"><?php echo esc_html(number_format_i18n($tmax)); ?></span>
                            <div class="ats-fb__trend" role="img" aria-label="<?php esc_attr_e('Responses over time', 'ats-moknah-article-to-speech'); ?>">
                                <?php foreach ($series as $k => $v): ?>
                                    <span class="ats-fb__col" title="<?php echo esc_attr($lbl($k) . ' — ' . __('Good', 'ats-moknah-article-to-speech') . ': ' . number_format_i18n($v[0]) . ', ' . __('Not good', 'ats-moknah-article-to-speech') . ': ' . number_format_i18n($v[1])); ?>">
                                        <i class="is-down" style="height:<?php echo esc_attr((string)round($v[1] * 100 / $tmax, 2)); ?>%"></i><i class="is-up" style="height:<?php echo esc_attr((string)round($v[0] * 100 / $tmax, 2)); ?>%"></i>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                            <?php if (count($skeys) > 1): ?>
                                <div class="ats-fb__xaxis"><span><?php echo esc_html($lbl($skeys[0])); ?></span><span><?php echo esc_html($lbl(end($skeys))); ?></span></div>
                            <?php endif; ?>
                        </div>
                        <div class="ats-fb__legend"><span class="is-up"></span><?php esc_html_e('Good', 'ats-moknah-article-to-speech'); ?> <span class="is-down"></span><?php esc_html_e('Not good', 'ats-moknah-article-to-speech'); ?></div>
                    </section>
                    <section class="ats-fb__card">
                        <h2><?php esc_html_e('Top reasons for "Not good"', 'ats-moknah-article-to-speech'); ?></h2>
                        <?php if (!array_sum($rc)): ?>
                            <p class="description"><?php esc_html_e('No reasons selected yet.', 'ats-moknah-article-to-speech'); ?></p>
                        <?php else: foreach ($rc as $k => $c): if (!$c) continue; ?>
                            <a class="ats-fb__reason" href="<?php echo esc_url(self::url($base_keep, ['tab' => 'comments', 'reason' => $k, 'post' => $f['post']])); ?>">
                                <span><?php echo esc_html($reasons[$k]); ?></span>
                                <?php $share = $down ? (int)round(min($c, $down) * 100 / $down) : 0; ?>
                                <span class="ats-fb__meter"><i style="width:<?php echo esc_attr((string)max(2, $share)); ?>%"></i></span>
                                <b><?php echo esc_html(number_format_i18n($c)); ?> <small><?php echo esc_html($share . '%'); ?></small></b>
                            </a>
                        <?php endforeach; endif; ?>
                    </section>
                </div>
            <?php endif; ?>

            <nav class="ats-fb__tabs" aria-label="<?php esc_attr_e('Listener Feedback', 'ats-moknah-article-to-speech'); ?>">
                <a class="<?php echo $f['tab'] === 'articles' ? 'is-active' : ''; ?>"<?php echo $f['tab'] === 'articles' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(self::url($base_keep, ['tab' => 'articles'])); ?>"><span class="dashicons dashicons-media-text" aria-hidden="true"></span><?php esc_html_e('Articles', 'ats-moknah-article-to-speech'); ?></a>
                <a class="<?php echo $f['tab'] === 'comments' ? 'is-active' : ''; ?>"<?php echo $f['tab'] === 'comments' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(self::url($base_keep, ['tab' => 'comments'])); ?>"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e('Comments & issues', 'ats-moknah-article-to-speech'); ?></a>
            </nav>

            <?php
            if ($f['tab'] === 'articles') {
                self::renderArticles($f);
            } else {
                self::renderComments($f, $reasons);
            }
            ?>
        </div>
        <?php
        self::printStyles();
    }

    private static function hiddenKeep(array $f, array $keys): void
    {
        foreach ($keys as $k) {
            if ($f[$k] === '' || $f[$k] === 0 || $f[$k] === false) continue;
            if (in_array($k, ['from', 'to'], true) && $f['range'] !== 'custom') continue;
            echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string)$f[$k]) . '">';
        }
    }

    private static function renderArticles(array $f): void
    {
        [$rows, $more] = self::articleRows($f);
        $titles = self::titles(wp_list_pluck($rows, 'post_id'));
        $sorts = [
            'down' => __('Most "Not good"', 'ats-moknah-article-to-speech'),
            'total' => __('Most responses', 'ats-moknah-article-to-speech'),
            'sat_low' => __('Lowest satisfaction', 'ats-moknah-article-to-speech'),
            'sat_high' => __('Highest satisfaction', 'ats-moknah-article-to-speech'),
            'recent' => __('Most recent', 'ats-moknah-article-to-speech'),
        ];
        ?>
        <form class="ats-fb__filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
            <input type="hidden" name="tab" value="articles">
            <?php self::hiddenKeep($f, ['range', 'from', 'to']); ?>
            <input type="search" name="q" value="<?php echo esc_attr($f['q']); ?>" placeholder="<?php esc_attr_e('Search article title or ID…', 'ats-moknah-article-to-speech'); ?>">
            <label><?php esc_html_e('Sort by', 'ats-moknah-article-to-speech'); ?>
                <select name="sort">
                    <?php foreach ($sorts as $k => $l): ?>
                        <option value="<?php echo esc_attr($k); ?>" <?php selected($f['sort'], $k); ?>><?php echo esc_html($l); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><?php esc_html_e('Min. responses', 'ats-moknah-article-to-speech'); ?>
                <input type="number" name="min" min="0" step="1" value="<?php echo esc_attr($f['min'] ? (string)$f['min'] : ''); ?>" placeholder="1" class="small-text">
            </label>
            <button class="button button-primary"><?php esc_html_e('Filter', 'ats-moknah-article-to-speech'); ?></button>
            <?php if ($f['q'] !== '' || $f['min'] || $f['sort'] !== 'down'): ?>
                <a href="<?php echo esc_url(self::url(['range' => $f['range'], 'from' => $f['from'], 'to' => $f['to'], 'tab' => 'articles'])); ?>"><?php esc_html_e('Clear filters', 'ats-moknah-article-to-speech'); ?></a>
            <?php endif; ?>
        </form>

        <?php if (!$rows): ?>
            <div class="ats-fb__empty"><?php echo self::icon('chat', 34); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <p><?php esc_html_e('No articles match these filters. Readers see the question after listening to half of an article.', 'ats-moknah-article-to-speech'); ?></p></div>
            <?php return;
        endif; ?>

        <table class="widefat striped ats-fb__table">
            <thead><tr>
                <th><?php esc_html_e('Article', 'ats-moknah-article-to-speech'); ?></th>
                <th class="num"><?php esc_html_e('Responses', 'ats-moknah-article-to-speech'); ?></th>
                <th class="num"><span class="ats-fb__th-ic is-up" title="<?php esc_attr_e('Good', 'ats-moknah-article-to-speech'); ?>"><?php echo self::icon('up', 15); // phpcs:ignore WordPress.Security.EscapeOutput ?></span></th>
                <th class="num"><span class="ats-fb__th-ic is-down" title="<?php esc_attr_e('Not good', 'ats-moknah-article-to-speech'); ?>"><?php echo self::icon('down', 15); // phpcs:ignore WordPress.Security.EscapeOutput ?></span></th>
                <th><?php esc_html_e('Satisfaction', 'ats-moknah-article-to-speech'); ?></th>
                <th class="num"><?php esc_html_e('Comments', 'ats-moknah-article-to-speech'); ?></th>
                <th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $r):
                $pid = (int)$r->post_id; $t = max(1, (int)$r->total); $pp = (int)round((int)$r->up * 100 / $t);
                $cls = $pp >= 80 ? 'is-good' : ($pp >= 50 ? 'is-mid' : 'is-bad'); ?>
                <tr>
                    <td class="ats-fb__title">
                        <a href="<?php echo esc_url(self::url(['range' => $f['range'], 'from' => $f['from'], 'to' => $f['to'], 'tab' => 'comments', 'post' => $pid])); ?>"><?php echo esc_html($titles[$pid] ?? '#' . $pid); ?></a>
                        <?php $edit = get_edit_post_link($pid); if ($edit): ?><a class="ats-fb__edit" href="<?php echo esc_url($edit); ?>" title="<?php esc_attr_e('Edit post', 'ats-moknah-article-to-speech'); ?>"><?php echo self::icon('edit', 14); // phpcs:ignore WordPress.Security.EscapeOutput ?></a><?php endif; ?>
                    </td>
                    <td class="num"><?php echo esc_html(number_format_i18n((int)$r->total)); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n((int)$r->up)); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n((int)$r->down)); ?></td>
                    <td><span class="ats-fb__sat <?php echo esc_attr($cls); ?>"><span class="ats-fb__sat-bar"><i style="width:<?php echo esc_attr((string)$pp); ?>%"></i></span><b><?php echo esc_html($pp . '%'); ?></b></span></td>
                    <td class="num"><?php echo esc_html(number_format_i18n((int)$r->comments)); ?></td>
                    <td class="num"><a href="<?php echo esc_url(self::url(['range' => $f['range'], 'from' => $f['from'], 'to' => $f['to'], 'tab' => 'comments', 'post' => $pid])); ?>"><?php esc_html_e('View feedback', 'ats-moknah-article-to-speech'); ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        self::pager($f, $more);
    }

    private static function renderComments(array $f, array $reasons): void
    {
        [$rows, $more] = self::commentRows($f);
        $titles = self::titles(wp_list_pluck($rows, 'post_id'));
        if ($f['post']) $titles += self::titles([$f['post']]);
        $active = $f['reason'] !== '' || $f['device'] !== '' || $f['has_comment'] || $f['search'] !== '' || $f['post'] || $f['q'] !== '';
        ?>
        <form class="ats-fb__filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
            <input type="hidden" name="tab" value="comments">
            <?php self::hiddenKeep($f, ['range', 'from', 'to', 'post']); ?>
            <?php if ($f['post']): ?>
                <span class="ats-fb__chip-filter">
                    <?php echo esc_html($titles[$f['post']] ?? '#' . $f['post']); ?>
                    <a href="<?php echo esc_url(self::url($f, ['post' => 0, 'paged' => 1])); ?>" aria-label="<?php esc_attr_e('Remove article filter', 'ats-moknah-article-to-speech'); ?>">×</a>
                </span>
            <?php else: ?>
                <input type="search" name="q" value="<?php echo esc_attr($f['q']); ?>" placeholder="<?php esc_attr_e('Article title or ID…', 'ats-moknah-article-to-speech'); ?>">
            <?php endif; ?>
            <select name="reason" aria-label="<?php esc_attr_e('Reason', 'ats-moknah-article-to-speech'); ?>">
                <option value=""><?php esc_html_e('All reasons', 'ats-moknah-article-to-speech'); ?></option>
                <?php foreach ($reasons as $k => $l): ?>
                    <option value="<?php echo esc_attr($k); ?>" <?php selected($f['reason'], $k); ?>><?php echo esc_html($l); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="device" aria-label="<?php esc_attr_e('Device', 'ats-moknah-article-to-speech'); ?>">
                <option value=""><?php esc_html_e('All devices', 'ats-moknah-article-to-speech'); ?></option>
                <option value="desktop" <?php selected($f['device'], 'desktop'); ?>><?php esc_html_e('Desktop', 'ats-moknah-article-to-speech'); ?></option>
                <option value="mobile" <?php selected($f['device'], 'mobile'); ?>><?php esc_html_e('Mobile', 'ats-moknah-article-to-speech'); ?></option>
                <option value="tablet" <?php selected($f['device'], 'tablet'); ?>><?php esc_html_e('Tablet', 'ats-moknah-article-to-speech'); ?></option>
            </select>
            <label class="ats-fb__check"><input type="checkbox" name="has_comment" value="1" <?php checked($f['has_comment']); ?>> <?php esc_html_e('With comment', 'ats-moknah-article-to-speech'); ?></label>
            <input type="search" name="search" value="<?php echo esc_attr($f['search']); ?>" placeholder="<?php esc_attr_e('Search in comments…', 'ats-moknah-article-to-speech'); ?>">
            <button class="button button-primary"><?php esc_html_e('Filter', 'ats-moknah-article-to-speech'); ?></button>
            <?php if ($active): ?>
                <a href="<?php echo esc_url(self::url(['range' => $f['range'], 'from' => $f['from'], 'to' => $f['to'], 'tab' => 'comments'])); ?>"><?php esc_html_e('Clear filters', 'ats-moknah-article-to-speech'); ?></a>
            <?php endif; ?>
        </form>

        <?php if (!$rows): ?>
            <div class="ats-fb__empty"><?php echo self::icon('chat', 34); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <p><?php echo esc_html($active ? __('No feedback matches these filters.', 'ats-moknah-article-to-speech') : __('Nothing to review — readers only left positive votes.', 'ats-moknah-article-to-speech')); ?></p></div>
            <?php return;
        endif; ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ats-fb__listform">
            <?php wp_nonce_field('atsmoknah_feedback_delete'); ?>
            <input type="hidden" name="action" value="atsmoknah_feedback_delete">
            <div class="ats-fb__bulk">
                <label><input type="checkbox" data-ats-fb-all> <?php esc_html_e('Select all', 'ats-moknah-article-to-speech'); ?></label>
                <button class="button ats-fb__del" data-ats-fb-delete disabled><?php echo self::icon('trash'); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e('Delete selected', 'ats-moknah-article-to-speech'); ?></span></button>
            </div>
            <ul class="ats-fb__list">
                <?php foreach ($rows as $r): $is_up = (int)$r->vote === 1; $pid = (int)$r->post_id; ?>
                    <li>
                        <input type="checkbox" name="ids[]" value="<?php echo esc_attr((string)$r->id); ?>" aria-label="<?php esc_attr_e('Select', 'ats-moknah-article-to-speech'); ?>">
                        <span class="ats-fb__vote <?php echo $is_up ? 'is-up' : 'is-down'; ?>"><?php echo self::icon($is_up ? 'up' : 'down', 15); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
                        <div class="ats-fb__item">
                            <div class="ats-fb__meta">
                                <a href="<?php echo esc_url(self::url($f, ['post' => $pid, 'q' => '', 'paged' => 1])); ?>"><bdi><?php echo esc_html($titles[$pid] ?? '#' . $pid); ?></bdi></a>
                                &middot; <?php
                                /* translators: %s: human time difference, e.g. "5 mins" */
                                printf(esc_html__('%s ago', 'ats-moknah-article-to-speech'), esc_html(human_time_diff((int)strtotime($r->updated_at . ' UTC'), time())));
                                ?>
                                <?php if ($r->device_type !== ''): ?> &middot; <?php echo esc_html(self::deviceLabel((string)$r->device_type)); ?><?php endif; ?>
                            </div>
                            <?php if ($r->reasons !== ''): ?>
                                <div class="ats-fb__chips">
                                    <?php foreach (explode(',', $r->reasons) as $k): if (!isset($reasons[$k])) continue; ?>
                                        <a href="<?php echo esc_url(self::url($f, ['reason' => $k, 'paged' => 1])); ?>"><?php echo esc_html($reasons[$k]); ?></a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ((string)$r->comment !== ''): ?>
                                <p class="ats-fb__comment" dir="auto"><?php echo esc_html($r->comment); ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </form>
        <script>
            (function () {
                var form = document.querySelector('.ats-fb__listform'); if (!form) return;
                var all = form.querySelector('[data-ats-fb-all]'), del = form.querySelector('[data-ats-fb-delete]');
                function sync() { del.disabled = !form.querySelector('input[name="ids[]"]:checked'); }
                all.addEventListener('change', function () { form.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = all.checked; }); sync(); });
                form.addEventListener('change', sync);
                form.addEventListener('submit', function (e) { if (!window.confirm(<?php echo wp_json_encode(__('Delete the selected feedback? This cannot be undone.', 'ats-moknah-article-to-speech')); ?>)) e.preventDefault(); });
            })();
        </script>
        <?php
        self::pager($f, $more);
    }

    private static function printStyles(): void
    {
        ?>
        <style>
            .ats-fb__bar{display:flex;align-items:center;gap:10px;margin:16px 0;flex-wrap:wrap}
            .ats-fb__range{display:inline-flex;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:3px}
            .ats-fb__range a{padding:6px 12px;border-radius:6px;text-decoration:none;color:#50575e;font-weight:500}
            .ats-fb__range a.is-active{background:#2271b1;color:#fff}
            .ats-fb__custom{display:inline-flex;align-items:center;gap:6px;padding:3px 6px;border:1px solid transparent;border-radius:8px}
            .ats-fb__custom.is-active{border-color:#2271b1;background:#f0f6fc}
            .ats-fb .ats-fb__ic{display:block;flex-shrink:0}
            .ats-fb .ats-fb__export,.ats-fb .ats-fb__del{display:inline-flex !important;align-items:center;justify-content:center;gap:6px;height:32px;min-height:32px;line-height:1 !important;padding:0 12px !important;vertical-align:middle}
            .ats-fb .ats-fb__export{margin-inline-start:auto !important}
            .ats-fb .ats-fb__export span,.ats-fb .ats-fb__del span{line-height:1}
            .ats-fb .ats-fb__del:not(:disabled){color:#b32d2e;border-color:#e0a4a4}
            .ats-fb .ats-fb__del:not(:disabled):hover{background:#fcf0f1;border-color:#b32d2e;color:#8a2424}
            .ats-fb__tiles{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:16px}
            .ats-fb__tile{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px 18px;display:flex;flex-direction:column;gap:4px}
            .ats-fb__tile>span{color:#646970;font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.4px}
            .ats-fb__tile strong{font-size:28px;line-height:1.2}
            .ats-fb__tile em{font-style:normal;color:#50575e}
            .ats-fb__tile em{display:flex;gap:14px;font-size:13px}
            .ats-fb__tile em span{display:inline-flex;align-items:center;gap:5px}
            .ats-fb__tile em .is-up{color:#00813d}.ats-fb__tile em .is-down{color:#b32d2e}
            .ats-fb__tile--sat.is-good strong{color:#00813d}.ats-fb__tile--sat.is-mid strong{color:#996800}.ats-fb__tile--sat.is-bad strong{color:#b32d2e}
            .ats-fb__th-ic{display:inline-flex;vertical-align:middle}.ats-fb__th-ic.is-up{color:#00813d}.ats-fb__th-ic.is-down{color:#b32d2e}
            .ats-fb__grid{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:16px}
            .ats-fb__card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px 18px;margin-bottom:16px}
            .ats-fb__card h2{margin:0 0 12px;font-size:15px}
            .ats-fb__chart{position:relative;padding-top:16px}
            .ats-fb__ymax{position:absolute;top:0;inset-inline-start:0;font-size:11px;color:#8c8f94}
            .ats-fb__trend{display:flex;align-items:flex-end;gap:2px;height:130px;border-bottom:1px solid #dcdcde;background:repeating-linear-gradient(to top,transparent 0,transparent 32px,#f3f4f5 32px,#f3f4f5 33px)}
            .ats-fb__col{flex:1;min-width:2px;max-width:28px;height:100%;display:flex;flex-direction:column-reverse;margin:0 auto}
            .ats-fb__xaxis{display:flex;justify-content:space-between;font-size:11px;color:#8c8f94;margin-top:4px}
            .ats-fb__col i{display:block;width:100%}
            .ats-fb__col .is-up{background:#3fb06b;border-radius:3px 3px 0 0}
            .ats-fb__col .is-down{background:#e2615f}
            .ats-fb__col:hover i{filter:brightness(.9)}
            .ats-fb__legend{display:flex;align-items:center;gap:6px;margin-top:8px;font-size:12px;color:#646970}
            .ats-fb__legend span{display:inline-block;width:10px;height:10px;border-radius:2px;margin-inline-start:8px}
            .ats-fb__legend .is-up{background:#3fb06b}.ats-fb__legend .is-down{background:#e2615f}
            .ats-fb__reason{display:grid;grid-template-columns:minmax(110px,160px) 1fr 76px;align-items:center;gap:10px;padding:5px 6px;margin:0 -6px;border-radius:6px;color:inherit;text-decoration:none}
            .ats-fb__reason:hover{background:#f6f7f7}
            .ats-fb__reason b{text-align:end;white-space:nowrap}
            .ats-fb__reason small{font-weight:400;color:#8c8f94;margin-inline-start:4px}
            .ats-fb__meter{height:8px;background:#f0f0f1;border-radius:99px;overflow:hidden}
            .ats-fb__meter i{display:block;height:100%;background:#d63638;border-radius:99px}
            .ats-fb__tabs{margin-bottom:0}
            .ats-fb__filters{display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:#fff;border:1px solid #dcdcde;border-top:0;padding:12px 14px;margin-bottom:12px}
            .ats-fb__filters input[type=search]{min-width:200px;height:32px}
            .ats-fb__filters select{min-width:130px;height:32px;padding-inline-end:28px}
            .ats-fb__filters .button{height:32px;line-height:30px}
            .ats-fb__check{white-space:nowrap}
            .ats-fb__filters label{display:inline-flex;align-items:center;gap:6px}
            .ats-fb__chip-filter{display:inline-flex;align-items:center;gap:6px;padding:4px 6px 4px 10px;border-radius:99px;background:#e7f0fa;color:#135e96;font-weight:600;max-width:320px}
            .ats-fb__chip-filter a{text-decoration:none;font-size:16px;line-height:1;padding:0 4px}
            .ats-fb__table td,.ats-fb__table th{vertical-align:middle}
            .ats-fb__table .num{text-align:end;white-space:nowrap}
            .ats-fb__title a{font-weight:600}
            .ats-fb__edit{display:inline-flex;vertical-align:middle;margin-inline-start:6px;color:#a7aaad}.ats-fb__edit:hover{color:#2271b1}
            .ats-fb__sat{display:inline-flex;align-items:center;gap:8px;min-width:140px}
            .ats-fb__sat-bar{flex:1;height:6px;border-radius:99px;background:#f0f0f1;overflow:hidden;min-width:70px}
            .ats-fb__sat-bar i{display:block;height:100%;border-radius:99px}
            .ats-fb__sat.is-good i{background:#3fb06b}.ats-fb__sat.is-mid i{background:#dba617}.ats-fb__sat.is-bad i{background:#e2615f}
            .ats-fb__sat.is-good b{color:#00813d}.ats-fb__sat.is-mid b{color:#8a5a00}.ats-fb__sat.is-bad b{color:#b32d2e}
            .ats-fb__listform{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:4px 16px 8px}
            .ats-fb__bulk{display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid #f0f0f1}
            .ats-fb__bulk label{display:inline-flex;align-items:center;gap:6px}
            .ats-fb__list{margin:0}
            .ats-fb__list li{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-top:1px solid #f0f0f1;margin:0}
            .ats-fb__list li:first-child{border-top:0}
            .ats-fb__list input[type=checkbox]{margin-top:7px}
            .ats-fb__vote{flex-shrink:0;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center}
            .ats-fb__vote.is-up{background:#e6f6ec;color:#00813d}.ats-fb__vote.is-down{background:#fcebeb;color:#b32d2e}
            .ats-fb__item{flex:1;min-width:0}
            .ats-fb__meta{font-size:12px;color:#646970}
            .ats-fb__meta a{font-weight:600}
            .ats-fb__chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
            .ats-fb__chips a{padding:2px 8px;border-radius:99px;background:#f0f0f1;font-size:12px;color:#3c434a;text-decoration:none}
            .ats-fb__chips a:hover{background:#e2e4e7}
            .ats-fb__comment{margin:6px 0 0;font-size:13px;white-space:pre-line}
            .ats-fb__pager{display:flex;align-items:center;justify-content:center;gap:12px;margin:14px 0}
            .ats-fb__empty{background:#fff;border:1px dashed #c3c4c7;border-radius:10px;padding:36px;text-align:center;color:#646970}
            .ats-fb__empty .ats-fb__ic{margin:0 auto 6px;color:#a7aaad}
            @media (max-width:960px){.ats-fb__grid,.ats-fb__tiles{grid-template-columns:1fr}.ats-fb__export{margin-inline-start:0 !important}}

            /* 1.5.0 look: Moknah header, cards, pill tabs (colours from .ats-s in admin.css). */
            .ats-fb.ats-s{max-width:none}
            .ats-fb .ats-s-hero{margin-bottom:14px}
            .ats-fb .ats-s-hero h1{margin-bottom:2px}
            .ats-fb-hero__sub{margin:0 0 8px;color:rgba(255,255,255,.72);font-size:13px}
            .rtl .ats-fb h1,.rtl .ats-fb h2,.rtl .ats-fb h3{font-family:inherit}
            .ats-fb .notice.inline{margin:0 0 14px;border-radius:12px}
            .ats-fb .ats-fb__bar{margin:0 0 16px;padding:10px 12px;background:#fff;border:1px solid var(--ats-s-line);border-radius:14px}
            .ats-fb .ats-fb__range{border:0;background:#ececf4;border-radius:11px;padding:3px;gap:2px}
            .ats-fb .ats-fb__range a{padding:7px 14px;border-radius:8px;font-weight:600}
            .ats-fb .ats-fb__range a:hover{color:var(--ats-s-accent)}
            .ats-fb .ats-fb__range a.is-active{background:#fff;color:var(--ats-s-accent);box-shadow:0 1px 3px rgba(16,15,38,.14)}
            .ats-fb .ats-fb__custom.is-active{border-color:#d9d8f5;background:var(--ats-s-soft)}
            .ats-fb .ats-fb__meta a,.ats-fb .ats-fb__table a{color:var(--ats-s-accent);text-decoration:none}
            .ats-fb .ats-fb__meta a:hover,.ats-fb .ats-fb__table a:hover{text-decoration:underline}
            .ats-fb .ats-fb__edit{color:#a7aaad !important}.ats-fb .ats-fb__edit:hover{color:var(--ats-s-accent) !important}
            .ats-fb .ats-fb__custom input[type=date],.ats-fb .ats-fb__filters input:not([type=checkbox]),.ats-fb .ats-fb__filters select{min-height:36px;height:36px;border-color:#d6d5e3;border-radius:10px;box-shadow:none}
            .ats-fb .ats-fb__custom input:focus,.ats-fb .ats-fb__filters input:focus,.ats-fb .ats-fb__filters select:focus{border-color:var(--ats-s-accent);box-shadow:0 0 0 2px rgba(71,70,180,.18)}
            .ats-fb .button{border-radius:9px;min-height:36px;height:36px;line-height:34px;padding:0 14px}
            .ats-fb .button:not(.button-primary){border-color:#d6d5e3;color:#2c2b6b;background:#fff}
            .ats-fb .button:not(.button-primary):hover{border-color:var(--ats-s-accent);color:var(--ats-s-accent);background:var(--ats-s-soft)}
            .ats-fb .button-primary{background:var(--ats-s-accent);border-color:var(--ats-s-accent);font-weight:600}
            .ats-fb .button-primary:hover,.ats-fb .button-primary:focus{background:#3a39a0;border-color:#3a39a0}
            .ats-fb .ats-fb__export{height:36px;min-height:36px;border-color:var(--ats-s-accent) !important;background:var(--ats-s-accent) !important;color:#fff !important;font-weight:600}
            .ats-fb .ats-fb__export:hover{background:#3a39a0 !important}
            .ats-fb .ats-fb__tile{position:relative;border-color:var(--ats-s-line);border-radius:14px;padding:16px 18px 16px;box-shadow:0 1px 2px rgba(16,15,38,.04)}
            .ats-fb .ats-fb__tile-ic{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;margin-bottom:6px;border-radius:10px;background:var(--ats-s-soft);color:var(--ats-s-accent)}
            .ats-fb .ats-fb__tile--sat .ats-fb__tile-ic{background:#e6f6ec;color:#00813d}
            .ats-fb .ats-fb__tile>span{font-size:12px;text-transform:none;letter-spacing:0}
            .ats-fb .ats-fb__tile strong{font-size:26px}
            .ats-fb__split{display:flex;height:6px;margin:4px 0 2px;border-radius:99px;overflow:hidden;background:#e2615f}
            .ats-fb__split .is-up{display:block;height:100%;background:#3fb06b}
            .ats-fb .ats-fb__card{border-color:var(--ats-s-line);border-radius:14px;padding:18px 20px;box-shadow:0 1px 2px rgba(16,15,38,.04)}
            .ats-fb .ats-fb__card h2{font-size:14px;font-weight:700}
            .ats-fb .ats-fb__trend{border-bottom-color:var(--ats-s-line)}
            .ats-fb .ats-fb__col .is-up{border-radius:4px 4px 0 0}
            .ats-fb .ats-fb__reason:hover{background:#fafaff}
            .ats-fb .ats-fb__tabs{display:inline-flex;gap:2px;margin:4px 0 12px;padding:4px;border:0;border-radius:12px;background:#e9e9f3}
            .ats-fb .ats-fb__tabs a{display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:9px;font-weight:600;color:#50575e;text-decoration:none}
            .ats-fb .ats-fb__tabs a .dashicons{font-size:16px;width:16px;height:16px}
            .ats-fb .ats-fb__tabs a:hover{color:var(--ats-s-accent)}
            .ats-fb .ats-fb__tabs a.is-active{background:#fff;color:var(--ats-s-accent);box-shadow:0 1px 3px rgba(16,15,38,.14)}
            .ats-fb .ats-fb__filters{border:1px solid var(--ats-s-line);border-radius:14px;padding:12px 14px;background:#fafafd}
            .ats-fb .ats-fb__table{border:1px solid var(--ats-s-line);border-radius:14px;overflow:hidden;box-shadow:0 1px 2px rgba(16,15,38,.04)}
            .ats-fb .ats-fb__table thead th{background:#fff;font-size:12px;font-weight:700;color:#50575e;border-bottom:1px solid var(--ats-s-line)}
            .ats-fb .ats-fb__table.striped>tbody>:nth-child(odd){background:#fff}
            .ats-fb .ats-fb__table tbody tr+tr td{border-top:1px solid #f0f0f5}
            .ats-fb .ats-fb__table tbody tr:hover{background:#fafaff}
            .ats-fb .ats-fb__title a{color:#2c2b6b}
            .ats-fb .ats-fb__title a:hover{color:var(--ats-s-accent)}
            .ats-fb .ats-fb__listform{border-color:var(--ats-s-line);border-radius:14px;padding:4px 18px 8px}
            .ats-fb .ats-fb__chips a{background:var(--ats-s-soft);color:#2c2b6b}
            .ats-fb .ats-fb__chips a:hover{background:#e6e5fb}
            .ats-fb .ats-fb__chip-filter{background:var(--ats-s-soft);color:var(--ats-s-accent)}
            .ats-fb .ats-fb__comment{padding:8px 12px;border-radius:10px;background:#f6f6fb;color:#2c3338}
            .ats-fb .ats-fb__empty{border-color:#d6d5e3;border-radius:14px}
            .ats-fb .ats-fb__empty .ats-fb__ic{color:var(--ats-s-accent)}
        </style>
        <?php
    }

    // ---------------------------------------------------------- Delete / CSV

    public static function handleDelete(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Not allowed.', 'ats-moknah-article-to-speech'));
        check_admin_referer('atsmoknah_feedback_delete');
        $ids = isset($_POST['ids']) ? array_filter(array_map('absint', (array)wp_unslash($_POST['ids']))) : [];
        if (isset($_POST['id'])) $ids[] = absint($_POST['id']);
        $ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 500);
        if ($ids) {
            global $wpdb;
            $raw = self::t(self::TABLE);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results("SELECT id, post_id, vote, reason_mask, has_comment, created_at FROM {$raw} WHERE id IN (" . implode(',', $ids) . ')');
            $now = current_time('mysql', true);
            foreach ((array)$rows as $r) {
                self::applyTotals(substr((string)$r->created_at, 0, 10), (int)$r->post_id, (int)$r->vote, (int)$r->reason_mask, (int)$r->has_comment, -1, $now);
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query("DELETE FROM {$raw} WHERE id IN (" . implode(',', $ids) . ')');
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=comments'));
        exit;
    }

    /** Stops spreadsheet apps from running listener text as a formula. */
    private static function csvCell($v): string
    {
        $v = (string)$v;
        return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
    }

    /** Streams all rows matching the current filters, in batches (no row limit). */
    public static function handleExport(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Not allowed.', 'ats-moknah-article-to-speech'));
        check_admin_referer('atsmoknah_feedback_export');
        global $wpdb;
        $f = self::filters();
        $where = self::commentsWhere($f, $f['tab'] === 'comments');
        $raw = self::t(self::TABLE);
        $reasons = self::reasons();
        if (function_exists('set_time_limit')) @set_time_limit(0); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=ats-moknah-listener-feedback-' . gmdate('Y-m-d') . '.csv');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['date_utc', 'post_id', 'post_title', 'vote', 'reasons', 'comment', 'voice_id', 'device']);
        $last = PHP_INT_MAX;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$raw} WHERE {$where} AND id < %d ORDER BY id DESC LIMIT 2000", $last));
            $titles = self::titles(wp_list_pluck((array)$rows, 'post_id'));
            foreach ((array)$rows as $r) {
                $labels = [];
                foreach (array_filter(explode(',', (string)$r->reasons)) as $k) {
                    $labels[] = $reasons[$k] ?? $k;
                }
                fputcsv($out, array_map([self::class, 'csvCell'], [$r->updated_at, $r->post_id, $titles[(int)$r->post_id] ?? '', (int)$r->vote === 1 ? 'good' : 'not good', implode('; ', $labels), (string)$r->comment, $r->voice_id, $r->device_type]));
                $last = (int)$r->id;
            }
            if (function_exists('wp_cache_flush_runtime')) wp_cache_flush_runtime();
            flush();
        } while ($rows && count($rows) === 2000);
        fclose($out);
        exit;
    }
}
