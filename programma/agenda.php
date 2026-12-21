<?php
/*
 * Wat de pagina van een film of event nodig heeft: de agenda van Events ophalen, een beeld en een datum kiezen,
 * en de woorden in vier talen. Dit bestand wordt alleen ingeladen, nooit zelf opgevraagd.
 */
if (!defined('CINEAC_PROGRAMMA')) { http_response_code(404); exit; }

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Amsterdam');

/** Events is de bron van het programma en doet de kaartverkoop. Lokaal aan te wijzen met CINEAC_EVENTS. */
function eventsAdres(): string {
    return rtrim(getenv('CINEAC_EVENTS') ?: 'https://events.cineac.amsterdam', '/');
}

function ophalen(string $url): ?array {
    $kop = ['Accept: application/json'];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 3,
                                CURLOPT_TIMEOUT => 6, CURLOPT_HTTPHEADER => $kop]);
        $tekst = curl_exec($ch);
        if ((int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) return null;
    } else {
        $tekst = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6, 'header' => $kop]]));
    }
    $data = is_string($tekst) ? json_decode($tekst, true) : null;
    return is_array($data) && is_array($data['screenings'] ?? null) ? $data : null;
}

/*
 * De agenda ('schedule', vanaf vandaag) of het archief ('archive'). Een antwoord blijft $vers seconden goed, zodat een
 * drukke pagina Events niet bij elke bezoeker bevraagt. Is Events onbereikbaar, dan geldt het laatste antwoord nog een dag.
 */
function agenda(string $soort, int $vers): ?array {
    $bestand = sys_get_temp_dir() . '/cineac-' . $soort . '-' . substr(sha1(__DIR__ . eventsAdres()), 0, 12) . '.json';
    clearstatcache(true, $bestand);
    $bewaard = is_file($bestand) ? json_decode((string)@file_get_contents($bestand), true) : null;
    if (!is_array($bewaard) || !is_array($bewaard['data'] ?? null)) $bewaard = null;
    if ($bewaard && time() - (int)@filemtime($bestand) < $vers) return $bewaard['data'];
    $data = ophalen(eventsAdres() . '/api/' . $soort);
    if ($data) {
        $nieuw = $bestand . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($nieuw, json_encode(['op' => time(), 'data' => $data])) === false || !@rename($nieuw, $bestand)) @unlink($nieuw);
        return $data;
    }
    if (!$bewaard || time() - (int)($bewaard['op'] ?? 0) > 86400) return null;
    @touch($bestand);   // niet bij elke bezoeker opnieuw op een Events wachten dat er even niet is
    return $bewaard['data'];
}

/** Alle momenten van één film of event, op volgorde. */
function momentenVan(array $agenda, string $slug): array {
    $uit = array_values(array_filter($agenda['screenings'], static function ($m) use ($slug) {
        return is_array($m) && ($m['slug'] ?? '') === $slug && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($m['date'] ?? ''));
    }));
    usort($uit, static function ($a, $b) { return strcmp($a['date'] . ($a['time'] ?? ''), $b['date'] . ($b['time'] ?? '')); });
    return $uit;
}

/** Iets anders dan een film: een concert, een festival, een markt. */
function isEvent(array $m): bool {
    return ($m['kind'] ?? '') === 'event' && empty($m['filmEvent']);
}

function webAdres(string $url): string {
    if ($url === '') return '';
    if ($url[0] === '/' && substr($url, 0, 2) !== '//') return eventsAdres() . $url;
    $schema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return filter_var($url, FILTER_VALIDATE_URL) && in_array($schema, ['http', 'https'], true) ? $url : '';
}

/**
 * Het beeld, met dezelfde voorrang als op de voorpagina (programma.js): bij een event gaat de flyer voor.
 * 'ratio' is breedte gedeeld door hoogte, of 0 als Events haar niet weet; dan meet pagina.js het beeld zelf.
 */
