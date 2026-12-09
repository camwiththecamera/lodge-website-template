<?php
// Your Lodge Name - Portal lodge events editor.
// Edits assets/lodge-events.json, which the public Events page and the
// members hub render. The whole file is rewritten on every change.
require_once __DIR__ . '/lib.php';
$user = require_officer();

$eventsFile = __DIR__ . '/../assets/lodge-events.json';

function load_events($file) {
    if (!is_file($file)) { return []; }
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data) || !isset($data['events']) || !is_array($data['events'])) { return []; }
    return $data['events'];
}

function save_events($file, $events) {
    $out = ['events' => array_values($events)];
    file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
}

function b_valid_date($d) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function find_event($events, $id) {
    foreach ($events as $i => $ev) {
        if (is_array($ev) && (string)($ev['id'] ?? '') === $id) { return $i; }
    }
    return -1;
}

$events = load_events($eventsFile);
$errors = [];
$editEvent = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'delete') {
        $idx = find_event($events, (string)($_POST['id'] ?? ''));
        if ($idx >= 0) {
            array_splice($events, $idx, 1);
            save_events($eventsFile, $events);
        }
        header('Location: events.php?msg=deleted');
        exit;
    }
    if ($action === 'save') {
        $id = (string)($_POST['id'] ?? '');
        $title = trim((string)($_POST['title'] ?? ''));
        $date = trim((string)($_POST['date'] ?? ''));
        $time = trim((string)($_POST['time'] ?? ''));
        $audience = (string)($_POST['audience'] ?? 'public');
        $description = trim((string)($_POST['description'] ?? ''));
        if (!in_array($audience, ['public', 'members'], true)) { $audience = 'public'; }
        if ($title === '') { $errors[] = 'Title is required.'; }
        if (!b_valid_date($date)) { $errors[] = 'Date must be a valid date (YYYY-MM-DD).'; }
        if ($time === '') { $errors[] = 'Time is required.'; }
        if (!$errors) {
            $record = [
                'id' => $id !== '' ? $id : 'ev-' . bin2hex(random_bytes(6)),
                'title' => mb_substr($title, 0, 200),
                'date' => $date,
                'time' => mb_substr($time, 0, 40),
                'audience' => $audience,
                'description' => mb_substr($description, 0, 2000),
            ];
            $idx = find_event($events, $record['id']);
            if ($idx >= 0) { $events[$idx] = $record; } else { $events[] = $record; }
            save_events($eventsFile, $events);
            header('Location: events.php?msg=saved');
            exit;
        }
        $editEvent = [
            'id' => $id,
            'title' => $title,
            'date' => $date,
            'time' => $time,
            'audience' => $audience,
            'description' => $description,
        ];
    }
}

if ($editEvent === null && isset($_GET['edit'])) {
    $idx = find_event($events, (string)$_GET['edit']);
    if ($idx >= 0) { $editEvent = $events[$idx]; }
}

$messages = [
    'saved' => 'Event saved.',
    'deleted' => 'Event deleted.',
];
$flash = $messages[(string)($_GET['msg'] ?? '')] ?? '';

$display = $events;
usort($display, function ($a, $b) {
    return strcmp((string)($a['date'] ?? ''), (string)($b['date'] ?? ''));
});

$form = $editEvent !== null ? $editEvent : ['id' => '', 'title' => '', 'date' => '', 'time' => '', 'audience' => 'public', 'description' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Events - Your Lodge Name Portal</title>
<link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="portal-header">
  <div class="portal-title">Your Lodge Name Portal</div>
  <nav class="portal-nav">
    <a href="index.php">Dashboard</a>
    <a href="inbox.php">Inbox</a>
    <a href="events.php" aria-current="page">Events</a>
    <a href="announcements.php">Announcements</a>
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
  <h1>Lodge events</h1>
  <p>Public events appear on the website Events page. Members events appear in the members hub.</p>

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
    <h2><?= $editEvent !== null ? 'Edit event' : 'Add an event' ?></h2>
    <form method="post" action="events.php">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= e((string)$form['id']) ?>">
      <p class="field">
        <label for="ev-title">Title</label>
        <input type="text" id="ev-title" name="title" required maxlength="200" value="<?= e((string)$form['title']) ?>">
      </p>
      <p class="field">
        <label for="ev-date">Date</label>
        <input type="date" id="ev-date" name="date" required value="<?= e((string)$form['date']) ?>">
      </p>
      <p class="field">
        <label for="ev-time">Time</label>
        <input type="text" id="ev-time" name="time" required maxlength="40" placeholder="6:00 PM" value="<?= e((string)$form['time']) ?>">
      </p>
      <p class="field">
        <label for="ev-audience">Audience</label>
        <select id="ev-audience" name="audience">
          <option value="public"<?= $form['audience'] === 'public' ? ' selected' : '' ?>>Public</option>
          <option value="members"<?= $form['audience'] === 'members' ? ' selected' : '' ?>>Members only</option>
        </select>
      </p>
      <p class="field">
        <label for="ev-description">Description</label>
        <textarea id="ev-description" name="description" rows="4" maxlength="2000"><?= e((string)$form['description']) ?></textarea>
      </p>
      <p>
        <button type="submit" class="btn">Save event</button>
        <?php if ($editEvent !== null): ?>
        <a href="events.php">Cancel editing</a>
        <?php endif; ?>
      </p>
    </form>
  </section>

  <?php if (!$display): ?>
  <p>No lodge events yet.</p>
  <?php else: ?>
  <div class="items">
    <?php foreach ($display as $ev): ?>
    <article class="card item">
      <h2><?= e((string)($ev['title'] ?? '')) ?></h2>
      <p class="meta"><?= e((string)($ev['date'] ?? '')) ?> - <?= e((string)($ev['time'] ?? '')) ?> - <?= ($ev['audience'] ?? 'public') === 'members' ? 'Members only' : 'Public' ?></p>
      <?php if (!empty($ev['description'])): ?>
      <p><?= nl2br(e((string)$ev['description'])) ?></p>
      <?php endif; ?>
      <div class="actions">
        <a class="btn" href="events.php?edit=<?= e((string)($ev['id'] ?? '')) ?>">Edit</a>
        <form method="post" action="events.php" onsubmit="return confirm('Delete this event?');">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= e((string)($ev['id'] ?? '')) ?>">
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
