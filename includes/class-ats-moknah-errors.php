<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * A generation problem with a stable code. The code selects the wording shown
 * to the editor (Errors::describe); $details is the raw technical text, shown
 * only under "Technical details".
 */
class GenerationException extends \Exception
{
    private string $errorCode;
    private string $details;

    public function __construct(string $errorCode, string $details = '')
    {
        $this->errorCode = $errorCode;
        $this->details = $details;
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        parent::__construct(Errors::describe($errorCode)['message']);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getDetails(): string
    {
        return $this->details;
    }
}

/**
 * One catalogue for every generation error: what happened (title), what to do
 * next (message) and, where it helps, a link that does it (action).
 */
class Errors
{
    public const CODE_META = '_ats_moknah_error_code';
    public const SUPPORT_EMAIL = 'api@moknah.io';
    private const TOP_UP_URL = 'https://moknah.io/';

    /**
     * @return array<string, array{0:string, 1:string, 2:string}> code => [title, message, action key]
     */
    private static function catalog(): array
    {
        return [
            // Before the request is sent
            'session_expired' => [
                __('Session expired', 'ats-moknah-article-to-speech'),
                __('Your editing session has expired. Reload the page and try again.', 'ats-moknah-article-to-speech'), ''],
            'post_not_found' => [
                __('Post not found', 'ats-moknah-article-to-speech'),
                __('This post could not be found. It may have been deleted. Reload the page and try again.', 'ats-moknah-article-to-speech'), ''],
            'permission_denied' => [
                __('Permission required', 'ats-moknah-article-to-speech'),
                __('Your account is not allowed to generate audio for this post. Ask an administrator for access.', 'ats-moknah-article-to-speech'), ''],
            'post_type_disabled' => [
                __('Not enabled for this content type', 'ats-moknah-article-to-speech'),
                __('Article to Speech is turned off for this post type. Enable it in the plugin settings.', 'ats-moknah-article-to-speech'), 'settings'],
            'not_enabled' => [
                __('Text-to-Speech is turned off', 'ats-moknah-article-to-speech'),
                __('Turn on “Enable Text-to-Speech” for this post, then generate again.', 'ats-moknah-article-to-speech'), ''],
            'language_required' => [
                __('Select a language', 'ats-moknah-article-to-speech'),
                __('Choose the language this article is written in, then generate again.', 'ats-moknah-article-to-speech'), ''],
            'language_invalid' => [
                __('Language not available', 'ats-moknah-article-to-speech'),
                __('The selected language is not in the supported list. Choose another language and try again.', 'ats-moknah-article-to-speech'), ''],
            'voice_required' => [
                __('Select a voice', 'ats-moknah-article-to-speech'),
                __('Choose a voice for this post, or set a default voice in the plugin settings.', 'ats-moknah-article-to-speech'), 'settings'],
            'voices_unavailable' => [
                __('Voices could not be loaded', 'ats-moknah-article-to-speech'),
                __('The voice list could not be retrieved from Moknah. Check your API key in the plugin settings, then reload this page.', 'ats-moknah-article-to-speech'), 'settings'],
            'api_key_missing' => [
                __('API key required', 'ats-moknah-article-to-speech'),
                __('Add your Moknah API key in the plugin settings to generate audio.', 'ats-moknah-article-to-speech'), 'settings'],
            'content_empty' => [
                __('No content to convert', 'ats-moknah-article-to-speech'),
                __('This post has no readable text yet. Add your content, save the post, then generate again.', 'ats-moknah-article-to-speech'), ''],
            'content_too_short' => [
                __('Content too short', 'ats-moknah-article-to-speech'),
                __('Add at least 50 characters of text, save the post, then generate again.', 'ats-moknah-article-to-speech'), ''],
            'already_processing' => [
                __('Generation in progress', 'ats-moknah-article-to-speech'),
                __('Audio for this post is already being generated. Please wait for it to finish before trying again.', 'ats-moknah-article-to-speech'), ''],

            // Answers from the Moknah API
            'auth_failed' => [
                __('API key not accepted', 'ats-moknah-article-to-speech'),
                __('Moknah did not recognize the API key saved in the plugin settings. Check the key and try again.', 'ats-moknah-article-to-speech'), 'settings'],
            'service_not_enabled' => [
                __('Article to Speech is not active on this key', 'ats-moknah-article-to-speech'),
                __('This API key does not include the Article to Speech service. Contact Moknah to activate it.', 'ats-moknah-article-to-speech'), 'support'],
            'voice_unavailable' => [
                __('Voice not available', 'ats-moknah-article-to-speech'),
                __('The selected voice cannot be used with your API key. Choose another voice and try again.', 'ats-moknah-article-to-speech'), ''],
            'language_rejected' => [
                __('Language not accepted', 'ats-moknah-article-to-speech'),
                __('Moknah could not use the selected language for this request. Choose the language the article is written in and try again.', 'ats-moknah-article-to-speech'), ''],
            'content_rejected' => [
                __('Content not accepted', 'ats-moknah-article-to-speech'),
                __('This article could not be processed under Moknah’s content policy. Review the text and try again, or contact support if you believe this is a mistake.', 'ats-moknah-article-to-speech'), 'support'],
            'insufficient_credits' => [
                __('Insufficient credits', 'ats-moknah-article-to-speech'),
                __('Your Moknah balance does not cover this article. Add credits, then generate again.', 'ats-moknah-article-to-speech'), 'topup'],
            'trial_limit' => [
                __('Trial limit reached', 'ats-moknah-article-to-speech'),
                __('Your trial allowance has been used. Contact Moknah to continue generating audio.', 'ats-moknah-article-to-speech'), 'support'],
            'account_suspended' => [
                __('Account inactive', 'ats-moknah-article-to-speech'),
                __('Your Moknah account is suspended or inactive. Contact Moknah to restore access.', 'ats-moknah-article-to-speech'), 'support'],
            'rate_limited' => [
                __('Too many requests', 'ats-moknah-article-to-speech'),
                __('Moknah received too many requests from this site in a short time. Wait a minute, then try again.', 'ats-moknah-article-to-speech'), ''],
            'request_rejected' => [
                __('Request not accepted', 'ats-moknah-article-to-speech'),
                __('Moknah could not accept this request. Check the language and voice, then try again. If the problem continues, contact support with the technical details below.', 'ats-moknah-article-to-speech'), 'support'],
            'service_error' => [
                __('Moknah could not process the request', 'ats-moknah-article-to-speech'),
                __('A temporary problem occurred on the Moknah service and no audio was created. Please try again in a few minutes.', 'ats-moknah-article-to-speech'), ''],
            'refund_failed' => [
                __('Generation failed — refund pending', 'ats-moknah-article-to-speech'),
                __('The request failed and the credits charged could not be returned automatically. Contact Moknah support and include the technical details below.', 'ats-moknah-article-to-speech'), 'support'],

            // Transport and delivery
            'connection_failed' => [
                __('Unable to reach Moknah', 'ats-moknah-article-to-speech'),
                __('Your site could not connect to the Moknah service. Check that the server allows outgoing HTTPS connections, then try again.', 'ats-moknah-article-to-speech'), ''],
            'request_timeout' => [
                __('Request timed out', 'ats-moknah-article-to-speech'),
                __('Moknah did not respond in time. This is usually temporary — please try again.', 'ats-moknah-article-to-speech'), ''],
            'generation_timeout' => [
                __('Generation timed out', 'ats-moknah-article-to-speech'),
                __('The audio was not delivered within 5 minutes. This is usually temporary — please try again.', 'ats-moknah-article-to-speech'), ''],
            'generation_failed' => [
                __('Audio could not be generated', 'ats-moknah-article-to-speech'),
                __('Moknah was unable to generate audio for this article. Credits charged for this request are refunded automatically. Please try again.', 'ats-moknah-article-to-speech'), ''],
            'callback_failed' => [
                __('Audio could not be delivered', 'ats-moknah-article-to-speech'),
                __('The audio was generated but your site could not receive it. Check the Callback URL in the plugin settings.', 'ats-moknah-article-to-speech'), 'settings'],

            // Raised in the browser (admin.js)
            'site_error' => [
                __('Your site could not complete the request', 'ats-moknah-article-to-speech'),
                __('WordPress returned an error while starting the generation. Try again; if the problem continues, check the site’s error log.', 'ats-moknah-article-to-speech'), ''],
            'offline' => [
                __('No connection', 'ats-moknah-article-to-speech'),
                __('Your browser could not reach the site. Check your internet connection and try again.', 'ats-moknah-article-to-speech'), ''],

            'unknown' => [
                __('Audio generation failed', 'ats-moknah-article-to-speech'),
                __('Something went wrong while generating the audio. Try again; if the problem continues, contact Moknah support and include the technical details below.', 'ats-moknah-article-to-speech'), 'support'],
        ];
    }

