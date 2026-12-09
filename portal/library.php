<?php
// Your Lodge Name - Portal member library manager.
// Lists, uploads, and deletes files in members/library/. Uploads are PDF or
// DOCX only, up to 25 MB. Protected system files (.htaccess) are never
// listed, uploaded, or deleted here.
require_once __DIR__ . '/lib.php';
$user = require_officer();

$libDir = __DIR__ . '/../members/library';
$maxBytes = 25 * 1024 * 1024;
$allowedExt = ['pdf', 'docx'];

function b_human_size($bytes) {
    $bytes = (float)$bytes;
    if ($bytes >= 1048576) { return number_format($bytes / 1048576, 1) . ' MB'; }
    if ($bytes >= 1024) { return number_format($bytes / 1024, 1) . ' KB'; }
    return (int)$bytes . ' B';
}

function list_library($dir) {
    $out = [];
    if (!is_dir($dir)) { return $out; }
    $names = scandir($dir);
    if ($names === false) { return $out; }
    foreach ($names as $name) {
        if ($name === '.' || $name === '..') { continue; }
        if ($name === '.htaccess') { continue; }
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'docx'], true)) { continue; }
        $path = $dir . '/' . $name;
        if (!is_file($path)) { continue; }
        $out[] = [
            'name' => $name,
            'size' => filesize($path),
            'mtime' => filemtime($path),
        ];
    }
    usort($out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    return $out;
}

$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'delete') {
        $name = basename((string)($_POST['name'] ?? ''));
        $path = $libDir . '/' . $name;
        if ($name !== '' && $name !== '.htaccess' && is_file($path)) {
            unlink($path);
        }
        header('Location: library.php?msg=deleted');
        exit;
    }

    if ($action === 'upload') {
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $errors[] = 'No file was received. Choose a PDF or DOCX file and try again.';
        } else {
            $f = $_FILES['file'];
            $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'No file was chosen.';
            } elseif ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                $errors[] = 'That file is larger than the server upload limit. Try a smaller file.';
            } elseif ($err !== UPLOAD_ERR_OK) {
                $errors[] = 'The upload failed. Please try again.';
            } elseif ((int)($f['size'] ?? 0) > $maxBytes) {
                $errors[] = 'That file is larger than 25 MB.';
            } else {
                $orig = basename((string)($f['name'] ?? ''));
                $ext = strtolower((string)pathinfo($orig, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowedExt, true)) {
                    $errors[] = 'Only PDF and DOCX files can be uploaded to the library.';
                } else {
                    $base = (string)pathinfo($orig, PATHINFO_FILENAME);
                    $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', $base);
                    $base = trim((string)$base, '-.');
                    if ($base === '') { $base = 'document'; }
                    $candidate = $base . '.' . $ext;
                    $n = 1;
                    while (file_exists($libDir . '/' . $candidate)) {
                        $n++;
                        $candidate = $base . '-' . $n . '.' . $ext;
                    }
                    if (!is_dir($libDir) || !move_uploaded_file((string)$f['tmp_name'], $libDir . '/' . $candidate)) {
                        $errors[] = 'The file could not be saved. Please try again.';
                    } else {
                        header('Location: library.php?msg=uploaded');
                        exit;
                    }
                }
            }
        }
    }
}

$messages = [
    'uploaded' => 'File uploaded to the library.',
    'deleted' => 'File deleted from the library.',
];
$flash = $messages[(string)($_GET['msg'] ?? '')] ?? '';

$files = list_library($libDir);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Library - Your Lodge Name Portal</title>
<link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="portal-header">
  <div class="portal-title">Your Lodge Name Portal</div>
  <nav class="portal-nav">
    <a href="index.php">Dashboard</a>
    <a href="inbox.php">Inbox</a>
    <a href="events.php">Events</a>
    <a href="announcements.php">Announcements</a>
    <a href="library.php" aria-current="page">Library</a>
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
  <h1>Member library files</h1>
  <p>These are the files members can open from the Member Library. Uploads must be PDF or DOCX, up to 25 MB.</p>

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
    <h2>Upload a file</h2>
    <form method="post" action="library.php" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="upload">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= $maxBytes ?>">
      <p class="field">
        <label for="lib-file">Choose a PDF or DOCX file</label>
        <input type="file" id="lib-file" name="file" accept=".pdf,.docx" required>
      </p>
      <p><button type="submit" class="btn">Upload</button></p>
    </form>
  </section>

  <?php if (!$files): ?>
  <p>The library has no files yet.</p>
  <?php else: ?>
  <div class="items">
    <?php foreach ($files as $file): ?>
    <article class="card item">
      <h2><?= e($file['name']) ?></h2>
      <p class="meta"><?= e(b_human_size($file['size'])) ?> - Updated <?= e(date('Y-m-d', (int)$file['mtime'])) ?></p>
      <div class="actions">
        <a class="btn" href="../members/library/<?= e(rawurlencode($file['name'])) ?>" target="_blank" rel="noopener">Open</a>
        <form method="post" action="library.php" onsubmit="return confirm('Delete this file from the library?');">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="name" value="<?= e($file['name']) ?>">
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
