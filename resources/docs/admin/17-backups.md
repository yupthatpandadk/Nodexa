---
title: Panel-backups
icon: fa-database
order: 17
---
## Hvad bliver taget backup af?

**Panel-backups** gemmer panelets database: kunder, fakturaer, abonnementer, tilbud, tickets og indstillinger. Spillerservernes filer er ikke med. De har deres egne backups under hver server.

Find siden under **Panel-backups** i menuen. Kun ejeren (root admin) kan se den, fordi en backup indeholder hele databasen.

## Hvornår laves der backup?

- **Hver nat** på det tidspunkt, du vælger (standard kl. 03:07).
- **Før hver opdatering**, så du kan gå tilbage, hvis en opdatering går galt.
- **Når du klikker "Lav backup nu"**.

Backups gemmes i `storage/app/panel-backups` på serveren. De slettes efter det antal dage, du vælger (standard 14), men de nyeste (standard 3) beholdes altid.

## Offsite

En backup på samme server hjælper ikke, hvis serveren går tabt. Slå **Offsite** til og udfyld en S3-kompatibel bucket, fx Backblaze B2, Cloudflare R2, Hetzner Object Storage eller AWS S3. Klik **Gem og test bucket** for at tjekke forbindelsen.

- **Endpoint**: lad stå tom for AWS. Ellers udbyderens S3-adresse.
- **Region**: fx `eu-central-1`, eller `auto` for R2.
- **Secret key** gemmes krypteret og vises aldrig igen. Lad feltet stå tomt for at beholde den gemte.

Gamle backups i bucketen slettes efter samme regel som på serveren.

## Gendan en backup

Gendannelse overskriver hele databasen. Log ind på serveren og kør:

```
cd /var/www/pterodactyl
php artisan down
gunzip -c storage/app/panel-backups/FILNAVN.sql.gz | mysql -u BRUGER -p DATABASE
php artisan up
```

Brugernavn og database står i `.env` (`DB_USERNAME` og `DB_DATABASE`). Behold også en kopi af `.env`: uden `APP_KEY` kan krypterede felter i databasen ikke læses.

## Manuelt fra kommandolinjen

`php artisan nodexa:panel-backup` laver en backup med det samme.
