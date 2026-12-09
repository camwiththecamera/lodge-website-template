<?php
// Self-service password reset, step two: open the emailed link and choose
// a new password. Links are single use and expire one hour after issue.

require __DIR__ . '/lib.php';
portal_session_start();

function reset_find(PDO $pdo, $token) {
    if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT pr.id AS reset_id, pr.user_id AS user_id, pr.expires_at AS expires_at, u.username AS username, u.active AS active FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token_hash = ? AND pr.used_at IS NULL');
    $stmt->execute(array(hash('sha256', $token)));
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    if ((int)$row['active'] !== 1) {
        return null;
    }
    if (strtotime((string)$row['expires_at']) < time()) {
        return null;
    }
    return $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)(isset($_POST['token']) ? $_POST['token'] : '');
} else {
    $token = (string)(isset($_GET['token']) ? $_GET['token'] : '');
}

try {
    $pdo = db();
    $record = reset_find($pdo, $token);
} catch (Exception $ex) {
    render_header('Reset password', null);
    echo '<div class="card narrow"><h1>Reset is not available</h1>';
    echo '<p>The portal database could not be opened. Check that the data folder is writable by the web server, then open the link again.</p></div>';
    render_footer();
    exit;
}

if ($record === null) {
    render_header('Reset password', null);
    echo '<div class="card narrow"><h1>Reset link not valid</h1>';
    echo '<p>This reset link is invalid, has already been used, or has expired. Links work once and expire one hour after they are sent.</p>';
    echo '<p><a class="btn" href="forgot.php">Ask for a new reset link</a></p></div>';
    render_footer();
    exit;
}

$error = '';
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $password = (string)(isset($_POST['password']) ? $_POST['password'] : '');
    $confirm = (string)(isset($_POST['confirm']) ? $_POST['confirm'] : '');
    if (strlen($password) < 10) {
        $error = 'Choose a password of at least 10 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare('UPDATE users SET passhash = ?, must_change_password = 0 WHERE id = ?');
        $stmt->execute(array(password_hash($password, PASSWORD_DEFAULT), (int)$record['user_id']));
        $stmt = $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?');
        $stmt->execute(array($now, (int)$record['reset_id']));
        // Retire every other outstanding link for this account.
        $stmt = $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL');
        $stmt->execute(array($now, (int)$record['user_id']));
        $done = true;
    }
}

render_header('Reset password', null);
echo '<div class="card narrow"><h1>Choose a new password</h1>';
if ($done) {
    echo '<p class="notice ok">Your password has been changed.</p>';
    echo '<p><a class="btn" href="login.php">Sign in with the new password</a></p>';
} else {
    echo '<p>Choose a new password for the account <strong>' . e($record['username']) . '</strong>.</p>';
    if ($error !== '') {
        echo '<p class="notice error">' . e($error) . '</p>';
    }
    echo '<form method="post" action="reset.php">';
    echo csrf_field();
    echo '<input type="hidden" name="token" value="' . e($token) . '">';
    echo '<label for="f-password">New password (at least 10 characters)</label>';
    echo '<input type="password" id="f-password" name="password" autocomplete="new-password" required>';
    echo '<label for="f-confirm">Type the password again</label>';
    echo '<input type="password" id="f-confirm" name="confirm" autocomplete="new-password" required>';
    echo '<p><button class="btn" type="submit">Set the new password</button></p>';
    echo '</form>';
}
echo '</div>';
render_footer();
