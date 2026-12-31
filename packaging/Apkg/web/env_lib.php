<?php
/*
 * env_lib.php — shared helpers for the hsync.env-backed endpoints.
 *
 * Runtime layout, the POSIX .env parser, the shared-folder resolver, the binary
 * runner and the JSON reply helper used by the configuration, ignore-list,
 * trust-store, probe and maintenance endpoints.
 */

const HSYNC_ROOT         = '/mnt/HD/HD_a2/hsync';
const HSYNC_ENV_FILE     = HSYNC_ROOT . '/config/hsync.env';
const HSYNC_CONFIG_DIR   = HSYNC_ROOT . '/config';
const HSYNC_STATE_DIR    = HSYNC_ROOT . '/state';
const HSYNC_PKG_DIR      = '/shares/Volume_1/Nas_Prog/hsync';
const HSYNC_BINARY       = HSYNC_PKG_DIR . '/bin/hsync/hsync';
const HSYNC_DEFAULT_DATA = HSYNC_ROOT . '/data';
const HSYNC_MAX_TEXT     = 262144;

// Every setting the web UI reads and writes: config_get.php emits exactly these
// keys and config_set.php persists all of them on each save.
const HSYNC_CONFIG_KEYS = [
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

function hsync_reply(array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Admit only requests the package's own page sends.
 *
 * The dashboard proxy admits only signed-in browsers, which says nothing about
 * the page that made the browser send the request. A page of another origin
 * cannot add a custom header without a CORS preflight, which no endpoint
 * answers, and ``Sec-Fetch-Site`` is written by the browser itself. Every
 * endpoint calls this before it reads any input; actions that change something
 * accept POST only.
 */
function hsync_require_request(string $method): void {
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
        || !in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true)) {
        hsync_reply(['ok' => false, 'error' => 'forbidden'], 403);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        hsync_reply(['ok' => false, 'error' => 'method_not_allowed'], 405);
    }
}

function hsync_parse_env(string $path): array {
    $vars = [];
    if (!file_exists($path)) {
        return $vars;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/', $line, $m)) {
            continue;
        }
        $val = $m[2];
        if (preg_match("/^'(.*)'$/s", $val, $q)) {
            $val = str_replace("'\\''", "'", $q[1]);
        } elseif (preg_match('/^"(.*)"$/s', $val, $q)) {
            $val = stripcslashes($q[1]);
        }
        $vars[$m[1]] = $val;
    }
    return $vars;
}

/** Absolute shared folder configured in hsync.env, never a traversal. */
function hsync_data_path(): string {
    $env = hsync_parse_env(HSYNC_ENV_FILE);
    $path = (string)($env['HSYNC_PATH'] ?? HSYNC_DEFAULT_DATA);
    if ($path === '' || $path[0] !== '/' || str_contains($path, '..')) {
        return HSYNC_DEFAULT_DATA;
    }
    return rtrim($path, '/');
}

/** Configured trash directory, or '' when the client's own default applies. */
function hsync_trash_override(): string {
    $env = hsync_parse_env(HSYNC_ENV_FILE);
    $path = (string)($env['HSYNC_TRASH_DIR'] ?? '');
    if ($path === '' || $path[0] !== '/' || str_contains($path, '..')) {
        return '';
    }
    return rtrim($path, '/');
}

/** The trash root the daemon uses: the override, else ``<state dir>/trash``. */
function hsync_trash_root(): string {
    $override = hsync_trash_override();
    return $override !== '' ? $override : HSYNC_STATE_DIR . '/trash';
}

/**
 * The daemon's sync direction, normalized: `hsync trash restore` refuses a
 * `download-only` folder, because the mirror rule would delete the file again.
 */
function hsync_sync_direction(): string {
    $env = hsync_parse_env(HSYNC_ENV_FILE);
    $direction = (string)($env['HSYNC_SYNC_DIRECTION'] ?? 'bidirectional');
    if (!in_array($direction, ['bidirectional', 'upload-only', 'download-only'], true)) {
        return 'bidirectional';
    }
    return $direction;
}

/** True when $path is $dir or lies below it (both absolute, compared by component). */
function hsync_path_within(string $path, string $dir): bool {
    return str_starts_with(rtrim($path, '/') . '/', rtrim($dir, '/') . '/');
}

/**
 * True when $path may hold synced files or the trash store.
 *
 * The service runs as root, so the folder must be a real folder of a data
 * volume: never the system, a whole volume, the installed package or the
 * service's own configuration and state. Symlinks are resolved on the part of
 * the path that exists. $own lists the folders below HSYNC_ROOT that the
 * setting may use.
 */
