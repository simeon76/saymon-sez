<?php
/**
 * Автоматско објавување на Facebook страница преку Graph API.
 *
 * Тек: вест се објавува (рачно, закажано или преку автоматизација/REST) →
 * по 2 мин. WP-Cron проверува дали е „важна“ (избраните категории или рачно
 * означена) → ја објавува на страницата со линк кон saymonsez.mk, почитувајќи
 * дневен лимит и размак помеѓу објавите.
 */

defined('ABSPATH') || exit;

const SSZV_META_FB_ID   = '_sszv_fb_id';
const SSZV_META_FB_ERR  = '_sszv_fb_error';
const SSZV_META_FB_MODE = '_sszv_fb_mode'; // '' = автоматски, 'yes' = секогаш, 'no' = никогаш

function sszv_fb_ready(): bool
{
    return (int)sszv_opt('fb_enabled') === 1 && sszv_opt('fb_page_id') !== '' && sszv_opt('fb_token') !== '';
}

add_action('transition_post_status', function ($new, $old, $post) {
    if ($new !== 'publish' || $old === 'publish' || $post->post_type !== 'post') {
        return;
    }
    if (sszv_fb_ready() && !get_post_meta($post->ID, SSZV_META_FB_ID, true)) {
        wp_schedule_single_event(time() + (int)sszv_opt('fb_delay_sec'), 'sszv_fb_share', [(int)$post->ID]);
    }
}, 10, 3);

add_action('sszv_fb_share', 'sszv_fb_maybe_share');

/** Дали веста треба да оди на Facebook автоматски. */
function sszv_fb_is_important(WP_Post $post): bool
{
    $mode = get_post_meta($post->ID, SSZV_META_FB_MODE, true);
    if ($mode === 'yes') {
        return true;
    }
    if ($mode === 'no') {
        return false;
    }
    if (is_sticky($post->ID)) {
        return true;
    }
    $cats = wp_list_pluck(get_the_category($post->ID), 'slug');
    return (bool)array_intersect($cats, (array)sszv_opt('fb_categories'));
}

function sszv_fb_shared_today(): array
{
    $times = array_filter((array)get_option('sszv_fb_times', []), fn($t) => $t > time() - DAY_IN_SECONDS);
    return array_values($times);
}

function sszv_fb_maybe_share($post_id): void
{
    $post = get_post((int)$post_id);
    if (!$post || $post->post_status !== 'publish' || !sszv_fb_ready()
        || get_post_meta($post->ID, SSZV_META_FB_ID, true) || !sszv_fb_is_important($post)) {
        return;
    }
    if (strtotime($post->post_date_gmt . ' UTC') < time() - (int)sszv_opt('fb_max_age_hours') * HOUR_IN_SECONDS) {
        sszv_log('FB прескокнато (стара вест): ' . $post->post_title);
        return;
    }
    $times = sszv_fb_shared_today();
    if (count($times) >= (int)sszv_opt('fb_max_per_day')) {
        sszv_log('FB прескокнато (дневен лимит): ' . $post->post_title);
        return;
    }
    $next = $times ? max($times) + (int)sszv_opt('fb_gap_min') * MINUTE_IN_SECONDS : 0;
    if ($next > time()) {
        // Премногу брзо по претходната — пробај подоцна.
        wp_schedule_single_event($next + 30, 'sszv_fb_share', [(int)$post->ID]);
        return;
    }
    sszv_fb_share($post);
}

function sszv_fb_hashtags(WP_Post $post): string
{
    $text = mb_strtolower($post->post_title . ' ' . $post->post_excerpt . ' ' . wp_strip_all_tags($post->post_content));
    $cats = wp_list_pluck(get_the_category($post->ID), 'slug');
    $tags = [];
    if (preg_match('/\bтетов/u', $text) || in_array('tetovo', $cats, true)) {
        $tags[] = '#Тетово';
    }
    if (preg_match('/\bгостивар/u', $text)) {
        $tags[] = '#Гостивар';
    }
    if (in_array('region', $cats, true) || preg_match('/\bпол(ог|ошк)/u', $text)) {
        $tags[] = '#Полог';
    }
    if (in_array('sport', $cats, true)) {
        $tags[] = '#Спорт';
    }
    if (in_array('kultura', $cats, true)) {
        $tags[] = '#Култура';
    }
    if (!$tags) {
        $tags[] = '#Македонија';
    }
    $tags[] = '#SaymonSez';
    return implode(' ', array_unique($tags));
}

function sszv_fb_message(WP_Post $post): string
{
    $title = html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8');
    $ex = $post->post_excerpt !== '' ? $post->post_excerpt : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 45, '…');
    $ex = trim(html_entity_decode(wp_strip_all_tags($ex), ENT_QUOTES, 'UTF-8'));
    $msg = '📰 ' . $title;
    if ($ex !== '') {
        $msg .= "\n\n" . $ex;
    }
    return $msg . "\n\n" . sszv_fb_hashtags($post);
}

/** Објави веднаш. Враќа ID на Facebook објавата или WP_Error. */
function sszv_fb_share(WP_Post $post)
{
    $ver = trim((string)sszv_opt('fb_graph_version'), '/ ');
    $url = 'https://graph.facebook.com/' . ($ver !== '' ? $ver . '/' : '') . rawurlencode(sszv_opt('fb_page_id')) . '/feed';
    $res = wp_remote_post($url, [
        'timeout' => 25,
        'body'    => [
            'message'      => sszv_fb_message($post),
            'link'         => get_permalink($post),
            'access_token' => sszv_opt('fb_token'),
        ],
    ]);
    $body = is_wp_error($res) ? [] : (array)json_decode(wp_remote_retrieve_body($res), true);
    if (!empty($body['id'])) {
        update_post_meta($post->ID, SSZV_META_FB_ID, sanitize_text_field($body['id']));
        delete_post_meta($post->ID, SSZV_META_FB_ERR);
        $times = sszv_fb_shared_today();
        $times[] = time();
        update_option('sszv_fb_times', $times, false);
        sszv_log('FB ✓ ' . $post->post_title);
        return $body['id'];
    }
    $err = is_wp_error($res) ? $res->get_error_message() : ($body['error']['message'] ?? 'HTTP ' . wp_remote_retrieve_response_code($res));
    update_post_meta($post->ID, SSZV_META_FB_ERR, sanitize_text_field($err));
    sszv_log('FB ГРЕШКА ' . $post->post_title . ': ' . $err);
    return new WP_Error('sszv_fb', $err);
}

/** Провери ги Page ID и токенот. */
function sszv_fb_test()
{
    $ver = trim((string)sszv_opt('fb_graph_version'), '/ ');
    $res = wp_remote_get(add_query_arg([
        'fields'       => 'name,link',
        'access_token' => rawurlencode(sszv_opt('fb_token')),
    ], 'https://graph.facebook.com/' . ($ver !== '' ? $ver . '/' : '') . rawurlencode(sszv_opt('fb_page_id'))), ['timeout' => 20]);
    if (is_wp_error($res)) {
        return $res;
    }
    $b = (array)json_decode(wp_remote_retrieve_body($res), true);
    return !empty($b['name']) ? $b : new WP_Error('sszv_fb', $b['error']['message'] ?? 'Непознат одговор');
}
