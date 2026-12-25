<?php
// Aanmelden via het formulier op de site. Stuurt een bevestigingsmail (dubbele opt-in).
define('CINEAC_NB', 1);
require __DIR__ . '/lib.php';

$lang = lang_of($_POST['lang'] ?? 'nl');
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

function answer(bool $ok, string $msg, string $lang, bool $json, int $code = 400): never {
    if (!$ok) http_response_code($code);
    if ($json) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $title = $ok ? ($lang === 'en' ? 'Almost done' : 'Bijna klaar')
                 : ($lang === 'en' ? 'Something went wrong' : 'Dat ging niet goed');
    page($title, '<p>' . h($msg) . '</p>', $lang);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . ($lang === 'en' ? '/en/#programme' : '/#programma'));
    exit;
}

$okMsg = $lang === 'en'
    ? 'Check your inbox: we have sent you an email with a link to confirm.'
    : 'Kijk in je mail: we hebben je een link gestuurd om je aanmelding te bevestigen.';

// Honeypot: dit veld is onzichtbaar, alleen spambots vullen het in.
if (trim($_POST['website'] ?? '') !== '') answer(true, $okMsg, $lang, $wantsJson);

$email = trim($_POST['email'] ?? '');
$name  = clean_name($_POST['naam'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 200) {
    answer(false, $lang === 'en' ? 'That email address does not look right.' : 'Dat e-mailadres klopt niet helemaal.', $lang, $wantsJson);
}

if (!is_own_server() && !limit_ok('bezoeker', visitor_key(), NB_PER_BEZOEKER, 3600)) {
    answer(false, $lang === 'en'
        ? 'There have been many sign-ups from this connection. Please try again in an hour.'
        : 'Er zijn net veel aanmeldingen gedaan vanaf deze verbinding. Probeer het over een uur opnieuw.', $lang, $wantsJson, 429);
}

$db = db();
$st = $db->prepare('SELECT * FROM subscribers WHERE email = ?');
$st->execute([$email]);
$s = $st->fetch();

if ($s && $s['status'] === 'confirmed') {
    // Staat er al op. Zelfde antwoord, zodat niemand kan uitzoeken wie er op de lijst staat.
    answer(true, $okMsg, $lang, $wantsJson);
}

// Genoeg mail naar dit adres voor vandaag. Zelfde antwoord: de eerdere mail met de link is er al en werkt nog.
if (!limit_ok('ontvanger', mailbox_key($email), NB_PER_ONTVANGER, 86400)) answer(true, $okMsg, $lang, $wantsJson);

if ($s) {
    $db->prepare("UPDATE subscribers SET status='pending', name=COALESCE(NULLIF(?, ''), name), lang=?, unsubscribed_at=NULL WHERE id=?")
       ->execute([$name, $lang, $s['id']]);
} else {
    $db->prepare("INSERT INTO subscribers (email, name, lang, status, token, source, created_at) VALUES (?, ?, ?, 'pending', ?, 'site', ?)")
       ->execute([$email, $name, $lang, new_token(), now()]);
}
$st->execute([$email]);
$s = $st->fetch();

if (!send_confirmation($s)) {
    answer(false, $lang === 'en'
        ? 'We could not send the confirmation email. Please try again later, or write to cineacamsterdam@gmail.com.'
        : 'De bevestigingsmail kon niet worden verstuurd. Probeer het later nog eens, of mail naar cineacamsterdam@gmail.com.',
        $lang, $wantsJson);
}
answer(true, $okMsg, $lang, $wantsJson);
