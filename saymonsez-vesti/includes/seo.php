<?php
/**
 * SEO за Google: мета опис, NewsArticle / Organization JSON-LD, Google News
 * sitemap, IndexNow и посилни robots директиви. Open Graph го остава на Jetpack.
 */

defined('ABSPATH') || exit;

/** Ако има посебен SEO приклучок, не дуплирај мета опис и JSON-LD. */
function sszv_other_seo_plugin(): bool
{
    return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION')
        || defined('SEOPRESS_VERSION') || defined('THE_SEO_FRAMEWORK_VERSION');
}

/** Опис на категориите кога нема свој опис во WordPress. */
function sszv_category_fallback(string $slug, string $name): string
{
    $map = [
        'tetovo'  => 'Најнови вести од Тетово денес: настани, Општина Тетово, хроника, култура и спорт (Шкендија, Тетекс). Сè за Тетово на едно место.',
        'region'  => 'Вести од Полошкиот регион — Тетово, Гостивар, Јегуновце, Теарце, Желино, Боговиње, Брвеница, Врапчиште и Маврово и Ростуше.',
        'lokalno' => 'Локални вести од Тетово, Гостивар и Полог — што се случува во вашиот град денес.',
        'hronika' => 'Хроника Тетово и Гостивар — билтен на МВР, сообраќајни несреќи и настани од Полог.',
        'sport'   => 'Спорт од Тетово, Гостивар и Македонија — Шкендија, Тетекс, Арсими, резултати и најави.',
        'kultura' => 'Култура во Тетово и Гостивар — концерти, изложби, театар и манифестации.',
    ];
    return $map[$slug] ?? ('Вести: ' . $name . ' — Тетово, Гостивар, Полог и Македонија на Saymon Sez.');
}

function sszv_description(): string
{
    if (is_front_page() || is_home()) {
        $d = 'Saymon Sez — најнови вести од Тетово, Гостивар и Полог, како и најважното од Македонија: хроника, култура, спорт и занимливости.';
    } elseif (is_singular()) {
        $p = get_queried_object();
        $d = has_excerpt($p) ? $p->post_excerpt : wp_strip_all_tags(strip_shortcodes($p->post_content));
    } elseif (is_category() || is_tag() || is_tax()) {
        $t = get_queried_object();
        $d = trim(wp_strip_all_tags(term_description($t))) ?: sszv_category_fallback($t->slug, $t->name);
    } else {
        return '';
    }
    $d = trim(preg_replace('/\s+/u', ' ', html_entity_decode($d, ENT_QUOTES, 'UTF-8')));
    return mb_strlen($d) > 158 ? rtrim(mb_substr($d, 0, mb_strrpos(mb_substr($d, 0, 158), ' ') ?: 158), ' ,.;:') . '…' : $d;
}

add_action('wp_head', function () {
    if (sszv_other_seo_plugin()) {
        return;
    }
    if ((int)sszv_opt('seo_meta') === 1 && ($d = sszv_description()) !== '') {
        echo '<meta name="description" content="' . esc_attr($d) . '" />' . "\n";
    }
    if ((int)sszv_opt('seo_jsonld') === 1) {
        foreach (sszv_jsonld() as $node) {
            echo '<script type="application/ld+json">' . wp_json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "</script>\n";
        }
    }
}, 2);

// Google може да прикажува подолги извадоци и големи слики/видеа.
add_filter('wp_robots', function ($r) {
    if (!empty($r['noindex'])) {
        return $r;
    }
    $r['max-image-preview'] = 'large';
    $r['max-snippet'] = '-1';
    $r['max-video-preview'] = '-1';
    return $r;
}, 20);

function sszv_logo_url(): string
{
    return get_site_icon_url(512) ?: '';
}

function sszv_org(): array
{
    $org = [
        '@type' => 'NewsMediaOrganization',
        '@id'   => home_url('/#org'),
        'name'  => 'Saymon Sez',
        'alternateName' => get_bloginfo('name'),
        'url'   => home_url('/'),
        'areaServed' => ['Тетово', 'Гостивар', 'Полог', 'Северна Македонија'],
    ];
    if ($logo = sszv_logo_url()) {
        $org['logo'] = ['@type' => 'ImageObject', 'url' => $logo];
    }
    if ($fb = sszv_opt('fb_page_url')) {
        $org['sameAs'] = [$fb];
    }
    return $org;
}

