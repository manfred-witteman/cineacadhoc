<?php
// Gedeelde code voor de nieuwsbrief van de Cineac.
// Dit bestand wordt alleen ingeladen door de andere scripts, nooit direct opgevraagd.
if (!defined('CINEAC_NB')) { http_response_code(404); exit; }

const NB_ADMIN_EMAIL = 'manfred@cineac.amsterdam';
const NB_FROM_EMAIL  = 'manfred@cineac.amsterdam';
const NB_FROM_NAME   = 'Cineac Amsterdam';
const NB_SITE        = 'https://www.cineac.amsterdam';
const NB_HOSTS       = ['cineac.amsterdam', 'www.cineac.amsterdam'];

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Amsterdam');

/* ---------- opslag ---------- */

// De database staat buiten de webmap en buiten de Git-repo, zodat niemand
// hem kan downloaden en een nieuwe deploy hem niet overschrijft.
// Op Plesk is dat de map "private" naast httpdocs.
function nb_data_dir(): string {
    $env = getenv('CINEAC_DATA');
    if ($env) return rtrim($env, '/');
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
    $vhost = dirname($root);
    foreach ([$vhost . '/private', $vhost . '/cineac-data'] as $dir) {
        if (is_dir($dir) && is_writable($dir)) return $dir;
    }
    $dir = $vhost . '/cineac-data';
    if (@mkdir($dir, 0700, true)) return $dir;
    http_response_code(500);
    exit('Geen schrijfbare map voor de database gevonden buiten de webmap.');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . nb_data_dir() . '/cineac-nieuwsbrief.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS subscribers (
            id INTEGER PRIMARY KEY,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            name TEXT NOT NULL DEFAULT '',
            lang TEXT NOT NULL DEFAULT 'nl',
            status TEXT NOT NULL DEFAULT 'pending',   -- pending | confirmed | unsubscribed
            token TEXT NOT NULL UNIQUE,
            source TEXT NOT NULL DEFAULT 'site',
            created_at TEXT NOT NULL,
            confirmed_at TEXT,
            unsubscribed_at TEXT
        );
        CREATE TABLE IF NOT EXISTS admin_tokens (
            token TEXT PRIMARY KEY,
            created_at INTEGER NOT NULL,
            expires_at INTEGER NOT NULL,
            used INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS mailings (
            id INTEGER PRIMARY KEY,
            subject TEXT NOT NULL,
            body TEXT NOT NULL,
            body_html TEXT NOT NULL DEFAULT '',
            subject_en TEXT NOT NULL DEFAULT '',
            body_en TEXT NOT NULL DEFAULT '',
            body_html_en TEXT NOT NULL DEFAULT '',
            audience TEXT NOT NULL,
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS deliveries (
            mailing_id INTEGER NOT NULL,
            subscriber_id INTEGER NOT NULL,
            sent_at TEXT NOT NULL,
            ok INTEGER NOT NULL,
            PRIMARY KEY (mailing_id, subscriber_id)
        );
        CREATE TABLE IF NOT EXISTS limits (
            what TEXT NOT NULL,
            key_hash TEXT NOT NULL,
            attempts INTEGER NOT NULL,
            started_at INTEGER NOT NULL,
            PRIMARY KEY (what, key_hash)
        );
    ");
    $mailingColumns = array_column($pdo->query('PRAGMA table_info(mailings)')->fetchAll(), 'name');
    if (!in_array('body_html', $mailingColumns, true)) {
        $pdo->exec("ALTER TABLE mailings ADD COLUMN body_html TEXT NOT NULL DEFAULT ''");
    }
    foreach (['subject_en' => 'TEXT NOT NULL DEFAULT \'\'', 'body_en' => 'TEXT NOT NULL DEFAULT \'\'', 'body_html_en' => 'TEXT NOT NULL DEFAULT \'\''] as $column => $definition) {
        if (!in_array($column, $mailingColumns, true)) $pdo->exec("ALTER TABLE mailings ADD COLUMN $column $definition");
    }
    return $pdo;
}

function now(): string { return date('Y-m-d H:i:s'); }
function new_token(): string { return bin2hex(random_bytes(24)); }

/* ---------- limieten op mail ---------- */

// Zonder limiet kan iemand via het formulier onbeperkt mail naar andermans adres laten sturen. Dat is vervelend
// voor die persoon, en onze eigen mail belandt daarna in de spam.
const NB_PER_ONTVANGER = 3;        // bevestigingsmails per adres per dag
const NB_PER_BEZOEKER  = 10;       // aanmeldingen per internetadres per uur; ruim, want een zaal deelt één wifi
const NB_LOGIN_PER_BEZOEKER = 5;   // inloglinks per internetadres per uur

// Events meldt bezoekers aan die bij een reservering het vinkje zetten. Die komen allemaal van het adres van de
// server zelf; Events begrenst ze daar per bezoeker. De limiet per ontvanger geldt hier ook voor hen.
const NB_EIGEN_SERVER = ['45.82.191.234', '2a0e:7280:0:191:234:777:0:1'];

/** Telt één poging en zegt of die nog mag. Bewaart alleen een afdruk van het adres, hooguit een dag of twee. */
function limit_ok(string $what, string $key, int $max, int $seconds): bool {
    $db = db();
    $now = time();
    $hash = hash('sha256', $key);
    // Eén opdracht die telt én het venster ververst: ook bij veel verzoeken tegelijk telt elke poging mee.
    $db->prepare('INSERT INTO limits (what, key_hash, attempts, started_at) VALUES (:w, :k, 1, :n)
                  ON CONFLICT (what, key_hash) DO UPDATE SET
                    attempts   = CASE WHEN started_at <= :oud THEN 1 ELSE attempts + 1 END,
                    started_at = CASE WHEN started_at <= :oud THEN :n ELSE started_at END')
       ->execute([':w' => $what, ':k' => $hash, ':n' => $now, ':oud' => $now - $seconds]);
    $st = $db->prepare('SELECT attempts FROM limits WHERE what=? AND key_hash=?');
    $st->execute([$what, $hash]);
    $n = (int)$st->fetchColumn();
    if (random_int(1, 50) === 1) $db->prepare('DELETE FROM limits WHERE started_at < ?')->execute([$now - 86400]);
    return $n <= $max;
}

/** Het internetadres van de bezoeker. Bij IPv6 het blok van één aansluiting: daarbinnen kan iemand eindeloos wisselen. */
function visitor_key(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $bin = @inet_pton($ip);
    return $bin !== false && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) : $ip;
}

function is_own_server(): bool {
    $bin = @inet_pton((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    foreach (NB_EIGEN_SERVER as $ip) if ($bin !== false && $bin === inet_pton($ip)) return true;
    return false;
}

/** De mailbox achter een adres: naam+iets@ en bij Gmail ook n.a.a.m@ komen in dezelfde bus. */
function mailbox_key(string $email): string {
    [$local, $domain] = explode('@', strtolower($email), 2) + ['', ''];
    $local = explode('+', $local, 2)[0];
    if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) { $local = str_replace('.', '', $local); $domain = 'gmail.com'; }
    return $local . '@' . $domain;
}

/** Een cel voor de CSV. Excel voert een cel die met = + - of @ begint uit als formule; een ' ervoor maakt er tekst van. */
function csv_cell(?string $s): string {
    $s = (string)$s;
    return $s !== '' && strpbrk($s[0], "=+-@\t\r") !== false ? "'" . $s : $s;
}

/* ---------- adressen en links ---------- */

// Links in mails altijd naar een bekende host, nooit naar wat er in de
// Host-header staat (anders kan iemand een inloglink naar een eigen site laten wijzen).
function nb_base(): string {
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $hostname = preg_replace('/:\d+$/', '', $host);
    if (in_array($hostname, NB_HOSTS, true)) return 'https://' . $host . '/nieuwsbrief';
    if (in_array($hostname, ['localhost', '127.0.0.1'], true)) return 'http://' . $host . '/nieuwsbrief';
    return NB_SITE . '/nieuwsbrief';
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function lang_of(?string $l): string { return in_array(strtolower((string)$l), ['en', 'ru', 'sv'], true) ? 'en' : 'nl'; }

function clean_name(string $n): string {
    $n = trim(preg_replace('/\s+/u', ' ', strip_tags($n)));
    return mb_substr($n, 0, 120);
}

/* ---------- mail ---------- */

function nb_mail(string $to, string $subject, string $body, array $extra = []): bool {
    if (getenv('CINEAC_MAIL_LOG')) {   // alleen voor lokaal testen
        file_put_contents(getenv('CINEAC_MAIL_LOG'),
            "TO: $to\nSUBJECT: $subject\n" . implode("\n", $extra) . "\n\n$body\n=====\n", FILE_APPEND);
        return true;
    }
    $headers = array_merge([
        'From: ' . mb_encode_mimeheader(NB_FROM_NAME, 'UTF-8', 'Q') . ' <' . NB_FROM_EMAIL . '>',
        'Reply-To: ' . NB_FROM_EMAIL,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@cineac.amsterdam>',
    ], $extra);
    return mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'Q'), $body,
        implode("\r\n", $headers), '-f' . NB_FROM_EMAIL);
}

function nb_mail_html(string $to, string $subject, string $body, string $html, array $extra = []): bool {
    if (getenv('CINEAC_MAIL_LOG')) {
        file_put_contents(getenv('CINEAC_MAIL_LOG'),
            "TO: $to\nSUBJECT: $subject\n" . implode("\n", $extra) . "\n\nTEXT\n$body\n\nHTML\n$html\n=====\n", FILE_APPEND);
        return true;
    }
    $boundary = 'cineac-' . bin2hex(random_bytes(16));
    $headers = array_merge([
        'From: ' . mb_encode_mimeheader(NB_FROM_NAME, 'UTF-8', 'Q') . ' <' . NB_FROM_EMAIL . '>',
        'Reply-To: ' . NB_FROM_EMAIL,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@cineac.amsterdam>',
    ], $extra);
    $message = '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body))
        . '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . '--' . $boundary . "--\r\n";
    return mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'Q'), $message, implode("\r\n", $headers), '-f' . NB_FROM_EMAIL);
}

