<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/seo.php';

$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$path = '/' . trim($path, '/');
// Локален тест со `php -S`: постоечките датотеки (assets, admin.php) се служат директно.
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}
$page = max(1, (int)($_GET['strana'] ?? 1));
$per = 24;

function not_found(): void
{
    http_response_code(404);
    page_header(['title' => 'Страницата не е пронајдена', 'noindex' => true]);
    echo '<section class="box"><h1>404 — Страницата не е пронајдена</h1><p>Можеби веста е отстранета. <a href="/">Кон почетна</a></p></section>';
    echo grid(posts_where('city = :c', [':c' => 'tetovo'], 6));
    page_footer();
}

// --- Технички URL-а ----------------------------------------------------------
if ($path === '/sitemap.xml') {
    xml_out(sitemap_xml());
    return;
}
if ($path === '/news-sitemap.xml') {
    xml_out(news_sitemap_xml());
    return;
}
if ($path === '/rss.xml' || preg_match('~^/grad/([a-z]+)/rss\.xml$~', $path, $m)) {
    $city = $m[1] ?? null;
    $posts = $city && isset(CITIES[$city]) ? posts_where('city = :c', [':c' => $city], 40) : posts_where('1', [], 40);
    header('Content-Type: application/rss+xml; charset=utf-8');
    echo rss_xml($posts, cfg('site_name') . ($city ? ' — ' . CITIES[$city] : ''), base_url($city ? '/grad/' . $city : '/'));
    return;
}
if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo robots_txt();
    return;
}
if ($path === '/' . setting('indexnow_key') . '.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo setting('indexnow_key');
    return;
}
if ($path === '/cron') {
    // За cPanel cron преку wget/curl: /cron?kluc=ТАЈНА
    header('Content-Type: text/plain; charset=utf-8');
    if (!hash_equals((string)setting('cron_secret'), (string)($_GET['kluc'] ?? ''))) {
        http_response_code(403);
        echo 'forbidden';
        return;
    }
    require_once __DIR__ . '/inc/fetcher.php';
    ignore_user_abort(true);
    echo json_encode(run_fetch());
    return;
}

// --- Почетна -----------------------------------------------------------------
if ($path === '/') {
    $tetovo = posts_where('city = :c', [':c' => 'tetovo'], 9);
    $gostivar = posts_where('city = :c', [':c' => 'gostivar'], 6);
    $polog = posts_where('city = :c', [':c' => 'polog'], 4);
    $mk = posts_where('city = :c', [':c' => 'makedonija'], 8);
    $important = posts_where('is_important = 1 AND published_at > :d', [':d' => time() - 3 * 86400], 1);
    page_header(['title' => null, 'jsonld' => site_jsonld()], 'home');
    echo '<h1 class="sr">Вести Тетово, Гостивар и Полог — ' . e(cfg('site_name')) . '</h1>';
    if ($important) {
        echo '<section class="breaking"><span>ВАЖНО</span><a href="' . e(post_path($important[0])) . '">' . e($important[0]['title']) . '</a></section>';
    }
    $sections = [
        ['tetovo', 'Вести од Тетово', $tetovo, 1],
        ['gostivar', 'Вести од Гостивар', $gostivar, 0],
        ['polog', 'Полог', $polog, 0],
        ['makedonija', 'Македонија', $mk, 0],
    ];
    foreach ($sections as [$slug, $label, $list, $big]) {
        if (!$list) {
            continue;
        }
        echo '<section class="sec"><h2><a href="/grad/' . $slug . '">' . e($label) . '</a></h2>' . grid($list, $big) . '</section>';
    }
    foreach (['kultura', 'sport', 'zanimlivosti'] as $cat) {
        $list = posts_where('category = :c', [':c' => $cat], 4);
        if ($list) {
            echo '<section class="sec"><h2><a href="/kategorija/' . $cat . '">' . e(CATEGORIES[$cat]) . '</a></h2>' . grid($list) . '</section>';
        }
    }
    if (!$tetovo && !$gostivar && !$mk) {
        echo '<section class="box"><p>Сè уште нема вести. Најави се во <a href="/admin.php">админ панелот</a> и кликни „Собери вести сега“.</p></section>';
    }
    page_footer();
    return;
}

