#!/bin/sh
#
# stop.sh — terminate the running hsync daemon.

set -u

APKG_PATH=$(readlink -f "$1")
. "${APKG_PATH}/env"

PIDS=$(hsync_running_pids "${APKG_PATH}")

if [ -n "${PIDS}" ]; then
    # shellcheck disable=SC2086
    kill ${PIDS} 2>/dev/null || true
    # Wait up to 15 s for a clean shutdown, then escalate.
    i=0
    while [ ${i} -lt 15 ] && [ -n "$(hsync_running_pids "${APKG_PATH}")" ]; do
        sleep 1
        i=$((i + 1))
    done
    PIDS=$(hsync_running_pids "${APKG_PATH}")
    # shellcheck disable=SC2086
    [ -n "${PIDS}" ] && kill -9 ${PIDS} 2>/dev/null || true
fi

rm -f "${HSYNC_PID_FILE}" 2>/dev/null || true
exit 0
