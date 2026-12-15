# Account backup and recovery

## Configure and monitor

Use a unique random secret of at least 32 characters for `INVOICE_BACKUP_PASSWORD`. Keep the backup key, application key and release identifier independently recoverable outside the app host. Restart workers after configuration changes. Without a backup key the scheduler skips account backups.

The scheduler queues the job at 01:15 UTC. Run the Laravel scheduler every minute and supervise queue workers. The job encrypts account records and private invoice PDFs, checks every entry, and publishes a dated ZIP under `storage/backups`. Local snapshots expire after 30 days when subsequent jobs run. Guest workspaces, credentials for temporary access, active sessions, access tokens and pending jobs are excluded. Registered account records include password hashes. Treat both archives and restored files as sensitive.

For replication, mount private off-site storage on the worker host and set `INVOICE_BACKUP_MIRROR` to its absolute directory. Place an empty file named `.easyinvoice-backup-volume` on the mounted volume itself. The job refuses an unmarked directory, compares SHA-256 digests and renames a temporary copy. A marker alone cannot establish that the volume is remote. Monitor mount health separately. Configure access control, immutable versions and expiry on the storage provider. The app does not prune the remote directory.

Alert on failed jobs, low storage, a missing mount or no fresh `Account backup verified` log with `mirrored=true` within 26 hours. Independently check the remote object date. Configure and exercise these external alerts before relying on them.

## Rehearse a restoration

1. Use a disposable isolated host with the original application release, an empty dedicated database and a fresh private storage root. Disable external traffic, email, AI, queue processing and schedules. Never point recovery at production services. Keep the application key and backup password out of command history.
2. Set `APP_ENV=local` and provide the keys through the isolated host's secret manager. Confirm database and filesystem targets independently. Run `php artisan migrate --no-interaction` on the empty database. Use the same database engine and migration version as the snapshot.
3. Retrieve one trusted encrypted ZIP from off-site storage. Compare its hash with your independent inventory. Run `php artisan accounts:restore /absolute/path/to/snapshot.zip`. The command requires an empty destination, the matching ordered manifest and an isolated environment. It checks each private PDF after writing. On failure discard the isolated database and storage and retry with a clean target.
4. Compare row counts, memberships, invoice totals, numbering counters, VAT periods, payment reversals and PDF hashes with the source inventory. Verify representative monthly exports. Check that temporary guests and session credentials are absent. Review deletions since the snapshot and apply them before any cutover.
5. Review queued email records and overdue schedules manually. Never replay old sends indiscriminately. Record archive date, recovery duration, discrepancies and reviewer. Destroy rehearsal data when finished.

## Recovery limits and rollback

This is an account-level snapshot. For a whole-site rollback also maintain native database snapshots, transaction logs and versioned private storage. Before migrations, record the deployed revision and test the matching restore. Stop writes and workers before switching releases. Revert application code only if it can read the current schema. Otherwise restore matching database and file snapshots on a separate host, reconcile intervening writes and switch traffic after verification. Do not drop populated accounting tables to roll back a release.

The automated workspace test exercises a synthetic local replica, incorrect passwords, account removal, restoration into empty tables, byte-for-byte PDF recovery and refusal to overwrite. A production recovery drill still requires independent infrastructure, operator access and sign-off.
