<?php
/**
 * Plugin Name:       Saymon Sez Вести+ (Facebook + Google)
 * Description:       Автоматски ги објавува важните вести (Тетово, Гостивар, Полог) на Facebook страницата и додава SEO за Google: NewsArticle структурирани податоци, мета опис, Google News sitemap и IndexNow.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Saymon Sez
 * Text Domain:       saymonsez-vesti
 * License:           MIT
 */

defined('ABSPATH') || exit;

define('SSZV_VERSION', '1.0.2');
define('SSZV_FILE', __FILE__);
define('SSZV_OPT', 'sszv_settings');

/** Стандардни поставки (се менуваат во Поставки → Saymon Sez Вести+). */
function sszv_defaults(): array
{
    return [
        // Facebook
        'fb_enabled'       => 0,
        'fb_page_id'       => '',
        'fb_token'         => '',
        'fb_graph_version' => '',          // празно = стандардната верзија на апликацијата
        'fb_categories'    => ['tetovo', 'region', 'lokalno'],
        'fb_max_per_day'   => 8,
        'fb_gap_min'       => 20,
        'fb_max_age_hours' => 12,
        'fb_delay_sec'     => 120,         // почекај сликата/категориите да се зачуваат
        'fb_page_url'      => 'https://www.facebook.com/share/1GpHAfdY1E/',
        // SEO
        'seo_jsonld'       => 1,
        'seo_meta'         => 1,
        'news_sitemap'     => 1,
        'indexnow'         => 1,
        'indexnow_key'     => '',
    ];
}

function sszv_opt(?string $key = null)
{
    static $cache = null;
    if ($cache === null || $key === '__reset') {
        $cache = wp_parse_args((array)get_option(SSZV_OPT, []), sszv_defaults());
        if ($key === '__reset') {
            return $cache;
        }
    }
    return $key === null ? $cache : ($cache[$key] ?? null);
}

function sszv_log(string $msg): void
{
    $log = (array)get_option('sszv_log', []);
    array_unshift($log, wp_date('Y-m-d H:i') . '  ' . $msg);
    update_option('sszv_log', array_slice($log, 0, 150), false);
}

require __DIR__ . '/includes/facebook.php';
require __DIR__ . '/includes/seo.php';
if (is_admin()) {
    require __DIR__ . '/includes/admin.php';
}

register_activation_hook(__FILE__, function () {
    $o = (array)get_option(SSZV_OPT, []);
    if (empty($o['indexnow_key'])) {
        $o['indexnow_key'] = wp_generate_password(32, false, false);
        $o['indexnow_key'] = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $o['indexnow_key']));
        update_option(SSZV_OPT, $o);
    }
    sszv_register_rewrites();
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('sszv_fb_share');
    flush_rewrite_rules();
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=sszv')) . '">Поставки</a>');
    return $links;
});
