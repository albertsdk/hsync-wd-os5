#!/bin/sh
#
# start.sh — translate hsync.env into CLI flags and launch the daemon.
#
# The script is invoked by the OS5 service manager (and re-invoked by the
# web UI's service.php). It reads the user configuration from
# /mnt/HD/HD_a2/hsync/config/hsync.env, builds the appropriate argument
# vector for the hsync binary, and runs it under nohup with the log in
# /mnt/HD/HD_a2/hsync/log/hsync.log.

set -u

APKG_PATH=$(readlink -f "$1")
. "${APKG_PATH}/env"

# A refused start is explained in the log the web UI shows.
mkdir -p "${HSYNC_LOG_DIR}" "${HSYNC_RUN_DIR}"
LOG="${HSYNC_LOG_FILE}"

# ---------------------------------------------------------------------------
# Security: a file is only safe to `source` as root when it is owned by root
# (uid 0) and carries no write bit for group or other. This prevents a local
# NAS user from injecting shell commands into hsync.env that would otherwise
# run with root privileges at service start. Fails closed.
# ---------------------------------------------------------------------------
env_file_is_root_safe() {
    _f=$1
    _owner=$(stat -c '%u' "${_f}" 2>/dev/null) || _owner=""
    [ "${_owner}" = "0" ] || return 1
    _mode=$(stat -c '%a' "${_f}" 2>/dev/null) || _mode=""
    [ -n "${_mode}" ] || return 1
    while [ "${#_mode}" -gt 3 ]; do _mode=${_mode#?}; done
    while [ "${#_mode}" -lt 3 ]; do _mode="0${_mode}"; done
    _grp=$(printf '%s' "${_mode}" | cut -c2)
    _oth=$(printf '%s' "${_mode}" | cut -c3)
    case "${_grp}${_oth}" in
        *[2367]*) return 1 ;;
    esac
    return 0
}

HSYNC_BIN="${APKG_PATH}/bin/${BINARY}/${BINARY}"

if [ ! -x "${HSYNC_BIN}" ]; then
    echo "hsync executable missing or not executable: ${HSYNC_BIN}" >> "$LOG"
    exit 1
fi

# One daemon per NAS: starting a running service changes nothing.
if [ -n "$(hsync_running_pids "${APKG_PATH}")" ]; then
    exit 0
fi

# Load user configuration; fall back to a minimal default profile.
#
# hsync.env is sourced into this root shell, so sourcing an attacker-writable
# file would execute arbitrary commands as root. Only source it when it is
# root-owned and not writable by group or other; otherwise refuse to start.
if [ -f "${HSYNC_ENV_FILE}" ]; then
    if ! env_file_is_root_safe "${HSYNC_ENV_FILE}"; then
        echo "REFUSING to source unsafe ${HSYNC_ENV_FILE}: must be root-owned and not group/other-writable" >> "$LOG"
        exit 1
    fi
    # shellcheck disable=SC1090
    . "${HSYNC_ENV_FILE}"
fi