function signature(): string {
    return "Cineac Amsterdam\nReguliersbreestraat 31\nwww.cineac.amsterdam";
}

// Zonder de naam: die heeft een onbekende ingevuld, en zo kon hij eigen tekst en links naar een ander laten mailen.
function send_confirmation(array $s): bool {
    $url = nb_base() . '/bevestig.php?t=' . $s['token'];
    if ($s['lang'] === 'en') {
        $subject = 'Please confirm your subscription to the Cineac';
        $body = "Hello,\n\n"
              . "Click the link below to confirm. Then we'll keep you posted on the programme at the Cineac.\n\n"
              . "$url\n\n"
              . "Didn't sign up? Then you can ignore this email.\n\n" . signature();
    } else {
        $subject = 'Bevestig je aanmelding voor de Cineac';
        $body = "Hallo,\n\n"
              . "Klik op de link hieronder om je aanmelding te bevestigen. Dan houden we je op de hoogte van het programma in de Cineac.\n\n"
              . "$url\n\n"
              . "Heb je je niet aangemeld? Dan kun je deze mail negeren.\n\n" . signature();
    }
    return nb_mail($s['email'], $subject, $body);
}

// Een mailing aan één persoon: {naam} wordt de naam, plus een afmeldregel onderaan.
function personalise(string $text, array $s): string {
    $name = $s['name'];
    $text = $name !== '' ? str_replace('{naam}', $name, $text)
                         : preg_replace('/ ?\{naam\}/u', '', $text);
    return $text;
}

