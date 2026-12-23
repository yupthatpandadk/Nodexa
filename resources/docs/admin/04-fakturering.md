---
title: Fakturering
icon: fa-file-text-o
order: 4
---
## Fakturaindstillinger

Under **Fakturaindstillinger** sætter du:

- **Firmaoplysninger**: navn, adresse og CVR. Vises på fakturaer, tilbud og i mails.
- **Moms**: priserne er inkl. moms, og fakturaen viser "Heraf moms". Satsen bliver gemt på hver faktura, når den betales, så gamle fakturaer ikke ændrer sig, hvis du ændrer satsen.
- **Betalingsmetoder**: kort, MobilePay og PayPal via Stripe, og bankoverførsel med dine kontooplysninger.
- **Mails**: om der sendes fakturamails.
- **Rykkere og lukning**: se [Rykkere og lukning](/admin/docs/07-rykkere-og-lukning).

## Operations Center

Her ser du alle fakturaer og ordrer.

- **Markér betalt**: når en kunde har betalt på anden vis, fx kontant.
- **Overførsel meldt**: kunden har klikket "Jeg har overført beløbet". Tjek din bank, og markér fakturaen som betalt, når pengene er der.
- **Kreditnota**: på betalte fakturaer. Se [Kreditnotaer](/admin/docs/06-kreditnotaer).

## Servere uden betaling

Servere, du har oprettet i hånden under **Servers**, har ikke et abonnement. Gå til **Operations Center → Servere uden betaling** for at starte betaling:

1. Vælg det produkt, serveren svarer til. Prisen udfyldes, men du kan rette den.
2. Vælg periode: månedlig, kvartalsvis, halvårlig eller årlig. Prisen er for hele perioden.
3. Vælg **Fakturér nu** eller en dato for første faktura.
4. Klik **Start betaling**.

Eller klik **Gratis**, hvis serveren skal køre uden at blive faktureret, fx en partner- eller testserver.

Serveren får så en ordre og et abonnement som en server købt i butikken. Kunden får fakturaer, påmindelser og kan opgradere og opsige fra kundeområdet. Servere på admin-konti, fx dine egne, står for sig selv nederst.

## Gratis abonnementer

Under **Operations Center → Abonnementer** kan du gøre et aktivt abonnement gratis. Vælg **Altid** eller 1–12 måneder, og klik **Gør gratis**. Åbne fakturaer for det annulleres, og en server, der var suspenderet for manglende betaling, startes igen.

- **Altid**: abonnementet bliver ikke faktureret, før du selv starter betalingen igen.
- **1–12 måneder**: de gratis måneder lægges efter den periode, kunden allerede har betalt for. Når de er gået, faktureres den normale pris igen automatisk, og abonnementet fortsætter som før. Kunden får besked og ser "Gratis til" datoen i kundeområdet.
- **Forlæng**: på et abonnement med en gratis periode kan du lægge flere måneder til.

På **Servere uden betaling** kan du også vælge "Gratis i 1–12 måneder". Så skal du skrive den pris, kunden skal betale bagefter.

Vil du tage betaling igen, skriver du prisen og klikker **Start betaling**. Den normale pris står allerede i feltet, og kunden får en faktura med det samme.

## Wallet & Kredit

Her kan du give en kunde kredit, fx som kompensation. Kredit kan bruges på fakturaer og ved checkout, men kan ikke udbetales.

## Fornyelser

Abonnementer fornyes automatisk. Fakturaen oprettes et par dage før næste periode, og kunden får en påmindelse 3 dage før forfald.

## Automatisk betaling

Kunder kan gemme et betalingskort under **Fakturaer → Automatisk betaling** i kundeområdet. Kortet gemmes hos Stripe, ikke i panelet.

- Ubetalte fakturaer trækkes automatisk på forfaldsdagen. Kunden får den normale kvittering.
- Kunder med automatisk betaling får ikke påmindelsen 3 dage før forfald.
- Fejler betalingen, fx manglende dækning eller et udløbet kort, får kunden en mail og en notifikation med et link til at betale selv. Vi prøver igen efter 3 dage, højst 3 gange. Derefter gælder de normale rykkere.
- Vil banken have kunden til at godkende betalingen (3-D Secure), skal kunden betale den faktura selv.
- Gemmer kunden et nyt kort, får fejlede fakturaer nye forsøg.
- Kun kort. MobilePay og PayPal kan ikke trækkes uden kunden.

Mailen ændrer du under **Mail → Skabeloner → Automatisk betaling fejlede**. Stripe skal være slået til under **Storefront & Billing**.
