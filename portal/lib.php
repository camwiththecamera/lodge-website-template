<?php
// Your Lodge Name portal: shared bootstrap.
// Provides the database (PDO SQLite), session login, roles, CSRF tokens,
// output escaping, and the shared page frame. Every portal page includes
// this file first. No credentials are stored in code; portal accounts live
// in the database with hashed passwords.

function portal_session_start() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_name('LODGEPORTAL');
    session_start();
}

function portal_data_dir() {
    // Workaround layout (portal code served from assets/): the live database
    // sits in the members folder. If it is there, use it; otherwise fall back
    // to the canonical data folder beside this file.
    $live = __DIR__ . '/../members';
    if (file_exists($live . '/portal.sqlite')) {
        return $live;
    }
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}

function db() {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . portal_data_dir() . '/portal.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    portal_create_tables($pdo);
    return $pdo;
}

function portal_create_tables(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY,
        username TEXT UNIQUE,
        passhash TEXT,
        role TEXT,
        active INTEGER DEFAULT 1,
        created_at TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS submissions (
        id INTEGER PRIMARY KEY,
        kind TEXT,
        payload TEXT,
        is_read INTEGER DEFAULT 0,
        created_at TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS dinners (
        id INTEGER PRIMARY KEY,
        date TEXT,
        note TEXT DEFAULT ''
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS slots (
        id INTEGER PRIMARY KEY,
        dinner_id INTEGER,
        label TEXT,
        claimed_by TEXT NULL,
        detail TEXT DEFAULT '',
        custom INTEGER DEFAULT 0
    )");
    portal_migrate_slot_columns($pdo);
    portal_migrate_users_email($pdo);
    portal_migrate_notify_columns($pdo);
    portal_migrate_member_columns($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INTEGER PRIMARY KEY,
        user_id INTEGER,
        token_hash TEXT,
        expires_at TEXT,
        used_at TEXT NULL,
        created_at TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS account_requests (
        id INTEGER PRIMARY KEY,
        name TEXT,
        email TEXT,
        phone TEXT DEFAULT '',
        connection TEXT DEFAULT '',
        created_at TEXT
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS content_versions (
        id INTEGER PRIMARY KEY,
        created_at TEXT,
        username TEXT DEFAULT '',
        json TEXT
    )");
    portal_seed_dinners($pdo);
    ensure_future_dinners($pdo);
}

function portal_migrate_slot_columns(PDO $pdo): void {
    // Dinner board: a claim records what the brother is bringing (detail);
    // a brother-added dish is custom, so releasing it removes the row.
    $have = [];
    foreach ($pdo->query('PRAGMA table_info(slots)')->fetchAll() as $col) {
        $have[] = (string)$col['name'];
    }
    if (!in_array('detail', $have, true)) {
        $pdo->exec("ALTER TABLE slots ADD COLUMN detail TEXT DEFAULT ''");
    }
    if (!in_array('custom', $have, true)) {
        $pdo->exec("ALTER TABLE slots ADD COLUMN custom INTEGER DEFAULT 0");
    }
}

function portal_migrate_users_email(PDO $pdo) {
    // Self-service password resets need an email address on each account.
    // Databases created before the column existed gain it here. Safe to
    // run on every request; nothing is ever removed.
    $has = false;
    foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $col) {
        if ($col['name'] === 'email') {
            $has = true;
            break;
        }
    }
    if (!$has) {
        $pdo->exec("ALTER TABLE users ADD COLUMN email TEXT DEFAULT ''");
    }
}

function portal_migrate_notify_columns(PDO $pdo) {
    // Dinner board notices are per user: each account chooses whether
    // claims, releases, and added items arrive by email. The columns
    // default to 1 (notices on) so existing accounts keep receiving word
    // until they opt out on the Account page. Safe to run every request.
    $existing = array();
    foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $col) {
        $existing[] = $col['name'];
    }
    foreach (array('notify_claims', 'notify_releases', 'notify_items') as $name) {
        if (!in_array($name, $existing, true)) {
            $pdo->exec('ALTER TABLE users ADD COLUMN ' . $name . ' INTEGER DEFAULT 1');
        }
    }
}

function portal_migrate_member_columns(PDO $pdo) {
    // Member accounts upgrade: a phone number and directory opt-in for
    // the member directory, an announcement-email preference, a flag
    // that forces a password change at the next sign-in (set whenever an
    // officer creates an account or resets a password by hand), and the
    // hash of the member remember-me sign-in token. Defaults keep every
    // existing account behaving exactly as before. Safe to run on every
    // request; nothing is ever removed.
    $existing = array();
    foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $col) {
        $existing[] = $col['name'];
    }
    $wanted = array(
        'phone' => "ALTER TABLE users ADD COLUMN phone TEXT DEFAULT ''",
        'directory_opt_in' => 'ALTER TABLE users ADD COLUMN directory_opt_in INTEGER DEFAULT 0',
        'notify_announcements' => 'ALTER TABLE users ADD COLUMN notify_announcements INTEGER DEFAULT 0',
        'must_change_password' => 'ALTER TABLE users ADD COLUMN must_change_password INTEGER DEFAULT 0',
        'remember_hash' => 'ALTER TABLE users ADD COLUMN remember_hash TEXT NULL',
    );
    foreach ($wanted as $name => $sql) {
        if (!in_array($name, $existing, true)) {
            $pdo->exec($sql);
        }
    }
}

function ensure_future_dinners(PDO $pdo) {
    // The lodge meets on the [Your stated meeting nights], with dinner before the
    // meeting. Keep the dinners table stocked with those dates for the
    // next ten weeks so nobody has to add them by hand. Existing dinners
    // and their claims are never changed or removed.
    $labels = array(
        'Dinner lead / cook',
        'Main dish',
        'Side dish',
        'Side dish',
        'Bread / rolls',
        'Drinks',
        'Ice',
        'Dessert',
        'Plates / utensils',
    );
    $today = new DateTimeImmutable('today');
    $last = $today->modify('+10 weeks');
    $check = $pdo->prepare('SELECT COUNT(*) FROM dinners WHERE date = ?');
    $dStmt = $pdo->prepare('INSERT INTO dinners (date, note) VALUES (?, ?)');
    $sStmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by) VALUES (?, ?, NULL)');
    $pdo->beginTransaction();
    for ($day = $today; $day <= $last; $day = $day->modify('+1 day')) {
        if ($day->format('N') !== '4') {
            continue; // Thursdays only.
        }
        $dom = (int)$day->format('j');
        $isFirst = $dom >= 1 && $dom <= 7;
        $isThird = $dom >= 15 && $dom <= 21;
        if (!$isFirst && !$isThird) {
            continue; // [Your stated meeting nights] only.
        }
        $date = $day->format('Y-m-d');
        $check->execute(array($date));
        if ((int)$check->fetchColumn() > 0) {
            continue;
        }
        $dStmt->execute(array($date, ''));
        $dinnerId = (int)$pdo->lastInsertId();
        foreach ($labels as $label) {
            $sStmt->execute(array($dinnerId, $label));
        }
    }
    $pdo->commit();
}

