<?php
/*
 * config_get.php — return the current hsync.env as a JSON object.
 *
 * PHP is executed by Apache via PHP-FPM (the same mechanism used by the stock
 * Transmission add-on's rpc.php), whereas CGI requires ExecCGI to be enabled
 * per-directory in Apache, which it is not for /var/www/apps/ on OS5.
 *
 * The web UI calls this on page load to populate the form.  Only the
 * whitelisted HSYNC_* keys are emitted; unknown lines in the .env file are
 * ignored.  A synthetic __VERSION__ key carries the package version so the
 * footer can display it without a separate round-trip.
 */

require __DIR__ . '/env_lib.php';

hsync_require_request('GET');

defined('HSYNC_ENV') || define('HSYNC_ENV', HSYNC_ENV_FILE);
define('VERSION_FILE', HSYNC_PKG_DIR . '/VERSION');

$cfg    = hsync_parse_env(HSYNC_ENV);
$result = [];
foreach (HSYNC_CONFIG_KEYS as $k) {
    $result[$k] = $cfg[$k] ?? '';
}
$result['__VERSION__'] = file_exists(VERSION_FILE)
    ? trim(file_get_contents(VERSION_FILE))
    : 'unknown';

hsync_reply($result);
