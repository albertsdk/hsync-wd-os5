# HSYNC WD OS5 — Agent Wiki (index)

Packaging repository for the **WD My Cloud OS5** app: it freezes the `hsync`
client from the sibling `hsync-client` checkout and wraps it, with the
`packaging/Apkg` tree (lifecycle shell scripts + PHP/JS web UI), into a `.bin`
installer produced by `mksapkg-OS5`. It contains **no Python application code**;
the only Python is the test suite guarding the Apkg tree and the build contract.

**What this wiki is for:** the map, the invariants and the *why* — not a mirror
of the code. When wiki and code disagree, the code wins: fix the page. End-user
docs live in [`../docs/`](../docs/README.md) and must stay in sync with the UI.

References are written `path/to/file.ext::Symbol` (shell/PHP/JS paths may be
plain), relative to the repo root; cross-repo refs start with the sibling dir
(`hsync-client/…`, `hsync-common/…`) and are code spans, not links. No line numbers.

## Map

| Page | Read it when working on | Code |
| --- | --- | --- |
| [architecture.md](architecture.md) | what a `.bin` contains, CPU families, NAS layout, client embedding | `compile.sh`, `packaging/` |
| [modules/build.md](modules/build.md) | build targets, version SSOT, staging, Docker images, release workflow | `compile.sh`, `.github/` |
| [modules/runtime.md](modules/runtime.md) | lifecycle hooks, `hsync.env` → CLI translation, security rules | `packaging/Apkg/*.sh` |
| [modules/web-ui.md](modules/web-ui.md) | endpoints, config flow, whitelists, i18n, trash, connect command | `packaging/Apkg/web/` |
| [data-models.md](data-models.md) | the `hsync.env` key model and package metadata | `apkg.rc`, `env`, `config_set.php` |
| [decisions.md](decisions.md) | ADRs 001–007 | — |

## Quick facts

- Package name `hsync` (`packaging/Apkg/apkg.rc` `Package:`, `compile.sh::APP_NAME`);
  default target `wd-os5-all`; there is no host/native artifact.
- Version SSOT is the frozen client, enforced by `compile.sh::_verify_embedded_version`
  (see [build.md](modules/build.md)); this repo declares no version.
- Tests: `tests/test_wd_os5_web.py` (launcher + web UI), `tests/test_packaging_contract.py`
  (build/version/icon contract), `tests/test_docs_configuration.py` (docs).

## Cross-repo ownership and duties

- CLI flags, `HSYNC_*` variables and their semantics belong to `hsync-client`;
  shared constants (`HSYNC_VERSION`) and the wire protocol to `hsync-common`.
  This repo only *mirrors* them — never redefine a contract here.
- **A client CLI flag / `HSYNC_*` / default change must be mirrored in the same
  change set** in: the launcher (`packaging/Apkg/start.sh`), the web form
  (`index.html`, `app.js`), the key whitelist (`env_lib.php::HSYNC_CONFIG_KEYS`), the validation (`config_set.php`)
  and **every** i18n language (`packaging/Apkg/web/i18n/*.json`, all of
  `app.js::SUPPORTED`), plus `../docs/`. Why: the NAS has no CLI; any surface that
  lags leaves a setting unreachable, silently reset on Save, or untranslated.