// --- Град / Категорија -------------------------------------------------------
$listPages = [
    'grad' => [CITIES, 'city', [
        'tetovo'     => 'Најнови вести од Тетово денес — настани, општина Тетово, култура и спорт (КФ Шкендија). Сè за Тетово на едно место.',
        'gostivar'   => 'Најнови вести од Гостивар — општина Гостивар, настани, култура и спорт.',
        'polog'      => 'Вести од Полошкиот регион: Тетово, Гостивар, Јегуновце, Теарце, Желино, Боговиње, Брвеница, Врапчиште и Маврово.',
        'makedonija' => 'Најважните вести од Македонија — политика, економија, култура, спорт и занимливости.',
    ]],
    'kategorija' => [CATEGORIES, 'category', [
        'vesti'        => 'Најнови вести од Тетово, Гостивар, Полог и Македонија.',
        'kultura'      => 'Култура во Тетово, Гостивар и Македонија — концерти, изложби, театар, фестивали.',
        'sport'        => 'Спорт од Тетово и Гостивар — Шкендија, Тетекс и македонскиот спорт.',
        'zanimlivosti' => 'Занимливости, туризам и интересни приказни од Полог и Македонија.',
    ]],
];
if (preg_match('~^/(grad|kategorija)/([a-z]+)$~', $path, $m) && isset($listPages[$m[1]][0][$m[2]])) {
    [$names, $col, $descs] = $listPages[$m[1]];
    $name = $names[$m[2]];
    $posts = posts_where("$col = :v", [':v' => $m[2]], $per + 1, ($page - 1) * $per);
    $more = count($posts) > $per;
    $posts = array_slice($posts, 0, $per);
    if (!$posts && $page > 1) {
        not_found();
        return;
    }
    $h1 = $m[1] === 'grad' ? ($m[2] === 'polog' ? 'Вести од Полог' : 'Вести ' . $name) : $name;
    $base = '/' . $m[1] . '/' . $m[2];
    page_header([
        'title'       => $h1 . ($m[1] === 'grad' && $m[2] !== 'makedonija' ? ' денес — најнови информации' : '') . ($page > 1 ? " — страна $page" : ''),
        'description' => $descs[$m[2]],
        'canonical'   => base_url($base . ($page > 1 ? '?strana=' . $page : '')),
    ], $m[2]);
    echo '<header class="list-head"><h1>' . e($h1) . '</h1><p>' . e($descs[$m[2]]) . '</p></header>';
    echo $posts ? grid($posts, $page === 1 ? 2 : 0) : '<p class="box">Нема вести во оваа категорија.</p>';
    echo pager($page, $more, $base);
    page_footer();
    return;
}

