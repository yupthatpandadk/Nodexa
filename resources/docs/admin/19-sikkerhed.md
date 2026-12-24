---
title: Sikkerhed
icon: fa-shield
order: 19
---
## Det gør panelet selv

- **Login:** højst 10 forsøg i minuttet pr. IP, og efter 10 forkerte adgangskoder på samme konto (fra alle IP'er tilsammen) låses kontoen i 15 minutter. Det gælder både hjemmesiden og appen. Svartiden er den samme, uanset om kontoen findes, så man ikke kan gætte brugernavne.
- **reCAPTCHA** på login, oprettelse og glemt adgangskode.
- **Sikkerheds-headers:** siden kan ikke vises i en ramme på andre sider (clickjacking), browseren tvinges til HTTPS (HSTS), og andre sider får kun domænet at vide, aldrig hele adresser.
- **Krypterede data:** webhooks, betalingsnøgler og adgangskoder er krypteret i databasen.
- **Betalinger:** Stripe-beskeder godkendes kun med en gyldig signatur, der højst er 5 minutter gammel.
- **Webhooks fra kunder** kan ikke pege på interne adresser i jeres netværk.
- **SSH-nøgler** tjekkes for længde og type, før de læses.

## Det skal du selv gøre

1. **Kræv 2FA for admins** under Indstillinger. En stjålet adgangskode er nok til at komme ind uden.
2. **Cloudflare foran nordicnode.org** (orange sky): skjuler serverens IP og stopper de fleste angreb.
3. **Firewall:** åbn kun 22, 80, 443, 8080, 2022 og spillernes porte.
4. **Hold panelet opdateret** under Opdateringer, og slå Dependabot-advarsler til på GitHub.
5. **APP_DEBUG=false** i .env på den rigtige server. Med fejlsider slået til kan fejl vise hemmelige værdier.
6. **Skift adgangskoder**, hvis de har været vist i et skærmbillede eller en chat.
