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
        '<p>Deze link werkt niet (meer). Meld je opnieuw aan via de site, of mail naar <a href="mailto:Cineacamsterdam@gmail.com">Cineacamsterdam@gmail.com</a>.</p>');
}

if ($s['status'] !== 'confirmed') {
    db()->prepare("UPDATE subscribers SET status='confirmed', confirmed_at=?, unsubscribed_at=NULL WHERE id=?")
        ->execute([now(), $s['id']]);
}

if ($s['lang'] === 'en') {
    page('You are on the list', '<p>Thank you. We will keep you posted on the programme at the Cineac.</p>', 'en');
}
page('Je staat op de lijst', '<p>Dank je. We houden je op de hoogte van het programma in de Cineac.</p>');
