# Cineac Amsterdam – website

De website van de Cineac, Reguliersbreestraat 31, Amsterdam: www.cineac.amsterdam

## Wat staat waar

```
index.html        Nederlandse pagina
en/index.html     Engelse pagina
fonts/            Plek voor jost.woff2 (zie fonts/README.md)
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

## Programma bijwerken

Het programma staat in beide bestanden in de sectie `id="programma"`.
Elk evenement is een `<article>` met een datum (`<time>`) en een beschrijving.
Zet evenementen op volgorde van datum en haal voorbije evenementen weg.

## Bronnen geschiedenis

- Robert Vickery, ‘Bijvoet and Duiker’, Perspecta 13/14 (1971)
- Rijksmonumentenregister, monument 458911
- Cinema Treasures, Cineac Cinema (theater 11203)
