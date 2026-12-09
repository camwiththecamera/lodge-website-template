<?php
// The members' reading view of the library: the same PDF and DOCX
// documents the officers manage on the Library page, listed for reading.
// Every book opens through read.php, which checks the sign-in before it
// streams the file, so a book link never works for anyone outside the
// portal. The files themselves stay behind the members folder's server
// password, untouched.

require __DIR__ . '/lib.php';
$user = require_login();

$libDir = __DIR__ . '/../members/library';

function member_library_files($dir) {
    $out = array();
    if (!is_dir($dir)) {
        return $out;
    }
    $names = scandir($dir);
    if ($names === false) {
        return $out;
    }
    foreach ($names as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        if ($name === '.htaccess') {
            continue;
        }
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, array('pdf', 'docx'), true)) {
            continue;
        }
        if (!is_file($dir . '/' . $name)) {
            continue;
        }
        $out[] = $name;
    }
    usort($out, 'strcasecmp');
    return $out;
}

function member_library_title($name) {
    // File names are slugs (florida-floorwork-manual-2025.pdf); show the
    // brother a readable title instead.
    $base = (string)pathinfo($name, PATHINFO_FILENAME);
    $base = str_replace(array('-', '_'), ' ', $base);
    return ucwords($base);
}

$files = member_library_files($libDir);

render_header('Library', $user);
echo '<h1>Member Library</h1>';
echo '<p class="lede">Books and documents the lodge keeps for its members. Tap a title to open it.</p>';

if (!$files) {
    echo '<div class="card"><p>The library has no books yet. The Secretary adds them from the officers\' Library page.</p></div>';
} else {
    foreach ($files as $name) {
        echo '<div class="card dir-row">';
        echo '<p class="dir-name"><a href="read.php?f=' . e(rawurlencode($name)) . '" target="_blank" rel="noopener">' . e(member_library_title($name)) . '</a></p>';
        echo '<p class="dir-line">' . e(strtoupper((string)pathinfo($name, PATHINFO_EXTENSION))) . ' document</p>';
        echo '</div>';
    }
}
render_footer();