function sszv_jsonld(): array
{
    $out = [];
    if (is_front_page() || is_home()) {
        $out[] = [
            '@context' => 'https://schema.org',
            '@graph'   => [
                sszv_org(),
                [
                    '@type'      => 'WebSite',
                    '@id'        => home_url('/#website'),
                    'name'       => 'Saymon Sez',
                    'url'        => home_url('/'),
                    'inLanguage' => 'mk',
                    'publisher'  => ['@id' => home_url('/#org')],
                    'potentialAction' => [
                        '@type'       => 'SearchAction',
                        'target'      => home_url('/?s={search_term_string}'),
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
    }
    if (is_singular('post')) {
        $p = get_queried_object();
        $cats = get_the_category($p->ID);
        $img = get_the_post_thumbnail_url($p, 'full');
        $article = [
            '@context'         => 'https://schema.org',
            '@type'            => 'NewsArticle',
            'headline'         => mb_substr(html_entity_decode(get_the_title($p), ENT_QUOTES, 'UTF-8'), 0, 110),
            'description'      => sszv_description(),
            'datePublished'    => get_the_date('c', $p),
            'dateModified'     => get_the_modified_date('c', $p),
            'inLanguage'       => 'mk',
            'mainEntityOfPage' => get_permalink($p),
            'url'              => get_permalink($p),
            'articleSection'   => wp_list_pluck($cats, 'name'),
            // Редакцијата како автор — не го открива корисничкото име за најава.
            'author'           => [
                '@type' => 'Organization',
                'name'  => 'Редакција Saymon Sez',
                'url'   => home_url('/about/'),
            ],
            'publisher'        => ['@id' => home_url('/#org')] + sszv_org(),
            'isAccessibleForFree' => true,
        ];
        if ($img) {
            $article['image'] = [$img];
        }
        $places = taxonomy_exists('ssz_place') ? wp_get_post_terms($p->ID, 'ssz_place', ['fields' => 'names']) : [];
        if (!is_wp_error($places) && $places) {
            $article['contentLocation'] = array_map(fn($n) => ['@type' => 'Place', 'name' => $n . ', Северна Македонија'], $places);
        }
        $out[] = $article;

        $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Почетна', 'item' => home_url('/')]];
        if ($cats) {
            $primary = $cats[0];
            foreach ($cats as $c) { // Тетово има предност за патеката
                if ($c->slug === 'tetovo') {
                    $primary = $c;
                }
            }
            $crumbs[] = ['@type' => 'ListItem', 'position' => 2, 'name' => $primary->name, 'item' => get_category_link($primary)];
        }
        $crumbs[] = ['@type' => 'ListItem', 'position' => count($crumbs) + 1, 'name' => html_entity_decode(get_the_title($p), ENT_QUOTES, 'UTF-8')];
        $out[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs];
    }
    if (is_category()) {
        $t = get_queried_object();
        $out[] = [
            '@context'    => 'https://schema.org',
            '@type'       => 'CollectionPage',
            'name'        => 'Вести ' . $t->name,
            'url'         => get_category_link($t),
            'description' => sszv_description(),
            'inLanguage'  => 'mk',
            'isPartOf'    => ['@id' => home_url('/#website')],
        ];
    }
    return $out;
}

// --- Наслови, canonical и индексирање на архивите (1.0.4) ------------------

/** Наслови за категориите што се бараат на Google („вести Тетово денес“…). */
function sszv_category_title(string $slug, string $name): string
{
    $map = [
        'tetovo'  => 'Вести од Тетово денес',
        'region'  => 'Вести од Гостивар и Полог',
        'lokalno' => 'Локални вести Тетово и Гостивар',
        'hronika' => 'Хроника Тетово и Гостивар — МВР билтен',
        'sport'   => 'Спорт Тетово и Гостивар — Шкендија, Тетекс, Арсими',
        'kultura' => 'Култура Тетово и Гостивар — настани',
        'makedonija' => 'Вести од Македонија денес',
    ];
    return $map[$slug] ?? ('Вести: ' . $name);
}

add_filter('document_title_parts', function ($parts) {
    if (sszv_other_seo_plugin()) {
        return $parts;
    }
    if (is_category()) {
        $t = get_queried_object();
        $parts['title'] = sszv_category_title($t->slug, $t->name);
        $parts['site'] = 'Saymon Sez';
    } elseif (is_home() && !is_front_page()) {
        $parts['title'] = 'Вести од Тетово, Гостивар и Полог денес';
        $parts['site'] = 'Saymon Sez';
    } elseif (is_singular('post')) {
        $parts['site'] = 'Saymon Sez';
    }
    return $parts;
}, 20);

/** Чист canonical (без ?ssz_lang и слично) за листите со вести. */
function sszv_archive_canonical(): string
{
    $url = '';
    if (is_category() || is_tag() || is_tax()) {
        $l = get_term_link(get_queried_object());
        $url = is_wp_error($l) ? '' : $l;
    } elseif (is_home() && !is_front_page()) {
        $url = get_permalink((int)get_option('page_for_posts'));
    }
    $paged = (int)get_query_var('paged');
    if ($url && $paged > 1) {
        $url = get_pagenum_link($paged, false);
        $url = remove_query_arg(['ssz_lang'], $url);
    }
    return (string)$url;
}

add_action('wp_head', function () {
    if (sszv_other_seo_plugin() || is_singular()) {
        return; // поединечните страници веќе имаат canonical од WordPress
    }
    if ($c = sszv_archive_canonical()) {
        echo '<link rel="canonical" href="' . esc_url($c) . '" />' . "\n";
    }
}, 1);

// Местата (ssz_place) ги дуплираат категориите, а пребарувањето е тенка
// содржина — Google нека ги следи линковите, но да не ги индексира.
add_filter('wp_robots', function ($r) {
    if (is_tax('ssz_place') || is_search() || is_author()) {
        $r['noindex'] = true;
        $r['follow'] = true;
        unset($r['max-image-preview'], $r['max-snippet'], $r['max-video-preview']);
    }
    return $r;
}, 30);

// Sitemap: без страници со корисници, места и системски типови.
add_filter('wp_sitemaps_add_provider', function ($provider, $name) {
    return $name === 'users' ? false : $provider;
}, 10, 2);
add_filter('wp_sitemaps_taxonomies', function ($t) {
    unset($t['ssz_place'], $t['product_tag']);
    return $t;
});
add_filter('wp_sitemaps_post_types', function ($t) {
    unset($t['mailpoet_page']);
    return $t;
});

// Безбедност: не ги откривај корисничките имиња (автор-архиви и REST).
add_action('template_redirect', function () {
    if (is_author() || (isset($_GET['author']) && !is_admin())) {
        wp_safe_redirect(home_url('/news/'), 301);
        exit;
    }
}, 1);
add_filter('rest_endpoints', function ($e) {
    if (!is_user_logged_in()) {
        unset($e['/wp/v2/users'], $e['/wp/v2/users/(?P<id>[\d]+)']);
    }
    return $e;
});
add_filter('oembed_response_data', function ($d) {
    unset($d['author_name'], $d['author_url']);
    return $d;
});

// --- Google News sitemap + IndexNow клуч ----------------------------------

function sszv_register_rewrites(): void
{
    add_rewrite_rule('^news-sitemap\.xml$', 'index.php?sszv_news_sitemap=1', 'top');
    add_rewrite_rule('^([a-z0-9]{32})\.txt$', 'index.php?sszv_indexnow=$matches[1]', 'top');
}
add_action('init', 'sszv_register_rewrites');

add_filter('query_vars', function ($v) {
    $v[] = 'sszv_news_sitemap';
    $v[] = 'sszv_indexnow';
    return $v;
});

add_action('template_redirect', function () {
    if (get_query_var('sszv_news_sitemap') && (int)sszv_opt('news_sitemap') === 1) {
        sszv_news_sitemap();
        exit;
    }
    $k = get_query_var('sszv_indexnow');
    if ($k && hash_equals((string)sszv_opt('indexnow_key'), (string)$k)) {
        header('Content-Type: text/plain; charset=utf-8');
        echo esc_html($k);
        exit;
    }
}, 0);

function sszv_news_sitemap(): void
{
    $posts = get_posts([
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => 1000,
        'date_query'     => [['after' => gmdate('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS), 'column' => 'post_date_gmt']],
        'no_found_rows'  => true,
    ]);
    status_header(200);
    header('Content-Type: application/xml; charset=utf-8');
    header('X-Robots-Tag: noindex, follow');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
    foreach ($posts as $p) {
        echo '<url><loc>' . esc_url(get_permalink($p)) . '</loc><news:news><news:publication>'
            . '<news:name>Saymon Sez</news:name><news:language>mk</news:language></news:publication>'
            . '<news:publication_date>' . esc_html(get_the_date('c', $p)) . '</news:publication_date>'
            . '<news:title>' . esc_html(html_entity_decode(get_the_title($p), ENT_QUOTES, 'UTF-8')) . '</news:title>'
            . "</news:news></url>\n";
    }
    echo '</urlset>';
}

add_filter('robots_txt', function ($out, $public) {
    if ($public && (int)sszv_opt('news_sitemap') === 1 && strpos($out, 'news-sitemap.xml') === false) {
        $out .= "\nSitemap: " . home_url('/news-sitemap.xml') . "\n";
    }
    return $out;
}, 20, 2);

// IndexNow: веднаш извести Bing, Yandex, Seznam… за нова вест.
add_action('transition_post_status', function ($new, $old, $post) {
    if ($new !== 'publish' || $old === 'publish' || $post->post_type !== 'post' || (int)sszv_opt('indexnow') !== 1) {
        return;
    }
    wp_schedule_single_event(time() + 60, 'sszv_indexnow_ping', [(int)$post->ID]);
}, 10, 3);

add_action('sszv_indexnow_ping', function ($post_id) {
    $key = (string)sszv_opt('indexnow_key');
    $post = get_post((int)$post_id);
    if ($key === '' || !$post || $post->post_status !== 'publish') {
        return;
    }
    $urls = [get_permalink($post), home_url('/')];
    foreach (get_the_category($post->ID) as $c) {
        $urls[] = get_category_link($c);
    }
    $res = wp_remote_post('https://api.indexnow.org/indexnow', [
        'timeout' => 15,
        'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
        'body'    => wp_json_encode([
            'host'        => wp_parse_url(home_url(), PHP_URL_HOST),
            'key'         => $key,
            'keyLocation' => home_url('/' . $key . '.txt'),
            'urlList'     => array_values(array_unique($urls)),
        ]),
    ]);
    sszv_log('IndexNow ' . (is_wp_error($res) ? 'грешка: ' . $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($res)) . ' — ' . $post->post_title);
});
