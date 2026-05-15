<?php
if (!defined('ABSPATH')) {
    exit;
}

$post_id = isset($post_id) ? (int) $post_id : 0;
$range = isset($range) ? (string) $range : 'all';
$from = isset($from) ? (string) $from : '';
$to = isset($to) ? (string) $to : '';
$selected_post_title = isset($selected_post_title) ? (string) $selected_post_title : '';

$has_data = !empty($_GET['post_id']) && !empty($heatmap_data) && !empty($heatmap_data['heatmap']);
$has_post  = !empty($_GET['post_id']) && !$has_data;

$heatmap_json = null;
if ($has_data) {
    $heatmap_json = [
        'heatmap'       => $heatmap_data['heatmap'],
        'max_listeners' => (int) $heatmap_data['max_listeners'],
        'duration'      => (int) $heatmap_data['duration'],
        'bucket_size'   => (int) ($heatmap_data['bucket_size'] ?? AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE),
        'post_title'    => (string) ($heatmap_data['post_title'] ?? ''),
    ];
}
?>
<div class="wrap ats-analytics-wrap">

    <div class="ats-page-header">
        <div class="ats-title-group">
            <h1><?php esc_html_e('Audio Listen Heatmap', 'ats-moknah-article-to-speech'); ?></h1>
            <p class="description"><?php esc_html_e('See exactly where listeners drop off across your audio articles.', 'ats-moknah-article-to-speech'); ?></p>
        </div>
    </div>

    <div class="ats-moknah-tabs">
        <a href="?page=ats-moknah-analytics" class="nav-tab"><?php esc_html_e('Overview', 'ats-moknah-article-to-speech'); ?></a>
        <a href="?page=ats-moknah-analytics&tab=heatmap" class="nav-tab nav-tab-active"><?php esc_html_e('Listen Heatmap', 'ats-moknah-article-to-speech'); ?></a>
    </div>

    <div class="ats-data-container">

        <!-- Filter bar -->
        <div class="ats-filter-bar">
            <form method="get" id="ats-analytics-filters" class="ats-heatmap-filter-form">
                <input type="hidden" name="page" value="ats-moknah-analytics">
                <input type="hidden" name="tab"  value="heatmap">

                <!-- Article search -->
                <div class="ats-control ats-heatmap-search-control">
                    <label for="ats-heatmap-post-search" class="ats-control-label">
                        <?php esc_html_e('Article', 'ats-moknah-article-to-speech'); ?>
                    </label>
                    <div class="ats-heatmap-search-wrap">
                        <input
                            type="search"
                            id="ats-heatmap-post-search"
                            class="regular-text ats-heatmap-post-input"
                            placeholder="<?php esc_attr_e('Search by title…', 'ats-moknah-article-to-speech'); ?>"
                            autocomplete="off"
                            value="<?php echo esc_attr($selected_post_title); ?>"
                            aria-autocomplete="list"
                            aria-controls="ats-heatmap-search-results"
                            aria-describedby="ats-heatmap-search-help"
                        >
                        <input type="hidden" name="post_id" id="ats-post-select" value="<?php echo esc_attr($post_id); ?>">
                        <div id="ats-heatmap-search-help" class="screen-reader-text">
                            <?php esc_html_e('Type at least 2 characters to search posts.', 'ats-moknah-article-to-speech'); ?>
                        </div>
                        <div
                            id="ats-heatmap-search-results"
                            class="ats-heatmap-search-results"
                            role="listbox"
                            aria-live="polite"
                        ></div>
                    </div>
                </div>

                <!-- Date-range preset -->
                <div class="ats-control">
                    <label for="ats-range-select" class="ats-control-label">
                        <?php esc_html_e('Date Range', 'ats-moknah-article-to-speech'); ?>
                    </label>
                    <select name="range" id="ats-range-select" class="ats-preset-select">
                        <option value="all"        <?php selected($range, 'all'); ?>><?php esc_html_e('All Time', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="today"      <?php selected($range, 'today'); ?>><?php esc_html_e('Today', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="yesterday"  <?php selected($range, 'yesterday'); ?>><?php esc_html_e('Yesterday', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="this_week"  <?php selected($range, 'this_week'); ?>><?php esc_html_e('This Week', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="last_week"  <?php selected($range, 'last_week'); ?>><?php esc_html_e('Last Week', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="this_month" <?php selected($range, 'this_month'); ?>><?php esc_html_e('This Month', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="last_month" <?php selected($range, 'last_month'); ?>><?php esc_html_e('Last Month', 'ats-moknah-article-to-speech'); ?></option>
                        <option value="custom"     <?php selected($range, 'custom'); ?>><?php esc_html_e('Custom Range', 'ats-moknah-article-to-speech'); ?></option>
                    </select>
                </div>

                <!-- Custom date range (shown only when custom is active) -->
                <div class="ats-control ats-heatmap-custom-dates<?php echo ($range === 'custom') ? ' is-active' : ''; ?>" id="ats-heatmap-custom-dates">
                    <label for="ats-heatmap-range-display" class="ats-control-label">
                        <?php esc_html_e('Custom Period', 'ats-moknah-article-to-speech'); ?>
                    </label>
                    <div class="ats-date-input-wrap">
                        <input
                            type="text"
                            id="ats-heatmap-range-display"
                            class="ats-custom-range-input"
                            placeholder="<?php esc_attr_e('From — To', 'ats-moknah-article-to-speech'); ?>"
                            readonly
                            value="<?php
                                if ($from && $to) {
                                    echo esc_attr($from . ' to ' . $to);
                                }
                            ?>"
                        >
                        <input type="hidden" name="from" id="ats-date-from" value="<?php echo esc_attr($from); ?>">
                        <input type="hidden" name="to"   id="ats-date-to"   value="<?php echo esc_attr($to); ?>">
                    </div>
                </div>

                <!-- Submit -->
                <div class="ats-control ats-heatmap-submit-wrap">
                    <label class="ats-control-label" aria-hidden="true">&nbsp;</label>
                    <button type="submit" class="button button-primary">
                        <?php esc_html_e('Load Heatmap', 'ats-moknah-article-to-speech'); ?>
                    </button>
                </div>

            </form>
        </div><!-- /.ats-filter-bar -->

        <?php if ($has_data): ?>

            <!-- Panel header -->
            <div class="ats-heatmap-panel">
                <div class="ats-heatmap-panel-header">
                    <div class="ats-heatmap-panel-meta-block">
                        <h2 class="ats-heatmap-panel-title"><?php echo esc_html($heatmap_data['post_title'] ?? ''); ?></h2>
                        <p class="ats-heatmap-panel-meta">
                            <?php
                            printf(
                                esc_html__('Peak listeners: %1$d · Duration: %2$d:%3$02d', 'ats-moknah-article-to-speech'),
                                (int) $heatmap_data['max_listeners'],
                                (int) floor($heatmap_data['duration'] / 60),
                                (int) ($heatmap_data['duration'] % 60)
                            );
                            if (!empty($heatmap_data['is_aggregated'])) {
                                printf(
                                    esc_html__(' · Aggregated into %d-second segments', 'ats-moknah-article-to-speech'),
                                    (int) $heatmap_data['bucket_size']
                                );
                            }
                            ?>
                        </p>
                    </div>
                    <div class="ats-heatmap-legend" aria-label="<?php esc_attr_e('Chart legend', 'ats-moknah-article-to-speech'); ?>">
                        <span class="ats-legend-item">
                            <span class="ats-legend-swatch" style="background: hsl(120,80%,42%);"></span>
                            <?php esc_html_e('High retention', 'ats-moknah-article-to-speech'); ?>
                        </span>
                        <span class="ats-legend-item">
                            <span class="ats-legend-swatch" style="background: hsl(60,90%,42%);"></span>
                            <?php esc_html_e('Medium', 'ats-moknah-article-to-speech'); ?>
                        </span>
                        <span class="ats-legend-item">
                            <span class="ats-legend-swatch" style="background: hsl(0,85%,50%);"></span>
                            <?php esc_html_e('Low retention', 'ats-moknah-article-to-speech'); ?>
                        </span>
                        <span class="ats-legend-item">
                            <span class="ats-legend-swatch ats-legend-swatch--line"></span>
                            <?php esc_html_e('Retention curve', 'ats-moknah-article-to-speech'); ?>
                        </span>
                    </div>
                </div>

                <!-- Canvas chart -->
                <div class="ats-heatmap-chart-wrap" id="ats-heatmap-chart-wrap">
                    <canvas id="ats-heatmap-canvas" class="ats-heatmap-canvas" role="img"
                        aria-label="<?php esc_attr_e('Listen heatmap chart', 'ats-moknah-article-to-speech'); ?>">
                    </canvas>
                    <div id="ats-heatmap-tooltip" class="ats-heatmap-tooltip" role="tooltip" aria-hidden="true"></div>
                </div>

            </div><!-- /.ats-heatmap-panel -->

            <!-- KPI stats row -->
            <div class="ats-heatmap-stats-row">
                <div class="ats-heatmap-stat-card">
                    <div class="ats-kpi-title"><?php esc_html_e('Peak Listeners', 'ats-moknah-article-to-speech'); ?></div>
                    <div class="ats-kpi-val"><?php echo esc_html(number_format((int) $heatmap_data['max_listeners'])); ?></div>
                </div>
                <div class="ats-heatmap-stat-card">
                    <div class="ats-kpi-title"><?php esc_html_e('Data Points', 'ats-moknah-article-to-speech'); ?></div>
                    <div class="ats-kpi-val"><?php echo esc_html(number_format((int) ($heatmap_data['points'] ?? count($heatmap_data['heatmap'])))); ?></div>
                </div>
                <div class="ats-heatmap-stat-card">
                    <div class="ats-kpi-title"><?php esc_html_e('Duration', 'ats-moknah-article-to-speech'); ?></div>
                    <div class="ats-kpi-val">
                        <?php echo esc_html((int) floor($heatmap_data['duration'] / 60)); ?><span class="ats-kpi-unit">m</span><?php echo esc_html((int) ($heatmap_data['duration'] % 60)); ?><span class="ats-kpi-unit">s</span>
                    </div>
                </div>
                <div class="ats-heatmap-stat-card">
                    <div class="ats-kpi-title"><?php esc_html_e('Date Range', 'ats-moknah-article-to-speech'); ?></div>
                    <div class="ats-kpi-val ats-kpi-val--sm">
                        <?php
                        if (!empty($heatmap_data['date_start']) && !empty($heatmap_data['date_end'])) {
                            echo esc_html($heatmap_data['date_start'] . ' – ' . $heatmap_data['date_end']);
                        } else {
                            esc_html_e('All Time', 'ats-moknah-article-to-speech');
                        }
                        ?>
                    </div>
                </div>
            </div>

            <?php if ($heatmap_json): ?>
            <script>
            window.atsMoknahHeatmapData = <?php echo wp_json_encode($heatmap_json); ?>;
            </script>
            <?php endif; ?>

        <?php elseif ($has_post): ?>

            <div class="notice notice-warning inline ats-heatmap-notice">
                <p><?php esc_html_e('No listen data found for this post in the selected period. Data is recorded as visitors listen to the audio.', 'ats-moknah-article-to-speech'); ?></p>
            </div>

        <?php else: ?>

            <div class="ats-heatmap-empty-state">
                <span class="dashicons dashicons-chart-area ats-heatmap-empty-icon" aria-hidden="true"></span>
                <h3><?php esc_html_e('Select an article to view its heatmap', 'ats-moknah-article-to-speech'); ?></h3>
                <p><?php esc_html_e('The heatmap shows where listeners stop listening, helping you identify engagement patterns and optimise your audio content.', 'ats-moknah-article-to-speech'); ?></p>
            </div>

        <?php endif; ?>

    </div><!-- /.ats-data-container -->
</div><!-- /.wrap -->