function mailing_footer(array $s): string {
    $url = nb_base() . '/afmelden.php?t=' . $s['token'];
    return $s['lang'] === 'en'
        ? "\n\n--\nYou are receiving this because you asked to be kept posted on the Cineac programme.\nUnsubscribe: $url"
        : "\n\n--\nJe krijgt deze mail omdat je op de hoogte wilt blijven van het programma van de Cineac.\nAfmelden: $url";
}

function mailing_html_footer(array $s): string {
    $url = nb_base() . '/afmelden.php?t=' . rawurlencode((string)($s['token'] ?? ''));
    $language = ($s['lang'] ?? 'nl') === 'en';
    $reason = $language
        ? 'You are receiving this because you asked to be kept posted on the Cineac programme.'
        : 'Je krijgt deze mail omdat je op de hoogte wilt blijven van het programma van de Cineac.';
    $unsubscribe = $language ? 'Unsubscribe' : 'Afmelden';
    return '<div style="margin-top:24px;padding-top:14px;border-top:1px solid #ccc;font:12px/1.5 Arial,sans-serif;color:#666">'
        . '<p style="margin:0 0 8px">' . h($reason) . '</p>'
        . '<p style="margin:0"><a href="' . h($url) . '" style="color:#555;text-decoration:underline">' . h($unsubscribe) . '</a></p>'
        . '</div>';
}

