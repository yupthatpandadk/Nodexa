# Nodexa 2.0 – integrated platform

## Workspace

- `/client/platform`: customer workspace using the same account/session, with services, game panel, VPS, invoices, billing, support, AI (when enabled), and profile.
- `/admin/platform`: administrator workspace. Delegated staff see only modules they have permission to view; detailed local installation checks are owner-only.
- AI receives only a coarse, allowlisted module topic to guide help on billing, services, nodes, databases, updates and support. No page contents, record identifiers or payment information are sent. Staff topics are permission-gated.
- Existing routes, billing models and server permissions are retained. The module directory does not grant authorization. Authorization remains enforced by each route/controller/policy.
- `php artisan nodexa:platform-check` runs read-only local readiness checks. A configured Stripe/AI/node/queue is **not** evidence of a working external connection.
- Set `APP_URL` to the canonical HTTPS origin. Optional `NODEXA_LEGACY_PANEL_HOSTS=panel.example.com,old.example.com` redirects GET/HEAD browser requests from those exact hosts. Keep session cookie domain scoped to your installation. Existing NordicNode alias remains supported.
- The configured two-factor requirement now applies consistently to authenticated storefront operations. The account security setup remains accessible. Customers can keep using the normal game-server, billing and support routes.

## Node enrollment (new nodes only)

1. Create a node and its allocations in Admin → Nodes. Configure its public TLS hostname and firewall.
2. Open Configuration. Generate an enrollment; only owners can issue one. Use the displayed command on a **fresh** Debian/Ubuntu node, then paste the separate code when prompted.
3. The code has a 15-minute TTL, is bound to the selected node, is used once, and is stored only as a hashed cache key. It is not a permanent application API key. Use a shared lock-capable cache, such as Redis (file cache is suitable only on a single panel host).
4. The installer downloads config over HTTPS, installs Nodexa Engine, writes the configuration with mode 0600, and starts the service. It refuses to overwrite an existing node config or take over active Wings. Test the node in Admin after installation.
5. Existing nodes still have manual config download. The former deployment function issued a reusable application API key; review Admin → Application API for older keys with memo 'Automatically generated node deployment key' and revoke unused keys after checking no automation depends on them.

The installer URL intentionally follows the main release channel; test it only once the code is available there or use a reviewed copy of the exact branch on an isolated test node. Existing nodes need no migration.

## Update safety and recovery

**Before first upgrade from the previous release, create and verify a panel database backup manually.** An already-running old updater does not gain the new protection mid-run. Run subsequent updates from the new updater.

- The new updater serializes runs, refuses tracked local changes, records the previous Git commit, copies .env and existing frontend assets into root-only `/var/lib/nodexa-panel-recovery/attempt-*/`, and requires a successful verified database backup before source or schema changes.
- The privileged update log is `/var/log/nodexa-update.log` (root:www-data, 0640). Update Center retains a legacy read fallback.
- If an update fails before migrations, it attempts to restore the previous Git revision, Composer dependencies and frontend assets. It will not claim success after a failed rollback.
- Once migrations start, the updater deliberately does not auto-restore the database or revert potentially incompatible code. It stays in maintenance on failure. An installation that was already in maintenance stays there.
- To recover, identify the snapshot and previous commit in the update log. Verify the archive with `gzip -t`, take an additional snapshot of the current state, and test recovery on an isolated database. Use the database engine's normal restore tooling with the correct schema, .env, source revision and frontend. Do not overwrite production without verifying the restore and stopping writes/workers. Resume the panel only after validating migrations, HTTP requests, the queue, and billing.
- Snapshot retention: root-only recovery snapshots are not automatically deleted. Monitor available space; remove old snapshots only after independently verified backups. Continue using the existing panel-backup retention/offsite settings for routine backups.
- SQLite snapshots use VACUUM INTO to capture committed WAL changes; backup archives are verified before atomic publication. MySQL/MariaDB continues to use mysqldump. An offsite failure still requires separate attention.

## Staging acceptance checklist before merging/releasing

1. Clean Ubuntu installation, configured APP_URL and session domain; verify storefront, account security setup and customer Workspace on desktop/mobile.
2. Test owner, delegated billing/node/support staff and ordinary customer. Verify direct URLs independently of navigation; enable required 2FA and check login/setup.
3. Use Stripe **test mode** to place a game-server order, confirm signed webhook, verify exact invoice and one server only, replay the webhook and check idempotency. Test wallet payment, failed payment, renewal and cancellation. Never use live payments for testing.
4. Verify Wings/Engine on a disposable node: valid, expired, wrong-node and replayed enrollment; rejected existing config; console websocket, power operations, allocations, DB creation/query/permissions, backups and restoration.
5. Verify AI is visible on enabled customer, admin and game-panel layouts, disabled for unauthorized customers, scoped to permitted servers, and power operations require explicit confirmation. No new billing or infrastructure mutation tools are provided to AI.
6. Start the queue/scheduler and verify real job processing, provisioning, notifications and monitoring. Confirm database backup restoration in an isolated database, then deliberately fail a staging update before migration and during a disposable migration.
7. Run `php artisan nodexa:platform-check`, PHP and shell syntax, Nodexa, support and billing tests, frontend build and browser smoke tests. Review the security audit and deployments on staging before publishing a version.

Existing automated tests cover core billing, wallet, quotes, idempotency, support, permission checks and AI; a configured external service and CI alone cannot confirm a successful production deployment.
