---
title: Kreditnotaer
icon: fa-undo
order: 6
---
En kreditnota giver penge tilbage for en betalt faktura, helt eller delvist.

1. Find fakturaen i **Operations Center**, og klik **Kreditnota**.
2. Ret linjerne til det beløb, der skal krediteres, eller klik **Hele fakturaen**.
3. Vælg refundering:
   - **Kredit på kontoen**: med det samme.
   - **Tilbage til kortet (Stripe)**: Stripe sender pengene tilbage. Kun for fakturaer betalt via Stripe.
   - **Bankoverførsel**: du overfører selv og markerer bagefter **Markér overført**.
   - **Ingen refundering**: kun en rettelse i regnskabet.
4. Skriv en årsag. Den står på kreditnotaen.

Der kan laves flere kreditnotaer på samme faktura, men aldrig for mere end fakturaens beløb. En fuldt krediteret faktura får status **Refunderet**.

Fejler Stripe-refunderingen, er kreditnotaen stadig oprettet. Klik **Prøv igen** på den.

Kunden får en mail og kan hente kreditnotaen som PDF på fakturaen. Alle kreditnotaer findes under **Kreditnotaer** og indgår i **Regnskab**.
