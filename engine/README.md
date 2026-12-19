# Nodexa Engine

Nodexa Engine is the node daemon for the Nodexa panel. It runs on each node, starts and stops game
servers in Docker, streams the console, and handles files, backups, SFTP and transfers.

It is an independent fork of [Pterodactyl Wings](https://github.com/pterodactyl/wings) 1.13.6
(see `UPSTREAM`). It speaks the same API, so:

- existing Eggs (`PTDL_v2`) and game servers keep working unchanged;
- a Nodexa panel can run nodes with Nodexa Engine and nodes with upstream Wings side by side;
- a node can switch from Wings to Nodexa Engine in place: the server data in
  `/var/lib/pterodactyl/volumes` stays where it is.

## Install on a node

Use the Nodexa installer and choose **Install Nodexa Engine**:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/yupthatpandadk/Nodexa/main/install.sh)
```

The installer builds Nodexa Engine from this folder on the node, installs it as
`/usr/local/bin/nodexa-engine` and runs it as the `nodexa-engine` systemd service. On a node that
already runs Wings, it stops and disables the `wings` service and reuses its configuration.

## Configuration

Nodexa Engine reads `/etc/nodexa/config.yml`. If that file does not exist yet, it uses an existing
Wings configuration at `/etc/pterodactyl/config.yml`, so a node moved from Wings needs no changes.
Paste the configuration from the node's **Configuration** tab in the panel into
`/etc/nodexa/config.yml`, or run `nodexa-engine configure`.

## Build

Go 1.26 or newer:

```bash
make local   # build/nodexa-engine for this machine
make build   # linux amd64 and arm64
make test
```

The version comes from `VERSION` and is reported to the panel as `nodexa-X.Y.Z`. The panel shows
it as Nodexa Engine and compares it with the `engine` field in `release.json`.

## What differs from Wings

- Product name, banner, version and User-Agent say Nodexa Engine.
- Configuration lives in `/etc/nodexa` (with the fallback above).
- `diagnostics` saves the report locally and uploads nothing unless you pass `--hastebin-url`.
- Internal names that existing nodes depend on are kept on purpose: the `pterodactyl` system user,
  `/var/lib/pterodactyl` data paths, Docker labels and the `pterodactyl_nw` network.

## License

MIT. The original copyright notice of Pterodactyl Wings is kept in [`LICENSE`](LICENSE).
See also [`../NOTICE.md`](../NOTICE.md).
