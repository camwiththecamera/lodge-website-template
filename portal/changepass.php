<?php
// Choose a new password. Accounts an officer created (or reset by hand)
// carry a temporary password and are sent here at sign-in until the
// holder picks their own; the must_change_password flag then clears and
// the rest of the portal opens. Any signed-in user can also use this
// page to change their password voluntarily.

require __DIR__ . '/lib.php';
$user = require_login();
$pdo = db();

$forced = false;
$stmt = $pdo->prepare('SELECT must_change_password FROM users WHERE id = ?');
$stmt->execute(array((int)$user['id']));
$row = $stmt->fetch();
if ($row && !empty($row['must_change_password'])) {
    $forced = true;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current = (string)(isset($_POST['current']) ? $_POST['current'] : '');
    $password = (string)(isset($_POST['password']) ? $_POST['password'] : '');
    $confirm = (string)(isset($_POST['confirm']) ? $_POST['confirm'] : '');
    $stmt = $pdo->prepare('SELECT passhash FROM users WHERE id = ?');
    $stmt->execute(array((int)$user['id']));
    $acct = $stmt->fetch();
    if (!$acct || !password_verify($current, (string)$acct['passhash'])) {
        $error = 'The current password is not correct.';
    } elseif (strlen($password) < 10) {
        $error = 'Choose a new password of at least 10 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two new passwords do not match.';
    } else {
        $stmt = $pdo->prepare('UPDATE users SET passhash = ?, must_change_password = 0 WHERE id = ?');
        $stmt->execute(array(password_hash($password, PASSWORD_DEFAULT), (int)$user['id']));
        header('Location: index.php');
        exit;
    }
}

render_header('Choose a new password', $user);
echo '<div class="card narrow"><h1>Choose a new password</h1>';
if ($forced) {
    echo '<p>An officer set a temporary password for your account. Choose your own password now; you will use it from here on.</p>';
} else {
    echo '<p>Change the password on your account, ' . e($user['username']) . '.</p>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}
echo '<form method="post" action="changepass.php">';
echo csrf_field();
echo '<label for="f-current">Current password</label>';
echo '<input type="password" id="f-current" name="current" autocomplete="current-password" required>';
echo '<label for="f-password">New password (at least 10 characters)</label>';
echo '<input type="password" id="f-password" name="password" autocomplete="new-password" required>';
echo '<label for="f-confirm">Type the new password again</label>';
echo '<input type="password" id="f-confirm" name="confirm" autocomplete="new-password" required>';
echo '<p><button class="btn" type="submit">Set my password</button></p>';
echo '</form></div>';
render_footer();
