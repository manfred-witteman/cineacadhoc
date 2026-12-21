/*
 * De pagina van een film of event: de vorm van het beeld, de trailer en het bestellen van kaarten.
 * De tekst en de momenten staan al in de pagina (index.php). Bestellen en betalen gaat via Events.
 */
(function () {
  'use strict';

  var bron = document.getElementById('film-gegevens');
  if (!bron) return;
  var film = JSON.parse(bron.textContent);
  var w = film.w;

  function vul(tekst, waarde) { return String(tekst).replace(/\{[nx]\}/, function () { return waarde; }); }
  function maak(soort, klasse, tekst) {
    var el = document.createElement(soort);
    if (klasse) el.className = klasse;
    if (tekst !== undefined) el.textContent = tekst;
    return el;
  }
  function vraag(pad, opties) {
    return fetch(film.events + pad, opties || {cache: 'no-store'}).then(function (antwoord) {
      // Een antwoord dat niet te lezen is, telt altijd als fout, ook met status 200.
      return antwoord.json().catch(function () { return null; }).then(function (data) {
        if (antwoord.ok && data) return data;
        var fout = new Error(w['fout' + antwoord.status] || w.fout);
        // Events antwoordt in het Nederlands en weet vaak precies wat er mis is.
        if (film.taal === 'nl-NL' && data && data.error) fout.message = data.error;
        throw fout;
      });
    }, function () { throw new Error(w.fout); });
  }

  /* ---- Het beeld: een staande poster helemaal in beeld, een liggend beeld als strook ---- */
  var beeld = document.querySelector('[data-film-beeld]');
  if (beeld) {
    var sectie = document.querySelector('[data-film]');
    var meet = function () {
      if (!beeld.naturalWidth) return;
      var ratio = beeld.naturalWidth / beeld.naturalHeight;
      sectie.classList.toggle('is-staand', ratio <= 1);
      sectie.classList.toggle('is-liggend', ratio > 1);
      beeld.parentElement.style.setProperty('--ratio', ratio.toFixed(4));
    };
    var weg = function () {
      beeld.parentElement.remove();
      sectie.classList.remove('is-staand', 'is-liggend');
      sectie.classList.add('is-leeg');
    };
    if (beeld.complete && beeld.getAttribute('src')) { if (beeld.naturalWidth) meet(); else weg(); }
    else {
      if (!beeld.dataset.ratio) beeld.addEventListener('load', meet, {once: true});
      beeld.addEventListener('error', weg, {once: true});
    }
  }

  /* ---- De trailer: pas iets van YouTube of Vimeo laden als iemand op spelen drukt ---- */
  var trailer = document.querySelector('[data-trailer]');
  function toonTrailer(wat) {
    var doek = trailer.querySelector('[data-doek]');
    if (wat.video) {
      var video = maak('video');
      video.controls = true;
      video.playsInline = true;
      video.preload = wat.poster ? 'none' : 'metadata';
      if (wat.poster) video.poster = wat.poster;
      video.setAttribute('aria-label', vul(w.trailer, film.titel));
      video.src = wat.video;
      doek.replaceChildren(video);
    } else {
      var knop = maak('button', 'over__speel');
      knop.type = 'button';
      knop.appendChild(maak('span', 'over__driehoek'));
      knop.appendChild(maak('span', '', w.speel));
      knop.addEventListener('click', function () {
        var kader = maak('iframe');
        kader.src = wat.embed;
        kader.title = vul(w.trailer, film.titel);
        kader.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        kader.allowFullscreen = true;
        kader.referrerPolicy = 'strict-origin-when-cross-origin';
        doek.replaceChildren(kader);
        kader.focus();
      });
      doek.replaceChildren(knop);
    }
    trailer.hidden = false;
  }
  function spelerVan(url) {
    var youtube = /^https:\/\/www\.youtube\.com\/watch\?v=([A-Za-z0-9_-]{11})$/.exec(url || '');
    return youtube ? {embed: 'https://www.youtube-nocookie.com/embed/' + youtube[1] + '?rel=0&autoplay=1'} : null;
  }
  if (trailer) {
    if (trailer.dataset.trailer) toonTrailer(JSON.parse(trailer.dataset.trailer));
    else if (trailer.dataset.zoek) {
      var leeg = function () { var over = document.querySelector('[data-alleen-trailer]'); if (over) over.remove(); };
      vraag(trailer.dataset.zoek).then(function (data) {
        var speler = spelerVan(data.trailerUrl);
        if (speler) toonTrailer(speler); else leeg();
      }).catch(leeg);
    }
  }

  /* ---- Bestellen ---- */
  var form = document.querySelector('[data-bestelling]');
  var knoppen = [].slice.call(document.querySelectorAll('[data-bestel]'));
  var keuze = null; // {id, soort, soorten, versie}

  function deel(naam) { return form.querySelector('[data-' + naam + ']'); }
  function euro(bedrag) {
    return new Intl.NumberFormat(film.taal, {style: 'currency', currency: 'EUR', minimumFractionDigits: bedrag % 1 ? 2 : 0}).format(bedrag);
  }
  function prijs(soort) {
    var p = parseFloat(String(soort.price || '').replace(',', '.'));
    return p > 0 ? p : 0;
  }
  function meld(tekst, fout) {
    deel('stand').textContent = tekst || '';
    deel('stand').classList.toggle('is-fout', !!fout);
  }
  function gekozenSoort() {
    var gekozen = form.querySelector('input[name="soort"]:checked');
    return keuze.soorten[gekozen ? Number(gekozen.value) : 0];
  }
  function vulAantal() {
    var veld = form.elements.aantal, was = Number(veld.value) || 1, soort = gekozenSoort();
    var grens = [6, keuze.vrij, soort.remaining].filter(function (n) { return typeof n === 'number'; });
    var max = Math.max(1, Math.min.apply(null, grens));
    veld.replaceChildren();
    for (var i = 1; i <= max; i++) {
      var optie = maak('option', '', String(i));
      optie.value = String(i);
      veld.appendChild(optie);
    }
    veld.value = String(Math.min(was, max));
    telOp();
  }
  function telOp() {
    var stuk = keuze.soort === 'paid' ? prijs(gekozenSoort()) : 0, n = Number(form.elements.aantal.value) || 1;
    deel('totaal').textContent = stuk ? w.totaal + ' ' + euro(stuk * n) : '';
  }
  function toonSoorten() {
    var vak = deel('soorten');
    vak.querySelectorAll('label').forEach(function (el) { el.remove(); });
    vak.hidden = keuze.soorten.length < 2 && keuze.soort !== 'paid';
    var eerste = true;
    keuze.soorten.forEach(function (soort, index) {
      var op = soort.remaining === 0;
      var label = maak('label', 'soort' + (op ? ' is-op' : ''));
      var rondje = maak('input');
      rondje.type = 'radio';
      rondje.name = 'soort';
      rondje.value = String(index);
      rondje.disabled = op;
      if (!op && eerste) { rondje.checked = true; eerste = false; }
      label.appendChild(rondje);
      label.appendChild(maak('span', 'soort__naam', soort.name ? film.kaarten[soort.name] || soort.name : w.toegang));
      if (op) label.appendChild(maak('span', 'soort__nog', w.uitverkocht));
      else if (typeof soort.remaining === 'number' && soort.remaining <= 10) label.appendChild(maak('span', 'soort__nog', vul(w.nog, soort.remaining)));
      if (keuze.soort === 'paid') label.appendChild(maak('b', 'soort__prijs', prijs(soort) ? euro(prijs(soort)) : w.gratis));
      vak.appendChild(label);
    });
  }
  function sluit(terug) {
    form.hidden = true;
    var knop = knoppen.filter(function (k) { return k.getAttribute('aria-expanded') === 'true'; })[0];
    knoppen.forEach(function (k) { k.setAttribute('aria-expanded', 'false'); });
    if (terug && knop) knop.focus();
    keuze = null;
  }
  function open(knop) {
    var nu = {id: knop.dataset.bestel, soort: knop.dataset.soort, soorten: [], vrij: null, versie: ''};
    keuze = nu;
    knoppen.forEach(function (k) { k.setAttribute('aria-expanded', String(k === knop)); });
    // Het formulier staat onder het moment waar het bij hoort, ook als er meer dagen zijn.
    knop.closest('li').appendChild(form);
    deel('velden').hidden = true;
    deel('voor').textContent = knoppen.length > 1 ? knop.closest('li').querySelector('time').textContent : '';
    form.hidden = false;
    meld(w.laden);
    deel('bestelling-kop').focus({preventScroll: true});
    form.scrollIntoView({behavior: document.documentElement.classList.contains('beweegt') ? 'smooth' : 'auto', block: 'nearest'});
    Promise.all([vraag('/api/availability?screening=' + encodeURIComponent(nu.id)), vraag('/api/site-theme')]).then(function (uit) {
      if (keuze !== nu) return;
      var vrij = uit[0].availability || {}, regels = uit[1].definition || {};
      nu.soorten = (vrij.tiers || []).length ? vrij.tiers : [{name: '', remaining: vrij.remaining}];
      nu.vrij = vrij.remaining;
      if (vrij.soldOut || vrij.remaining === 0 || nu.soorten.every(function (s) { return s.remaining === 0; })) { meld(w.vol, true); return; }
      nu.versie = regels.termsRequired ? regels.termsVersion || '' : '';
      deel('voorwaarden').hidden = !regels.termsRequired;
      form.elements.akkoord.required = !!regels.termsRequired;
      form.querySelectorAll('[data-verstuur]').forEach(function (el) { el.textContent = nu.soort === 'paid' ? w.naarBetaling : w.reserveer; });
      toonSoorten();
      vulAantal();
      deel('velden').hidden = false;
      meld('');
      form.scrollIntoView({behavior: document.documentElement.classList.contains('beweegt') ? 'smooth' : 'auto', block: 'nearest'});
    }).catch(function (fout) { if (keuze === nu) meld(fout.message, true); });
  }

  if (form) {
    knoppen.forEach(function (knop) {
      knop.addEventListener('click', function () {
        if (knop.getAttribute('aria-expanded') === 'true') sluit(true); else open(knop);
      });
    });
    deel('sluit').addEventListener('click', function () { sluit(true); });
    form.addEventListener('change', function (e) {
      if (!keuze || !keuze.soorten.length) return;
      if (e.target.name === 'soort') vulAantal();
      if (e.target.name === 'aantal') telOp();
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!keuze || !keuze.soorten.length) return;
      var knop = form.querySelector('[type="submit"]');
      knop.disabled = true;
      meld(w.bezig);
      vraag('/api/reserve', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          screening: keuze.id,
          tier: gekozenSoort().name || '',
          quantity: Number(form.elements.aantal.value),
          name: form.elements.naam.value.trim(),
          email: form.elements.mail.value.trim(),
          termsVersion: form.elements.akkoord.checked ? keuze.versie : '',
          newsletter: form.elements.nieuws.checked,
          page: film.pagina
        })
      }).then(function (data) {
        if (data.checkoutUrl) {
          meld(w.doorsturen);
          location.href = data.checkoutUrl;
          return;
        }
        if (!data.reserved) throw new Error(w.fout);
        var nieuws = form.elements.nieuws.checked ? ' ' + w.nieuwsmail : '';
        form.reset();
        deel('velden').hidden = true;
        knop.disabled = false;
        meld(w.gereserveerd + ' ' + vul(w.mailkomt, data.reference || '') + nieuws);
        deel('stand').focus({preventScroll: true});
      }).catch(function (fout) {
        knop.disabled = false;
        meld(fout.message, true);
      });
    });
    // Terug van de betaalpagina met de knop van de browser: de pagina komt uit het geheugen, met de knop nog op slot.
    window.addEventListener('pageshow', function (e) {
      if (!e.persisted) return;
      form.querySelector('[type="submit"]').disabled = false;
      meld('');
    });
  }

  /* ---- Terug van het betalen ---- */
  var vak = document.querySelector('[data-betaalmelding]');
  var adres = new URL(location.href);
  var nummer = adres.searchParams.get('betaling');
  if (vak && /^[a-f0-9]{32}$/.test(nummer || '')) {
    var afgebroken = adres.searchParams.get('betaalstatus') === 'geannuleerd';
    var toon = function (kop, uitleg) {
      vak.replaceChildren(maak('strong', '', kop));
      if (uitleg) vak.appendChild(maak('span', '', uitleg));
      vak.hidden = false;
    };
    var kijk = function (keer) {
      vraag('/api/order?reference=' + encodeURIComponent(nummer)).then(function (data) {
        var b = data.order || {};
        if (b.status === 'confirmed') toon(w.betaald, w.betaaldmail);
        else if (b.status === 'pending' && !afgebroken) {
          toon(w.verwerkt, vul(w.verwerktuitleg, b.reference || ''));
          if (keer < 8) { window.setTimeout(function () { kijk(keer + 1); }, 3000); return; }
        } else toon(w.afgebroken, w.afgebrokenuitleg);
        if (b.status === 'pending' && !afgebroken) return; // het adres blijft staan, zodat verversen opnieuw kijkt
        history.replaceState(history.state, '', film.pagina);
      }).catch(function () { toon(w.onvindbaar); });
    };
    toon(w.kijken);
    vak.scrollIntoView({block: 'center'});
    vak.focus({preventScroll: true});
    kijk(0);
  }
}());
