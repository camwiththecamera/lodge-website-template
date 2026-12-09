<?php
// Officers: account requests and portal accounts.
// The Secretary and administrators review account requests here:
// approving one creates a member account and emails the brother a link
// to set his own password (the link is also shown once on this page, to
// hand over in person if the email goes astray). Declining deletes the
// request and sends nothing.
// Account management (create, turn on or off, reset password, email) is
// administrator only. An administrator cannot turn off their own
// account, and the last active administrator cannot be turned off.
// Accounts an officer creates, and passwords an officer resets by hand,
// are temporary: the holder must choose their own at the next sign-in.

require __DIR__ . '/lib.php';
$user = require_login();
if ($user['role'] !== 'admin' && $user['role'] !== 'secretary') {
    http_response_code(403);
    render_header('No access', $user);
    echo '<div class="card"><h1>No access</h1>';
    echo '<p>This page is for lodge officers. Your member pages are on the <a href="index.php">portal home</a>.</p></div>';
    render_footer();
    exit;
}
$isAdmin = $user['role'] === 'admin';
$pdo = db();

function valid_username($username) {
    return preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $username) === 1;
}

function active_admin_count(PDO $pdo) {
    return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn();
}

function username_from_name(PDO $pdo, $name, $email) {
    // Build a username from the brother's name (John Smith becomes
    // john.smith); fall back to the email's first part, then add a
    // number until it is free.
    $base = strtolower(trim((string)$name));
    $base = preg_replace('/[^a-z0-9]+/', '.', $base);
    $base = trim((string)$base, '.');
    if (strlen($base) < 3) {
        $base = strtolower((string)strstr((string)$email, '@', true));
        $base = preg_replace('/[^a-z0-9_.\-]+/', '', $base);
        $base = trim((string)$base, '.');
    }
    if (strlen($base) < 3) {
        $base = 'member';
    }
    $base = substr($base, 0, 36);
    $candidate = $base;
    $n = 1;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    while (true) {
        $stmt->execute(array($candidate));
        if ((int)$stmt->fetchColumn() === 0) {
            return $candidate;
        }
        $n++;
        $candidate = $base . $n;
    }
}

function set_password_link($token) {
    // Built from the request, like the reset links, so the same file
    // works wherever the portal is mounted.
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'example.com';
    $host = str_replace(array("\r", "\n"), '', $host);
    $script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/users.php';
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    return $scheme . '://' . $host . $dir . '/reset.php?token=' . $token;
}

