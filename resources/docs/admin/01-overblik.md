---
title: Overblik
icon: fa-compass
order: 1
---
Denne dokumentation forklarer, hvordan du driver NordicNode fra admin-panelet. Den passer til den Nodexa-version, du kører, fordi den bliver opdateret sammen med panelet.

## Menuen

Menuen er delt i grupper, som du kan folde ud og ind ved at klikke på overskriften. Gruppen med den side, du er på, er altid foldet ud, og panelet husker resten.

**Kunder & support**
- **Brugere**: kundekonti, kundegrupper og e-mailhistorik pr. kunde.
- **Support Tickets**, **Vidensbase** og **Meddelelser**.

**Salg & fakturering**
- **Storefront & Billing**: produkter, rabatkoder, udsalg og Stripe.
- **Tilbud**, **Kreditnotaer**, **Regnskab** og **Fakturaindstillinger**.
- **Kundegrupper**, **Svindelkontrol**, **Domæner** og **Valutaer**.
- **Wallet & Kredit**, **CFX EUP Keys** og **Flax VPS Reseller**.

**Servere & drift**
- **Servere**, **Nodes**, **Locations**, **Databaser**, **Nests** og **Mounts**: Nodexa Engine-noderne og gameserverne på dem.
- **Operations Center**: fakturaer, ordrer, betalinger og statussiden.
- **Proxmox VE** og **Addon Manager**.

**AI & integrationer**
- **Nodexa AI**, **AI Control Center**, **Discord Bot** og **Application API**.

**System**
- **Indstillinger**: navn, logo, SMTP, Mail Center og 2FA-krav.
- **Roller & rettigheder**: begrænsede admin-roller til personale.
- **Countdown & vedligehold**, **Error Center**, **Update Center** og **Panel-backups**.

## Driftsstatus

Statussiden (`/status`) opdaterer sig selv. Hvert minut tjekkes hjemmesiden og kontrolpanelet over HTTPS, databasen med en forespørgsel, og alle nodes og SFTP med en forbindelse.

- En tjeneste vises først som nede efter to fejlede tjek i træk, så et enkelt langsomt svar ikke giver falsk alarm.
- Er en tjeneste nede i 5 minutter, oprettes en hændelse automatisk, og den lukkes igen, når tjenesten kører. Slå det fra med **Automatiske hændelser** under **Operations Center → Komponenter**.
- Sæt en komponent til **Vedligehold** for at sætte tjekket på pause, fx under en planlagt opdatering. Slå **Automatisk** fra for at styre status helt selv.
- Hver node vises for sig med status, lokation og oppetid. Skjul dem med **Vis nodes**, hvis du ikke vil vise dem.
- Siden viser oppetid for de sidste 90 dage. Den samme status findes som JSON på `/status.json`, fx til en Discord-bot.
- Under **Få besked** kan alle abonnere med e-mail (de bekræfter først via en mail) eller tilføje en Discord-webhook. De får besked, når en offentlig hændelse oprettes, opdateres eller løses, også de automatiske. Se og fjern abonnenter under **Operations Center → Status & hændelser**. Teksten i mailen ændrer du under **Mail → Skabeloner → Driftsstatus**.

Tjekket kører via panelets planlagte opgaver (`php artisan schedule:run` hvert minut i cron).

## Kunder og panelet

Kunderne bruger kundeområdet (`/client`). De åbner kun panelet for at styre en enkelt server. Serverlisten på `/panel` er kun for root-admins; kunder sendes til **Mine services**.
