<?php
// Your Lodge Name - Portal announcements editor.
// Edits assets/announcements.json, which the homepage and the Events page
// render until each item expires. The whole file is rewritten on every change.
require_once __DIR__ . '/lib.php';
$user = require_officer();

$annFile = __DIR__ . '/../assets/announcements.json';

function load_announcements($file) {
    if (!is_file($file)) { return []; }
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) { return []; }
    return $data['items'];
}

function save_announcements($file, $items) {
    $out = ['items' => array_values($items)];
    file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
}

function b_valid_date($d) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function find_announcement($items, $id) {
    foreach ($items as $i => $it) {
        if (is_array($it) && (string)($it['id'] ?? '') === $id) { return $i; }
    }
    return -1;
}

$items = load_announcements($annFile);
$errors = [];
$editItem = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'delete') {
        $idx = find_announcement($items, (string)($_POST['id'] ?? ''));
        if ($idx >= 0) {
            array_splice($items, $idx, 1);
            save_announcements($annFile, $items);
        }
        header('Location: announcements.php?msg=deleted');
        exit;
    }
    if ($action === 'save') {
        $id = (string)($_POST['id'] ?? '');
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $expires = trim((string)($_POST['expires'] ?? ''));
        if ($title === '') { $errors[] = 'Title is required.'; }
        if ($body === '') { $errors[] = 'Body text is required.'; }
        if ($expires !== '' && !b_valid_date($expires)) { $errors[] = 'Expiry date must be a valid date (YYYY-MM-DD), or left blank.'; }
        if (!$errors) {
            $isNew = $id === '';
            $record = [
                'id' => $id !== '' ? $id : 'an-' . bin2hex(random_bytes(6)),
                'title' => mb_substr($title, 0, 200),
                'body' => mb_substr($body, 0, 4000),
                'expires' => $expires !== '' ? $expires : null,
            ];
            $idx = find_announcement($items, $record['id']);
            if ($idx >= 0) { $items[$idx] = $record; } else { array_unshift($items, $record); }
            save_announcements($annFile, $items);
            // A new announcement can also go out by email, but only to
            // the brothers who asked for announcement emails on their
            // Account page. Edits never re-send.
            $emailed = 0;
            if ($isNew && !empty($_POST['email_members'])) {
                $mailBody = $record['body'] . "\n\n"
                    . "Posted to the Your Lodge website by " . (string)($user['username'] ?? '') . ".\n"
                    . "You are receiving this because you asked for lodge announcements by email. Turn it off any time on your portal Account page.\n";
                $emailed = portal_mail_flag_users(
                    'notify_announcements',
                    '[example.com] Lodge announcement: ' . $record['title'],
                    $mailBody
                );
            }
            header('Location: announcements.php?msg=' . ($emailed > 0 ? 'saved_emailed' : 'saved'));
            exit;
        }
        $editItem = [
            'id' => $id,
            'title' => $title,
            'body' => $body,
            'expires' => $expires,
        ];
    }
}

if ($editItem === null && isset($_GET['edit'])) {
    $idx = find_announcement($items, (string)$_GET['edit']);
    if ($idx >= 0) { $editItem = $items[$idx]; }
}

$messages = [
    'saved' => 'Announcement saved.',
    'saved_emailed' => 'Announcement saved and emailed to the members who asked for announcement emails.',
    'deleted' => 'Announcement deleted.',
];
$flash = $messages[(string)($_GET['msg'] ?? '')] ?? '';

$form = $editItem !== null ? $editItem : ['id' => '', 'title' => '', 'body' => '', 'expires' => ''];
$formExpires = isset($form['expires']) && $form['expires'] !== null ? (string)$form['expires'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Announcements - Your Lodge Name Portal</title>
<link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="portal-header">
  <div class="portal-title">Your Lodge Name Portal</div>
  <nav class="portal-nav">
    <a href="index.php">Dashboard</a>
    <a href="inbox.php">Inbox</a>
    <a href="events.php">Events</a>
    <a href="announcements.php" aria-current="page">Announcements</a>
    <a href="library.php">Library</a>
    <a href="dinners.php">Dinners</a>
    <a href="account.php">Account</a>
    <a href="users.php">Users</a>
    <?php if (($user['role'] ?? '') === 'admin'): ?>
    <a href="pages.php">Pages</a>
    <a href="settings.php">Settings</a>
    <?php endif; ?>
    <a href="logout.php">Log out</a>
  </nav>
  <div class="portal-user">Signed in as <?= e((string)($user['username'] ?? '')) ?> (<?= e((string)($user['role'] ?? '')) ?>)</div>
</header>
<main class="portal-main">
  <h1>Announcements</h1>
  <p>Announcements appear on the homepage and the Events page until their expiry date. Leave the expiry blank to keep one up until it is deleted.</p>

  <?php if ($flash !== ''): ?>
  <p class="flash"><?= e($flash) ?></p>
  <?php endif; ?>

  <?php if ($errors): ?>
  <div class="errors">
    <?php foreach ($errors as $err): ?>
    <p><?= e($err) ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <section class="card">
    <h2><?= $editItem !== null ? 'Edit announcement' : 'Add an announcement' ?></h2>
    <form method="post" action="announcements.php">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= e((string)$form['id']) ?>">
      <p class="field">
        <label for="an-title">Title</label>
        <input type="text" id="an-title" name="title" required maxlength="200" value="<?= e((string)$form['title']) ?>">
      </p>
      <p class="field">
        <label for="an-body">Body</label>
        <textarea id="an-body" name="body" rows="5" required maxlength="4000"><?= e((string)$form['body']) ?></textarea>
      </p>
      <p class="field">
        <label for="an-expires">Expires (optional)</label>
        <input type="date" id="an-expires" name="expires" value="<?= e($formExpires) ?>">
      </p>
      <?php if ($editItem === null): ?>
      <p class="field">
        <label class="check"><input type="checkbox" name="email_members" value="1"> Also email this to members who asked for announcement emails</label>
      </p>
      <?php endif; ?>
      <p>
        <button type="submit" class="btn">Save announcement</button>
        <?php if ($editItem !== null): ?>
        <a href="announcements.php">Cancel editing</a>
        <?php endif; ?>
      </p>
    </form>
  </section>

  <?php if (!$items): ?>
  <p>No announcements yet.</p>
  <?php else: ?>
  <div class="items">
    <?php foreach ($items as $it): ?>
    <article class="card item">
      <h2><?= e((string)($it['title'] ?? '')) ?></h2>
      <p class="meta"><?= !empty($it['expires']) ? 'Expires ' . e((string)$it['expires']) : 'No expiry date' ?></p>
      <p><?= nl2br(e((string)($it['body'] ?? ''))) ?></p>
      <div class="actions">
        <a class="btn" href="announcements.php?edit=<?= e((string)($it['id'] ?? '')) ?>">Edit</a>
        <form method="post" action="announcements.php" onsubmit="return confirm('Delete this announcement?');">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= e((string)($it['id'] ?? '')) ?>">
          <button type="submit" class="btn btn-danger">Delete</button>
        </form>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
</body>
</html>
