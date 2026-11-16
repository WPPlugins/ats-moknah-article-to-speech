<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AtsMoknahAnalyticsRest {

    public static function register(): void {
        add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
    }

    public static function register_routes(): void {
        register_rest_route(
            'ats-moknah/v1',
            '/analytics',
            array(
                'methods'             => 'POST',
                'permission_callback' => array( self::class, 'can_track_event' ),
                'args'                => array(
                    'post_id'        => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                    'event'          => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_key',
                    ),
                    'listen_seconds' => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                    ),
                    'voice_id'        => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'track_token'     => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    // 5-second parts of the audio heard since the last report (listen events).
                    'buckets'         => array(
                        'type'              => 'array',
                        'required'          => false,
                        'sanitize_callback' => array( self::class, 'sanitize_buckets' ),
                    ),
                ),
                'callback'            => array( self::class, 'handle_event' ),
            )
        );

        // Listen progress/heatmap endpoint
        register_rest_route(
            'ats-moknah/v1',
            '/analytics-progress',
            array(
                'methods'             => 'POST',
                'permission_callback' => array( self::class, 'can_track_event' ),
                'args'                => array(
                    'post_id'        => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                    'current_time'   => array(
                        'type'              => 'number',
                        'required'          => true,
                        'sanitize_callback' => array( self::class, 'sanitize_rest_float' ),
                    ),
                    'duration'       => array(
                        'type'              => 'number',
                        'required'          => false,
                        'sanitize_callback' => array( self::class, 'sanitize_rest_float' ),
                    ),
                    'track_token'     => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
                'callback'            => array( self::class, 'handle_progress' ),
            )
        );
    }

    public static function can_track_event( \WP_REST_Request $request ) {
        $post_id = (int) $request->get_param( 'post_id' );
        $track_token = sanitize_text_field( (string) $request->get_param( 'track_token' ) );

        if ( ! $post_id || '' === $track_token ) {
            return new \WP_Error( 'invalid_tracking_payload', 'Invalid tracking payload.', array( 'status' => 400 ) );
        }

        if ( ! self::is_valid_track_token( $post_id, $track_token ) ) {
            return new \WP_Error( 'invalid_tracking_token', 'Invalid tracking token.', array( 'status' => 403 ) );
        }

        return true;
    }

    private static function make_tracking_token( int $post_id, string $date_key ): string {
        return hash_hmac( 'sha256', $post_id . '|' . $date_key, wp_salt( 'nonce' ) );
    }

    private static function is_valid_track_token( int $post_id, string $provided_token ): bool {
        if ( '' === $provided_token ) {
            return false;
        }

        // Pages can stay in a full-page cache for days: accept tokens from the last 7 days.
        for ( $i = 0; $i < 7; $i++ ) {
            $date_key = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS, wp_timezone() );
            if ( hash_equals( self::make_tracking_token( $post_id, $date_key ), $provided_token ) ) {
                return true;
            }
        }

        return false;
    }

    private static function check_rate_limit(): bool {
        global $wpdb;

        $ip  = self::get_client_ip();
        $key = hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );

        $now = time();
        $window = AtsMoknahAnalyticsDb::RATE_LIMIT_WINDOW;
        $reset_at = $now + $window;

        $table = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_RATE_LIMIT );

        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$table} (ip_hash, hits, reset_at, updated_at)
             VALUES (%s, 1, %d, %d)
             ON DUPLICATE KEY UPDATE
                 hits = IF(reset_at < %d, 1, hits + 1),
                 reset_at = IF(reset_at < %d, %d, reset_at),
                 updated_at = %d",
            $key,
            $reset_at,
            $now,
            $now,
            $now,
            $reset_at,
            $now
        ) );

        $hits = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT hits FROM {$table} WHERE ip_hash = %s",
            $key
        ) );

        return $hits <= AtsMoknahAnalyticsDb::RATE_LIMIT_MAX_HITS;
    }

    private static function is_valid_event( string $event ): bool {
        return in_array( $event, array( 'impression', 'play', 'complete', 'listen', 'carmode' ), true );
    }

    private static function normalize_event( string $event ): string {
        if ( 'heartbeat' === $event ) {
            return 'listen';
        }

        return $event;
    }

    /** @param mixed $value */
    public static function sanitize_buckets( $value ): array {
        if ( ! is_array( $value ) ) {
            return array();
        }
        $size = AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE;
        $out  = array();
        foreach ( array_slice( $value, 0, 2000 ) as $b ) {
            if ( ! is_numeric( $b ) ) {
                continue;
            }
            $b = (int) $b;
            if ( $b < 0 || $b > 6 * HOUR_IN_SECONDS ) {
                continue;
            }
            $out[ (int) ( floor( $b / $size ) * $size ) ] = true;
        }
        return array_keys( $out );
    }

    /**
     * Visits by signed-in users (editors checking their own articles) are not counted.
     * Uses the login cookie directly because tracking requests carry no REST nonce.
     */
    public static function is_logged_in_request(): bool {
        $uid = wp_validate_auth_cookie( '', 'logged_in' );
        return $uid && (bool) apply_filters( 'ats_moknah_analytics_exclude_logged_in', true, (int) $uid );
    }

    public static function sanitize_rest_float( $value, ?\WP_REST_Request $request = null, string $param = '' ): float {
        return floatval( $value );
    }

    private static function sanitize_voice_id( string $voice_id ): string {
        $voice_id = sanitize_text_field( $voice_id );
        $voice_id = preg_replace( '/[^A-Za-z0-9_\-]/', '', $voice_id );

        if ( '' === $voice_id ) {
            return 'unknown';
        }

        return substr( $voice_id, 0, 120 );
    }

    private static function sanitize_country( string $country ): string {
        $country = strtoupper( trim( $country ) );
        return preg_match( '/^[A-Z]{2}$/', $country ) ? $country : 'ZZ';
    }

    private static function get_client_ip(): string {
        // If the site is behind Cloudflare, prefer the canonical client IP header.
        if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
            $cf_ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
            if ( filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
                return $cf_ip;
            }
        }

        if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $remote_ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
            if ( filter_var( $remote_ip, FILTER_VALIDATE_IP ) ) {
                return $remote_ip;
            }
        }

        return '0.0.0.0';
    }

    private static function anonymize_ip( string $ip ): string {
        if ( strpos( $ip, ':' ) !== false ) {
            $parts = explode( ':', $ip );
            return implode( ':', array_slice( $parts, 0, 4 ) ) . '::';
        }

        $parts = explode( '.', $ip );
        if ( count( $parts ) === 4 ) {
            $parts[3] = '0';
            return implode( '.', $parts );
        }

        return '0.0.0.0';
    }

    private static function detect_country(): string {
        $country = '';
        $headers = array(
            'HTTP_CF_IPCOUNTRY',
            'HTTP_X_COUNTRY_CODE',
            'HTTP_X_APPENGINE_COUNTRY',
            'HTTP_GEOIP_COUNTRY_CODE',
            'HTTP_X_GEO_COUNTRY',
            'GEOIP_COUNTRY_CODE',
        );

        foreach ( $headers as $header ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                $country = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
                break;
            }
        }

        // Fallback 1: server-side GeoIP helper if available.
        if ( '' === $country ) {
            $ip = self::get_client_ip();

            if ( function_exists( 'geoip_country_code_by_name' ) ) {
                $geo_country = @geoip_country_code_by_name( $ip );
                if ( is_string( $geo_country ) && '' !== $geo_country ) {
                    $country = $geo_country;
                }
            }

            // Fallback 2: cached remote lookup for environments without GeoIP headers.
            if ( '' === $country ) {
                $cache_key = 'ats_moknah_country_' . md5( $ip );
                $cached = get_transient( $cache_key );

                if ( is_string( $cached ) && '' !== $cached ) {
                    $country = $cached;
                } elseif ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                    $lookup_url = sprintf( 'https://ipapi.co/%s/country/', rawurlencode( $ip ) );
                    $resp = wp_remote_get(
                        $lookup_url,
                        array(
                            'timeout'   => 1.5,
                            'sslverify' => true,
                            'headers'   => array( 'Accept' => 'text/plain' ),
                        )
                    );

                    if ( ! is_wp_error( $resp ) && (int) wp_remote_retrieve_response_code( $resp ) === 200 ) {
                        $body = trim( (string) wp_remote_retrieve_body( $resp ) );
                        if ( preg_match( '/^[A-Za-z]{2}$/', $body ) ) {
                            $country = strtoupper( $body );
                            set_transient( $cache_key, $country, DAY_IN_SECONDS );
                        }
                    }
                }
            }
        }

        // Fallback 3: derive region from browser locale (e.g. en-US -> US).
        if ( '' === $country && ! empty( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
            $accept_language = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) );
            if ( preg_match( '/^[a-z]{2}(?:-[A-Z]{2})/i', $accept_language, $m ) ) {
                $parts = explode( '-', $m[0] );
                if ( isset( $parts[1] ) ) {
                    $country = strtoupper( $parts[1] );
                }
            }
        }

        $country = (string) apply_filters( 'ats_moknah_detect_country_code', $country );
        return self::sanitize_country( $country );
    }

    private static function detect_device( string $user_agent ): string {
        $ua = strtolower( $user_agent );
        if ( '' === $ua ) {
            return 'unknown';
        }
        if ( preg_match( '/bot|crawler|spider|slurp|bingpreview/', $ua ) ) {
            return 'bot';
        }
        if ( preg_match( '/tablet|ipad|playbook|silk/', $ua ) ) {
            return 'tablet';
        }
        if ( preg_match( '/mobile|iphone|ipod|android|windows phone/', $ua ) ) {
            return 'mobile';
        }

        return 'desktop';
    }

    private static function make_hash( string $value ): string {
        return hash_hmac( 'sha256', $value, wp_salt( 'auth' ) );
    }

    private static function is_valid_uuid( string $value ): bool {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        );
    }

    private static function get_visitor_id(): string {
        $cookie = $_COOKIE['ats_vid'] ?? '';
        if ( is_string( $cookie ) ) {
            $cookie = sanitize_text_field( wp_unslash( $cookie ) );
            if ( self::is_valid_uuid( $cookie ) ) {
                return $cookie;
            }
        }

        $id = wp_generate_uuid4();
        setcookie(
            'ats_vid',
            $id,
            array(
                'expires'  => time() + YEAR_IN_SECONDS,
                'path'     => COOKIEPATH ?: '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            )
        );

        return $id;
    }

    private static function build_context( int $post_id, ?\WP_REST_Request $request = null ): array {
        $voice_id = '';
        if ( $request instanceof \WP_REST_Request ) {
            $voice_id = (string) $request->get_param( 'voice_id' );
        }
        if ( '' === $voice_id ) {
            $voice_id = (string) get_post_meta( $post_id, '_ats_moknah_voice_id', true );
        }
        if ( '' === $voice_id ) {
            $voice_id = (string) get_option( 'ats_moknah_voice_id', 'unknown' );
        }
        $voice_id = self::sanitize_voice_id( $voice_id );

        $ip = self::get_client_ip();
        $visitor_id = self::get_visitor_id();
        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        $accept_language = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';

        return array(
            'voice_id'      => $voice_id,
            'country_code'  => self::detect_country(),
            'device_type'   => self::detect_device( $user_agent ),
            'ip_hash'       => self::make_hash( $ip ),
            'ip_anonymized' => self::anonymize_ip( $ip ),
            'visitor_hash'  => self::make_hash( $visitor_id ),
            'user_agent'    => substr( $user_agent, 0, 255 ),
        );
    }

    private static function is_trackable_post( int $post_id ): bool {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return false;
        }

        // Only track published posts on public post type.
        if ( 'publish' !== get_post_status( $post ) ) {
            return false;
        }

        $post_type_obj = get_post_type_object( $post->post_type );
        if ( ! $post_type_obj || empty( $post_type_obj->public ) ) {
            return false;
        }

        return true;
    }

    private static function persist_event( int $post_id, string $event, int $seconds, array $context ): bool {
        $event = sanitize_key( $event );
        $seconds = max( 0, min( (int) $seconds, AtsMoknahAnalyticsDb::LISTEN_CAP ) );

        if ( ! $post_id || ! self::is_trackable_post( $post_id ) || ! self::is_valid_event( $event ) ) {
            return false;
        }

        global $wpdb;
        AtsMoknahAnalyticsDb::maybe_create_tables();

        // Legacy tables (kept as source of truth for historical post analytics).
        $totals_table = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_TOTALS );
        $daily_table  = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_DAILY );

        // V2 additive tables.
        $dims_table   = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_DAILY_DIMENSIONS );
        $events_table  = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_EVENTS );
        $unique_table  = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_UNIQUE_VISITS );

        $now = current_time( 'mysql' );
        $day = ( new \DateTime( 'now', wp_timezone() ) )->format( 'Y-m-d' );

        $voice_id = self::sanitize_voice_id( (string) ( $context['voice_id'] ?? 'unknown' ) );
        $country_code = self::sanitize_country( (string) ( $context['country_code'] ?? 'ZZ' ) );
        $device_type = sanitize_key( (string) ( $context['device_type'] ?? 'unknown' ) );
        $visitor_hash = preg_replace( '/[^a-f0-9]/i', '', (string) ( $context['visitor_hash'] ?? '' ) );
        $ip_hash = preg_replace( '/[^a-f0-9]/i', '', (string) ( $context['ip_hash'] ?? '' ) );
        $ip_anonymized = sanitize_text_field( (string) ( $context['ip_anonymized'] ?? '0.0.0.0' ) );
        $user_agent = sanitize_text_field( (string) ( $context['user_agent'] ?? '' ) );

        if ( '' === $device_type ) {
            $device_type = 'unknown';
        }
        if ( '' === $visitor_hash ) {
            $visitor_hash = self::make_hash( uniqid( 'ats_moknah_', true ) );
        }
        if ( '' === $ip_hash ) {
            $ip_hash = self::make_hash( '0.0.0.0' );
        }

        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$totals_table} (post_id, impressions, plays, completions, listen_seconds, updated_at)
             VALUES (%d,0,0,0,0,%s)
             ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)",
            $post_id,
            $now
        ) );

        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$daily_table} (post_id, day, impressions, plays, completions, listen_seconds, updated_at)
             VALUES (%d,%s,0,0,0,0,%s)
             ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)",
            $post_id,
            $day,
            $now
        ) );

        $inc_impressions   = ( 'impression' === $event ) ? 1 : 0;
        $inc_plays         = ( 'play' === $event ) ? 1 : 0;
        $inc_completions   = ( 'complete' === $event ) ? 1 : 0;
        $inc_listen_seconds = ( 'listen' === $event ) ? $seconds : 0;

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$totals_table}
             SET impressions = impressions + %d,
                 plays = plays + %d,
                 completions = completions + %d,
                 listen_seconds = listen_seconds + %d,
                 updated_at = %s
             WHERE post_id = %d",
            $inc_impressions,
            $inc_plays,
            $inc_completions,
            $inc_listen_seconds,
            $now,
            $post_id
        ) );

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$daily_table}
             SET impressions = impressions + %d,
                 plays = plays + %d,
                 completions = completions + %d,
                 listen_seconds = listen_seconds + %d,
                 updated_at = %s
             WHERE post_id = %d AND day = %s",
            $inc_impressions,
            $inc_plays,
            $inc_completions,
            $inc_listen_seconds,
            $now,
            $post_id,
            $day
        ) );

        // V2: dimension aggregate row.
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$dims_table}
                (post_id, day, voice_id, country_code, device_type, impressions, plays, completions, listen_seconds, updated_at)
             VALUES (%d,%s,%s,%s,%s,0,0,0,0,%s)
             ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)",
            $post_id,
            $day,
            $voice_id,
            $country_code,
            $device_type,
            $now
        ) );

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$dims_table}
             SET impressions = impressions + %d,
                 plays = plays + %d,
                 completions = completions + %d,
                 listen_seconds = listen_seconds + %d,
                 updated_at = %s
             WHERE post_id = %d AND day = %s AND voice_id = %s AND country_code = %s AND device_type = %s",
            $inc_impressions,
            $inc_plays,
            $inc_completions,
            $inc_listen_seconds,
            $now,
            $post_id,
            $day,
            $voice_id,
            $country_code,
            $device_type
        ) );

        // V2: event fact row.
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$events_table}
                (post_id, day, event, listen_seconds, voice_id, country_code, device_type, visitor_hash, ip_hash, ip_anonymized, user_agent, created_at)
             VALUES (%d,%s,%s,%d,%s,%s,%s,%s,%s,%s,%s,%s)",
            $post_id,
            $day,
            $event,
            $inc_listen_seconds,
            $voice_id,
            $country_code,
            $device_type,
            $visitor_hash,
            $ip_hash,
            $ip_anonymized,
            $user_agent,
            $now
        ) );

        // V2: unique daily visit dedupe.
        $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$unique_table}
                (post_id, day, voice_id, country_code, device_type, visitor_hash, created_at)
             VALUES (%d,%s,%s,%s,%s,%s,%s)",
            $post_id,
            $day,
            $voice_id,
            $country_code,
            $device_type,
            $visitor_hash,
            $now
        ) );

        return true;
    }

    public static function track_event( int $post_id, string $event, int $listen_seconds = 0 ): bool {
        $normalized_event = self::normalize_event( sanitize_key( $event ) );
        return self::persist_event( $post_id, $normalized_event, $listen_seconds, self::build_context( $post_id ) );
    }

    public static function handle_event( \WP_REST_Request $request ): \WP_REST_Response {
        // Low-frequency fallback cleanup in case WP-Cron misses scheduled runs.
        AtsMoknahAnalyticsDb::maybe_run_cleanup_fallback(100);

        if ( self::is_logged_in_request() ) {
            return new \WP_REST_Response( array( 'ok' => true, 'ignored' => 'logged_in' ), 200 );
        }

        if ( ! self::check_rate_limit() ) {
            return new \WP_REST_Response( array( 'error' => 'rate_limited' ), 429 );
        }

        $post_id = (int) $request->get_param( 'post_id' );
        $event   = self::normalize_event( sanitize_key( (string) $request->get_param( 'event' ) ) );
        $seconds = (int) $request->get_param( 'listen_seconds' );
        $seconds = max( 0, min( $seconds, AtsMoknahAnalyticsDb::LISTEN_CAP ) );

        if ( ! $post_id || ! self::is_trackable_post( $post_id ) ) {
            return new \WP_REST_Response( array( 'error' => 'invalid_post' ), 400 );
        }

        if ( ! self::is_valid_event( $event ) ) {
            return new \WP_REST_Response( array( 'error' => 'invalid_event' ), 400 );
        }

        if ( 'carmode' === $event ) {
            global $wpdb;
            AtsMoknahAnalyticsDb::maybe_create_tables();
            $table = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_CARMODE );
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table} (post_id, day, uses, updated_at) VALUES (%d, %s, 1, %s)
                 ON DUPLICATE KEY UPDATE uses = uses + 1, updated_at = VALUES(updated_at)",
                $post_id,
                ( new \DateTime( 'now', wp_timezone() ) )->format( 'Y-m-d' ),
                current_time( 'mysql' )
            ) );
            return new \WP_REST_Response( array( 'ok' => true, 'event' => $event ), 200 );
        }

        if ( 'listen' === $event ) {
            $buckets = (array) $request->get_param( 'buckets' );
            foreach ( $buckets as $bucket ) {
                self::persist_listen_position( $post_id, (float) $bucket, 0.0 );
            }
            if ( $seconds < 1 ) {
                return new \WP_REST_Response( array( 'ok' => true, 'event' => $event ), 200 );
            }
        }

        if ( ! self::persist_event( $post_id, $event, $seconds, self::build_context( $post_id, $request ) ) ) {
            return new \WP_REST_Response( array( 'error' => 'persist_failed' ), 500 );
        }

         return new \WP_REST_Response(
             array(
                 'ok'    => true,
                 'event' => $event,
             ),
             200
         );
     }

     /** Kept for pages still cached with the old tracker (it now sends heard parts with 'listen'). */
     public static function handle_progress( \WP_REST_Request $request ): \WP_REST_Response {
         if ( self::is_logged_in_request() ) {
             return new \WP_REST_Response( array( 'ok' => true, 'ignored' => 'logged_in' ), 200 );
         }
         if ( ! self::check_rate_limit() ) {
             return new \WP_REST_Response( array( 'error' => 'rate_limited' ), 429 );
         }

         $post_id = (int) $request->get_param( 'post_id' );
         $current_time = (float) $request->get_param( 'current_time' );
         $duration = (float) $request->get_param( 'duration' );
         $current_time = max( 0, $current_time );

         if ( ! $post_id || ! self::is_trackable_post( $post_id ) ) {
             return new \WP_REST_Response( array( 'error' => 'invalid_post' ), 400 );
         }

         if ( ! self::persist_listen_position( $post_id, $current_time, $duration ) ) {
             return new \WP_REST_Response( array( 'error' => 'persist_failed' ), 500 );
         }

         return new \WP_REST_Response(
             array(
                 'ok'    => true,
                 'time'  => $current_time,
             ),
             200
         );
     }

     private static function persist_listen_position( int $post_id, float $current_time, float $duration ): bool {
         global $wpdb;
         AtsMoknahAnalyticsDb::maybe_create_tables();

         $heatmap_table = AtsMoknahAnalyticsDb::qt( $wpdb, AtsMoknahAnalyticsDb::TABLE_LISTEN_HEATMAP );
         $now = current_time( 'mysql' );
         $day = ( new \DateTime( 'now', wp_timezone() ) )->format( 'Y-m-d' );

         // Round to nearest bucket
         $bucket_size = AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE;
         $time_bucket = (int) floor( $current_time / $bucket_size ) * $bucket_size;

         $wpdb->query( $wpdb->prepare(
             "INSERT INTO {$heatmap_table}
                 (post_id, day, time_bucket, visitor_count, updated_at)
              VALUES (%d, %s, %d, 1, %s)
              ON DUPLICATE KEY UPDATE
                  visitor_count = visitor_count + 1,
                  updated_at = %s",
             $post_id,
             $day,
             $time_bucket,
             $now,
             $now
         ) );

         return true;
     }
}