function mailing_send_to(array $subscriber, string $subject, string $body, string $bodyHtml = ''): bool {
    $subject = personalise($subject, $subscriber);
    $text = personalise($body, $subscriber) . mailing_footer($subscriber);
    if (trim($bodyHtml) === '') return nb_mail($subscriber['email'], $subject, $text, unsubscribe_headers($subscriber));

    $name = trim((string)($subscriber['name'] ?? ''));
    $html = $name !== '' ? str_replace('{naam}', h($name), $bodyHtml) : preg_replace('/ ?\{naam\}/u', '', $bodyHtml);
    $unsubscribeUrl = nb_base() . '/afmelden.php?t=' . rawurlencode((string)($subscriber['token'] ?? ''));
    $hasUnsubscribeLink = str_contains($html, '{{unsubscribe_url}}') || str_contains($html, '{$unsubscribe}');
    $html = str_replace('{{unsubscribe_url}}', h($unsubscribeUrl), $html);
    // Older HTML exported by the Events editor used the provider-neutral placeholder.
    $html = str_replace('{$unsubscribe}', h($unsubscribeUrl), $html);
    if (!$hasUnsubscribeLink) $html .= mailing_html_footer($subscriber);
    return nb_mail_html($subscriber['email'], $subject, $text, $html, unsubscribe_headers($subscriber));
}

// Select the language-specific copy from a bilingual mailing. Older mailings
// have no English fields, so they keep their original behaviour.
function mailing_variant(array $mailing, string $language): array {
    if ($language === 'en'
        && trim((string)($mailing['subject_en'] ?? '')) !== ''
        && trim((string)($mailing['body_en'] ?? '')) !== '') {
        return [
            (string)$mailing['subject_en'],
            (string)$mailing['body_en'],
            (string)($mailing['body_html_en'] ?? ''),
        ];
    }
    return [
        (string)($mailing['subject'] ?? ''),
        (string)($mailing['body'] ?? ''),
        (string)($mailing['body_html'] ?? ''),
    ];
}

function mailing_send_variant_to(array $subscriber, array $mailing): bool {
    $language = lang_of($subscriber['lang'] ?? 'nl') === 'en' ? 'en' : 'nl';
    [$subject, $body, $bodyHtml] = mailing_variant($mailing, $language);
    return mailing_send_to($subscriber, $subject, $body, $bodyHtml);
}

// Alleen de directe link, geen mailto: Apple Mail koos anders de mailroute, en die afmeldingen
// belandden als losse mail in een postvak dat niemand automatisch uitleest.
function unsubscribe_headers(array $s): array {
    $url = nb_base() . '/afmelden.php?t=' . $s['token'];
    return [
        'List-Unsubscribe: <' . $url . '>',
        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
    ];
}

