---
title: Overblik
icon: fa-compass
order: 1
---
Denne dokumentation forklarer, hvordan du driver NordicNode fra admin-panelet. Den passer til den Nodexa-version, du kører, fordi den bliver opdateret sammen med panelet.

## Menuen

**Administration**
- **Overview**: status, nøgletal og seneste ordrer.
- **Settings**: navn, logo, SMTP og generelle indstillinger.
- **Mail**: Mail Center og mailskabeloner.
- **Error Center** og **Update Center**: fejllog og opdateringer.
- **Roles & Permissions**: begrænsede admin-roller til personale.

**Infrastruktur**
- **Locations**, **Nodes**, **Servers**, **Databases**, **Mounts** og **Nests**: Nodexa Engine-noderne og gameserverne på dem.
- **Proxmox VE** og **Flax VPS Reseller**: VPS-levering.

**Kunder og support**
- **Users**: kundekonti, kundegrupper og e-mailhistorik pr. kunde.
- **Support Tickets**, **Knowledgebase** og **Meddelelser**.

**Butik og økonomi**
- **Storefront & Billing**: produkter, rabatkoder, udsalg og Stripe.
- **Operations Center**: fakturaer, ordrer og betalinger.
- **Tilbud**, **Kreditnotaer**, **Wallet & Kredit**.
- **Fakturaindstillinger**, **Kundegrupper**, **Svindelkontrol**, **Valutaer**, **Domæner** og **Regnskab**.

## Driftsstatus

Statussiden (`/status`) opdaterer sig selv. Hvert minut tjekkes hjemmesiden og kontrolpanelet over HTTPS, databasen med en forespørgsel, og alle nodes og SFTP med en forbindelse.

- En tjeneste vises først som nede efter to fejlede tjek i træk, så et enkelt langsomt svar ikke giver falsk alarm.
- Er en tjeneste nede i 5 minutter, oprettes en hændelse automatisk, og den lukkes igen, når tjenesten kører. Slå det fra med **Automatiske hændelser** under **Operations Center → Komponenter**.
- Sæt en komponent til **Vedligehold** for at sætte tjekket på pause, fx under en planlagt opdatering. Slå **Automatisk** fra for at styre status helt selv.
- Hver node vises for sig med status, lokation og oppetid. Skjul dem med **Vis nodes**, hvis du ikke vil vise dem.
- Siden viser oppetid for de sidste 90 dage. Den samme status findes som JSON på `/status.json`, fx til en Discord-bot.

Tjekket kører via panelets planlagte opgaver (`php artisan schedule:run` hvert minut i cron).

## Kunder og panelet

Kunderne bruger kundeområdet (`/client`). De åbner kun panelet for at styre en enkelt server. Serverlisten på `/panel` er kun for root-admins; kunder sendes til **Mine services**.
