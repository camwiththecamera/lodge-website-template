<?php
// Member directory: only brothers who chose to be listed, on their own
// Account page, appear here. Name, phone, and email, in big readable
// rows; the phone number is a tap-to-call link. Any signed-in account
// can read the directory; nobody outside the portal can.

require __DIR__ . '/lib.php';
$user = require_login();
$pdo = db();

$rows = $pdo->query("SELECT username, phone, email FROM users WHERE active = 1 AND directory_opt_in = 1 ORDER BY username")->fetchAll();

render_header('Member Directory', $user);
echo '<h1>Member Directory</h1>';
echo '<p class="lede">Brothers who asked to be listed. To add yourself, open your <a href="account.php">Account page</a> and turn on "List me in the member directory".</p>';

if (!$rows) {
    echo '<div class="card"><p>No one is listed yet. Be the first: turn on the directory listing on your Account page.</p></div>';
} else {
    foreach ($rows as $row) {
        $phone = isset($row['phone']) ? trim((string)$row['phone']) : '';
        $email = isset($row['email']) ? trim((string)$row['email']) : '';
        echo '<div class="card dir-row">';
        echo '<p class="dir-name">' . e($row['username']) . '</p>';
        if ($phone !== '') {
            $tel = preg_replace('/[^0-9+]/', '', $phone);
            echo '<p class="dir-line">Phone: <a href="tel:' . e($tel) . '">' . e($phone) . '</a></p>';
        }
        if ($email !== '') {
            echo '<p class="dir-line">Email: <a href="mailto:' . e($email) . '">' . e($email) . '</a></p>';
        }
        if ($phone === '' && $email === '') {
            echo '<p class="dir-line">No phone or email on file.</p>';
        }
        echo '</div>';
    }
}
render_footer();
