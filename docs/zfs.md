# ZFS pools and datasets

ZFS is built in three steps:

```text
disks  >  virtual device  >  pool  >  datasets
```

## Virtual device

**Disks > ZFS > Pools > Virtual Device > Add**. The disks must be known in **Disks > Management** first.

| Type | Disks, at least | Disks that may fail |
|---|---|---|
| Stripe | 1 | 0 |
| Mirror | 2 | all but one |
| RAID-Z1 | 2 (3 are usual) | 1 |
| RAID-Z2 | 3 (4 are usual) | 2 |
| RAID-Z3 | 4 (5 are usual) | 3 |

With **GPT labels** the pool uses names like `/dev/gpt/label`, which do not change when a disk is
connected to another port.

:::{warning}
A pool is lost when one of its virtual devices is lost. Never add a single disk to a pool of mirrors or
RAID-Z.
:::

## Pool

**Disks > ZFS > Pools > Management > Add**: enter a name and select the virtual devices. The pool is
mounted below `/mnt`. Its name cannot be changed later.

## Datasets

**Disks > ZFS > Datasets > Add**. Use one dataset for each kind of data, for example `tank/photos` and
`tank/backup`. Each one has its own snapshots, compression, limits and encryption.

### Encryption

Encryption is selected when the dataset is created, with a passphrase (8 to 512 characters) or a hex key
(64 characters).

:::{danger}
Without the key the data cannot be recovered. Keep a copy outside of the NAS.
:::

- Open the WebGUI over **HTTPS** before you enter a key.
- *Unlock at boot* stores the key on the NAS. It protects lost disks, not a stolen NAS.

## Regular tasks

Set them up in **Disks > ZFS > Scheduler**:

- **Create Snapshot** and **Destroy Snapshot**, with the number of snapshots to keep.
- **Scrub Pool**, which reads all data and repairs errors. Once a month is common.
- **Replicate Snapshot**, see [](replication.md).

A snapshot is not a backup: it is on the same disks.
