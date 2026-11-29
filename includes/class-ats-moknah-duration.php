<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * Audio length of a post, known before the reader presses play.
 *
 * Moknah's callback does not send a duration, and Safari on iPhone does not
 * load the audio's metadata until the reader taps, so the player would show
 * "0:00 / 0:00". The length is read once from the subtitle (SRT) file — its
 * last cue ends where the audio ends — and stored on the post.
 */
class Duration
{
    public const META_KEY = '_ats_moknah_audio_duration';
    private const CHECKED_META = '_ats_moknah_duration_checked';
    private const CRON_HOOK = 'ats_moknah_compute_duration';
    private const RETRY_AFTER = DAY_IN_SECONDS;

    public static function register(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'compute']);
    }

    /** Stored length in seconds, or 0 when not known (yet). */
    public static function seconds(int $post_id): float
    {
        $value = get_post_meta($post_id, self::META_KEY, true);
        return is_numeric($value) && (float)$value > 0 ? (float)$value : 0.0;
    }

    /**
     * Length for the player. When it is not known yet, a background job reads it
     * from the SRT file, so the page itself never waits on a download.
     */
    public static function forPlayer(int $post_id): float
    {
        $seconds = self::seconds($post_id);
        if ($seconds <= 0) {
            self::schedule($post_id);
        }
        return $seconds;
    }

    /** New audio arrived: forget the old length and read the new one. */
    public static function reset(int $post_id): void
    {
        delete_post_meta($post_id, self::META_KEY);
        delete_post_meta($post_id, self::CHECKED_META);
        self::schedule($post_id, true);
    }

    private static function schedule(int $post_id, bool $force = false): void
    {
        if (get_post_meta($post_id, '_ats_moknah_srt_url', true) === '') {
            return;
        }
        $checked = (int)get_post_meta($post_id, self::CHECKED_META, true);
        if (!$force && $checked && (time() - $checked) < self::RETRY_AFTER) {
            return;
        }
        if (!wp_next_scheduled(self::CRON_HOOK, [$post_id])) {
            wp_schedule_single_event(time(), self::CRON_HOOK, [$post_id]);
        }
    }

    /** Cron job: download the SRT file and store the end of its last cue. */
    public static function compute($post_id): void
    {
        $post_id = (int)$post_id;
        $srt_url = (string)get_post_meta($post_id, '_ats_moknah_srt_url', true);
        update_post_meta($post_id, self::CHECKED_META, time());
        if ($srt_url === '' || !wp_http_validate_url($srt_url)) {
            return;
        }

        $response = wp_safe_remote_get($srt_url, ['timeout' => 10, 'limit_response_size' => 5 * MB_IN_BYTES]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return;
        }

        $seconds = self::fromSrt((string)wp_remote_retrieve_body($response));
        if ($seconds > 0) {
            update_post_meta($post_id, self::META_KEY, $seconds);
        }
    }

    /** End time of the last cue in seconds (to the hundredth); 0 if none is found. */
    public static function fromSrt(string $srt): float
    {
        if (!preg_match_all('/-->\s*(\d{1,2}):(\d{2}):(\d{2})[,.](\d{1,3})/', $srt, $m, PREG_SET_ORDER)) {
            return 0;
        }
        $max = 0.0;
        foreach ($m as $cue) {
            $end = (int)$cue[1] * 3600 + (int)$cue[2] * 60 + (int)$cue[3] + ((int)str_pad($cue[4], 3, '0')) / 1000;
            $max = max($max, $end);
        }
        return round($max, 2);
    }

    /** 252.7 -> "4:12", the player's own time format (whole seconds, rounded down like the player). */
    public static function clock(float $seconds): string
    {
        $whole = (int)floor($seconds);
        return sprintf('%d:%02d', intdiv($whole, 60), $whole % 60);
    }

    /** Whole minutes for "· 4 min", never less than 1. */
    public static function minutes(float $seconds): int
    {
        return max(1, (int)round($seconds / 60));
    }
}
