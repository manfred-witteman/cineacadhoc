# Cineac Amsterdam – website

De website van de Cineac, Reguliersbreestraat 31, Amsterdam: www.cineac.amsterdam

## Wat staat waar

```
index.html                  Nederlandse pagina
en/index.html               Engelse pagina
kerstmarkt/index.html       Vintage Winter Market, Nederlands
en/winter-market/index.html Vintage Winter Market, Engels
beeld/                      Afbeeldingen, nu het affiche van de markt
fonts/                      Plek voor jost.woff2 (zie fonts/README.md)
nieuwsbrief/                Aan- en afmelden, beheer
```

Alles staat in losse HTML-bestanden, zonder bouwstap of afhankelijkheden.
Stijl en tekst staan in hetzelfde bestand. Pas bij een wijziging altijd
beide talen aan.

## Online zetten (Plesk)

De inhoud van deze map hoort in `httpdocs` van cineac.amsterdam.

- **Met de hand:** Plesk → Websites & Domains → cineac.amsterdam → Bestandsbeheer
  → upload de bestanden naar `httpdocs`, met dezelfde mappenstructuur.
- **Met Git:** Plesk → Websites & Domains → cineac.amsterdam → Git → koppel deze
  repository en kies `httpdocs` als deploymentpad. Plesk zet de site dan bij elke
  push automatisch online.

## De pagina van de wintermarkt

`kerstmarkt/` en `en/winter-market/` horen bij elkaar; pas ze samen aan. Ze
lenen het posterpalet van films.cineac.amsterdam — rood `#C9402A`, geel
`#F2B93F`, blauwgroen `#4F9C93` op crème — en zetten dat op het zwart van de
rest van de site: een rode kaart met schuine banden, schuine crèmelabels met
rode slagschaduw, en gele knoppen.

De lijst met kramen komt uit de Google Sheet van de markt. **Daar staan ook
mailadressen en telefoonnummers in; die horen niet op de site.** Op de pagina
staan alleen de naam en waar iemand mee komt. Twaalf kramen waren bevestigd
toen de pagina werd gemaakt; drie regels in de sheet waren nog niet rond en
staan er niet op. Komt er een kraam bij, pas dan de lijst in beide talen aan
en ook de zin "Twaalf kramen staan vast" / "Twelve stalls are confirmed".

Welke verkoper op welke dag staat, stond nog niet in de sheet. Daarom noemt de
pagina geen dagindeling per kraam.

## Programma bijwerken

Het programma staat in beide bestanden in de sectie `id="programma"`.
Elk evenement is een `<article>` met een datum (`<time>`) en een beschrijving.
Zet evenementen op volgorde van datum en haal voorbije evenementen weg.
Heeft een evenement een eigen pagina, zet er dan een `<p class="meer">` met
een link naar toe, zoals bij de wintermarkt.

## Bronnen geschiedenis

- Robert Vickery, ‘Bijvoet and Duiker’, Perspecta 13/14 (1971)
- Rijksmonumentenregister, monument 458911
- Cinema Treasures, Cineac Cinema (theater 11203)
