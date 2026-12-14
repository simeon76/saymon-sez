<?php
/**
 * Plugin Name:       Saymon Sez Вести+ (Facebook + Google)
 * Description:       Автоматски ги објавува важните вести (Тетово, Гостивар, Полог) на Facebook страницата и додава SEO за Google: NewsArticle структурирани податоци, мета опис, Google News sitemap и IndexNow.
 * Version:           1.0.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Saymon Sez
 * Text Domain:       saymonsez-vesti
 * License:           MIT
 */

defined('ABSPATH') || exit;

define('SSZV_VERSION', '1.0.4');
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

/*
 * Некои хостинзи (CGI/FastCGI, LiteSpeed со одредени поставки) го ставаат
 * Authorization заглавјето само во REDIRECT_HTTP_AUTHORIZATION — копирај го
 * таму каде што WordPress го бара, за да работат лозинките за апликации.
 */
if (empty($_SERVER['PHP_AUTH_USER']) && empty($_SERVER['HTTP_AUTHORIZATION']) && !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $_SERVER['HTTP_AUTHORIZATION'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
}
if (empty($_SERVER['PHP_AUTH_USER']) && !empty($_SERVER['HTTP_AUTHORIZATION'])
    && stripos($_SERVER['HTTP_AUTHORIZATION'], 'basic ') === 0) {
    $pair = explode(':', (string)base64_decode(substr($_SERVER['HTTP_AUTHORIZATION'], 6)), 2);
    if (count($pair) === 2) {
        [$_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']] = $pair;
    }
}

/*
 * Мета-полиња достапни преку REST (само за најавени уредници), за автоматското
 * објавување: дали веста оди на Facebook, оригиналниот извор (за дупликати) и
 * резултатот од Facebook објавата.
 */
add_action('init', function () {
    $auth = fn() => current_user_can('edit_posts');
    register_post_meta('post', '_sszv_fb_mode', [
        'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => $auth,
        'sanitize_callback' => fn($v) => in_array($v, ['yes', 'no'], true) ? $v : '',
    ]);
    register_post_meta('post', '_sszv_source_url', [
        'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => $auth,
        'sanitize_callback' => 'esc_url_raw',
    ]);
    foreach (['_sszv_fb_id', '_sszv_fb_error'] as $k) {
        register_post_meta('post', $k, [
            'type' => 'string', 'single' => true, 'show_in_rest' => true,
            'auth_callback' => fn() => false, // само за читање преку REST
        ]);
    }
});

/** Дијагностика за автоматско објавување: /wp-json/sszv/v1/auth-check (без тајни). */
add_action('rest_api_init', function () {
    register_rest_route('sszv/v1', '/auth-check', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => function () {
            global $wp_rest_application_password_status;
            $err = is_wp_error($wp_rest_application_password_status) ? $wp_rest_application_password_status->get_error_code() : null;
            $hdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
            $user = (string)($_SERVER['PHP_AUTH_USER'] ?? '');
            return [
                'auth_scheme'           => $hdr !== '' ? strtolower(strtok($hdr, ' ')) : null,
                'basic_user_parsed'     => $user !== '',
                'user_found'            => $user !== '' ? (bool)(get_user_by('login', $user) ?: get_user_by('email', $user)) : null,
                'app_passwords_in_use'  => class_exists('WP_Application_Passwords') && WP_Application_Passwords::is_in_use(),
                'auth_header_received'  => !empty($_SERVER['PHP_AUTH_USER']) || !empty($_SERVER['HTTP_AUTHORIZATION']) || !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION']),
                'app_passwords_enabled' => function_exists('wp_is_application_passwords_available') && wp_is_application_passwords_available(),
                'logged_in_user'        => is_user_logged_in() ? wp_get_current_user()->user_login : null,
                'can_publish'           => current_user_can('publish_posts'),
                'auth_error'            => $err,
                'plugin_version'        => SSZV_VERSION,
            ];
        },
    ]);
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=sszv')) . '">Поставки</a>');
    return $links;
});
