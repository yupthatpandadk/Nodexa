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

Før du har gemt noget, foreslår panelet domæner ud fra panelets eget domæne, fx `nordicnode.org`, `play.nordicnode.org`, `mc.nordicnode.org`, `fivem.nordicnode.org` og `rust.nordicnode.org`. Ret listen, og gem.

Kunden vælger selv navnet (panelet foreslår et ud fra serverens navn) og hvilket af domænerne det skal ligge på.

**Eget domæne:** kunden kan også bruge sit eget domæne, fx `play.mitdomæne.dk`. Panelet viser de DNS-poster, kunden skal lave hos sin egen domæneudbyder (A eller CNAME, og SRV til Minecraft), og knappen **Tjek** viser, når de virker. Det kræver ikke Cloudflare. Et eget domæne tæller med i antallet pr. server.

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

## Modpacks (Minecraft)

Kunden søger i Modrinth og installerer en hel modpack. Noden henter selv alle filerne (kun fra cdn.modrinth.com, GitHub og GitLab), og packens configs lægges over serveren. Fabric-packs får den rigtige Fabric-server med det samme. Forge- og NeoForge-packs får deres mods og configs, men serveren skal køre det rigtige egg. Serveren skal være stoppet. Fremskridtet vises på siden.

## Script Store (FiveM)

Dine egne FiveM-scripts. Under **Script Store** i Addon Manager uploader du et script som zip med `fxmanifest.lua` (øverst eller i én mappe), sætter version, beskrivelse og et købslink, og giver kunder adgang med deres e-mail. Et script kan også være gratis for alle.

Kunden ser sine scripts under fanen **Scripts** og installerer dem med ét klik til `resources/[scripts]/<mappenavn>`. Upload en ny zip med et nyt versionsnummer, så kan kunderne opdatere. Adgangen følger serverens ejer, så underbrugere kan installere det, ejeren har købt. Zip-filerne ligger i `storage/app/nodexa-scripts` og hentes af noden via et link, der kun virker i 10 minutter.

## Discord-advarsler (alle spil)

Kunden indsætter en Discord-webhook og vælger, hvad der skal give besked: crash, serveren gik ned, serveren er oppe igen og over 90 % RAM. Panelet tjekker hvert minut (`nodexa:server-alerts`). Stop og genstart fra panelet og planlagte genstarter giver ikke en advarsel. RAM-advarsler sendes højst hver halve time. Webhooken gemmes krypteret og fjernes, hvis Discord afviser den 10 gange i træk. Kunden kan også vælge **Backup færdig** og **Backup fejlede**.

**Besked om backups:** når en backup fejler, får ejeren en notifikation på hjemmesiden og i appen og en mail (skabelonen "Backup fejlede" under Mails). Når en backup, kunden selv har startet, er færdig, får kunden en notifikation på hjemmesiden og i appen. Automatiske backups, der lykkes, giver ingen notifikation, så kunderne ikke får en besked hver nat.

## FiveM: database og FXServer

- **Database-opsætning:** ét klik opretter en MySQL-database (inden for serverens databasegrænse), skriver `set mysql_connection_string` i server.cfg og installerer oxmysql, så den starter før de andre resources. Kræver en databaseserver på noden under **Databaser**.
- **FXServer:** viser den anbefalede, valgfri og nyeste Linux-build fra Cfx.re og udskifter mappen `alpine`. Serveren skal være stoppet. Den gamle version beholdes, til den nye er pakket ud.

## Serverindstillinger (Minecraft)

En formular til `server.properties` med forhåndsvisning af MOTD med farvekoder, og upload af serverikon (beskæres til 64×64 PNG). Porte, bind-adresse og RCON-adgangskode kan ikke ændres her, da de styres af panelet.

## Wipe-planlægger (Rust)

Kunden vælger hver uge, hver anden uge eller force wipe (første torsdag i måneden) og et tidspunkt i dansk tid. Ved wipe får spillerne en besked, serveren stopper, kort- og save-filer slettes (og blueprints, hvis valgt), WORLD_SEED får en ny værdi, hvis valgt, og serveren starter igen. Kører hvert minut (`nodexa:rust-wipes`). Nyt seed kræver, at WORLD_SEED kan ændres af kunden under Opstart.

## Kort og voice (Minecraft)

Installerer BlueMap og Simple Voice Chat fra Modrinth til Paper eller Fabric (Fabric får også Fabric API). BlueMap får en ekstra port, så serveren skal have plads til en port mere (**Porte** på serveren), og **Automatisk tildeling af porte** skal være slået til under indstillingerne. Voice chat bruger serverens egen port over UDP, eller sin egen port hvis Geyser er installeret. Efter første start klikker kunden **Sæt porte op**.

## Del log (alle spil)

Uploader serverens log til mclo.gs og giver et link, kunden kan sende til support. Licensnøgler, adgangskoder, tokens og webhooks fjernes først.

## Automatisk backup (alle spil)

En planlagt opgave med navnet "Nodexa: daglig backup", hver dag eller på en fast ugedag. Når serverens backup-plads er brugt, erstattes den ældste backup. Kræver, at serveren har mindst 1 backup i sin pakke. Tidspunktet rettes ved sommertid.
