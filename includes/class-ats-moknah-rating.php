<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * In-plugin star rating.
 *  - 4–5 stars: thank the user and offer to share on WordPress.org (login link that lands on the review form).
 *  - 1–3 stars: private feedback form sent to Moknah (no login), with the public review option still visible.
 * Shown as a card on ATS Moknah screens (when due) and in the post editor box right after audio is ready.
 */
class Rating
{
    private const OPT_RATING = 'ats_moknah_rating';          // ['stars'=>int,'stage'=>string,'at'=>int,'until'=>int]
    private const OPT_FEEDBACK_LOG = 'ats_moknah_feedback_log';
    private const DEFAULT_FEEDBACK_EMAIL = 'sales@moknah.io';
    private static bool $assetsPrinted = false;

    public static function register(): void
    {
        add_action('wp_ajax_atsmoknah_rate', [self::class, 'ajaxRate']);
        add_action('wp_ajax_atsmoknah_feedback', [self::class, 'ajaxFeedback']);
    }

    /** WordPress.org login that redirects straight to the plugin's "write a review" form. */
    public static function shareUrl(): string
    {
        return 'https://login.wordpress.org/?redirect_to=' . rawurlencode(Notices::REVIEW_URL);
    }

    private static function state(): array
    {
        $s = get_option(self::OPT_RATING, []);
        return is_array($s) ? $s : [];
    }

    public static function hasRated(): bool
    {
        return !empty(self::state()['stars']);
    }

    private static function snoozed(): bool
    {
        $s = self::state();
        return ($s['stage'] ?? '') === 'later' && time() < (int)($s['until'] ?? 0);
    }

    /** Banner on plugin screens: after 5 generated audios or 14 days (decided by Notices). */
    public static function shouldShowBanner(bool $due): bool
    {
        return $due && !self::hasRated() && !self::snoozed() && current_user_can('manage_options');
    }

    /** Post editor: right after a post has audio. */
    public static function shouldShowInEditor(): bool
    {
        return !self::hasRated() && !self::snoozed() && current_user_can('manage_options');
    }