    /**
     * @return array{code:string, title:string, message:string, details:string, action:string, action_url:string}
     */
    public static function describe(string $code, string $details = ''): array
    {
        $catalog = self::catalog();
        if (!isset($catalog[$code])) {
            $code = 'unknown';
        }
        [$title, $message, $action_key] = $catalog[$code];

        $action = '';
        $action_url = '';
        if ($action_key === 'settings') {
            $action = __('Open settings', 'ats-moknah-article-to-speech');
            $action_url = admin_url('admin.php?page=ats-moknah-article-to-speech');
        } elseif ($action_key === 'topup') {
            $action = __('Add credits', 'ats-moknah-article-to-speech');
            $action_url = self::TOP_UP_URL;
        } elseif ($action_key === 'support') {
            $action = __('Contact support', 'ats-moknah-article-to-speech');
            $action_url = 'mailto:' . self::SUPPORT_EMAIL;
        }

        return [
            'code' => $code,
            'title' => $title,
            'message' => $message,
            'details' => self::cleanDetails($details),
            'action' => $action,
            'action_url' => $action_url,
        ];
    }

    /** Every entry, for admin.js (errors raised in the browser use the same wording). */
    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::catalog()) as $code) {
            $out[$code] = self::describe($code);
        }
        return $out;
    }

    private static function cleanDetails(string $details): string
    {
        $details = trim(sanitize_text_field($details));
        return function_exists('mb_substr') ? mb_substr($details, 0, 500) : substr($details, 0, 500);
    }

    /**
     * Turn a failed Moknah API answer into a GenerationException.
     *
     * @param int    $status   HTTP status (0 when there was no response)
     * @param string $body     Response body: {"code": "...", "error": "..."} or plain text
     * @param string $fallback Transport error text, used when the body says nothing
     */
    public static function fromApiResponse(int $status, string $body, string $fallback = ''): GenerationException
    {
        $data = json_decode($body, true);
        $api_code = is_array($data) ? strtoupper((string)($data['code'] ?? '')) : '';
        $api_message = is_array($data)
            ? (string)($data['error'] ?? $data['message'] ?? '')
            : wp_strip_all_tags($body);
        $text = strtolower($api_message);

        switch ($api_code) {
            case 'AUTH_FAILED':
                $code = str_contains($text, 'does not have access') ? 'service_not_enabled' : 'auth_failed';
                break;
            case 'VALIDATION_ERROR':
                if (str_contains($text, 'postdata.language')) {
                    $code = 'language_rejected';
                } elseif (str_contains($text, 'too short')) {
                    $code = 'content_too_short';
                } elseif (str_contains($text, 'text is required')) {
                    $code = 'content_empty';
                } elseif (str_contains($text, 'postdata.voiceid')) {
                    $code = 'voice_unavailable';
                } else {
                    $code = 'request_rejected';
                }
                break;
            case 'INVALID_VOICE_ID':
            case 'UNSUPPORTED_VOICE':
                $code = 'voice_unavailable';
                break;
            case 'CONTENT_REJECTED':
                $code = 'content_rejected';
                break;
            case 'ALREADY_PROCESSING':
                $code = 'already_processing';
                break;
            case 'PROCESSING_ERROR':
                $code = (str_contains($text, 'credit deduction failed') || str_contains($text, 'sufficient credits'))
                    ? 'insufficient_credits'
                    : 'service_error';
                break;
            case 'REFUND_FAILED':
                $code = 'refund_failed';
                break;
            case 'TRIAL_LIMIT_EXCEEDED':
                $code = 'trial_limit';
                break;
            case 'ACCESS_SUSPENDED':
                $code = 'account_suspended';
                break;
            case 'RATE_LIMIT':
                $code = 'rate_limited';
                break;
            case 'TIMEOUT':
                $code = 'request_timeout';
                break;
            case 'CONNECTION_ERROR':
                $code = 'connection_failed';
                break;
            default:
                if ($status === 429) {
                    $code = 'rate_limited';
                } elseif ($status === 401 || $status === 403) {
                    $code = 'auth_failed';
                } elseif ($status === 402) {
                    $code = 'insufficient_credits';
                } elseif ($status >= 500) {
                    $code = 'service_error';
                } elseif ($status === 0) {
                    $code = self::isTimeoutText($fallback) ? 'request_timeout' : 'connection_failed';
                } else {
                    $code = 'unknown';
                }
        }

        $parts = [];
        if ($api_code !== '') {
            $parts[] = $api_code;
        }
        if ($status > 0) {
            $parts[] = 'HTTP ' . $status;
        }
        $head = implode(' · ', $parts);
        $tail = $api_message !== '' ? $api_message : $fallback;
        $details = trim($head . ($head !== '' && $tail !== '' ? ': ' : '') . $tail);

        return new GenerationException($code, $details);
    }

    public static function isTimeoutText(string $text): bool
    {
        $text = strtolower($text);
        return str_contains($text, 'timed out') || str_contains($text, 'timeout') || str_contains($text, 'curl error 28');
    }

    /** Record a failed generation on the post. The previous audio, if any, is left in place. */
    public static function markFailed(int $post_id, string $code, string $details = ''): void
    {
        $described = self::describe($code, $details);
        update_post_meta($post_id, '_ats_moknah_status', 'failed');
        update_post_meta($post_id, self::CODE_META, $described['code']);
        update_post_meta($post_id, '_ats_moknah_status_details', $described['details']);
        update_post_meta($post_id, '_ats_moknah_failed_at', current_time('mysql'));
    }

    public static function clear(int $post_id): void
    {
        delete_post_meta($post_id, self::CODE_META);
    }

    /** The error to show for a post whose status is "failed". */
    public static function forPost(int $post_id): array
    {
        $code = (string)get_post_meta($post_id, self::CODE_META, true);
        $details = (string)get_post_meta($post_id, '_ats_moknah_status_details', true);
        if ($code === '') {
            // Failed before error codes were stored: recognise the old free-text message.
            $code = self::codeFromLegacyText($details);
        }
        return self::describe($code, $details);
    }

    private static function codeFromLegacyText(string $raw): string
    {
        $r = strtolower($raw);
        $map = [
            'insufficient_credits' => ['credit', 'balance', 'insufficient', 'quota', '402'],
            'trial_limit' => ['trial limit'],
            'account_suspended' => ['suspended', 'inactive'],
            'auth_failed' => ['api key', 'apikey', 'unauthor', 'forbidden', 'invalid key', 'authentication', '401', '403'],
            'voice_unavailable' => ['voice'],
            'generation_timeout' => ['processing timeout'],
            'request_timeout' => ['timeout', 'timed out', 'took too long'],
            'connection_failed' => ['curl', 'could not resolve', 'connection', 'network', 'unreachable', 'ssl'],
            'content_too_short' => ['too short'],
            'content_empty' => ['empty', 'no content'],
            'already_processing' => ['already', 'in progress', 'queued'],
            'rate_limited' => ['too many requests', '429'],
            'callback_failed' => ['callback'],
        ];
        foreach ($map as $code => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($r, $needle)) {
                    return $code;
                }
            }
        }
        return 'unknown';
    }
}