function beeldVan(array $m): ?array {
    $beeld = is_array($m['image'] ?? null) ? $m['image'] : [];
    $pad = (string)($beeld['path'] ?? '');
    $flyer = webAdres((string)($m['flyerUrl'] ?? ''));
    if ($flyer !== '' && (isEvent($m) || $pad === '')) return ['url' => $flyer, 'ratio' => 0.0, 'staand' => true, 'focus' => ''];
    if ($pad === '') return null;
    $tmdb = ($beeld['source'] ?? '') === 'tmdb';
    $url = $tmdb ? eventsAdres() . '/api/tmdb/image?size=w1280&path=' . rawurlencode($pad) : webAdres($pad);
    $ratio = (float)($beeld['ratio'] ?? 0);
    return $url === '' ? null : ['url' => $url, 'ratio' => $ratio, 'staand' => $ratio > 0 ? $ratio <= 1 : !$tmdb,
                                 'focus' => (int)($beeld['focusX'] ?? 50) . '% ' . (int)($beeld['focusY'] ?? 50) . '%'];
}

/** De trailer als speler: een eigen bestand of een insluiting. Een andere link levert niets op. */
function trailerVan(string $url): ?array {
    if (preg_match('#^/api/film-trailer\?id=\d+&v=[a-f0-9]{8}$#', $url)) return ['video' => eventsAdres() . $url, 'poster' => eventsAdres() . $url . '&poster=1'];
    $deel = parse_url($url);
    if (!is_array($deel) || ($deel['scheme'] ?? '') !== 'https' || isset($deel['user'])) return null;
    $host = preg_replace('/^www\./', '', strtolower((string)($deel['host'] ?? '')));
    $pad = (string)($deel['path'] ?? '');
    if (preg_match('/\.mp4$/i', $pad)) return ['video' => $url];
    if ($host === 'youtube.com') {
        parse_str((string)($deel['query'] ?? ''), $vraag);
        $id = is_string($vraag['v'] ?? null) ? $vraag['v'] : '';
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? ['embed' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0&autoplay=1'] : null;
    }
    if ($host === 'vimeo.com' && preg_match('#^/(\d{6,12})(?:/([0-9a-f]{8,12}))?$#', $pad, $v))
        return ['embed' => 'https://player.vimeo.com/video/' . $v[1] . '?autoplay=1' . (isset($v[2]) ? '&h=' . $v[2] : '')];
    return null;
}

/** Titel en tekst in de gevraagde taal; is die er niet, dan zoals het event is ingevoerd. */
function tekstVan(array $m, string $taal): array {
    $v = is_array($m['translations'][$taal] ?? null) ? $m['translations'][$taal] : [];
    return ['titel' => trim((string)($v['title'] ?? '')) ?: trim((string)($m['title'] ?? '')),
            'tekst' => trim((string)($v['synopsis'] ?? '')) ?: trim((string)($m['synopsis'] ?? '')),
            'kaarten' => is_array($v['tiers'] ?? null) ? $v['tiers'] : []];
}

function paginaPad(string $taal, string $slug): string {
    return ($taal === 'nl' ? '/programma/' : '/' . $taal . '/programme/') . $slug;
}

/** Eigen lijntekens in plaats van emoji's, in dezelfde tekenstijl als de tekens in het programma op de voorpagina. */
const TEKENS = [
    'film' => 'M3 4h18v16H3z M7.5 4v16 M16.5 4v16 M3 8h4.5 M3 12h4.5 M3 16h4.5 M16.5 8H21 M16.5 12H21 M16.5 16H21',
    'dag' => 'M4 6.5h16v14H4z M8 3.5v6 M16 3.5v6 M4 10.5h16 M8 14h2 M14 14h2 M8 17h2',
    'tijd' => 'M12 3.5a8.5 8.5 0 1 0 0 17a8.5 8.5 0 0 0 0-17z M12 7.5V12l3 2',
    'kaartje' => 'M3 6.5h18V10a2 2 0 0 0 0 4v3.5H3V14a2 2 0 0 0 0-4z M14.5 7v1.5 M14.5 11.25v1.5 M14.5 15.5V17',
    'plek' => 'M12 21.5l-6.2-8.6a6.8 6.8 0 1 1 12.4 0z M12 8a2 2 0 1 0 0 4a2 2 0 0 0 0-4z',
    'muziek' => 'M9 18V4.5h10V16 M9 8.5h10 M9 18a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0z M19 16a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0z',
    'koffie' => 'M4 9h12v7a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z M16 11h4.5v5H16 M8 3.5V6 M12 3.5V6',
    'glas' => 'M5 4h14l-7 8.5z M12 12.5v8 M8 20.5h8',
    'eten' => 'M7 9v11.5 M4 3.5V9h6V3.5 M7 3.5V9 M17.5 20.5v-17c-2.5 1.5-3.5 5-3.5 9h3.5',
    'gesprek' => 'M3.5 4.5h17V16H11l-4.5 4.5V16h-3z',
    'mail' => 'M3.5 5.5h17v13h-17z M3.5 6l8.5 7 8.5-7',
    'telefoon' => 'M7.5 2.5h9v19h-9z M11 18.5h2',
    'web' => 'M12 3.5a8.5 8.5 0 1 0 0 17a8.5 8.5 0 0 0 0-17z M3.5 12h17 M12 3.5c-4.5 4.5-4.5 12.5 0 17c4.5-4.5 4.5-12.5 0-17z',
    'mensen' => 'M12 4a3.75 3.75 0 1 0 0 7.5A3.75 3.75 0 0 0 12 4z M4.5 20.5v-2a4 4 0 0 1 4-4h7a4 4 0 0 1 4 4v2',
    'punt' => 'M10 10h4v4h-4z',
];
const EMOJI_TEKENS = [
    'film' => '🎞🎬🎥📽📹🎦', 'dag' => '📅📆🗓', 'tijd' => '⏰⏱⏲🕰⌚⏳⌛', 'kaartje' => '🎟🎫🔖🏷💶💰💵💳', 'plek' => '📍📌🗺🏛🏠🏢🧭',
    'muziek' => '🎵🎶🎼🎤🎧🎷🎸🎹🎺🎻🥁', 'koffie' => '☕🍵🫖', 'glas' => '🍷🍸🍹🍺🍻🥂🍾', 'eten' => '🍽🍴🍿🍕🥪🍲🥘', 'gesprek' => '💬🗣🗨💭📣📢🎙',
    'mail' => '✉📧📩📨📬', 'telefoon' => '📱📞☎📲', 'web' => '🌐🔗🌍🌎🌏', 'mensen' => '👥👤👫👪🧑🫂',
];
const EMOJI = '(?:[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{231A}\x{231B}\x{23E9}-\x{23FA}][\x{FE0F}\x{1F3FB}-\x{1F3FF}]*(?:\x{200D}[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]\x{FE0F}?)*)';

function zonderEmoji(string $t): string {
    return trim((string)preg_replace('/\s*' . EMOJI . '+/u', '', $t));
}

function tekenVoor(string $emoji): string {
    $eerste = mb_substr($emoji, 0, 1);
    $code = mb_ord($eerste);
    if ($code >= 0x1F550 && $code <= 0x1F567) return 'tijd'; // de wijzerplaten van één tot twaalf uur
    foreach (EMOJI_TEKENS as $teken => $rij) if (mb_strpos($rij, $eerste) !== false) return $teken;
    return 'punt';
}

/**
 * De tekst van een film of event als html. Regels die met een emoji beginnen (📅 Datum: …) worden een lijst met
 * eigen tekens; alinea's en regeleinden blijven zoals ze zijn ingevoerd.
 */
function tekstHtml(string $tekst): string {
    $h = static function (string $s): string {
        $s = htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return (string)preg_replace('/' . EMOJI . '+/u', '<span class="emoji">$0</span>', $s);
    };
    $blokken = [];
    foreach (preg_split('/\R\s*\R/u', trim($tekst)) ?: [] as $alinea) {
        $nieuw = true;
        foreach (preg_split('/\R/u', trim($alinea)) ?: [] as $regel) {
            $regel = trim($regel);
            if ($regel === '') continue;
            $i = count($blokken) - 1;
            if (preg_match('/^(' . EMOJI . ')(?:\s*' . EMOJI . ')*\s*(\S.*)$/u', $regel, $m)) {
                if ($i < 0 || $blokken[$i][0] !== 'lijst') $blokken[++$i] = ['lijst', []];
                $teken = tekenVoor($m[1]);
                $blokken[$i][1][] = '<li><svg class="teken teken--' . $teken . '" viewBox="0 0 24 24" aria-hidden="true"><path d="' . TEKENS[$teken] . '"/></svg><span>' . $h($m[2]) . '</span></li>';
            } else {
                if ($nieuw || $i < 0 || $blokken[$i][0] !== 'alinea') $blokken[++$i] = ['alinea', []];
                $blokken[$i][1][] = $h($regel);
            }
            $nieuw = false;
        }
    }
    return implode("\n", array_map(static function (array $b): string {
        return $b[0] === 'lijst' ? '<ul class="tekens">' . implode('', $b[1]) . '</ul>' : '<p>' . implode("<br>\n", $b[1]) . '</p>';
    }, $blokken));
}

/** Kort een tekst in tot hoogstens $max tekens, liefst op het eind van een zin en anders tussen twee woorden. */
function kortAf(string $tekst, int $max): string {
    if (mb_strlen($tekst) <= $max) return $tekst;
    $kop = mb_substr($tekst, 0, $max + 1);
    // Een punt na een voorletter (A. Tarkovski) is geen einde van een zin.
    if (preg_match('/^(.{60,}(?<![\s(.]\p{L})[.!?…]["\'»”’)]?)(?=\s)/us', $kop, $m)) return $m[1];
    $kop = mb_substr($kop, 0, $max);
    $spatie = mb_strrpos($kop, ' ');
    return preg_replace('/[\s,;:–-]+$/u', '', $spatie ? mb_substr($kop, 0, $spatie) : mb_substr($kop, 0, $max - 1)) . '…';
}

/** De eerste zin of zinnen, voor boven aan de pagina. Geeft ook of daarmee alles al gezegd is. */
function beginVan(string $tekst, int $max = 170): array {
    $alineas = preg_split('/\R\s*\R/u', trim($tekst)) ?: [];
    $eerste = trim((string)($alineas[0] ?? ''));
    $eerste = trim((string)(preg_split('/\R(?=\s*' . EMOJI . ')/u', $eerste)[0] ?? '')); // tot aan de eerste regel met een teken
    if ($eerste === '' || preg_match('/^' . EMOJI . '/u', $eerste)) return ['', false];
    $vlak = zonderEmoji((string)preg_replace('/\s+/u', ' ', $eerste));
    $begin = '';
    foreach (preg_split('/(?<=[.!?…])\s+/u', $vlak) ?: [] as $zin) {
        // Een punt na een voorletter is geen einde van een zin: onder de 60 tekens lezen we door.
        if ($begin !== '' && mb_strlen($begin) >= 60 && mb_strlen($begin . ' ' . $zin) > $max) break;
        $begin = trim($begin . ' ' . $zin);
    }
    if (mb_strlen($begin) > $max + 30) $begin = kortAf($begin, $max);
    return [$begin, $begin === $vlak && !preg_match('/\R/u', trim($tekst))];
}

const DAGEN = [
    'nl' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'],
    'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    'sv' => ['söndag', 'måndag', 'tisdag', 'onsdag', 'torsdag', 'fredag', 'lördag'],
    'ru' => ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'],
];
const MAANDEN = [
    'nl' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
    'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'sv' => ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december'],
    'ru' => ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'],
];

