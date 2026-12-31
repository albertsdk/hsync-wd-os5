# Web UI module (`packaging/Apkg/web`)

PHP + vanilla JS served by the stock Apache under `WEB_ROOT` (a symlink farm of
`packaging/Apkg/web/*`). It configures and controls the daemon without SSH. Defaults and
wording follow `hsync-desktop/hsync_desktop/config.py`; NAS-only additions are the
explicit pin/TOFU fields and the dangerous opt-ins the desktop handles with dialogs.

## Map

| Component | Entry points | Role |
| --- | --- | --- |
| Markup | `packaging/Apkg/web/index.html` | form + scoped CSS, every selector rooted at `#hsync-app` |
| Controller | `packaging/Apkg/web/app.js` | config load/persist, service, log, ignore editor, trust, probes, i18n, connect command |
| Shared PHP | `packaging/Apkg/web/env_lib.php` | paths, `.env` parser, share resolver, binary runner, JSON reply, atomic write |
| Config | `packaging/Apkg/web/config_get.php`, `packaging/Apkg/web/config_set.php` | whitelisted read / validated atomic write (`::clamp_int`, per-key grammars) |
| Ignore | `packaging/Apkg/web/hsyncignore_get.php`, `packaging/Apkg/web/hsyncignore_set.php` | `<HSYNC_PATH>/.hsyncignore` (hot-reloaded by the client) |
| Trust / probe | `packaging/Apkg/web/trust.php`, `packaging/Apkg/web/test.php`, `packaging/Apkg/web/ca_cert_upload.php` | `hsync trust …`, reachability + fingerprint, CA PEM → `config/ca.pem` |
| Service / log | `packaging/Apkg/web/service.php`, `packaging/Apkg/web/log_get.php`, `packaging/Apkg/web/state_reset.php` | start/stop/status, capped log tail, stop → `hsync state reset … --quarantine` → start |
| Trash | `packaging/Apkg/web/trash.php` | client trash verbs (see below) |
| i18n | `packaging/Apkg/web/i18n/<code>.json` | dictionaries; `app.js::t` falls back to the key |

Config flow: `config_get.php` → `app.js::applyConfig` → form → `app.js::collectConfig`
→ `config_set.php`; the launcher then translates `hsync.env` ([runtime.md](runtime.md)).

## Invariants & gotchas

- `config_get.php` and `config_set.php` iterate `env_lib.php::HSYNC_CONFIG_KEYS`, and
  the form exposes the same set (`tests/test_wd_os5_web.py::test_php_whitelists_match_the_form`); only the retry waits
  are whitelisted without a field. `config_set.php` writes the **whole** set, so a key
  without a field resets to its default on Save (ADR 006).
- Every endpoint, reads included, first calls `env_lib.php::hsync_require_request`
  (`X-Requested-With` header, `Sec-Fetch-Site`, method); `app.js::request` is the only
  fetch wrapper and adds the header. Authentication is the dashboard proxy's: OS5
  documents no session helper for packages.
- `config_set.php::REFUSE_INVALID_KEYS`: an invalid non-empty value answers 400
  `invalid_fields` and writes nothing; `app.js::saveConfig` names the fields by label.
- Every numeric field is clamped to the range the engine accepts, so a saved file is
  always launchable. Every boolean the server normalises is a checkbox the UI collects
  (`test_every_boolean_key_is_normalized`).
- i18n: the English dictionary equals the inline `data-i18n` fallback text
  (`test_inline_labels_match_the_dictionary`), and every locale in `app.js::SUPPORTED`
  carries the same keys — a new string goes into **all** languages.
- `HSYNC_DEVICE_NAME` is validated in `config_set.php` with the grammar of
  `hsync-common/hsync_common/device_name.py`: the client refuses to start on an invalid name.
- Placeholder text uses a muted colour distinct from input text (WCAG AA), so an empty
  field is never mistaken for a filled one.
- `config_set.php::STARTUP_ONLY_KEYS` (the trash keys) are read once by the daemon: when
  one changes while `env_lib.php::hsync_service_running` says it is up, the reply carries
  `restart_required` (UI toast `toast.restart_required`); otherwise UI and service would
  address different stores. `service.php` reuses the same helper.

## Connect-another-device generator

`app.js::renderConnectCommand` builds the `hsync` command for a second device joining
the NAS's group. **p2p mode only** (server mode shows a note); only connection-matching
fields are emitted — per-device behaviour and role are left to election. Gotchas: it is a
readonly `#hsync-connect-command` textarea (not `<code>`: the WD dashboard injector can
strip `code` contents); it is recomputed from delegated `input`/`change`/`keyup` events
(survives dashboard node replacement), on mode switches (`app.js::syncModeVisibility`),
and rebuilt from the persisted config after Save. The password is masked with a reveal
toggle, Copy copies it unmasked, and every value is POSIX single-quoted by `app.js::shellQuote`.

## Trash

`trash.php` is a thin wrapper over the client's trash verbs (ADR 007, ADR-0056 in
`hsync-common`): nothing reads the store layout or touches the state DB, and the service
is never stopped, so a running cycle propagates a restore.

- `env_lib.php::hsync_trash_override` / `::hsync_trash_root` / `::hsync_same_volume`
  carry the environment; `::hsync_run` exports `HSYNC_TRASH_DIR` so maintenance verbs and
  daemon address one store. Both restore actions pass `::hsync_sync_direction` as `--direction`.
- `HSYNC_TRASH_MAX_SIZE` is the client's byte count; only `app.js::applyConfig` /
  `::collectConfig` convert to whole GB.
- `app.js::renderTrashList`: rows with `payload_present: false` get `trash.not_restorable`
  and no Restore button (never offer a command that can only fail); the usage line comes
  from one `hsync trash stats --json` call (the budget is shared across shares);
  `::emptyTrash` confirms first.

## See also

`../../docs/usage.md` (UI tour), `../../docs/configuration.md` (key reference); the
mirror duty for flag / `HSYNC_*` / i18n changes is in [README.md](../README.md).
