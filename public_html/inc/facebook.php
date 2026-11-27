<?php
declare(strict_types=1);

const FB_HASHTAGS = [
    'tetovo'     => '#Тетово #Tetovo #Полог',
    'gostivar'   => '#Гостивар #Gostivar #Полог',
    'polog'      => '#Полог #Тетово #Гостивар',
    'makedonija' => '#Македонија',
];

function facebook_ready(): bool
{
    return cfg('fb_enabled') && cfg('fb_page_id') !== '' && cfg('fb_page_token') !== '';
}

function facebook_message(array $p): string
{
    $msg = '📰 ' . $p['title'];
    $ex = trim((string)$p['excerpt']);
    if ($ex === '' && $p['body'] !== '') {
        $ex = plain_text($p['body'], 280);
    }
    if ($ex !== '' && mb_stripos($ex, mb_substr($p['title'], 0, 40)) !== 0) {
        $msg .= "\n\n" . $ex;
    }
    $msg .= "\n\n👉 Повеќе на " . rtrim((string)preg_replace('~^https?://~', '', base_url()), '/') . "\n\n" . (FB_HASHTAGS[$p['city']] ?? '#Македонија');
    return $msg;
}

/** Објави една вест на Facebook страницата. Враќа ID на објавата или null. */
function facebook_post(array $p): ?string
{
    $endpoint = 'https://graph.facebook.com/' . cfg('fb_graph_version') . '/' . rawurlencode(cfg('fb_page_id')) . '/feed';
    $r = http_request($endpoint, [
        'timeout' => 20,
        'post'    => http_build_query([
            'message'      => facebook_message($p),
            'link'         => post_url($p),
            'access_token' => cfg('fb_page_token'),
        ]),
    ]);
    $json = json_decode($r['body'], true) ?: [];
    if (!empty($json['id'])) {
        q('UPDATE posts SET fb_post_id = ?, fb_posted_at = ?, fb_error = NULL WHERE id = ?', [$json['id'], time(), $p['id']]);
        log_line("FB ✓ {$p['title']}");
        return (string)$json['id'];
    }
    $err = $json['error']['message'] ?? ('HTTP ' . $r['status'] . ' ' . $r['error']);
    q('UPDATE posts SET fb_attempts = fb_attempts + 1, fb_error = ? WHERE id = ?', [mb_substr($err, 0, 500), $p['id']]);
    log_line("FB ГРЕШКА {$p['title']}: $err");
    return null;
}

/** Ги објавува најважните необјавени вести, почитувајќи ги ограничувањата. */
function facebook_publish_queue(): int
{
    if (!facebook_ready()) {
        return 0;
    }
    $now = time();
    $today = (int)(q1('SELECT COUNT(*) c FROM posts WHERE fb_posted_at >= ?', [strtotime('today')])['c'] ?? 0);
    $left = min((int)cfg('fb_max_per_run'), (int)cfg('fb_max_per_day') - $today);
    if ($left <= 0) {
        return 0;
    }
    $last = (int)(q1('SELECT MAX(fb_posted_at) m FROM posts')['m'] ?? 0);
    if ($last && $now - $last < (int)cfg('fb_min_gap_min') * 60) {
        return 0;
    }
    $rows = q('SELECT * FROM posts
               WHERE is_published = 1 AND fb_post_id IS NULL AND fb_attempts < 3
                 AND published_at BETWEEN :min AND :now
                 AND (is_important = 1 OR score >= :score)
               ORDER BY is_important DESC, score DESC, published_at DESC
               LIMIT 1', [':min' => $now - (int)cfg('fb_max_age_hours') * 3600, ':now' => $now, ':score' => (int)cfg('fb_min_score')]);
    // Една по извршување за да има размак помеѓу објавите (fb_min_gap_min).
    $n = 0;
    foreach ($rows as $p) {
        if (facebook_post($p)) {
            $n++;
        }
    }
    return $n;
}
