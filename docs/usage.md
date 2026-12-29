# Use the web UI

The HSYNC page is served by the NAS dashboard. Everything below happens in the
browser, as the dashboard administrator.

## Open the page

In the My Cloud dashboard, open **Apps** and click the **HSYNC** icon. The
header shows the service state and a language selector; the footer shows the
installed version.

| Badge | Meaning |
| --- | --- |
| **running** | The service is up and syncing (or waiting for peers) |
| **stopped** | Installed but not started: press **Start** |
| **unknown** | The state could not be read: try **Restart**, then **View log** |

## Choose a mode

The **Mode** section switches the form between the two modes:

- **p2p**: this NAS is a peer. Fill **Mode & Group** (group name and shared
  password), optionally **Finding devices** (a discovery server, to find peers
  across networks) and **Role & security**.
- **server**: this NAS is a client of a central HSYNC Server. Fill **Server**
  (address and API key) and, for a private CA or a pinned certificate,
  **Certificates**.

Fields of the other mode are hidden; they are kept but not used.

## First configuration

1. Pick the mode.
2. Set the **Local folder** (`HSYNC_PATH`, default `/mnt/HD/HD_a2/hsync/data`)
   and the **Share name** (`HSYNC_BUCKET`).
3. In p2p mode, set the **Shared password** (`HSYNC_P2P_PASSPHRASE`, at least
   12 characters). Use the same share name, group and password on every device.
4. Review **Sync Mode**, **Timing & Intervals**, **Performance** and
   **Deletion protection**: the defaults suit a NAS backup target.
5. Press **Save**, then **Start**.

Every field is documented in [configuration.md](configuration.md).

## Receive large files while they are being written

Select **Early transfer of large files** to let the NAS copy a recording or a
long export while the other device is still writing it. Enable the same option on
that device too, press **Save**, then **Restart**. The file appears in the folder
only when it is complete. In p2p mode a shared password is required. The copy
uses free space on the NAS from the start.

## Connect another device

The **Connect another device** section prints the `hsync` command that joins a
second device to the same group. It follows the form while you type. In server
mode it explains that the other device must use the same server instead.

The password is masked; **Show password** reveals it and **Copy** copies the
unmasked command.

## Control the service

| Button | Effect |
| --- | --- |
| **Save** | Validates the form and writes `hsync.env`; if a field is invalid, nothing is saved and the page names it |
| **Start** | Starts the service with the saved configuration |
| **Stop** | Stops the service; synced files are untouched |
| **Restart** | Stop, then start |
| **View log** | Opens the live log |

Saving does not restart a running service. Press **Restart** when a change must
take effect immediately.

## View the log

**View log** shows `/mnt/HD/HD_a2/hsync/log/hsync.log` as it grows. The overlay
offers **Auto-scroll** (on by default), **Clear** (clears the view, not the
file) and **Close**.

## Ignore rules

**Ignore rules…** edits `<local folder>/.hsyncignore`, a gitignore-style file.
Files it lists are not transferred. A saved rule set applies without a restart.
The **Extra ignore patterns** field adds comma-separated patterns on top of the
file.

## Trusted servers & devices

**Manage trusted servers & devices…** edits the pinned fingerprints, for three
kinds of entry:

- **Discovery server**: the node used to find peers across networks
- **Server**: the central HSYNC Server certificate
- **Device**: a p2p primary device

For each kind you can **Add** (host + `sha256:…` fingerprint) or **Remove** an
entry. **Test discovery server** and **Test Connection** contact the configured
endpoint and show its fingerprint, so you can pin it before the first
connection.

## Restore a deleted file

When the NAS deletes a file, it moves the file into a trash store on the NAS,
outside the share, so no device sees it.

**Restore deleted files…** (Maintenance) lists them with date and size, and each
row has a **Restore** button. Above the list the dialog shows the store's use
against its size limit (*Store: 120 MB of 4 GB, 8 files*); the limit is shared
by every share. A row marked *no stored copy* is a record whose file is gone:
it has no Restore button. **Restore all** puts every entry back and reports how
many came back and how many stayed (a path that exists again, a folder set to
*Receive only*, or an unusable copy). **Empty trash** removes everything for
good, after a confirmation.

A restored file is written back into the share and syncs to your other devices
at the next cycle. The dialog works while a sync runs. Two settings in
**Sync Mode** control the store:

- **Restore window (days)**: how long an entry stays restorable (`0` keeps it
  until the size limit prunes it or you empty the trash);
- **Trash folder**: where the store lives; empty keeps it inside the state
  folder. A store on another volume than the share works, but moving a file in
  or out copies it.

The trash settings (folder, restore window, size limit) are read when the
service starts: after saving a change, the page asks you to restart.

The trash is per device and is never synchronised: another device's deletions
are restorable on that device only.

## Reset sync state

**Reset sync state…** stops the service, quarantines the local sync state and
starts the service again if it was running. Use it when the NAS and its peers disagree about what
is already synced (for example after restoring a share from a backup). Your
files are untouched. The next cycle re-scans every file, transfers only what
differs and keeps a conflict copy when both sides changed.

## Clear all settings

There is no "factory reset" button. To start from the shipped defaults, delete
`/mnt/HD/HD_a2/hsync/config/hsync.env` over SSH and reinstall the package.
