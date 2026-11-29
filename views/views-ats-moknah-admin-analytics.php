<?php
/**
 * Admin analytics view.
 *
 * Expected vars: $rows, $totals, $total_rows, $total_pages, $paged,
 * $search, $range, $from, $to, $tot_play_rate, $tot_completion_rate,
 * $group_by, $group_title, $total_unique_visits, $show_segment_unique_visitors
 */
if (!defined('ABSPATH')) exit;
$export_action = admin_url('admin-post.php', is_ssl() ? 'https' : 'http');
?>
<div class="wrap ats-analytics-wrap">

    <div class="ats-page-header">
        <div class="ats-title-group">
            <h1 class="wp-heading-inline"><?php esc_html_e('Audio Analytics', 'ats-moknah-article-to-speech'); ?></h1>
            <p class="description"><?php esc_html_e('Analyze listening by post, voice, country, and device.', 'ats-moknah-article-to-speech'); ?></p>
        </div>

        <div class="ats-header-actions">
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
                    <span class="dashicons dashicons-download" style="margin-top:3px;"></span>
                    <?php esc_html_e('Export CSV', 'ats-moknah-article-to-speech'); ?>
                </button>
            </form>
        </div>
    </div>

    <!-- Analytics Tabs -->
    <nav class="nav-tab-wrapper wp-clearfix" style="margin-bottom: 20px;">
        <a href="?page=ats-moknah-analytics" class="nav-tab nav-tab-active">
            <?php esc_html_e('Overview', 'ats-moknah-article-to-speech'); ?>
        </a>
        <a href="?page=ats-moknah-analytics&tab=heatmap" class="nav-tab">
            <?php esc_html_e('Listen Heatmap', 'ats-moknah-article-to-speech'); ?>
        </a>
    </nav>

    <div class="ats-kpi-grid" role="group"
         aria-label="<?php esc_attr_e('Key performance indicators', 'ats-moknah-article-to-speech'); ?>">
        <div class="ats-kpi-card">
            <div class="ats-kpi-title"><?php esc_html_e('Unique Visitors', 'ats-moknah-article-to-speech'); ?></div>
            <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n((int)$total_unique_visits)); ?></div>
        </div>
        <div class="ats-kpi-card">
            <div class="ats-kpi-title"><?php esc_html_e('Impressions', 'ats-moknah-article-to-speech'); ?></div>
            <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n((int)$totals->impressions)); ?></div>
        </div>
        <div class="ats-kpi-card">
            <div class="ats-kpi-title"><?php esc_html_e('Plays', 'ats-moknah-article-to-speech'); ?></div>
            <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n((int)$totals->plays)); ?></div>
        </div>
        <div class="ats-kpi-card">
            <div class="ats-kpi-title"><?php esc_html_e('Play Rate', 'ats-moknah-article-to-speech'); ?></div>
            <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n($tot_play_rate, 2)); ?><span
                        class="ats-kpi-unit">%</span></div>
        </div>
        <div class="ats-kpi-card">
            <div class="ats-kpi-title"><?php esc_html_e('Completion Rate', 'ats-moknah-article-to-speech'); ?></div>
            <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n($tot_completion_rate, 2)); ?><span
                        class="ats-kpi-unit">%</span></div>
        </div>
        <div class="ats-kpi-card">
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
        <div class="ats-kpi-card">
            <div class="ats-kpi-title"><?php esc_html_e('Total Listen Time', 'ats-moknah-article-to-speech'); ?></div>
            <div class="ats-kpi-val"><?php echo esc_html(number_format_i18n(((float)$totals->listen_seconds) / 60, 1)); ?>
                <span class="ats-kpi-unit"> min</span></div>
        </div>
    </div>

    <div class="ats-data-container">
        <div class="ats-filter-bar">
            <form method="get" action="" class="ats-filter-form" id="ats-filter-form">
                <input type="hidden" name="page" value="ats-moknah-analytics">

                <div class="ats-filter-main-row">
                    <div class="ats-control">
                        <label class="ats-control-label"
                               for="ats-group-select"><?php esc_html_e('Group By', 'ats-moknah-article-to-speech'); ?></label>
                        <select id="ats-group-select" name="group_by" class="ats-preset-select"
                                aria-label="<?php esc_attr_e('Group analytics by', 'ats-moknah-article-to-speech'); ?>"
                                onchange="this.form.submit();">
                            <option value="post" <?php selected($group_by, 'post'); ?>><?php esc_html_e('Post', 'ats-moknah-article-to-speech'); ?></option>
                            <option value="voice" <?php selected($group_by, 'voice'); ?>><?php esc_html_e('Voice', 'ats-moknah-article-to-speech'); ?></option>
                            <option value="country" <?php selected($group_by, 'country'); ?>><?php esc_html_e('Country', 'ats-moknah-article-to-speech'); ?></option>
                            <option value="device" <?php selected($group_by, 'device'); ?>><?php esc_html_e('Device', 'ats-moknah-article-to-speech'); ?></option>
                        </select>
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

                <div dir="ltr" id="ats-custom-dates"
                     class="ats-custom-range-panel <?php echo $range === 'custom' ? 'is-active' : ''; ?>">
                    <div class="ats-custom-range-left">
                        <span class="ats-date-label"><?php esc_html_e('Custom Range', 'ats-moknah-article-to-speech'); ?></span>
                        <span class="ats-custom-range-hint"><?php esc_html_e('Choose a start and end date to drill down', 'ats-moknah-article-to-speech'); ?></span>
                    </div>
                    <div class="ats-custom-range-controls">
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

        <div class="ats-table-scroll">
            <table class="wp-list-table widefat fixed striped ats-analytics-table" role="table">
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
                            <td class="ats-num"><?php echo esc_html(number_format_i18n((int)$r->unique_visits)); ?></td>
                        <?php endif; ?>
                        <td class="ats-num"><?php echo esc_html(number_format_i18n((int)$r->impressions)); ?></td>
                        <td class="ats-num"><?php echo esc_html(number_format_i18n((int)$r->plays)); ?></td>
                        <td class="ats-num ats-badge-cell"><span
                                    class="ats-badge ats-badge-blue"><?php echo esc_html(number_format((float)$r->play_rate, 1)); ?>%</span>
                        </td>
                        <td class="ats-num"><?php echo esc_html(number_format_i18n((int)$r->completions)); ?></td>
                        <td class="ats-num ats-badge-cell"><span
                                    class="ats-badge ats-badge-green"><?php echo esc_html(number_format((float)$r->completion_rate, 1)); ?>%</span>
                        </td>
                        <td class="ats-num"><?php echo esc_html(number_format(((float)$r->listen_seconds) / 60, 1)); ?>
                            <small>min</small></td>
                    </tr>
                <?php endforeach; else : ?>
                    <tr>
                        <td colspan="<?php echo $show_segment_unique_visitors ? '8' : '7'; ?>" class="ats-empty-state">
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
                    <th class="ats-num"><?php echo esc_html(number_format_i18n((int)$totals->impressions)); ?></th>
                    <th class="ats-num"><?php echo esc_html(number_format_i18n((int)$totals->plays)); ?></th>
                    <th class="ats-num"><?php echo esc_html(number_format($tot_play_rate, 1)); ?>%</th>
                    <th class="ats-num"><?php echo esc_html(number_format_i18n((int)$totals->completions)); ?></th>
                    <th class="ats-num"><?php echo esc_html(number_format($tot_completion_rate, 1)); ?>%</th>
                    <th class="ats-num"><?php echo esc_html(number_format(((float)$totals->listen_seconds) / 60, 1)); ?>
                        min
                    </th>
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

