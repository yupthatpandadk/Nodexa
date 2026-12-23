---
title: Addons til servere
icon: fa-puzzle-piece
order: 18
---
## Sådan virker addons

Under **Servere & drift → Addon Manager** står alle addons. Hver addon er en fane i serverpanelet, og den vises kun på servere med et egg, du har sat flueben ved. Nye addons starter slået til for de eggs, der passer til spillet. Du kan slå dem fra eller vælge andre eggs på addonets side.

## Subdomæner (alle spil)

Kunden vælger et navn, fx `survival.nordicnode.org`. Panelet laver en A-post (eller CNAME) til serverens offentlige adresse hos Cloudflare. Minecraft-servere får også en SRV-post, så spillerne ikke skal skrive porten.

Sådan sætter du det op:

1. Lav et API-token hos Cloudflare under **My Profile → API Tokens** med rettigheden **Zone → DNS → Edit** for dine domæner.
2. Åbn **Subdomæner** i Addon Manager, og udfyld token og domæner under **Cloudflare**. Klik **Gem og test**.
3. Vælg, hvor mange subdomæner hver server må have, og hvilke navne der er blokeret. Navne som www, panel, mail, api og status er altid blokeret.

Når en server slettes, slettes dens DNS-poster også.

## Versioner (Minecraft og Rust)

- **Minecraft:** kunden vælger Paper, Purpur, Fabric eller Vanilla og en version. Serverens jar-fil bliver udskiftet; verdener og indstillinger beholdes.
- **Rust:** kunden vælger Vanilla, Oxide eller Carbon. Har egget variablen FRAMEWORK, sættes den, og egget installerer det ved næste start. Ellers hentes Oxide eller Carbon direkte.

## Planlagte genstarter (alle spil)

Kunden vælger et tidspunkt i dansk tid og advarsler 15, 10, 5 eller 1 minut før. Det bliver en almindelig planlagt opgave under **Planlægning** med navnet "Nodexa: daglig genstart". Panelet retter selv tidspunktet ved skift til og fra sommertid.

## FiveM Resource Manager og server.cfg-editor

- **Resource Manager** henter den nyeste release fra et GitHub-repository til `resources/[nodexa]`, tilføjer `ensure` i server.cfg og viser, når der er en nyere release. Alle resources kan slås til og fra.
- **server.cfg** viser licensnøgle, pladser, OneSync, navn, tags og sprog i en formular og advarer om typiske fejl, fx manglende licensnøgle eller over 48 spillere uden OneSync.

## Minecraft: spillerværktøjer, Geyser og verdener

- **Spillerværktøjer:** whitelist, operatører og bans med knapper. Serveren skal køre.
- **Geyser + Floodgate:** ét klik installerer Geyser og Floodgate. Efter første start klikker kunden **Brug serverens port**, så Bedrock-spillere forbinder til samme adresse og port som Java.
- **Verdener:** vælg aktiv verden, nulstil Nether eller End, hent en verden som zip, og slet gamle verdener.

## Rust Plugin Manager

Søg og installer Oxide/uMod-plugins direkte fra uMod. De lægges i `oxide/plugins` (eller `carbon/plugins`), og Oxide indlæser dem uden genstart.
