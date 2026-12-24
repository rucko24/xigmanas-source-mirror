WebGUI: OpenZFS dataset encryption (work in progress)

Patch against trunk r10760 (15.2.0.5). Apply from the top of the source tree:

    patch -p0 < zfs-encryption.patch

Files: etc/inc/zfs.inc, www/disks_zfs_dataset.php, www/disks_zfs_dataset_edit.php.
No new dependencies, nothing changes for datasets that are not encrypted.

What it does

- Disks > ZFS > Datasets > Add: new "Encryption" section. Cipher (aes-128/192/256
  in ccm or gcm), key format (passphrase 8-512 characters, or hex key of 64
  characters), key with confirmation, and a button that creates a random hex
  key and copies it to the clipboard without showing it.
  The pool needs feature@encryption (Disks > ZFS > Pools > Tools).
- The key is never stored in config.xml. It is kept in a root-only file in
  /var/run until "Apply", given to "zfs create" through standard input and
  deleted afterwards (also when the creation fails or the dataset is discarded).
  The page warns when it was not opened over HTTPS.
- The dataset list has an Encryption column with the key state:
  "aes-256-gcm (key loaded)" or "aes-256-gcm (locked)".
- Edit page of an encrypted dataset: Key section. A locked dataset gets a field
  for the key and "Load key and mount" (zfs load-key, key through standard input,
  then the dataset and the datasets below it that use the same key are mounted).
  A loaded one gets "Unmount and unload key"; nothing is forced, if the dataset
  is in use the key stays loaded.

Not done yet

- Loading the keys at boot (zfskeys_enable and key files). See the open question
  in the forum thread.
- zfs change-key, encrypted volumes (zvol).

Tested on 15.2 with a file backed pool and with a real pool: creation with
passphrase and hex keys, wrong and missing keys, load and unload, a dataset in
use, child datasets, missing anti-CSRF token, invalid UUIDs, and that the key does
not show up in the page nor in the system log. Static analysis (SonarQube): no
vulnerabilities.
