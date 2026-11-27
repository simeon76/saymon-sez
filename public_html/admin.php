<?php
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/fetcher.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_name('ssadmin');
session_start();
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];
$hash = setting('admin_hash');
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

function back(string $msg, string $to = 'admin.php'): void
{
    $_SESSION['flash'] = $msg;
    header('Location: ' . $to);
    exit;
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Невалиден CSRF токен. Освежи ја страницата.');
    }
}

function admin_head(string $title): void
{
    echo '<!DOCTYPE html><html lang="mk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' — Админ</title>'
       . '<link rel="stylesheet" href="/assets/style.css?v=1"><link rel="icon" href="/assets/favicon.svg"></head><body class="admin"><main class="wrap">';
}

// --- Прво поставување лозинка ------------------------------------------------
if ($hash === null) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $pw = (string)($_POST['pw'] ?? '');
        if (mb_strlen($pw) < 10 || $pw !== ($_POST['pw2'] ?? '')) {
            back('Лозинката мора да има најмалку 10 знаци и двете да се исти.');
        }
        setting_set('admin_hash', password_hash($pw, PASSWORD_DEFAULT));
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        back('Лозинката е поставена. Добредојде!');
    }
    admin_head('Поставување');
    echo '<section class="box narrow"><h1>Постави админ лозинка</h1>' . ($flash ? '<p class="flash">' . e($flash) . '</p>' : '')
       . '<form method="post"><input type="hidden" name="csrf" value="' . e($csrf) . '">'
       . '<label>Нова лозинка (мин. 10 знаци)<input type="password" name="pw" required minlength="10" autocomplete="new-password"></label>'
       . '<label>Повтори<input type="password" name="pw2" required minlength="10" autocomplete="new-password"></label>'
       . '<button class="btn">Зачувај</button></form></section></main></body></html>';
    exit;
}