# These values are the defaults the web UI ships and match the desktop
# application, with one deliberate exception: the NAS is a backup target, so
# deletions from the clients are never applied (HSYNC_DELETION_POLICY=keep)
# and the backup cannot lose files because a source host removed them.
: "${HSYNC_MODE:=p2p}"
: "${HSYNC_DEVICE_NAME:=}"
: "${HSYNC_PATH:=${HSYNC_DATA_DIR}}"
: "${HSYNC_BUCKET:=my-bucket}"
: "${HSYNC_SYNC_DIRECTION:=bidirectional}"
: "${HSYNC_FILTER_PATH:=}"
: "${HSYNC_IGNORE_PATTERNS:=}"
: "${HSYNC_P2P_GROUP:=my-group}"
: "${HSYNC_P2P_PASSPHRASE:=}"
: "${HSYNC_P2P_PORT:=0}"
: "${HSYNC_PREFER_MASTER:=false}"
: "${HSYNC_NEVER_MASTER:=false}"
: "${HSYNC_P2P_TRUST:=auto}"
: "${HSYNC_P2P_SERVE_BLOCKS:=true}"
: "${HSYNC_P2P_FETCH_FROM_PEERS:=true}"
: "${HSYNC_P2P_PUBLISH_INVENTORY:=true}"
: "${HSYNC_P2P_PEER_READ_CAP:=2}"
: "${HSYNC_P2P_PEER_SOURCES_MAX:=3}"
: "${HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES:=false}"
: "${HSYNC_P2P_ALLOW_UNAUTHENTICATED:=false}"
: "${HSYNC_ALLOW_DELETIONS:=false}"
: "${HSYNC_TRASH_DIR:=}"
: "${HSYNC_TRASH_RETENTION_DAYS:=30}"
: "${HSYNC_TRASH_MAX_SIZE:=}"
: "${HSYNC_PEER_RENDEZVOUS_TIMEOUT:=10}"
: "${HSYNC_RENDEZVOUS_SERVER_ENDPOINTS:=}"
: "${HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS:=}"
: "${HSYNC_RENDEZVOUS_SERVER_TOFU:=false}"
: "${HSYNC_RENDEZVOUS_SERVER_TRUST:=auto}"
: "${HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS:=}"
: "${HSYNC_RENDEZVOUS_TRANSPORT:=auto}"
: "${HSYNC_MAP_DATA_PORT:=true}"
: "${HSYNC_P2P_QUIC:=true}"
: "${HSYNC_MDNS:=true}"
: "${HSYNC_SERVER_URL:=}"
: "${HSYNC_API_KEY:=}"
: "${HSYNC_INSECURE:=false}"
: "${HSYNC_CA_CERT:=}"
: "${HSYNC_SERVER_TRUST:=auto}"
: "${HSYNC_SERVER_FINGERPRINTS:=}"
: "${HSYNC_SERVER_TOFU:=false}"
: "${HSYNC_INTERVAL:=0}"
: "${HSYNC_DELETION_POLICY:=keep}"
: "${HSYNC_COMPRESSION_ENABLED:=true}"
: "${HSYNC_DELTA_ENABLED:=true}"
: "${HSYNC_DELTA_MIN_FILE_SIZE:=256}"
: "${HSYNC_DELTA_MIN_FILE_SIZE_P2P:=1024}"
: "${HSYNC_EARLY_TRANSFER:=false}"
: "${HSYNC_MAX_BW_UPLOAD:=}"
: "${HSYNC_MAX_BW_DOWNLOAD:=}"
: "${HSYNC_MIN_FREE_DISK:=500MB}"
: "${HSYNC_MAX_INBOUND_SIZE_MB:=10240}"
: "${HSYNC_VERBOSE:=false}"
: "${HSYNC_QUIET:=false}"
: "${HSYNC_DRY_RUN:=false}"
: "${HSYNC_AUTOTUNE:=true}"
: "${HSYNC_MAX_CONCURRENT_TRANSFERS:=0}"
: "${HSYNC_MASS_DELETE_GUARD:=true}"
: "${HSYNC_MASS_DELETE_THRESHOLD:=50}"
: "${HSYNC_MASS_DELETE_PERCENT:=50}"
: "${HSYNC_HTTP_TIMEOUT:=30}"
: "${HSYNC_RECONNECT_DELAY:=5}"
: "${HSYNC_STABILITY_DELAY:=5}"
: "${HSYNC_MAX_WAIT_TIMEOUT:=120}"
: "${HSYNC_TRANSFER_RETRY_MIN_WAIT:=}"
: "${HSYNC_TRANSFER_RETRY_MAX_WAIT:=}"
: "${HSYNC_NTP_HOSTS:=}"

# Numeric guard: a hand-edited hsync.env must never make the launcher pass a
# non-numeric token to a numeric CLI flag.
is_uint() { case "$1" in ''|*[!0-9]*) return 1 ;; *) return 0 ;; esac; }
is_uint_gt0() { is_uint "$1" && [ "$1" -gt 0 ]; }

# Enum guard for the hand-editable policy/direction fields.
case "${HSYNC_SYNC_DIRECTION}" in
    bidirectional|upload-only|download-only) ;;
    *) HSYNC_SYNC_DIRECTION=bidirectional ;;
esac
case "${HSYNC_SERVER_TRUST}" in
    auto|ask|strict|none) ;;
    *) HSYNC_SERVER_TRUST=auto ;;
esac
case "${HSYNC_RENDEZVOUS_SERVER_TRUST}" in
    auto|ask|strict|none) ;;
    *) HSYNC_RENDEZVOUS_SERVER_TRUST=auto ;;
esac
case "${HSYNC_RENDEZVOUS_TRANSPORT}" in
    auto|quic|tcp) ;;
    *) HSYNC_RENDEZVOUS_TRANSPORT=auto ;;
