# Installation

## Requirements

| | Minimum |
|---|---|
| Processor | 64-bit x86, multicore |
| Memory | 2 GB |
| Boot device | 4 GB |
| Browser | A recent Chrome, Firefox, Edge, Safari or Opera |

## Which platform?

Embedded (preferred)
: The system runs from memory and the boot device is hardly written. A USB stick, a memory card or a small SSD is enough.

Full (for experts)
: A normal installation on an HDD or SSD.

Install the system on its own device. Your data belongs on other disks.

## Install

1. Download the **LiveUSB** image or the **LiveCD** ISO file from
   [SourceForge](https://sourceforge.net/projects/xigmanas/files/).
2. Extract the LiveUSB image and write it to a USB stick, or write the ISO file to a CD/DVD.
3. Start the computer from it.
4. In the console menu select **9) Install/Upgrade from LiveCD/LiveUSB**.
5. Select **1 Install 'Embedded' OS on HDD/SSD/CF/USB (Preferred)** and follow the steps.
6. Remove the installation medium and restart.

:::{danger}
All data on the selected installation device is deleted. Check the name and the size of the device.
:::

:::{warning}
The LiveCD and LiveUSB contain a file called `embedded.img.xz`. Do not write this file to a disk
yourself, always use the installer.
:::

## First login

The default address is `http://192.168.1.250`. It can be changed in the console menu with
**2) Configure Network IP Address**.

| | User | Password |
|---|---|---|
| WebGUI | `admin` | `xigmanas` |
| Console | `root` | `xigmanas` |

Change the password first. Then make a backup of the configuration in **System > Backup/Restore**.

## Error 403 at the login

The WebGUI only answers computers of its own network by default. Add other networks in
**System > General > Hosts Allow**, separated by spaces, for example `192.168.20.0/24`.
