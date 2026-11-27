<?php
declare(strict_types=1);

if (defined('SS_BOOT')) {
    return;
}
define('SS_BOOT', true);
define('SS_ROOT', realpath(__DIR__ . '/..'));

$CONFIG = require __DIR__ . '/defaults.php';
if (is_file(SS_ROOT . '/config.php')) {
    $local = require SS_ROOT . '/config.php';
    if (is_array($local)) {
        $CONFIG = array_replace($CONFIG, $local);
    }
}
date_default_timezone_set($CONFIG['timezone']);
mb_internal_encoding('UTF-8');

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/classify.php';

// Поставки зачувани од админ панелот имаат предност пред датотеките.
foreach (settings_all() as $k => $v) {
    if (array_key_exists($k, $CONFIG)) {
        if (is_bool($CONFIG[$k])) {
            $CONFIG[$k] = $v === '1';
        } elseif (is_int($CONFIG[$k])) {
            $CONFIG[$k] = (int)$v;
        } elseif (is_array($CONFIG[$k])) {
            $CONFIG[$k] = array_values(array_filter(array_map('trim', preg_split('/\R/', $v))));
        } else {
            $CONFIG[$k] = $v;
        }
    }
}

// Тајни што се генерираат автоматски при првото пуштање.
if (setting('cron_secret') === null) {
    setting_set('cron_secret', bin2hex(random_bytes(16)));
}
if (setting('indexnow_key') === null) {
    setting_set('indexnow_key', bin2hex(random_bytes(16)));
}
