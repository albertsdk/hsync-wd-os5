# Data models

No Python models here: the "data models" are the package metadata, the on-disk
layout constants and the single configuration store shared by UI, launcher and client.

## Package metadata (`packaging/Apkg/apkg.rc`)

Tab-separated `Key:\tValue` file read by `mksapkg-OS5`.

- `Package` must equal `compile.sh::APP_NAME` and the staged directory name.
- `Version` is the `__HSYNC_VERSION__` placeholder, rendered only in the staged copy
  (`compile.sh::_stage_package_tree`).
- `Icon` resolves from the package root (staging copies `web/hsync.png` there).
- `MinFWVer` is the installability gate — never lower it for a prerelease.

## On-disk layout

Constants in `packaging/Apkg/env`. The persistent tree survives package upgrades;
the program tree under `Nas_Prog` is replaced on every install.

## Configuration model (`hsync.env`)

One flat key/value document, single-quoted on every line. Three views over the
same keys **must stay aligned**:

| View | Symbol |
| --- | --- |
| Form fields and defaults | `packaging/Apkg/web/index.html`, `packaging/Apkg/web/app.js::collectConfig` |
| Whitelist read and persisted by the UI | `packaging/Apkg/web/env_lib.php::HSYNC_CONFIG_KEYS` |
| Range validation | `packaging/Apkg/web/config_set.php::INT_RANGES` |
| Launch defaults + CLI translation | `packaging/Apkg/start.sh` |

The user-facing key reference is `../docs/configuration.md`.

- Units are part of the model: delta floors are stored in **KB** and converted to
  bytes by `start.sh`; `HSYNC_INTERVAL` is seconds (`0` = disabled);
  `HSYNC_MIN_FREE_DISK` / `HSYNC_MAX_BW_*` need an explicit unit (`500MB`) except `0`.
- `HSYNC_PATH` must be a data-volume folder (`packaging/Apkg/web/env_lib.php::hsync_is_data_path`); `HSYNC_FILTER_PATH` is relative.
- The file is `0640`, root-owned, inside a `0750` directory; `start.sh` refuses to
  source anything else (it is sourced as root).

## Trust store and sync state

Owned by the client (`hsync trust`, `hsync state reset`) and only driven through
`packaging/Apkg/web/trust.php` / `packaging/Apkg/web/state_reset.php`. The state
directory `HSYNC_STATE_DIR` is defaulted and exported by `start.sh`.
