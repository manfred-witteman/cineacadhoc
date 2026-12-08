<?php
// Afmelden. Een GET toont een knop (mailprogramma's openen links soms vanzelf);
// pas een POST meldt echt af. Ondersteunt ook one-click afmelden vanuit Gmail e.d.
define('CINEAC_NB', 1);
require __DIR__ . '/lib.php';

$token = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? $_POST['t'] ?? '');
$st = db()->prepare('SELECT * FROM subscribers WHERE token = ?');
$st->execute([$token]);
$s = $token ? $st->fetch() : false;

if (!$s) {
    page('Link niet gevonden',
        '<p>Deze afmeldlink werkt niet. Mail naar <a href="mailto:cineacamsterdam@gmail.com?subject=afmelden">cineacamsterdam@gmail.com</a>, dan halen we je van de lijst.</p>');
}
$en = $s['lang'] === 'en';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($s['status'] !== 'unsubscribed') {
        db()->prepare("UPDATE subscribers SET status='unsubscribed', unsubscribed_at=? WHERE id=?")
            ->execute([now(), $s['id']]);
    }
    if (($_POST['List-Unsubscribe'] ?? '') === 'One-Click') { http_response_code(200); exit; }
    $en ? page('Unsubscribed', '<p>You will no longer receive our emails. Changed your mind? You can sign up again on the site.</p>', 'en')
        : page('Afgemeld', '<p>Je krijgt geen mails meer van ons. Toch weer interesse? Je kunt je altijd opnieuw aanmelden op de site.</p>');
}

if ($s['status'] === 'unsubscribed') {
    $en ? page('Unsubscribed', '<p>You are already unsubscribed.</p>', 'en')
        : page('Afgemeld', '<p>Je bent al afgemeld.</p>');
}

$form = '<form method="post"><input type="hidden" name="t" value="' . h($token) . '"><button>'
      . ($en ? 'Unsubscribe ' : 'Meld ') . h($s['email']) . ($en ? '' : ' af') . '</button></form>';
$en ? page('Unsubscribe', '<p>Do you no longer want to hear about the Cineac programme?</p>' . $form, 'en')
    : page('Afmelden', '<p>Wil je niet meer op de hoogte gehouden worden van het programma van de Cineac?</p>' . $form);
