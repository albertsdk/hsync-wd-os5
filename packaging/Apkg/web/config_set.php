<?php
/*
 * config_set.php — write hsync.env from a URL-encoded POST body.
 *
 * Accepts application/x-www-form-urlencoded only.  Each whitelisted HSYNC_*
 * key is written exactly once to a temporary file which is then renamed into
 * place atomically to avoid leaving the daemon with a half-written config.
 * Every value is validated against the range the sync engine accepts, so the
 * file this endpoint writes can always be launched by start.sh. Numbers are
 * clamped; an invalid value of a REFUSE_INVALID_KEYS setting refuses the save.
 */

require __DIR__ . '/env_lib.php';

hsync_require_request('POST');

defined('HSYNC_ENV') || define('HSYNC_ENV', HSYNC_ENV_FILE);
defined('HSYNC_CONFIG') || define('HSYNC_CONFIG', HSYNC_CONFIG_DIR);

// Settings the daemon reads once, when it starts: the maintenance verbs read
// hsync.env on every call, so after a change the UI and the running service
// would address different stores until the service restarts.
const STARTUP_ONLY_KEYS = [
    'HSYNC_TRASH_DIR',
    'HSYNC_TRASH_RETENTION_DAYS',
    'HSYNC_TRASH_MAX_SIZE',
];

// Settings where a mistyped value must stop the save: replacing it with an
// empty value or a default would weaken a check, move the synced folder or
// disconnect the device while the page reports success.
const REFUSE_INVALID_KEYS = [
    'HSYNC_MODE', 'HSYNC_DEVICE_NAME', 'HSYNC_PATH', 'HSYNC_BUCKET',
    'HSYNC_SYNC_DIRECTION', 'HSYNC_FILTER_PATH', 'HSYNC_DELETION_POLICY',
    'HSYNC_P2P_PASSPHRASE', 'HSYNC_P2P_TRUST', 'HSYNC_TRASH_DIR',
    'HSYNC_RENDEZVOUS_SERVER_ENDPOINTS', 'HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS',
    'HSYNC_RENDEZVOUS_SERVER_TRUST', 'HSYNC_RENDEZVOUS_TRANSPORT',
    'HSYNC_SERVER_URL', 'HSYNC_CA_CERT', 'HSYNC_SERVER_TRUST', 'HSYNC_SERVER_FINGERPRINTS',
    'HSYNC_MAX_BW_UPLOAD', 'HSYNC_MAX_BW_DOWNLOAD', 'HSYNC_MIN_FREE_DISK',
];
const DEFAULT_VALUES = [
    'HSYNC_MODE' => 'p2p',
    'HSYNC_PATH' => HSYNC_DEFAULT_DATA,
    'HSYNC_BUCKET' => 'my-bucket',
    'HSYNC_SYNC_DIRECTION' => 'bidirectional',
    'HSYNC_DELETION_POLICY' => 'keep',
    'HSYNC_RENDEZVOUS_TRANSPORT' => 'auto',
    'HSYNC_P2P_TRUST' => 'auto',
    'HSYNC_RENDEZVOUS_SERVER_TRUST' => 'auto',
    'HSYNC_SERVER_TRUST' => 'auto',
];

// Content-type check.
$ct = $_SERVER['CONTENT_TYPE'] ?? '';
if (strpos($ct, 'application/x-www-form-urlencoded') === false) {
    hsync_reply(['ok' => false, 'error' => 'unsupported_media_type'], 415);
}

// Read raw body so we can call parse_str ourselves (avoids php.ini limits on
// max_input_vars which could silently drop keys when the form is large).
$raw = file_get_contents('php://input');
if ($raw === false) {
    $raw = '';
}
if (strlen($raw) > 1048576) {
    hsync_reply(['ok' => false, 'error' => 'payload_size'], 413);
}
parse_str($raw, $post);
if ($post === [] && $_POST !== []) {
    // The SAPI already parsed the body (php://input is empty in that case);
    // the parsed form is the same payload, so validate it directly.
    $post = $_POST;
}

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

