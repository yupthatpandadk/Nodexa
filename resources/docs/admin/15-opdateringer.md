---
title: Opdateringer og fejl
icon: fa-cloud-download
order: 15
---
## Update Center

**Update Center** viser den version, du kører, og om der er en ny. Klik **Opdatér nu** for at opdatere.

Opdateringen henter den nye version, kører databaseændringerne (`php artisan migrate`), bygger siden og rydder cachen. Hvis noget går galt undervejs, kan du klikke **Repair** for at køre de sidste trin igen.

Hver version har en ændringslog på dansk, så du kan se, hvad der er nyt.

:::info Tag en backup først
Tag en backup af databasen før store opdateringer. Update Center tager ikke selv en database-backup.
:::

## Error Center

**Error Center** samler fejl fra panelet. Kig her, hvis noget ikke virker, fx hvis mails ikke bliver sendt eller en betaling ikke bliver registreret.
