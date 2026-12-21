# Cineac — ontwerpdossier

Dit bestand legt vast waarom de site is zoals hij is, zodat een latere wijziging
niet per ongeluk het idee sloopt. Code staat in `stijl.css` en `beweging.js`.

## Opdracht

- **Wie:** de Cineac, Reguliersbreestraat 31, Amsterdam. Het actualiteitentheater
  van Jan Duiker uit 1934, tegenover Tuschinski, nu een filmzaal met vijftig
  stoelen en een repetitieruimte.
- **Voor wie:** de buurt, filmmakers en distributeurs, en mensen die de ruimte
  willen gebruiken.
- **Wat de site moet doen:** laten zien dat de zaal weer opengaat, het programma
  tonen, en drie soorten mensen laten mailen.
- **Talen:** Nederlands en Engels, altijd samen aanpassen.
- **Randvoorwaarde:** losse HTML-bestanden, geen bouwstap, geen afhankelijkheden.
  `stijl.css` en `beweging.js` zijn alles. Dat is een eis van het project, geen
  tekort: de site moet over tien jaar nog met de hand te wijzigen zijn.

## Drie concepten

**A — De rol.** De site is één doorlopende strook film. De marges zijn de
filmrand met perforaties en randbedrukking, elke sectie is een beeld, en een
teller zegt welk beeld er loopt. Twee tonen: een gefilmd beeld is zwart, een
titelkaart is wit. *Anker:* de Cineac was een actualiteitentheater waar hetzelfde
programma van vijftig minuten van tien uur tot middernacht doorliep.
Origineel 4 · past 5 · maakbaar 5 · overdraagbaar 2.

**B — Doorlopend.** De scrollpositie is de tijd van de dag, van 10:00 tot 24:00,
en de site laat zien wat er op dat uur zou lopen. *Anker:* dezelfde lus.
Origineel 4 · past 4 · maakbaar 3 · overdraagbaar 2. Afgevallen: het programma
begint pas in 2027, dus de klok zou nu niets echts te zeggen hebben.

**C — Zilver en glas.** Gebouwd uit Duikers materialen, met een schuin raster
naar de diagonaal gelegde zaal. *Anker:* de schuine zaal in een vierkante kavel.
Origineel 3 · past 4 · maakbaar 3 · overdraagbaar 3. Afgevallen: een schuin
raster vecht met leesbaarheid en met de telefoon.

**Gekozen: A.** Het leunt op het ene feit dat deze bioscoop anders maakt dan elke
andere, het rekt zonder moeite uit over alle pagina's, en het houdt stand op een
telefoon.

## Conceptkaart

```
Idee:        de site is de rol film die nooit stopte: één strook, beeld na beeld
Metafoor:    35mm-film — perforaties, randbedrukking, beeldnummers, de sluiter
Signatuur:   de sluiter tussen pagina's: twee bladen die dichtvallen en opengaan
Emotie:      een donkere straat waar het rode neon net aanknipt
Bewegingswerkwoord: doorvoeren — alles schuift één beeld op, nooit een fade
Screenshot:  het lichtbord dat aanknipt, wit neon op zwart, titel eronder
```

## Kunstrichting

**Palet.** Twee tonen en één kleur. Het accent is omkering; de enige kleur is
het licht van het bord zelf.

| rol | waarde | waar |
|---|---|---|
| poort (grond, gefilmd beeld) | `#080808` | secties met `data-tone="gate"` |
| kaart (grond, titelkaart) | `#f1f1ef` | secties met `data-tone="card"` |
| inkt op poort | `#f4f4f2` | |
| inkt op kaart | `#0a0a0a` | |
| gedempt | `#9a9a9a` / `#5d5d5d` | bijtekst |
| lijn | inkt op 18–20% | scheidingen |

| neon (de letters) | `#ff2a10` | `--neon` |
| neon-licht (de lijnen) | `#fdf8f0` | `--neon-licht` |

De letters van de Cineac zijn in het echt rood neon, op het dak en op het
staande bord; op de nachtfoto branden de staven van het frame, de band onder de
letters en de luifel wit. Zo staat het er nu ook. Buiten het bord komt die rode
nergens voor: geen rode knoppen, geen rode links. Het enige andere gekleurde
vlak op de site is het affiche van de markt, en dat is een echt ding.

Wil je het bord toch eenkleurig, zet dan `--neon` op `#fdf8f0` en niets anders.

