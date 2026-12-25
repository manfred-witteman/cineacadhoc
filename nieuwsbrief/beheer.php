<?php
// Beheer van de nieuwsbrief. Inloggen gaat zonder wachtwoord: je krijgt een
// eenmalige inloglink in de mailbox van manfred@cineac.amsterdam.
define('CINEAC_NB', 1);
require __DIR__ . '/lib.php';

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_name('cineac_beheer');
session_set_cookie_params(['lifetime' => 0, 'path' => '/nieuwsbrief/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$db = db();
$self = 'beheer.php';

function flash(string $m): void { $_SESSION['flash'][] = $m; }
function back(string $to = 'beheer.php'): never { header('Location: ' . $to); exit; }

/* ---------- inloggen ---------- */

if (isset($_GET['login'])) {
    $t = preg_replace('/[^a-f0-9]/', '', $_GET['login']);
    $st = $db->prepare('SELECT * FROM admin_tokens WHERE token = ?');
    $st->execute([$t]);
    $row = $st->fetch();
    if ($row && !$row['used'] && $row['expires_at'] > time()) {
        $db->prepare('UPDATE admin_tokens SET used = 1 WHERE token = ?')->execute([$t]);
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['csrf'] = new_token();
        back();
    }
    page('Inloglink verlopen', '<p>Deze inloglink is al gebruikt of verlopen. <a href="' . $self . '">Vraag een nieuwe aan.</a></p>');
}

if (empty($_SESSION['admin'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
        $last = (int)$db->query('SELECT MAX(created_at) FROM admin_tokens')->fetchColumn();
        if (time() - $last < 60) {
            page('Even geduld', '<p>Er is net al een inloglink verstuurd naar ' . h(NB_ADMIN_EMAIL) . '. Kijk in die mailbox.</p>');
        }
        if (!limit_ok('inloglink', visitor_key(), NB_LOGIN_PER_BEZOEKER, 3600)) {
            http_response_code(429);
            page('Even geduld', '<p>Er zijn net te veel inloglinks aangevraagd. Probeer het over een uur opnieuw.</p>');
        }
        $t = new_token();
        $db->prepare('INSERT INTO admin_tokens (token, created_at, expires_at) VALUES (?, ?, ?)')
           ->execute([$t, time(), time() + 15 * 60]);
        $db->exec('DELETE FROM admin_tokens WHERE expires_at < ' . (time() - 86400));
        nb_mail(NB_ADMIN_EMAIL, 'Inloglink voor het beheer van de Cineac-nieuwsbrief',
            "Klik op deze link om in te loggen. Hij werkt één keer en een kwartier lang.\n\n"
            . nb_base() . '/beheer.php?login=' . $t
            . "\n\nHeb je dit niet zelf aangevraagd? Dan kun je deze mail negeren.");
        page('Inloglink verstuurd', '<p>Kijk in de mailbox van ' . h(NB_ADMIN_EMAIL) . '. De link werkt een kwartier.</p>');
    }
    page('Beheer nieuwsbrief',
        '<p>Je krijgt een inloglink in de mailbox van ' . h(NB_ADMIN_EMAIL) . '.</p>'
        . '<form method="post"><input type="hidden" name="action" value="login"><button>Stuur inloglink</button></form>');
}

/* ---------- vanaf hier ingelogd ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Ongeldig formulier, herlaad de pagina.'); }
    $action = $_POST['action'] ?? '';

    if ($action === 'logout') { session_destroy(); back(); }

    if ($action === 'import') {
        $added = 0; $skipped = [];
        $ins = $db->prepare("INSERT OR IGNORE INTO subscribers (email, name, lang, status, token, source, created_at, confirmed_at)
                             VALUES (?, ?, ?, 'confirmed', ?, 'import', ?, ?)");
        foreach (preg_split('/\R/', $_POST['lines'] ?? '') as $line) {
            if (trim($line) === '') continue;
            if (!preg_match('/[^\s<>,;"\']+@[^\s<>,;"\']+/', $line, $m) || !filter_var($m[0], FILTER_VALIDATE_EMAIL)) { $skipped[] = trim($line); continue; }
            $lang = preg_match('/\[en\]/i', $line) ? 'en' : 'nl';
            $name = clean_name(trim(str_replace([$m[0], '[en]', '[EN]', '[nl]', '[NL]', '<', '>', '"', ',', ';'], ' ', $line)));
            $ins->execute([$m[0], $name, $lang, new_token(), now(), now()]);
            if ($ins->rowCount()) $added++; else $skipped[] = $m[0] . ' (staat er al op)';
        }
        flash("$added toegevoegd." . ($skipped ? ' Overgeslagen: ' . implode(', ', $skipped) : ''));
        back();
    }

    if ($action === 'unsub' || $action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'unsub') $db->prepare("UPDATE subscribers SET status='unsubscribed', unsubscribed_at=? WHERE id=?")->execute([now(), $id]);
        else { $db->prepare('DELETE FROM subscribers WHERE id=?')->execute([$id]); $db->prepare('DELETE FROM deliveries WHERE subscriber_id=?')->execute([$id]); }
        flash($action === 'unsub' ? 'Afgemeld.' : 'Verwijderd.');
        back();
    }

    if ($action === 'test' || $action === 'send') {
        $subject = trim($_POST['subject'] ?? '');
        $body = str_replace("\r\n", "\n", trim($_POST['body'] ?? ''));
        $bodyHtml = trim((string)($_POST['body_html'] ?? ''));
        $subjectEn = trim($_POST['subject_en'] ?? '');
        $bodyEn = str_replace("\r\n", "\n", trim($_POST['body_en'] ?? ''));
        $bodyHtmlEn = trim((string)($_POST['body_html_en'] ?? ''));
        if (strlen($bodyHtml) > 250000) { flash('De HTML-opmaak is te groot (maximaal 250 KB).'); back(); }
        if (strlen($bodyHtmlEn) > 250000) { flash('De Engelse HTML-opmaak is te groot (maximaal 250 KB).'); back(); }
        $aud = in_array($_POST['audience'] ?? '', ['all', 'nl', 'en'], true) ? $_POST['audience'] : 'all';
        $_SESSION['draft'] = compact('subject', 'body', 'bodyHtml', 'subjectEn', 'bodyEn', 'bodyHtmlEn', 'aud');
        if (($aud === 'all' || $aud === 'nl') && ($subject === '' || $body === '')) {
            flash('Vul onderwerp en tekst voor de Nederlandse versie in.'); back();
        }
        if (($aud === 'all' || $aud === 'en') && ($subjectEn === '' || $bodyEn === '')) {
            flash('Vul onderwerp en tekst voor de Engelse versie in.'); back();
        }

        if ($action === 'test') {
            $to = trim($_POST['test_to'] ?? '') ?: NB_ADMIN_EMAIL;
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { flash('Dat testadres klopt niet.'); back(); }
            $_SESSION['test_to'] = $to;
            // Bij 'all' test je de Nederlandse en Engelse uitvoering apart.
            $talen = $aud === 'all' ? ['nl', 'en'] : [$aud];
            $resultaten = [];
            foreach ($talen as $taal) {
                [$testSubject, $testBody, $testHtml] = mailing_variant([
                    'subject' => $subject, 'body' => $body, 'body_html' => $bodyHtml,
                    'subject_en' => $subjectEn, 'body_en' => $bodyEn, 'body_html_en' => $bodyHtmlEn,
                ], $taal);
                // Geen [TEST] bij een mail-testeradres, zodat die de echte mail ziet.
                $prefix = $to === NB_ADMIN_EMAIL ? '[TEST] ' : '';
                $fake = ['name' => 'Manfred', 'lang' => $taal, 'token' => 'test-' . $taal, 'email' => $to];
                $ok = mailing_send_to($fake, $prefix . $testSubject, $testBody, $testHtml);
                $resultaten[] = ($taal === 'en' ? 'Engelse' : 'Nederlandse') . ' testmail ' . ($ok ? 'verstuurd' : 'mislukt');
            }
            flash(implode(' · ', $resultaten) . ' naar ' . $to . '.');
            back();
        }

        if (empty($_POST['zeker'])) { flash('Vink eerst aan dat je het zeker weet.'); back(); }
        $db->prepare('INSERT INTO mailings (subject, body, body_html, subject_en, body_en, body_html_en, audience, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$subject, $body, $bodyHtml, $subjectEn, $bodyEn, $bodyHtmlEn, $aud, now()]);
        $mid = (int)$db->lastInsertId();
        [$sent, $failed] = run_mailing($mid);
        unset($_SESSION['draft']);
        flash("Verstuurd: $sent." . ($failed ? " Mislukt: $failed (opnieuw proberen kan bij Verzonden mailings)." : ''));
        back();
    }

    if ($action === 'resume') {
        [$sent, $failed] = run_mailing((int)($_POST['id'] ?? 0));
        flash("Opnieuw geprobeerd. Verstuurd: $sent, mislukt: $failed.");
        back();
    }
}

function recipients(string $aud): array {
    $sql = "SELECT * FROM subscribers WHERE status='confirmed'" . ($aud === 'all' ? '' : ' AND lang = ' . db()->quote($aud)) . ' ORDER BY id';
    return db()->query($sql)->fetchAll();
}

// Verstuurt een mailing aan iedereen die hem nog niet (goed) gekregen heeft.
function run_mailing(int $mid): array {
    $db = db();
    $st = $db->prepare('SELECT * FROM mailings WHERE id=?'); $st->execute([$mid]);
    $m = $st->fetch();
    if (!$m) return [0, 0];
    @set_time_limit(0); ignore_user_abort(true);
    $done = $db->prepare('SELECT ok FROM deliveries WHERE mailing_id=? AND subscriber_id=?');
    $rec = $db->prepare('INSERT OR REPLACE INTO deliveries (mailing_id, subscriber_id, sent_at, ok) VALUES (?, ?, ?, ?)');
    $sent = 0; $failed = 0;
    foreach (recipients($m['audience']) as $s) {
        $done->execute([$mid, $s['id']]);
        if ((int)$done->fetchColumn() === 1) continue;
        $ok = mailing_send_variant_to($s, $m);
        $rec->execute([$mid, $s['id'], now(), $ok ? 1 : 0]);
        $ok ? $sent++ : $failed++;
        usleep(150000);
    }
    return [$sent, $failed];
}

/* ---------- export ---------- */

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="cineac-nieuwsbrief-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'naam', 'taal', 'status', 'bron', 'aangemeld', 'bevestigd', 'afgemeld']);
    foreach ($db->query('SELECT * FROM subscribers ORDER BY id') as $s) {
        fputcsv($out, [csv_cell($s['email']), csv_cell($s['name']), $s['lang'], $s['status'], $s['source'], $s['created_at'], $s['confirmed_at'], $s['unsubscribed_at']]);
    }
    exit;
}

/* ---------- pagina ---------- */

$csrf = '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
$html = '';
foreach ($_SESSION['flash'] ?? [] as $f) $html .= '<p class="flash">' . h($f) . '</p>';
unset($_SESSION['flash']);

$counts = $db->query("SELECT status, lang, COUNT(*) n FROM subscribers GROUP BY status, lang")->fetchAll();
$c = ['confirmed' => 0, 'pending' => 0, 'unsubscribed' => 0, 'nl' => 0, 'en' => 0];
foreach ($counts as $r) { $c[$r['status']] += $r['n']; if ($r['status'] === 'confirmed') $c[$r['lang']] += $r['n']; }
$html .= "<p><b>{$c['confirmed']}</b> op de lijst ({$c['nl']} Nederlands, {$c['en']} Engels), "
       . "{$c['pending']} nog niet bevestigd, {$c['unsubscribed']} afgemeld. "
       . '<a href="?export=csv">Download als CSV</a></p>';

// Aanmeldingen die na twee dagen nog niet bevestigd zijn: vaak een teken dat de bevestigingsmail in de spam belandt.
$stale = (int)$db->query("SELECT COUNT(*) FROM subscribers WHERE status='pending' AND created_at < '" . date('Y-m-d H:i:s', time() - 2 * 86400) . "'")->fetchColumn();
$recent = (int)$db->query("SELECT COUNT(*) FROM subscribers WHERE source='site' AND created_at >= '" . date('Y-m-d H:i:s', time() - 30 * 86400) . "'")->fetchColumn();
if ($stale > 0) {
    $html .= '<p class="flash">Let op: ' . $stale . ' aanmelding' . ($stale === 1 ? ' is' : 'en zijn') . ' al meer dan twee dagen niet bevestigd'
           . ($recent ? " (van de $recent aanmeldingen via de site in de afgelopen maand)" : '')
           . '. Komt dat vaker voor, dan valt de bevestigingsmail waarschijnlijk in de spam.</p>';
}

// Mailing opstellen
$d = $_SESSION['draft'] ?? ['subject' => '', 'body' => '', 'bodyHtml' => '', 'subjectEn' => '', 'bodyEn' => '', 'bodyHtmlEn' => '', 'aud' => 'all'];
$opt = fn($v, $l) => '<option value="' . $v . '"' . ($d['aud'] === $v ? ' selected' : '') . ">$l</option>";
$html .= '<h2>Mail versturen</h2><form id="mailingForm" method="post">' . $csrf
    . '<h3>Nederlands</h3>'
    . '<label for="subject">Onderwerp</label><input id="subject" name="subject" value="' . h($d['subject'] ?? '') . '">'
    . '<label for="body">Tekst</label><textarea id="body" name="body">' . h($d['body'] ?? '') . '</textarea>'
    . '<label for="body_html">HTML-opmaak (optioneel)</label><textarea id="body_html" name="body_html" style="min-height:16rem;font-family:ui-monospace,monospace">' . h($d['bodyHtml'] ?? '') . '</textarea>'
    . '<h3 lang="en">English</h3>'
    . '<label for="subject_en">Subject</label><input id="subject_en" name="subject_en" lang="en" value="' . h($d['subjectEn'] ?? '') . '">'
    . '<label for="body_en">Text</label><textarea id="body_en" name="body_en" lang="en">' . h($d['bodyEn'] ?? '') . '</textarea>'
    . '<label for="body_html_en">HTML formatting (optional)</label><textarea id="body_html_en" name="body_html_en" lang="en" style="min-height:16rem;font-family:ui-monospace,monospace">' . h($d['bodyHtmlEn'] ?? '') . '</textarea>'
    . '<p class="note">Vul beide versies in voor een gecombineerde verzending. Schrijf {naam} voor persoonlijke aanhef. De afmeldlink komt vanzelf per abonnee onder de mail. De tekstvelden zijn de platte-tekstversies.</p>'
    . '<label for="audience">Aan</label><select id="audience" name="audience">'
    . $opt('all', "Nederlands en Engels ({$c['confirmed']})") . $opt('nl', "Alleen Nederlands ({$c['nl']})") . $opt('en', "Alleen Engels ({$c['en']})") . '</select>'
    . '<label for="test_to">Testmail naar</label><div class="row" style="margin-top:0"><input id="test_to" name="test_to" type="email" style="flex:1 1 18rem;width:auto" value="' . h($_SESSION['test_to'] ?? NB_ADMIN_EMAIL) . '">'
    . '<button name="action" value="test">Stuur testmail(s)</button></div>'
    . '<p class="note">Bij Nederlands en Engels stuurt de proefknop twee mails naar dit adres. Voor de deliverability kun je ook het adres van <a href="https://www.mail-tester.com" target="_blank" rel="noopener">mail-tester.com</a> invullen.</p>'
    . '<div class="mailing-progress" id="mailingProgress" role="status" aria-live="polite" hidden><span class="mailing-spinner" aria-hidden="true"></span><span id="mailingProgressText"></span></div>'
    . '<div class="row"><label style="margin:0;display:flex;gap:.5rem;align-items:center;color:var(--paper)"><input type="checkbox" name="zeker" value="1" style="width:auto"> Ik weet het zeker</label>'
    . '<button name="action" value="send">Versturen</button></div></form>';

$html .= <<<'HTML'
<script>
(() => {
  const form = document.getElementById('mailingForm');
  const progress = document.getElementById('mailingProgress');
  const progressText = document.getElementById('mailingProgressText');
  const audience = document.getElementById('audience');
  if (!form || !progress || !progressText || !audience) return;

  let busy = false;
  form.addEventListener('submit', event => {
    if (busy) {
      event.preventDefault();
      return;
    }
    const submitter = event.submitter;
    if (!submitter || !['test', 'send'].includes(submitter.value)) return;

    busy = true;
    const isTest = submitter.value === 'test';
    const bothLanguages = audience.value === 'all';
    if (isTest) {
      progressText.textContent = bothLanguages
        ? 'Twee proefmails worden naar dit adres verstuurd. Laat deze pagina open.'
        : 'De proefmail wordt naar dit adres verstuurd. Laat deze pagina open.';
      submitter.textContent = 'Proefmail(s) versturen…';
    } else {
      progressText.textContent = bothLanguages
        ? 'De Nederlandse en Engelse nieuwsbrief worden naar de juiste abonnees gestuurd. Laat deze pagina open.'
        : 'De nieuwsbrief wordt naar de abonnees gestuurd. Laat deze pagina open.';
      submitter.textContent = 'Versturen…';
    }
    progress.hidden = false;
    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('button[type="submit"], button:not([type])').forEach(button => {
      if (button !== submitter) button.disabled = true;
    });
  });
})();
</script>
HTML;

// Verzonden mailings
$ms = $db->query('SELECT m.*, (SELECT COUNT(*) FROM deliveries WHERE mailing_id=m.id AND ok=1) ok, (SELECT COUNT(*) FROM deliveries WHERE mailing_id=m.id AND ok=0) bad FROM mailings m ORDER BY id DESC LIMIT 20')->fetchAll();
if ($ms) {
    $html .= '<h2>Verzonden mailings</h2><table><tr><th>Datum</th><th>Onderwerp</th><th>Aan</th><th>Verstuurd</th><th></th></tr>';
    foreach ($ms as $m) {
        $html .= '<tr><td>' . h($m['created_at']) . '</td><td>' . h($m['subject']) . '</td><td>' . h($m['audience']) . '</td><td>' . $m['ok'] . ($m['bad'] ? ' (' . $m['bad'] . ' mislukt)' : '') . '</td><td>'
              . ($m['bad'] ? '<form method="post">' . $csrf . '<input type="hidden" name="id" value="' . $m['id'] . '"><button class="small" name="action" value="resume">Opnieuw proberen</button></form>' : '')
              . '</td></tr>';
    }
    $html .= '</table>';
}

// Lijst
$html .= '<h2>Aanmeldingen</h2><table><tr><th>E-mail</th><th>Naam</th><th>Taal</th><th>Status</th><th>Sinds</th><th></th></tr>';
$labels = ['confirmed' => 'op de lijst', 'pending' => 'niet bevestigd', 'unsubscribed' => 'afgemeld'];
foreach ($db->query('SELECT * FROM subscribers ORDER BY created_at DESC') as $s) {
    $html .= '<tr class="status-' . $s['status'] . '"><td>' . h($s['email']) . '</td><td>' . h($s['name']) . '</td><td>' . $s['lang'] . '</td><td>'
          . $labels[$s['status']] . ($s['source'] === 'import' ? ' (import)' : '') . '</td><td>' . h(substr($s['created_at'], 0, 10)) . '</td><td>'
          . '<form method="post" style="display:flex;gap:.3rem">' . $csrf . '<input type="hidden" name="id" value="' . $s['id'] . '">'
          . ($s['status'] !== 'unsubscribed' ? '<button class="small" name="action" value="unsub">Afmelden</button>' : '')
          . '<button class="small" name="action" value="delete" onclick="return confirm(\'Helemaal verwijderen?\')">Verwijderen</button></form></td></tr>';
}
$html .= '</table>';

// Importeren
$html .= '<h2>Adressen toevoegen</h2><form method="post">' . $csrf
    . '<p class="note">Eén per regel, bijvoorbeeld <code>Sara Madou &lt;info@saramadou.nl&gt;</code>. Zet <code>[en]</code> achter Engelstaligen. '
    . 'Alleen voor mensen die er zelf om gevraagd hebben: ze komen direct op de lijst, zonder bevestigingsmail.</p>'
    . '<textarea name="lines" style="min-height:8rem"></textarea><div class="row"><button name="action" value="import">Toevoegen</button></div></form>';

$html .= '<form method="post" style="margin-top:3rem">' . $csrf . '<button class="small" name="action" value="logout">Uitloggen</button></form>';

page('Nieuwsbrief', $html);
