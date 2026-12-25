<?php
// De link uit de bevestigingsmail.
define('CINEAC_NB', 1);
require __DIR__ . '/lib.php';

$token = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? '');
$st = db()->prepare('SELECT * FROM subscribers WHERE token = ?');
$st->execute([$token]);
$s = $token ? $st->fetch() : false;

if (!$s) {
    page('Link niet gevonden',
        '<p>Deze link werkt niet (meer). Meld je opnieuw aan via de site, of mail naar <a href="mailto:cineacamsterdam@gmail.com">cineacamsterdam@gmail.com</a>.</p>');
}

// Wie zich heeft afgemeld, komt niet terug door een oude mail (of een virusscanner die de link daarin opent).
if ($s['status'] === 'unsubscribed') {
    $s['lang'] === 'en'
        ? page('You have unsubscribed', '<p>This link no longer works, because you have unsubscribed. Changed your mind? You can sign up again on the site.</p>', 'en')
        : page('Je bent afgemeld', '<p>Deze link werkt niet meer, omdat je je hebt afgemeld. Toch weer interesse? Meld je dan opnieuw aan op de site.</p>');
}

$welkom = false;
if ($s['status'] !== 'confirmed') {
    // De statusvoorwaarde maakt bevestigen atomair. Als dezelfde link kort na
    // elkaar wordt geopend, alleen het eerste verzoek verstuurt de welkomstmail.
    $bevestig = db()->prepare("UPDATE subscribers SET status='confirmed', confirmed_at=?, unsubscribed_at=NULL WHERE id=? AND status = 'pending'");
    $bevestig->execute([now(), $s['id']]);
    if ($bevestig->rowCount() > 0) {
        $s['status'] = 'confirmed';
        $s['confirmed_at'] = now();
        $s['unsubscribed_at'] = null;
        // Stuur de nieuwste mailing voor deze taal. De aflevering wordt in
        // deliveries vastgelegd, zodat mislukte pogingen beheer ze kan hervatten.
        $welkom = stuurActueleMailing($s);
    }
}

if ($s['lang'] === 'en') {
    page('You are on the list', '<p>Thank you. We will keep you posted on the programme at the Cineac.</p>' . ($welkom ? '<p>The latest newsletter is on its way.</p>' : ''), 'en');
}
page('Je staat op de lijst', '<p>Dank je. We houden je op de hoogte van het programma in de Cineac.</p>' . ($welkom ? '<p>De nieuwste nieuwsbrief is onderweg.</p>' : ''));
