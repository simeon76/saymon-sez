<?php
/** Админ: страница со поставки, кутија во уредувачот и колона „FB“ во листата вести. */

defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_options_page('Saymon Sez Вести+', 'Saymon Sez Вести+', 'manage_options', 'sszv', 'sszv_settings_page');
});

add_action('admin_post_sszv_save', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Забрането');
    }
    check_admin_referer('sszv_save');
    $in = wp_unslash($_POST);
    $o = sszv_opt();
    foreach (['fb_enabled', 'seo_jsonld', 'seo_meta', 'news_sitemap', 'indexnow'] as $k) {
        $o[$k] = empty($in[$k]) ? 0 : 1;
    }
    foreach (['fb_max_per_day', 'fb_gap_min', 'fb_max_age_hours'] as $k) {
        $o[$k] = max(0, (int)($in[$k] ?? $o[$k]));
    }
    $o['fb_page_id'] = preg_replace('/[^0-9]/', '', (string)($in['fb_page_id'] ?? ''));
    $o['fb_graph_version'] = preg_match('/^v\d+\.\d+$/', (string)($in['fb_graph_version'] ?? '')) ? $in['fb_graph_version'] : '';
    $o['fb_page_url'] = esc_url_raw((string)($in['fb_page_url'] ?? ''));
    $o['fb_categories'] = array_map('sanitize_title', (array)($in['fb_categories'] ?? []));
    $tok = (string)($in['fb_token'] ?? '');
    if (trim($tok) !== '') {
        // Чести грешки при копирање: наводници, „"access_token": …“, празни места/нови редови.
        $tok = preg_replace('/^.*access_token["\']?\s*[:=]\s*/i', '', $tok);
        $tok = preg_replace('/[^A-Za-z0-9_\-|]/', '', $tok);
        $o['fb_token'] = $tok;
    }
    if (!empty($in['fb_token_clear'])) {
        $o['fb_token'] = '';
    }
    update_option(SSZV_OPT, $o);
    sszv_opt('__reset');
    $msg = 'saved';
    if (!empty($in['test_fb'])) {
        $t = sszv_fb_test();
        $msg = is_wp_error($t) ? 'fberr:' . $t->get_error_message() : 'fbok:' . $t['name'];
    }
    wp_safe_redirect(add_query_arg(['page' => 'sszv', 'sszv_msg' => rawurlencode($msg)], admin_url('options-general.php')));
    exit;
});

