<?php
// Your Lodge Name — "Sickness & Distress" form handler.
// Emails the report to the Lodge Secretary, and saves a copy in the
// portal inbox (best effort only; the email path must never break).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('This page only accepts form submissions.');
}
// Honeypot: real members never see or fill this field.
if (!empty($_POST['website'] ?? '')) {
    header('Location: index.html?sent=sickness#sickness-distress');
    exit;
}
// Simple rate limit: one submission per address per minute.
$lock = sys_get_temp_dir() . '/lodge-sd-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.lock';
if (file_exists($lock) && (time() - filemtime($lock)) < 60) {
    exit('Please wait a minute before sending another report. If this is urgent, email the Secretary directly at secretary@example.com.');
}
function field(string $key, int $max): string {
    $v = trim((string)($_POST[$key] ?? ''));
    $v = str_replace(["\r", "\n"], ' ', $v);
    return mb_substr($v, 0, $max);
}
function body_field(string $key, int $max): string {
    return mb_substr(trim((string)($_POST[$key] ?? '')), 0, $max);
}
$who = field('who', 200);
$situation = body_field('situation', 3000);
$reporter = field('reporter_name', 120);
$contact = field('reporter_contact', 200);
$urgent = (($_POST['urgent'] ?? 'no') === 'yes') ? 'YES - act before the next stated meeting' : 'No';
$needLabels = [
    'visit' => 'A visit',
    'call' => 'A phone call',
    'meals' => 'Meals',
    'ride' => 'A ride (to lodge, appointments, or errands)',
    'other' => 'Something else (described in the situation)',
];
$needs = [];
foreach ((array)($_POST['need'] ?? []) as $n) {
    if (isset($needLabels[$n])) {
        $needs[] = $needLabels[$n];
    }
}
if ($who === '' || $situation === '' || $reporter === '' || $contact === '') {
    exit('The form needs who is in distress, the situation, your name, and your phone or email. Go back and complete those fields.');
}
$to = 'secretary@example.com';
$mailSubject = '[example.com] Sickness & Distress report: ' . $who;
$body = "Who is sick or in distress: $who\n"
    . "Urgent: $urgent\n"
    . "What they need: " . ($needs ? implode('; ', $needs) : '(not specified)') . "\n"
    . "Reported by: $reporter\n"
    . "Reporter contact: $contact\n\n"
    . "Situation:\n$situation\n";
$headers = "From: Lodge Website <website@example.com>\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\n";
if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
    $headers = "From: Lodge Website <website@example.com>\r\n"
        . "Reply-To: $contact\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";
}
if (!mail($to, $mailSubject, $body, $headers)) {
    exit('Sorry - the report could not be sent. Please email the Secretary directly at secretary@example.com.');
}
// Best-effort copy into the portal inbox. Any database problem is ignored
// on purpose: the email above is the delivery that must not break.
try {
    $dbDir = __DIR__ . '/../portal/data';
    if (is_dir($dbDir)) {
        $inboxDb = new PDO('sqlite:' . $dbDir . '/portal.sqlite');
        $inboxDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $inboxDb->exec("CREATE TABLE IF NOT EXISTS submissions (id INTEGER PRIMARY KEY, kind TEXT, payload TEXT, is_read INTEGER DEFAULT 0, created_at TEXT)");
        $stmt = $inboxDb->prepare('INSERT INTO submissions (kind, payload, is_read, created_at) VALUES (?, ?, 0, ?)');
        $stmt->execute(['sickness', json_encode([
            'who' => $who,
            'situation' => $situation,
            'needs' => $needs,
            'urgent' => $urgent,
            'reporter_name' => $reporter,
            'reporter_contact' => $contact,
        ]), date('Y-m-d H:i:s')]);
    }
} catch (Throwable $ignored) {
    // Portal inbox unavailable; the email has already been sent.
}
touch($lock);
header('Location: index.html?sent=sickness#sickness-distress');
exit;
