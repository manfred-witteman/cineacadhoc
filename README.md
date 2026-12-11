# Cineac Amsterdam – website

De website van de Cineac, Reguliersbreestraat 31, Amsterdam: www.cineac.amsterdam

## Wat staat waar

```
index.html                  Nederlandse voorpagina
en/index.html               Engelse voorpagina
kerstmarkt/index.html       Vintage Winter Market, Nederlands
en/winter-market/index.html Vintage Winter Market, Engels
aanvraag/                   Formulier om de ruimte aan te vragen
404.html                    Eigen foutpagina
stijl.css                   Alle opmaak, gedeeld door alle pagina's
beweging.js                 Alle beweging, gedeeld door alle pagina's
beeld/                      Affiche, favicon en de deelplaatjes (og)
fonts/                      jost.woff2 en mono.woff2 (zie fonts/README.md)
nieuwsbrief/                Aan- en afmelden, beheer
robots.txt, sitemap.xml     Voor zoekmachines
.htaccess                   Wijst 404.html aan en zet caching voor fonts
DESIGN.md                   Waarom de site eruitziet zoals hij eruitziet
```

Losse HTML-bestanden, geen bouwstap, geen afhankelijkheden. De opmaak staat
niet meer in de pagina's zelf maar in `stijl.css`; de beweging in `beweging.js`.
Een pagina wijzigen is dus: de HTML aanpassen, opslaan, verversen.

**Pas bij elke wijziging beide talen aan.** De Nederlandse en Engelse pagina's
hebben dezelfde structuur en dezelfde klassen; alleen de tekst verschilt.

## Hoe de site in elkaar zit

Lees `DESIGN.md` voordat je aan de opmaak begint. Kort:

- De site is één doorlopende rol film. Elke sectie is een **beeld** en heeft
  `data-tone="gate"` (zwart) of `data-tone="card"` (wit). `beweging.js` leest
  die toon en zet hem op `<html data-chrome>`, zodat de vaste kop meekleurt.
  Zet je er een sectie bij, geef hem dan een `data-tone` en pas de teller in
  de rand en in de kop aan (`van 07`, `<i>07</i>`).
- Twee tonen, één kleur: het neon van het lichtbord. Dat staat in `--neon`
  (`#ff2a10`, want de letters op het dak zijn in het echt rood). De witte
  lichtlijnen staan in `--neon-licht`.
- `data-toon="op|regel|regels|veeg"` laat iets tevoorschijn komen zodra het in
  beeld schuift. Bij `regels` zet je elke regel in een eigen `<span>`, zodat je
  zelf bepaalt waar een kop afbreekt.
- Wil de bezoeker minder beweging, dan zet `beweging.js` geen `.beweegt` op
  `<html>` en staat alles meteen stil en zichtbaar. Test dat ook.

## Lokaal bekijken

De pagina's verwijzen naar `/stijl.css` en `/beweging.js`, dus openen met
`file://` werkt niet. Start een server in deze map:

```bash
python3 -m http.server 8000
```

Daarna staat de site op `http://localhost:8000`.

## Online zetten (Plesk)

De inhoud van deze map hoort in `httpdocs` van cineac.amsterdam.

- **Met de hand:** Plesk → Websites & Domains → cineac.amsterdam → Bestandsbeheer
  → upload de bestanden naar `httpdocs`, met dezelfde mappenstructuur.
- **Met Git:** Plesk → Websites & Domains → cineac.amsterdam → Git → koppel deze
  repository en kies `httpdocs` als deploymentpad. Plesk zet de site dan bij elke
  push automatisch online.

## De pagina van de wintermarkt

`kerstmarkt/` en `en/winter-market/` horen bij elkaar; pas ze samen aan.

De lijst met kramen komt uit de Google Sheet van de markt. **Daar staan ook
mailadressen en telefoonnummers in; die horen niet op de site.** Op de pagina
staan alleen de naam en waar iemand mee komt. Twaalf kramen waren bevestigd
toen de pagina werd gemaakt; drie regels in de sheet waren nog niet rond en
staan er niet op. Komt er een kraam bij, pas dan de lijst in beide talen aan,
hernummer de `kramen__no`'s, en pas ook de kop ("Twaalf kramen" / "Twelve
stalls") en de zin eronder aan.

Welke verkoper op welke dag staat, stond nog niet in de sheet. Daarom noemt de
pagina geen dagindeling per kraam.

Het affiche is het enige gekleurde vlak op de site. Op de voorpagina staat het
grijs en komt de kleur terug als je eroverheen gaat; op de marktpagina zelf
staat het gewoon in kleur, want daar is het de hoofdzaak.

## Programma op de voorpagina

De datumgesorteerde ladder vervangt het vroegere beeld “Amsterdam is
aangeharkt” en staat bovenaan, vlak na het lichtbord. Boven de ladder staat een
horizontale uitsnede van het eerstvolgende item; de subtiele parallax stopt bij
de voorkeur voor minder beweging. Beide taalpagina's vullen
de ladder automatisch met gepubliceerde films en events vanaf vandaag uit de
publieke agenda van Events. Geannuleerde en voorbije voorstellingen komen er
niet in. Een optionele ondertitel verschijnt onder de titel. Nieuwe films en
events verschijnen vanzelf, met de Nederlandse of Engelse titel als die
vertaling beschikbaar is. Meerdaagse events zonder filmvink worden één keer
getoond met een datumbereik en het event-icoon; filmevents houden hun film-icoon
en afzonderlijke voorstellingsregels.

De uitgelichte aankondiging blijft een handmatig gekozen uitzondering in de
sectie “Uitgelicht”. Pas die aankondiging in `index.html` en `en/index.html`
samen aan.

## Bronnen geschiedenis

- Robert Vickery, ‘Bijvoet and Duiker’, Perspecta 13/14 (1971)
- Rijksmonumentenregister, monument 458911
- Cinema Treasures, Cineac Cinema (theater 11203)