// Clamp an integer field into the range the engine accepts; malformed or empty
// input falls back to the shipped default instead of writing an empty value.
function clamp_int(string $value, int $min, int $max, int $fallback): string {
    if (!preg_match('/^[0-9]+$/', $value)) {
        return (string)$fallback;
    }
    $n = (int)$value;
    if ($n < $min) $n = $min;
    if ($n > $max) $n = $max;
    return (string)$n;
}

$lines = ['# HSYNC configuration — written by config_set.php on ' . gmdate('Y-m-d\TH:i:s\Z')];

// Values already on disk: the reply tells the UI which startup-only setting it
// just changed under a running daemon.
$stored = hsync_parse_env(HSYNC_ENV);
$written = [];
$refused = [];

// Shared endpoint grammar (validate-only: the client normalizes on load).
// `host`, `host:port`, `[IPv6]`, `[IPv6]:port` — no scheme, no path.
$endpoint_re = '/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(?::[0-9]{1,5})?$/';

foreach (KEYS as $key) {
    $val = (string)($post[$key] ?? '');

    // A value that spans lines would break the line-based .env parser (and
    // could smuggle another key into the file), so every field is collapsed to
    // a single line before validation.
    $val = (string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', $val);
    $val = trim($val);
    $typed = $val;

    // Defensive validation for fields with strict grammars.
    switch ($key) {
        case 'HSYNC_MODE':
            if (!in_array($val, ['p2p', 'server'], true)) $val = '';
            break;
        case 'HSYNC_DEVICE_NAME':
            // Same grammar as the client (hsync_common/device_name.py), which
            // refuses to start on an invalid name. Empty = the NAS host name.
            $val = trim((string)preg_replace('/[\s\x{85}\p{Z}]+/u', ' ', $val));
            if (!preg_match('/^.{1,64}$/us', $val)
                || preg_match('/[\x{00}-\x{1F}\x{7F}-\x{9F}\x{AD}\x{61C}\x{180E}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{206F}\x{FEFF}\x{FFF9}-\x{FFFB}\x{E0000}-\x{E007F}]/u', $val)) {
                $val = '';
            }
            break;
        case 'HSYNC_PATH':
            // A folder of a data volume (env_lib.php::hsync_is_data_path).
            if (!hsync_is_data_path($val, [HSYNC_DEFAULT_DATA])) $val = '';
            break;
        case 'HSYNC_SYNC_DIRECTION':
            if (!in_array($val, ['bidirectional', 'upload-only', 'download-only'], true)) {
                $val = '';
            }
            break;
        case 'HSYNC_FILTER_PATH':
            // Bucket-relative subfolder: never absolute, never a traversal.
            $val = trim($val, "/ \t");
            if ($val === '' || str_contains($val, '..')) $val = '';
            break;
        case 'HSYNC_IGNORE_PATTERNS':
            // Comma-separated gitignore-style patterns on a single line: the
            // .env parser reads line by line, so a newline would truncate it.
            $patterns = [];
            foreach (preg_split('/\R/', $val) as $line) {
                foreach (explode(',', $line) as $pattern) {
                    $pattern = trim($pattern);
                    if ($pattern !== '' && !in_array($pattern, $patterns, true)) {
                        $patterns[] = $pattern;
                    }
                }
            }
            $val = implode(',', array_slice($patterns, 0, 50));
            break;
        case 'HSYNC_RENDEZVOUS_SERVER_ENDPOINTS':
            // Ordered, comma-separated HOST[:PORT] endpoints (hostname/IPv4 or
            // bracketed IPv6); empty is valid and means "mDNS-only rendezvous".
            // No scheme, no path. One bad entry invalidates the whole value.
            if ($val !== '') {
                $valid = true;
                foreach (array_map('trim', explode(',', $val)) as $entry) {
                    if ($entry === '' || !preg_match($endpoint_re, $entry)) $valid = false;
                }
                if (!$valid) $val = '';
            }
            break;
        case 'HSYNC_SERVER_URL':
            // A bare HOST[:PORT] endpoint or a full https:// URL; empty means
            // server mode is not configured. The client normalizes both forms.
            if ($val !== ''
                && !preg_match($endpoint_re, $val)
                && !preg_match('/^https:\/\//', $val)) $val = '';
            break;
        case 'HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS':
            // Empty (no pin) or up to two 'sha256:<hex64>' / '<hex64>' pins,
            // comma-separated.
            if ($val !== '') {
                $parts = array_map('trim', explode(',', $val));
                $valid = count($parts) <= 2;
                foreach ($parts as $p) {
                    if (!preg_match('/^(sha256:)?[0-9a-fA-F]{64}$/', $p)) $valid = false;
                }
                if (!$valid) $val = '';
            }
            break;
        case 'HSYNC_SERVER_FINGERPRINTS':
            // Same grammar as the rendezvous pins: empty or up to two sha256 pins.
            if ($val !== '') {
                $parts = array_map('trim', explode(',', $val));
                $valid = count($parts) <= 2;
                foreach ($parts as $p) {
                    if (!preg_match('/^(sha256:)?[0-9a-fA-F]{64}$/', $p)) $valid = false;
                }
                if (!$valid) $val = '';
            }
            break;
        case 'HSYNC_BUCKET':
            if (!preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9_-]*[a-zA-Z0-9])?$/', $val)) $val = '';
            break;
        case 'HSYNC_CA_CERT':
            // Absolute path to an existing readable PEM file, or empty.
            if ($val !== '' && (!str_starts_with($val, '/') || !is_file($val))) $val = '';
            break;
        case 'HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS':
            // Comma-separated UDP ports (1-65535), order preserved; invalid and
            // duplicate entries are dropped (the client applies the same
            // normalization on load). Empty = single-port dialing (only the
            // rendezvous/default port is tried).
            $ports = [];
            foreach (array_map('trim', explode(',', $val)) as $p) {
                if ($p === '' || !preg_match('/^[0-9]{1,5}$/', $p)) continue;
                $n = (int)$p;
                if ($n >= 1 && $n <= 65535 && !in_array($n, $ports, true)) $ports[] = $n;
            }
            $val = implode(',', $ports);
            break;
        case 'HSYNC_RENDEZVOUS_SERVER_TRUST':
            // Rendezvous-server identity check.
            if (!in_array($val, ['auto', 'ask', 'strict', 'none'], true)) $val = '';
            break;
        case 'HSYNC_RENDEZVOUS_TRANSPORT':
            // Transport(s) used to reach the rendezvous server(s) (auto
            // races QUIC/UDP and TLS/TCP).
            if (!in_array($val, ['auto', 'quic', 'tcp'], true)) $val = '';
            break;
        case 'HSYNC_SERVER_TRUST':
            // Server identity check (auto prefers a CA chain, else remembers).
            if (!in_array($val, ['auto', 'ask', 'strict', 'none'], true)) $val = '';
            break;
        case 'HSYNC_MIN_FREE_DISK':
            // A size with an explicit unit ("500MB", "2GB") or "0" (off): the
            // client rejects a bare number so a value cannot be read as bytes
            // when MB was meant.
            if ($val === '0') {
                break;
            }
            if (!preg_match('/^[0-9]+(\.[0-9]+)?\s*(B|K|KB|KiB|M|MB|MiB|G|GB|GiB|T|TB|TiB)$/i', $val)) $val = '';
            break;
        case 'HSYNC_MAX_BW_UPLOAD':
        case 'HSYNC_MAX_BW_DOWNLOAD':
            // Empty (unlimited) or a size with an explicit unit. The form
            // labels the field in MB/s, so a bare number is read as MB: the
            // client itself requires a unit.
            if (preg_match('/^[0-9]+(\.[0-9]+)?$/', $val)) {
                $val .= 'MB';
            }
            if ($val !== '' && !preg_match('/^[0-9]+(\.[0-9]+)?\s*(B|K|KB|KiB|M|MB|MiB|G|GB|GiB|T|TB|TiB)$/i', $val)) {
                $val = '';
            }
            break;
        case 'HSYNC_TRASH_DIR':
            // Absolute path for the trash store, or empty for the client's
            // default (inside the state directory). Never inside the share
            // nor around it: the store must not be synced.
            if ($val === '') {
                break;
            }
            $share = (string)($post['HSYNC_PATH'] ?? '');
            if ($share === '') {
                $share = HSYNC_DEFAULT_DATA;
            }
            $own = [HSYNC_ROOT . '/trash', HSYNC_STATE_DIR . '/trash'];
            if (!hsync_is_data_path($val, $own)
                || hsync_path_within($val, $share)
                || hsync_path_within($share, $val)) {
                $val = '';
            }
            break;
        case 'HSYNC_TRASH_RETENTION_DAYS':
            // How long a trashed file stays restorable; 0 keeps it until the
            // size budget prunes it or the trash is emptied (ADR-0056).
            $val = clamp_int($val, 0, 3650, 30);
            break;
        case 'HSYNC_TRASH_MAX_SIZE':
            // Byte budget of the whole trash store, the unit the client's
            // HSYNC_TRASH_MAX_SIZE uses; the form edits whole GB and app.js
            // converts. 0 = derive it from the filesystem that hosts the trash.
            // 1 TiB is the ceiling the form offers.
            $val = clamp_int($val, 0, 1099511627776, 0);
            break;
        case 'HSYNC_PEER_RENDEZVOUS_TIMEOUT':
            $val = clamp_int($val, 5, 60, 10);
            break;
        case 'HSYNC_HTTP_TIMEOUT':
            $val = clamp_int($val, 1, 300, 30);
            break;
        case 'HSYNC_RECONNECT_DELAY':
            $val = clamp_int($val, 1, 60, 5);
            break;
        case 'HSYNC_STABILITY_DELAY':
            $val = clamp_int($val, 1, 60, 5);
            break;
        case 'HSYNC_MAX_WAIT_TIMEOUT':
            $val = clamp_int($val, 10, 3600, 120);
            break;
        case 'HSYNC_MAX_CONCURRENT_TRANSFERS':
            // 0 = let auto-tuning decide the parallelism.
            $val = clamp_int($val, 0, 20, 0);
            break;
        case 'HSYNC_MASS_DELETE_THRESHOLD':
            $val = clamp_int($val, 0, 100000, 50);
            break;
        case 'HSYNC_MASS_DELETE_PERCENT':
            $val = clamp_int($val, 0, 100, 50);
            break;
        case 'HSYNC_P2P_PASSPHRASE':
            // User password: the client enforces >=12 characters and derives
            // the group key. Count code points (not bytes) when mbstring is
            // available.
            $password_len = function_exists('mb_strlen')
                ? mb_strlen($val, 'UTF-8')
                : strlen($val);
            if ($val !== '' && $password_len < 12) $val = '';
            break;
        case 'HSYNC_P2P_PEER_READ_CAP':
            $val = clamp_int($val, 1, 32, 2);
            break;
        case 'HSYNC_P2P_PEER_SOURCES_MAX':
            $val = clamp_int($val, 1, 8, 3);
            break;
        case 'HSYNC_P2P_PORT':
            // 0 = auto-assign.
            $val = clamp_int($val, 0, 65535, 0);
            break;
        case 'HSYNC_MAX_INBOUND_SIZE_MB':
            $val = clamp_int($val, 0, 10000000, 10240);
            break;
        case 'HSYNC_INTERVAL':
            // 0 disables the periodic check; any other value is 20-3600 s.
            $interval = clamp_int($val, 0, 3600, 0);
            if ((int)$interval !== 0 && (int)$interval < 20) $interval = '20';
            $val = $interval;
            break;
        case 'HSYNC_DELTA_MIN_FILE_SIZE':
        case 'HSYNC_DELTA_MIN_FILE_SIZE_P2P':
            $val = clamp_int(
                $val,
                0,
                1048576,
                $key === 'HSYNC_DELTA_MIN_FILE_SIZE' ? 256 : 1024
            );
            break;
        case 'HSYNC_TRANSFER_RETRY_MIN_WAIT':
        case 'HSYNC_TRANSFER_RETRY_MAX_WAIT':
            if (!preg_match('/^[0-9]*\.?[0-9]*$/', $val)) $val = '';
            break;
        case 'HSYNC_P2P_TRUST':
            if (!in_array($val, ['auto', 'ask', 'strict'], true)) $val = '';
            break;
        case 'HSYNC_DELETION_POLICY':
            if (!in_array($val, ['keep', 'propagate'], true)) $val = '';
            break;
        case 'HSYNC_PREFER_MASTER':
        case 'HSYNC_NEVER_MASTER':
        case 'HSYNC_INSECURE':
        case 'HSYNC_QUIET':
        case 'HSYNC_DRY_RUN':
        case 'HSYNC_MASS_DELETE_GUARD':
        case 'HSYNC_MAP_DATA_PORT':
        case 'HSYNC_P2P_QUIC':
        case 'HSYNC_MDNS':
        case 'HSYNC_RENDEZVOUS_SERVER_TOFU':
        case 'HSYNC_SERVER_TOFU':
        case 'HSYNC_AUTOTUNE':
        case 'HSYNC_P2P_SERVE_BLOCKS':
        case 'HSYNC_P2P_FETCH_FROM_PEERS':
        case 'HSYNC_P2P_PUBLISH_INVENTORY':
        case 'HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES':
        case 'HSYNC_P2P_ALLOW_UNAUTHENTICATED':
        case 'HSYNC_ALLOW_DELETIONS':
        case 'HSYNC_COMPRESSION_ENABLED':
        case 'HSYNC_DELTA_ENABLED':
        case 'HSYNC_EARLY_TRANSFER':
        case 'HSYNC_VERBOSE':
            if (!in_array($val, ['true', 'false'], true)) $val = 'false';
            break;
    }

    if ($val === '' && $typed !== '' && in_array($key, REFUSE_INVALID_KEYS, true)) {
        $refused[] = $key;
    }
    if ($val === '') {
        $val = DEFAULT_VALUES[$key] ?? '';
    }

    // POSIX single-quote escaping: embed '  as '\''
    $escaped = str_replace("'", "'\\''", $val);
    $lines[] = "{$key}='{$escaped}'";
    $written[$key] = $val;
}

if ($refused !== []) {
    // Nothing is written: the stored configuration stays in force.
    hsync_reply(['ok' => false, 'error' => 'invalid_fields', 'fields' => $refused], 400);
}

// The config dir and the file must not be writable by group/other: hsync.env is
// sourced as root by start.sh, so a non-root-writable config would allow local
// privilege escalation. PHP runs as root here, so the rename keeps root ownership.
if (!is_dir(HSYNC_CONFIG)) {
    mkdir(HSYNC_CONFIG, 0750, true);
}
if (!hsync_write_private(HSYNC_ENV, implode("\n", $lines) . "\n")) {
    hsync_reply(['ok' => false, 'error' => 'write_failed'], 500);
}

$changed = [];
foreach (STARTUP_ONLY_KEYS as $key) {
    if ((string)($stored[$key] ?? '') !== (string)($written[$key] ?? '')) {
        $changed[] = $key;
    }
}

hsync_reply([
    'ok' => true,
    'restart_required' => $changed !== [] && hsync_service_running(),
    'restart_keys' => $changed,
]);
