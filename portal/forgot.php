<?php
// Self-service password reset, step one: ask for a reset link.
// The answer on this page is always the same, whether or not an account
// matches, so the form cannot be used to fish for account names. A link
// is only emailed when an active account with an email address matches.

require __DIR__ . '/lib.php';
portal_session_start();

$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $sent = true;
    // Simple throttle: one request per address per minute, mirroring the
    // public form handlers. A throttled request still shows the standard
    // message below; it just sends nothing.
    $lock = sys_get_temp_dir() . '/lodge-forgot-' . hash('sha256', isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '') . '.lock';
    $throttled = file_exists($lock) && (time() - filemtime($lock)) < 60;
    if (!$throttled) {
        touch($lock);
        $identifier = trim((string)(isset($_POST['identifier']) ? $_POST['identifier'] : ''));
        if ($identifier !== '') {
            try {
                $pdo = db();
                $stmt = $pdo->prepare('SELECT id, username, email FROM users WHERE active = 1 AND (username = ? OR email = ?)');
                $stmt->execute(array($identifier, $identifier));
                $account = $stmt->fetch();
                if ($account && !empty($account['email'])) {
                    // Only one live link per account: retire any older ones.
                    $retire = $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL');
                    $retire->execute(array(date('Y-m-d H:i:s'), (int)$account['id']));
                    $token = bin2hex(random_bytes(32));
                    $ins = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, used_at, created_at) VALUES (?, ?, ?, NULL, ?)');
                    $ins->execute(array(
                        (int)$account['id'],
                        hash('sha256', $token),
                        date('Y-m-d H:i:s', time() + 3600),
                        date('Y-m-d H:i:s'),
                    ));
                    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                    $scheme = $https ? 'https' : 'http';
                    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'example.com';
                    $host = str_replace(array("\r", "\n"), '', $host);
                    $script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/forgot.php';
                    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
                    $link = $scheme . '://' . $host . $dir . '/reset.php?token=' . $token;
                    $body = 'Hello ' . $account['username'] . ",\n\n"
                        . "A password reset was requested for your lodge portal account.\n"
                        . "Open this link within one hour to choose a new password:\n\n"
                        . $link . "\n\n"
                        . "The link works once. If you did not ask for a reset, ignore this email and your password stays the same.\n";
                    $headers = "From: Your Lodge Website <website@example.com>\r\n"
                        . "Content-Type: text/plain; charset=UTF-8\r\n";
                    mail((string)$account['email'], '[example.com] Portal password reset', $body, $headers);
                }
            } catch (Exception $ex) {
                // Any problem still lands on the same standard message.
            }
        }
    }
}

render_header('Forgot password', null);
echo '<div class="card narrow"><h1>Forgot your password?</h1>';
if ($sent) {
    echo '<p class="notice ok">If an account matches that username or email, a reset link is on its way. The link works once and expires in one hour.</p>';
    echo '<p><a href="login.php">Back to the sign-in page</a></p>';
} else {
    echo '<p>Enter your portal username or the email address on your account. If an account matches, we will email a link to choose a new password.</p>';
    echo '<form method="post" action="forgot.php">';
    echo csrf_field();
    echo '<label for="f-identifier">Username or email</label>';
    echo '<input type="text" id="f-identifier" name="identifier" autocomplete="username" required>';
    echo '<p><button class="btn" type="submit">Email me a reset link</button></p>';
    echo '</form>';
    echo '<p><a href="login.php">Back to the sign-in page</a></p>';
}
echo '</div>';
render_footer();
