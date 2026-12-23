---
title: Brugere og roller
icon: fa-user-secret
order: 14
---
## Brugere

Under **Users** finder du alle konti. På en kunde kan du:

- rette navn, e-mail og adgangskode
- se kundens servere
- sætte kundegruppe
- se e-mailhistorik

## Roller

Under **Roles & Permissions** giver du personale adgang til dele af admin-panelet uden at gøre dem til root-admin. En rolle har for hvert område (fx Support, Butik, Servere) adgang til **se** og/eller **ændre**.

Butik-området dækker også tilbud, fakturaindstillinger, kreditnotaer, regnskab, kundegrupper, svindelkontrol, valutaer og domæner.

Denne dokumentation kan læses af alle med admin-adgang.

:::danger Root-admin
Root-admins kan alt, inkl. indstillinger og opdateringer. Giv kun root-admin til personer, du stoler fuldt på.
:::

## Kræv 2FA for admins

Tofaktorgodkendelse (2FA) betyder, at en lækket adgangskode ikke er nok til at logge ind. Når 2FA ikke er påkrævet, viser **Overblik** en advarsel med de admins, der ikke har slået det til, og knappen **Kræv 2FA for admins**.

Når kravet er slået til, bliver en admin uden 2FA sendt til sin kontoside for at slå det til, før vedkommende kan bruge panelet. Kunder bliver ikke påvirket. Du kan ændre kravet under **Indstillinger** (ikke påkrævet, kun admins eller alle brugere).

Slå 2FA til på din egen konto først.