esac

# Relative subfolder only: an absolute path would escape the bucket root.
case "${HSYNC_FILTER_PATH}" in
    /*) HSYNC_FILTER_PATH= ;;
esac

mkdir -p "${HSYNC_PATH}"

# ---------------------------------------------------------------------------
# Build the argument vector. The subcommand is always the first token: ``p2p``
# for peer-to-peer and ``server`` for the central server.
# ---------------------------------------------------------------------------
case "${HSYNC_MODE}" in
    p2p)    SUBCOMMAND="p2p" ;;
    server) SUBCOMMAND="server" ;;
    *)
        echo "Unknown HSYNC_MODE=${HSYNC_MODE}" >> "$LOG"
        exit 1
        ;;
esac

set -- "${SUBCOMMAND}" \
    --bucket "${HSYNC_BUCKET}" \
    --path "${HSYNC_PATH}"

[ "${HSYNC_ALLOW_DELETIONS}" = "true" ] && set -- "$@" --allow-deletions
# Restore window of the local trash (ADR-0056). A non-numeric hand edit is
# dropped so the client default applies instead of aborting the startup.
is_uint "${HSYNC_TRASH_RETENTION_DAYS}" \
    && set -- "$@" --trash-retention "${HSYNC_TRASH_RETENTION_DAYS}"

case "${HSYNC_MODE}" in
    p2p)
        # p2p transport is HTTPS/WSS-only (protocol p2p/3): the master always
        # serves over TLS with a persistent self-signed identity and advertises
        # its certificate fingerprint, which slaves pin (TOFU). There is no
        # plain-HTTP option.
        [ -n "${HSYNC_P2P_TRUST}" ]                    && set -- "$@" --p2p-trust "${HSYNC_P2P_TRUST}"
        [ "${HSYNC_P2P_SERVE_BLOCKS}" = "false" ]     && set -- "$@" --no-serve-peer-blocks
        [ "${HSYNC_P2P_FETCH_FROM_PEERS}" = "false" ] && set -- "$@" --no-fetch-from-peers
        [ "${HSYNC_P2P_PUBLISH_INVENTORY}" = "false" ] && set -- "$@" --no-publish-inventory
        [ "${HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES}" = "true" ] && set -- "$@" --allow-unauthenticated-writes
        [ "${HSYNC_P2P_ALLOW_UNAUTHENTICATED}" = "true" ] && set -- "$@" --allow-unauthenticated-p2p
        [ -n "${HSYNC_P2P_GROUP}" ]                   && set -- "$@" --group "${HSYNC_P2P_GROUP}"
        is_uint_gt0 "${HSYNC_P2P_PORT}"               && set -- "$@" --listen-port "${HSYNC_P2P_PORT}"
        # A non-numeric or empty timeout must never reach the CLI: it would
        # abort the startup, so the client's own default applies instead.
        is_uint_gt0 "${HSYNC_PEER_RENDEZVOUS_TIMEOUT}"      && set -- "$@" --peer-rendezvous-timeout "${HSYNC_PEER_RENDEZVOUS_TIMEOUT}"
        # A p2p master is always bidirectional, so "prefer master" cannot be
        # combined with a one-way direction (the client rejects that pair). It
        # also serves its whole folder, so a subfolder filter excludes the role.
        if [ "${HSYNC_PREFER_MASTER}" = "true" ] && [ "${HSYNC_SYNC_DIRECTION}" = "bidirectional" ] \
            && [ -z "${HSYNC_FILTER_PATH}" ]; then
            set -- "$@" --prefer-master
        fi
        [ "${HSYNC_NEVER_MASTER}" = "true" ]          && set -- "$@" --never-master
        ;;
    server)
        if [ -z "${HSYNC_SERVER_URL}" ]; then
            echo "HSYNC_MODE=server requires HSYNC_SERVER_URL" >> "$LOG"
            exit 1
        fi
        # The full server URL is exported below: the bare-hostname form is
        # only for interactive command lines, the NAS wrapper uses the env
        # fallback.
        ;;
esac

# Periodic full check: 0 disables it, which is what the UI stores for
# "Disabled". --interval carries the intent in both directions: an absent flag
# means the client default, not "off".
if is_uint_gt0 "${HSYNC_INTERVAL}"; then
    HSYNC_INTERVAL_RESOLVED="${HSYNC_INTERVAL}"
    [ "${HSYNC_INTERVAL_RESOLVED}" -lt 20 ] && HSYNC_INTERVAL_RESOLVED=20
    set -- "$@" --interval "${HSYNC_INTERVAL_RESOLVED}"
else
    set -- "$@" --interval 0
fi
[ "${HSYNC_DELETION_POLICY}" = "keep" ] && set -- "$@" --deletion-policy keep
[ "${HSYNC_COMPRESSION_ENABLED}" = "false" ] && set -- "$@" --no-compression
[ "${HSYNC_DELTA_ENABLED}" = "false" ] && set -- "$@" --no-delta
[ "${HSYNC_EARLY_TRANSFER}" = "true" ] && set -- "$@" --early-transfer
[ "${HSYNC_DRY_RUN}" = "true" ]        && set -- "$@" --dry-run
set -- "$@" --sync-direction "${HSYNC_SYNC_DIRECTION}"
[ -n "${HSYNC_FILTER_PATH}" ]          && set -- "$@" --subdir "${HSYNC_FILTER_PATH}"
if [ -n "${HSYNC_IGNORE_PATTERNS}" ]; then
    _old_ifs=$IFS
    IFS=','
    set -f
    for _pattern in ${HSYNC_IGNORE_PATTERNS}; do
        [ -n "${_pattern}" ] && set -- "$@" --ignore-pattern "${_pattern}"
    done
    set +f
    IFS=$_old_ifs
fi
# Delta floors are edited in KB (the desktop unit) and passed in bytes.
is_uint "${HSYNC_DELTA_MIN_FILE_SIZE}" \
    && set -- "$@" --delta-min-file-size "$(( HSYNC_DELTA_MIN_FILE_SIZE * 1024 ))"
is_uint "${HSYNC_DELTA_MIN_FILE_SIZE_P2P}" \
    && set -- "$@" --delta-min-file-size-p2p "$(( HSYNC_DELTA_MIN_FILE_SIZE_P2P * 1024 ))"
[ -n "${HSYNC_MAX_BW_UPLOAD}" ]        && set -- "$@" --limit-upload "${HSYNC_MAX_BW_UPLOAD}"
[ -n "${HSYNC_MAX_BW_DOWNLOAD}" ]      && set -- "$@" --limit-download "${HSYNC_MAX_BW_DOWNLOAD}"
[ -n "${HSYNC_MIN_FREE_DISK}" ]        && set -- "$@" --min-free-disk-space "${HSYNC_MIN_FREE_DISK}"
is_uint "${HSYNC_MAX_INBOUND_SIZE_MB}" && set -- "$@" --max-inbound-size "${HSYNC_MAX_INBOUND_SIZE_MB}"
is_uint_gt0 "${HSYNC_MAX_CONCURRENT_TRANSFERS}" \
    && set -- "$@" --max-concurrent-transfers "${HSYNC_MAX_CONCURRENT_TRANSFERS}"
[ "${HSYNC_MASS_DELETE_GUARD}" = "false" ] && set -- "$@" --no-mass-delete-guard
is_uint "${HSYNC_MASS_DELETE_THRESHOLD}" \
    && set -- "$@" --mass-delete-threshold "${HSYNC_MASS_DELETE_THRESHOLD}"
is_uint "${HSYNC_MASS_DELETE_PERCENT}" \
    && set -- "$@" --mass-delete-percent "${HSYNC_MASS_DELETE_PERCENT}"
[ "${HSYNC_VERBOSE}" = "true" ]        && set -- "$@" --verbose
[ "${HSYNC_QUIET}" = "true" ]          && set -- "$@" --quiet
[ "${HSYNC_AUTOTUNE}" = "false" ]      && set -- "$@" --no-autotune
is_uint "${HSYNC_HTTP_TIMEOUT}"        && set -- "$@" --http-timeout "${HSYNC_HTTP_TIMEOUT}"
is_uint "${HSYNC_RECONNECT_DELAY}"     && set -- "$@" --retry-delay "${HSYNC_RECONNECT_DELAY}"
is_uint "${HSYNC_STABILITY_DELAY}"     && set -- "$@" --stability-delay "${HSYNC_STABILITY_DELAY}"
is_uint "${HSYNC_MAX_WAIT_TIMEOUT}"    && set -- "$@" --max-wait-timeout "${HSYNC_MAX_WAIT_TIMEOUT}"
if [ "${HSYNC_MODE}" = "server" ]; then
    [ "${HSYNC_INSECURE}" = "true" ] && set -- "$@" --insecure
    [ -n "${HSYNC_CA_CERT}" ]        && set -- "$@" --ca-cert "${HSYNC_CA_CERT}"
fi

# ---------------------------------------------------------------------------
# Launch under nohup. Secrets are exported (not passed as flags) so the binary
# picks them up via HSYNC_API_KEY / HSYNC_P2P_PASSPHRASE without leaking them through
# ``ps``. HSYNC_NTP_HOSTS is exported too because it is read from the process
# environment (never a CLI flag) by the client's SNTP probe (ADR-0023).
#
# NOTE: start.sh is deliberately "allexport-free": every variable the daemon
# must see is exported *explicitly* here. If you add an env-driven feature,
# add its export below as well — a sourced variable that is never exported is
# invisible to the nohup'd binary.
# ---------------------------------------------------------------------------
export HSYNC_DEVICE_NAME
export HSYNC_API_KEY
export HSYNC_P2P_PASSPHRASE
export HSYNC_P2P_SERVE_BLOCKS
export HSYNC_P2P_FETCH_FROM_PEERS
export HSYNC_P2P_PUBLISH_INVENTORY
export HSYNC_P2P_PEER_READ_CAP
export HSYNC_P2P_PEER_SOURCES_MAX
export HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES
export HSYNC_NTP_HOSTS
# Cross-network rendezvous: the rendezvous host and the UPnP choice are
# env-driven (the client also accepts a positional, but the service exports
# them so no argument ordering is involved).
export HSYNC_RENDEZVOUS_SERVER_ENDPOINTS
export HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS
export HSYNC_RENDEZVOUS_SERVER_TOFU
export HSYNC_RENDEZVOUS_SERVER_TRUST
export HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS
export HSYNC_RENDEZVOUS_TRANSPORT
export HSYNC_MAP_DATA_PORT
export HSYNC_P2P_QUIC
export HSYNC_MDNS
# Server-mode endpoint: exported like the keys above — the client reads it
# from the environment (no CLI flag carries the URL).
export HSYNC_SERVER_URL
# Server TLS trust (ADR-0036): the pin/tofu/policy are env-driven too.
export HSYNC_SERVER_TRUST
export HSYNC_SERVER_FINGERPRINTS
export HSYNC_SERVER_TOFU
# Per-file retry waits have no CLI flags; EnvSettings reads them from the
# process environment. Empty values stay unset so autotune/defaults apply.
[ -n "${HSYNC_TRANSFER_RETRY_MIN_WAIT}" ] && export HSYNC_TRANSFER_RETRY_MIN_WAIT
[ -n "${HSYNC_TRANSFER_RETRY_MAX_WAIT}" ] && export HSYNC_TRANSFER_RETRY_MAX_WAIT
# Causal state lives outside the synced folder (ADR-0025). Default next to
# the NAS config/log tree so it survives package upgrades.
HSYNC_STATE_DIR="${HSYNC_STATE_DIR:-/mnt/HD/HD_a2/hsync/state}"
export HSYNC_STATE_DIR
# Trash store location: exported (not a flag) like the state dir above, and left
# unset when empty so the client keeps its default (state dir/trash). The web
# UI's trash.php reads the same key, so both address one store.
[ -n "${HSYNC_TRASH_DIR}" ] && export HSYNC_TRASH_DIR
# Byte budget of the trash store (ADR-0056). The client reads the same key in
# bytes; a non-numeric hand edit is dropped so it derives the budget from the
# filesystem, and 0 means exactly that.
is_uint "${HSYNC_TRASH_MAX_SIZE}" || HSYNC_TRASH_MAX_SIZE=""
[ -n "${HSYNC_TRASH_MAX_SIZE}" ] && [ "${HSYNC_TRASH_MAX_SIZE}" -gt 0 ] \
    && export HSYNC_TRASH_MAX_SIZE

cd "${APKG_PATH}"
# The client writes and rotates the log file itself; the console copy is dropped.
# stderr carries what fails before the log is open (a refused option, a crash).
nohup "${HSYNC_BIN}" "$@" --log-file "${HSYNC_LOG_FILE}" > /dev/null 2>> "${HSYNC_LOG_FILE}" &
echo $! > "${HSYNC_PID_FILE}"

exit 0