// Stuur een nieuwe bevestigde abonnee de nieuwste mailing die voor diens taal
// is bedoeld. Dezelfde deliveryregistratie wordt ook door beheer.php gebruikt,
// zodat mislukte verzendingen daar opnieuw geprobeerd kunnen worden.
function stuurActueleMailing(array $subscriber): bool {
    if (($subscriber['status'] ?? '') !== 'confirmed') return false;

    $db = db();
    $st = $db->prepare("SELECT * FROM mailings WHERE audience = 'all' OR audience = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$subscriber['lang'] === 'en' ? 'en' : 'nl']);
    $mailing = $st->fetch();
    if (!$mailing) return false;

    $done = $db->prepare('SELECT ok FROM deliveries WHERE mailing_id=? AND subscriber_id=?');
    $done->execute([$mailing['id'], $subscriber['id']]);
    if ((int)$done->fetchColumn() === 1) return false;

    $ok = mailing_send_variant_to($subscriber, $mailing);
    $record = $db->prepare('INSERT OR REPLACE INTO deliveries (mailing_id, subscriber_id, sent_at, ok) VALUES (?, ?, ?, ?)');
    $record->execute([$mailing['id'], $subscriber['id'], now(), $ok ? 1 : 0]);
    return $ok;
}

/* ---------- pagina's ---------- */

function page(string $title, string $html, string $lang = 'nl'): never {
    $home = $lang === 'en' ? '/en/' : '/';
    $back = $lang === 'en' ? 'Back to the Cineac' : 'Terug naar de Cineac';
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex">'
       . '<title>' . h($title) . ' – Cineac</title><style>' . page_css() . '</style></head><body><main>'
       . '<h1>' . h($title) . '</h1>' . $html
       . '<p class="back"><a href="' . $home . '">' . $back . '</a></p></main></body></html>';
    exit;
}

function page_css(): string {
    return <<<CSS
:root{--ink:#120E0A;--soot:#1E1812;--umber:#4A3A2A;--sepia:#9C8261;--paper:#EFE5D2;--tube:#FFF3DC;--glow:#E8B979;
--text:"Futura","Futura PT","Jost","Century Gothic","Avenir Next",sans-serif}
*{box-sizing:border-box}
body{margin:0;background:var(--ink);color:var(--paper);font-family:var(--text);font-size:1.0625rem;line-height:1.6;-webkit-font-smoothing:antialiased}
main{width:min(760px,100% - 2.5rem);margin:4rem auto}
h1{color:var(--tube);font-weight:500;letter-spacing:.02em}
h2{color:var(--tube);font-weight:500;margin-top:2.5rem}
a{color:var(--glow)}
.back{margin-top:3rem}
button,.button{font:inherit;display:inline-block;padding:.6rem 1.1rem;border:1px solid var(--glow);background:transparent;color:var(--tube);cursor:pointer;text-decoration:none}
button:hover,.button:hover{background:rgba(232,185,121,.14)}
button.small{padding:.2rem .6rem;font-size:.85rem}
input,textarea,select{font:inherit;width:100%;padding:.55rem .7rem;background:var(--soot);color:var(--paper);border:1px solid var(--umber)}
textarea{min-height:12rem}
label{display:block;margin:1rem 0 .3rem;color:var(--sepia)}
table{width:100%;border-collapse:collapse;font-size:.9rem;margin-top:1rem}
th,td{text-align:left;padding:.4rem .5rem;border-bottom:1px solid var(--umber);vertical-align:top}
th{color:var(--sepia);font-weight:400}
.note{color:var(--sepia);font-size:.9rem}
.flash{border-left:3px solid var(--glow);padding:.5rem 1rem;background:var(--soot)}
.mailing-progress{display:flex;align-items:center;gap:.7rem;margin:1rem 0;padding:.75rem 1rem;border-left:3px solid var(--glow);background:var(--soot);color:var(--paper)}
.mailing-progress[hidden]{display:none}
.mailing-spinner{flex:0 0 1.1rem;width:1.1rem;height:1.1rem;border:2px solid var(--umber);border-top-color:var(--glow);border-radius:50%;animation:mailing-spin .75s linear infinite}
@keyframes mailing-spin{to{transform:rotate(360deg)}}
@media(prefers-reduced-motion:reduce){.mailing-spinner{animation-duration:1.5s}}
.row{display:flex;gap:1rem;flex-wrap:wrap;align-items:center;margin-top:1rem}
.status-pending{color:var(--sepia)}.status-unsubscribed{color:var(--umber)}
CSS;
}
