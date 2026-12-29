# Security Policy

## Supported Versions

Security fixes are applied to the latest released package on the `main` branch.

| Version        | Supported |
|----------------|-----------|
| Latest release | ✅        |
| Older releases | ❌        |

The package version is the bundled client version; a `.bin` is only supported
while the matching client release is supported.

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub issues.**

Instead, use GitHub's private vulnerability reporting:

1. Open the **Security** tab of this repository.
2. Click **Report a vulnerability** to start a private advisory.

Please include the NAS model, firmware version, package version, steps to
reproduce, the impact, and any suggested mitigation. Allow a reasonable time for
a fix before any public disclosure.

## Security model

The package installs a service that runs **as root** on the NAS and is driven by
a web UI served by the stock Apache:

- **Config file** — `hsync.env` is root-owned with mode `0640` inside a `0750`
  directory. `start.sh` sources it as root, so `start.sh::env_file_is_root_safe`
  refuses to start when the file is not root-owned or is group/other-writable
  (that would be a local privilege-escalation path).
- **Secrets** — `HSYNC_API_KEY` and `HSYNC_P2P_PASSPHRASE` are exported to the
  daemon environment, never placed on its command line (they do not appear in
  `ps`). The web UI masks the shared password in the generated connect command.
- **Dashboard login** — the endpoints run as root and have no login of their
  own: they rely on the OS5 dashboard, whose proxy forwards `/apps/…` requests
  only for a signed-in user. Anyone who can sign in to the dashboard can
  configure the service.
- **Cross-site requests** — every endpoint, reads included, answers only
  requests that carry the page's `X-Requested-With` header and that the browser
  does not mark as cross-site; actions accept `POST` only.
- **Web endpoints** — the packaged binary runs from a fixed absolute path with
  an argument vector, without a shell. The local folder and the trash folder are
  the only paths a request can set, and they must be folders of a data volume,
  outside the package and the service's own files. The log viewer reads one
  fixed file.
- **Invalid settings** — a save with an invalid pin, trust mode, password, path
  or address is refused as a whole, so a typing error never weakens a check.
- **Transport** — the shipped trust mode is `auto` for the server, the
  discovery server and p2p devices. It accepts a server certificate with a valid
  CA chain; any other certificate is remembered the first time it is seen, and a
  different one is refused afterwards. The first contact is therefore not
  verified: pin the fingerprint, or use `strict`, to close that window.
  `HSYNC_INSECURE` and the trust mode `none` disable the check and are for
  testing only.

## Hardening recommendations

- Upload the HSYNC Server CA certificate (`Certificates` → **Upload…**) or pin
  the server fingerprint instead of using `HSYNC_INSECURE`.
- Pin the discovery server's fingerprint and use `HSYNC_RENDEZVOUS_SERVER_TRUST=strict`.
- Use a long shared password (`HSYNC_P2P_PASSPHRASE`, at least 12 characters;
  the installer generates 24) and keep it out of shell history and screenshots.
- Restrict dashboard access to administrators; the web UI has no separate login.
- Keep an independent backup of the synced share: this package deliberately
  never deletes local files (`HSYNC_DELETION_POLICY=keep`), but a peer can still
  overwrite them.
