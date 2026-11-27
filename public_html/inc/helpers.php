<?php
declare(strict_types=1);

const CITIES = [
    'tetovo'     => 'Тетово',
    'gostivar'   => 'Гостивар',
    'polog'      => 'Полог',
    'makedonija' => 'Македонија',
];

const CATEGORIES = [
    'vesti'        => 'Вести',
    'kultura'      => 'Култура',
    'sport'        => 'Спорт',
    'zanimlivosti' => 'Занимливости',
];

function cfg(string $key, $default = null)
{
    global $CONFIG;
    return array_key_exists($key, $CONFIG) ? $CONFIG[$key] : $default;
}

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(string $path = ''): string
{
    return rtrim((string)cfg('site_url'), '/') . '/' . ltrim($path, '/');
}

function post_path(array $p): string
{
    return '/vest/' . $p['id'] . '-' . $p['slug'];
}

function post_url(array $p): string
{
    return base_url(post_path($p));
}

function lower(string $s): string
{
    return mb_strtolower($s, 'UTF-8');
}

function slugify(string $s): string
{
    static $map = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','ѓ'=>'gj','е'=>'e','ж'=>'zh','з'=>'z','ѕ'=>'dz',
        'и'=>'i','ј'=>'j','к'=>'k','л'=>'l','љ'=>'lj','м'=>'m','н'=>'n','њ'=>'nj','о'=>'o','п'=>'p',
        'р'=>'r','с'=>'s','т'=>'t','ќ'=>'kj','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','џ'=>'dj',
        'ш'=>'sh','ë'=>'e','ç'=>'c','й'=>'j','ы'=>'y','э'=>'e','ю'=>'ju','я'=>'ja','щ'=>'sht','ъ'=>'a','ь'=>'',
    ];
    $s = strtr(lower($s), $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string)$s, '-');
    if (strlen($s) > 80) {
        $s = rtrim(substr($s, 0, 80), '-');
        $s = preg_replace('/-[^-]*$/', '', $s) ?: $s;
    }
    return $s !== '' ? $s : 'vest';
}

/** Чист текст од HTML, скратен на $len знаци на граница на збор. */
function plain_text(string $html, int $len = 0): string
{
    $t = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/li)[^>]*>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim((string)preg_replace('/\s+/u', ' ', $t));
    // WordPress „The post ... appeared first on ...“
    $t = (string)preg_replace('/\s*(The post|Објавата) .{0,300}(appeared first on|се појави прво на).*$/u', '', $t);
    $t = (string)preg_replace('/\s*\[(…|\.\.\.)\]\s*$/u', '…', $t);
    if ($len > 0 && mb_strlen($t) > $len) {
        $cut = mb_substr($t, 0, $len);
        $sp = mb_strrpos($cut, ' ');
        $t = rtrim(mb_substr($cut, 0, $sp ?: $len), " ,.;:-") . '…';
    }
    return $t;
}

/** Нормализиран наслов за откривање дупликати. */
function title_key(string $title): string
{
    $t = lower($title);
    $t = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $t);
    return sha1(mb_substr($t, 0, 70));
}

const MK_MONTHS = ['', 'јануари', 'февруари', 'март', 'април', 'мај', 'јуни', 'јули', 'август', 'септември', 'октомври', 'ноември', 'декември'];

function mk_date(int $ts, bool $withTime = true): string
{
    $s = date('j', $ts) . ' ' . MK_MONTHS[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? $s . ', ' . date('H:i', $ts) : $s;
}

function time_ago(int $ts): string
{
    $d = time() - $ts;
    if ($d < 60) {
        return 'пред момент';
    }
    if ($d < 3600) {
        return 'пред ' . (int)floor($d / 60) . ' мин.';
    }
    if ($d < 86400) {
        $h = (int)floor($d / 3600);
        return 'пред ' . $h . ($h === 1 ? ' час' : ' часа');
    }
    return mk_date($ts, false);
}

function http_request(string $url, array $opts = []): array
{
    $ch = curl_init($url);
    $headers = $opts['headers'] ?? [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => $opts['timeout'] ?? 15,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; SaymonSezBot/1.0; +' . base_url() . ')',
        CURLOPT_ENCODING       => '',
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    if (isset($opts['post'])) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $opts['post']);
    }
    $body = curl_exec($ch);
    $res = [
        'ok'     => $body !== false,
        'status' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
        'url'    => (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
        'body'   => $body === false ? '' : (string)$body,
        'error'  => curl_error($ch),
    ];
    curl_close($ch);
    return $res;
}

function log_line(string $msg): void
{
    $file = cfg('data_dir') . '/cron.log';
    if (is_file($file) && filesize($file) > 512 * 1024) {
        $lines = file($file) ?: [];
        file_put_contents($file, implode('', array_slice($lines, -1500)));
    }
    @file_put_contents($file, date('Y-m-d H:i:s') . '  ' . $msg . "\n", FILE_APPEND);
    if (PHP_SAPI === 'cli') {
        echo $msg, "\n";
    }
}

/** Текст од админ (обичен текст) во безбеден HTML со параграфи и линкови. */
function render_body(string $text): string
{
    $out = [];
    foreach (preg_split('/\R{2,}/u', trim($text)) as $para) {
        $html = nl2br(e(trim($para)), false);
        $html = (string)preg_replace_callback(
            '~https?://[^\s<]+~u',
            fn($m) => '<a href="' . $m[0] . '" rel="noopener">' . $m[0] . '</a>',
            $html
        );
        $html = (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html);
        if (preg_match('/^##\s+(.+)$/u', $html, $m)) {
            $out[] = '<h2>' . $m[1] . '</h2>';
        } else {
            $out[] = '<p>' . $html . '</p>';
        }
    }
    return implode("\n", $out);
}

function is_https_url(string $u): bool
{
    return (bool)preg_match('~^https?://~i', $u) && filter_var($u, FILTER_VALIDATE_URL) !== false;
}
