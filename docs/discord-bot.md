# Discord Bot

Nodexa has a built-in Discord bot. It runs inside the panel through Discord's
**Interactions Endpoint URL**, so there is no extra process to install or keep
alive. Set it up under **Admin → Discord Bot** (owner only).

## What it does

| For | Feature |
| --- | --- |
| Customers | `/servers`, `/status`, `/power` (start, restart, stop, force stop) with buttons |
| Customers | `/konto`: wallet, unpaid invoices, services, open tickets, 2FA status |
| Customers | `/ticket` opens a form and creates a ticket; `/tickets` lists open tickets with **Svar** buttons |
| Customers | Website notifications as DMs (invoices, renewals, ticket replies with a **Svar** button); `/dm til:false` turns them off |
| Customers | A **Customer** role while they have a server, an active VPS or an active subscription |
| Staff | New tickets and customer replies posted to a staff channel with **Svar**, **Luk** and **Åbn** |
| Staff | Alerts for paid orders/invoices/add-ons, delivered servers/VPS/CFX keys, nodes going offline/online and status incidents |

| Staff | **Giveaways** (Admin → Discord Bot → Giveaways): a message with a **Deltag** button, automatic draw, optional Wallet credit per winner, re-draw and cancel |

Every reply to a slash command is only visible to the person who used it.

## Identity and permissions

A Discord user can only act after linking their account on the website
(**Services Hub → Discord → Forbind Discord**, or `/link`). Linking uses
Discord OAuth2 (`identify`, plus `guilds.join` if *Tilføj kunder til
Discord-serveren* is on). Only the Discord id and name are stored.

After that, the bot acts as that website user with the same checks as the panel:

- Servers: only servers the user owns or is a subuser on. Power actions need the
  matching subuser permission (`control.start`, `control.stop`, `control.restart`).
- Tickets: customers can answer and close their own tickets. Staff can answer and
  close tickets only in departments their role gives them (`tickets.manage`).

Requests from Discord are verified with the application's Ed25519 public key and
rejected if they are more than 5 minutes old. The bot never pings `@everyone`,
roles or users.

## Setup

1. Create an application at <https://discord.com/developers/applications>.
2. In **Admin → Discord Bot**, fill in Application ID, Public key, Bot token
   (Bot → Reset Token) and Client secret (OAuth2). Fill in your server id, a
   private staff channel id and, optionally, the Customer role id. Turn the bot
   on and save.
3. Paste the shown **Interactions Endpoint URL**
   (`https://<panel>/api/discord/interactions`) under General Information.
4. Add the shown **Redirect** (`https://<panel>/client/discord/callback`) under OAuth2.
5. Invite the bot with the button on the page. Its role must be **above** the
   Customer role.
6. Press **Registrér kommandoer** and **Send testbesked**.

Requirements: the PHP `sodium` extension (included in most PHP packages) and
php-fpm (Discord work runs after the page response has been sent).

The Customer role is also re-checked every hour by
`php artisan nodexa:discord:sync-roles` (already in the scheduler).

The existing *Discord webhook* under Support → Settings keeps working; the bot
is a richer alternative with buttons.

## Giveaways

Start one under **Admin → Discord Bot → Giveaways**: prize, optional description,
optional Wallet credit per winner, number of winners, duration (up to 30 days),
who can join and the channel.

- **Who can join:** everyone, only members with a linked account (default), or
  only customers with an active service (checked again at the draw).
- Members press **Deltag** (and can leave again). The participant count on the
  message updates by itself.
- When the time is up, `php artisan nodexa:discord:giveaways` (runs every minute)
  draws winners at random with `random_int`, edits the message, pings only the
  winners, credits their Wallet (once per giveaway and user) and sends them a
  website notification.
- **Afslut nu** draws immediately, **Træk ny vinder** re-draws one winner among
  the remaining entries, and **Aflys** cancels without a winner.
