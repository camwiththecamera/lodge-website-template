<?php
// Every signed-in user: keep the email address on file current and choose
// which dinner board notices arrive by email. The email address is also
// where password reset links are sent, and the notice choices are the
// user's own; nobody else can change them.

require __DIR__ . '/lib.php';
$user = require_login();
$pdo = db();

$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)(isset($_POST['email']) ? $_POST['email'] : ''));
    $phone = trim((string)(isset($_POST['phone']) ? $_POST['phone'] : ''));
    $phone = str_replace(array("\r", "\n"), ' ', $phone);
    $phone = mb_substr($phone, 0, 40);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address. It is used for password resets and for the notices you choose below.';
    } elseif ($phone !== '' && preg_match('/^[0-9()+.\- ]{7,40}$/', $phone) !== 1) {
        $error = 'That phone number does not look complete. Check it, or leave it blank.';
    } else {
        $stmt = $pdo->prepare('UPDATE users SET email = ?, phone = ?, directory_opt_in = ?, notify_claims = ?, notify_releases = ?, notify_items = ?, notify_announcements = ? WHERE id = ?');
        $stmt->execute(array(
            $email,
            $phone,
            isset($_POST['directory_opt_in']) ? 1 : 0,
            isset($_POST['notify_claims']) ? 1 : 0,
            isset($_POST['notify_releases']) ? 1 : 0,
            isset($_POST['notify_items']) ? 1 : 0,
            isset($_POST['notify_announcements']) ? 1 : 0,
            (int)$user['id'],
        ));
        $notice = 'Your account details and notice choices are saved.';
    }
}

$stmt = $pdo->prepare('SELECT email, phone, directory_opt_in, notify_claims, notify_releases, notify_items, notify_announcements FROM users WHERE id = ?');
$stmt->execute(array((int)$user['id']));
$account = $stmt->fetch();
if (!$account) {
    $account = array('email' => '', 'phone' => '', 'directory_opt_in' => 0, 'notify_claims' => 1, 'notify_releases' => 1, 'notify_items' => 1, 'notify_announcements' => 0);
}

// After a failed save, show what was typed rather than the stored values.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error !== '') {
    $emailValue = trim((string)(isset($_POST['email']) ? $_POST['email'] : ''));
    $phoneValue = trim((string)(isset($_POST['phone']) ? $_POST['phone'] : ''));
    $directoryOn = isset($_POST['directory_opt_in']);
    $claimsOn = isset($_POST['notify_claims']);
    $releasesOn = isset($_POST['notify_releases']);
    $itemsOn = isset($_POST['notify_items']);
    $announceOn = isset($_POST['notify_announcements']);
} else {
    $emailValue = (string)(isset($account['email']) ? $account['email'] : '');
    $phoneValue = (string)(isset($account['phone']) ? $account['phone'] : '');
    $directoryOn = (int)(isset($account['directory_opt_in']) ? $account['directory_opt_in'] : 0) === 1;
    $claimsOn = (int)(isset($account['notify_claims']) ? $account['notify_claims'] : 1) === 1;
    $releasesOn = (int)(isset($account['notify_releases']) ? $account['notify_releases'] : 1) === 1;
    $itemsOn = (int)(isset($account['notify_items']) ? $account['notify_items'] : 1) === 1;
    $announceOn = (int)(isset($account['notify_announcements']) ? $account['notify_announcements'] : 0) === 1;
}

render_header('Account', $user);
echo '<h1>Account</h1>';
echo '<p class="lede">Your email, phone, directory listing, and notice choices, ' . e($user['username']) . '.</p>';
if ($notice !== '') {
    echo '<p class="notice ok">' . e($notice) . '</p>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}

echo '<div class="card"><h2>Your details</h2>';
echo '<p>Password reset links and the notices you choose are sent to this email address. Your phone number is only shown in the member directory, and only if you turn the listing on.</p>';
echo '<form method="post" action="account.php">';
echo csrf_field();
echo '<label for="f-email">Email</label>';
echo '<input type="email" id="f-email" name="email" value="' . e($emailValue) . '" autocomplete="email" required maxlength="200">';
echo '<label for="f-phone">Phone</label>';
echo '<input type="tel" id="f-phone" name="phone" value="' . e($phoneValue) . '" autocomplete="tel" maxlength="40">';
echo '<label class="check"><input type="checkbox" name="directory_opt_in" value="1"' . ($directoryOn ? ' checked' : '') . '> List me in the member directory</label>';
echo '<h2>Email notices</h2>';
echo '<label class="check"><input type="checkbox" name="notify_claims" value="1"' . ($claimsOn ? ' checked' : '') . '> Email me when a dinner item is claimed</label>';
echo '<label class="check"><input type="checkbox" name="notify_releases" value="1"' . ($releasesOn ? ' checked' : '') . '> Email me when a dinner claim is released</label>';
echo '<label class="check"><input type="checkbox" name="notify_items" value="1"' . ($itemsOn ? ' checked' : '') . '> Email me when a new item is added to a dinner</label>';
echo '<label class="check"><input type="checkbox" name="notify_announcements" value="1"' . ($announceOn ? ' checked' : '') . '> Email me lodge announcements</label>';
echo '<p><button class="btn" type="submit">Save</button></p>';
echo '</form></div>';
echo '<div class="card"><h2>Password</h2>';
echo '<p><a href="changepass.php">Change my password</a></p></div>';
render_footer();
