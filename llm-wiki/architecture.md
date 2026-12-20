# Architecture

A `.bin` is a signed tar of one **staged package tree**: the committed
`packaging/Apkg`, the frozen client under `bin/hsync/` (PyInstaller `--onedir`),
an icon, the `LICENSE` (BSD-3-Clause requires it with binary distributions) and a
rendered `apkg.rc`. `mksapkg-OS5` produces it; the OS5 dashboard validates
`apkg.sign` at upload.

## Map

| Layer | Entry points | Role |
| --- | --- | --- |
| Build entry | `compile.sh::main` | dispatch to `build_wd_os5` / `build_wd_os5_all` |
| Source staging | `compile.sh::_stage_context` | copy sibling `hsync-client` + `hsync-common` into the Docker context |
| Freezer | `compile.sh::_docker_build`, `compile.sh::_run_pyinstaller_in_docker` | buster image per CPU family, PyInstaller inside |
| Package staging | `compile.sh::_stage_package_tree`, `compile.sh::_install_binary` | disposable Apkg copy, icon, `VERSION`, rendered `apkg.rc`, binary |
| Packer | `compile.sh::_run_mksapkg`, `compile.sh::_wdos5_package_model` | `mksapkg-OS5` in a bullseye container, normalised `.bin` name |
| Lifecycle / launcher | `packaging/Apkg/*.sh` | install/boot/service control; `start.sh` turns `hsync.env` into the daemon command |
| Web UI | `packaging/Apkg/web/` | config, service control, log, ignore list, trust, probes, reset, trash |

## Client embedding

Same contract as `hsync-desktop`: **sources from a sibling checkout**, never a
Poetry dependency and never an import of client internals. A major/minor drift
between the client `pyproject.toml`, `hsync-common/hsync_common/constants.py::HSYNC_VERSION`
and the requested version aborts the build (patch drift warns; the requested
version may only add a suffix), so a `.bin` cannot advertise a version its engine
does not report (`compile.sh::_verify_embedded_version`, `compile.sh::_version_relation`).

## CPU families

OS5 firmware exposes glibc up to 2.30, so both families are compiled on Debian 10
(buster, glibc 2.28) regardless of host: `compile.sh::WDOS5_ARMV7_MODELS` (qemu-user)
and `compile.sh::WDOS5_AMD64_MODELS`. One binary per family serves every model of it.

## Runtime layout on the NAS

All paths are defined once in `packaging/Apkg/env` (`HSYNC_ROOT`, `HSYNC_CONFIG_DIR`,
`HSYNC_ENV_FILE`, `HSYNC_LOG_*`, `HSYNC_RUN_DIR`, `WEB_ROOT`, …). Persistent data
lives on the data volume and survives upgrades; the program lives under
`/shares/Volume_1/Nas_Prog/hsync` (`packaging/Apkg/web/env_lib.php::HSYNC_PKG_DIR`)
and is replaced on every install. `WEB_ROOT` is a symlink farm recreated at boot.

## Build/packaging invariants

- The staged directory basename must equal the package name: `mksapkg-OS5` tars its
  CWD name verbatim and OS5 rejects any other root
  (`tests/test_packaging_contract.py::test_staged_tree_is_named_after_the_package`).
- `apkg.rc` keeps the `__HSYNC_VERSION__` placeholder; only the staged copy is
  rendered, the source tree is never mutated.
- The icon is the committed `packaging/Apkg/web/hsync.png` (160x160), copied to the
  package root at staging. It is downscaled (high-quality filter, never redrawn)
  from the shared master `branding/hsync-app-icon.png` in the monorepo root.
- `dist/`, `build/` and `packaging/.cache/` are never committed.
