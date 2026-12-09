<?php
// Your Lodge Name — "Send to the Secretary" form handler.
// Emails the submission to the Lodge Secretary, and saves a copy in the
// portal inbox (best effort only; the email path must never break).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('This page only accepts form submissions.');
}
// Honeypot: real members never see or fill this field.
if (!empty($_POST['website'] ?? '')) {
    header('Location: index.html?sent=secretary#secretary');
    exit;
}
// Simple rate limit: one submission per address per minute.
$lock = sys_get_temp_dir() . '/lodge-sec-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.lock';
if (file_exists($lock) && (time() - filemtime($lock)) < 60) {
    exit('Please wait a minute before sending another message. If this is urgent, email the Secretary directly at secretary@example.com.');
}
function field(string $key, int $max): string {
    $v = trim((string)($_POST[$key] ?? ''));
    $v = str_replace(["\r", "\n"], ' ', $v);
    return mb_substr($v, 0, $max);
}
function body_field(string $key, int $max): string {
    return mb_substr(trim((string)($_POST[$key] ?? '')), 0, $max);
}
$name = field('name', 120);
$email = field('email', 200);
$subject = field('subject', 200);
$message = body_field('message', 5000);
if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit('The form needs your name, a valid email address, and your message. Go back and complete those fields.');
}
$to = 'secretary@example.com';
$mailSubject = '[example.com] Message to the Secretary' . ($subject !== '' ? ': ' . $subject : '');
$body = "Name: $name\nEmail: $email\nSubject: " . ($subject !== '' ? $subject : '(none)') . "\n\n$message\n";
$headers = "From: Lodge Website <website@example.com>\r\n"
    . "Reply-To: $email\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\n";
if (!mail($to, $mailSubject, $body, $headers)) {
    exit('Sorry - the message could not be sent. Please email the Secretary directly at secretary@example.com.');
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
        $stmt->execute(['secretary', json_encode([
            'name' => $name,
            'email' => $email,
            'subject' => $subject,
            'message' => $message,
        ]), date('Y-m-d H:i:s')]);
    }
} catch (Throwable $ignored) {
    // Portal inbox unavailable; the email has already been sent.
}
touch($lock);
header('Location: index.html?sent=secretary#secretary');
exit;
