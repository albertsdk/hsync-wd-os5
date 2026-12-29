#!/bin/sh
#
# preinst.sh — runs before install.sh on package (re)install.
#
# Stops a running daemon. Persistent user data and configuration live under
# /mnt/HD/HD_a2/hsync/, outside the package path, and are never touched here.

NAS_PROG="/shares/Volume_1/Nas_Prog"
APKG_MODULE="hsync"
APKG_PATH="${NAS_PROG}/${APKG_MODULE}"

if [ -x "${APKG_PATH}/stop.sh" ]; then
    "${APKG_PATH}/stop.sh" "${APKG_PATH}" >/dev/null 2>&1 || true
fi

exit 0