function dagTekst(string $datum, string $taal): string {
    $d = new DateTimeImmutable($datum);
    $dag = DAGEN[$taal][(int)$d->format('w')];
    return $dag . ($taal === 'ru' ? ', ' : ' ') . $d->format('j') . ' ' . MAANDEN[$taal][(int)$d->format('n') - 1];
}

function tijdTekst(string $tijd, string $taal): string {
    return $taal === 'nl' || $taal === 'sv' ? str_replace(':', '.', $tijd) : $tijd;
}

function euro(float $bedrag, string $taal): string {
    $punt = $taal === 'en' ? '.' : ',';
    $getal = fmod($bedrag, 1.0) ? number_format($bedrag, 2, $punt, '') : (string)(int)$bedrag;
    return $taal === 'en' ? '€' . $getal : ($taal === 'nl' ? "€\u{a0}" . $getal : $getal . "\u{a0}€");
}

/** De prijs in één regel, bijvoorbeeld "€ 23 – € 32", of leeg als er (nog) geen is. */
function prijsTekst(array $m, string $taal): string {
    if (in_array($m['ticketMode'] ?? '', ['free', 'walkin'], true)) return WOORDEN[$taal]['gratis'];
    $prijzen = [];
    foreach ((array)($m['tiers'] ?? []) as $t) {
        $p = (float)str_replace(',', '.', (string)($t['price'] ?? ''));
        if ($p > 0) $prijzen[] = $p;
    }
    if (($m['ticketMode'] ?? '') !== 'paid' || !$prijzen) return '';
    return min($prijzen) === max($prijzen) ? euro(min($prijzen), $taal) : euro(min($prijzen), $taal) . ' – ' . euro(max($prijzen), $taal);
}