function portal_seed_dinners(PDO $pdo) {
    $count = (int)$pdo->query('SELECT COUNT(*) FROM dinners')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $dinners = array(
        array('[YYYY-MM-DD]', 'Raffle drawing night'),
        array('2027-01-07', ''),
        array('2027-01-21', ''),
        array('2027-02-04', ''),
        array('2027-02-18', ''),
        array('2027-03-04', ''),
        array('2027-03-18', ''),
    );
    $labels = array(
        'Dinner lead / cook',
        'Main dish',
        'Side dish',
        'Side dish',
        'Bread / rolls',
        'Drinks',
        'Ice',
        'Dessert',
        'Plates / utensils',
    );
    $pdo->beginTransaction();
    $dStmt = $pdo->prepare('INSERT INTO dinners (date, note) VALUES (?, ?)');
    $sStmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by) VALUES (?, ?, NULL)');
    foreach ($dinners as $d) {
        $dStmt->execute(array($d[0], $d[1]));
        $dinnerId = (int)$pdo->lastInsertId();
        foreach ($labels as $label) {
            $sStmt->execute(array($dinnerId, $label));
        }
    }
    $pdo->commit();
}

function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// ---- Member remember-me ---------------------------------------------------
// Members (and only members) can stay signed in on their own phone: a
// random token rides in an httpOnly cookie for 30 days, only its sha256
// hash is stored on the account, the token rotates on every use, and
// signing out clears it. Officers always sign in with a password.

function remember_cookie_name() {
    return 'LODGEREMEMBER';
}