**Letter.** Futura, de letter van het gebouw en van de affiches uit de jaren
dertig; staat op Macs en iPhones. Elders Jost (SIL OFL), in `fonts/jost.woff2`.
Fragment Mono in `fonts/mono.woff2`, alleen klein en functioneel: beeldnummers,
randbedrukking, labels, tijden. Display staat in kapitaal met negatieve letter-
spatiëring per maat (`-0.022em` normaal, `-0.032em` mega). Broodtekst 17px /1.6.

**Raster en ritme.** Twaalf kolommen binnen `--frame` (max 1160px), één kolom
onder 760px. De uitlijnregel: display-type hangt een fractie buiten de kolom
(`margin-left: -0.02em`) zodat de letterrand optisch klopt. Het sectieritme
wisselt — strak, normaal, ruim — zodat de rol niet metronoomt.

**Vorm.** Radius 0, overal. Film heeft geen ronde hoeken. De enige rondingen
zijn de perforaties en de luifel in de tekening.

**Beweging.** Eén easefamilie: `cubic-bezier(0.16, 1, 0.3, 1)` voor alles wat
aankomt, `cubic-bezier(0.62, 0, 0.2, 1)` voor de sluiter, die hard moet vallen.
Doorvoeren betekent: labels schuiven één beeld omhoog, regels komen onder hun
eigen rand vandaan, niets fade't zonder te bewegen. Grote dingen gaan langzamer
dan kleine. Stagger 75ms.

**Stilstand.** Het bord blijft ademen als niemand iets doet: de halo van de
neonbuizen zwelt over 7 tot 11 seconden, elke buis op zijn eigen tempo. Dat is
de rustbeweging van het concept, niet een decoratieve wiebel. Uit bij
`prefers-reduced-motion` en buiten beeld.

## Compositieplan

```
01 poort      [ lichtbord, breed en gecentreerd           ]   zwart
              [ TITEL groot        |  intro + knop         ]
02 programma  [ kop + film- en eventladder                  ]   wit  ← omkering
03 doorlopend [ kop 1-7              |  beloften 8-12       ]   zwart
              [ rol: 17 beeldjes van 10:00 tot 24:00        ]
04 uitgelicht [ affiche 5fr | datum groot + tijden 7fr      ]   wit
              [ gekozen aankondiging + nieuwsbrief          ]
05 pand       [ kop 1-6              |  plattegrond 7-12    ]   zwart
              [ feiten 2col ] [ jaartallen als lijst        ]
06 meedoen    [ drie wegen naast elkaar, als drie beelden   ]   wit
07 voet       [ CINEAC, zo groot als de regel toelaat       ]   zwart
```

De pagina van een film of event (`programma/`) volgt hetzelfde ritme:

```
01 film       [ poster, heel | TITEL, dag groot, kaarten  ]   zwart
02 over       [ kop          | tekst ] [ trailer ]            wit
03 voet
```

Het affiche staat daar in kleur, net als op de marktpagina: het is er de hoofdzaak.
Het bestelformulier is een witte kaart op het zwart, onder de dag waar het bij hoort.

**Tekens.** Geen emoji's: praktische regels krijgen een lijnteken in neonrood, op een raster
van 24, lijn 1,5, rechte uiteinden, zoals de tekens in het programma. Ze staan in `TEKENS`
in `programma/agenda.php`.

Elke sectiegrens krijgt een `.kier`: de sprocketband tussen twee beelden.

## Telefoon (390px)

De filmrand in de marge verdwijnt onder 900px — daar is geen marge. In plaats
daarvan leest de rol van boven naar onder: de sprocketband tussen de beelden
blijft, en de teller verhuist naar de kop, zodat je nog steeds ziet welk beeld
je bekijkt. Het lichtbord loopt iets buiten de kolom zodat het groot blijft.
Alle twaalf-kolomsrasters worden één kolom, de drie wegen worden een lijst.

## Wat hier bewust niet staat

- Geen loader op een koud bezoek: het aanknippen van het bord is de entree. De
  sluiter loopt alleen tussen pagina's, waar hij echt iets overbrugt.
- Geen verzonnen programma. Wat nog niet vaststaat krijgt een leeg beeld met de
  reden erbij, geen placeholder-film.
- Geen cursor-vervanging, geen horizontale galerij, geen drie gelijke kaarten.
