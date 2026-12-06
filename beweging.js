/* ===========================================================================
   beweging.js — de rol loopt.

   Eén klok: één requestAnimationFrame-lus leest de scrollpositie en zet alles
   wat van die positie afhangt. Geen scroll-listeners, geen tweede lus, geen
   afhankelijkheden.

   Wat deze lus doet:
   - de perforaties in de marge schuiven mee, zodat de film door de poort loopt
   - de kop schuift weg als je naar beneden gaat en komt terug als je omhoog gaat
   - data-chrome op <html> volgt de toon van het beeld achter de vaste kop
   - de teller zegt welk beeld er loopt

   Daarbuiten, op gebeurtenissen in plaats van per beeld: het onthullen van
   tekst, het menu, de sluiter in de knoppen, de sluiter tussen pagina's en het
   aanmelden op de nieuwsbrief.

   Wil de bezoeker minder beweging, dan krijgt <html> geen .beweegt en staat
   alles stil. Alle inhoud is dan meteen zichtbaar: de onthulling verbergt
   alleen iets als .beweegt er staat.
   =========================================================================== */
(function () {
  'use strict';

  var h = document.documentElement;
  var stil = window.matchMedia('(prefers-reduced-motion: reduce)');
  var beweegt = function () {
    return h.classList.contains('beweegt');
  };

  /* ---- De beelden -------------------------------------------------------
     Elk beeld is een sectie met data-tone. Hun posities staan in een cache,
     want ze per frame opmeten laat de browser elke keer opnieuw rekenen. */
  var beelden = [].slice.call(document.querySelectorAll('[data-tone]'));
  var tops = [];
  var hoogtes = [];
  var tonen = beelden.map(function (el) {
    return el.getAttribute('data-tone');
  });

  function meet() {
    for (var i = 0; i < beelden.length; i++) {
      var r = beelden[i].getBoundingClientRect();
      tops[i] = r.top + window.scrollY;
      hoogtes[i] = r.height;
    }
  }

  /* ---- Wat de klok aanstuurt -------------------------------------------- */
  var perfs = [].slice.call(document.querySelectorAll('.rand__perf'));
  var nos = [].slice.call(document.querySelectorAll('.rand__no'));
  var tellerNu = document.querySelector('.kop__teller b');
  var tellerVan = document.querySelector('.kop__teller i');
  var kop = document.querySelector('.kop');

  var totaal = beelden.length;
  nos.forEach(function (el) {
    el.textContent = twee(1);
  });
  if (tellerVan) tellerVan.textContent = twee(totaal);

  function twee(n) {
    return (n < 10 ? '0' : '') + n;
  }

  var vorigeY = window.scrollY;
  var vorigBeeld = -1;
  var vorigeToon = '';
  var vorigWeg = null;
  var vorigGescrold = null;
  var perfStap = 48; /* --perf */

  function klok() {
    var y = window.scrollY;

    /* De film schuift door de poort: de perforaties lopen met de inhoud mee. */
    if (perfs.length) {
      var p = '0 ' + -(y % perfStap) + 'px';
      for (var i = 0; i < perfs.length; i++) perfs[i].style.translate = p;
    }

    /* De kop gaat weg bij naar beneden, komt terug bij omhoog. Niet in de
       eerste 120px, want daar hoort hij gewoon te staan. Zodra je van boven
       weg bent krijgt hij een eigen grond, zodat tekst er niet onderdoor
       loopt als hij terugkomt. */
    if (kop) {
      var weg = y > 120 && y > vorigeY;
      if (weg !== vorigWeg) {
        h.classList.toggle('weg', weg);
        vorigWeg = weg;
      }
      var gescrold = y > 24;
      if (gescrold !== vorigGescrold) {
        h.classList.toggle('gescrold', gescrold);
        vorigGescrold = gescrold;
      }
    }

    /* De toon achter de vaste kop. Eén bron, dus lichte tekst komt nooit op
       een lichte grond te staan. */
    var lijn = y + 40;
    var midden = y + window.innerHeight / 2;
    var toon = tonen.length ? tonen[0] : 'gate';
    var beeld = 0;
    for (var j = 0; j < beelden.length; j++) {
      var top = tops[j];
      var bot = top + hoogtes[j];
      if (lijn >= top && lijn < bot) toon = tonen[j];
      if (midden >= top && midden < bot) beeld = j;
    }
    if (toon !== vorigeToon) {
      h.setAttribute('data-chrome', toon);
      vorigeToon = toon;
    }
    if (beeld !== vorigBeeld) {
      var label = twee(beeld + 1);
      for (var k = 0; k < nos.length; k++) nos[k].textContent = label;
      if (tellerNu) tellerNu.textContent = label;
      vorigBeeld = beeld;
    }

    vorigeY = y;
    window.requestAnimationFrame(klok);
  }

  meet();
  window.addEventListener('resize', meet);
  window.addEventListener('load', meet);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(meet);
  window.requestAnimationFrame(klok);

  /* ---- Onthullen --------------------------------------------------------
     Alleen als er beweging mag zijn; anders staat alles er al. */
  if (beweegt() && 'IntersectionObserver' in window) {
    var oog = new IntersectionObserver(
      function (rijen) {
        rijen.forEach(function (rij) {
          if (!rij.isIntersecting) return;
          rij.target.classList.add('in');
          oog.unobserve(rij.target);
        });
      },
      { rootMargin: '0px 0px -12% 0px', threshold: 0.1 }
    );
    document.querySelectorAll('[data-toon]').forEach(function (el) {
      oog.observe(el);
    });
  }

  /* ---- Het menu --------------------------------------------------------- */
  var knop = document.querySelector('.menu-knop');
  var menu = document.getElementById('menu');
  if (knop && menu) {
    var zet = function (op) {
      menu.hidden = !op;
      h.classList.toggle('menu-op', op);
      knop.setAttribute('aria-expanded', op ? 'true' : 'false');
      if (op) {
        var eerste = menu.querySelector('a');
        if (eerste) eerste.focus();
      } else {
        knop.focus();
      }
    };
    knop.addEventListener('click', function () {
      zet(menu.hidden);
    });
    menu.addEventListener('click', function (e) {
      if (e.target.closest('a')) zet(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !menu.hidden) zet(false);
    });
    /* Boven de knik hoort het menu niet te bestaan. */
    window.matchMedia('(min-width: 900px)').addEventListener('change', function (e) {
      if (e.matches && !menu.hidden) zet(false);
    });
  }

  /* ---- De sluiter in de knop --------------------------------------------
     De vulling komt op van de kant waar de muis binnenkomt en trekt zich
     terug naar de kant waar hij weggaat. */
  document.querySelectorAll('.button').forEach(function (b) {
    var kant = function (e) {
      var r = b.getBoundingClientRect();
      if (!r.width) return;
      b.style.setProperty('--vx', ((e.clientX - r.left) / r.width) * 100 + '%');
      b.style.setProperty('--vy', ((e.clientY - r.top) / r.height) * 100 + '%');
    };
    b.addEventListener('pointerenter', function (e) {
      if (e.pointerType === 'touch') return;
      kant(e);
      b.classList.add('gevuld');
    });
    b.addEventListener('pointerleave', function (e) {
      if (e.pointerType === 'touch') return;
      kant(e);
      b.classList.remove('gevuld');
    });
  });

  /* ---- De sluiter tussen pagina's ---------------------------------------
     Twee bladen vallen dicht, dan laadt de volgende pagina, en daar gaan ze
     weer open. De vlag in sessionStorage vertelt de volgende pagina dat hij
     moet opengaan; het blokje in de <head> leest hem voor de eerste schildering,
     zodat je de bladen nooit ziet verspringen. */
  if (beweegt()) {
    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0) return;
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target.closest('a');
      if (!a || !a.href || a.hasAttribute('download')) return;
      if (a.target && a.target !== '_self') return;
      var u;
      try {
        u = new URL(a.href, location.href);
      } catch (_) {
        return;
      }
      if (u.origin !== location.origin) return;
      if (u.protocol !== 'http:' && u.protocol !== 'https:') return;
      /* Een anker op dezelfde pagina is geen nieuwe pagina. */
      if (u.pathname === location.pathname && u.search === location.search) return;
      e.preventDefault();
      try {
        sessionStorage.setItem('cineac:sluiter', '1');
      } catch (_) {}
      h.classList.add('sluit');
      window.setTimeout(function () {
        location.href = u.href;
      }, 460);
    });
    /* Terug met de knop van de browser: de bladen horen open te staan. */
    window.addEventListener('pageshow', function (e) {
      if (e.persisted) h.classList.remove('sluit');
    });
  }
  /* Aangekomen: de bladen gaan open en daarna mag de laag weer weg. */
  if (h.classList.contains('komt-aan')) {
    window.setTimeout(function () {
      h.classList.remove('komt-aan');
    }, 900);
  }

  /* ---- Aanmelden zonder de pagina te verlaten ---------------------------
     Zonder JavaScript werkt het formulier ook; dan krijg je een aparte pagina. */
  document.querySelectorAll('form.signup').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var msg = form.querySelector('.signup-msg');
      var btn = form.querySelector('button');
      btn.disabled = true;
      fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { Accept: 'application/json' }
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (d) {
          msg.textContent = d.message;
          if (d.ok) form.querySelector('.signup-fields').hidden = true;
        })
        .catch(function () {
          form.submit();
        })
        .finally(function () {
          btn.disabled = false;
        });
    });
  });

  /* Verandert de voorkeur terwijl de pagina open staat, dan stopt de beweging
     meteen en komt alles tevoorschijn. */
  stil.addEventListener('change', function (e) {
    if (!e.matches) return;
    h.classList.remove('beweegt');
    document.querySelectorAll('[data-toon]').forEach(function (el) {
      el.classList.add('in');
    });
  });
})();
