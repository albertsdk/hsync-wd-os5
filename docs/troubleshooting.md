# Troubleshooting

Start with **View log** in the web UI (`/mnt/HD/HD_a2/hsync/log/hsync.log`): the
first lines of a failed start say which check refused to run.

## The dashboard refuses the package

**Symptom**: **Install an App manually** reports that it failed to load the
package.

**Cause**: the file is not a valid OS5 package, or it was built for another CPU
family.

**Fix**: download the `.bin` whose name starts with your model from the
[Releases page](https://github.com/albertsdk/hsync-wd-os5/releases) and do not
rename it.

## The badge stays "stopped" or "unknown"

Press **Start**, wait a few seconds, then **View log**. Typical causes:

| Log line | Cause | Fix |
| --- | --- | --- |
| `REFUSING to source unsafe …hsync.env` | The config file is not root-owned or is group/other-writable | `chown 0:0` and `chmod 0640` the file; the web UI writes it correctly |
| `hsync executable missing or not executable` | The installed files lost their permissions | Reinstall the package |
| a configuration error from the client | A value written by hand is invalid | Open the web UI and press **Save** to rewrite the file with valid values |

## No peers are found (p2p)

1. Confirm both devices use the same share name (`HSYNC_BUCKET`), group
   (`HSYNC_P2P_GROUP`) and password (`HSYNC_P2P_PASSPHRASE`).
2. If the devices are on **different networks**, set
   `HSYNC_RENDEZVOUS_SERVER_ENDPOINTS` to your discovery server and check that
   the NAS can reach it (**Test discovery server**).
3. Check that the firewall/UPnP allows the p2p port; set `HSYNC_P2P_PORT` to a
   fixed port if the router needs a fixed mapping.
4. Increase `HSYNC_PEER_RENDEZVOUS_TIMEOUT` if the network is slow (5–60 s).

## TLS or fingerprint errors

| Message | Meaning | Fix |
| --- | --- | --- |
| fingerprint mismatch | The certificate changed or the pin is wrong | **Manage trusted servers & devices…**, remove the stale entry, **Test Connection** and pin the new fingerprint |
| the discovery server is not trusted | No pin and no first-use trust | Set `HSYNC_RENDEZVOUS_SERVER_TRUST` or pin the fingerprint |
| `certificate verify failed` (server mode) | The CA is not trusted | Upload the CA PEM in **Certificates**, or pin the fingerprint |

Never use `HSYNC_INSECURE` to "make it work": it disables the identity check
instead of fixing it.

## A sync cycle pauses with a mass-delete warning

The guard stopped a cycle that would delete more than
`HSYNC_MASS_DELETE_THRESHOLD` / `HSYNC_MASS_DELETE_PERCENT` of the local files,
or that would send the other devices an emptied share. That is usually correct:
a peer arriving with an empty or wrong share, or a share whose disk is not
mounted. Check the share name, the peer's data and the disk, and raise the
thresholds only if the deletion is intended.

## Sync stopped: the share has no folder marker

The share root no longer contains `.hsyncfolder` while its state still tracks
files, so HSYNC stops instead of treating an empty mount point as "everything
was deleted". Reconnect the disk or network mount; sync resumes by itself. If
the marker was deleted and the folder is intact, **Reset sync state…** lets the
next cycle record it again.

## Files keep re-syncing, or the NAS and a peer disagree

Use **Reset sync state…**: the service stops, the local state is quarantined,
and the next cycle rebuilds it from the actual content.

## The disk is full

Transfers stop when free space would drop below `HSYNC_MIN_FREE_DISK` (default
`500MB`). Free some space, lower the threshold, or point `HSYNC_PATH` to a
larger folder.

## The web UI shows "—" as version

The page reads the version from the installed binary. If it stays empty, the
service cannot run the binary: reinstall the package and look for
`hsync executable missing` in the log.
