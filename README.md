# Cineac Amsterdam – website

De website van de Cineac, Reguliersbreestraat 31, Amsterdam: www.cineac.amsterdam

## Wat staat waar

```
index.html                  Nederlandse voorpagina
en/index.html               Engelse voorpagina
kerstmarkt/index.html       Vintage Winter Market, Nederlands
en/winter-market/index.html Vintage Winter Market, Engels
programma/                  De pagina van elke film en elk event, in vier talen
aanvraag/                   Formulier om de ruimte aan te vragen
404.html                    Eigen foutpagina
stijl.css                   Alle opmaak, gedeeld door alle pagina's
beweging.js                 Alle beweging, gedeeld door alle pagina's
beeld/                      Affiche, favicon en de deelplaatjes (og)
fonts/                      jost.woff2 en mono.woff2 (zie fonts/README.md)
nieuwsbrief/                Aan- en afmelden, beheer
robots.txt, sitemap.xml     Voor zoekmachines
.htaccess                   Adressen van de programmapagina's, 404.html en caching
DESIGN.md                   Waarom de site eruitziet zoals hij eruitziet
```

Losse HTML-bestanden, geen bouwstap, geen afhankelijkheden. De opmaak staat
niet meer in de pagina's zelf maar in `stijl.css`; de beweging in `beweging.js`.
Een pagina wijzigen is dus: de HTML aanpassen, opslaan, verversen. Alleen
`programma/` en `nieuwsbrief/` zijn PHP.

De nieuwsbrief verstuurt hooguit 3 bevestigingsmails per adres per dag en telt 10 aanmeldingen per
internetadres per uur (`NB_PER_ONTVANGER` en `NB_PER_BEZOEKER` in `nieuwsbrief/lib.php`). Events meldt
bezoekers aan vanaf het adres van de server zelf; dat staat in `NB_EIGEN_SERVER` en telt niet mee per
internetadres. **Verhuist Events naar een andere server, pas dat adres dan aan**, anders lopen
aanmeldingen bij drukke kaartverkoop tegen de limiet.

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

Daarna staat de site op `http://localhost:8000`. De pagina van een film of event is
PHP; start daarvoor `php -S localhost:8000`. Bestellen kan vanaf dat adres niet, want
Events neemt alleen bestellingen aan van de echte site.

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

Is het beeld van dat eerstvolgende item een staande poster, dan staat die
helemaal in beeld, in zijn eigen verhouding, met de ladder ernaast. De
verhouding komt uit de agenda van Events, of uit het beeld zelf als Events
haar niet meestuurt. Een liggend beeld houdt de horizontale strook.

In “Uitgelicht” staat vanzelf het eerstvolgende item met een poster: het hele
affiche, de dag groot, de tijden, de zaal en de prijs. Wil je zelf kiezen, zet
dan de naam uit het adres op Events in `data-uitgelicht="…"`, in `index.html`
én in `en/index.html`. Is dat item geweest, dan neemt het eerstvolgende het over.

## De pagina van een film of event

Elke film en elk event heeft een eigen pagina op deze site: `/programma/naam`, met
`/en/programme/naam`, `/sv/programme/naam` en `/ru/programme/naam` ernaast. De naam is
die uit het adres op Events. Er is niets aan te maken of bij te houden: alles komt uit de
agenda van Events, waar je een film of event invoert. Het maakt niet uit of het een film,
een concert, een festival of iets anders is; alleen een paar woorden verschillen.

- `programma/index.php` bouwt de pagina, met de titel, de tekst en het beeld die
  WhatsApp en Google laten zien. De agenda blijft een halve minuut bewaard. Is Events
  even weg, dan blijft het laatste antwoord nog een dag staan.
- `programma/agenda.php` haalt de agenda op en bevat alle woorden in vier talen.
  Ontbreekt een vertaling van een event, dan staat er de tekst zoals die is ingevoerd.
- `programma/pagina.js` doet de trailer en het bestellen. De bestelling gaat rechtstreeks
  naar Events: daar blijven de kaarten, de betaling en de mail. Na het betalen komt de
  bezoeker terug op deze pagina. YouTube en Vimeo laden pas als iemand op spelen drukt.
- Een staande poster staat helemaal in beeld; een liggend beeld wordt een strook.
- De eerste zin van de tekst staat bovenaan, naast de dag, met “Lees verder”. Past de hele
  tekst daar, dan vervalt het blok eronder.
- Regels die met een emoji beginnen (📅 Datum: …) worden een lijst met eigen lijntekens. Welke
  emoji welk teken krijgt staat in `EMOJI_TEKENS` in `programma/agenda.php`; een onbekende
  emoji wordt een rood blokje. Midden in een zin blijft een emoji staan, in grijs.
- Na afloop blijft de pagina bestaan, met “Geweest” in plaats van een knop.

Events laat deze site toe in `public/api/index.php` van de Events-repo
(`HOOFDSITE_ADRESSEN` en `HOOFDSITE_ROUTES`). Zet een wijziging aan beide kanten altijd
eerst op Events live en daarna hier. De stempels (`?v=`) van deze pagina rekent PHP zelf uit.

## Bronnen geschiedenis

- Robert Vickery, ‘Bijvoet and Duiker’, Perspecta 13/14 (1971)
- Rijksmonumentenregister, monument 458911
- Cinema Treasures, Cineac Cinema (theater 11203)