function sszv_settings_page(): void
{
    $o = sszv_opt();
    $msg = isset($_GET['sszv_msg']) ? sanitize_text_field(wp_unslash(rawurldecode($_GET['sszv_msg']))) : '';
    $cats = get_categories(['hide_empty' => false]);
    $times = sszv_fb_shared_today();
    $jetpackSocial = class_exists('Jetpack') && method_exists('Jetpack', 'is_module_active') && Jetpack::is_module_active('publicize');
    ?>
<div class="wrap">
  <h1>Saymon Sez Вести+ — Facebook и Google</h1>
  <?php if ($msg === 'saved'): ?><div class="notice notice-success"><p>Зачувано.</p></div>
  <?php elseif (strpos($msg, 'fbok:') === 0): ?><div class="notice notice-success"><p>✓ Facebook врската работи. Страница: <strong><?php echo esc_html(substr($msg, 5)); ?></strong></p></div>
  <?php elseif (strpos($msg, 'fberr:') === 0): ?><div class="notice notice-error"><p>Facebook грешка: <?php echo esc_html(substr($msg, 6)); ?></p></div>
  <?php endif; ?>
  <?php if ($jetpackSocial && (int)$o['fb_enabled'] === 1): ?>
    <div class="notice notice-warning"><p><strong>Внимание:</strong> Jetpack Social (Publicize) е вклучен. Ако и таму е поврзана Facebook страницата, вестите ќе се објават двапати — исклучи го едното.</p></div>
  <?php endif; ?>

  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="sszv_save">
    <?php wp_nonce_field('sszv_save'); ?>

    <h2>📘 Facebook страница</h2>
    <table class="form-table">
      <tr><th>Автоматско објавување</th><td><label><input type="checkbox" name="fb_enabled" value="1" <?php checked($o['fb_enabled'], 1); ?>> Објавувај ги важните вести на Facebook автоматски</label>
        <p class="description">Денес објавени: <?php echo count($times); ?> / <?php echo (int)$o['fb_max_per_day']; ?></p></td></tr>
      <tr><th><label for="fbid">Page ID</label></th><td><input id="fbid" name="fb_page_id" class="regular-text" value="<?php echo esc_attr($o['fb_page_id']); ?>" placeholder="пр. 61550000000000">
        <p class="description">Facebook страница → За нас (About) → Транспарентност на страницата → Page ID.</p></td></tr>
      <tr><th><label for="fbt">Page Access Token</label></th><td><input id="fbt" name="fb_token" type="password" class="regular-text" autocomplete="off" placeholder="<?php echo $o['fb_token'] ? '•••••• поставен — внеси нов за замена' : 'EAAG…'; ?>">
        <?php if ($o['fb_token']): ?><label><input type="checkbox" name="fb_token_clear" value="1"> избриши токен</label>
          <p class="description">Зачуван токен: <code><?php echo esc_html(substr($o['fb_token'], 0, 6)); ?>…</code>, <?php echo strlen($o['fb_token']); ?> знаци
          <?php if (strpos($o['fb_token'], 'EAA') !== 0 || strlen($o['fb_token']) < 100): ?><strong style="color:#b32d2e"> — ова не изгледа како Facebook токен (треба да почнува со EAA и да има 150+ знаци).</strong><?php endif; ?></p>
        <?php endif; ?>
        <p class="description">Трајен токен со дозвола <code>pages_manage_posts</code>. Упатство: README во приклучокот.</p></td></tr>
      <tr><th>Кои вести се „важни“</th><td>
        <?php foreach ($cats as $c): ?>
          <label style="display:inline-block;min-width:170px"><input type="checkbox" name="fb_categories[]" value="<?php echo esc_attr($c->slug); ?>" <?php checked(in_array($c->slug, (array)$o['fb_categories'], true)); ?>> <?php echo esc_html($c->name); ?> <span class="description">(<?php echo (int)$c->count; ?>)</span></label>
        <?php endforeach; ?>
        <p class="description">Вестите во избраните категории + „закачените“ (sticky) одат на Facebook. За секоја вест посебно може да се смени во уредувачот (кутија „Facebook“).</p></td></tr>
      <tr><th>Ограничувања</th><td>
        Макс. <input type="number" name="fb_max_per_day" value="<?php echo (int)$o['fb_max_per_day']; ?>" min="1" style="width:70px"> објави дневно ·
        размак <input type="number" name="fb_gap_min" value="<?php echo (int)$o['fb_gap_min']; ?>" min="0" style="width:70px"> мин. ·
        не постари од <input type="number" name="fb_max_age_hours" value="<?php echo (int)$o['fb_max_age_hours']; ?>" min="1" style="width:70px"> часа</td></tr>
      <tr><th><label for="fbu">Линк до Facebook страницата</label></th><td><input id="fbu" name="fb_page_url" class="regular-text" value="<?php echo esc_attr($o['fb_page_url']); ?>">
        <p class="description">Се користи за Google (поврзување на сајтот со страницата). Најдобро е трајниот линк, пр. https://www.facebook.com/ImeNaStranica</p></td></tr>
      <tr><th><label for="fbv">Graph API верзија</label></th><td><input id="fbv" name="fb_graph_version" value="<?php echo esc_attr($o['fb_graph_version']); ?>" placeholder="празно = автоматски" style="width:160px"></td></tr>
    </table>
    <p><button class="button" name="test_fb" value="1">Зачувај и тестирај Facebook врска</button></p>

    <h2>🔎 Google и SEO</h2>
    <?php if (sszv_other_seo_plugin()): ?><p><em>Пронајден е друг SEO приклучок — мета описот и JSON-LD од овој приклучок се исклучени за да нема дупликати.</em></p><?php endif; ?>
    <table class="form-table">
      <tr><th>Структурирани податоци</th><td><label><input type="checkbox" name="seo_jsonld" value="1" <?php checked($o['seo_jsonld'], 1); ?>> NewsArticle, Organization, Breadcrumbs (Google „Топ вести“)</label></td></tr>
      <tr><th>Мета опис</th><td><label><input type="checkbox" name="seo_meta" value="1" <?php checked($o['seo_meta'], 1); ?>> Автоматски опис за вести, категории и почетна</label></td></tr>
      <tr><th>Google News sitemap</th><td><label><input type="checkbox" name="news_sitemap" value="1" <?php checked($o['news_sitemap'], 1); ?>> <a href="<?php echo esc_url(home_url('/news-sitemap.xml')); ?>" target="_blank"><?php echo esc_html(home_url('/news-sitemap.xml')); ?></a></label>
        <p class="description">Додај го во Google Search Console → Sitemaps (заедно со <code>wp-sitemap.xml</code>).</p></td></tr>
      <tr><th>IndexNow</th><td><label><input type="checkbox" name="indexnow" value="1" <?php checked($o['indexnow'], 1); ?>> Веднаш извести ги Bing/Yandex за секоја нова вест</label></td></tr>
    </table>
    <?php submit_button('Зачувај'); ?>
  </form>

  <h2>Дневник</h2>
  <pre style="background:#fff;border:1px solid #ccd0d4;padding:10px;max-height:320px;overflow:auto"><?php echo esc_html(implode("\n", (array)get_option('sszv_log', [])) ?: 'Празно.'); ?></pre>
</div>
<?php
}