/*
 * De woorden per taal. 'js' gaat mee naar pagina.js. {n} en {x} worden daar en hier ingevuld.
 * Films en andere events delen alles, behalve de regels met een eigen woord voor beide.
 */
const WOORDEN = [
    'nl' => [
        'naam' => 'Nederlands', 'film' => 'Film', 'event' => 'Event', 'overFilm' => ['Over', 'de film.'], 'overEvent' => ['Over', 'het event.'],
        'onderdeel' => 'Onderdeel van', 'kaarten' => 'Kaarten', 'wanneer' => 'Wanneer', 'programma' => 'Het hele programma', 'verder' => 'Lees verder',
        'bestel' => 'Bestel kaarten', 'reserveer' => 'Reserveer gratis', 'elders' => 'Kaarten kopen', 'elderstip' => 'opent een andere site', 'gratis' => 'Gratis toegang',
        'inloop' => 'Loop gewoon binnen', 'volgt' => 'Kaartverkoop volgt', 'uitverkocht' => 'Uitverkocht', 'geannuleerd' => 'Geannuleerd',
        'geweest' => 'Geweest', 'locatie' => 'Locatie volgt', 'verplaatst' => 'Verplaatst. Eerst: {x}.', 'trailer' => 'Trailer', 'speel' => 'Speel de trailer',
        'poster' => 'Poster van {x}', 'talen' => 'Taal van deze pagina', 'geenjs' => 'Voor het bestellen is JavaScript nodig. Lukt dat niet, mail ons dan.',
        'form' => ['kop' => 'Je bestelling', 'soort' => 'Soort kaartje', 'aantal' => 'Aantal', 'naam' => 'Naam', 'mail' => 'E-mailadres', 'sluit' => 'Sluiten',
            'akkoord' => 'Ik ga akkoord met de {v} en heb de {p} gelezen.', 'v' => 'algemene voorwaarden', 'p' => 'privacyverklaring',
            'bedenktijd' => 'Kaartjes voor een vaste datum vallen niet onder de wettelijke bedenktijd.',
            'nieuws' => 'Houd mij op de hoogte van events in de Cineac.', 'nieuwsuitleg' => 'Je krijgt eerst een mail om dit te bevestigen. Afmelden kan altijd.'],
        'js' => ['naarBetaling' => 'Naar betaling', 'reserveer' => 'Reserveer', 'toegang' => 'Toegang', 'gratis' => 'gratis', 'totaal' => 'Totaal', 'nog' => 'nog {n}',
            'uitverkocht' => 'Uitverkocht', 'laden' => 'We kijken wat er nog vrij is…', 'bezig' => 'Even geduld…', 'doorsturen' => 'Je gaat naar de betaalpagina…',
            'vol' => 'Alle kaarten zijn weg.', 'gereserveerd' => 'Gereserveerd.', 'mailkomt' => 'Je kaartje komt per mail. Je nummer is {x}.',
            'nieuwsmail' => 'Bevestig ook de aanmelding voor de nieuwsbrief, via de link in de tweede mail.',
            'kijken' => 'We kijken of je betaling is gelukt…', 'betaald' => 'Betaald. Tot dan!', 'betaaldmail' => 'Je kaartje komt per mail.',
            'verwerkt' => 'Je betaling wordt nog verwerkt.', 'verwerktuitleg' => 'Zodra hij binnen is, krijg je je kaartje per mail. Je nummer is {x}.',
            'afgebroken' => 'Je hebt nog niet betaald.', 'afgebrokenuitleg' => 'Er is niets afgeschreven. Je kunt het hieronder opnieuw proberen.',
            'onvindbaar' => 'We konden je bestelling niet vinden. Mail ons als je wel hebt betaald.',
            'speel' => 'Speel de trailer', 'trailer' => 'Trailer van {x}',
            'fout' => 'Het lukt nu even niet. Probeer het zo nog eens.', 'fout400' => 'Controleer je naam, e-mailadres en aantal.',
            'fout409' => 'Dit aantal is niet meer vrij. Kies er minder.', 'fout429' => 'Er zijn net veel bestellingen gedaan. Probeer het over een uur opnieuw, of mail ons.']],
    'en' => [
        'naam' => 'English', 'film' => 'Film', 'event' => 'Event', 'overFilm' => ['About', 'the film.'], 'overEvent' => ['About', 'the event.'],
        'onderdeel' => 'Part of', 'kaarten' => 'Tickets', 'wanneer' => 'When', 'programma' => 'The full programme', 'verder' => 'Read on',
        'bestel' => 'Order tickets', 'reserveer' => 'Reserve for free', 'elders' => 'Buy tickets', 'elderstip' => 'opens another site', 'gratis' => 'Free entry',
        'inloop' => 'Just walk in', 'volgt' => 'Ticket sales coming soon', 'uitverkocht' => 'Sold out', 'geannuleerd' => 'Cancelled',
        'geweest' => 'Past', 'locatie' => 'Location to follow', 'verplaatst' => 'Moved. It was: {x}.', 'trailer' => 'Trailer', 'speel' => 'Play the trailer',
        'poster' => 'Poster for {x}', 'talen' => 'Language of this page', 'geenjs' => 'Ordering needs JavaScript. If that is a problem, please email us.',
        'form' => ['kop' => 'Your order', 'soort' => 'Ticket type', 'aantal' => 'Quantity', 'naam' => 'Name', 'mail' => 'Email address', 'sluit' => 'Close',
            'akkoord' => 'I accept the {v} and have read the {p}.', 'v' => 'terms and conditions (in Dutch)', 'p' => 'privacy statement (in Dutch)',
            'bedenktijd' => 'The statutory cooling-off period does not apply to tickets for a fixed date.',
            'nieuws' => 'Keep me posted about events at the Cineac.', 'nieuwsuitleg' => 'We first send you an email to confirm this. You can unsubscribe at any time.'],
        'js' => ['naarBetaling' => 'Go to payment', 'reserveer' => 'Reserve', 'toegang' => 'Admission', 'gratis' => 'free', 'totaal' => 'Total', 'nog' => '{n} left',
            'uitverkocht' => 'Sold out', 'laden' => 'Checking what is available…', 'bezig' => 'One moment…', 'doorsturen' => 'Taking you to the payment page…',
            'vol' => 'All tickets are gone.', 'gereserveerd' => 'Reserved.', 'mailkomt' => 'Your ticket is on its way by email. Your number is {x}.',
            'nieuwsmail' => 'Please also confirm the newsletter through the link in the second email.',
            'kijken' => 'Checking your payment…', 'betaald' => 'Paid. See you then!', 'betaaldmail' => 'Your ticket is on its way by email.',
            'verwerkt' => 'Your payment is still being processed.', 'verwerktuitleg' => 'As soon as it arrives we will email your ticket. Your number is {x}.',
            'afgebroken' => 'You have not paid yet.', 'afgebrokenuitleg' => 'Nothing was charged. You can try again below.',
            'onvindbaar' => 'We could not find your order. Email us if you did pay.',
            'speel' => 'Play the trailer', 'trailer' => 'Trailer for {x}',
            'fout' => 'Something went wrong. Please try again in a moment.', 'fout400' => 'Please check your name, email address and quantity.',
            'fout409' => 'That many tickets are no longer available. Please choose fewer.', 'fout429' => 'There have been many orders just now. Try again in an hour, or email us.']],
    'sv' => [
        'naam' => 'Svenska', 'film' => 'Film', 'event' => 'Evenemang', 'overFilm' => ['Om', 'filmen.'], 'overEvent' => ['Om', 'evenemanget.'],
        'onderdeel' => 'Del av', 'kaarten' => 'Biljetter', 'wanneer' => 'När', 'programma' => 'Hela programmet', 'verder' => 'Läs vidare',
        'bestel' => 'Beställ biljetter', 'reserveer' => 'Boka gratis', 'elders' => 'Köp biljetter', 'elderstip' => 'öppnar en annan webbplats', 'gratis' => 'Fri entré',
        'inloop' => 'Kom bara in', 'volgt' => 'Biljettförsäljningen startar snart', 'uitverkocht' => 'Slutsålt', 'geannuleerd' => 'Inställt',
        'geweest' => 'Har varit', 'locatie' => 'Plats meddelas', 'verplaatst' => 'Flyttat. Tidigare: {x}.', 'trailer' => 'Trailer', 'speel' => 'Spela trailern',
        'poster' => 'Affisch för {x}', 'talen' => 'Sidans språk', 'geenjs' => 'Beställningen kräver JavaScript. Mejla oss om det inte fungerar.',
        'form' => ['kop' => 'Din beställning', 'soort' => 'Biljettyp', 'aantal' => 'Antal', 'naam' => 'Namn', 'mail' => 'E-postadress', 'sluit' => 'Stäng',
            'akkoord' => 'Jag godkänner {v} och har läst {p}.', 'v' => 'de allmänna villkoren (på nederländska)', 'p' => 'integritetspolicyn (på nederländska)',
            'bedenktijd' => 'Biljetter till ett fast datum omfattas inte av ångerrätten.',
            'nieuws' => 'Håll mig uppdaterad om evenemang på Cineac.', 'nieuwsuitleg' => 'Du får först ett mejl för att bekräfta. Du kan alltid avsluta prenumerationen.'],
        'js' => ['naarBetaling' => 'Gå till betalning', 'reserveer' => 'Boka', 'toegang' => 'Entré', 'gratis' => 'gratis', 'totaal' => 'Totalt', 'nog' => '{n} kvar',
            'uitverkocht' => 'Slutsålt', 'laden' => 'Vi kollar vad som finns kvar…', 'bezig' => 'Ett ögonblick…', 'doorsturen' => 'Du skickas till betalsidan…',
            'vol' => 'Alla biljetter är slut.', 'gereserveerd' => 'Bokat.', 'mailkomt' => 'Din biljett kommer med e-post. Ditt nummer är {x}.',
            'nieuwsmail' => 'Bekräfta även nyhetsbrevet via länken i det andra mejlet.',
            'kijken' => 'Vi kontrollerar din betalning…', 'betaald' => 'Betalt. Vi ses!', 'betaaldmail' => 'Din biljett kommer med e-post.',
            'verwerkt' => 'Din betalning behandlas fortfarande.', 'verwerktuitleg' => 'När den har kommit in mejlar vi din biljett. Ditt nummer är {x}.',
            'afgebroken' => 'Du har inte betalat ännu.', 'afgebrokenuitleg' => 'Inget har dragits. Du kan försöka igen nedan.',
            'onvindbaar' => 'Vi hittade inte din beställning. Mejla oss om du har betalat.',
            'speel' => 'Spela trailern', 'trailer' => 'Trailer för {x}',
            'fout' => 'Något gick fel. Försök igen om en stund.', 'fout400' => 'Kontrollera namn, e-postadress och antal.',
            'fout409' => 'Så många biljetter finns inte kvar. Välj färre.', 'fout429' => 'Det har gjorts många beställningar nyss. Försök igen om en timme eller mejla oss.']],
    'ru' => [
        'naam' => 'Русский', 'film' => 'Фильм', 'event' => 'Событие', 'overFilm' => ['О', 'фильме.'], 'overEvent' => ['О', 'событии.'],
        'onderdeel' => 'Часть программы', 'kaarten' => 'Билеты', 'wanneer' => 'Когда', 'programma' => 'Вся программа', 'verder' => 'Читать дальше',
        'bestel' => 'Заказать билеты', 'reserveer' => 'Забронировать бесплатно', 'elders' => 'Купить билеты', 'elderstip' => 'откроется другой сайт', 'gratis' => 'Вход свободный',
        'inloop' => 'Просто приходите', 'volgt' => 'Продажа билетов скоро начнётся', 'uitverkocht' => 'Билеты распроданы', 'geannuleerd' => 'Отменено',
        'geweest' => 'Уже прошло', 'locatie' => 'Место будет объявлено', 'verplaatst' => 'Перенесено. Было: {x}.', 'trailer' => 'Трейлер', 'speel' => 'Смотреть трейлер',
        'poster' => 'Афиша: {x}', 'talen' => 'Язык страницы', 'geenjs' => 'Для заказа нужен JavaScript. Если не получается, напишите нам.',
        'form' => ['kop' => 'Ваш заказ', 'soort' => 'Тип билета', 'aantal' => 'Количество', 'naam' => 'Имя', 'mail' => 'Электронная почта', 'sluit' => 'Закрыть',
            'akkoord' => 'Я принимаю {v} и прочитал(а) {p}.', 'v' => 'общие условия (на нидерландском)', 'p' => 'политику конфиденциальности (на нидерландском)',
            'bedenktijd' => 'На билеты на определённую дату право отказа от покупки не распространяется.',
            'nieuws' => 'Сообщайте мне о событиях в Cineac.', 'nieuwsuitleg' => 'Сначала придёт письмо для подтверждения. Отписаться можно в любой момент.'],
        'js' => ['naarBetaling' => 'Перейти к оплате', 'reserveer' => 'Забронировать', 'toegang' => 'Вход', 'gratis' => 'бесплатно', 'totaal' => 'Итого', 'nog' => 'осталось {n}',
            'uitverkocht' => 'Распродано', 'laden' => 'Проверяем наличие билетов…', 'bezig' => 'Одну минуту…', 'doorsturen' => 'Переходим на страницу оплаты…',
            'vol' => 'Все билеты распроданы.', 'gereserveerd' => 'Забронировано.', 'mailkomt' => 'Билет придёт по электронной почте. Ваш номер: {x}.',
            'nieuwsmail' => 'Подтвердите и подписку на рассылку по ссылке во втором письме.',
            'kijken' => 'Проверяем оплату…', 'betaald' => 'Оплачено. До встречи!', 'betaaldmail' => 'Билет придёт по электронной почте.',
            'verwerkt' => 'Оплата ещё обрабатывается.', 'verwerktuitleg' => 'Как только она поступит, мы пришлём билет. Ваш номер: {x}.',
            'afgebroken' => 'Вы ещё не оплатили.', 'afgebrokenuitleg' => 'Деньги не списаны. Вы можете попробовать ещё раз ниже.',
            'onvindbaar' => 'Мы не нашли ваш заказ. Напишите нам, если вы его оплатили.',
            'speel' => 'Смотреть трейлер', 'trailer' => 'Трейлер: {x}',
            'fout' => 'Что-то пошло не так. Попробуйте ещё раз чуть позже.', 'fout400' => 'Проверьте имя, адрес почты и количество.',
            'fout409' => 'Столько билетов уже нет. Выберите меньше.', 'fout429' => 'Сейчас было много заказов. Попробуйте через час или напишите нам.']],
];