$notice = '';
$error = '';
$handoffLink = '';
$handoffName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'approve_request' || $action === 'decline_request') {
        $requestId = (int)(isset($_POST['request_id']) ? $_POST['request_id'] : 0);
        $stmt = $pdo->prepare('SELECT id, name, email, phone FROM account_requests WHERE id = ?');
        $stmt->execute(array($requestId));
        $request = $stmt->fetch();
        if (!$request) {
            $error = 'That request is no longer waiting. It may already have been handled.';
        } elseif ($action === 'decline_request') {
            $stmt = $pdo->prepare('DELETE FROM account_requests WHERE id = ?');
            $stmt->execute(array($requestId));
            $notice = 'Request from ' . $request['name'] . ' declined and removed. No email was sent.';
        } else {
            $email = trim((string)$request['email']);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'The email address on that request does not look complete, so no set-password link can be sent. Decline the request and ask the brother to request again, or create the account by hand below.';
            } else {
                $username = username_from_name($pdo, $request['name'], $email);
                // The password is a placeholder nobody knows: the only
                // way in is the set-password link, which works like a
                // password reset (one hour, single use).
                $stmt = $pdo->prepare('INSERT INTO users (username, passhash, email, phone, role, active, must_change_password, created_at) VALUES (?, ?, ?, ?, ?, 1, 0, ?)');
                $stmt->execute(array(
                    $username,
                    password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                    $email,
                    isset($request['phone']) ? (string)$request['phone'] : '',
                    'member',
                    date('Y-m-d H:i:s'),
                ));
                $newId = (int)$pdo->lastInsertId();
                $token = bin2hex(random_bytes(32));
                $ins = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, used_at, created_at) VALUES (?, ?, ?, NULL, ?)');
                $ins->execute(array($newId, hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), date('Y-m-d H:i:s')));
                $link = set_password_link($token);
                $body = 'Hello ' . $request['name'] . ",\n\n"
                    . "Your Your Lodge portal account is ready. Your username is " . $username . ".\n"
                    . "Open this link within one hour to choose your password:\n\n"
                    . $link . "\n\n"
                    . "The link works once. If it expires, ask the Secretary to send another from the portal, or use the Forgot your password link on the sign-in page.\n";
                $headers = "From: Your Lodge Website <website@example.com>\r\n"
                    . "Content-Type: text/plain; charset=UTF-8\r\n";
                mail($email, '[example.com] Your Your Lodge portal account', $body, $headers);
                $stmt = $pdo->prepare('DELETE FROM account_requests WHERE id = ?');
                $stmt->execute(array($requestId));
                $notice = 'Account created for ' . $request['name'] . ' (username ' . $username . '). The set-password link was emailed to ' . $email . '.';
                $handoffLink = $link;
                $handoffName = (string)$request['name'];
            }
        }
    } elseif (!$isAdmin) {
        $error = 'Only administrators manage accounts. Account requests above are yours to review.';
    } elseif ($action === 'create') {
        $username = trim((string)(isset($_POST['username']) ? $_POST['username'] : ''));
        $email = trim((string)(isset($_POST['email']) ? $_POST['email'] : ''));
        $password = (string)(isset($_POST['password']) ? $_POST['password'] : '');
        $role = isset($_POST['role']) ? (string)$_POST['role'] : 'member';
        if (!in_array($role, array('admin', 'secretary', 'member'), true)) {
            $role = 'member';
        }
        if (!valid_username($username)) {
            $error = 'Choose a username of 3 to 40 characters: letters, numbers, dots, dashes, or underscores.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address for the account. It is used only for password resets.';
        } elseif (strlen($password) < 10) {
            $error = 'Choose a password of at least 10 characters.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
            $stmt->execute(array($username));
            if ((int)$stmt->fetchColumn() > 0) {
                $error = 'That username is already in use.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (username, passhash, email, role, active, must_change_password, created_at) VALUES (?, ?, ?, ?, 1, 1, ?)');
                $stmt->execute(array($username, password_hash($password, PASSWORD_DEFAULT), $email, $role, date('Y-m-d H:i:s')));
                $notice = 'Account created for ' . $username . ' (' . $role . '). The password is temporary: ' . $username . ' will be asked to choose their own at the first sign-in.';
            }
        }
    } elseif ($action === 'toggle') {
        $targetId = (int)(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $stmt = $pdo->prepare('SELECT id, username, role, active FROM users WHERE id = ?');
        $stmt->execute(array($targetId));
        $target = $stmt->fetch();
        if (!$target) {
            $error = 'That account no longer exists.';
        } elseif ((int)$target['id'] === (int)$user['id'] && (int)$target['active'] === 1) {
            $error = 'You cannot turn off your own account.';
        } elseif ((int)$target['active'] === 1 && $target['role'] === 'admin' && active_admin_count($pdo) <= 1) {
            $error = 'The last active administrator cannot be turned off.';
        } else {
            $newActive = (int)$target['active'] === 1 ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE users SET active = ? WHERE id = ?');
            $stmt->execute(array($newActive, $targetId));
            if ($newActive === 0) {
                // A turned-off account keeps no remembered sign-in.
                $stmt = $pdo->prepare('UPDATE users SET remember_hash = NULL WHERE id = ?');
                $stmt->execute(array($targetId));
            }
            $notice = 'Account for ' . $target['username'] . ($newActive === 1 ? ' is now on.' : ' is now off.');
        }
    } elseif ($action === 'reset') {
        $targetId = (int)(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $password = (string)(isset($_POST['password']) ? $_POST['password'] : '');
        $stmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
        $stmt->execute(array($targetId));
        $target = $stmt->fetch();
        if (!$target) {
            $error = 'That account no longer exists.';
        } elseif (strlen($password) < 10) {
            $error = 'Choose a new password of at least 10 characters.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET passhash = ?, must_change_password = 1 WHERE id = ?');
            $stmt->execute(array(password_hash($password, PASSWORD_DEFAULT), $targetId));
            $notice = 'Password reset for ' . $target['username'] . '. It is temporary: they will be asked to choose their own at the next sign-in.';
        }
    } elseif ($action === 'email') {
        $targetId = (int)(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $email = trim((string)(isset($_POST['email']) ? $_POST['email'] : ''));
        $stmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
        $stmt->execute(array($targetId));
        $target = $stmt->fetch();
        if (!$target) {
            $error = 'That account no longer exists.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address. It is used only for password resets.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET email = ? WHERE id = ?');
            $stmt->execute(array($email, $targetId));
            $notice = 'Email updated for ' . $target['username'] . '.';
        }
    }
}

$requests = $pdo->query('SELECT id, name, email, phone, connection, created_at FROM account_requests ORDER BY created_at ASC')->fetchAll();
$users = $isAdmin ? $pdo->query('SELECT id, username, email, role, active, created_at FROM users ORDER BY username')->fetchAll() : array();

