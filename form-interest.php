<?php
// Your Lodge Name — public "Ask about joining" interest form handler.
// Emails the inquiry to the Lodge Secretary, and saves a copy in the
// portal inbox (best effort only; the email path must never break).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('This page only accepts form submissions.');
}
// Honeypot: real visitors never see or fill this field.
if (!empty($_POST['website'] ?? '')) {
    header('Location: faq.html?sent=interest#interest');
    exit;
}
// Simple rate limit: one submission per address per minute.
$lock = sys_get_temp_dir() . '/lodge-interest-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.lock';
if (file_exists($lock) && (time() - filemtime($lock)) < 60) {
    exit('Please wait a minute before sending another inquiry. If this is urgent, email the Secretary directly at secretary@example.com.');
}
function field(string $key, int $max): string {
    $v = trim((string)($_POST[$key] ?? ''));
    $v = str_replace(["\r", "\n"], ' ', $v);
    return mb_substr($v, 0, $max);
}
function body_field(string $key, int $max): string {
    return mb_substr(trim((string)($_POST[$key] ?? '')), 0, $max);
}
function secretary_address(): string {
    // The Secretary's address lives in site.config.json; fall back to the
    // known address so an inquiry is never lost over a missing config.
    try {
        $cfgFile = __DIR__ . '/site.config.json';
        if (is_file($cfgFile)) {
            $cfg = json_decode((string)file_get_contents($cfgFile), true);
            if (is_array($cfg) && !empty($cfg['secretaryEmail']) && filter_var((string)$cfg['secretaryEmail'], FILTER_VALIDATE_EMAIL)) {
                return (string)$cfg['secretaryEmail'];
            }
        }
    } catch (Throwable $ignored) {
        // Fall through to the default address.
    }
    return 'secretary@example.com';
}
$name = field('name', 120);
$phone = field('phone', 40);
$email = field('email', 200);
$city = field('city', 120);
$message = body_field('message', 5000);
if ($name === '') {
    exit('The form needs your name. Go back and complete that field.');
}
if ($phone === '' && $email === '') {
    exit('The form needs a phone number or an email address so the Secretary can reach you. Go back and complete one of those fields.');
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit('That email address does not look complete. Go back and check it.');
}
if ($phone !== '' && preg_match('/^[0-9()+.\- ]{7,40}$/', $phone) !== 1) {
    exit('That phone number does not look complete. Go back and check it.');
}
$to = secretary_address();
$mailSubject = '[example.com] New interest inquiry from the website';
$body = "Name: $name\n"
    . 'Phone: ' . ($phone !== '' ? $phone : '(not given)') . "\n"
    . 'Email: ' . ($email !== '' ? $email : '(not given)') . "\n"
    . 'City: ' . ($city !== '' ? $city : '(not given)') . "\n\n"
    . ($message !== '' ? $message : '(no message)') . "\n";
$headers = "From: Lodge Website <website@example.com>\r\n"
    . ($email !== '' ? "Reply-To: $email\r\n" : '')
    . "Content-Type: text/plain; charset=UTF-8\r\n";
if (!mail($to, $mailSubject, $body, $headers)) {
    exit('Sorry - the inquiry could not be sent. Please email the Secretary directly at ' . $to . '.');
}
// Best-effort copy into the portal inbox. Any database problem is ignored
// on purpose: the email above is the delivery that must not break.
try {
    $dbDir = __DIR__ . '/portal/data';
    if (is_dir($dbDir)) {
        $inboxDb = new PDO('sqlite:' . $dbDir . '/portal.sqlite');
        $inboxDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $inboxDb->exec("CREATE TABLE IF NOT EXISTS submissions (id INTEGER PRIMARY KEY, kind TEXT, payload TEXT, is_read INTEGER DEFAULT 0, created_at TEXT)");
        $stmt = $inboxDb->prepare('INSERT INTO submissions (kind, payload, is_read, created_at) VALUES (?, ?, 0, ?)');
        $stmt->execute(['interest', json_encode([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'city' => $city,
            'message' => $message,
        ]), date('Y-m-d H:i:s')]);
    }
} catch (Throwable $ignored) {
    // Portal inbox unavailable; the email has already been sent.
}
touch($lock);
header('Location: faq.html?sent=interest#interest');
exit;
