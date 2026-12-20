---
title: Rykkere og lukning
icon: fa-bell
order: 7
---
Under **Fakturaindstillinger → Rykkere og lukning** bestemmer du, hvad der sker med ubetalte fakturaer. Dage tælles fra forfaldsdatoen.

- **Suspendér efter (dage)**: tilknyttede services suspenderes. 0 betyder samme dag. Kunden får en mail, og servicen startes igen automatisk, når fakturaen er betalt.
- **Rykkergebyr**: lægges én gang på fakturaen efter det valgte antal dage. 0 slår det fra. Gebyret er momsfrit. Efter dansk lov må et rykkergebyr højst være 100 kr., og kunden skal have mindst 10 dage til at betale.
- **Luk servicen efter (dage)**: abonnementet opsiges, og fakturaen annulleres. 0 slår det fra. Kunden varsles 3 dage før. Gameserverens filer bliver ikke slettet med det samme.

:::warning Sæt lukning efter suspendering
"Luk efter" skal være højere end "Suspendér efter". Ellers lukkes services, før kunden har set, at de er suspenderet.
:::
