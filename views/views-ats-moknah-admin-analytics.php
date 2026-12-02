<?php
/**
 * Admin analytics view (Overview tab).
 *
 * Expected vars: $rows, $totals, $total_rows, $total_pages, $paged,
 * $search, $range, $from, $to, $tot_play_rate, $tot_completion_rate,
 * $group_by, $group_title, $total_unique_visits, $show_segment_unique_visitors, $carmode
 */
if (!defined('ABSPATH')) exit;
$export_action = admin_url('admin-post.php', is_ssl() ? 'https' : 'http');

$impressions = (int)$totals->impressions;
$plays = (int)$totals->plays;
$completions = (int)$totals->completions;
$pct = static function (float $value): string {
    return number_format_i18n($value, 1) . '%';
};
$bar = static function (float $value): string {
    return 'width:' . max(0, min(100, round($value, 1))) . '%';
};
$icon = static function (string $paths): string {
    return '<span class="ats-an-kpi__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false">' . $paths . '</svg></span>';
};
$groups = [
    'post' => __('Post', 'ats-moknah-article-to-speech'),
    'voice' => __('Voice', 'ats-moknah-article-to-speech'),
    'country' => __('Country', 'ats-moknah-article-to-speech'),
    'device' => __('Device', 'ats-moknah-article-to-speech'),
];
$cols = $show_segment_unique_visitors ? 8 : 7;
?>
<div class="wrap ats-analytics-wrap ats-s ats-an">

    <?php AtsMoknahAnalyticsAdmin::render_header(
        'overview',
        __('Audio Analytics', 'ats-moknah-article-to-speech'),
        __('Analyze listening by post, voice, country, and device.', 'ats-moknah-article-to-speech'),
        [AtsMoknahAnalyticsAdmin::period_label($range, $from, $to)]
    ); ?>

    <div class="ats-an-top">
        <div class="ats-kpi-grid ats-an-kpis" role="group"
             aria-label="<?php esc_attr_e('Key performance indicators', 'ats-moknah-article-to-speech'); ?>">
            <div class="ats-kpi-card ats-an-kpi is-main">
                <?php echo $icon('<path d="M8 5.5v13l10-6.5z"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Plays', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n($plays)); ?></div>
            </div>
            <div class="ats-kpi-card ats-an-kpi is-main">
                <?php echo $icon('<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Total Listen Time', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html(AtsMoknahAnalyticsAdmin::format_listen_time((float)$totals->listen_seconds)); ?></div>
            </div>
            <div class="ats-kpi-card ats-an-kpi is-main">
                <?php echo $icon('<path d="M4 18 9.5 12l3.5 3.5L20 8"/><path d="M15 8h5v5"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Play Rate', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html($pct((float)$tot_play_rate)); ?></div>
                <div class="ats-an-meter" aria-hidden="true"><span style="<?php echo esc_attr($bar((float)$tot_play_rate)); ?>"></span></div>
            </div>
            <div class="ats-kpi-card ats-an-kpi is-main">
                <?php echo $icon('<circle cx="12" cy="12" r="8.5"/><path d="m8.5 12.2 2.4 2.4 4.8-5"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Completion Rate', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html($pct((float)$tot_completion_rate)); ?></div>
                <div class="ats-an-meter is-green" aria-hidden="true"><span style="<?php echo esc_attr($bar((float)$tot_completion_rate)); ?>"></span></div>
            </div>
            <div class="ats-kpi-card ats-an-kpi">
                <?php echo $icon('<circle cx="12" cy="8.5" r="3.5"/><path d="M5 19.5c.8-3.4 3.6-5.5 7-5.5s6.2 2.1 7 5.5"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Unique Visitors', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n((int)$total_unique_visits)); ?></div>
            </div>
            <div class="ats-kpi-card ats-an-kpi">
                <?php echo $icon('<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Impressions', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n($impressions)); ?></div>
            </div>
            <div class="ats-kpi-card ats-an-kpi">
                <?php echo $icon('<path d="M3.5 17v-4l2-6h13l2 6v4z"/><path d="M3.5 13h17"/><path d="M6 17v2m12-2v2"/>'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <div class="ats-kpi-title"><?php esc_html_e('Car Mode Uses', 'ats-moknah-article-to-speech'); ?></div>
                <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n((int)($carmode['uses'] ?? 0))); ?></div>
                <div class="ats-kpi-note"><?php
                    if (empty($carmode['since'])) {
                        esc_html_e('No car mode use yet', 'ats-moknah-article-to-speech');
                    } elseif (empty($carmode['all_time'])) {
                        esc_html_e('In the selected period', 'ats-moknah-article-to-speech');
                    } else {
                        /* translators: %s: date of the first car mode use */
                        printf(esc_html__('Since first use on %s (all time)', 'ats-moknah-article-to-speech'), esc_html(date_i18n(get_option('date_format'), strtotime($carmode['since']))));
                    }
                ?></div>
            </div>
        </div>

        <section class="ats-an-funnel" aria-labelledby="ats-an-funnel-title">
            <h2 id="ats-an-funnel-title"><?php esc_html_e('Listening funnel', 'ats-moknah-article-to-speech'); ?></h2>
            <?php
            $steps = [
                [__('Saw the player', 'ats-moknah-article-to-speech'), $impressions, $impressions > 0 ? 100.0 : 0.0, ''],
                [__('Pressed play', 'ats-moknah-article-to-speech'), $plays, $impressions > 0 ? $plays * 100 / $impressions : 0.0, $pct((float)$tot_play_rate)],
                [__('Listened to the end', 'ats-moknah-article-to-speech'), $completions, $impressions > 0 ? $completions * 100 / $impressions : 0.0, $pct((float)$tot_completion_rate)],
            ];
            foreach ($steps as $i => [$label, $count, $width, $rate]): ?>
                <div class="ats-an-step ats-an-step--<?php echo (int)$i; ?>">
                    <div class="ats-an-step__head">
                        <span class="ats-an-step__label"><?php echo esc_html($label); ?></span>
                        <span class="ats-an-step__count"><?php echo esc_html(number_format_i18n($count)); ?>
                            <?php if ($rate !== ''): ?><span class="ats-an-step__rate"><?php echo esc_html($rate); ?></span><?php endif; ?>
                        </span>
                    </div>
                    <div class="ats-an-step__bar" aria-hidden="true"><span style="<?php echo esc_attr($bar((float)$width)); ?>"></span></div>
                </div>
            <?php endforeach; ?>
            <p class="ats-an-funnel__note"><?php esc_html_e('Percentages show how many readers moved on from the step before.', 'ats-moknah-article-to-speech'); ?></p>
        </section>
    </div>

    <div class="ats-data-container">
        <div class="ats-filter-bar">
            <form method="get" action="" class="ats-filter-form" id="ats-filter-form">
                <input type="hidden" name="page" value="ats-moknah-analytics">

                <div class="ats-filter-main-row">
                    <div class="ats-control ats-an-group">
                        <span class="ats-control-label" id="ats-group-label"><?php esc_html_e('Group By', 'ats-moknah-article-to-speech'); ?></span>
                        <?php /* The clicked button's value comes after this one in the request, so it wins. */ ?>
                        <input type="hidden" name="group_by" value="<?php echo esc_attr($group_by); ?>">
                        <div class="ats-an-seg" role="group" aria-labelledby="ats-group-label">
                            <?php foreach ($groups as $key => $label): ?>
                                <button type="submit" name="group_by" value="<?php echo esc_attr($key); ?>"
                                        class="<?php echo $key === $group_by ? 'is-active' : ''; ?>"
                                        aria-pressed="<?php echo $key === $group_by ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="ats-control">
                        <label class="ats-control-label"
                               for="ats-preset-range"><?php esc_html_e('Date Preset', 'ats-moknah-article-to-speech'); ?></label>
                        <select id="ats-preset-range" name="range" class="ats-preset-select"
                                aria-label="<?php esc_attr_e('Date range quick filters', 'ats-moknah-article-to-speech'); ?>"
                                onchange="if(this.value==='custom'){document.getElementById('ats-custom-dates').classList.add('is-active');document.getElementById('ats-open-range').click();}else{this.form.submit();}">
                            <option value="all" <?php selected($range, 'all'); ?>><?php esc_html_e('All Time', 'ats-moknah-article-to-speech'); ?></option>
                            <optgroup label="<?php esc_attr_e('Day', 'ats-moknah-article-to-speech'); ?>">
                                <option value="today" <?php selected($range, 'today'); ?>><?php esc_html_e('Today', 'ats-moknah-article-to-speech'); ?></option>
                                <option value="yesterday" <?php selected($range, 'yesterday'); ?>><?php esc_html_e('Yesterday', 'ats-moknah-article-to-speech'); ?></option>
                            </optgroup>
                            <optgroup label="<?php esc_attr_e('Week', 'ats-moknah-article-to-speech'); ?>">
                                <option value="this_week" <?php selected($range, 'this_week'); ?>><?php esc_html_e('This Week', 'ats-moknah-article-to-speech'); ?></option>
                                <option value="last_week" <?php selected($range, 'last_week'); ?>><?php esc_html_e('Last Week', 'ats-moknah-article-to-speech'); ?></option>
                            </optgroup>
                            <optgroup label="<?php esc_attr_e('Month', 'ats-moknah-article-to-speech'); ?>">
                                <option value="this_month" <?php selected($range, 'this_month'); ?>><?php esc_html_e('This Month', 'ats-moknah-article-to-speech'); ?></option>
                                <option value="last_month" <?php selected($range, 'last_month'); ?>><?php esc_html_e('Last Month', 'ats-moknah-article-to-speech'); ?></option>
                            </optgroup>
                            <optgroup label="<?php esc_attr_e('Year', 'ats-moknah-article-to-speech'); ?>">
                                <option value="this_year" <?php selected($range, 'this_year'); ?>><?php esc_html_e('This Year', 'ats-moknah-article-to-speech'); ?></option>
                                <option value="last_year" <?php selected($range, 'last_year'); ?>><?php esc_html_e('Last Year', 'ats-moknah-article-to-speech'); ?></option>
                            </optgroup>
                            <option value="custom" <?php selected($range, 'custom'); ?>><?php esc_html_e('Custom Range', 'ats-moknah-article-to-speech'); ?></option>
                        </select>
                    </div>

                    <div class="ats-control ats-control-search">
                        <label class="ats-control-label"
                               for="ats-search"><?php esc_html_e('Search', 'ats-moknah-article-to-speech'); ?></label>
                        <div class="ats-search-wrapper">
                            <button type="submit" class="ats-search-btn"
                                    aria-label="<?php esc_attr_e('Search analytics', 'ats-moknah-article-to-speech'); ?>">
                                <span class="dashicons dashicons-search"></span>
                            </button>
                            <input id="ats-search" type="search" name="s" value="<?php echo esc_attr($search); ?>"
                                   placeholder="<?php esc_attr_e('Search current view…', 'ats-moknah-article-to-speech'); ?>">
                        </div>
                    </div>
                </div>

                <div id="ats-custom-dates"
                     class="ats-custom-range-panel <?php echo $range === 'custom' ? 'is-active' : ''; ?>">
                    <div class="ats-custom-range-left">
                        <span class="ats-date-label"><?php esc_html_e('Custom Range', 'ats-moknah-article-to-speech'); ?></span>
                        <span class="ats-custom-range-hint"><?php esc_html_e('Choose a start and end date to drill down', 'ats-moknah-article-to-speech'); ?></span>
                    </div>
                    <div class="ats-custom-range-controls" dir="ltr">
                        <div class="ats-date-input-wrap">
                            <input id="ats-date-range" class="ats-date-picker" type="text"
                                   value="<?php echo esc_attr(($from && $to) ? ($from . ' to ' . $to) : ''); ?>"
                                   placeholder="<?php esc_attr_e('Select date range', 'ats-moknah-article-to-speech'); ?>"
                                   title="<?php esc_attr_e('Select Date Range', 'ats-moknah-article-to-speech'); ?>"
                                   aria-describedby="ats-date-error" autocomplete="off" readonly>
                            <button type="button" class="ats-date-trigger" id="ats-open-range"
                                    aria-label="<?php esc_attr_e('Open date range calendar', 'ats-moknah-article-to-speech'); ?>">
                                <span class="dashicons dashicons-calendar-alt"></span>
                            </button>
                        </div>
                        <button type="button" id="ats-clear-dates"
                                class="button button-secondary"><?php esc_html_e('Clear', 'ats-moknah-article-to-speech'); ?></button>
                    </div>
                    <input id="ats-from" type="hidden" name="from" value="<?php echo esc_attr($from); ?>">
                    <input id="ats-to" type="hidden" name="to" value="<?php echo esc_attr($to); ?>">
                </div>
                <p id="ats-date-error" class="ats-date-error" role="alert" aria-live="polite"></p>
            </form>
        </div>

        <div class="ats-an-table-head">
            <h2><?php
                /* translators: %s: number of rows */
                echo esc_html(sprintf(_n('%s item', '%s items', (int)$total_rows, 'ats-moknah-article-to-speech'), number_format_i18n((int)$total_rows)));
            ?></h2>
            <form method="post" action="<?php echo esc_url($export_action); ?>" class="ats-export-form">
                <input type="hidden" name="action" value="atsmoknah_export_csv">
                <input type="hidden" name="paged" value="<?php echo (int)$paged; ?>">
                <input type="hidden" name="s" value="<?php echo esc_attr($search); ?>">
                <input type="hidden" name="range" value="<?php echo esc_attr($range); ?>">
                <input type="hidden" name="from" value="<?php echo esc_attr($from); ?>">
                <input type="hidden" name="to" value="<?php echo esc_attr($to); ?>">
                <input type="hidden" name="group_by" value="<?php echo esc_attr($group_by); ?>">
                <?php wp_nonce_field('atsmoknah_export'); ?>
                <select id="ats-export-scope" name="export_scope"
                        aria-label="<?php esc_attr_e('Export scope', 'ats-moknah-article-to-speech'); ?>">
                    <option value="page"><?php esc_html_e('Export Current Page', 'ats-moknah-article-to-speech'); ?></option>
                    <option value="all"><?php esc_html_e('Export All Pages', 'ats-moknah-article-to-speech'); ?></option>
                </select>
                <button type="submit" class="button">
                    <span class="dashicons dashicons-download" aria-hidden="true"></span>
                    <?php esc_html_e('Export CSV', 'ats-moknah-article-to-speech'); ?>
                </button>
            </form>
        </div>

        <div class="ats-table-scroll">
            <table class="wp-list-table widefat fixed ats-analytics-table" role="table">
                <thead>
                <tr>
                    <th scope="col" data-sort="text" class="ats-col-primary"><?php echo esc_html($group_title); ?></th>
                    <?php if ($show_segment_unique_visitors) : ?>
                        <th scope="col" data-sort="int"
                            class="ats-num"><?php esc_html_e('Unique Visitors', 'ats-moknah-article-to-speech'); ?></th>
                    <?php endif; ?>
                    <th scope="col" data-sort="int"
                        class="ats-num"><?php esc_html_e('Impressions', 'ats-moknah-article-to-speech'); ?></th>
                    <th scope="col" data-sort="int"
                        class="ats-num"><?php esc_html_e('Plays', 'ats-moknah-article-to-speech'); ?></th>
                    <th scope="col" data-sort="float"
                        class="ats-num"><?php esc_html_e('Play Rate', 'ats-moknah-article-to-speech'); ?></th>
                    <th scope="col" data-sort="int"
                        class="ats-num"><?php esc_html_e('Completions', 'ats-moknah-article-to-speech'); ?></th>
                    <th scope="col" data-sort="float"
                        class="ats-num"><?php esc_html_e('Completion Rate', 'ats-moknah-article-to-speech'); ?></th>
                    <th scope="col" data-sort="float"
                        class="ats-num"><?php esc_html_e('Listen Time', 'ats-moknah-article-to-speech'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if ($rows) : foreach ($rows as $r) : ?>
                    <tr>
                        <td class="ats-col-title ats-col-primary">
                            <?php if ($group_by === 'post') : ?>
                                <strong>
                                    <a title="<?php echo esc_attr($r->group_label); ?>"
                                       href="<?php echo esc_url(get_edit_post_link((int)$r->group_key)); ?>">
                                        <?php echo esc_html($r->group_label); ?>
                                    </a>
                                </strong>
                            <?php else : ?>
                                <strong><?php echo esc_html($r->group_label); ?></strong>
                            <?php endif; ?>
                        </td>
                        <?php if ($show_segment_unique_visitors) : ?>
                            <td class="ats-num" data-value="<?php echo (int)$r->unique_visits; ?>"><?php echo esc_html(number_format_i18n((int)$r->unique_visits)); ?></td>
                        <?php endif; ?>
                        <td class="ats-num" data-value="<?php echo (int)$r->impressions; ?>"><?php echo esc_html(number_format_i18n((int)$r->impressions)); ?></td>
                        <td class="ats-num" data-value="<?php echo (int)$r->plays; ?>"><?php echo esc_html(number_format_i18n((int)$r->plays)); ?></td>
                        <td class="ats-num ats-badge-cell" data-value="<?php echo esc_attr((float)$r->play_rate); ?>">
                            <span class="ats-an-rate"><span class="ats-an-rate__val"><?php echo esc_html($pct((float)$r->play_rate)); ?></span><span class="ats-an-meter" aria-hidden="true"><span style="<?php echo esc_attr($bar((float)$r->play_rate)); ?>"></span></span></span>
                        </td>
                        <td class="ats-num" data-value="<?php echo (int)$r->completions; ?>"><?php echo esc_html(number_format_i18n((int)$r->completions)); ?></td>
                        <td class="ats-num ats-badge-cell" data-value="<?php echo esc_attr((float)$r->completion_rate); ?>">
                            <span class="ats-an-rate"><span class="ats-an-rate__val"><?php echo esc_html($pct((float)$r->completion_rate)); ?></span><span class="ats-an-meter is-green" aria-hidden="true"><span style="<?php echo esc_attr($bar((float)$r->completion_rate)); ?>"></span></span></span>
                        </td>
                        <td class="ats-num" data-value="<?php echo esc_attr((float)$r->listen_seconds); ?>"><?php echo esc_html(AtsMoknahAnalyticsAdmin::format_listen_time((float)$r->listen_seconds)); ?></td>
                    </tr>
                <?php endforeach; else : ?>
                    <tr>
                        <td colspan="<?php echo (int)$cols; ?>" class="ats-empty-state">
                            <span class="dashicons dashicons-chart-area"></span>
                            <p><?php esc_html_e('No analytics data found for this period.', 'ats-moknah-article-to-speech'); ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
                <tfoot>
                <tr class="ats-table-footer-totals">
                    <th scope="row"><?php esc_html_e('Totals', 'ats-moknah-article-to-speech'); ?></th>
                    <?php if ($show_segment_unique_visitors) : ?>
                        <th class="ats-num"><?php echo esc_html(number_format_i18n((int)$total_unique_visits)); ?></th>
                    <?php endif; ?>
                    <th class="ats-num"><?php echo esc_html(number_format_i18n($impressions)); ?></th>
                    <th class="ats-num"><?php echo esc_html(number_format_i18n($plays)); ?></th>
                    <th class="ats-num"><?php echo esc_html($pct((float)$tot_play_rate)); ?></th>
                    <th class="ats-num"><?php echo esc_html(number_format_i18n($completions)); ?></th>
                    <th class="ats-num"><?php echo esc_html($pct((float)$tot_completion_rate)); ?></th>
                    <th class="ats-num"><?php echo esc_html(AtsMoknahAnalyticsAdmin::format_listen_time((float)$totals->listen_seconds)); ?></th>
                </tr>
                </tfoot>
            </table>
        </div>

        <?php if ($total_pages > 1) :
            $base = add_query_arg([
                    'page' => 'ats-moknah-analytics',
                    's' => rawurlencode($search),
                    'range' => $range,
                    'from' => $from,
                    'to' => $to,
                    'group_by' => $group_by,
            ]);
            $current = $paged;
            $prev = max(1, $current - 1);
            $next = min($total_pages, $current + 1);
            ?>
            <div class="ats-pagination tablenav" dir="ltr">
                <div class="tablenav-pages">
                    <span class="displaying-num"><?php
                        printf(esc_html__('%s items', 'ats-moknah-article-to-speech'), esc_html(number_format_i18n($total_rows))); ?></span>
                    <span class="pagination-links">
                        <a class="first-page button <?php echo $current === 1 ? 'disabled' : ''; ?>"
                           href="<?php echo esc_url(add_query_arg('paged', 1, $base)); ?>">&laquo;</a>
                        <a class="prev-page button <?php echo $current === 1 ? 'disabled' : ''; ?>"
                           href="<?php echo esc_url(add_query_arg('paged', $prev, $base)); ?>">&lsaquo;</a>
                        <span class="paging-input"><?php printf(esc_html__('%1$s of %2$s', 'ats-moknah-article-to-speech'), esc_html($current), esc_html($total_pages)); ?></span>
                        <a class="next-page button <?php echo $current === $total_pages ? 'disabled' : ''; ?>"
                           href="<?php echo esc_url(add_query_arg('paged', $next, $base)); ?>">&rsaquo;</a>
                        <a class="last-page button <?php echo $current === $total_pages ? 'disabled' : ''; ?>"
                           href="<?php echo esc_url(add_query_arg('paged', $total_pages, $base)); ?>">&raquo;</a>
                    </span>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
