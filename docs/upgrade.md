# Upgrade

## Before

1. Download the configuration in **System > Backup/Restore** and keep it on another computer.
2. Read the release notes of the new version.
3. Remove the community extension *Extended GUI*, it is not compatible with this release.

:::{warning}
Software RAID volumes made with **gvinum** (RAID 0/1/5) cannot be used by version 15. Copy the data to
another storage and delete the volume before the upgrade. Recent versions refuse the upgrade while such a
volume is configured, older ones may not warn you.
:::

## With the WebGUI

1. Download the file for your platform:

   | Platform | File |
   |---|---|
   | Embedded | `XigmaNAS-x64-embedded-<version>.img.xz` |
   | Full | `XigmaNAS-x64-full-<version>.txz` |

2. Open **System > Firmware Update** and click **Enable Firmware Upgrade**.
3. Select the file and click **Upgrade Firmware**. Do not extract it.
4. Wait. The server restarts by itself, do not interrupt it.

## With the LiveCD or LiveUSB

Start from the medium, select **9) Install/Upgrade from LiveCD/LiveUSB** and then the *Upgrade* entry
of your platform.

## After

- Clear the cache of the browser if a page looks wrong.
- Make a new backup of the configuration.

:::{warning}
Do not hurry to upgrade the ZFS pools. After you enable new feature flags, an older version may not be
able to open the pool, so you cannot go back.
:::