    public static function renderCard(string $context = 'banner'): void
    {
        $compact = $context === 'editor';
        $title = $compact
            ? __('How does this audio sound?', 'ats-moknah-article-to-speech')
            : __('How would you rate ATS Moknah?', 'ats-moknah-article-to-speech');
        $current = wp_get_current_user();
        ?>
        <div class="ats-rate<?php echo $compact ? ' ats-rate--compact' : ' notice'; ?>" data-ats-rate>
            <div class="ats-rate__step" data-step="ask">
                <div class="ats-rate__text">
                    <strong class="ats-rate__title"><?php echo esc_html($title); ?></strong>
                    <?php if (!$compact): ?>
                        <span class="ats-rate__sub"><?php esc_html_e('Tap a star — it takes one second and helps us a lot.', 'ats-moknah-article-to-speech'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="ats-rate__stars" role="radiogroup" aria-label="<?php esc_attr_e('Rating', 'ats-moknah-article-to-speech'); ?>">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <button type="button" class="ats-rate__star" data-stars="<?php echo (int)$i; ?>" role="radio" aria-checked="false"
                                aria-label="<?php echo esc_attr(sprintf(/* translators: %d: number of stars */ _n('%d star', '%d stars', $i, 'ats-moknah-article-to-speech'), $i)); ?>">★</button>
                    <?php endfor; ?>
                </div>
                <button type="button" class="ats-rate__later" data-ats-rate-later><?php esc_html_e('Not now', 'ats-moknah-article-to-speech'); ?></button>
            </div>

            <div class="ats-rate__step" data-step="happy" hidden>
                <div class="ats-rate__text">
                    <strong class="ats-rate__title"><?php esc_html_e('Thank you! Would you share that on WordPress.org?', 'ats-moknah-article-to-speech'); ?></strong>
                    <span class="ats-rate__sub"><?php esc_html_e('It takes about 30 seconds. Sign in to WordPress.org and you land right on the review form.', 'ats-moknah-article-to-speech'); ?></span>
                </div>
                <div class="ats-rate__actions">
                    <a class="ats-rate__btn ats-rate__btn--primary" href="<?php echo esc_url(self::shareUrl()); ?>" target="_blank" rel="noopener" data-ats-rate-shared>
                        <?php esc_html_e('Share on WordPress.org', 'ats-moknah-article-to-speech'); ?>
                    </a>
                    <button type="button" class="ats-rate__later" data-ats-rate-close><?php esc_html_e('Maybe later', 'ats-moknah-article-to-speech'); ?></button>
                </div>
            </div>

            <div class="ats-rate__step ats-rate__step--feedback" data-step="feedback" hidden>
                <div class="ats-rate__text">
                    <strong class="ats-rate__title"><?php esc_html_e('Sorry to hear that. What should we improve?', 'ats-moknah-article-to-speech'); ?></strong>
                    <span class="ats-rate__sub"><?php esc_html_e('Your message goes privately to the Moknah team — no account needed.', 'ats-moknah-article-to-speech'); ?></span>
                </div>
                <textarea class="ats-rate__msg" rows="3" maxlength="2000" placeholder="<?php esc_attr_e('Tell us what went wrong or what is missing…', 'ats-moknah-article-to-speech'); ?>"></textarea>
                <label class="ats-rate__reply">
                    <input type="checkbox" class="ats-rate__reply-ok" checked>
                    <span><?php
                    /* translators: %s: the current user's email address */
                    printf(esc_html__('Moknah may reply to %s', 'ats-moknah-article-to-speech'), '<b>' . esc_html($current->user_email) . '</b>');
                    ?></span>
                </label>
                <div class="ats-rate__actions">
                    <button type="button" class="ats-rate__btn ats-rate__btn--primary" data-ats-rate-send><?php esc_html_e('Send feedback', 'ats-moknah-article-to-speech'); ?></button>
                    <a class="ats-rate__public" href="<?php echo esc_url(self::shareUrl()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Or post a public review on WordPress.org', 'ats-moknah-article-to-speech'); ?></a>
                </div>
            </div>

            <div class="ats-rate__step" data-step="done" hidden>
                <div class="ats-rate__text">
                    <strong class="ats-rate__title"><?php esc_html_e('Thank you — we read every message.', 'ats-moknah-article-to-speech'); ?></strong>
                </div>
            </div>
        </div>
        <?php
        self::printAssets();
    }

    // ------------------------------------------------------------------ AJAX

    private static function verify(): void
    {
        check_ajax_referer('atsmoknah_rating', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error([], 403);
        }
    }

    public static function ajaxRate(): void
    {
        self::verify();
        $action = isset($_POST['what']) ? sanitize_key(wp_unslash($_POST['what'])) : 'rate';
        $state = self::state();

        if ($action === 'later') {
            update_option(self::OPT_RATING, ['stage' => 'later', 'until' => time() + 30 * DAY_IN_SECONDS], false);
            wp_send_json_success();
        }
        if ($action === 'shared') {
            $state['stage'] = 'shared';
            update_option(self::OPT_RATING, $state, false);
            wp_send_json_success();
        }

        $stars = isset($_POST['stars']) ? max(1, min(5, absint($_POST['stars']))) : 0;
        if (!$stars) {
            wp_send_json_error([], 400);
        }
        update_option(self::OPT_RATING, ['stars' => $stars, 'stage' => 'rated', 'at' => time()], false);
        wp_send_json_success(['stars' => $stars]);
    }

    public static function ajaxFeedback(): void
    {
        self::verify();
        $stars = isset($_POST['stars']) ? max(1, min(5, absint($_POST['stars']))) : 0;
        $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
        $message = mb_substr(trim($message), 0, 2000);
        $reply_ok = !empty($_POST['reply']);
        if ($message === '') {
            wp_send_json_error(['message' => __('Please write a short message.', 'ats-moknah-article-to-speech')], 400);
        }

        $user = wp_get_current_user();
        $site = home_url('/');
        $lines = [
            'Rating: ' . $stars . '/5',
            'Site: ' . $site,
            'Plugin: ATS Moknah ' . ATS_MOKNAH_VERSION,
            'WordPress: ' . get_bloginfo('version') . ' · PHP ' . PHP_VERSION,
            'Locale: ' . get_user_locale(),
            'Reply to: ' . ($reply_ok ? $user->user_email : '(user did not allow a reply)'),
            '',
            $message,
        ];
        $to = (string)apply_filters('ats_moknah_feedback_email', self::DEFAULT_FEEDBACK_EMAIL);
        $headers = $reply_ok && is_email($user->user_email) ? ['Reply-To: ' . $user->user_email] : [];
        $sent = wp_mail($to, sprintf('[ATS Moknah feedback] %d★ – %s', $stars, wp_parse_url($site, PHP_URL_HOST)), implode("\n", $lines), $headers);

        // Keep a local copy (last 20) in case the site cannot send email.
        $log = get_option(self::OPT_FEEDBACK_LOG, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, ['at' => time(), 'stars' => $stars, 'message' => $message, 'sent' => (bool)$sent]);
        update_option(self::OPT_FEEDBACK_LOG, array_slice($log, 0, 20), false);

        $state = self::state();
        $state['stage'] = 'feedback';
        update_option(self::OPT_RATING, $state, false);
        wp_send_json_success(['sent' => (bool)$sent]);
    }

    // ---------------------------------------------------------------- Assets

    private static function printAssets(): void
    {
        if (self::$assetsPrinted) return;
        self::$assetsPrinted = true;
        $nonce = wp_create_nonce('atsmoknah_rating');
        ?>
        <style>
            .ats-rate{position:relative;margin:16px 0;padding:18px 22px;border:0;border-radius:14px;color:#fff;
                background:radial-gradient(120% 160% at 0% 0%,#3b2f8f 0%,#1b1f3b 55%,#141729 100%);box-shadow:0 12px 32px -18px rgba(20,16,70,.8)}
            .ats-rate.notice{border-left:0;margin:16px 0 18px}
            .ats-rate__step{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
            .ats-rate__step[hidden]{display:none}
            .ats-rate__text{flex:1;min-width:220px;display:flex;flex-direction:column;gap:3px}
            .ats-rate__title{font-size:16px;line-height:1.35;color:#fff}
            .ats-rate__sub{font-size:13px;color:rgba(255,255,255,.72)}
            .ats-rate__stars{display:flex;gap:4px;direction:ltr}
            .ats-rate__star{all:unset;cursor:pointer;font-size:34px;line-height:1;color:rgba(255,255,255,.28);transition:transform .12s,color .12s;padding:2px}
            .ats-rate__star:focus-visible{outline:2px solid #ffcd3c;border-radius:6px}
            .ats-rate__stars:hover .ats-rate__star{color:#ffcd3c}
            .ats-rate__stars .ats-rate__star:hover~.ats-rate__star{color:rgba(255,255,255,.28)}
            .ats-rate__star:hover{transform:scale(1.18)}
            .ats-rate__star.is-on{color:#ffcd3c}
            .ats-rate__later{all:unset;cursor:pointer;font-size:12px;color:rgba(255,255,255,.6);text-decoration:underline;text-underline-offset:2px}
            .ats-rate__later:hover{color:#fff}
            .ats-rate__actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
            .ats-rate__btn{display:inline-flex;align-items:center;min-height:38px;padding:0 18px;border-radius:999px;border:0;cursor:pointer;font-weight:600;font-size:13px;text-decoration:none}
            .ats-rate__btn--primary{background:#ffcd3c;color:#1b1f3b}
            .ats-rate__btn--primary:hover,.ats-rate__btn--primary:focus{background:#ffd95f;color:#1b1f3b}
            .ats-rate__btn[disabled]{opacity:.6;cursor:default}
            .ats-rate__step--feedback{flex-direction:column;align-items:stretch;gap:10px}
            .ats-rate__msg{width:100%;border-radius:8px;border:0;padding:10px 12px;font:13px/1.5 inherit;font-family:inherit;color:#1d2327}
            .ats-rate__reply{font-size:12px;color:rgba(255,255,255,.8);display:flex;gap:6px;align-items:flex-start;line-height:1.5}.ats-rate__reply b{word-break:break-all;color:#fff}.ats-rate__reply input{margin-top:2px}
            .ats-rate__public{font-size:12px;color:rgba(255,255,255,.75)}
            .ats-rate__public:hover{color:#fff}
            /* compact (post editor) */
            .ats-rate--compact{margin:0;padding:14px 16px;border-radius:0;box-shadow:none}
            .ats-rate--compact .ats-rate__step{gap:10px}
            .ats-rate--compact .ats-rate__text{min-width:0;flex-basis:100%}
            .ats-rate--compact .ats-rate__title{font-size:13px}
            .ats-rate--compact .ats-rate__sub{font-size:12px}
            .ats-rate--compact .ats-rate__star{font-size:28px}
            .ats-rate--compact .ats-rate__btn{min-height:34px;padding:0 14px;font-size:12px}
        </style>
        <script>
            (function () {
                var AJAX = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, NONCE = <?php echo wp_json_encode($nonce); ?>;
                function post(data) {
                    data.nonce = NONCE;
                    return fetch(AJAX, {method: 'POST', credentials: 'same-origin', body: new URLSearchParams(data)}).then(function (r) { return r.json(); }).catch(function () { return {}; });
                }
                function show(card, step) {
                    card.querySelectorAll('.ats-rate__step').forEach(function (s) { s.hidden = s.getAttribute('data-step') !== step; });
                }
                function hideAll() {
                    document.querySelectorAll('[data-ats-rate]').forEach(function (c) { c.style.display = 'none'; });
                }
                document.addEventListener('click', function (e) {
                    var card = e.target.closest('[data-ats-rate]');
                    if (!card) return;
                    var star = e.target.closest('.ats-rate__star');
                    if (star) {
                        var n = parseInt(star.getAttribute('data-stars'), 10);
                        card.dataset.stars = n;
                        card.querySelectorAll('.ats-rate__star').forEach(function (s, i) { s.classList.toggle('is-on', i < n); s.setAttribute('aria-checked', i === n - 1 ? 'true' : 'false'); });
                        post({action: 'atsmoknah_rate', what: 'rate', stars: n});
                        // Other cards on the page (e.g. banner + editor box) are no longer needed.
                        document.querySelectorAll('[data-ats-rate]').forEach(function (c) { if (c !== card) c.style.display = 'none'; });
                        setTimeout(function () { show(card, n >= 4 ? 'happy' : 'feedback'); var t = card.querySelector('.ats-rate__msg'); if (n < 4 && t) t.focus(); }, 250);
                        return;
                    }
                    if (e.target.closest('[data-ats-rate-later]')) { post({action: 'atsmoknah_rate', what: 'later'}); hideAll(); return; }
                    if (e.target.closest('[data-ats-rate-close]')) { card.style.display = 'none'; return; }
                    if (e.target.closest('[data-ats-rate-shared]')) { post({action: 'atsmoknah_rate', what: 'shared'}); setTimeout(function () { show(card, 'done'); }, 300); return; }
                    var send = e.target.closest('[data-ats-rate-send]');
                    if (send) {
                        var msg = card.querySelector('.ats-rate__msg');
                        if (!msg.value.trim()) { msg.focus(); return; }
                        send.disabled = true;
                        post({action: 'atsmoknah_feedback', stars: card.dataset.stars || 0, message: msg.value, reply: card.querySelector('.ats-rate__reply-ok').checked ? 1 : ''})
                            .then(function () { show(card, 'done'); });
                    }
                });
            })();
        </script>
        <?php
    }
}
