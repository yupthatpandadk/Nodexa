<div align="center">

# Nodexa

### Game Server Cloud & Hosting Management Platform

A modern, self-hosted platform for managing game servers, customers, billing, support and infrastructure from one unified interface.

![Version](https://img.shields.io/badge/version-2.0.0-7657ff?style=for-the-badge)
![Platform](https://img.shields.io/badge/platform-Linux-20232a?style=for-the-badge&logo=linux&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4?style=for-the-badge&logo=php&logoColor=white)
![Docker](https://img.shields.io/badge/containers-Docker-2496ed?style=for-the-badge&logo=docker&logoColor=white)

</div>

---

## About Nodexa

Nodexa is an all-in-one game server hosting and infrastructure platform designed for hosting providers, communities and private infrastructure.

It combines server management, customer self-service, billing, support, automation and infrastructure monitoring in one branded platform.

The goal is simple: give administrators and customers everything they need without having to jump between multiple systems.

Nodexa Workspace brings the existing modules together at `/client/platform` and `/admin/platform` with role-aware links and owner-only installation checks. Run `php artisan nodexa:platform-check` for local readiness. See [Nodexa 2.0 integration and rollout](docs/nodexa-2-platform-integration.md) for node enrollment, update recovery and the staging acceptance checklist.

## Highlights

### Server Management

- Real-time server console
- Start, stop, restart and kill controls
- File manager and SFTP access
- Database management
- Scheduled tasks
- Backups and automated backup policies
- Network and allocation management
- Startup variables
- Server activity logs
- User and subuser permissions
- Live resource statistics for CPU, memory, disk and network

### Client Area

- Customer dashboard
- Server overview
- Billing and invoices
- Order history
- Services Hub
- Support tickets
- Account and profile management
- Notifications
- Automatic backup configuration
- Service add-ons
- CFX EUP key services
- Flax VPS reseller services
- Teams and organisations
- Affiliate/referral system
- API tokens and webhooks

### Storefront & Billing

- Hosting product catalogue
- Customer checkout flow
- Shared shopping cart and combined checkout
- Storefront discount codes with configurable 1–120 month duration
- Stripe hosted Checkout payments
- Automatic server provisioning
- Recurring subscriptions
- Invoice generation
- Payment reminders
- Overdue invoice handling
- Automatic service suspension
- Automatic service restoration after payment
- Resource add-ons for RAM, CPU, disk and backups
- Affiliate commissions
- VPS product catalogue and Flax upstream provisioning
- Monthly VPS renewals through the Flax reseller API

### Global Storefront sale

Administrators can activate a Storefront-wide percentage sale from **Admin → Storefront & Billing**. The sale supports a custom label, a percentage from 0–100%, and a 1–120 month duration for new purchases.

Game-server and VPS product pages show the normal price and discounted price. Combined checkout calculates prices in this order:

1. Normal product price
2. Global sale
3. Optional coupon code
4. Final Stripe amount

The sale and coupon durations are snapshotted independently onto new subscriptions. Existing subscriptions are not changed when a new global sale is enabled.

### Stripe Checkout

Nodexa includes Stripe-hosted Checkout for the combined shopping cart.

Administrators can configure Stripe directly from **Admin → Storefront & Billing**:

- Stripe Secret Key is stored encrypted at rest
- Stripe Webhook Secret is stored encrypted at rest
- Connection testing is available from the Admin Area
- The webhook endpoint is `/webhooks/stripe`
- Required checkout events are `checkout.session.completed`, `checkout.session.async_payment_succeeded` and `checkout.session.expired`

A discount code can be configured for a fixed number of months. Month 1 is the initial combined checkout, and recurring invoices continue applying the exact saved per-service discount until the configured month count is exhausted. Existing subscriptions keep their snapshotted discount even if the admin later changes the coupon.

Discount codes are calculated by Nodexa before the Stripe Session is created. The checkout subtotal and discount are converted to integer cents, and Stripe receives one authoritative line item containing exactly the final Nodexa total. Nodexa only fulfills an order after validating Stripe's `amount_total`, currency, client reference and order metadata against the stored checkout.

Stripe webhook signatures are verified against the raw request payload and configured webhook secret. Stripe events and order fulfillment are idempotent so retries do not provision the same service twice.

The current Stripe checkout pays the first combined order. Monthly service renewals continue through Nodexa's recurring invoice system.

### FlaxHosting VPS Reseller

Nodexa includes a native FlaxHosting reseller integration for selling VPS services from the Nodexa storefront while provisioning the actual virtual server through Flax.

Administrators can:

- Import the current Flax catalogue presets for Product IDs 1–12 (VPS-01 through VPS-06+) with the upstream DKK cost stored separately from the Nodexa retail price
- Create an API key in the Flax Reseller Dashboard and store it securely in Nodexa
- Configure the Flax reseller API base URL (`https://api.flaxhosting.dk`) and API key from Admin → Flax VPS Reseller; Nodexa calls `/api-endpoint.php` automatically
- Store the API key encrypted at rest
- Test the upstream connection from Nodexa
- Synchronise VirtFusion operating-system templates
- Create Nodexa VPS products with their own retail price and an upstream Flax Product ID
- Configure displayed vCPU, RAM, disk, IPv4 and bandwidth specifications
- Retry failed provisioning without creating a duplicate VPS
- Synchronise current VPS information from Flax
- Start, shut down, restart, force-power-off, suspend, unsuspend and terminate upstream VPS services

The customer flow is:

1. The customer opens `/vps` and selects a Nodexa VPS package.
2. The customer chooses a local VPS service name and one of the operating-system templates synchronised from Flax.
3. Nodexa creates the local subscription and first invoice.
4. When the first invoice is marked paid, Nodexa calls the Flax `create` action and stores the returned upstream server ID.
5. Future monthly Nodexa invoices use the Flax `extend` action after payment.
6. Overdue invoices can suspend the upstream service; once outstanding invoices are paid, Nodexa can unsuspend it automatically.
7. Customers manage the service from `/client/vps` and can view the current IP/status and send supported power actions.

Flax VPS services also appear on the main Client Area dashboard together with game servers and CFX EUP services.

> The supplied Flax reseller API exposes VirtFusion template discovery but does not expose a reseller-product catalogue endpoint in the provided module documentation. Therefore an administrator maps each Nodexa VPS package to its Flax Product ID when creating the package. The supplied Flax create endpoint also does not expose a customer hostname parameter, so the VPS name entered in Nodexa is used as the local service label.

### CFX EUP Key Management

Nodexa includes a dedicated CFX EUP key inventory and subscription system for hosting providers that distribute their own authorised keys to customers.

Administrators and owners can:

- Add keys to a secure key pool
- Store keys encrypted at rest
- Detect duplicate keys without storing a clear-text fingerprint
- Assign a key directly to a customer
- Create a monthly EUP subscription for a customer
- Choose a specific key or automatically reserve the next available key
- Create the first invoice automatically
- Keep the key hidden until payment is registered
- Suspend access in Nodexa when an invoice becomes overdue
- Restore access automatically after outstanding invoices are paid
- Cancel an EUP service and return its key to the available pool

Customers can view active keys from `/client/eup-keys` and copy them directly from their account. Monthly EUP services use Nodexa's normal subscription, invoice, reminder and overdue automation.

> Nodexa manages key inventory, customer entitlement and billing. Suspending a service in Nodexa does not by itself revoke a key at an external CFX provider.

### Minecraft Utility Addons

Nodexa includes optional Minecraft-specific server tools controlled through the Admin Addon Manager.

**Player List**

- Embedded directly below the server Console
- Live online player count
- Maximum player slots
- Player names
- Automatic refresh at most once per minute while the browser tab is visible
- Manual refresh
- Uses Minecraft's built-in `list` command

**MC Server Chat**

- Live Minecraft chat in the Nodexa server panel
- Player join and leave events
- Send messages to Minecraft players directly from Nodexa
- Uses Minecraft's built-in `say` command
- Keeps the latest chat messages visible while the page is open

Both addons use the existing Wings WebSocket connection and require no RCON setup or additional Minecraft plugin. Administrators can enable each addon independently and select which Eggs may use it.

### Smart Provisioning

Nodexa can automatically select an available node based on resource usage and available allocations when a new server is provisioned.

This helps distribute workloads across infrastructure instead of placing every new service on the first available node.

### Operations Center

The Operations Center gives administrators a central view of platform health and automation.

It includes:

- Node health monitoring
- Service status components
- Incident management
- Billing overview
- Subscription management
- Service add-ons
- Affiliate management
- Organisation overview
- Webhook monitoring
- Audit logs
- Manual automation runs

### Public Status Center

Nodexa includes a public status page for platform transparency.

Features include:

- Service status components
- Node health
- Active incidents
- Incident timelines
- Previous incidents
- Global incident banner
- Operational, degraded, maintenance and outage states

### Knowledgebase

A built-in hosting knowledgebase makes it possible to create professional support articles and guides.

Articles support:

- Categories
- Search
- Rich formatting
- Headings and sections
- Numbered and bullet lists
- Code blocks
- Screenshots
- Links
- Information and warning callouts
- Related articles
- Featured articles
- View counters
- Helpful / not helpful voting
- Revision history

### Countdown & Maintenance

Administrators can place the public website into Countdown or Maintenance mode directly from the Admin Area.

Countdown supports:

- Configurable end date and time
- Automatic deactivation at zero
- Automatic page reload when finished
- Animated removal of days, hours and minutes as they reach zero
- Administrator bypass permissions

Maintenance mode supports permission-based administrator bypass so authorised staff can continue working while visitors see the maintenance page.

### Roles & Permissions

Nodexa includes a custom administrator role system with granular permissions for areas such as:

- Users
- Servers
- Nodes
- Storefront & Billing
- Support Tickets
- Knowledgebase
- Operations Center
- CFX EUP Keys
- Error Center
- Countdown & Maintenance
- Update Center

### Developer Tools

Nodexa includes tools for external integrations and automation.

- Scoped customer API tokens
- Signed webhooks
- Webhook test delivery
- API endpoints for customer profile, servers and invoices
- Audit logging
- Event-driven notifications

## Automation

Nodexa includes scheduled automation for infrastructure and customer services.

The automation system can handle:

- Node health checks
- Automated backups
- Recurring invoice creation
- Payment reminders
- Overdue invoice handling
- Game server suspension and restoration
- CFX EUP entitlement suspension and restoration
- Flax VPS provisioning, renewal, suspension recovery and periodic status synchronisation
- Subscription synchronization

Run manually from the Nodexa application directory:

```bash
php artisan nodexa:automation
```

## Installation

The Nodexa installer provides an interactive installation and management menu.

Run as root:

```bash
curl -fsSL https://raw.githubusercontent.com/yupthatpandadk/Nodexa/main/install.sh | sudo bash
```

The installer can be used to install, update and repair Nodexa and its supporting services.

## Updating

Update an existing Nodexa installation with:

```bash
curl -fsSL https://raw.githubusercontent.com/yupthatpandadk/Nodexa/main/install.sh | sudo bash -s -- update
```

The updater creates a local backup before updating, installs dependencies, rebuilds the frontend, runs database migrations and refreshes application caches.

## Main Areas

| Area | Route |
| --- | --- |
| Storefront | `/` |
| Shopping Cart | `/cart` |
| Client Area | `/client` |
| Services Hub | `/client/hub` |
| CFX EUP Keys | `/client/eup-keys` |
| VPS Hosting | `/vps` |
| My VPS Services | `/client/vps` |
| Server Control | `/server/{identifier}` |
| Knowledgebase | `/knowledgebase` |
| Public Status | `/status` |
| Admin Area | `/admin` |
| Operations Center | `/admin/operations` |
| CFX EUP Management | `/admin/cfx-eup` |
| Flax VPS Reseller | `/admin/flax-reseller` |

## Technology

Nodexa uses a modern web stack built around:

- PHP
- Laravel
- React
- TypeScript
- Docker
- Redis
- MySQL / MariaDB
- Nginx
- Node.js tooling for frontend builds

## Security

Nodexa includes multiple security-focused features:

- Role-based access control
- Two-factor authentication support
- Session protection
- CSRF protection
- Admin audit logs
- Scoped API tokens
- Hashed API token storage
- Signed webhooks
- Encrypted CFX EUP key storage
- Encrypted Flax reseller API credential storage
- Encrypted Stripe Secret Key and webhook secret storage
- Stripe webhook signature and exact-amount verification
- Duplicate key fingerprinting
- Isolated server containers
- Security activity tracking

## Project Structure

```text
app/                    Backend application code
resources/              Frontend, views and assets
routes/                 Web and API routes
database/migrations/    Database schema changes
installers/             Installation and repair modules
bin/                    Nodexa command helpers
public/                 Public web assets
```

## Version

Version in this checkout: **Nodexa 2.0.0**

The installed version can be checked with:

```bash
cat NODEXA_VERSION
```

## Contributing

Improvements, bug fixes and feature contributions are welcome through GitHub issues and pull requests.

When contributing, please keep changes consistent with the Nodexa design system and existing role/permission structure.

## License

See [`LICENSE.md`](./LICENSE.md) for licensing information.

---

<div align="center">

**Nodexa — Game Server Cloud**

Built for modern hosting infrastructure.

</div>

## Support desk

See [Support desk setup and verification](docs/SUPPORT_DESK.md) for departments, predefined replies, merging, feedback, SLA automation and optional email replies.
