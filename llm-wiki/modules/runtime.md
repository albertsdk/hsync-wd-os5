# Runtime module (`packaging/Apkg` lifecycle scripts)

The OS5 package manager invokes these hooks in the package directory
(`/shares/Volume_1/Nas_Prog/hsync`). Each sources `packaging/Apkg/env`; user
settings live in `HSYNC_ENV_FILE`.

## Map

| Script | Role |
| --- | --- |
| `packaging/Apkg/preinst.sh` | stops a running daemon before the tree is replaced |
| `packaging/Apkg/install.sh` | merges the tree, normalises ownership/modes, links the UI into `WEB_ROOT`, creates the persistent tree, seeds `hsync.env` |
| `packaging/Apkg/postinst.sh` | symmetry hook (config lives outside the package path) |
| `packaging/Apkg/init.sh` | re-creates `WEB_ROOT` symlinks and ownership at every boot |
| `packaging/Apkg/start.sh` | `hsync.env` → CLI flags + exported env; launches under `nohup`, writes the PID file |
| `packaging/Apkg/stop.sh` | `SIGTERM`, then `SIGKILL` after a bounded wait, to `env::hsync_running_pids` only |
| `packaging/Apkg/remove.sh` | stops, removes the package tree and `WEB_ROOT`; **keeps** the data tree |
| `packaging/Apkg/clean.sh` | removes only the `WEB_ROOT` symlinks |

## Invariants & gotchas — `start.sh` (env → CLI contract)

- `packaging/Apkg/start.sh::env_file_is_root_safe` refuses a config that is not
  root-owned or is group/other-writable. `hsync.env` is sourced as root, so this is the
  local-privilege-escalation gate; it fails closed.
- Defaults use `: "${VAR:=value}"` and mirror the desktop client, except
  `HSYNC_DELETION_POLICY` defaults to `keep` (the NAS is a backup target).
- `is_uint` / `is_uint_gt0` guard numeric flags so a hand-edited value never becomes a
  non-numeric or empty argument; enums are re-validated with `case`.
- The subcommand (from `HSYNC_MODE`) comes first; `server` mode aborts without
  `HSYNC_SERVER_URL`.
- `--prefer-master` is added only for `bidirectional` direction and without
  `HSYNC_FILTER_PATH` (the client rejects other combinations).
- Delta floors: KB in the config, bytes on the flag.
- `HSYNC_INTERVAL=0` ("disabled") is passed as `--interval 0`.
- Secrets (`HSYNC_API_KEY`, `HSYNC_P2P_PASSPHRASE`) and env-only settings (rendezvous,
  UPnP, NTP, server trust, retry waits) are **exported**, never on the command line, so
  they cannot leak via `ps`. Password wiring uses `HSYNC_P2P_PASSPHRASE`, never `HSYNC_P2P_KEY`.
- Trash: `HSYNC_TRASH_DIR` is exported only when non-empty (the client then derives
  `<state dir>/trash`); `HSYNC_TRASH_MAX_SIZE` is exported in bytes only when > 0 — the
  form edits whole GB and `app.js::applyConfig` / `::collectConfig` convert.
- `HSYNC_STATE_DIR` defaults next to the config tree and is exported.
- One daemon: `start.sh` does nothing while `packaging/Apkg/env::hsync_running_pids`
  reports one. A PID (file or `pidof`) counts only when `/proc/<pid>/exe` is the packaged
  binary, because the PID file outlives a reboot; `env_lib.php::hsync_is_daemon_pid` is
  the PHP counterpart.
- Logging: the client owns and rotates `HSYNC_LOG_FILE` (`--log-file`), its stdout is
  dropped, and stderr is appended there so a refused start stays visible in **View log**.
  Install/remove hooks write to `HSYNC_HOOK_LOG` in the root-owned log directory.

## Invariants — security

- `hsync.env` is root-owned `0640` in a `0750` directory (`packaging/Apkg/install.sh`,
  `packaging/Apkg/web/config_set.php`).
- Web endpoints run the packaged binary by absolute path only:
  `packaging/Apkg/web/env_lib.php::HSYNC_BINARY`, `::hsync_run` (argument vector, no shell),
  `::hsync_is_data_path` (what a save may set), `::hsync_data_path` (absolute, no `..`), `::hsync_write_private` (temp file → rename, `0640`).
- The log endpoint reads a fixed path; the caller selects no file.

## See also

`tests/test_wd_os5_web.py` pins the easy-to-break launcher rules (subcommand spelling,
exported variables, no empty numeric argument, defaults, password wiring).