function remember_set_cookie($token, $expires) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie(remember_cookie_name(), $token, array(
        'expires' => $expires,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
}

function remember_issue($userId) {
    $token = bin2hex(random_bytes(32));
    $stmt = db()->prepare('UPDATE users SET remember_hash = ? WHERE id = ?');
    $stmt->execute(array(hash('sha256', $token), (int)$userId));
    remember_set_cookie($token, time() + 30 * 24 * 60 * 60);
}

function remember_clear($userId) {
    if ($userId !== null) {
        try {
            $stmt = db()->prepare('UPDATE users SET remember_hash = NULL WHERE id = ?');
            $stmt->execute(array((int)$userId));
        } catch (Exception $ex) {
            // Clearing the cookie below still ends the remembered sign-in
            // on this device.
        }
    }
    remember_set_cookie('', time() - 42000);
}

function remember_try_login() {
    // Called only when there is no session yet. Returns the member the
    // cookie belongs to, or null. A matched token is rotated, so a
    // copied cookie value works at most once.
    $name = remember_cookie_name();
    if (empty($_COOKIE[$name])) {
        return null;
    }
    $token = (string)$_COOKIE[$name];
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }
    try {
        $stmt = db()->prepare("SELECT id FROM users WHERE remember_hash = ? AND active = 1 AND role = 'member'");
        $stmt->execute(array(hash('sha256', $token)));
        $row = $stmt->fetch();
    } catch (Exception $ex) {
        return null;
    }
    if (!$row) {
        return null;
    }
    $_SESSION['user_id'] = (int)$row['id'];
    remember_issue((int)$row['id']);
    return (int)$row['id'];
}

