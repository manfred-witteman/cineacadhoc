# Cineac Amsterdam — website

De live site van www.cineac.amsterdam. Losse HTML-bestanden, geen bouwstap, geen
afhankelijkheden. Lees `README.md` voor de indeling en `DESIGN.md` voor de vormgeving.

## Let op

- **Dit is de enige actuele kopie.** In de ChatGPT-projectmap
  `~/.codex/.chatgpt-projects/g-p-6a9d2e366e908191a4c484d13ae1f4b4/cineac-site`
  staat een oudere Next.js-versie die niet meer online staat. Werk daar niet, en
  beantwoord er geen vragen over de live site mee.
- **Pas elke wijziging in beide talen toe:** `index.html` en `en/index.html`,
  `kerstmarkt/` en `en/winter-market/`. Zelfde structuur, zelfde klassen.
- **Uitrollen gaat via Plesk** (zie README). Een push naar `main` kan de site direct
  online zetten, dus niet pushen zonder dat het expliciet bij de opdracht hoort.
- **`nieuwsbrief/` is echte PHP met een SQLite-database buiten de webmap.** Daar staan
  adressen van abonnees in; die horen nooit in de repo of in een antwoord. `lib.php`
  en de database zijn afgeschermd, `beheer.php` logt in met een eenmalige mail-link.
- **Het publieke contactadres is `Cineacamsterdam@gmail.com`, de mailafzender niet.**
  Op alle pagina’s staat het gmail-adres, maar `NB_FROM_EMAIL` en `NB_ADMIN_EMAIL` in
  `nieuwsbrief/lib.php` blijven `manfred@cineac.amsterdam`. De site mailt via de eigen
  Plesk-server; met een gmail-afzender haalt uitgaande mail SPF en DKIM niet en vraagt het
  DMARC-record van gmail.com om quarantaine, waardoor de bevestigingsmail van de dubbele
  opt-in stil in de spam belandt. Trek die twee dus niet gelijk “voor de consistentie”.
  Het gmail-adres is een tussenstap: de bedoeling is `crew@cineac.amsterdam`, zodra de crew
  het daarmee eens is. Dat adres zit op het eigen domein, dus dan kan de afzender wél mee.
- **Op de marktpagina horen geen adressen of telefoonnummers** uit de Google Sheet,
  alleen naam en waar iemand mee komt.
- Lokaal bekijken kan niet met `file://` (de pagina's verwijzen naar `/stijl.css`):
  start `python3 -m http.server 8000` in deze map.

Gecontroleerd op 2026-12-08 tegen de uitgeleverde HTML van www.cineac.amsterdam.