// --- Кутија во уредувачот ------------------------------------------------

add_action('add_meta_boxes_post', function () {
    add_meta_box('sszv_fb', 'Facebook', function ($post) {
        $mode = get_post_meta($post->ID, SSZV_META_FB_MODE, true);
        $id = get_post_meta($post->ID, SSZV_META_FB_ID, true);
        $err = get_post_meta($post->ID, SSZV_META_FB_ERR, true);
        wp_nonce_field('sszv_meta', 'sszv_meta_nonce');
        if ($id) {
            echo '<p>✓ Објавено на Facebook.</p>';
        }
        if ($err) {
            echo '<p style="color:#b32d2e">Грешка: ' . esc_html($err) . '</p>';
        }
        echo '<select name="sszv_fb_mode" style="width:100%">'
           . '<option value="">Автоматски (според категорија)</option>'
           . '<option value="yes"' . selected($mode, 'yes', false) . '>Да — објави на Facebook</option>'
           . '<option value="no"' . selected($mode, 'no', false) . '>Не — не објавувај</option></select>';
        if (!sszv_fb_ready()) {
            echo '<p class="description">Facebook не е поставен: Поставки → Saymon Sez Вести+.</p>';
        }
    }, 'post', 'side');
});

add_action('save_post_post', function ($post_id) {
    if (!isset($_POST['sszv_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sszv_meta_nonce'])), 'sszv_meta')
        || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    $mode = sanitize_key(wp_unslash($_POST['sszv_fb_mode'] ?? ''));
    in_array($mode, ['yes', 'no'], true) ? update_post_meta($post_id, SSZV_META_FB_MODE, $mode) : delete_post_meta($post_id, SSZV_META_FB_MODE);
});

// --- Колона и акција „Сподели на FB“ во листата вести ----------------------

add_filter('manage_post_posts_columns', function ($cols) {
    $cols['sszv_fb'] = 'FB';
    return $cols;
});

add_action('manage_post_posts_custom_column', function ($col, $post_id) {
    if ($col !== 'sszv_fb') {
        return;
    }
    if (get_post_meta($post_id, SSZV_META_FB_ID, true)) {
        echo '<span title="Објавено на Facebook">📘</span>';
    } elseif ($e = get_post_meta($post_id, SSZV_META_FB_ERR, true)) {
        echo '<span title="' . esc_attr($e) . '">⚠️</span>';
    } else {
        echo '—';
    }
}, 10, 2);

add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type === 'post' && $post->post_status === 'publish' && sszv_fb_ready()
        && current_user_can('edit_post', $post->ID) && !get_post_meta($post->ID, SSZV_META_FB_ID, true)) {
        $url = wp_nonce_url(admin_url('admin-post.php?action=sszv_share&post=' . $post->ID), 'sszv_share_' . $post->ID);
        $actions['sszv_share'] = '<a href="' . esc_url($url) . '" onclick="return confirm(\'Да се објави на Facebook?\')">📘 Сподели на FB</a>';
    }
    return $actions;
}, 10, 2);

add_action('admin_post_sszv_share', function () {
    $id = (int)($_GET['post'] ?? 0);
    check_admin_referer('sszv_share_' . $id);
    if (!current_user_can('edit_post', $id) || !($post = get_post($id))) {
        wp_die('Забрането');
    }
    $r = sszv_fb_share($post);
    set_transient('sszv_notice_' . get_current_user_id(), is_wp_error($r) ? 'Facebook грешка: ' . $r->get_error_message() : '✓ Објавено на Facebook: ' . $post->post_title, 60);
    wp_safe_redirect(wp_get_referer() ?: admin_url('edit.php'));
    exit;
});

add_action('admin_notices', function () {
    $k = 'sszv_notice_' . get_current_user_id();
    if ($n = get_transient($k)) {
        delete_transient($k);
        echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($n) . '</p></div>';
    }
});
