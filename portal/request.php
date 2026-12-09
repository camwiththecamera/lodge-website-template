<?php
// Request a portal account. The form is public; the request itself only
// lands in a table the officers review (Users, in the portal). Approving
// a request creates a member account and emails a set-password link.
// Nothing is created and no email is sent from this page, so the answer
// shown here is the same for every request.

require __DIR__ . '/lib.php';
portal_session_start();

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$sent = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Honeypot: real visitors never see or fill this field. A filled
    // honeypot gets the standard thanks and saves nothing.
    if (!empty($_POST['website'])) {
        $sent = true;
    } else {
        $name = trim((string)(isset($_POST['name']) ? $_POST['name'] : ''));
        $name = str_replace(array("\r", "\n"), ' ', $name);
        $name = mb_substr($name, 0, 120);
        $email = trim((string)(isset($_POST['email']) ? $_POST['email'] : ''));
        $email = mb_substr($email, 0, 200);
        $phone = trim((string)(isset($_POST['phone']) ? $_POST['phone'] : ''));
        $phone = str_replace(array("\r", "\n"), ' ', $phone);
        $phone = mb_substr($phone, 0, 40);
        $connection = trim((string)(isset($_POST['connection']) ? $_POST['connection'] : ''));
        $connection = str_replace(array("\r", "\n"), ' ', $connection);
        $connection = mb_substr($connection, 0, 200);
        if ($name === '') {
            $error = 'Please give your name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'That email address does not look complete. It is where the set-password link is sent if your request is approved.';
        } elseif ($phone !== '' && preg_match('/^[0-9()+.\- ]{7,40}$/', $phone) !== 1) {
            $error = 'That phone number does not look complete. Go back and check it, or leave it blank.';
        } elseif ($connection === '') {
            $error = 'Please add one line about your connection to the lodge, for example the brother who can vouch for you.';
        } else {
            // Simple throttle: one request per address per minute,
            // mirroring the other public forms. A throttled request
            // still shows the standard thanks; it just saves nothing.
            $lock = sys_get_temp_dir() . '/lodge-request-' . hash('sha256', isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '') . '.lock';
            $throttled = file_exists($lock) && (time() - filemtime($lock)) < 60;
            if (!$throttled) {
                touch($lock);
                try {
                    $stmt = db()->prepare('INSERT INTO account_requests (name, email, phone, connection, created_at) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute(array($name, $email, $phone, $connection, date('Y-m-d H:i:s')));
                } catch (Exception $ex) {
                    // The standard thanks below still applies; officers
                    // can also create accounts by hand in Users.
                }
            }
            $sent = true;
        }
    }
}

render_header('Request an account', null);
echo '<div class="card narrow"><h1>Request an account</h1>';
if ($sent) {
    echo '<p class="notice ok">Thank you. Your request is with the lodge officers. If it is approved, an email with a link to set your password will come to the address you gave.</p>';
    echo '<p><a href="login.php">Back to the sign-in page</a></p>';
} else {
    echo '<p>Portal accounts are for members of Your Lodge Name. Tell us who you are and an officer will review the request.</p>';
    if ($error !== '') {
        echo '<p class="notice error">' . e($error) . '</p>';
    }
    echo '<form method="post" action="request.php">';
    echo csrf_field();
    echo '<p style="display:none" aria-hidden="true"><label>Leave this field empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
    echo '<label for="f-name">Your name</label>';
    echo '<input type="text" id="f-name" name="name" autocomplete="name" required maxlength="120">';
    echo '<label for="f-email">Email</label>';
    echo '<input type="email" id="f-email" name="email" autocomplete="email" required maxlength="200">';
    echo '<label for="f-phone">Phone (optional)</label>';
    echo '<input type="tel" id="f-phone" name="phone" autocomplete="tel" maxlength="40">';
    echo '<label for="f-connection">Your connection to the lodge</label>';
    echo '<input type="text" id="f-connection" name="connection" required maxlength="200">';
    echo '<p class="hint">One line is enough, for example the brother who can vouch for you.</p>';
    echo '<p><button class="btn" type="submit">Send the request</button></p>';
    echo '</form>';
    echo '<p><a href="login.php">Back to the sign-in page</a></p>';
}
echo '</div>';
render_footer();