// --- Најава ------------------------------------------------------------------
if (isset($_GET['odjava'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}
if (empty($_SESSION['ok'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        if (password_verify((string)($_POST['pw'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['ok'] = true;
            back('Успешна најава.');
        }
        sleep(2);
        back('Погрешна лозинка.');
    }
    admin_head('Најава');
    echo '<section class="box narrow"><h1>🔐 Најава</h1>' . ($flash ? '<p class="flash">' . e($flash) . '</p>' : '')
       . '<form method="post"><input type="hidden" name="csrf" value="' . e($csrf) . '">'
       . '<label>Лозинка<input type="password" name="pw" required autofocus autocomplete="current-password"></label>'
       . '<button class="btn">Најави се</button></form></section></main></body></html>';
    exit;
}

// --- Акции -------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = $_POST['a'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $ret = (string)($_POST['ret'] ?? 'admin.php');
    if (!preg_match('~^admin\.php(\?[\w=&%-]*)?$~', $ret)) {
        $ret = 'admin.php';
    }

    if ($a === 'fetch') {
        $r = run_fetch();
        back('Собирањето заврши: ' . ($r['added'] ?? 0) . ' нови вести, ' . ($r['facebook'] ?? 0) . ' на Facebook. Детали во „Дневник“.');
    }
    if ($a === 'toggle_pub' || $a === 'toggle_imp') {
        $col = $a === 'toggle_pub' ? 'is_published' : 'is_important';
        q("UPDATE posts SET $col = 1 - $col, updated_at = ? WHERE id = ?", [time(), $id]);
        back('Зачувано.', $ret);
    }
    if ($a === 'delete') {
        q('DELETE FROM posts WHERE id = ?', [$id]);
        back('Веста е избришана.', $ret);
    }
    if ($a === 'fb') {
        if (!facebook_ready()) {
            back('Facebook не е поставен — види „Поставки“.', $ret);
        }
        $p = q1('SELECT * FROM posts WHERE id = ?', [$id]);
        if ($p && !$p['is_published']) {
            back('Прво објави ја веста на сајтот.', $ret);
        }
        back($p && facebook_post($p) ? 'Објавено на Facebook ✓' : 'Грешка: ' . (q1('SELECT fb_error FROM posts WHERE id = ?', [$id])['fb_error'] ?? ''), $ret);
    }
    if ($a === 'save') {
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '') {
            back('Насловот е задолжителен.', 'admin.php?uredi=' . $id);
        }
        $image = trim((string)($_POST['image'] ?? ''));
        if (!empty($_FILES['upload']['tmp_name']) && is_uploaded_file($_FILES['upload']['tmp_name'])) {
            $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['upload']['tmp_name']);
            if (!isset($types[$mime]) || $_FILES['upload']['size'] > 8 * 1024 * 1024) {
                back('Сликата мора да биде JPG/PNG/WEBP/GIF до 8 MB.', 'admin.php?uredi=' . $id);
            }
            $dir = cfg('uploads_dir') . '/' . date('Y/m');
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $name = slugify($title) . '-' . bin2hex(random_bytes(3)) . '.' . $types[$mime];
            move_uploaded_file($_FILES['upload']['tmp_name'], $dir . '/' . $name);
            $image = '/uploads/' . date('Y/m') . '/' . $name;
        }
        $city = isset(CITIES[$_POST['city'] ?? '']) ? $_POST['city'] : 'tetovo';
        $cat = isset(CATEGORIES[$_POST['category'] ?? '']) ? $_POST['category'] : 'vesti';
        $body = trim((string)($_POST['body'] ?? ''));
        $excerpt = trim((string)($_POST['excerpt'] ?? ''));
        $pubAt = strtotime((string)($_POST['published_at'] ?? '')) ?: time();
        $fields = [
            'title' => $title, 'excerpt' => $excerpt, 'body' => $body, 'image' => $image,
            'city' => $city, 'category' => $cat,
            'is_published' => !empty($_POST['is_published']) ? 1 : 0,
            'is_important' => !empty($_POST['is_important']) ? 1 : 0,
            'published_at' => $pubAt,
        ];
        if ($id) {
            q('UPDATE posts SET title=:title, slug=:slug, excerpt=:excerpt, body=:body, image=:image, city=:city, category=:category,
               is_published=:is_published, is_important=:is_important, published_at=:published_at, updated_at=:u WHERE id=:id',
              [':title' => $title, ':slug' => slugify($title), ':excerpt' => $excerpt, ':body' => $body, ':image' => $image,
               ':city' => $city, ':category' => $cat, ':is_published' => $fields['is_published'], ':is_important' => $fields['is_important'],
               ':published_at' => $pubAt, ':u' => time(), ':id' => $id]);
        } else {
            $id = (int)post_insert($fields + ['is_auto' => 0, 'score' => 20]);
        }
        $p = q1('SELECT * FROM posts WHERE id = ?', [$id]);
        $msg = 'Веста е зачувана.';
        if ($p && $p['is_published']) {
            indexnow_ping([post_url($p)]);
            if (!empty($_POST['to_fb']) && facebook_ready() && !$p['fb_post_id']) {
                $msg .= facebook_post($p) ? ' Објавена и на Facebook ✓' : ' Facebook грешка: ' . (q1('SELECT fb_error FROM posts WHERE id=?', [$id])['fb_error'] ?? '');
            }
        }
        back($msg, 'admin.php?uredi=' . $id);
    }
    if ($a === 'settings') {
        $bools = ['auto_publish', 'fb_enabled', 'indexnow_enabled', 'enrich_from_page'];
        foreach ($bools as $k) {
            setting_set($k, !empty($_POST[$k]) ? '1' : '0');
        }
        $texts = ['fb_page_id', 'fb_min_score', 'fb_max_per_day', 'fb_min_gap_min', 'google_site_verification',
                  'bing_site_verification', 'facebook_url', 'radio_playlist', 'radio_jingle', 'site_url'];
        foreach ($texts as $k) {
            if (isset($_POST[$k])) {
                setting_set($k, trim((string)$_POST[$k]));
            }
        }
        if (trim((string)($_POST['fb_page_token'] ?? '')) !== '') {
            setting_set('fb_page_token', trim((string)$_POST['fb_page_token']));
        }
        if (!empty($_POST['new_pw'])) {
            if (mb_strlen($_POST['new_pw']) < 10) {
                back('Новата лозинка мора да има најмалку 10 знаци.', 'admin.php?tab=postavki');
            }
            setting_set('admin_hash', password_hash((string)$_POST['new_pw'], PASSWORD_DEFAULT));
        }
        back('Поставките се зачувани.', 'admin.php?tab=postavki');
    }
    if ($a === 'fb_test') {
        $r = http_request('https://graph.facebook.com/' . cfg('fb_graph_version') . '/' . rawurlencode(cfg('fb_page_id'))
            . '?fields=name,fan_count&access_token=' . rawurlencode(cfg('fb_page_token')));
        $j = json_decode($r['body'], true) ?: [];
        back(isset($j['name']) ? 'Facebook врската работи ✓ Страница: ' . $j['name'] : 'Facebook грешка: ' . ($j['error']['message'] ?? $r['status']), 'admin.php?tab=postavki');
    }
    back('Непозната акција.');
}

// --- Приказ ------------------------------------------------------------------
$tab = $_GET['tab'] ?? 'vesti';
admin_head('Админ');
?>
<header class="admin-top">
  <h1>⚙️ <?= e(cfg('site_name')) ?> — Админ</h1>
  <nav>
    <a href="admin.php" class="<?= $tab === 'vesti' && !isset($_GET['uredi']) ? 'on' : '' ?>">Вести</a>
    <a href="admin.php?uredi=0" class="<?= isset($_GET['uredi']) ? 'on' : '' ?>">+ Нова вест</a>
    <a href="admin.php?tab=postavki" class="<?= $tab === 'postavki' ? 'on' : '' ?>">Поставки</a>
    <a href="admin.php?tab=dnevnik" class="<?= $tab === 'dnevnik' ? 'on' : '' ?>">Дневник</a>
    <a href="/" target="_blank">Сајт ↗</a>
    <a href="admin.php?odjava=1">Одјава</a>
  </nav>
</header>
<?php if ($flash): ?><p class="flash"><?= e($flash) ?></p><?php endif; ?>
<?php

$form = function (string $a, int $id, string $label, string $cls = '', string $confirm = '') use ($csrf): string {
    return '<form method="post" class="inline"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>'
        . '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="a" value="' . $a . '">'
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="ret" value="' . e(basename($_SERVER['REQUEST_URI'])) . '">'
        . '<button class="mini ' . $cls . '">' . $label . '</button></form>';
};

if (isset($_GET['uredi'])) {
    $id = (int)$_GET['uredi'];
    $p = $id ? q1('SELECT * FROM posts WHERE id = ?', [$id]) : null;
    $p = $p ?: ['id' => 0, 'title' => '', 'excerpt' => '', 'body' => '', 'image' => '', 'city' => 'tetovo', 'category' => 'vesti',
                'is_published' => 1, 'is_important' => 0, 'published_at' => time(), 'is_auto' => 0, 'fb_post_id' => null, 'source_url' => ''];
    ?>
<section class="box">
  <h2><?= $p['id'] ? 'Уреди вест' : 'Нова вест' ?></h2>
  <?php if ($p['id'] && $p['is_published']): ?><p><a href="<?= e(post_path($p)) ?>" target="_blank">Види на сајтот ↗</a></p><?php endif; ?>
  <?php if (!empty($p['is_auto'])): ?><p class="small">Автоматска вест од: <a href="<?= e($p['source_url']) ?>" target="_blank" rel="noopener"><?= e($p['source_url']) ?></a>. Ако напишеш свој текст во „Содржина“, веста станува многу повредна за Google.</p><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="edit">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="a" value="save"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
    <label>Наслов<input name="title" required maxlength="200" value="<?= e($p['title']) ?>"></label>
    <div class="row">
      <label>Град/регион<select name="city"><?php foreach (CITIES as $k => $v): ?><option value="<?= $k ?>"<?= $p['city'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
      <label>Категорија<select name="category"><?php foreach (CATEGORIES as $k => $v): ?><option value="<?= $k ?>"<?= $p['category'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
      <label>Датум и време<input type="datetime-local" name="published_at" value="<?= date('Y-m-d\TH:i', (int)$p['published_at']) ?>"></label>
    </div>
    <label>Краток опис (за Google и Facebook, ~160 знаци)<textarea name="excerpt" rows="2" maxlength="400"><?= e($p['excerpt']) ?></textarea></label>
    <label>Содржина <span class="small">(празен ред = нов параграф, ## Поднаслов, **задебелено**, линковите се автоматски)</span><textarea name="body" rows="14"><?= e($p['body']) ?></textarea></label>
    <div class="row">
      <label>Слика — URL<input name="image" value="<?= e($p['image']) ?>" placeholder="https://… или остави празно"></label>
      <label>…или прикачи слика<input type="file" name="upload" accept="image/*"></label>
    </div>
    <div class="checks">
      <label><input type="checkbox" name="is_published" value="1"<?= $p['is_published'] ? ' checked' : '' ?>> Објавена на сајтот</label>
      <label><input type="checkbox" name="is_important" value="1"<?= $p['is_important'] ? ' checked' : '' ?>> ⭐ Важна (истакната + оди на Facebook)</label>
      <?php if (!$p['fb_post_id']): ?><label><input type="checkbox" name="to_fb" value="1"<?= !$p['id'] ? ' checked' : '' ?>> Објави веднаш на Facebook</label><?php else: ?><span class="small">✓ Веќе објавена на Facebook</span><?php endif; ?>
    </div>
    <button class="btn">💾 Зачувај</button>
  </form>
</section>
<?php
} elseif ($tab === 'postavki') {
    $cronUrl = base_url('/cron?kluc=' . setting('cron_secret'));
    $chk = fn($k) => cfg($k) ? ' checked' : '';
    ?>
<section class="box">
  <form method="post" class="edit">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="a" value="settings">
    <h2>Автоматско собирање</h2>
    <div class="checks">
      <label><input type="checkbox" name="auto_publish" value="1"<?= $chk('auto_publish') ?>> Објавувај ги собраните вести веднаш (без одобрување)</label>
      <label><input type="checkbox" name="enrich_from_page" value="1"<?= $chk('enrich_from_page') ?>> Земи слика и опис од оригиналната страница</label>
    </div>
    <p class="small">Cron команда за cPanel (на секои 20 минути):<br>
      <code>*/20 * * * * /usr/local/bin/php <?= e(SS_ROOT) ?>/cron/fetch.php &gt;/dev/null 2&gt;&amp;1</code><br>
      или: <code>*/20 * * * * wget -q -O /dev/null "<?= e($cronUrl) ?>"</code></p>

    <h2>Facebook страница</h2>
    <div class="checks"><label><input type="checkbox" name="fb_enabled" value="1"<?= $chk('fb_enabled') ?>> Автоматски објавувај ги важните вести на Facebook</label></div>
    <div class="row">
      <label>Page ID<input name="fb_page_id" value="<?= e(cfg('fb_page_id')) ?>" placeholder="пр. 123456789012345"></label>
      <label>Page Access Token <?= cfg('fb_page_token') ? '<span class="small">(поставен ✓ — внеси нов за замена)</span>' : '' ?><input name="fb_page_token" type="password" autocomplete="off" placeholder="EAAG…"></label>
    </div>
    <div class="row">
      <label>Мин. резултат за FB <span class="small">(10 = само Тетово, 8 = + Гостивар, 5 = + Полог)</span><input type="number" name="fb_min_score" value="<?= (int)cfg('fb_min_score') ?>"></label>
      <label>Макс. објави дневно<input type="number" name="fb_max_per_day" value="<?= (int)cfg('fb_max_per_day') ?>"></label>
      <label>Мин. минути помеѓу објави<input type="number" name="fb_min_gap_min" value="<?= (int)cfg('fb_min_gap_min') ?>"></label>
    </div>
    <label>Јавен линк до Facebook страницата (за футер и Google)<input name="facebook_url" value="<?= e((string)setting('facebook_url')) ?>" placeholder="https://www.facebook.com/…"></label>

    <h2>Google и Bing</h2>
    <div class="row">
      <label>Google Search Console — код за верификација <span class="small">(само content="…")</span><input name="google_site_verification" value="<?= e(cfg('google_site_verification')) ?>"></label>
      <label>Bing Webmaster — код<input name="bing_site_verification" value="<?= e(cfg('bing_site_verification')) ?>"></label>
    </div>
    <div class="checks"><label><input type="checkbox" name="indexnow_enabled" value="1"<?= $chk('indexnow_enabled') ?>> IndexNow — веднаш извести ги Bing/Yandex за нови вести</label></div>
    <p class="small">Sitemap за Search Console: <code><?= e(base_url('/sitemap.xml')) ?></code> и <code><?= e(base_url('/news-sitemap.xml')) ?></code></p>
    <label>Адреса на сајтот<input name="site_url" value="<?= e(cfg('site_url')) ?>"></label>

    <h2>Радио</h2>
    <label>YouTube ID-а (по едно во ред)<textarea name="radio_playlist" rows="4"><?= e(implode("\n", cfg('radio_playlist'))) ?></textarea></label>
    <label>Џингл (YouTube ID)<input name="radio_jingle" value="<?= e(cfg('radio_jingle')) ?>"></label>

    <h2>Безбедност</h2>
    <label>Нова админ лозинка <span class="small">(остави празно за без промена)</span><input type="password" name="new_pw" minlength="10" autocomplete="new-password"></label>
    <button class="btn">💾 Зачувај поставки</button>
  </form>
  <form method="post" style="margin-top:1rem"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="a" value="fb_test"><button class="btn ghost">Тестирај Facebook врска</button></form>
</section>
<section class="box">
  <h2>Извори на вести</h2>
  <p class="small">Се менуваат во <code>config.php</code> (види <code>config.sample.php</code>).</p>
  <ul class="small"><?php foreach (cfg('feeds') as $f): ?><li><strong><?= e($f['name']) ?></strong> — до <?= (int)($f['limit'] ?? 5) ?> вести, мин. резултат <?= (int)($f['min_score'] ?? 0) ?></li><?php endforeach; ?></ul>
</section>
<?php
} elseif ($tab === 'dnevnik') {
    $log = is_file(cfg('data_dir') . '/cron.log') ? array_slice(file(cfg('data_dir') . '/cron.log') ?: [], -300) : [];
    echo '<section class="box"><h2>Дневник (последни 300 реда)</h2><pre class="log">' . e(implode('', array_reverse($log)) ?: 'Празно.') . '</pre></section>';
} else {
    $f = $_GET['f'] ?? 'site';
    $filters = [
        'site'   => ['Сите', '1'],
        'manual' => ['Мои', 'is_auto = 0'],
        'auto'   => ['Автоматски', 'is_auto = 1'],
        'hidden' => ['Необјавени', 'is_published = 0'],
        'fb'     => ['На Facebook', 'fb_post_id IS NOT NULL'],
    ];
    $where = $filters[$f][1] ?? '1';
    $pg = max(1, (int)($_GET['strana'] ?? 1));
    $rows = q("SELECT * FROM posts WHERE $where ORDER BY published_at DESC LIMIT 51 OFFSET " . (($pg - 1) * 50));
    $stats = q1('SELECT COUNT(*) total, SUM(is_published) pub, SUM(published_at > ?) day, SUM(fb_posted_at > ?) fbday FROM posts', [time() - 86400, strtotime('today')]);
    ?>
<section class="box stats">
  <div><strong><?= (int)$stats['total'] ?></strong> вести вкупно</div>
  <div><strong><?= (int)$stats['day'] ?></strong> во последни 24 ч</div>
  <div><strong><?= (int)$stats['fbday'] ?>/<?= (int)cfg('fb_max_per_day') ?></strong> на FB денес <?= facebook_ready() ? '✓' : '<span class="small">(исклучен)</span>' ?></div>
  <form method="post"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="a" value="fetch"><button class="btn">🔄 Собери вести сега</button></form>
</section>
<nav class="filters"><?php foreach ($filters as $k => [$label]): ?><a href="admin.php?f=<?= $k ?>" class="<?= $f === $k ? 'on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?></nav>
<table class="posts">
  <thead><tr><th>Вест</th><th>Град / кат.</th><th>Рез.</th><th>Статус</th><th>Акции</th></tr></thead>
  <tbody>
  <?php foreach (array_slice($rows, 0, 50) as $p): ?>
    <tr class="<?= $p['is_published'] ? '' : 'dim' ?>">
      <td><a href="admin.php?uredi=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a><br><span class="small"><?= e(mk_date((int)$p['published_at'])) ?> · <?= $p['is_auto'] ? e($p['source_name']) : '<strong>моја</strong>' ?></span></td>
      <td><?= e(CITIES[$p['city']] ?? '') ?><br><span class="small"><?= e(CATEGORIES[$p['category']] ?? '') ?></span></td>
      <td><?= (int)$p['score'] ?></td>
      <td><?= $p['is_published'] ? '🟢' : '⚪' ?><?= $p['is_important'] ? ' ⭐' : '' ?><?= $p['fb_post_id'] ? ' <span title="На Facebook">📘</span>' : ($p['fb_error'] ? ' <span title="' . e($p['fb_error']) . '">⚠️</span>' : '') ?></td>
      <td class="acts">
        <?= $form('toggle_pub', (int)$p['id'], $p['is_published'] ? 'Сокриј' : 'Објави') ?>
        <?= $form('toggle_imp', (int)$p['id'], $p['is_important'] ? '☆' : '⭐') ?>
        <?= !$p['fb_post_id'] ? $form('fb', (int)$p['id'], '📘 FB', '', 'Објави на Facebook?') : '' ?>
        <?= $form('delete', (int)$p['id'], '🗑', 'danger', 'Да се избрише веста?') ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<nav class="pager">
  <?php if ($pg > 1): ?><a href="admin.php?f=<?= e($f) ?>&strana=<?= $pg - 1 ?>">← Понови</a><?php endif; ?>
  <?php if (count($rows) > 50): ?><a href="admin.php?f=<?= e($f) ?>&strana=<?= $pg + 1 ?>">Постари →</a><?php endif; ?>
</nav>
<?php
}
echo '</main></body></html>';
