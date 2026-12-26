# ZFS replication

:::{note}
New in 15.2 and 14.5.0.5.
:::

Replication copies a dataset with its snapshots to another pool, or to another NAS over SSH. The first
run sends everything, the next ones only the changes.

## Prepare the other NAS

Skip this for a copy on the same NAS.

1. Enable SSH on the destination NAS.
2. Create the dataset that will receive the copies, for example `backup/nas1`.
3. On the source NAS, open **Disks > ZFS > Scheduler > Replicate Snapshot > Add** and copy the
   **Public Key of this NAS**.
4. On the destination NAS, add this key to the user `root` in **Access > Public Keys**.

## Create the task

| Field | Meaning |
|---|---|
| Path | The dataset to copy |
| Copy To | *This NAS* or *Another NAS (SSH)* |
| Destination or Remote Destination | The dataset that receives the copy, on this NAS or on the other one |
| Recursive | Also copy the datasets below it |
| Excluded Datasets | Datasets to leave out, for example `tmp, jails/cache` |
| Speed Limit | KiB per second, `0` for no limit |

When you save, the NAS fetches the key of the destination and shows its **Host Key Fingerprint**. Compare
it with the destination.

Then use **Test connection** and, if it is OK, **Run now**.

## How long are the copies kept?

| Field | Example | Keeps |
|---|---|---|
| Snapshots to keep | `7` | The 7 newest ones |
| Daily snapshots to keep | `14` | The last one of each of 14 days |
| Weekly snapshots to keep | `8` | The last one of each of 8 weeks |
| Monthly snapshots to keep | `12` | The last one of each of 12 months |

With all four at `0` nothing is deleted on the destination.

## Good to know

- The copy is read-only, and is created below the destination with the name of the source:
  `tank/photos` arrives as `backup/nas1/photos`.
- An interrupted transfer continues in the next run.
- Encrypted datasets are sent encrypted. The destination does not need the key, but you do to read the copy.
- The destination is never rolled back or overwritten.
- The messages of all runs are in **Diagnostics > Log**. A failed run also sends an email, if email is
  configured.
- Snapshots of a task are named `repl-…`. Do not delete the newest one, the next run needs it.