// --- Вест --------------------------------------------------------------------
if (preg_match('~^/vest/(\d+)(?:-([a-z0-9-]*))?$~', $path, $m)) {
    $p = q1('SELECT * FROM posts WHERE id = ? AND is_published = 1', [(int)$m[1]]);
    if (!$p) {
        not_found();
        return;
    }
    if (($m[2] ?? '') !== $p['slug']) {
        header('Location: ' . post_url($p), true, 301);
        return;
    }
    $desc = $p['excerpt'] !== '' ? $p['excerpt'] : plain_text($p['body'], 300);
    $cityName = CITIES[$p['city']] ?? 'Македонија';
    page_header([
        'title'       => $p['title'],
        'description' => $desc !== '' ? $desc : $p['title'] . ' — вести ' . $cityName,
        'canonical'   => post_url($p),
        'image'       => $p['image'] ? abs_image($p['image']) : null,
        'type'        => 'article',
        'jsonld'      => article_jsonld($p),
    ], $p['city']);
    $share = 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode(post_url($p));
    ?>
<article class="post">
  <nav class="crumbs"><a href="/">Почетна</a> › <a href="/grad/<?= e($p['city']) ?>"><?= e($cityName) ?></a> › <a href="/kategorija/<?= e($p['category']) ?>"><?= e(CATEGORIES[$p['category']] ?? '') ?></a></nav>
  <h1><?= e($p['title']) ?></h1>
  <div class="meta">
    <time datetime="<?= date('c', (int)$p['published_at']) ?>"><?= e(mk_date((int)$p['published_at'])) ?></time>
    <?php if ($p['is_auto'] && $p['source_name']): ?> · Извор: <strong><?= e($p['source_name']) ?></strong><?php endif; ?>
  </div>
  <?php if ($p['image']): ?><figure class="hero"><img src="<?= e($p['image']) ?>" alt="<?= e($p['title']) ?>" referrerpolicy="no-referrer" onerror="this.parentNode.remove()"></figure><?php endif; ?>
  <div class="content">
    <?php if ($p['body'] !== ''): ?>
      <?= render_body($p['body']) ?>
    <?php elseif ($p['excerpt'] !== ''): ?>
      <p class="lead"><?= e($p['excerpt']) ?></p>
    <?php endif; ?>
    <?php if ($p['is_auto'] && $p['source_url']): ?>
      <p><a class="btn" href="<?= e($p['source_url']) ?>" target="_blank" rel="noopener">Прочитај ја целата вест на <?= e($p['source_name'] ?: 'изворот') ?> →</a></p>
    <?php endif; ?>
  </div>
  <p class="share"><a class="btn fb" href="<?= e($share) ?>" target="_blank" rel="noopener">Сподели на Facebook</a></p>
</article>
<?php
    $rel = posts_where('city = :c AND id != :id', [':c' => $p['city'], ':id' => $p['id']], 6);
    if ($rel) {
        echo '<section class="sec"><h2>Други вести од ' . e($cityName) . '</h2>' . grid($rel) . '</section>';
    }
    page_footer();
    return;
}

// --- Пребарување -------------------------------------------------------------
if ($path === '/prebaruvanje') {
    $term = trim((string)($_GET['q'] ?? ''));
    $posts = [];
    if (mb_strlen($term) >= 2) {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
        $posts = posts_where("title LIKE :q ESCAPE '\\' OR excerpt LIKE :q ESCAPE '\\' OR body LIKE :q ESCAPE '\\'", [':q' => $like], 48);
    }
    page_header(['title' => 'Пребарување: ' . $term, 'noindex' => true]);
    echo '<header class="list-head"><h1>Пребарување: „' . e($term) . '“</h1></header>';
    echo $posts ? grid($posts) : '<p class="box">Нема резултати.</p>';
    page_footer();
    return;
}

// --- Радио -------------------------------------------------------------------
if ($path === '/radio') {
    page_header(['title' => 'Радио Saymon Sez — слушај онлајн', 'description' => 'Онлајн радио Saymon Sez — музика 24/7.'], 'radio');
    ?>
<section class="box radio">
  <h1>📻 Радио <?= e(cfg('site_name')) ?></h1>
  <div id="player"></div>
  <p id="now" class="small"></p>
  <div class="controls">
    <button type="button" class="btn" onclick="playRadio()">▶️ Плеј</button>
    <button type="button" class="btn" onclick="stopRadio()">⏹ Стоп</button>
    <button type="button" class="btn" onclick="nextSong()">⏭ Следна</button>
  </div>
</section>
<script>
window.RADIO = <?= json_encode(['playlist' => array_values(cfg('radio_playlist')), 'jingle' => cfg('radio_jingle')]) ?>;
</script>
<script src="https://www.youtube.com/iframe_api" async></script>
<script src="/assets/radio.js"></script>
<?php
    page_footer();
    return;
}

not_found();