render_header('Users', $user);
echo '<h1>Users</h1>';
if ($notice !== '') {
    echo '<p class="notice ok">' . e($notice) . '</p>';
}
if ($handoffLink !== '') {
    echo '<div class="card"><h2>Set-password link for ' . e($handoffName) . '</h2>';
    echo '<p>This link was emailed. If the email does not arrive, give the brother this link in person; it works once and expires in one hour:</p>';
    echo '<p><a href="' . e($handoffLink) . '">' . e($handoffLink) . '</a></p></div>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}

echo '<div class="card"><h2>Account requests</h2>';
if (!$requests) {
    echo '<p>No requests are waiting.</p>';
} else {
    foreach ($requests as $req) {
        echo '<div class="request-row">';
        echo '<p><strong>' . e($req['name']) . '</strong> &middot; ' . e($req['email']);
        if (!empty($req['phone'])) {
            echo ' &middot; ' . e($req['phone']);
        }
        echo '<br><span class="hint">Connection: ' . e($req['connection']) . ' &middot; Requested ' . e($req['created_at']) . '</span></p>';
        echo '<form method="post" action="users.php" class="inline">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="approve_request">';
        echo '<input type="hidden" name="request_id" value="' . (int)$req['id'] . '">';
        echo '<button class="btn small" type="submit">Approve and create the account</button>';
        echo '</form> ';
        echo '<form method="post" action="users.php" class="inline" onsubmit="return confirm(\'Decline this request? It is deleted and no email is sent.\');">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="decline_request">';
        echo '<input type="hidden" name="request_id" value="' . (int)$req['id'] . '">';
        echo '<button class="btn small" type="submit">Decline</button>';
        echo '</form>';
        echo '</div>';
    }
}
echo '</div>';

if ($isAdmin) {
    echo '<div class="card"><h2>Create an account</h2>';
    echo '<p>The password you set here is temporary. The brother chooses his own at the first sign-in.</p>';
    echo '<form method="post" action="users.php">';
    echo csrf_field();
    echo '<input type="hidden" name="action" value="create">';
    echo '<label for="f-username">Username</label>';
    echo '<input type="text" id="f-username" name="username" autocomplete="off" required maxlength="40">';
    echo '<label for="f-email">Email (for password resets)</label>';
    echo '<input type="email" id="f-email" name="email" autocomplete="off" required maxlength="200">';
    echo '<label for="f-password">Temporary password (at least 10 characters)</label>';
    echo '<input type="password" id="f-password" name="password" autocomplete="new-password" required>';
    echo '<label for="f-role">Role</label>';
    echo '<select id="f-role" name="role">';
    echo '<option value="member">Member</option>';
    echo '<option value="secretary">Secretary</option>';
    echo '<option value="admin">Administrator</option>';
    echo '</select>';
    echo '<p><button class="btn" type="submit">Create account</button></p>';
    echo '</form></div>';

    echo '<div class="card"><h2>Accounts</h2>';
    echo '<div class="table-scroll"><table>';
    echo '<thead><tr><th>Username</th><th>Role</th><th>Status</th><th>Email</th><th>Created</th><th>Turn on or off</th><th>Reset password</th></tr></thead><tbody>';
    foreach ($users as $row) {
        echo '<tr>';
        echo '<td>' . e($row['username']) . '</td>';
        echo '<td>' . e($row['role']) . '</td>';
        echo '<td>' . ((int)$row['active'] === 1 ? 'On' : 'Off') . '</td>';
        echo '<td><form method="post" action="users.php" class="inline">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="email">';
        echo '<input type="hidden" name="user_id" value="' . (int)$row['id'] . '">';
        echo '<input type="email" name="email" value="' . e(isset($row['email']) ? $row['email'] : '') . '" placeholder="Email address" autocomplete="off" required>';
        echo '<button class="btn small" type="submit">Save</button>';
        echo '</form></td>';
        echo '<td>' . e($row['created_at']) . '</td>';
        echo '<td><form method="post" action="users.php" class="inline">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="toggle">';
        echo '<input type="hidden" name="user_id" value="' . (int)$row['id'] . '">';
        echo '<button class="btn small" type="submit">' . ((int)$row['active'] === 1 ? 'Turn off' : 'Turn on') . '</button>';
        echo '</form></td>';
        echo '<td><form method="post" action="users.php" class="inline reset">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="reset">';
        echo '<input type="hidden" name="user_id" value="' . (int)$row['id'] . '">';
        echo '<input type="password" name="password" placeholder="New password" autocomplete="new-password" required>';
        echo '<button class="btn small" type="submit">Reset</button>';
        echo '</form></td>';
        echo '</tr>';
    }
    echo '</tbody></table></div></div>';
}
render_footer();
