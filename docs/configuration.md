# Configuration reference

All settings live in one POSIX `.env` file:

```text
/mnt/HD/HD_a2/hsync/config/hsync.env
```

The web UI is the normal way to read and write it; an administrator can also
edit it over SSH. **Save** rewrites the whole file, so a key that has no field
in the form is reset to its shipped default.

Rules the web UI applies when it saves:

- one `KEY='value'` per line, single-quoted;
- the file is root-owned with mode `0640`: the service reads it as root, so a
  file writable by another user is refused at start;
- values that span lines are collapsed and numbers are clamped into the range
  below;
- an empty field takes its default;
- an invalid name, path, address, password, pin, size or choice refuses the
  whole save: the page names the fields and the stored file stays as it is.

The launcher translates these keys into the client's flags and environment
variables. Their client-side meaning is documented in the
[client repository](https://github.com/albertsdk/hsync-client).

## General

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_MODE` | `p2p` | `p2p`, `server` |
| `HSYNC_DEVICE_NAME` | empty | name other devices show for this NAS, at most 64 characters, no control or invisible characters; empty uses the NAS host name |
| `HSYNC_PATH` | `/mnt/HD/HD_a2/hsync/data` | a folder of a data volume: below `/mnt/HD/HD_…/`, `/mnt/USB/<disk>/` or `/shares/`, without `..`. A whole volume, the package folder and the service's own folders are refused |
| `HSYNC_BUCKET` | `my-bucket` | letters, digits, `_`, `-`; must start and end alphanumeric |
| `HSYNC_SYNC_DIRECTION` | `bidirectional` | `bidirectional`, `upload-only`, `download-only` |
| `HSYNC_FILTER_PATH` | empty | path relative to the shared folder; empty syncs everything. In `p2p` mode a NAS with a subfolder never becomes the primary, which serves the whole folder |
| `HSYNC_IGNORE_PATTERNS` | empty | comma-separated gitignore-style patterns (at most 50) |

## p2p mode

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_P2P_GROUP` | `my-group` | free text, identical on every device |
| `HSYNC_P2P_PASSPHRASE` | random 24 characters at install time | at least 12 characters; empty disables authenticated p2p writes |
| `HSYNC_P2P_PORT` | `0` | `0` (auto-assign) or `1`–`65535` |
| `HSYNC_PREFER_MASTER` | `false` | `true`, `false` — has no effect with a one-way `HSYNC_SYNC_DIRECTION` or with `HSYNC_FILTER_PATH` |
| `HSYNC_NEVER_MASTER` | `false` | `true`, `false` |
| `HSYNC_P2P_TRUST` | `auto` | `auto` (remember a first-seen primary, enforce a saved pin), `ask` and `strict` (both refuse a primary that is not saved: the service has no terminal to ask on, so pin it first under **Manage trusted servers & devices…**) |
| `HSYNC_P2P_SERVE_BLOCKS` | `true` | `true`, `false` — serve files to the other devices |
| `HSYNC_P2P_FETCH_FROM_PEERS` | `true` | `true`, `false` — download files from the other devices |
| `HSYNC_P2P_PUBLISH_INVENTORY` | `true` | `true`, `false` — publish this device's file index |
| `HSYNC_P2P_PEER_READ_CAP` | `2` | `1`–`32` — simultaneous peer reads |
| `HSYNC_P2P_PEER_SOURCES_MAX` | `3` | `1`–`8` — peers a file may be fetched from |
| `HSYNC_P2P_ALLOW_UNAUTHENTICATED_WRITES` | `false` | `true`, `false` — dangerous |
| `HSYNC_P2P_ALLOW_UNAUTHENTICATED` | `false` | `true`, `false` — dangerous; without a passphrase the service does not start unless this or the previous key is `true` |
| `HSYNC_ALLOW_DELETIONS` | `false` | `true`, `false` |
| `HSYNC_TRASH_RETENTION_DAYS` | `30` | `0`–`3650` days; `0` keeps an entry until the size budget prunes it or the trash is emptied |
| `HSYNC_TRASH_MAX_SIZE` | `0` | byte budget of the whole trash store, `0`–`1099511627776` bytes (`0` derives it from the disk, with a floor); the form edits whole GB, `0`–`1024` |
| `HSYNC_TRASH_DIR` | empty | a folder of a data volume, neither inside the share nor around it; empty keeps the store inside the state folder |
| `HSYNC_PEER_RENDEZVOUS_TIMEOUT` | `10` | `5`–`60` seconds |

## Discovery servers (p2p across networks)

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_RENDEZVOUS_SERVER_ENDPOINTS` | empty | comma-separated `HOST`, `HOST:PORT`, `[IPv6]`, `[IPv6]:PORT` (no scheme); empty keeps discovery on the local network |
| `HSYNC_RENDEZVOUS_SERVER_EXTRA_PORTS` | empty | comma-separated ports `1`–`65535` (tried on each transport), order preserved |
| `HSYNC_RENDEZVOUS_SERVER_FINGERPRINTS` | empty | up to two `sha256:<64 hex>` (or bare hex) pins, comma-separated |
| `HSYNC_RENDEZVOUS_SERVER_TOFU` | `false` | `true`, `false` — trust the discovery server on first use |
| `HSYNC_RENDEZVOUS_SERVER_TRUST` | `auto` | `auto` (remember a first-seen node), `ask`, `strict`, `none` |
| `HSYNC_RENDEZVOUS_TRANSPORT` | `auto` | `auto` (race QUIC/UDP, then TLS/TCP), `quic`, `tcp` |
| `HSYNC_MAP_DATA_PORT` | `true` | `true`, `false` — map the master port with UPnP |
| `HSYNC_P2P_QUIC` | `true` | `true`, `false` — direct (UDP/QUIC) data plane: publish the udp candidate and hole-punch before the relay |
| `HSYNC_MDNS` | `true` | `true`, `false` — discover devices on the local network (mDNS); `false` uses only the discovery servers (requires `HSYNC_RENDEZVOUS_SERVER_ENDPOINTS`) |
| `HSYNC_NTP_HOSTS` | unset | optional SNTP hosts for clock-offset correction; unset uses no public time servers |

An empty pin fails closed: unless `HSYNC_RENDEZVOUS_SERVER_TOFU` is on or the
check is `auto` or `none`, the discovery server is not trusted.

## Server mode

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_SERVER_URL` | empty | `HOST`, `HOST:PORT` or an `https://` URL |
| `HSYNC_API_KEY` | empty | the API key issued by the server |
| `HSYNC_INSECURE` | `false` | `true`, `false` — skip certificate validation (insecure) |
| `HSYNC_CA_CERT` | empty | absolute path to a readable PEM file (upload it from the UI) |
| `HSYNC_SERVER_TRUST` | `auto` | `auto` (CA chain when valid, else remember the first certificate), `ask`, `strict`, `none` |
| `HSYNC_SERVER_FINGERPRINTS` | empty | up to two `sha256:<64 hex>` pins |
| `HSYNC_SERVER_TOFU` | `false` | `true`, `false` |

`HSYNC_INSECURE` is mutually exclusive with a pin or TOFU; prefer uploading the
CA certificate or pinning the fingerprint.

## Sync behaviour

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_INTERVAL` | `0` | `0` disables the periodic full check; otherwise `20`–`3600` seconds |
| `HSYNC_DELETION_POLICY` | `keep` | `keep` (never delete locally), `propagate` |
| `HSYNC_COMPRESSION_ENABLED` | `true` | `true`, `false` |
| `HSYNC_DELTA_ENABLED` | `true` | `true`, `false` — block-level delta transfer |
| `HSYNC_DELTA_MIN_FILE_SIZE` | `256` | `0`–`1048576` KB |
| `HSYNC_DELTA_MIN_FILE_SIZE_P2P` | `1024` | `0`–`1048576` KB |
| `HSYNC_EARLY_TRANSFER` | `false` | `true`, `false` — when possible, transfer large files while they are still being written; enable it on every device that should send or receive files early |
| `HSYNC_MAX_BW_UPLOAD` | empty | empty (unlimited) or a size with a unit (`500KB`, `2MB`, `1.5GB`); a bare number is read as MB |
| `HSYNC_MAX_BW_DOWNLOAD` | empty | empty (unlimited) or a size with a unit |
| `HSYNC_MIN_FREE_DISK` | `500MB` | a size with a unit, or `0` to disable the check |
| `HSYNC_MAX_INBOUND_SIZE_MB` | `10240` | `0`–`10000000` MB (`0` = no limit) |
| `HSYNC_MASS_DELETE_GUARD` | `true` | `true`, `false` |
| `HSYNC_MASS_DELETE_THRESHOLD` | `50` | `0`–`100000` files |
| `HSYNC_MASS_DELETE_PERCENT` | `50` | `0`–`100` percent |

The mass-delete guard holds back every batch of deletions, received or sent, that
reaches the threshold or the percent of the files, and a share that suddenly looks
empty (for example when its disk is not mounted). The percent counts from 10
deletions up. It is the second safety net behind `HSYNC_DELETION_POLICY=keep`.

## Timing

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_HTTP_TIMEOUT` | `30` | `1`–`300` seconds |
| `HSYNC_RECONNECT_DELAY` | `5` | `1`–`60` seconds |
| `HSYNC_STABILITY_DELAY` | `5` | `1`–`60` seconds |
| `HSYNC_MAX_WAIT_TIMEOUT` | `120` | `10`–`3600` seconds |
| `HSYNC_TRANSFER_RETRY_MIN_WAIT` | empty | seconds, decimals allowed; empty uses the engine default |
| `HSYNC_TRANSFER_RETRY_MAX_WAIT` | empty | seconds, decimals allowed; empty uses the engine default |

## Performance

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_AUTOTUNE` | `true` | `true`, `false` — adapt timeout, retry and concurrency |
| `HSYNC_MAX_CONCURRENT_TRANSFERS` | `0` | `0` (auto) or `1`–`20` |

## Logging

| Key | Default | Allowed values |
| --- | --- | --- |
| `HSYNC_VERBOSE` | `false` | `true`, `false` |
| `HSYNC_QUIET` | `false` | `true`, `false` |
| `HSYNC_DRY_RUN` | `false` | `true`, `false` — log what would happen without transferring |

The log file is `/mnt/HD/HD_a2/hsync/log/hsync.log`; **View log** shows it. The
client rotates it, so it cannot fill the disk. `package.log` in the same folder
holds the messages of the install and remove hooks.
