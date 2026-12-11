(function () {
  'use strict';

  var lijst = document.querySelector('[data-programmaladder]');
  var beeld = document.querySelector('[data-programmabeeld]');
  var beeldImg = document.querySelector('[data-programmabeeld-img]');
  var volgendeTitel = document.querySelector('[data-volgende-titel]');
  if (!lijst) return;

  var agendaUrl = 'https://events.cineac.amsterdam';
  var engels = document.documentElement.lang.toLowerCase().indexOf('en') === 0;
  var taal = engels ? 'en-GB' : 'nl-NL';
  var woorden = engels
    ? {film: 'Film', event: 'Event', loading: 'Loading the programme…', empty: 'No current or upcoming films or events have been announced yet.', error: 'The programme is temporarily unavailable.'}
    : {film: 'Film', event: 'Event', loading: 'Agenda wordt geladen…', empty: 'Er zijn nog geen actuele of toekomstige films of events aangekondigd.', error: 'De agenda is tijdelijk niet bereikbaar.'};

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
      : 'M3 7l2-4h4L7 7h5l2-4h4l-2 4h5v14H3z M7 7l2 14 M13 7l2 14 M19 7l2 14');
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

  function toonVolgende(item) {
    if (!beeld || !beeldImg || !volgendeTitel || !item) return;
    var url = afbeeldingUrl(item);
    if (!url) return;
    var vertaling = item.translations && item.translations[engels ? 'en' : 'nl'];
    volgendeTitel.textContent = vertaling && vertaling.title ? vertaling.title : item.title || '';
    beeldImg.addEventListener('error', function () { beeld.hidden = true; }, {once: true});
    beeldImg.src = url;
    beeld.hidden = false;

    var voorkeur = window.matchMedia('(prefers-reduced-motion: reduce)');
    var frame = 0;
    function tekenParallax() {
      frame = 0;
      if (voorkeur.matches) {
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
    var vertaling = item.translations && item.translations[engels ? 'en' : 'nl'];
    var titel = vertaling && vertaling.title ? vertaling.title : item.title;
    if (!titel) return null;

    var url = isEvent
      ? agendaUrl + '/e/' + encodeURIComponent(item.slug)
      : agendaUrl + '/#film/' + encodeURIComponent(item.slug);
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
      if (!lijst.children.length) status(woorden.empty);
      lijst.setAttribute('aria-busy', 'false');
    })
    .catch(function () {
      status(woorden.error);
      lijst.setAttribute('aria-busy', 'false');
    });
}());
