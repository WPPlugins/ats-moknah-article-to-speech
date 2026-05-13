<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap ats-moknah-analytics-wrap">
    <h1><?php esc_html_e('Listen Progress Heatmap', 'ats-moknah-article-to-speech'); ?></h1>
    <div class="ats-moknah-tabs">
        <a href="?page=ats-moknah-analytics" class="nav-tab"><?php esc_html_e('Overview', 'ats-moknah-article-to-speech'); ?></a>
        <a href="?page=ats-moknah-analytics&tab=heatmap" class="nav-tab nav-tab-active"><?php esc_html_e('Listen Heatmap', 'ats-moknah-article-to-speech'); ?></a>
    </div>

    <div class="ats-moknah-filters">
        <form method="get" id="ats-analytics-filters">
            <input type="hidden" name="page" value="ats-moknah-analytics">
            <input type="hidden" name="tab" value="heatmap">
            
            <select name="post_id" id="ats-post-select">
                <option value=""><?php esc_html_e('Select a post to view heatmap...', 'ats-moknah-article-to-speech'); ?></option>
                <?php
                if (!empty($rows)) {
                    foreach ($rows as $row) {
                        $selected = ($post_id == $row->group_key) ? 'selected' : '';
                        echo '<option value="' . esc_attr((int)$row->group_key) . '" ' . esc_attr($selected) . '>' . esc_html($row->group_label) . '</option>';
                    }
                }
                ?>
            </select>

            <select name="range" id="ats-range-select">
                <option value="all" <?php selected($range, 'all'); ?>><?php esc_html_e('All Time', 'ats-moknah-article-to-speech'); ?></option>
                <option value="today" <?php selected($range, 'today'); ?>><?php esc_html_e('Today', 'ats-moknah-article-to-speech'); ?></option>
                <option value="yesterday" <?php selected($range, 'yesterday'); ?>><?php esc_html_e('Yesterday', 'ats-moknah-article-to-speech'); ?></option>
                <option value="this_week" <?php selected($range, 'this_week'); ?>><?php esc_html_e('This Week', 'ats-moknah-article-to-speech'); ?></option>
                <option value="last_week" <?php selected($range, 'last_week'); ?>><?php esc_html_e('Last Week', 'ats-moknah-article-to-speech'); ?></option>
                <option value="this_month" <?php selected($range, 'this_month'); ?>><?php esc_html_e('This Month', 'ats-moknah-article-to-speech'); ?></option>
                <option value="last_month" <?php selected($range, 'last_month'); ?>><?php esc_html_e('Last Month', 'ats-moknah-article-to-speech'); ?></option>
                <option value="custom" <?php selected($range, 'custom'); ?>><?php esc_html_e('Custom Range', 'ats-moknah-article-to-speech'); ?></option>
            </select>

            <?php if ($range === 'custom' || isset($_GET['range']) && $_GET['range'] === 'custom'): ?>
                <input type="text" name="from" id="ats-date-from" placeholder="<?php esc_attr_e('From Date', 'ats-moknah-article-to-speech'); ?>" value="<?php echo esc_attr($from); ?>" class="ats-flatpickr-input">
                <input type="text" name="to" id="ats-date-to" placeholder="<?php esc_attr_e('To Date', 'ats-moknah-article-to-speech'); ?>" value="<?php echo esc_attr($to); ?>" class="ats-flatpickr-input">
            <?php endif; ?>

            <button type="submit" class="button button-primary"><?php esc_html_e('Load Heatmap', 'ats-moknah-article-to-speech'); ?></button>
        </form>
    </div>

    <?php if (!empty($_GET['post_id']) && !empty($heatmap_data)): ?>
        <div class="ats-heatmap-container">
            <div class="ats-heatmap-info">
                <h2><?php esc_html_e('Listener Drop-off Pattern', 'ats-moknah-article-to-speech'); ?></h2>
                <p><?php esc_html_e('This visualization shows where listeners stop listening (darker = more listeners at that time point)', 'ats-moknah-article-to-speech'); ?></p>
                <p class="ats-heatmap-meta">
                    <?php 
                    printf(
                        esc_html__('Post: %s | Max Listeners at Any Point: %d | Audio Duration: ~%dm', 'ats-moknah-article-to-speech'),
                        esc_html($heatmap_data['post_title']),
                        (int)$heatmap_data['max_listeners'],
                        (int)($heatmap_data['duration'] / 60)
                    );
                    ?>
                </p>
            </div>

            <div class="ats-heatmap-chart">
                <div class="ats-heatmap-bars">
                    <?php
                    $max_listeners = max(1, (int)$heatmap_data['max_listeners']);
                    for ($time = 0; $time <= $heatmap_data['duration']; $time += AtsMoknahAnalyticsDb::HEATMAP_BUCKET_SIZE) {
                        $listeners = isset($heatmap_data['heatmap'][$time]) ? (int)$heatmap_data['heatmap'][$time] : 0;
                        $percentage = ($listeners / $max_listeners) * 100;
                        $height_percent = $percentage;
                        $minutes = (int)($time / 60);
                        $seconds = $time % 60;
                        
                        // Color gradient from green to red
                        $normalized = $percentage / 100;
                        $hue = (1 - $normalized) * 120; // 120 (green) to 0 (red)
                        $color = "hsl($hue, 100%, 50%)";
                        ?>
                        <div class="ats-heatmap-bar" style="height: <?php echo esc_attr($height_percent); ?>%; background-color: <?php echo esc_attr($color); ?>;" title="<?php printf(esc_attr__('%d listeners at %d:%02d', 'ats-moknah-article-to-speech'), $listeners, $minutes, $seconds); ?>"></div>
                        <?php
                    }
                    ?>
                </div>
            </div>

            <div class="ats-heatmap-timeline">
                <div class="ats-heatmap-legend">
                    <span class="legend-item green-item">
                        <span class="legend-color" style="background: hsl(120, 100%, 50%);"></span>
                        <?php esc_html_e('Many Listeners', 'ats-moknah-article-to-speech'); ?>
                    </span>
                    <span class="legend-item yellow-item">
                        <span class="legend-color" style="background: hsl(60, 100%, 50%);"></span>
                        <?php esc_html_e('Some Listeners', 'ats-moknah-article-to-speech'); ?>
                    </span>
                    <span class="legend-item red-item">
                        <span class="legend-color" style="background: hsl(0, 100%, 50%);"></span>
                        <?php esc_html_e('Few Listeners', 'ats-moknah-article-to-speech'); ?>
                    </span>
                </div>
            </div>

            <div class="ats-heatmap-stats">
                <h3><?php esc_html_e('Statistics', 'ats-moknah-article-to-speech'); ?></h3>
                <table class="widefat striped">
                    <tbody>
                        <tr>
                            <td><strong><?php esc_html_e('Peak Listener Count', 'ats-moknah-article-to-speech'); ?></strong></td>
                            <td><?php echo esc_html((int)$heatmap_data['max_listeners']); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php esc_html_e('Total Data Points', 'ats-moknah-article-to-speech'); ?></strong></td>
                            <td><?php echo esc_html(count($heatmap_data['heatmap'])); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php esc_html_e('Audio Duration', 'ats-moknah-article-to-speech'); ?></strong></td>
                            <td><?php printf(esc_html__('%d minutes %d seconds', 'ats-moknah-article-to-speech'), (int)($heatmap_data['duration'] / 60), $heatmap_data['duration'] % 60); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php esc_html_e('Date Range', 'ats-moknah-article-to-speech'); ?></strong></td>
                            <td>
                                <?php
                                if ($heatmap_data['date_start'] && $heatmap_data['date_end']) {
                                    printf(esc_html__('%s to %s', 'ats-moknah-article-to-speech'), esc_html($heatmap_data['date_start']), esc_html($heatmap_data['date_end']));
                                } else {
                                    esc_html_e('All Time', 'ats-moknah-article-to-speech');
                                }
                                ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="notice notice-info">
            <p><?php esc_html_e('Select a post above to view the listen progress heatmap. The heatmap shows where listeners stop listening, helping you identify engagement patterns and content optimization opportunities.', 'ats-moknah-article-to-speech'); ?></p>
        </div>
    <?php endif; ?>
