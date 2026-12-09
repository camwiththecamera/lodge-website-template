<?php
// One-time setup: creates the first administrator account.
// Once any administrator exists, this page permanently refuses.

require __DIR__ . '/lib.php';
portal_session_start();

$hasPdo = extension_loaded('pdo');
$hasSqlite = $hasPdo && in_array('sqlite', PDO::getAvailableDrivers(), true);

if (!$hasSqlite) {
    render_header('Setup', null);
    echo '<div class="card"><h1>Setup cannot continue</h1>';
    echo '<p>This hosting account does not have the SQLite database extension (pdo_sqlite) turned on, and the portal needs it to store its accounts and records.</p>';
    echo '<p>Ask the hosting provider to enable pdo_sqlite for this account, then open this page again.</p></div>';
    render_footer();
    exit;
}

$adminCount = 0;
$dbError = '';
try {
    $adminCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
} catch (Exception $ex) {
    $dbError = 'The portal database could not be opened. Check that the data folder is writable by the web server.';
}

if ($dbError !== '') {
    render_header('Setup', null);
    echo '<div class="card"><h1>Setup cannot continue</h1>';
    echo '<p>' . e($dbError) . '</p></div>';
    render_footer();
    exit;
}

if ($adminCount > 0) {
    render_header('Setup closed', null);
    echo '<div class="card"><h1>Setup is closed</h1>';
    echo '<p>An administrator account already exists, so this page no longer accepts new setup requests.</p>';
    echo '<p><a class="btn" href="login.php">Go to the sign-in page</a></p></div>';
    render_footer();
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string)(isset($_POST['username']) ? $_POST['username'] : ''));
    $email = trim((string)(isset($_POST['email']) ? $_POST['email'] : ''));
    $password = (string)(isset($_POST['password']) ? $_POST['password'] : '');
    $confirm = (string)(isset($_POST['confirm']) ? $_POST['confirm'] : '');
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $username)) {
        $error = 'Choose a username of 3 to 40 characters: letters, numbers, dots, dashes, or underscores.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address. It is used only for password resets.';
    } elseif (strlen($password) < 10) {
        $error = 'Choose a password of at least 10 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        $stmt = db()->prepare('INSERT INTO users (username, passhash, email, role, active, created_at) VALUES (?, ?, ?, ?, 1, ?)');
        $stmt->execute(array($username, password_hash($password, PASSWORD_DEFAULT), $email, 'admin', date('Y-m-d H:i:s')));
        render_header('Setup complete', null);
        echo '<div class="card"><h1>Administrator account created</h1>';
        echo '<p>The account <strong>' . e($username) . '</strong> is ready. This setup page is now closed for good.</p>';
        echo '<p><a class="btn" href="login.php">Sign in</a></p></div>';
        render_footer();
        exit;
    }
}

render_header('Set up the portal', null);
echo '<div class="card"><h1>Set up the portal</h1>';
echo '<p>This one-time page creates the first administrator account for the lodge portal. You choose the username and password. As soon as the account exists, this page closes permanently.</p>';
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}
echo '<form method="post" action="install.php">';
echo csrf_field();
echo '<label for="f-username">Username</label>';
echo '<input type="text" id="f-username" name="username" autocomplete="username" required maxlength="40">';
echo '<label for="f-email">Email (for password resets)</label>';
echo '<input type="email" id="f-email" name="email" autocomplete="email" required maxlength="200">';
echo '<label for="f-password">Password (at least 10 characters)</label>';
echo '<input type="password" id="f-password" name="password" autocomplete="new-password" required>';
echo '<label for="f-confirm">Type the password again</label>';
echo '<input type="password" id="f-confirm" name="confirm" autocomplete="new-password" required>';
echo '<p><button class="btn" type="submit">Create the administrator account</button></p>';
echo '</form></div>';
render_footer();
