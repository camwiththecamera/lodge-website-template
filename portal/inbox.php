<?php
// Your Lodge Name - Portal inbox.
// Lists submissions saved by the form handlers (Secretary messages,
// Sickness & Distress reports, and public interest inquiries), newest first.
require_once __DIR__ . '/lib.php';
$user = require_officer();
$pdo = db();

function inbox_redirect($kind, $msg) {
    $q = [];
    if ($kind !== '' && $kind !== 'all') { $q[] = 'kind=' . urlencode($kind); }
    if ($msg !== '') { $q[] = 'msg=' . urlencode($msg); }
    header('Location: inbox.php' . ($q ? '?' . implode('&', $q) : ''));
    exit;
}

function kind_label($k) {
    if ($k === 'sickness') { return 'Sickness & Distress'; }
    if ($k === 'interest') { return 'Interest inquiry'; }
    return 'Secretary message';
}

function field_label($k) {
    return ucwords(str_replace('_', ' ', (string)$k));
}

function summary_for($row) {
    $p = json_decode((string)$row['payload'], true);
    if (!is_array($p)) { return ''; }
    if ($row['kind'] === 'sickness') {
        return trim((string)($p['who'] ?? ''));
    }
    if ($row['kind'] === 'interest') {
        $name = trim((string)($p['name'] ?? ''));
        $city = trim((string)($p['city'] ?? ''));
        if ($name !== '' && $city !== '') { return $name . ' - ' . $city; }
        return $name !== '' ? $name : $city;
    }
    $name = trim((string)($p['name'] ?? ''));
    $subj = trim((string)($p['subject'] ?? ''));
    if ($name !== '' && $subj !== '') { return $name . ' - ' . $subj; }
    return $name !== '' ? $name : $subj;
}

$kind = (string)($_GET['kind'] ?? 'all');
if (!in_array($kind, ['all', 'secretary', 'sickness', 'interest'], true)) { $kind = 'all'; }

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');
    if ($id > 0 && $action === 'read') {
        $stmt = $pdo->prepare('UPDATE submissions SET is_read = 1 WHERE id = ?');
        $stmt->execute([$id]);
        inbox_redirect($kind, 'marked_read');
    }
    if ($id > 0 && $action === 'unread') {
        $stmt = $pdo->prepare('UPDATE submissions SET is_read = 0 WHERE id = ?');
        $stmt->execute([$id]);
        inbox_redirect($kind, 'marked_unread');
    }
    if ($id > 0 && $action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM submissions WHERE id = ?');
        $stmt->execute([$id]);
        inbox_redirect($kind, 'deleted');
    }
    inbox_redirect($kind, '');
}

$messages = [
    'marked_read' => 'Submission marked as read.',
    'marked_unread' => 'Submission marked as unread.',
    'deleted' => 'Submission deleted.',
];
$flash = $messages[(string)($_GET['msg'] ?? '')] ?? '';

$unreadCount = (int)$pdo->query('SELECT COUNT(*) FROM submissions WHERE is_read = 0')->fetchColumn();

