<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $dir = cfg('data_dir');
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $pdo = new PDO('sqlite:' . $dir . '/saymonsez.sqlite', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS posts (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            slug         TEXT NOT NULL,
            title        TEXT NOT NULL,
            excerpt      TEXT NOT NULL DEFAULT '',
            body         TEXT NOT NULL DEFAULT '',
            image        TEXT NOT NULL DEFAULT '',
            source_name  TEXT NOT NULL DEFAULT '',
            source_url   TEXT NOT NULL DEFAULT '',
            category     TEXT NOT NULL DEFAULT 'vesti',
            city         TEXT NOT NULL DEFAULT 'makedonija',
            score        INTEGER NOT NULL DEFAULT 0,
            is_auto      INTEGER NOT NULL DEFAULT 1,
            is_published INTEGER NOT NULL DEFAULT 1,
            is_important INTEGER NOT NULL DEFAULT 0,
            title_key    TEXT NOT NULL UNIQUE,
            fb_post_id   TEXT,
            fb_posted_at INTEGER,
            fb_attempts  INTEGER NOT NULL DEFAULT 0,
            fb_error     TEXT,
            published_at INTEGER NOT NULL,
            created_at   INTEGER NOT NULL,
            updated_at   INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_pub  ON posts(is_published, published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_city ON posts(city, is_published, published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_cat  ON posts(category, is_published, published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_src  ON posts(source_url);
        CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL);
    ");
    return $pdo;
}

function settings_all(): array
{
    return db()->query('SELECT k, v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function setting(string $k): ?string
{
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}

function setting_set(string $k, string $v): void
{
    db()->prepare('INSERT INTO settings(k, v) VALUES(?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')->execute([$k, $v]);
}

function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function q1(string $sql, array $params = []): ?array
{
    $rows = q($sql, $params);
    return $rows[0] ?? null;
}

function posts_where(string $where = '1', array $params = [], int $limit = 20, int $offset = 0): array
{
    return q("SELECT * FROM posts WHERE is_published = 1 AND published_at <= :now AND ($where)
              ORDER BY published_at DESC LIMIT $limit OFFSET $offset", $params + [':now' => time()]);
}

function post_insert(array $p): ?int
{
    $now = time();
    $st = db()->prepare('INSERT OR IGNORE INTO posts
        (slug, title, excerpt, body, image, source_name, source_url, category, city, score,
         is_auto, is_published, is_important, title_key, published_at, created_at, updated_at)
        VALUES (:slug, :title, :excerpt, :body, :image, :source_name, :source_url, :category, :city, :score,
         :is_auto, :is_published, :is_important, :title_key, :published_at, :now, :now)');
    $st->execute([
        ':slug'         => slugify($p['title']),
        ':title'        => $p['title'],
        ':excerpt'      => $p['excerpt'] ?? '',
        ':body'         => $p['body'] ?? '',
        ':image'        => $p['image'] ?? '',
        ':source_name'  => $p['source_name'] ?? '',
        ':source_url'   => $p['source_url'] ?? '',
        ':category'     => $p['category'] ?? 'vesti',
        ':city'         => $p['city'] ?? 'makedonija',
        ':score'        => (int)($p['score'] ?? 0),
        ':is_auto'      => (int)($p['is_auto'] ?? 1),
        ':is_published' => (int)($p['is_published'] ?? 1),
        ':is_important' => (int)($p['is_important'] ?? 0),
        ':title_key'    => title_key($p['title']) . (empty($p['is_auto']) ? '-m' . $now . random_int(0, 999) : ''),
        ':published_at' => (int)($p['published_at'] ?? $now),
        ':now'          => $now,
    ]);
    return $st->rowCount() ? (int)db()->lastInsertId() : null;
}
