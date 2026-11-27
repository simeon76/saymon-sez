<?php
/**
 * Автоматско собирање вести + објавување на Facebook.
 * cPanel → Cron Jobs → на секои 20 минути:
 *   /usr/local/bin/php /home/КОРИСНИК/public_html/cron/fetch.php >/dev/null 2>&1
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/fetcher.php';

run_fetch();
