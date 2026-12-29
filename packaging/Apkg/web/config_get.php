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

const KEYS = [
    'HSYNC_MODE', 'HSYNC_DEVICE_NAME', 'HSYNC_PATH', 'HSYNC_BUCKET',
    'HSYNC_SYNC_DIRECTION', 'HSYNC_FILTER_PATH', 'HSYNC_IGNORE_PATTERNS',
    'HSYNC_P2P_GROUP', 'HSYNC_P2P_PASSPHRASE', 'HSYNC_P2P_PORT',
    'HSYNC_PREFER_MASTER', 'HSYNC_NEVER_MASTER',
    'HSYNC_P2P_TRUST', 'HSYNC_P2P_SERVE_BLOCKS', 'HSYNC_P2P_FETCH_FROM_PEERS',
    'HSYNC_P2P_PUBLISH_INVENTORY',
    'HSYNC_P2P_PEER_READ_CAP', 'HSYNC_P2P_PEER_SOURCES_MAX',
    'HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES', 'HSYNC_P2P_ALLOW_UNAUTHENTICATED',
    'HSYNC_ALLOW_DELETIONS', 'HSYNC_PEER_RENDEZVOUS_TIMEOUT',
    'HSYNC_TRASH_DIR', 'HSYNC_TRASH_RETENTION_DAYS', 'HSYNC_TRASH_MAX_SIZE',
    'HSYNC_RENDEZVOUS_SERVER_ENDPOINTS', 'HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS', 'HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS',
    'HSYNC_RENDEZVOUS_SERVER_TOFU', 'HSYNC_RENDEZVOUS_SERVER_TRUST', 'HSYNC_RENDEZVOUS_TRANSPORT', 'HSYNC_MAP_DATA_PORT', 'HSYNC_P2P_QUIC',
    'HSYNC_MDNS',
    'HSYNC_NTP_HOSTS',
    'HSYNC_SERVER_URL', 'HSYNC_API_KEY', 'HSYNC_INSECURE', 'HSYNC_CA_CERT',
    'HSYNC_SERVER_TRUST', 'HSYNC_SERVER_FINGERPRINTS', 'HSYNC_SERVER_TOFU',
    'HSYNC_INTERVAL', 'HSYNC_DELETION_POLICY', 'HSYNC_COMPRESSION_ENABLED',
    'HSYNC_DELTA_ENABLED', 'HSYNC_DELTA_MIN_FILE_SIZE', 'HSYNC_DELTA_MIN_FILE_SIZE_P2P',
    'HSYNC_EARLY_TRANSFER',
    'HSYNC_MAX_BW_UPLOAD', 'HSYNC_MAX_BW_DOWNLOAD', 'HSYNC_MIN_FREE_DISK',
    'HSYNC_MAX_INBOUND_SIZE_MB',
    'HSYNC_MASS_DELETE_GUARD', 'HSYNC_MASS_DELETE_THRESHOLD', 'HSYNC_MASS_DELETE_PERCENT',
    'HSYNC_HTTP_TIMEOUT', 'HSYNC_RECONNECT_DELAY', 'HSYNC_STABILITY_DELAY',
    'HSYNC_MAX_WAIT_TIMEOUT', 'HSYNC_TRANSFER_RETRY_MIN_WAIT', 'HSYNC_TRANSFER_RETRY_MAX_WAIT',
    'HSYNC_AUTOTUNE', 'HSYNC_MAX_CONCURRENT_TRANSFERS',
    'HSYNC_VERBOSE', 'HSYNC_QUIET', 'HSYNC_DRY_RUN',
];

$cfg    = hsync_parse_env(HSYNC_ENV);
$result = [];
foreach (KEYS as $k) {
    $result[$k] = $cfg[$k] ?? '';
}
$result['__VERSION__'] = file_exists(VERSION_FILE)
    ? trim(file_get_contents(VERSION_FILE))
    : 'unknown';

hsync_reply($result);
