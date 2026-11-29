# Nodexa 1.8.0 — Security & Stability

## Access changes

Root Admin remains the owner role. Delegated roles can access ordinary admin routes based on registered route prefixes, including previously unnamed routes. Role changes, application API, updates, global settings, infrastructure/node/mount/nest changes and Wings configuration/settings/server-list pages are owner-only. A delegated administrator cannot modify or delete an administrator account or grant Root Admin. Wallet permissions are now independent: assign wallet.view and wallet.manage explicitly to authorized finance staff. Existing operations permissions do not grant Wallet access.

Database Browser access requires database.read and database.view_password, because arbitrary SQL provides the equivalent of database credentials. Existing database listing and password-rotation permissions remain unchanged.

Customer webhook destinations must be public HTTPS hostnames on port 443 with public IPv4 DNS answers. Private, local, nonstandard-port and IPv6-only destinations, redirects and proxies are blocked. Existing webhooks are validated at delivery time.

## VPS reconciliation

If an external create/extend request has been dispatched but local completion cannot be confirmed, the processing invoice is retained and subsequent automated and manual retries are blocked. This is intentional: an uncertain result is not proof that the provider did not charge or create a VPS. Root Admin must compare the Flax invoice, upstream VPS and local processing invoice and arrange reconciliation with the provider before clearing or completing the claim. Never clear the claim simply because time has passed. The provider has not been verified to support an idempotency key or automated reconciliation endpoint.

## Error and update handling

Error Center displays classified diagnostics, not raw exception content. The web repair test is explicitly labeled and does not clear runtime caches. Actual cache maintenance remains a privileged CLI action. Update Center reports interrupted/stale progress as failed.

## Deployment checks

Before deploying: back up the database and environment; test in staging with the same PHP, Node, MariaDB, Redis and Wings versions. Verify role access, SQL permissions, checkout (Stripe test mode and Wallet), VPS credentials and one provider-confirmed provisioning attempt. Run the automated workflow and verify migrations and SMTP separately. Do not use a real paid VPS order merely as an automated test.
