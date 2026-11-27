<?php
declare(strict_types=1);

/** Известува Bing, Yandex, Seznam итн. за нови URL-а (IndexNow). */
function indexnow_ping(array $urls): void
{
    if (!cfg('indexnow_enabled') || !$urls) {
        return;
    }
    $key = (string)setting('indexnow_key');
    $host = (string)parse_url(base_url(), PHP_URL_HOST);
    $r = http_request('https://api.indexnow.org/indexnow', [
        'timeout' => 10,
        'headers' => ['Content-Type: application/json; charset=utf-8'],
        'post'    => json_encode([
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => base_url('/' . $key . '.txt'),
            'urlList'     => array_values(array_unique($urls)),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ]);
    log_line('IndexNow: ' . count($urls) . ' URL → HTTP ' . $r['status']);
}

function xml_out(string $xml): void
{
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=600');
    echo $xml;
}

function sitemap_xml(): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
       . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
    $add = function (string $loc, int $ts, string $img = '') use (&$x) {
        $x .= '<url><loc>' . e($loc) . '</loc><lastmod>' . date('c', $ts) . '</lastmod>';
        if ($img !== '') {
            $x .= '<image:image><image:loc>' . e($img) . '</image:loc></image:image>';
        }
        $x .= "</url>\n";
    };
    $latest = (int)(q1('SELECT MAX(updated_at) m FROM posts WHERE is_published = 1')['m'] ?? time());
    $add(base_url('/'), $latest);
    foreach (CITIES as $slug => $_) {
        $add(base_url('/grad/' . $slug), $latest);
    }
    foreach (CATEGORIES as $slug => $_) {
        $add(base_url('/kategorija/' . $slug), $latest);
    }
    $add(base_url('/radio'), $latest);
    foreach (posts_where('1', [], 5000) as $p) {
        $add(post_url($p), (int)$p['updated_at'], $p['image'] ? abs_image($p['image']) : '');
    }
    return $x . '</urlset>';
}

/** Google News sitemap — само вести од последните 48 часа. */
function news_sitemap_xml(): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
       . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
    foreach (posts_where('published_at >= :since', [':since' => time() - 48 * 3600], 1000) as $p) {
        $x .= '<url><loc>' . e(post_url($p)) . '</loc><news:news><news:publication><news:name>'
            . e(cfg('site_name')) . '</news:name><news:language>mk</news:language></news:publication>'
            . '<news:publication_date>' . date('c', (int)$p['published_at']) . '</news:publication_date>'
            . '<news:title>' . e($p['title']) . "</news:title></news:news></url>\n";
    }
    return $x . '</urlset>';
}

function rss_xml(array $posts, string $title, string $link): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
       . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/"><channel>'
       . '<title>' . e($title) . '</title><link>' . e($link) . '</link>'
       . '<atom:link href="' . e(base_url('/rss.xml')) . '" rel="self" type="application/rss+xml"/>'
       . '<description>' . e(cfg('site_description')) . '</description><language>mk</language>' . "\n";
    foreach ($posts as $p) {
        $desc = $p['excerpt'] !== '' ? $p['excerpt'] : plain_text($p['body'], 400);
        $x .= '<item><title>' . e($p['title']) . '</title><link>' . e(post_url($p)) . '</link>'
            . '<guid isPermaLink="true">' . e(post_url($p)) . '</guid>'
            . '<pubDate>' . date(DATE_RSS, (int)$p['published_at']) . '</pubDate>'
            . '<category>' . e(CITIES[$p['city']] ?? '') . '</category><category>' . e(CATEGORIES[$p['category']] ?? '') . '</category>'
            . '<description>' . e($desc) . '</description>'
            . ($p['image'] ? '<media:content url="' . e(abs_image($p['image'])) . '" medium="image"/>' : '')
            . "</item>\n";
    }
    return $x . '</channel></rss>';
}

function robots_txt(): string
{
    return "User-agent: *\nAllow: /\nDisallow: /admin.php\nDisallow: /prebaruvanje\nDisallow: /cron\n\n"
         . 'Sitemap: ' . base_url('/sitemap.xml') . "\n"
         . 'Sitemap: ' . base_url('/news-sitemap.xml') . "\n";
}

function abs_image(string $img): string
{
    return is_https_url($img) ? $img : base_url($img);
}

/** JSON-LD за статија (Google ги прикажува во „Топ вести“). */
function article_jsonld(array $p): string
{
    $img = $p['image'] ? abs_image($p['image']) : base_url('/assets/og-default.png');
    $data = [
        '@context'         => 'https://schema.org',
        '@type'            => 'NewsArticle',
        'headline'         => mb_substr($p['title'], 0, 110),
        'description'      => $p['excerpt'] !== '' ? $p['excerpt'] : plain_text($p['body'], 300),
        'image'            => [$img],
        'datePublished'    => date('c', (int)$p['published_at']),
        'dateModified'     => date('c', (int)$p['updated_at']),
        'inLanguage'       => 'mk',
        'mainEntityOfPage' => post_url($p),
        'articleSection'   => CATEGORIES[$p['category']] ?? 'Вести',
        'contentLocation'  => ['@type' => 'Place', 'name' => (CITIES[$p['city']] ?? 'Македонија') . ', Северна Македонија'],
        'author'           => $p['is_auto'] && $p['source_name'] !== ''
            ? ['@type' => 'Organization', 'name' => $p['source_name']]
            : ['@type' => 'Organization', 'name' => cfg('site_name'), 'url' => base_url('/')],
        'publisher'        => [
            '@type' => 'Organization',
            'name'  => cfg('site_name'),
            'logo'  => ['@type' => 'ImageObject', 'url' => base_url('/assets/logo-512.png')],
        ],
    ];
    if ($p['is_auto'] && $p['source_url'] !== '') {
        $data['isBasedOn'] = $p['source_url'];
    }
    $crumbs = [
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Почетна', 'item' => base_url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => CITIES[$p['city']] ?? 'Македонија', 'item' => base_url('/grad/' . $p['city'])],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $p['title']],
        ],
    ];
    return jsonld($data) . jsonld($crumbs);
}

function site_jsonld(): string
{
    return jsonld([
        '@context' => 'https://schema.org',
        '@graph'   => [
            [
                '@type'  => 'NewsMediaOrganization',
                '@id'    => base_url('/#org'),
                'name'   => cfg('site_name'),
                'url'    => base_url('/'),
                'logo'   => base_url('/assets/logo-512.png'),
                'sameAs' => array_values(array_filter([(string)setting('facebook_url')])),
                'areaServed' => ['Тетово', 'Гостивар', 'Полог', 'Северна Македонија'],
            ],
            [
                '@type'           => 'WebSite',
                'name'            => cfg('site_name'),
                'url'             => base_url('/'),
                'inLanguage'      => 'mk',
                'publisher'       => ['@id' => base_url('/#org')],
                'potentialAction' => [
                    '@type'       => 'SearchAction',
                    'target'      => base_url('/prebaruvanje?q={q}'),
                    'query-input' => 'required name=q',
                ],
            ],
        ],
    ]);
}

function jsonld(array $d): string
{
    return '<script type="application/ld+json">'
         . json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
         . "</script>\n";
}
