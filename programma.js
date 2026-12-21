(function () {
  'use strict';

  var lijst = document.querySelector('[data-programmaladder]');
  var beeld = document.querySelector('[data-programmabeeld]');
  var beeldImg = document.querySelector('[data-programmabeeld-img]');
  var beeldLink = document.querySelector('[data-programmabeeld-link]');
  var volgendeTitel = document.querySelector('[data-volgende-titel]');
  if (!lijst) return;

  var agendaUrl = 'https://events.cineac.amsterdam';
  var engels = document.documentElement.lang.toLowerCase().indexOf('en') === 0;
  var taal = engels ? 'en-GB' : 'nl-NL';
  var woorden = engels
    ? {film: 'Film', event: 'Event', loading: 'Loading the programme…', empty: 'No current or upcoming films or events have been announced yet.', error: 'The programme is temporarily unavailable.', tickets: 'Tickets', free: 'Free entry', poster: 'Poster for '}
    : {film: 'Film', event: 'Event', loading: 'Agenda wordt geladen…', empty: 'Er zijn nog geen actuele of toekomstige films of events aangekondigd.', error: 'De agenda is tijdelijk niet bereikbaar.', tickets: 'Kaarten', free: 'Gratis toegang', poster: 'Poster van '};

  function amsterdamNow() {
    var parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Europe/Amsterdam',
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    }).formatToParts(new Date());
    var values = {};
    parts.forEach(function (part) { if (part.type !== 'literal') values[part.type] = part.value; });
    return {date: values.year + '-' + values.month + '-' + values.day, time: values.hour + ':' + values.minute};
  }

  function datumTekst(date) {
    var parts = date.split('-');
    var middagUtc = new Date(Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]), 12));
    return new Intl.DateTimeFormat(taal, {
      timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'
    }).format(middagUtc);
  }

  function isEchtEvent(item) {
    return item && item.kind === 'event' && !item.filmEvent;
  }

  function isKomend(item, nu) {
    if (!item || item.cancelled || !/^\d{4}-\d{2}-\d{2}$/.test(item.date || '') || item.date < nu.date) return false;
    if (item.date === nu.date && item.time && item.time < nu.time && item.ticketMode !== 'walkin') return false;
    return true;
  }

  function datumBereik(screenings) {
    var dates = Array.from(new Set(screenings.map(function (item) { return item.date; }))).sort();
    if (dates.length === 1) return datumTekst(dates[0]) + (screenings[0].time ? ' · ' + screenings[0].time : '');
    var parsed = dates.map(function (date) {
      var parts = date.split('-').map(Number);
      return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    });
    var contiguous = parsed.every(function (date, index) {
      return index === 0 || date.getTime() - parsed[index - 1].getTime() === 86400000;
    });
    if (!contiguous) return dates.map(datumTekst).join(' · ');
    var eerste = parsed[0];
    var laatste = parsed[parsed.length - 1];
    var dag = new Intl.DateTimeFormat(taal, {timeZone: 'UTC', day: 'numeric'}).format(eerste);
    var eind = new Intl.DateTimeFormat(taal, {timeZone: 'UTC', day: 'numeric', month: 'short', year: 'numeric'}).format(laatste);
    var dezelfdeMaand = eerste.getUTCFullYear() === laatste.getUTCFullYear() && eerste.getUTCMonth() === laatste.getUTCMonth();
    return dezelfdeMaand ? dag + '–' + eind : datumTekst(dates[0]) + ' – ' + datumTekst(dates[dates.length - 1]);
  }

  function icoon(soort) {
    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'programma-ladder__icoon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.5');
    svg.setAttribute('stroke-linecap', 'square');
    svg.setAttribute('stroke-linejoin', 'miter');
    svg.setAttribute('aria-hidden', 'true');
    var shape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    shape.setAttribute('d', soort === 'event'
      ? 'M4 6.5h16v14H4z M8 3.5v6 M16 3.5v6 M4 10.5h16 M8 14h2 M14 14h2 M8 17h2'
      : 'M3 4h18v16H3z M7.5 4v16 M16.5 4v16 M3 8h4.5 M3 12h4.5 M3 16h4.5 M16.5 8H21 M16.5 12H21 M16.5 16H21');
    svg.appendChild(shape);
    return svg;
  }

  function afbeeldingUrl(item) {
    var image = item.image;
    if (item.kind === 'event' && !item.filmEvent && item.flyerUrl) return absoluteUrl(item.flyerUrl);
    if (image && image.path) {
      if (image.source === 'tmdb') {
        return agendaUrl + '/api/tmdb/image?path=' + encodeURIComponent(image.path) + '&size=w1280';
      }
      return absoluteUrl(image.path);
    }
    return item.flyerUrl ? absoluteUrl(item.flyerUrl) : '';
  }

  function absoluteUrl(url) {
    if (/^(https?:)?\/\//i.test(url)) return url.indexOf('//') === 0 ? 'https:' + url : url;
    if (/^data:image\//i.test(url)) return url;
    return agendaUrl + '/' + String(url).replace(/^\/+/, '');
  }

  // De verhouding (breedte gedeeld door hoogte) die Events bij een geüpload beeld meestuurt; anders 0.
  function bekendeVerhouding(item) {
    var image = item.image;
    return image && image.path && afbeeldingUrl(item) === absoluteUrl(image.path) ? Number(image.ratio) || 0 : 0;
  }

  /*
   * Een staande poster is een ontwerp op zich: in een brede strook blijft er alleen een stuk van over. Die staat
   * daarom helemaal in beeld, in zijn eigen verhouding, met de ladder ernaast. Een liggend beeld houdt de strook.
   */
  function zetVorm(ratio) {
    var staand = ratio > 0 && ratio <= 1;
    beeld.classList.toggle('is-staand', staand);
    beeld.parentElement.classList.toggle('heeft-poster', staand);
    if (staand) beeld.style.setProperty('--ratio', ratio.toFixed(4));
    beeld.hidden = false;
  }

  // Elke film en elk event heeft een eigen pagina op deze site; zie programma/index.php.
  function itemUrl(item) {
    return (engels ? '/en/programme/' : '/programma/') + encodeURIComponent(item.slug);
  }

  function toonVolgende(item) {
    if (!beeld || !beeldImg || !volgendeTitel || !item) return;
    var url = afbeeldingUrl(item);
    if (!url) return;
    volgendeTitel.textContent = titelVan(item);
    beeldImg.addEventListener('error', function () {
      beeld.hidden = true;
      beeld.parentElement.classList.remove('heeft-poster');
    }, {once: true});
    beeldImg.addEventListener('load', function () { zetVorm(beeldImg.naturalWidth / beeldImg.naturalHeight); }, {once: true});
    beeldImg.src = url;
    if (beeldLink && item.slug) beeldLink.href = itemUrl(item);
    if (bekendeVerhouding(item)) zetVorm(bekendeVerhouding(item));

    var voorkeur = window.matchMedia('(prefers-reduced-motion: reduce)');
    var frame = 0;
    function tekenParallax() {
      frame = 0;
      if (voorkeur.matches || beeld.classList.contains('is-staand')) {
        beeldImg.style.transform = 'none';
        return;
      }
      var rechthoek = beeld.getBoundingClientRect();
      var midden = rechthoek.top + rechthoek.height / 2;
      var voortgang = Math.max(-1, Math.min(1, (midden - window.innerHeight / 2) / (window.innerHeight / 2)));
      beeldImg.style.transform = 'translate3d(0,' + (-voortgang * 12).toFixed(1) + 'px,0) scale(1.08)';
    }
    function planParallax() {
      if (!frame) frame = window.requestAnimationFrame(tekenParallax);
    }
    window.addEventListener('scroll', planParallax, {passive: true});
    window.addEventListener('resize', planParallax);
    if (voorkeur.addEventListener) voorkeur.addEventListener('change', planParallax);
    else if (voorkeur.addListener) voorkeur.addListener(planParallax);
    planParallax();
  }

  function titelVan(item) {
    var vertaling = item.translations && item.translations[engels ? 'en' : 'nl'];
    return vertaling && vertaling.title ? vertaling.title : item.title || '';
  }

  function prijsTekst(item) {
    if (item.ticketMode === 'free' || item.ticketMode === 'walkin') return woorden.free;
    var prijzen = (Array.isArray(item.tiers) ? item.tiers : []).map(function (tier) {
      return parseFloat(String(tier.price).replace(',', '.'));
    }).filter(function (prijs) { return prijs > 0; }).sort(function (a, b) { return a - b; });
    if (item.ticketMode !== 'paid' || !prijzen.length) return '';
    var euro = function (prijs) {
      return new Intl.NumberFormat(taal, {style: 'currency', currency: 'EUR', minimumFractionDigits: prijs % 1 ? 2 : 0}).format(prijs);
    };
    var laagste = prijzen[0], hoogste = prijzen[prijzen.length - 1];
    return laagste === hoogste ? euro(laagste) : euro(laagste) + ' – ' + euro(hoogste);
  }

  function element(soort, klasse, tekst) {
    var el = document.createElement(soort);
    if (klasse) el.className = klasse;
    el.textContent = tekst;
    return el;
  }

  /* In de schijnwerpers: één film of event met zijn hele poster, de dag groot en de tijden eronder. */
  function toonUitgelicht(komend) {
    var blok = document.querySelector('[data-uitgelicht]');
    if (!blok) return;
    var gekozen = blok.getAttribute('data-uitgelicht');
    var metBeeld = komend.filter(function (item) { return item.slug && afbeeldingUrl(item); });
    var item = metBeeld.filter(function (kandidaat) { return kandidaat.slug === gekozen; })[0] || metBeeld[0];
    if (!item) return;
    var momenten = komend.filter(function (moment) { return moment.slug === item.slug; });
    var deel = function (naam) { return blok.querySelector('[data-uitgelicht-' + naam + ']'); };
    var datum = function (date, opties) {
      var delen = date.split('-').map(Number);
      return new Intl.DateTimeFormat(taal, Object.assign({timeZone: 'UTC'}, opties)).format(new Date(Date.UTC(delen[0], delen[1] - 1, delen[2], 12)));
    };

    var affiche = deel('affiche');
    affiche.addEventListener('error', function () { blok.hidden = true; }, {once: true});
    affiche.alt = woorden.poster + titelVan(item);
    affiche.src = afbeeldingUrl(item);
    if (bekendeVerhouding(item)) affiche.style.aspectRatio = String(bekendeVerhouding(item));

    // De dagen groot, zolang ze in één maand vallen; anders alleen de eerste.
    var dagen = Array.from(new Set(momenten.map(function (moment) { return moment.date; })));
    var zelfdeMaand = dagen.filter(function (date) { return date.slice(0, 7) === dagen[0].slice(0, 7); }).slice(0, 4);
    deel('dagen').replaceChildren();
    zelfdeMaand.forEach(function (date, index) {
      if (index) deel('dagen').appendChild(element('i', 'dag__punt', '·'));
      deel('dagen').appendChild(element('span', 'dag', String(Number(date.slice(8)))));
    });
    deel('dagen').appendChild(element('span', 'maand', datum(dagen[0], {month: 'long', year: 'numeric'})));

    deel('titel').textContent = titelVan(item);
    // De maat van de titel volgt het langste woord, zodat er nooit een woord doormidden hoeft.
    deel('titel').style.setProperty('--woord', String(Math.max.apply(null, titelVan(item).split(/[\s-]+/).map(function (woord) { return woord.length; }))));
    deel('tekst').textContent = String(item.subtitle || '').trim();
    deel('tekst').hidden = !deel('tekst').textContent;

    var regels = momenten.slice(0, 6).map(function (moment) {
      return [datum(moment.date, {weekday: 'long', day: 'numeric', month: 'long'}), (moment.time || '').replace(':', '.')];
    });
    if (item.venue || item.address) regels.push([item.venue || item.address, item.venue ? item.address || '' : '']);
    if (prijsTekst(item)) regels.push([woorden.tickets, prijsTekst(item)]);
    deel('tijden').replaceChildren.apply(deel('tijden'), regels.map(function (regel) {
      var li = document.createElement('li');
      li.appendChild(element('span', '', regel[0]));
      li.appendChild(element('span', '', regel[1]));
      return li;
    }));

    blok.href = itemUrl(item);
    blok.hidden = false;
  }

  function status(tekst) {
    lijst.replaceChildren();
    var regel = document.createElement('li');
    regel.className = 'programma-ladder__status';
    regel.setAttribute('role', 'status');
    regel.textContent = tekst;
    lijst.appendChild(regel);
  }

  function maakRegel(item, nu, voorstellingen) {
    if (!item || !item.slug) return null;
    var isEvent = isEchtEvent(item);
    var komendeVoorstellingen = (voorstellingen || [item]).filter(function (screening) { return isKomend(screening, nu); });
    if (!komendeVoorstellingen.length) return null;
    item = komendeVoorstellingen[0];

    isEvent = isEchtEvent(item);
    var titel = titelVan(item);
    if (!titel) return null;

    var url = itemUrl(item);
    var li = document.createElement('li');
    li.className = 'programma-ladder__item';
    var link = document.createElement('a');
    link.className = 'programma-ladder__link';
    link.href = url;
    var soort = isEvent ? woorden.event : woorden.film;
    var datumLabel = datumBereik(komendeVoorstellingen);
    link.setAttribute('aria-label', soort + ': ' + titel + ', ' + datumLabel);

    link.appendChild(icoon(isEvent ? 'event' : 'film'));
    var inhoud = document.createElement('span');
    inhoud.className = 'programma-ladder__inhoud';
    var datum = document.createElement('span');
    datum.className = 'programma-ladder__datum';
    datum.textContent = datumLabel;
    var label = document.createElement('span');
    label.className = 'programma-ladder__soort';
    label.textContent = soort;
    var naam = document.createElement('strong');
    naam.className = 'programma-ladder__naam';
    naam.textContent = titel;
    var ondertitel = String(item.subtitle || '').trim();
    inhoud.appendChild(datum);
    inhoud.appendChild(label);
    inhoud.appendChild(naam);
    if (ondertitel) {
      var subtitle = document.createElement('span');
      subtitle.className = 'programma-ladder__subtitle';
      subtitle.textContent = ondertitel;
      inhoud.appendChild(subtitle);
    }
    var plek = [item.venue, item.address].filter(Boolean).join(' · ');
    if (plek) {
      var plaats = document.createElement('span');
      plaats.className = 'programma-ladder__plek';
      plaats.textContent = plek;
      inhoud.appendChild(plaats);
    }
    link.appendChild(inhoud);
    li.appendChild(link);
    return li;
  }

  fetch(agendaUrl + '/api/schedule', {cache: 'no-store'})
    .then(function (response) {
      if (!response.ok) throw new Error('Agenda ophalen mislukt');
      return response.json();
    })
    .then(function (data) {
      var nu = amsterdamNow();
      var items = (Array.isArray(data.screenings) ? data.screenings : [])
        .slice()
        .sort(function (a, b) {
          return (a.date || '').localeCompare(b.date || '') || (a.time || '').localeCompare(b.time || '');
        });
      lijst.replaceChildren();
      var groepen = new Map();
      var losseItems = [];
      items.forEach(function (item) {
        if (!isEchtEvent(item) || !item.slug) {
          losseItems.push({item: item, voorstellingen: [item]});
          return;
        }
        if (!groepen.has(item.slug)) groepen.set(item.slug, {item: item, voorstellingen: []});
        groepen.get(item.slug).voorstellingen.push(item);
      });
      groepen.forEach(function (groep) { losseItems.push(groep); });
      losseItems = losseItems.map(function (groep) {
        groep.komend = groep.voorstellingen.filter(function (item) { return isKomend(item, nu); });
        return groep;
      }).filter(function (groep) { return groep.komend.length; });
      losseItems.sort(function (a, b) {
        return (a.komend[0].date || '').localeCompare(b.komend[0].date || '') || (a.komend[0].time || '').localeCompare(b.komend[0].time || '');
      });
      var eerstvolgende = null;
      losseItems.forEach(function (groep) {
        var regel = maakRegel(groep.item, nu, groep.komend);
        if (regel) {
          if (!eerstvolgende) eerstvolgende = groep.komend[0];
          lijst.appendChild(regel);
        }
      });
      toonVolgende(eerstvolgende);
      toonUitgelicht(items.filter(function (item) { return isKomend(item, nu); }));
      if (!lijst.children.length) status(woorden.empty);
      lijst.setAttribute('aria-busy', 'false');
    })
    .catch(function () {
      status(woorden.error);
      lijst.setAttribute('aria-busy', 'false');
    });
}());
