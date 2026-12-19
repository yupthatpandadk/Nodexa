# Notice

Nodexa is an independent hosting platform. It is a fork of, and contains code
from, the following MIT-licensed projects. Their copyright and permission
notices are kept in full, as the MIT License requires.

| Nodexa component | Based on | License | Copyright |
| --- | --- | --- | --- |
| Nodexa Panel (this repository) | [Pterodactyl Panel](https://github.com/pterodactyl/panel) 1.11.x | MIT | © Dane Everitt and contributors |
| Nodexa Engine (`engine/`) | [Pterodactyl Wings](https://github.com/pterodactyl/wings) 1.13.6 (see `engine/UPSTREAM`) | MIT | © Dane Everitt and contributors; see `engine/LICENSE` |

The full license text is in [LICENSE.md](LICENSE.md). Files copied from the
upstream projects keep their original notices where they have them.

## Trademarks

Pterodactyl® is a registered trademark of Dane Everitt. Nodexa is not
affiliated with, endorsed by or supported by the Pterodactyl project. The name
is used only to describe where Nodexa comes from and to stay compatible with
existing Pterodactyl installations, Eggs and Wings nodes.

## Compatibility names

Some internal names still say "pterodactyl", for example the PHP namespace
`Pterodactyl\`, the default install path `/var/www/pterodactyl`, and Egg and
API formats. They are kept on purpose so existing installations, Eggs,
add-ons and Wings nodes keep working.

## Third-party packages

Composer, npm and Go dependencies are licensed under their own terms, listed in
`composer.lock`, `yarn.lock` and `engine/go.sum`.

## Telemetry

Nodexa does not send telemetry. The upstream telemetry collector has been
removed, and Nodexa only contacts its own release manifest
(`release.json` on GitHub) to check for updates.
