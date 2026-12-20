# Build module (`compile.sh`)

Single bash entry point with the monorepo's uniform surface (`-c/--clean`,
`-t/--target`, `-v/--version`, `-h/--help`) and one documented deviation: no
`native` target, since every artifact is a NAS package whose glibc ceiling is the
firmware's. Default target `wd-os5-all`.

## Map

| Component | Entry points | Role |
| --- | --- | --- |
| Version | `compile.sh::get_version`, `compile.sh::_verify_embedded_version`, `compile.sh::_version_relation` | `-v` > `HSYNC_VERSION` > client `pyproject.toml`; client vs `HSYNC_VERSION` must not drift major/minor (patch warns, only a suffix may be added) |
| Prerequisites | `compile.sh::check_prerequisites`, `compile.sh::ensure_qemu_binfmt` | sibling trees, Docker, ARMv7 binfmt |
| Freezing | `compile.sh::_stage_context`, `compile.sh::_docker_build`, `compile.sh::_run_pyinstaller_in_docker`, `compile.sh::PYINSTALLER_COMMON_FLAGS` | context, builder image, PyInstaller as host uid |
| Packaging | `compile.sh::_stage_package_tree`, `compile.sh::_install_binary`, `compile.sh::_wdos5_package_model` | stage + pack one model |
| mksapkg | `compile.sh::_mksapkg_tool`, `compile.sh::_build_mksapkg_image`, `compile.sh::_run_mksapkg` | cached vendor tool in a bullseye container |
| Targets / clean | `compile.sh::build_wd_os5`, `compile.sh::build_wd_os5_all`, `compile.sh::clean_artifacts`, `compile.sh::clean_images` | |

## Invariants & gotchas

- **Staged context**: Docker cannot see outside its context, so `_stage_context`
  materialises only the manifests, sources and README that
  `packaging/Dockerfile.builder` needs, from the sibling checkouts. Dependencies are
  installed in a layer keyed on manifests only, so editing client code does not re-run
  the slow ARMv7 native builds.
- mksapkg-OS5 appends the build date to the file name; `_wdos5_package_model` renames to
  `<MODEL>_hsync_<version>.bin` and removes stale `.bin` files first.
- All PyInstaller output goes to `build/`; `packaging/Apkg` is only ever copied.
- Docker images are local-only (`hsync-wdos5-builder:*`, `hsync-wdos5-mksapkg:bullseye`).

## Release pipeline (`.github/workflows/release.yml`)

`gate` (ruff, shell syntax, tests) → `packages` → `release` (`.bin` + `SHA256SUMS`).
The engine ref is explicit (matching `hsync-client` tag on a tag push, `client_ref`
input on dispatch); the version is read from that checkout and the version check
enforces the coupling. The gate needs `php-cli` (configuration-endpoint tests),
installed via `.github/scripts/apt-install.sh`, which retries because the hosted
mirror sometimes stops resolving and treats a failed index refresh as non-fatal.

## See also

`tests/test_packaging_contract.py` guards the option surface, default target, version
sourcing, staged name, icon copy, model/CPU split and gitignore rules.
