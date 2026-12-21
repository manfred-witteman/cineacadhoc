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
- **De pagina's van films en events** (`programma/`) zijn PHP en halen alles uit de agenda van
  Events. Hun woorden staan in vier talen in `programma/agenda.php`; pas ze alle vier aan.
- **Uitrollen gaat via Plesk** (zie README). Een push naar `main` kan de site direct
  online zetten, dus niet pushen zonder dat het expliciet bij de opdracht hoort.
- **`nieuwsbrief/` is echte PHP met een SQLite-database buiten de webmap.** Daar staan
  adressen van abonnees in; die horen nooit in de repo of in een antwoord. `lib.php`
  en de database zijn afgeschermd, `beheer.php` logt in met een eenmalige mail-link.
- **Het publieke contactadres is `cineacamsterdam@gmail.com`, de mailafzender niet.**
  Op alle pagina’s staat het gmail-adres, maar `NB_FROM_EMAIL` en `NB_ADMIN_EMAIL` in
  `nieuwsbrief/lib.php` blijven `manfred@cineac.amsterdam`. De site mailt via de eigen
  Plesk-server; met een gmail-afzender haalt uitgaande mail SPF en DKIM niet en vraagt het
  DMARC-record van gmail.com om quarantaine, waardoor de bevestigingsmail van de dubbele
  opt-in stil in de spam belandt. Trek die twee dus niet gelijk “voor de consistentie”.
  Het gmail-adres is een tussenstap — zie “Nog te bespreken” onderaan.
- **Op de marktpagina horen geen adressen of telefoonnummers** uit de Google Sheet,
  alleen naam en waar iemand mee komt.
- Lokaal bekijken kan niet met `file://` (de pagina's verwijzen naar `/stijl.css`):
  start `python3 -m http.server 8000` in deze map.

## Nog te bespreken: één adres voor de crew

Het gmail-adres is een tussenstap. De bedoeling is dat alles naar
`crew@cineac.amsterdam` gaat: op het eigen domein, van de crew, niet vastgeklonken aan
één mailbox. Manfred legt dat aan de crew voor. Zolang dat niet rond is blijft het
gmail-adres staan; zet het niet alsnog om zonder dat hij het zegt.

Gaat het door, dan in deze volgorde:

1. In Plesk een echte mailbox `crew@cineac.amsterdam` met wachtwoord, geen doorstuuradres
   zonder mailbox — daarop kan een mailclient niet inloggen. Eerst de mailbox, dan de
   site: anders bouncet elke mail naar het nieuwe adres.
2. De crew zet die mailbox als IMAP-account in hun eigen mailclient. Dan staat het goede
   adres zowel op het lezen als op het antwoorden.
3. `NB_FROM_EMAIL` en `NB_ADMIN_EMAIL` mogen dan mee. Het nieuwe adres zit op het eigen
   domein, dus SPF en DKIM kloppen en de uitzondering hierboven verdwijnt.

Laat je het via Gmail lopen in plaats van via IMAP, dan twee valkuilen: doorsturen naar
Gmail breekt SPF op die laatste stap, waardoor post in de spam kan belanden (zet SRS aan
in Plesk, of laat Gmail de mailbox zelf ophalen), en antwoorden uit Gmail vertrekken met
het gmail-adres in de `From:`, tenzij `crew@cineac.amsterdam` daar onder “Verzenden als”
staat met de SMTP-server van Plesk.

Gecontroleerd op 2026-12-08 tegen de uitgeleverde HTML van www.cineac.amsterdam.
