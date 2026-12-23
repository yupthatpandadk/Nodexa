---
title: Domæner
icon: fa-globe
order: 11
---
Kunderne kan søge efter, bestille og flytte domæner under **Services → Domæner** i kundeområdet.

## Priser

Under **Domæner → Endelser og priser** sætter du pris for registrering, fornyelse og flytning pr. endelse, og slår endelser til. Endelserne er slået fra, indtil du har tjekket priserne. Tilføj nye endelser i feltet nederst.

## Når et domæne er betalt

Der er endnu ingen forbindelse til en registrar, så registrering, flytning og fornyelse laves i hånden:

1. Domænet vises under **Skal gøres hos registraren** med kundens navneservere.
2. Registrér, flyt eller forny det hos DK Hostmaster, Openprovider eller din registrar. Ved flytning kan du se autorisationskoden med **EPP-kode**.
3. Skriv udløbsdatoen fra registraren, og klik **Udført**. Kunden får en mail.

## Fornyelse og udløb

30 dage før et domæne udløber, får kunden en faktura. Når den er betalt, forlænges domænet et år og kommer på listen, så du kan forny det hos registraren. Udløber et domæne uden at være betalt, får det status **Udløbet**, og kunden får en mail.

Ledighed tjekkes med RDAP via rdap.org, med DNS som reserve. Serveren skal kunne nå rdap.org.

## Openprovider (automatisk registrering)

Har du en konto hos Openprovider, kan panelet registrere, flytte og forny domænerne selv. Indstillingerne står nederst på **Domæner** under **Registrar: Openprovider** (kun ejeren kan se dem).

1. Opret en API-bruger hos Openprovider, og giv adgang fra serverens IP-adresse.
2. Opret en kontakt (handle) for dit firma hos Openprovider, fx `AB123456-DK`.
3. Udfyld brugernavn, adgangskode, standard-handle og standard-navneservere, sæt flueben i **Brug Openprovider automatisk**, og klik **Gem og test forbindelsen**. Prøv gerne først med **Sandbox**.

Når den er slået til:

- Betalte registreringer, flytninger og fornyelser sendes til Openprovider ved næste automatik-kørsel (hvert 5. minut). Kunden får besked, når domænet er klar.
- En flytning venter på godkendelse hos den gamle udbyder. Panelet tjekker den igen, indtil den er gennemført.
- Fejler noget, fx at domænet er taget, står fejlen under **Skal gøres hos registraren**. Panelet prøver højst 3 gange. Klik **Prøv igen** for at starte forfra, eller gør det selv og klik **Udført**.
- Dit standard-handle bruges som admin-, teknisk og betalingskontakt. Skal kunden stå som ejer, opretter du en handle til kunden hos Openprovider og skriver den i **Ejer-handle** på domænet, før det sendes.
- Domæner sættes til ikke at forny sig selv hos Openprovider. Panelet fornyer dem, når kunden har betalt.