function current_user() {
    portal_session_start();
    if (empty($_SESSION['user_id'])) {
        remember_try_login();
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, username, role, active, created_at, must_change_password FROM users WHERE id = ?');
    $stmt->execute(array((int)$_SESSION['user_id']));
    $user = $stmt->fetch();
    if (!$user || (int)$user['active'] !== 1) {
        return null;
    }
    return $user;
}

function require_login() {
    $user = current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    // An account an officer set up (or reset by hand) carries a temporary
    // password: the holder chooses their own before anything else opens.
    if (!empty($user['must_change_password'])) {
        $script = isset($_SERVER['SCRIPT_NAME']) ? basename((string)$_SERVER['SCRIPT_NAME']) : '';
        if ($script !== 'changepass.php' && $script !== 'logout.php') {
            header('Location: changepass.php');
            exit;
        }
    }
    return $user;
}

function require_role($role) {
    $user = require_login();
    if ($role === 'admin' && $user['role'] !== 'admin') {
        http_response_code(403);
        render_header('No access', $user);
        echo '<div class="card"><h1>No access</h1>';
        echo '<p>This page is for administrators only.</p></div>';
        render_footer();
        exit;
    }
    return $user;
}

function require_officer() {
    // Officer tools (inbox, events, announcements, library manager,
    // dinners) are for administrators and the Secretary. Member accounts
    // get their own hub pages instead.
    $user = require_login();
    if ($user['role'] !== 'admin' && $user['role'] !== 'secretary') {
        http_response_code(403);
        render_header('No access', $user);
        echo '<div class="card"><h1>No access</h1>';
        echo '<p>This page is for lodge officers. Your member pages are on the <a href="index.php">portal home</a>.</p></div>';
        render_footer();
        exit;
    }
    return $user;
}

// ---- Preference-based email ----------------------------------------------
// The same pattern as the dinner board notices: mail goes to active
// accounts with an email address on file and the named preference on.
// The preference name is whitelisted before it reaches the SQL.

function portal_mail_flag_users($flag, $subject, $body) {
    $allowed = array('notify_claims', 'notify_releases', 'notify_items', 'notify_announcements');
    if (!in_array($flag, $allowed, true)) {
        return 0;
    }
    $sent = 0;
    try {
        $stmt = db()->query("SELECT email FROM users WHERE active = 1 AND email IS NOT NULL AND email <> '' AND " . $flag . ' = 1');
        $headers = "From: Your Lodge Website <website@example.com>\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";
        foreach ($stmt->fetchAll() as $row) {
            $addr = (string)$row['email'];
            if (filter_var($addr, FILTER_VALIDATE_EMAIL) && mail($addr, $subject, $body, $headers)) {
                $sent++;
            }
        }
    } catch (Exception $ex) {
        // Email is best effort; it never breaks the page that asked.
    }
    return $sent;
}

function csrf_token() {
    portal_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check() {
    portal_session_start();
    $sent = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(403);
        exit('This form has expired. Go back and try again.');
    }
}

// ---- Login throttling -----------------------------------------------------
// Failed sign-ins are counted per username and address in a small file in
// the data folder. Five failures lock that combination for five minutes.

function throttle_path() {
    return portal_data_dir() . '/login_throttle.json';
}

function throttle_key($username) {
    $addr = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
    return hash('sha256', strtolower(trim((string)$username)) . '|' . $addr);
}

function throttle_load() {
    $path = throttle_path();
    if (!is_file($path)) {
        return array();
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : array();
}

function throttle_save($data) {
    file_put_contents(throttle_path(), json_encode($data), LOCK_EX);
}

function login_locked_seconds($username) {
    $data = throttle_load();
    $key = throttle_key($username);
    if (isset($data[$key]['lock_until']) && (int)$data[$key]['lock_until'] > time()) {
        return (int)$data[$key]['lock_until'] - time();
    }
    return 0;
}

function login_record_failure($username) {
    $data = throttle_load();
    $key = throttle_key($username);
    $entry = isset($data[$key]) ? $data[$key] : array('count' => 0, 'lock_until' => 0);
    if ((int)$entry['lock_until'] > 0 && (int)$entry['lock_until'] <= time()) {
        $entry = array('count' => 0, 'lock_until' => 0);
    }
    $entry['count'] = (int)$entry['count'] + 1;
    if ($entry['count'] >= 5) {
        $entry['lock_until'] = time() + 300;
        $entry['count'] = 0;
    }
    $data[$key] = $entry;
    throttle_save($data);
}

function login_clear_failures($username) {
    $data = throttle_load();
    $key = throttle_key($username);
    if (isset($data[$key])) {
        unset($data[$key]);
        throttle_save($data);
    }
}

function lodge_name() {
    static $name = null;
    if ($name === null) {
        $name = 'Your Lodge Name';
        $cfgFile = __DIR__ . '/../site.config.json';
        if (is_file($cfgFile)) {
            $cfg = json_decode((string)file_get_contents($cfgFile), true);
            if (is_array($cfg) && !empty($cfg['lodgeName'])) {
                $name = (string)$cfg['lodgeName'];
            }
        }
    }
    return $name;
}


// ---- Shared page frame ----------------------------------------------------

function portal_nav_link($href, $label) {
    // One nav link; the link for the page being viewed carries
    // aria-current so the stylesheet can set it apart.
    $current = isset($_SERVER['SCRIPT_NAME']) ? basename((string)$_SERVER['SCRIPT_NAME']) : '';
    $target = basename(str_replace('\\', '/', (string)$href));
    $attr = ($current !== '' && $target === $current) ? ' aria-current="page"' : '';
    return '<a href="' . $href . '"' . $attr . '>' . $label . '</a>';
}

function render_header($title, $user) {
    echo '<!DOCTYPE html>' . "\n";
    echo '<html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow">';
    echo '<title>' . e($title) . ' - ' . e(lodge_name()) . ' Portal</title>';
    echo '<link rel="stylesheet" href="portal.css">';
    echo '</head><body>';
    echo '<header class="topbar"><div class="wrap">';
    echo '<p class="brand">' . e(lodge_name()) . ' <span class="brand-sub">Portal</span></p>';
    if ($user !== null) {
        echo '<p class="who">Signed in as <strong>' . e($user['username']) . '</strong> (' . e($user['role']) . ')</p>';
        echo '<nav class="mainnav">';
        echo portal_nav_link('index.php', 'Home');
        if ($user['role'] === 'member') {
            echo portal_nav_link('member-library.php', 'Library');
            echo portal_nav_link('../dinner/', 'Dinner Board');
            echo portal_nav_link('directory.php', 'Directory');
            echo portal_nav_link('account.php', 'Account');
        } else {
            echo portal_nav_link('inbox.php', 'Inbox');
            echo portal_nav_link('events.php', 'Events');
            echo portal_nav_link('announcements.php', 'Announcements');
            echo portal_nav_link('library.php', 'Library');
            echo portal_nav_link('dinners.php', 'Dinners');
            echo portal_nav_link('account.php', 'Account');
            echo portal_nav_link('users.php', 'Users');
            if ($user['role'] === 'admin') {
                echo portal_nav_link('pages.php', 'Pages');
                echo portal_nav_link('settings.php', 'Settings');
            }
        }
        echo portal_nav_link('logout.php', 'Sign out');
        echo '</nav>';
    }
    echo '</div></header>';
    echo '<main class="wrap">';
}

function render_footer() {
    echo '</main>';
    echo '<footer class="foot"><div class="wrap">';
    echo '<p><a href="../index.html">Public site</a> &middot; <a href="../members/">Members hub</a> &middot; <a href="../dinner/">Dinner board</a></p>';
    echo '</div></footer>';
    echo '</body></html>';
}
