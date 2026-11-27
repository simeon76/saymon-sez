<?php
declare(strict_types=1);

require_once __DIR__ . '/facebook.php';
require_once __DIR__ . '/seo.php';

/** Парсира RSS 2.0 или Atom во низа од ставки. */
function parse_feed(string $xml): array
{
    libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
    if (!$doc) {
        return [];
    }
    $items = [];
    $nodes = isset($doc->channel->item) ? $doc->channel->item : ($doc->entry ?? []);
    foreach ($nodes as $it) {
        $ns = $it->getNamespaces(true);
        $link = (string)$it->link;
        if ($link === '' && isset($it->link['href'])) {
            $link = (string)$it->link['href'];
        }
        $content = '';
        if (isset($ns['content'])) {
            $content = (string)$it->children($ns['content'])->encoded;
        }
        $desc = (string)($it->description ?? '') ?: (string)($it->summary ?? '') ?: (string)($it->content ?? '');
        $date = (string)($it->pubDate ?? '') ?: (string)($it->published ?? '') ?: (string)($it->updated ?? '');
        if ($date === '' && isset($ns['dc'])) {
            $date = (string)$it->children($ns['dc'])->date;
        }

        $image = '';
        if (isset($it->enclosure['url']) && preg_match('~^image/~', (string)$it->enclosure['type'])) {
            $image = (string)$it->enclosure['url'];
        }
        if ($image === '' && isset($ns['media'])) {
            $m = $it->children($ns['media']);
            if (isset($m->content) && isset($m->content->attributes()['url'])) {
                $image = (string)$m->content->attributes()['url'];
            } elseif (isset($m->thumbnail) && isset($m->thumbnail->attributes()['url'])) {
                $image = (string)$m->thumbnail->attributes()['url'];
            }
        }
        if ($image === '' && preg_match('~<img[^>]+src=["\']([^"\']+)~i', $content . $desc, $mm)) {
            $image = html_entity_decode($mm[1]);
        }

        $items[] = [
            'title'       => trim(html_entity_decode((string)$it->title, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'link'        => trim($link),
            'html'        => $content !== '' ? $content : $desc,
            'desc'        => $desc,
            'date'        => $date !== '' ? (int)strtotime($date) : time(),
            'image'       => $image,
            'source_name' => isset($it->source) ? trim((string)$it->source) : '',
        ];
    }
    return $items;
}

/** Слика, опис и вистински URL од самата страница на веста (Open Graph). */
function enrich_from_page(string $url): array
{
    $r = http_request($url, ['timeout' => 10]);
    $out = ['url' => $r['url'] ?: $url];
    if (!$r['ok'] || $r['status'] >= 400 || $r['body'] === '') {
        return $out;
    }
    $html = substr($r['body'], 0, 400000);
    $meta = function (string $prop) use ($html): string {
        $p = preg_quote($prop, '~');
        if (preg_match('~<meta[^>]+(?:property|name)=["\']' . $p . '["\'][^>]*content=["\']([^"\']*)~i', $html, $m)
            || preg_match('~<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . $p . '["\']~i', $html, $m)) {
            return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    };
    $out['image'] = $meta('og:image') ?: $meta('twitter:image');
    $out['desc'] = $meta('og:description') ?: $meta('description');
    $out['site'] = $meta('og:site_name');
    if (preg_match('~<link[^>]+rel=["\']canonical["\'][^>]*href=["\']([^"\']+)~i', $html, $m)) {
        $out['url'] = html_entity_decode($m[1]);
    }
    return $out;
}

function run_fetch(): array
{
    $lock = fopen(cfg('data_dir') . '/fetch.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        log_line('Друго собирање веќе работи — прескокнувам.');
        return ['added' => 0, 'skipped' => 'locked'];
    }
    @set_time_limit(280);

    $minDate = time() - (int)cfg('max_age_hours') * 3600;
    $candidates = [];
    $seen = [];

    foreach (cfg('feeds') as $feed) {
        $r = http_request($feed['url'], ['timeout' => 15]);
        if (!$r['ok'] || $r['status'] >= 400) {
            log_line("ГРЕШКА фид {$feed['name']}: HTTP {$r['status']} {$r['error']}");
            continue;
        }
        $items = parse_feed($r['body']);
        if (!$items) {
            log_line("ГРЕШКА фид {$feed['name']}: не може да се прочита RSS");
            continue;
        }
        $picked = [];
        foreach ($items as $it) {
            if ($it['title'] === '' || $it['link'] === '' || $it['date'] < $minDate) {
                continue;
            }
            $source = $it['source_name'] ?: $feed['name'];
            if (!empty($feed['google'])) {
                // Google News: наслов „Наслов - Медиум“, описот е само листа на линкови.
                if ($it['source_name'] !== '') {
                    $suffix = ' - ' . $it['source_name'];
                    if (mb_substr($it['title'], -mb_strlen($suffix)) === $suffix) {
                        $it['title'] = mb_substr($it['title'], 0, -mb_strlen($suffix));
                    }
                }
                $it['html'] = '';
            }
            $key = title_key($it['title']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $text = plain_text($it['html']);
            $c = classify($it['title'], $text, $feed);
            if ($c['score'] < (int)($feed['min_score'] ?? 0)) {
                continue;
            }
            $picked[] = $it + $c + ['key' => $key, 'text' => $text, 'source' => $source, 'feed' => $feed['name']];
        }
        usort($picked, fn($a, $b) => [$b['score'], $b['date']] <=> [$a['score'], $a['date']]);
        $picked = array_slice($picked, 0, (int)($feed['limit'] ?? 5));

        // Отфрли ги веќе зачуваните.
        foreach ($picked as $p) {
            if (!q1('SELECT id FROM posts WHERE title_key = ?', [$p['key']])) {
                $candidates[] = $p;
            }
        }
    }

    usort($candidates, fn($a, $b) => [$b['score'], $b['date']] <=> [$a['score'], $a['date']]);
    $candidates = array_slice($candidates, 0, (int)cfg('max_new_per_run'));

    $added = [];
    foreach ($candidates as $p) {
        $sourceUrl = $p['link'];
        $image = $p['image'];
        $excerpt = plain_text($p['text'], 320);
        if (cfg('enrich_from_page')) {
            $en = enrich_from_page($p['link']);
            if (!empty($en['url']) && !preg_match('~news\.google\.com~', $en['url'])) {
                $sourceUrl = $en['url'];
            }
            if ($image === '' && !empty($en['image']) && !preg_match('~(news\.google|gstatic|googleusercontent)~', $en['image'])) {
                $image = $en['image'];
            }
            if (mb_strlen($excerpt) < 60 && !empty($en['desc']) && !preg_match('~google~i', $en['desc'])) {
                $excerpt = plain_text($en['desc'], 320);
            }
        }
        if ($image !== '' && !is_https_url($image)) {
            $image = '';
        }
        // Втора проверка — ист оригинален линк од друг фид.
        if (q1('SELECT id FROM posts WHERE source_url = ?', [$sourceUrl])) {
            continue;
        }
        $id = post_insert([
            'title'        => $p['title'],
            'excerpt'      => $excerpt,
            'image'        => $image,
            'source_name'  => $p['source'],
            'source_url'   => $sourceUrl,
            'category'     => $p['category'],
            'city'         => $p['city'],
            'score'        => $p['score'],
            'is_auto'      => 1,
            'is_published' => cfg('auto_publish') ? 1 : 0,
            'published_at' => min($p['date'], time()),
        ]);
        if ($id) {
            $added[] = $id;
            log_line("+ [{$p['score']}] {$p['city']}/{$p['category']} {$p['title']} ({$p['source']})");
        }
    }

    if ((int)cfg('keep_days') > 0) {
        q('DELETE FROM posts WHERE is_auto = 1 AND is_important = 0 AND published_at < ?', [time() - (int)cfg('keep_days') * 86400]);
    }

    $urls = [];
    foreach ($added as $id) {
        $p = q1('SELECT * FROM posts WHERE id = ? AND is_published = 1', [$id]);
        if ($p) {
            $urls[] = post_url($p);
        }
    }
    if ($urls) {
        $urls[] = base_url('/');
        indexnow_ping($urls);
    }

    $fb = facebook_publish_queue();
    log_line('Готово: ' . count($added) . ' нови вести, ' . $fb . ' на Facebook.');
    flock($lock, LOCK_UN);
    return ['added' => count($added), 'facebook' => $fb];
}
