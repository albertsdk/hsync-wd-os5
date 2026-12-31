# Decisions

| ADR | Decision | Where |
| --- | --- | --- |
| 001 | Own repository | `compile.sh` |
| 002 | Packaged version = client version | `compile.sh::get_version` |
| 003 | buster for both families | `packaging/Dockerfile.builder` |
| 004 | `mksapkg-OS5` in a container | `compile.sh::_run_mksapkg` |
| 005 | One committed icon | `compile.sh::_stage_package_tree` |
| 006 | UI owns the whole `hsync.env` | `packaging/Apkg/web/env_lib.php::HSYNC_CONFIG_KEYS` |
| 007 | Trash UI runs client verbs | `packaging/Apkg/web/trash.php` |

## ADR 001 — WD OS5 packaging lives in its own repository

The packaging shares nothing with the client's CLI packaging except the binary, and
is the only part needing a buster cross-build, a bullseye side-car and a vendor tool.
`hsync-wd-os5` is standalone, consumes the client as **sources from a sibling
checkout** and owns the whole `.bin` pipeline. The client repo has no WD-specific
code; `hsync-client` and `hsync-common` must be cloned as siblings to build.

## ADR 002 — The packaged version is the client version

`apkg.rc` `Version`, the `VERSION` file and the file name must agree with the
engine's `HSYNC_VERSION`. `compile.sh::get_version` reads `hsync-client/pyproject.toml`
(`-v` / `HSYNC_VERSION` override); `compile.sh::_verify_embedded_version` refuses a
major/minor drift from `hsync-common/hsync_common/constants.py::HSYNC_VERSION`
(patch drift warns; only a suffix may be added). Why: one place to bump, and a mixed
checkout fails the build instead of shipping a dashboard version that lies about its engine.

## ADR 003 — Debian 10 (buster) for both CPU families

Stock OS5 exposes glibc ≤ 2.30; a modern-host binary fails with `GLIBC_X.XX not found`.
Both families are frozen in buster images, even on an amd64 host (the glibc ceiling,
not the host, decides). `cryptography` needs OpenSSL ≥ 3 while buster ships 1.1.1, so
the builder compiles a static OpenSSL 3 (`packaging/Dockerfile.builder`).

## ADR 004 — mksapkg-OS5 runs inside a container

The vendor tool is a prebuilt x86-64 binary needing `libxml2.so.2` and
`openssl bf-cbc`, which modern hosts lack. `compile.sh::_build_mksapkg_image` builds a
local bullseye image and `compile.sh::_run_mksapkg` runs the cached tool there, staging
parent mounted at `/work`, host uid (the tool drops the artifact next to its CWD).
Works on any distribution; artifacts stay caller-owned; the image is local-only.

## ADR 005 — One committed icon, copied at staging time

`apkg.rc` declares `Icon: hsync.png` at the package root while the UI serves
`web/hsync.png`. The latter is the single committed source and
`compile.sh::_stage_package_tree` copies it, so there is no generated file and no
Pillow build dependency, and the metadata path always resolves.

## ADR 006 — The web UI owns the whole `hsync.env` file

A partial update would let a removed key keep a stale value (e.g. a trust pin).
`packaging/Apkg/web/config_set.php` writes every `HSYNC_CONFIG_KEYS` entry on each Save after
clamping numbers, and refuses the whole Save on an invalid text or choice. Consequence: manual edits to whitelisted keys are overwritten by
a Save, and a key with no form field falls back to its default.

## ADR 007 — The trash UI runs the client's own verbs, without stopping the service

The trash store is a client contract (`hsync trash`, ADR-0056 in `hsync-common`);
re-implementing it in PHP would fork it, and stopping the daemon would turn a listing
into an outage. `packaging/Apkg/web/trash.php` wraps `hsync trash list/restore/empty`
via `packaging/Apkg/web/env_lib.php::hsync_run`, with the same `HSYNC_STATE_DIR` /
`HSYNC_TRASH_DIR` as the launcher, and never reads the store layout. Trade-off: the
client's English error text is shown as a detail beside a translated message.
