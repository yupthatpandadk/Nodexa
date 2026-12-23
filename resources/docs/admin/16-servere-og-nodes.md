---
title: Servere og nodes
icon: fa-server
order: 16
---
## Nodes

En node er en maskine, der kører **Nodexa Engine** og dermed gameserverne. Under **Nodes** tilføjer du nodes, sætter RAM og disk, og tildeler IP-adresser og porte. Under **Locations** grupperer du nodes, fx efter datacenter.

Nodexa Engine kan opdateres fra panelet. Den er kompatibel med eggs og servere fra Pterodactyl.

## Nests og eggs

Et egg beskriver et spil: hvordan det installeres og startes. Eggs ligger i nests. Du kan importere eggs fra Pterodactyl-fællesskabet.

## Servere

Under **Servers** kan du oprette, rette, suspendere, flytte og slette servere. Servere, der bliver købt i butikken, oprettes automatisk. Kunden får en "Server klar"-mail.

## VPS

VPS'er leveres via **Proxmox VE** eller **Flax VPS Reseller**. Kunden får en mail med loginoplysninger og styrer VPS'en fra kundeområdet under **Services → VPS'er**.

## Interne IP'er (BungeeCord og Velocity)

Kunder med en proxy (BungeeCord, Waterfall eller Velocity) skal bruge den interne adresse på deres andre servere på samme node. Den vises i kundeområdet på serverens side, med en færdig `[servers]`-blok til velocity.toml, og under **Netværk** i serverpanelet.

Panelet finder adressen sådan:

- Har allokeringen en privat IP (10.x, 172.16–31.x eller 192.168.x), bruges den.
- Har du skrevet en intern IP for noden under **Servere & drift → Interne IP'er**, bruges den.
- Lytter allokeringen på 0.0.0.0, bruges Docker-gatewayen 172.18.0.1.
- Ellers vises ingen intern adresse.

Under **Interne IP'er** kan du skjule de interne adresser for alle kunder eller for enkelte nodes. Siden viser, hvad kunderne ser for hver node.

### Porte på en offentlig IP

Er en nodes porte bundet direkte til en offentlig IP (fx 195.201.104.234), har serverne ingen intern adresse, og kunderne ser den offentlige adresse med "samme som offentlig". Under **Porte på en offentlig IP** flytter **Flyt til 0.0.0.0** alle nodens offentlige porte til 0.0.0.0 og gemmer den offentlige IP som alias. Kunder og spillere bruger samme adresse som før, og hver server får 172.18.0.1:port som intern adresse fra næste start. Findes samme port på flere offentlige IP'er, stopper den og viser hvilke.
