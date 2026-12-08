<?php

namespace CbI18n\WordPress;

/**
 * Shared layout pieces for the Translations admin pages: page header,
 * notices, progress bars and one small stylesheet (only on these pages).
 */
final class AdminUi
{
    public static function header(string $title, string $intro = ''): void
    {
        echo '<div class="wrap cbi-wrap"><header class="cbi-header"><span class="dashicons dashicons-translation"></span><div><h1>' . esc_html($title) . '</h1>';
        if ($intro !== '') {
            echo '<p class="cbi-intro">' . esc_html($intro) . '</p>';
        }
        echo '</div></header><hr class="wp-header-end">';
    }

    public static function footer(): void
    {
        echo '</div>';
    }

    public static function notice(string $message, string $type = 'info'): void
    {
        printf('<div class="notice notice-%s inline cbi-notice"><p>%s</p></div>', esc_attr($type), esc_html($message));
    }

    public static function progress(int $done, int $total, string $label = ''): void
    {
        $percent = $total > 0 ? (int) floor($done * 100 / $total) : 0;
        $level = $percent >= 90 ? 'good' : ($percent >= 50 ? 'mid' : 'low');
        printf(
            '<div class="cbi-progress"><div class="cbi-progress-label">%s<span>%d / %d · %d%%</span></div><div class="cbi-bar"><div class="cbi-bar-fill cbi-%s" style="width:%d%%"></div></div></div>',
            esc_html($label),
            $done,
            $total,
            $percent,
            esc_attr($level),
            $percent
        );
    }

    public static function stateBadge(string $state): string
    {
        $labels = ['off' => 'Off', 'hidden' => 'Hidden · admins only', 'live' => 'Live'];

        return '<span class="cbi-state cbi-state-' . esc_attr($state) . '">' . esc_html($labels[$state] ?? $state) . '</span>';
    }

    public static function styles(): void
    {
        ?>
        <style>
            .cbi-wrap { max-width: 1280px; }
            .cbi-header { display: flex; gap: 12px; align-items: center; margin: 12px 0 4px; }
            .cbi-header .dashicons { font-size: 32px; width: 32px; height: 32px; color: #2271b1; }
            .cbi-header h1 { padding: 0; margin: 0; }
            .cbi-intro { margin: 2px 0 0; color: #50575e; }
            .cbi-notice { margin: 12px 0; }
            .cbi-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 16px; margin-top: 16px; }
            .cbi-card { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 16px 20px; }
            .cbi-card h2 { margin: 0 0 4px; font-size: 16px; display: flex; justify-content: space-between; align-items: center; gap: 8px; }
            .cbi-card .cbi-sub { color: #50575e; margin: 0 0 12px; }
            .cbi-card h3 { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: #50575e; margin: 16px 0 8px; }
            .cbi-progress { margin: 8px 0 12px; }
            .cbi-progress-label { display: flex; justify-content: space-between; font-weight: 600; margin-bottom: 4px; }
            .cbi-progress-label span { font-weight: 400; color: #50575e; }
            .cbi-bar { height: 8px; background: #f0f0f1; border-radius: 4px; overflow: hidden; }
            .cbi-bar-fill { height: 100%; border-radius: 4px; }
            .cbi-good { background: #00a32a; } .cbi-mid { background: #dba617; } .cbi-low { background: #d63638; }
            .cbi-state { font-size: 12px; font-weight: 600; padding: 2px 8px; border-radius: 10px; white-space: nowrap; }
            .cbi-state-live { background: #edfaef; color: #007017; } .cbi-state-hidden { background: #fcf9e8; color: #996800; } .cbi-state-off { background: #f0f0f1; color: #50575e; }
            .cbi-links { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
            .cbi-checklist { margin: 0; }
            .cbi-checklist li { display: flex; gap: 6px; align-items: flex-start; margin: 4px 0; }
            .cbi-checklist .dashicons-yes-alt { color: #00a32a; } .cbi-checklist .dashicons-marker { color: #dba617; }
            .cbi-tabs { margin-top: 12px; display: flex; align-items: flex-end; }
            .cbi-tabs-right { margin-left: auto; padding-bottom: 6px; }
            .cbi-progress-row { max-width: 560px; margin: 12px 0 4px; }
            .cbi-filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; float: right; margin: 6px 0; }
            .cbi-filters input[type=search] { min-width: 220px; }
            .cbi-check { white-space: nowrap; }
            .cbi-table { border-radius: 8px; overflow: hidden; clear: both; }
            .cbi-table td, .cbi-table th { vertical-align: middle; }
            .cbi-table tbody tr:nth-child(odd) { background: #f9f9f9; }
            .cbi-table input[type=text], .cbi-table textarea { width: 100%; }
            .cbi-col-thumb { width: 44px; } .cbi-col-thumb img, .cbi-thumb-empty { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; display: block; background: #f0f0f1; }
            .cbi-col-source { width: 28%; } .cbi-col-status { width: 110px; }
            .cbi-source-name { font-weight: 600; text-decoration: none; display: block; }
            .cbi-meta { display: block; color: #646970; font-size: 12px; margin-top: 2px; }
            .cbi-empty { text-align: center; padding: 24px !important; color: #646970; }
            .cbi-savebar { position: sticky; bottom: 0; z-index: 5; background: #fff; border: 1px solid #dcdcde; border-top: 2px solid #2271b1; padding: 10px 16px; display: flex; justify-content: space-between; align-items: center; margin-top: 12px; border-radius: 0 0 8px 8px; }
            .cbi-section { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 4px 20px 16px; margin-top: 16px; }
            .cbi-section .widefat { max-width: none !important; }
        </style>
        <?php
    }
}
