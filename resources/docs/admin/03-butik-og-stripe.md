---
title: Butik og Stripe
icon: fa-shopping-cart
order: 3
---
## Produkter

Under **Storefront & Billing** opretter og retter du produkter: navn, pris pr. måned, ressourcer (RAM, CPU, disk), egg og om produktet er til salg.

**Egg-pakker** kan generere en hel pakkeserie (fx Dirt, Grass, Cobblestone, Stone …) ud fra et egg, så du ikke skal oprette dem én ad gangen.

## Rabatkoder og udsalg

- **Rabatkoder**: procent eller fast beløb i et antal måneder, evt. med udløbsdato og maksimalt antal brug. Kunden skriver koden ved checkout.
- **Udsalg**: en procentrabat på hele butikken i en periode. Vises automatisk på produkterne.

Faste rabatter til bestemte kunder laver du med [Kundegrupper](/admin/docs/09-kundegrupper-og-svindel).

## Stripe

1. Opret en konto på stripe.com, og hent din **secret key** (starter med `sk_live_`).
2. Opret et webhook-endpoint i Stripe med adressen `https://dit-domæne/webhooks/stripe` og hændelserne `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed` og `checkout.session.expired`.
3. Kopiér webhookens **signing secret** (starter med `whsec_`).
4. Indsæt begge under **Storefront & Billing → Stripe**, slå Stripe til, og klik **Test**.

:::warning MobilePay og PayPal
For at kunderne kan vælge MobilePay og PayPal, skal de både være slået til under **Fakturaindstillinger → Betalingsmetoder** og være aktiveret i din Stripe-konto under Settings → Payment methods.
:::
