<?php
/*
 * De pagina van een film of event: /programma/naam, /en/programme/naam, /sv/programme/naam en /ru/programme/naam.
 * Alles komt uit de agenda van Events; daar voer je een film of event in en daar loopt ook de kaartverkoop.
 * Deze pagina toont het in de stijl van de site en stuurt de bestelling (pagina.js) naar Events.
 */
define('CINEAC_PROGRAMMA', 1);
require __DIR__ . '/agenda.php';

$pad = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!preg_match('~^/(?:programma|(en|sv|ru)/programme)/([a-z0-9]+(?:-[a-z0-9]+)*)/?$~', $pad, $deel)) {
    header('Location: /#programma', true, 302);
    exit;
}
$taal = $deel[1] !== '' ? $deel[1] : 'nl';
$slug = $deel[2];
$nl = $taal === 'nl';          // de vaste onderdelen van de site bestaan in het Nederlands en het Engels
$w = WOORDEN[$taal];

$h = static function ($t): string { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
$json = static function ($d): string {
    return (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
};

// Net gepubliceerd en nog niet in de bewaarde agenda? Dan haalt de tweede poging hem vers op. Daarna het archief.
$agenda = agenda('schedule', 30);
$momenten = $agenda ? momentenVan($agenda, $slug) : [];
if ($agenda && !$momenten) {
    $agenda = agenda('schedule', 5) ?? $agenda;
    $momenten = momentenVan($agenda, $slug);
}
$geweest = false;
if ($agenda && !$momenten) {
    $archief = agenda('archive', 900);
    $momenten = $archief ? momentenVan($archief, $slug) : [];
    $geweest = (bool)$momenten;
}
if (!$momenten) {
    header('Cache-Control: no-store');
    if ($agenda) { http_response_code(404); readfile(dirname(__DIR__) . '/404.html'); }
    // Events is weg en er is niets bewaard: de voorpagina zegt dat de agenda even niet bereikbaar is.
    else header('Location: ' . ($nl ? '/#programma' : '/en/#programma'), true, 302);
    exit;
}

$m = $momenten[0];
foreach ($momenten as $moment) if (empty($moment['cancelled'])) { $m = $moment; break; }
$event = isEvent($m);
$tekst = tekstVan($m, $taal);
$titel = $tekst['titel'] !== '' ? $tekst['titel'] : 'Cineac';
$beeld = beeldVan($m);
$trailer = trailerVan((string)($m['trailerUrl'] ?? ''));
$trailerZoek = $trailer || $event ? '' : (!empty($m['tmdbId']) ? '/api/tmdb/trailer?id=' . (int)$m['tmdbId'] : (!empty($m['filmEvent']) ? '/api/tmdb/trailer-zoek?slug=' . $slug : ''));
$betalenKan = !empty($agenda['paymentsEnabled']);
$ondertitel = trim((string)($m['subtitle'] ?? ''));

// Een festival: zijn onderdelen, op zijn eigen pagina en op die van elk onderdeel.
$ouder = preg_match('/^[a-z0-9-]+$/', (string)($m['parentSlug'] ?? '')) ? (string)$m['parentSlug'] : '';
$onderdelen = [];
foreach ($agenda['screenings'] as $s) {
    if (is_array($s) && ($s['parentSlug'] ?? '') === ($ouder ?: $slug) && empty($s['cancelled']) && preg_match('/^[a-z0-9-]+$/', (string)($s['slug'] ?? ''))
        && !isset($onderdelen[$s['slug']])) $onderdelen[$s['slug']] = $s;
}
uasort($onderdelen, static function ($a, $b) { return strcmp($a['date'] . $a['time'], $b['date'] . $b['time']); });

// De dagen groot, zolang ze in één maand vallen; anders alleen de eerste maand.
$dagen = array_values(array_unique(array_column(array_filter($momenten, static function ($x) use ($m) { return empty($x['cancelled']) || !empty($m['cancelled']); }), 'date')));
$groot = array_slice(array_values(array_filter($dagen, static function ($d) use ($dagen) { return substr($d, 0, 7) === substr($dagen[0], 0, 7); })), 0, 4);

$basis = 'https://www.cineac.amsterdam';
$zin = preg_replace('/\s+/u', ' ', zonderEmoji($tekst['tekst']));
$omschrijving = trim(ucfirst(dagTekst($m['date'], $taal)) . ', ' . tijdTekst((string)$m['time'], $taal) . '. ' . ($ondertitel !== '' ? $ondertitel . '. ' : '') . $zin);
$omschrijving = kortAf($omschrijving, 200);
$talen = array_values(array_filter(['nl', 'en', 'sv', 'ru'], static function ($t) use ($m, $taal) {
    return in_array($t, ['nl', 'en', $taal], true) || is_array($m['translations'][$t] ?? null);
}));

$gegevens = [];
foreach ($momenten as $x) {
    $prijzen = [];
    if (($x['ticketMode'] ?? '') === 'paid') foreach ((array)($x['tiers'] ?? []) as $t) {
        $p = (float)str_replace(',', '.', (string)($t['price'] ?? ''));
        if ($p > 0) $prijzen[] = $p;
    }
    $plaats = ['@type' => 'Place', 'name' => (string)($x['venue'] ?? '') ?: 'Cineac'];
    if (!empty($x['address'])) $plaats['address'] = (string)$x['address'];
    $g = ['@context' => 'https://schema.org', '@type' => $event ? 'Event' : 'ScreeningEvent', 'name' => $titel,
          'startDate' => (new DateTimeImmutable($x['date'] . ' ' . ($x['time'] ?: '00:00')))->format('c'),
          'eventStatus' => 'https://schema.org/' . (!empty($x['cancelled']) ? 'EventCancelled' : (!empty($x['movedAt']) ? 'EventRescheduled' : 'EventScheduled')),
          'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode', 'location' => $plaats, 'url' => $basis . paginaPad($taal, $slug),
          'description' => $omschrijving, 'organizer' => ['@type' => 'Organization', 'name' => 'Cineac', 'url' => $basis . '/']];
    if ($beeld) $g['image'] = $beeld['url'];
    if (!$event) $g['workPresented'] = array_filter(['@type' => 'Movie', 'name' => (string)($m['title'] ?? ''),
        'director' => !empty($m['director']) ? ['@type' => 'Person', 'name' => (string)$m['director']] : null]);
    if (in_array($x['ticketMode'] ?? '', ['free', 'walkin'], true)) $g['isAccessibleForFree'] = true;
    foreach ($prijzen as $p) $g['offers'][] = ['@type' => 'Offer', 'price' => number_format($p, 2, '.', ''), 'priceCurrency' => 'EUR',
        'url' => $basis . paginaPad($taal, $slug), 'availability' => 'https://schema.org/' . (($x['ticketStatus'] ?? '') === 'sold-out' ? 'SoldOut' : 'InStock')];
    $gegevens[] = $g;
}

/** Wat de bezoeker bij dit moment kan doen: een knop, een link naar elders, of alleen een regel. */
$stand = static function (array $x) use ($geweest, $betalenKan): string {
    if (!empty($x['cancelled'])) return 'geannuleerd';
    if ($geweest) return 'geweest';
    if (($x['ticketStatus'] ?? '') === 'sold-out') return 'uitverkocht';
    $soort = (string)($x['ticketMode'] ?? '');
    if ($soort === 'external') return webAdres((string)($x['ticketUrl'] ?? '')) !== '' ? 'elders' : 'volgt';
    if ($soort === 'free') return 'reserveer';
    if ($soort === 'walkin') return 'inloop';
    return $soort === 'paid' && $betalenKan ? 'bestel' : 'volgt';
};
$kanBestellen = (bool)array_filter($momenten, static function ($x) use ($stand) { return in_array($stand($x), ['bestel', 'reserveer'], true); });
[$begin, $beginIsAlles] = beginVan($tekst['tekst']);
$tekstBeneden = $tekst['tekst'] !== '' && !$beginIsAlles; // een korte tekst staat al helemaal bovenaan
$heeftOver = $tekstBeneden || $trailer || $trailerZoek !== '' || $onderdelen;

$nonce = base64_encode(random_bytes(16));
$events = eventsAdres();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https: $events; "
     . "media-src https: $events; connect-src 'self' $events; frame-src https://www.youtube-nocookie.com https://player.vimeo.com; form-action 'self'; "
     . "frame-ancestors 'none'; base-uri 'none'; object-src 'none'");

$stempel = static function (string $bestand): string { return '/' . $bestand . '?v=' . substr((string)sha1_file(dirname(__DIR__) . '/' . $bestand), 0, 8); };
$pijl = '<svg class="pijl" width="13" height="9" viewBox="0 0 13 9" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><path d="M0 4.5h11.3M7.9 1l3.6 3.5L7.9 8"/></svg>';
$door = static function (string $t) use ($h): string { return '<span class="door"><span>' . $h($t) . '</span><span aria-hidden="true">' . $h($t) . '</span></span>'; };
$thuis = $nl ? '/' : '/en/';
$menu = $nl
    ? [['#programma', 'Programma'], ['#gebouw', 'Het gebouw'], ['#meedoen', 'Meedoen'], ['/aanvraag/', 'Ruimte aanvragen'], ['#contact', 'Contact']]
    : [['#programma', 'Programme'], ['#gebouw', 'The building'], ['#meedoen', 'Get involved'], ['/aanvraag/', 'Make a request'], ['#contact', 'Contact']];
$menuHtml = '';
foreach ($menu as [$naar, $naam]) {
    $extra = $naar[0] === '/' && !$nl ? ' lang="nl" hreflang="nl"' : '';
    $menuHtml .= '<a href="' . ($naar[0] === '#' ? $thuis . $naar : $naar) . '"' . $extra . '>' . $naam . '</a>';
}
$anders = $nl ? 'en' : 'nl';
$beelden = $heeftOver ? '03' : '02';
$beeldWoord = $nl ? ['Beeld', 'van'] : ['Frame', 'of'];
$siteTaal = $nl ? '' : ($taal === 'en' ? '' : ' lang="en"');
$woordLengte = max(array_map('mb_strlen', preg_split('/[\s\-]+/u', $titel) ?: [$titel]));
?>
<!DOCTYPE html>
<html lang="<?= $taal ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($titel) ?> – Cineac Amsterdam</title>
<meta name="description" content="<?= $h($omschrijving) ?>">
<meta name="theme-color" content="#080808">
<link rel="canonical" href="<?= $basis . paginaPad($taal, $slug) ?>">
<?php foreach ($talen as $t): ?>
<link rel="alternate" hreflang="<?= $t ?>" href="<?= $basis . paginaPad($t, $slug) ?>">
<?php endforeach ?>
<link rel="alternate" hreflang="x-default" href="<?= $basis . paginaPad('nl', $slug) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Cineac Amsterdam">
<meta property="og:title" content="<?= $h($titel) ?> – Cineac Amsterdam">
<meta property="og:description" content="<?= $h($omschrijving) ?>">
<meta property="og:url" content="<?= $basis . paginaPad($taal, $slug) ?>">
<meta property="og:image" content="<?= $h($beeld ? $beeld['url'] : $basis . $stempel('beeld/og.png')) ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/beeld/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/fonts/mono.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $stempel('stijl.css') ?>">
<script nonce="<?= $nonce ?>">
/* Zelfde blokje als op de andere pagina's: mag er beweging zijn, en staan de bladen van de sluiter al dicht? */
(function () {
  var h = document.documentElement;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  h.className += ' beweegt';
  try {
    if (sessionStorage.getItem('cineac:sluiter')) {
      sessionStorage.removeItem('cineac:sluiter');
      h.className += ' komt-aan';
    }
  } catch (e) {}
})();
</script>
<script type="application/ld+json"><?= $json(count($gegevens) === 1 ? $gegevens[0] : $gegevens) ?></script>
</head>
<body>

<a class="skip" href="#hoofd"<?= $siteTaal ?>><?= $nl ? 'Naar de inhoud' : 'Skip to content' ?></a>
<div id="sluiter" aria-hidden="true"><span></span><span></span></div>

<div class="rand" aria-hidden="true">
  <div class="rand__zij rand__zij--l">
    <span class="rand__perf"></span>
    <span class="rand__print rand__print--l">Cineac · Reguliersbreestraat 31 · Amsterdam</span>
  </div>
  <div class="rand__zij rand__zij--r">
    <span class="rand__perf"></span>
    <span class="rand__print rand__print--r"><?= $beeldWoord[0] ?> <span class="rand__no">01</span> <?= $beeldWoord[1] ?> <?= $beelden ?> · <?= $h(mb_strtolower($event ? $w['event'] : $w['film'])) ?></span>
  </div>
</div>

<header class="kop"<?= $siteTaal ?>>
  <a class="merk" href="<?= $thuis ?>">Cineac</a>
  <div class="kop__midden">
    <nav class="nav" aria-label="<?= $nl ? 'Hoofdmenu' : 'Main menu' ?>"><?= $menuHtml ?></nav>
    <p class="kop__teller"><?= $beeldWoord[0] ?> <b>01</b>/<i><?= $beelden ?></i></p>
  </div>
  <div class="kop__rechts">
    <a class="taal" href="<?= paginaPad($anders, $slug) ?>" lang="<?= $anders ?>" hreflang="<?= $anders ?>" aria-label="<?= WOORDEN[$anders]['naam'] ?>"><?= strtoupper($anders) ?></a>
    <button class="menu-knop" type="button" aria-expanded="false" aria-controls="menu">
      <span></span><span class="verborgen">Menu</span>
    </button>
  </div>
</header>

<div class="menu" id="menu" hidden>
  <nav aria-label="<?= $nl ? 'Hoofdmenu' : 'Main menu' ?>"<?= $siteTaal ?>><?= $menuHtml ?></nav>
</div>

<main id="hoofd">

  <!-- 01 De poster, de dag en de kaarten ================================== -->
  <section class="film<?= $beeld ? ($beeld['staand'] ? ' is-staand' : ' is-liggend') : ' is-leeg' ?>" data-tone="gate" data-film>
    <span class="korrel" aria-hidden="true"></span>
    <div class="wrap film__in">
      <div class="film__boven">
        <a class="stil stil--terug" href="<?= $thuis ?>#programma"<?= $siteTaal ?>><?= $pijl . $door($nl ? 'Terug naar het programma' : 'Back to the programme') ?></a>
<?php if (count($talen) > 2): ?>
        <nav class="film__talen" aria-label="<?= $h($w['talen']) ?>">
<?php foreach ($talen as $t): ?>
          <a href="<?= paginaPad($t, $slug) ?>" lang="<?= $t ?>" hreflang="<?= $t ?>"<?= $t === $taal ? ' aria-current="page"' : '' ?>><?= WOORDEN[$t]['naam'] ?></a>
<?php endforeach ?>
        </nav>
<?php endif ?>
      </div>

<?php if ($beeld): ?>
      <figure class="film__beeld" data-toon="veeg"<?= $beeld['ratio'] > 0 ? ' style="--ratio: ' . number_format($beeld['ratio'], 4, '.', '') . '"' : '' ?>>
        <img src="<?= $h($beeld['url']) ?>" alt="<?= $h(str_replace('{x}', $titel, $w['poster'])) ?>" data-film-beeld data-ratio="<?= $beeld['ratio'] ?: '' ?>"<?= $beeld['focus'] ? ' style="object-position: ' . $beeld['focus'] . '"' : '' ?> fetchpriority="high" decoding="async">
      </figure>
<?php endif ?>

      <div class="film__copy">
        <div class="film__kop">
          <p class="label" data-toon="op"><?= $h(implode(' · ', array_filter([$event ? $w['event'] : $w['film'], implode(', ', array_filter([(string)($m['director'] ?? ''), (string)($m['year'] ?? '')]))]))) ?><?php if ($ouder): ?> · <?= $h($w['onderdeel']) ?> <a href="<?= paginaPad($taal, $ouder) ?>"><?= $h($m['parentTitle'] ?? '') ?></a><?php endif ?></p>
          <h1 class="titel film__titel<?= mb_strlen($titel) > 44 ? ' film__titel--lang' : '' ?>" style="--woord: <?= max(6, $woordLengte) ?>" data-toon="op"><?= $h($titel) ?></h1>
<?php if ($ondertitel !== ''): ?>
          <p class="film__onder" data-toon="op"><?= $h($ondertitel) ?></p>
<?php endif ?>
          <div class="film__dagregel">
          <p class="film__dagen" data-toon="op">
<?php foreach ($groot as $i => $d): ?>
            <?= $i ? '<i class="dag__punt">·</i>' : '' ?><span class="dag"><?= (int)substr($d, 8) ?></span>
<?php endforeach ?>
            <span class="maand"><?= $h(MAANDEN[$taal][(int)substr($groot[0], 5, 2) - 1] . ' ' . substr($groot[0], 0, 4)) ?></span>
          </p>
<?php if ($begin !== ''): ?>
          <div class="film__begin" data-toon="op">
            <p><?= $h($begin) ?></p>
<?php if ($tekstBeneden): ?>
            <a class="stil stil--neer" href="#over"><?= $door($w['verder']) . $pijl ?></a>
<?php endif ?>
          </div>
<?php endif ?>
          </div>
        </div>

        <div class="film__kaarten" id="kaarten">
          <p class="film__melding" data-betaalmelding role="status" tabindex="-1" hidden></p>
          <h2 class="label"><?= $h($kanBestellen ? $w['kaarten'] : $w['wanneer']) ?></h2>
          <ul class="momenten">
<?php foreach ($momenten as $x): $s = $stand($x); $plek = implode(' · ', array_filter([(string)($x['venue'] ?? ''), (string)($x['address'] ?? '')])); $prijs = prijsTekst($x, $taal); ?>
            <li class="moment<?= $s === 'geweest' ? ' is-voorbij' : ($s === 'geannuleerd' ? ' is-voorbij is-afgelast' : '') ?>">
              <div class="moment__wat">
                <strong><time datetime="<?= $h($x['date'] . ($x['time'] ? 'T' . $x['time'] : '')) ?>"><?= $h(dagTekst($x['date'], $taal)) ?><?= $x['time'] ? ' <span>· ' . $h(tijdTekst($x['time'], $taal)) . '</span>' : '' ?></time></strong>
                <span><?= $h($plek !== '' ? $plek : $w['locatie']) ?></span>
<?php if ($prijs !== '' && in_array($s, ['bestel', 'reserveer', 'volgt', 'inloop'], true)): ?>
                <span><?= $h($prijs) ?></span>
<?php endif; if (!empty($x['movedAt']) && !empty($x['movedFromDate']) && empty($x['cancelled'])):
    $was = dagTekst($x['movedFromDate'], $taal) . (!empty($x['movedFromTime']) ? ' · ' . tijdTekst($x['movedFromTime'], $taal) : '');
    if (!empty($x['movedFromVenue']) && $x['movedFromVenue'] !== ($x['venue'] ?? '')) $was .= ' · ' . $x['movedFromVenue']; ?>
                <span class="moment__let-op"><?= $h(str_replace('{x}', $was, $w['verplaatst'])) ?></span>
<?php endif ?>
              </div>
<?php if ($s === 'bestel' || $s === 'reserveer'): ?>
              <button class="button" type="button" data-bestel="<?= (int)$x['screeningId'] ?>" data-soort="<?= $s === 'bestel' ? 'paid' : 'free' ?>" aria-expanded="false" aria-controls="bestelling">
                <span class="vul" aria-hidden="true"></span><?= $door($w[$s]) . $pijl ?>

              </button>
<?php elseif ($s === 'elders'): ?>
              <a class="button" href="<?= $h(webAdres((string)$x['ticketUrl'])) ?>" target="_blank" rel="noopener">
                <span class="vul" aria-hidden="true"></span><?= $door($w['elders']) . $pijl ?><span class="verborgen"> (<?= $h($w['elderstip']) ?>)</span>
              </a>
<?php else: ?>
              <p class="moment__stand"><?= $h($w[$s]) ?></p>
<?php endif ?>
            </li>
<?php endforeach ?>
          </ul>
<?php if ($kanBestellen): $f = $w['form']; ?>
          <noscript><p class="klein"><?= $h($w['geenjs']) ?> <a href="mailto:cineacamsterdam@gmail.com">cineacamsterdam@gmail.com</a></p></noscript>
          <form class="bestelling" id="bestelling" data-bestelling hidden>
            <div class="bestelling__kop">
              <h3 class="kop3" tabindex="-1" data-bestelling-kop><?= $h($f['kop']) ?></h3>
              <button class="stil" type="button" data-sluit><?= $h($f['sluit']) ?></button>
            </div>
            <p class="bestelling__voor" data-voor></p>
            <div class="bestelling__velden" data-velden hidden>
              <fieldset class="soorten" data-soorten><legend><?= $h($f['soort']) ?></legend></fieldset>
              <label class="veld veld--kort"><span><?= $h($f['aantal']) ?></span><select name="aantal" required></select></label>
              <label class="veld"><span><?= $h($f['naam']) ?></span><input type="text" name="naam" required maxlength="160" autocomplete="name"></label>
              <label class="veld"><span><?= $h($f['mail']) ?></span><input type="email" name="mail" required maxlength="190" autocomplete="email"></label>
              <div class="vink" data-voorwaarden hidden>
                <label><input type="checkbox" name="akkoord"><span><?= strtr($h($f['akkoord']), [
                    '{v}' => '<a href="' . $events . '/cineac/voorwaarden.html" target="_blank" rel="noopener">' . $h($f['v']) . '</a>',
                    '{p}' => '<a href="' . $events . '/cineac/privacy.html" target="_blank" rel="noopener">' . $h($f['p']) . '</a>']) ?></span></label>
                <p><?= $h($f['bedenktijd']) ?></p>
              </div>
              <div class="vink">
                <label><input type="checkbox" name="nieuws"><span><?= $h($f['nieuws']) ?></span></label>
                <p><?= $h($f['nieuwsuitleg']) ?></p>
              </div>
              <div class="bestelling__slot">
                <p class="bestelling__totaal" data-totaal aria-live="polite"></p>
                <button class="button" type="submit"><span class="vul" aria-hidden="true"></span><span class="door"><span data-verstuur></span><span data-verstuur aria-hidden="true"></span></span><?= $pijl ?></button>
              </div>
            </div>
            <p class="bestelling__stand" data-stand role="status" tabindex="-1"></p>
          </form>
<?php endif ?>
        </div>
      </div>
    </div>
  </section>

<?php if ($heeftOver): $kopregels = $event ? $w['overEvent'] : $w['overFilm']; ?>
  <!-- 02 Waar het over gaat =============================================== -->
  <section class="over" data-tone="card" id="over"<?= !$tekstBeneden && !$trailer && !$onderdelen ? ' data-alleen-trailer' : '' ?>>
    <span class="kier" aria-hidden="true"></span>
    <span class="korrel" aria-hidden="true"></span>
    <div class="wrap over__in">
<?php if ($tekstBeneden): ?>
      <h2 class="titel over__titel" style="--woord: <?= max(array_map('mb_strlen', preg_split('/\s+/u', implode(' ', $kopregels)))) ?>" data-toon="regels"><span><?= $h($kopregels[0]) ?></span><span><?= $h($kopregels[1]) ?></span></h2>
      <div class="body over__tekst" data-toon="op">
        <?= tekstHtml($tekst['tekst']) . "\n" ?>
      </div>
<?php endif ?>
      <div class="over__trailer" data-trailer="<?= $h($trailer ? $json($trailer) : '') ?>" data-zoek="<?= $h($trailerZoek) ?>"<?= $trailer ? '' : ' hidden' ?>>
        <h2 class="label"><?= $h($w['trailer']) ?></h2>
        <div class="over__doek" data-doek></div>
      </div>
<?php if ($onderdelen): ?>
      <div class="over__programma" data-toon="op">
        <h2 class="label"><?= $h($w['programma']) ?></h2>
        <ol class="onderdelen">
<?php foreach ($onderdelen as $naam => $o): $ot = tekstVan($o, $taal); ?>
          <li><a href="<?= paginaPad($taal, $naam) ?>"<?= $naam === $slug ? ' aria-current="page"' : '' ?>><time datetime="<?= $h($o['date'] . 'T' . $o['time']) ?>"><?= $h(dagTekst($o['date'], $taal)) ?> · <?= $h(tijdTekst((string)$o['time'], $taal)) ?></time><strong><?= $h($ot['titel']) ?></strong><span><?= $h(implode(', ', array_filter([(string)($o['director'] ?? ''), (string)($o['year'] ?? '')]))) ?></span></a></li>
<?php endforeach ?>
        </ol>
      </div>
<?php endif ?>
    </div>
  </section>
<?php endif ?>
</main>

<footer class="voet" data-tone="gate" id="contact"<?= $siteTaal ?>>
  <span class="kier" aria-hidden="true"></span>
  <span class="korrel" aria-hidden="true"></span>
  <div class="wrap voet__in">
    <p class="voet__merk" data-toon="regel"><span>Cineac</span></p>
    <div class="voet__grid">
      <address>
        Reguliersbreestraat 31<br>
        1017 CM Amsterdam
      </address>
      <p><?= $nl ? 'Recht tegenover Tuschinski,<br>tussen Muntplein en Rembrandtplein' : 'Directly across from Tuschinski,<br>between Muntplein and Rembrandtplein' ?></p>
      <p><a href="mailto:cineacamsterdam@gmail.com">cineacamsterdam@gmail.com</a></p>
      <a class="stil voet__top" href="#hoofd"><?= $door($nl ? 'Terug naar boven' : 'Back to top') . $pijl ?></a>
    </div>
  </div>
</footer>

<script type="application/json" id="film-gegevens"><?= $json([
    'events' => $events, 'taal' => ['nl' => 'nl-NL', 'en' => 'en-GB', 'sv' => 'sv-SE', 'ru' => 'ru-RU'][$taal], 'pagina' => paginaPad($taal, $slug),
    'titel' => $titel, 'kaarten' => (object)$tekst['kaarten'], 'w' => $w['js'],
]) ?></script>
<script src="<?= $stempel('beweging.js') ?>" defer></script>
<script src="<?= $stempel('programma/pagina.js') ?>" defer></script>
</body>
</html>
