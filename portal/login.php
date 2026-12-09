<?php
// Portal sign-in. Five failed attempts lock the username and address
// combination for five minutes (see lib.php).

require __DIR__ . '/lib.php';
portal_session_start();

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$hasSqlite = extension_loaded('pdo') && in_array('sqlite', PDO::getAvailableDrivers(), true);
$adminCount = 0;
$dbProblem = '';
if (!$hasSqlite) {
    $dbProblem = 'This hosting account does not have the SQLite database extension (pdo_sqlite) turned on, so the portal cannot open its accounts yet. Ask the hosting provider to enable pdo_sqlite for this account.';
} else {
    try {
        $adminCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    } catch (Exception $ex) {
        $dbProblem = 'The portal database could not be opened. Check that the data folder is writable by the web server.';
    }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbProblem === '') {
    csrf_check();
    $username = trim((string)(isset($_POST['username']) ? $_POST['username'] : ''));
    $password = (string)(isset($_POST['password']) ? $_POST['password'] : '');
    $locked = login_locked_seconds($username);
    if ($locked > 0) {
        $error = 'Too many failed attempts. Wait about ' . (int)ceil($locked / 60) . ' minute(s) and try again.';
    } else {
        $stmt = db()->prepare('SELECT id, username, passhash, role, active, must_change_password FROM users WHERE username = ?');
        $stmt->execute(array($username));
        $row = $stmt->fetch();
        if ($row && (int)$row['active'] === 1 && password_verify($password, (string)$row['passhash'])) {
            login_clear_failures($username);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$row['id'];
            // Members who asked to stay signed in on this phone get a
            // 30-day token; officers always sign in with a password.
            if ($row['role'] === 'member' && !empty($_POST['remember'])) {
                remember_issue((int)$row['id']);
            }
            if (!empty($row['must_change_password'])) {
                header('Location: changepass.php');
                exit;
            }
            header('Location: index.php');
            exit;
        }
        login_record_failure($username);
        $error = 'Username or password is not correct.';
    }
}

render_header('Sign in', null);
echo '<div class="card narrow"><h1>Sign in</h1>';
if ($dbProblem !== '') {
    echo '<p class="notice error">' . e($dbProblem) . '</p>';
} elseif ($adminCount === 0) {
    echo '<p class="notice">No administrator account exists yet. Run the <a href="install.php">one-time setup</a> first.</p>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}
echo '<form method="post" action="login.php">';
echo csrf_field();
echo '<label for="f-username">Username</label>';
echo '<input type="text" id="f-username" name="username" autocomplete="username" required>';
echo '<label for="f-password">Password</label>';
echo '<input type="password" id="f-password" name="password" autocomplete="current-password" required>';
echo '<label class="check"><input type="checkbox" name="remember" value="1" checked> Keep me signed in on this phone (member accounts; officers sign in each visit)</label>';
echo '<p><button class="btn" type="submit">Sign in</button></p>';
echo '</form>';
echo '<p><a href="forgot.php">Forgot your password?</a></p>';
echo '<p>New to the portal? <a href="request.php">Request an account</a>.</p>';
echo '</div>';
render_footer();
