<p align="center">
  <img src="docs/assets/hsync-wd-os5-social-preview.png" alt="HSYNC for WD My Cloud — Your NAS as a sync and backup target. A native OS5 app with a web UI. No SSH, no Python, no cloud account. WD My Cloud OS5, 10 models, ARMv7 and amd64. Steps: download the .bin for your model, install it from the dashboard, configure it in the web UI; deletions from other devices are never applied to the NAS by default.">
</p>

<p align="center">
  <a href="https://github.com/albertsdk/hsync-wd-os5/releases/latest">Download</a> ·
  <a href="docs/installation.md">Install guide</a> ·
  <a href="docs/README.md">Documentation</a> ·
  <a href="https://github.com/albertsdk/hsync">HSYNC ecosystem</a>
</p>

<p align="center">
  <a href="https://github.com/albertsdk/hsync-wd-os5/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/albertsdk/hsync-wd-os5/ci.yml?branch=main&amp;label=CI&amp;logo=github" alt="CI build status"></a>
  <a href="https://github.com/albertsdk/hsync-wd-os5/releases/latest"><img src="https://img.shields.io/github/v/release/albertsdk/hsync-wd-os5?sort=semver&amp;label=release" alt="Latest release"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/albertsdk/hsync-wd-os5?label=license" alt="License: BSD-3-Clause"></a>
  <a href="packaging/Apkg"><img src="https://img.shields.io/badge/stack-Shell_|_PHP-4EAA25?logo=gnubash&amp;logoColor=white" alt="Technology stack: Shell and PHP"></a>
</p>

---

**HSYNC keeps folders in sync between devices.** This repository builds the
**WD My Cloud OS5 app package** (`.bin`): it installs the HSYNC client on the NAS
as a background service, with a small web UI reachable from the stock dashboard.

## What you get

| | Feature | What it means for you |
| --- | --- | --- |
| 🖥️ | **No SSH needed** | The web UI covers configuration, start/stop/restart, the log, the ignore list, trusted servers and devices, the trash, a sync-state reset, and a ready-made "connect another device" command. |
| 🗄️ | **A backup target by default** | Deletions made on other devices are never applied to the NAS (`HSYNC_DELETION_POLICY=keep`), so a mistake on a source host cannot empty the share. |
| 🎬 | **Recordings arrive as they are made** | With *Early transfer of large files*, the NAS copies a large file while the other device is still writing it, and shows it only when complete. Off by default; enable it on every device that should send or receive early. |
| 🔀 | **Both HSYNC modes** | **p2p**: the NAS is a peer, optionally found across networks through a discovery server. **server**: the NAS is a client of your HSYNC Server. |
| ⚙️ | **A real service** | The client runs as a self-contained binary: Python is not required on the NAS. |
| 💾 | **Survives upgrades** | Configuration, state, logs, and the trash live under `/mnt/HD/HD_a2/hsync` and are kept across upgrades. |
| 🌍 | **11 languages** | The web UI follows the same language list as HSYNC Desktop. |

## Supported devices

| CPU family | Models |
| --- | --- |
| ARMv7 (`armhf`) | My Cloud EX2 Ultra, My Cloud Mirror, My Cloud, WD Cloud |
| amd64 | My Cloud EX2100, EX4100, DL2100, DL4100, PR2100, PR4100 |

Firmware **My Cloud OS 5, version 5.27.100 or later** is required.

## Install

> [!IMPORTANT]
> **Match the exact model before downloading.** The release asset name starts
> with the model, for example `MyCloudEX2Ultra_hsync_<version>.bin`. The CPU
> family must match the device; a package built for another model may be
> rejected by the dashboard.

Download the `.bin` for your model from the
[Releases page](https://github.com/albertsdk/hsync-wd-os5/releases) and follow
the [installation guide](docs/installation.md), which also covers upgrades,
uninstalling, and what to do when the dashboard rejects a file.

## First configuration

After the install, open the app and pick a mode:

- **p2p**: set the same share name (`HSYNC_BUCKET`) and shared password
  (`HSYNC_P2P_PASSPHRASE`) on every device; the **Connect another device**
  section prints the command to run on the other machines.
- **server**: point the NAS at an HSYNC Server with `HSYNC_SERVER_URL` and
  `HSYNC_API_KEY`.

Then press **Save** and **Start**. The web UI tour is in
[docs/usage.md](docs/usage.md); every field is described in
[docs/configuration.md](docs/configuration.md).

## Documentation

| Guide | Content |
| --- | --- |
| [docs/installation.md](docs/installation.md) | Dashboard install, upgrade, uninstall, what stays on disk |
| [docs/usage.md](docs/usage.md) | Web UI: modes, service controls, log, ignore list, trust store, trash, reset |
| [docs/configuration.md](docs/configuration.md) | Every `HSYNC_*` key: meaning, default, allowed range |
| [docs/troubleshooting.md](docs/troubleshooting.md) | Symptom → cause → fix |

The HSYNC client itself (CLI, server mode, p2p) is documented in the
[client repository](https://github.com/albertsdk/hsync-client).

## Development

Building a `.bin` requires Docker with qemu-user-static and the sibling
`hsync-client` + `hsync-common` checkouts. See [CONTRIBUTING.md](CONTRIBUTING.md)
and the list of [contributors](CONTRIBUTORS.md).

## License & disclaimer

Distributed under the [BSD 3-Clause License](LICENSE).

> [!WARNING]
> HSYNC can create, overwrite, move, and delete files. Misconfiguration, software
> defects, or unexpected conditions may result in data loss or corruption. Test
> with non-critical data first and always maintain verified, independent backups.

This disclaimer supplements, and does not replace, the warranty disclaimer and
limitation of liability of the [BSD 3-Clause License](LICENSE): the software is
provided "as is", without warranty of any kind.
