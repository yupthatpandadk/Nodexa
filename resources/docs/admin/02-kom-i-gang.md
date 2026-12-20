---
title: Kom i gang
icon: fa-flag-checkered
order: 2
---
En tjekliste til at sætte en ny installation op, eller til at tjekke at alt er på plads.

1. **Settings**: sæt sidens navn og logo, og opsæt SMTP under **Settings → Mail**. Send en testmail.
2. **Fakturaindstillinger**: firmanavn, adresse, CVR-nummer, momssats (25 %), fodnote på fakturaer og betalingsmetoder. Se [Fakturering](/admin/docs/04-fakturering).
3. **Storefront & Billing → Stripe**: indsæt din Stripe secret key og webhook secret, slå Stripe til, og klik **Test**. Se [Butik og Stripe](/admin/docs/03-butik-og-stripe).
4. **Nodes**: tilføj mindst én node med Nodexa Engine, og tildel IP'er og porte.
5. **Storefront & Billing**: opret produkter, eller generér pakker fra dine eggs.
6. **Mailskabeloner**: ret teksterne, så de lyder som jer.
7. Lav en testordre med en testkonto, og tjek at serveren bliver oprettet og mailen kommer frem.

:::info Automatisk drift
Fornyelser, påmindelser, suspendering, domænefornyelser og valutakurser kører af sig selv via panelets planlagte opgaver (`php artisan schedule:run` hvert minut i cron).
:::
