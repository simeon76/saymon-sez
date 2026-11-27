<?php
declare(strict_types=1);

/**
 * $meta: title, description, canonical, image, type, jsonld, noindex
 */
function page_header(array $meta = [], string $active = ''): void
{
    $site = cfg('site_name');
    $title = isset($meta['title']) ? $meta['title'] . ' | ' . $site : $site . ' — ' . cfg('site_tagline');
    $desc = $meta['description'] ?? cfg('site_description');
    $canon = $meta['canonical'] ?? base_url(strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
    $image = $meta['image'] ?? base_url('/assets/og-default.png');
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="mk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e(mb_substr($desc, 0, 300)) ?>">
<link rel="canonical" href="<?= e($canon) ?>">
<?php if (!empty($meta['noindex'])): ?><meta name="robots" content="noindex, follow">
<?php else: ?><meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1">
<?php endif; ?>
<meta property="og:site_name" content="<?= e($site) ?>">
<meta property="og:locale" content="mk_MK">
<meta property="og:type" content="<?= e($meta['type'] ?? 'website') ?>">
<meta property="og:title" content="<?= e($meta['title'] ?? $site) ?>">
<meta property="og:description" content="<?= e(mb_substr($desc, 0, 300)) ?>">
<meta property="og:url" content="<?= e($canon) ?>">
<meta property="og:image" content="<?= e($image) ?>">
<meta name="twitter:card" content="summary_large_image">
<?php if (cfg('google_site_verification')): ?><meta name="google-site-verification" content="<?= e(cfg('google_site_verification')) ?>">
<?php endif; ?>
<?php if (cfg('bing_site_verification')): ?><meta name="msvalidate.01" content="<?= e(cfg('bing_site_verification')) ?>">
<?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($site) ?>" href="<?= e(base_url('/rss.xml')) ?>">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/assets/logo-512.png">
<meta name="theme-color" content="#1e1e2f">
<link rel="stylesheet" href="/assets/style.css?v=1">
<?= $meta['jsonld'] ?? '' ?>
</head>
<body>
<header class="top">
  <div class="wrap top-row">
    <a class="logo" href="/" aria-label="<?= e($site) ?> — почетна"><img src="/assets/favicon.svg" width="34" height="34" alt=""><span><?= e($site) ?></span></a>
    <form class="search" action="/prebaruvanje" method="get" role="search">
      <input type="search" name="q" placeholder="Пребарај вести…" aria-label="Пребарај" value="<?= e($_GET['q'] ?? '') ?>">
    </form>
  </div>
  <nav class="wrap nav" aria-label="Главно мени">
    <a href="/" class="<?= $active === 'home' ? 'on' : '' ?>">Почетна</a>
    <?php foreach (CITIES as $slug => $name): ?>
      <a href="/grad/<?= $slug ?>" class="<?= $active === $slug ? 'on' : '' ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
    <?php foreach (CATEGORIES as $slug => $name): if ($slug === 'vesti') continue; ?>
      <a href="/kategorija/<?= $slug ?>" class="<?= $active === $slug ? 'on' : '' ?>"><?= e($name) ?></a>
    <?php endforeach; ?>
    <a href="/radio" class="<?= $active === 'radio' ? 'on' : '' ?>">📻 Радио</a>
  </nav>
</header>
<main class="wrap">
<?php
}

function page_footer(): void
{
    $fb = (string)setting('facebook_url');
    ?>
</main>
<footer class="foot">
  <div class="wrap">
    <p><strong><?= e(cfg('site_name')) ?></strong> — <?= e(cfg('site_tagline')) ?>.</p>
    <p>
      <?php foreach (CITIES as $slug => $name): ?><a href="/grad/<?= $slug ?>">Вести <?= e($name) ?></a> · <?php endforeach; ?>
      <a href="/rss.xml">RSS</a><?php if ($fb): ?> · <a href="<?= e($fb) ?>" rel="noopener me">Facebook</a><?php endif; ?>
    </p>
    <p class="small">Автоматски собраните вести се кратки изводи со линк кон оригиналниот извор. Сите права на оригиналните текстови им припаѓаат на нивните автори. © <?= date('Y') ?> <?= e(cfg('site_name')) ?></p>
  </div>
</footer>
</body>
</html>
<?php
}

function card(array $p, string $size = ''): string
{
    $img = $p['image'] !== ''
        ? '<img src="' . e($p['image']) . '" alt="' . e($p['title']) . '" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.closest(\'.card\').classList.add(\'noimg\');this.remove()">'
        : '';
    return '<article class="card ' . $size . ($img === '' ? ' noimg' : '') . '">'
        . '<a href="' . e(post_path($p)) . '" class="thumb">' . $img . '<span class="ph">' . e(CITIES[$p['city']] ?? '') . '</span></a>'
        . '<div class="card-body">'
        . '<div class="tags"><a href="/grad/' . e($p['city']) . '" class="tag city-' . e($p['city']) . '">' . e(CITIES[$p['city']] ?? '') . '</a>'
        . ($p['category'] !== 'vesti' ? ' <a href="/kategorija/' . e($p['category']) . '" class="tag">' . e(CATEGORIES[$p['category']] ?? '') . '</a>' : '')
        . '</div>'
        . '<h3><a href="' . e(post_path($p)) . '">' . e($p['title']) . '</a></h3>'
        . ($size === 'big' && $p['excerpt'] !== '' ? '<p class="ex">' . e(plain_text($p['excerpt'], 180)) . '</p>' : '')
        . '<div class="when"><time datetime="' . date('c', (int)$p['published_at']) . '">' . e(time_ago((int)$p['published_at'])) . '</time>'
        . ($p['is_auto'] && $p['source_name'] ? ' <span class="src">· ' . e($p['source_name']) . '</span>' : '')
        . '</div></div></article>';
}

function grid(array $posts, int $big = 0): string
{
    $h = '<div class="grid">';
    foreach ($posts as $i => $p) {
        $h .= card($p, $i < $big ? 'big' : '');
    }
    return $h . '</div>';
}

function pager(int $page, bool $hasMore, string $base): string
{
    $h = '<nav class="pager">';
    if ($page > 1) {
        $h .= '<a href="' . e($base . ($page > 2 ? '?strana=' . ($page - 1) : '')) . '" rel="prev">← Понови</a>';
    }
    if ($hasMore) {
        $h .= '<a href="' . e($base . '?strana=' . ($page + 1)) . '" rel="next">Постари →</a>';
    }
    return $h . '</nav>';
}
