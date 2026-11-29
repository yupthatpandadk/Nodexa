# Nodexa operational recovery

## Updates

The privileged updater holds an exclusive flock, writes progress atomically,
and stores root-only code/asset recovery backups under /var/backups/nodexa.
Before applying a release, take a verified database backup or VM snapshot.
The updater can attempt code/dependency/asset rollback before migrations start.
After migrations begin, failures retain maintenance mode; never automatically
downgrade a live database or run artisan up on an inconsistent release.
Use SSH/systemctl logs and a verified database backup or repair forward.
Review old storage/app/nodexa-update-backup-* folders for protected retention
and removal after checking their contents; they may contain APP_KEY and secrets.
The old updater running the first upgrade cannot gain the new recovery behavior
mid-process. Test on staging and back up before installing this release.

## VPS and billing

Run php artisan nodexa:reconcile to list unresolved creation/renewal/password claims.
Use php artisan nodexa:reconcile --stripe-credits --after=0 --limit=25 for
read-only review of Stripe orders converted to Wallet credit. Continue with the
reported cursor. Unavailable API responses are review items, not proof of a refund.

After verifying in Flax that an initial creation was never dispatched or charged
and no operation remains queued, a root operator can release the stale claim:
sudo php artisan nodexa:reconcile --release-unexecuted=SERVICE_ID --invoice=INVOICE_ID
The command does not call create, extend or refund. Review the order again before
retrying. If a VPS already exists or a renewal may have succeeded, reconcile the
provider invoice manually; never clear those claims with this command.

A customer can confirm a working new login after obtaining a different stored
credential and waiting 15 minutes. This is customer attestation, not remote
OS verification. When the provider confirms the reset is not pending, an
operator can clear a stuck password claim with:
sudo php artisan nodexa:reconcile --password-reviewed=SERVICE_ID
Verify actual login or definitive rejection first. No new password reset is sent.

## Required staging checks

Test parallel update attempts, failure before and after migration, rollback,
two simultaneous checkouts and cancellation, provider timeout, credential
confirmation and recovery, database Unicode identifiers and large rows.
Exercise Stripe test mode, Flax sandbox if available, Wings, Proxmox, SMTP,
client/admin roles and mobile browser layouts. Do not run destructive tests
against paying customers or live servers.