</div>

<style>
.ats-heatmap-container {
    background: #fff;
    padding: 20px;
    margin-top: 20px;
    border: 1px solid #ccc;
    border-radius: 4px;
}

.ats-heatmap-info {
    margin-bottom: 20px;
}

.ats-heatmap-info h2 {
    margin-top: 0;
    color: #23282d;
}

.ats-heatmap-meta {
    color: #666;
    font-size: 14px;
    margin: 10px 0;
}

.ats-heatmap-chart {
    margin: 30px 0;
    padding: 20px;
    background: #f9f9f9;
    border-radius: 4px;
}

.ats-heatmap-bars {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 2px;
    height: 300px;
    margin-bottom: 20px;
}

.ats-heatmap-bar {
    flex: 1;
    border-radius: 2px 2px 0 0;
    transition: opacity 0.2s;
    cursor: pointer;
    opacity: 0.8;
    min-height: 2px;
}

.ats-heatmap-bar:hover {
    opacity: 1;
}

.ats-heatmap-buttons {
    margin: 15px 0;
}

.ats-heatmap-legend {
    display: flex;
    gap: 30px;
    margin: 15px 0;
    justify-content: center;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.legend-color {
    width: 20px;
    height: 20px;
    border-radius: 2px;
}

.ats-heatmap-stats {
    margin-top: 20px;
}

.ats-heatmap-stats table {
    width: 100%;
    max-width: 500px;
}

.ats-heatmap-stats td {
    padding: 10px;
    border-bottom: 1px solid #ddd;
}

.ats-heatmap-stats strong {
    display: inline-block;
    width: 200px;
}

.ats-moknah-filters {
    background: #f9f9f9;
    padding: 15px;
    margin: 15px 0;
    border-radius: 4px;
}

.ats-moknah-filters form {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.ats-moknah-filters select,
.ats-moknah-filters input {
    padding: 8px;
    border-radius: 3px;
}
</style>