function hsync_is_data_path(string $path, array $own): bool {
    $volumes = '#^(?:/mnt/HD/HD_[a-z][0-9]+|/mnt/USB/[^/]+|/shares)/[^/]+#';
    if (str_contains($path, '..') || !preg_match($volumes, $path)) {
        return false;
    }
    $candidates = [$path];
    $existing = hsync_existing_ancestor($path);
    if (preg_match($volumes, $existing)) {
        $real = realpath($existing);
        if ($real === false) {
            return false;
        }
        $candidates[] = $real . substr($path, strlen($existing));
    }
    $protected = [HSYNC_ROOT, HSYNC_PKG_DIR, '/mnt/HD/HD_a2/Nas_Prog'];
    foreach ($candidates as $candidate) {
        foreach ($own as $dir) {
            if (hsync_path_within($candidate, $dir)) {
                continue 2;
            }
        }
        if (!preg_match($volumes, $candidate)
            || preg_match('#^/shares/Volume_[0-9]+/*$#', $candidate)) {
            return false;
        }
        foreach ($protected as $dir) {
            if (hsync_path_within($dir, $candidate) || hsync_path_within($candidate, $dir)) {
                return false;
            }
        }
    }
    return true;
}

/** Nearest existing ancestor of $path, so a not-yet-created store is comparable. */
function hsync_existing_ancestor(string $path): string {
    $dir = $path;
    while ($dir !== '/' && $dir !== '' && $dir !== '.' && !is_dir($dir)) {
        $dir = dirname($dir);
    }
    return $dir === '' ? '/' : $dir;
}

/** True when a file can be moved between the two paths with a rename. */
function hsync_same_volume(string $a, string $b): bool {
    $sa = @stat(hsync_existing_ancestor($a));
    $sb = @stat(hsync_existing_ancestor($b));
    if ($sa === false || $sb === false) {
        // Unknown: report "different" so the UI warns instead of promising a
        // rename that would silently copy the bytes.
        return false;
    }
    return $sa['dev'] === $sb['dev'];
}

/** Path of the daemon pid file (``HSYNC_PID`` overrides it for tests). */
function hsync_pid_file(): string {
    return defined('HSYNC_PID') ? HSYNC_PID : HSYNC_ROOT . '/run/hsync.pid';
}

/** True when $pid runs the packaged binary (``HSYNC_EXE`` overrides it for tests). */
function hsync_is_daemon_pid(string $pid): bool {
    if (!ctype_digit($pid) || $pid === '0') {
        return false;
    }
    $exe = @readlink('/proc/' . $pid . '/exe');
    $binary = realpath(defined('HSYNC_EXE') ? HSYNC_EXE : HSYNC_BINARY);
    // The kernel marks an executable replaced under a running process.
    return $exe !== false && $binary !== false
        && in_array($exe, [$binary, $binary . ' (deleted)'], true);
}

/**
 * True when the packaged daemon is running.
 *
 * Fastest-first, no external forks in the normal case: the pid file start.sh
 * writes, then ``pidof``. The pid file lives on the data volume and outlives a
 * crash or a reboot, so a pid counts only when it runs the packaged binary.
 * Consumers: ``service.php`` (start/stop/status) and ``config_set.php`` (a
 * setting the daemon reads only at startup needs a restart to reach it).
 */
function hsync_service_running(): bool {
    $pid_file = hsync_pid_file();
    if (is_readable($pid_file)) {
        $pid = trim((string)@file_get_contents($pid_file));
        if (hsync_is_daemon_pid($pid)) {
            return true;
        }
    }
    if (function_exists('shell_exec')) {
        $out = @shell_exec('pidof ' . escapeshellarg(basename(HSYNC_BINARY)) . ' 2>/dev/null');
        foreach (preg_split('/\s+/', trim((string)$out)) as $pid) {
            if (hsync_is_daemon_pid($pid)) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Run the packaged binary with the state and trash directories the service uses.
 *
 * The argument vector and the environment go straight to the process: no shell
 * is involved, and the password never appears in a command line.
 */
function hsync_run(array $args): array {
    $env = hsync_parse_env(HSYNC_ENV_FILE);
    $trash = hsync_trash_override();
    $environment = getenv();
    $environment['HSYNC_STATE_DIR'] = HSYNC_STATE_DIR;
    $environment['HSYNC_P2P_PASSPHRASE'] = (string)($env['HSYNC_P2P_PASSPHRASE'] ?? '');
    if ($trash !== '') {
        // A relocated store must be addressed by the maintenance verbs too, or
        // a restore would look in the default location (ADR-0056).
        $environment['HSYNC_TRASH_DIR'] = $trash;
    }
    $command = [defined('HSYNC_EXE') ? HSYNC_EXE : HSYNC_BINARY, ...array_map('strval', $args)];
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($command, $descriptors, $pipes, null, $environment);
    if (!is_resource($proc)) {
        return [false, '', 'cannot_execute'];
    }
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return [$code === 0, $out, $err];
}

/** Write $content to $target atomically with root-owned 0640 permissions. */
function hsync_write_private(string $target, string $content): bool {
    $dir = dirname($target);
    $tmp = tempnam($dir, '.' . basename($target) . '.');
    if ($tmp === false) {
        return false;
    }
    if (file_put_contents($tmp, $content) !== strlen($content)) {
        @unlink($tmp);
        return false;
    }
    chmod($tmp, 0640);
    if (!rename($tmp, $target)) {
        @unlink($tmp);
        return false;
    }
    chmod($target, 0640);
    return true;
}