$detail = null;
$viewId = (int)($_GET['view'] ?? 0);
if ($viewId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM submissions WHERE id = ?');
    $stmt->execute([$viewId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) { $detail = $row; }
}

if ($kind === 'all') {
    $rows = $pdo->query('SELECT * FROM submissions ORDER BY created_at DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare('SELECT * FROM submissions WHERE kind = ? ORDER BY created_at DESC, id DESC');
    $stmt->execute([$kind]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inbox - Your Lodge Name Portal</title>
<link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="portal-header">
  <div class="portal-title">Your Lodge Name Portal</div>
  <nav class="portal-nav">
    <a href="index.php">Dashboard</a>
    <a href="inbox.php" aria-current="page">Inbox</a>
    <a href="events.php">Events</a>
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
  <h1>Inbox</h1>
  <p><?= $unreadCount ?> unread submission<?= $unreadCount === 1 ? '' : 's' ?>.</p>

  <?php if ($flash !== ''): ?>
  <p class="flash"><?= e($flash) ?></p>
  <?php endif; ?>

  <nav class="portal-nav">
    <a href="inbox.php"<?= $kind === 'all' ? ' aria-current="page"' : '' ?>>All</a>
    <a href="inbox.php?kind=secretary"<?= $kind === 'secretary' ? ' aria-current="page"' : '' ?>>Secretary messages</a>
    <a href="inbox.php?kind=sickness"<?= $kind === 'sickness' ? ' aria-current="page"' : '' ?>>Sickness &amp; Distress</a>
    <a href="inbox.php?kind=interest"<?= $kind === 'interest' ? ' aria-current="page"' : '' ?>>Interest inquiries</a>
  </nav>

  <?php if ($detail !== null): ?>
  <section class="card">
    <h2><?= e(kind_label((string)$detail['kind'])) ?></h2>
    <p class="meta">Received <?= e((string)$detail['created_at']) ?> - <?= !empty($detail['is_read']) ? 'Read' : 'Unread' ?></p>
    <?php
    $payload = json_decode((string)$detail['payload'], true);
    if (is_array($payload) && $payload):
    ?>
    <dl>
      <?php foreach ($payload as $k => $v): ?>
      <dt><?= e(field_label($k)) ?></dt>
      <?php if (is_array($v)): ?>
      <dd><?= e(implode(', ', array_map('strval', $v))) ?></dd>
      <?php else: ?>
      <dd><?= nl2br(e((string)$v)) ?></dd>
      <?php endif; ?>
      <?php endforeach; ?>
    </dl>
    <?php else: ?>
    <pre><?= e((string)$detail['payload']) ?></pre>
    <?php endif; ?>
    <div class="actions">
      <?php if (!empty($detail['is_read'])): ?>
      <form method="post" action="inbox.php">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="action" value="unread">
        <button type="submit" class="btn">Mark unread</button>
      </form>
      <?php else: ?>
      <form method="post" action="inbox.php">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="action" value="read">
        <button type="submit" class="btn">Mark read</button>
      </form>
      <?php endif; ?>
      <form method="post" action="inbox.php" onsubmit="return confirm('Delete this submission? This cannot be undone.');">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="action" value="delete">
        <button type="submit" class="btn btn-danger">Delete</button>
      </form>
    </div>
    <p><a href="inbox.php<?= $kind !== 'all' ? '?kind=' . e($kind) : '' ?>">Back to the list</a></p>
  </section>
  <?php endif; ?>

  <?php if (!$rows): ?>
  <p>No submissions yet in this view.</p>
  <?php else: ?>
  <div class="items">
    <?php foreach ($rows as $row): ?>
    <article class="card item<?= !empty($row['is_read']) ? '' : ' unread' ?>">
      <h2><a href="inbox.php?view=<?= (int)$row['id'] ?><?= $kind !== 'all' ? '&amp;kind=' . e($kind) : '' ?>"><?= e(kind_label((string)$row['kind'])) ?></a></h2>
      <p class="meta"><?= e((string)$row['created_at']) ?> - <?= !empty($row['is_read']) ? 'Read' : 'Unread' ?></p>
      <?php $summary = summary_for($row); ?>
      <?php if ($summary !== ''): ?>
      <p><?= e($summary) ?></p>
      <?php endif; ?>
      <div class="actions">
        <?php if (!empty($row['is_read'])): ?>
        <form method="post" action="inbox.php">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
          <input type="hidden" name="action" value="unread">
          <button type="submit" class="btn">Mark unread</button>
        </form>
        <?php else: ?>
        <form method="post" action="inbox.php">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
          <input type="hidden" name="action" value="read">
          <button type="submit" class="btn">Mark read</button>
        </form>
        <?php endif; ?>
        <form method="post" action="inbox.php" onsubmit="return confirm('Delete this submission? This cannot be undone.');">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
          <input type="hidden" name="action" value="delete">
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
