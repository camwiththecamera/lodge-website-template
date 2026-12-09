<?php
// Gated library reader: streams one library document to a signed-in
// portal user (any role). The requested name must match a real PDF or
// DOCX in the library folder exactly, so nothing outside that folder
// can be reached through this script. The library files themselves stay
// behind the members folder's server password, untouched.

require __DIR__ . '/lib.php';
$user = require_login();

$libDir = __DIR__ . '/../members/library';
$name = isset($_GET['f']) ? (string)$_GET['f'] : '';

// Build the allowed list from the folder itself: only a name that is
// really there, with a document extension, can be served.
$allowed = array();
if (is_dir($libDir)) {
    $names = scandir($libDir);
    if ($names !== false) {
        foreach ($names as $entry) {
            $ext = strtolower((string)pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($ext, array('pdf', 'docx'), true) && is_file($libDir . '/' . $entry)) {
                $allowed[] = $entry;
            }
        }
    }
}

if (!in_array($name, $allowed, true)) {
    http_response_code(404);
    render_header('Not found', $user);
    echo '<div class="card"><h1>Not found</h1>';
    echo '<p>That document is not in the library. Open the <a href="member-library.php">Member Library</a> and tap the title there.</p></div>';
    render_footer();
    exit;
}

$path = $libDir . '/' . $name;
$ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
$type = $ext === 'pdf'
    ? 'application/pdf'
    : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

header('Content-Type: ' . $type);
header('Content-Length: ' . (string)filesize($path));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $name) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
