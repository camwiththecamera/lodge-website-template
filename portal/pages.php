<?php
// Administrator only: edit the words on the public pages.
// The editable text lives in assets/content.json; the pages themselves
// carry the same words as built-in text, and a small script on each
// page swaps in the edited version when one exists. A missing or empty
// value changes nothing, so the site can never be broken from here.
// Layout, code, and new pages stay developer work, on purpose.
// Every save first keeps the previous file in the content_versions
// table (the last ten), and Undo restores it; undoing is itself saved
// the same way, so an undo can be undone.

require __DIR__ . '/lib.php';
$user = require_role('admin');
$pdo = db();

$contentFile = __DIR__ . '/../assets/content.json';
$assetsDir = __DIR__ . '/../assets';

function pages_def() {
    return array(
        'home' => array(
            'title' => 'Home page',
            'blocks' => array(
                'home.headline' => array(
                    'label' => 'Headline',
                    'hint' => 'The big line at the top of the home page.',
                    'max' => 120,
                    'rows' => 2,
                ),
                'home.intro' => array(
                    'label' => 'Introduction paragraph',
                    'hint' => 'Under the headline: what the lodge is and who its members are.',
                    'max' => 700,
                    'rows' => 5,
                ),
                'home.meeting' => array(
                    'label' => 'Meeting invitation line',
                    'hint' => 'The bold line under the introduction: meeting nights, dinner time, meeting time.',
                    'max' => 200,
                    'rows' => 2,
                ),
            ),
        ),
        'visit' => array(
            'title' => 'Visit page',
            'blocks' => array(
                'visit.directions' => array(
                    'label' => 'Dinner times, dress, and what to bring',
                    'hint' => 'On the Visit page, in the "Come to dinner first" card: when dinner and the meeting are, what to wear, what to bring.',
                    'max' => 500,
                    'rows' => 4,
                ),
                'visit.expect' => array(
                    'label' => 'What to expect when you arrive',
                    'hint' => 'On the Visit page, under the times: what happens when a guest walks in.',
                    'max' => 600,
                    'rows' => 5,
                ),
            ),
        ),
        'faq' => array(
            'title' => 'Join and FAQ page',
            'blocks' => array(
                'faq.intro' => array(
                    'label' => 'Introduction line',
                    'hint' => 'The line under the "Frequently Asked Questions" heading.',
                    'max' => 200,
                    'rows' => 2,
                ),
                'faq.joining' => array(
                    'label' => 'How joining works',
                    'hint' => 'The first answer on the page: how a man asks, gets to know the lodge, petitions, and is voted on.',
                    'max' => 800,
                    'rows' => 6,
                ),
            ),
        ),
    );
}

function load_content($file) {
    $empty = array('blocks' => array(), 'heroPhoto' => '');
    if (!is_file($file)) {
        return $empty;
    }
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data)) {
        return $empty;
    }
    $blocks = array();
    if (isset($data['blocks']) && is_array($data['blocks'])) {
        foreach ($data['blocks'] as $key => $value) {
            if (is_string($value) && $value !== '') {
                $blocks[(string)$key] = $value;
            }
        }
    }
    $photo = isset($data['heroPhoto']) && is_string($data['heroPhoto']) ? $data['heroPhoto'] : '';
    return array('blocks' => $blocks, 'heroPhoto' => $photo);
}

function content_file_text($file) {
    if (is_file($file)) {
        $text = (string)file_get_contents($file);
        if (trim($text) !== '') {
            return $text;
        }
    }
    return "{\"blocks\": {}, \"heroPhoto\": \"\"}\n";
}

function snapshot_content(PDO $pdo, $file, $username) {
    $stmt = $pdo->prepare('INSERT INTO content_versions (created_at, username, json) VALUES (?, ?, ?)');
    $stmt->execute(array(date('Y-m-d H:i:s'), (string)$username, content_file_text($file)));
    // Keep only the last ten versions.
    $pdo->exec('DELETE FROM content_versions WHERE id NOT IN (SELECT id FROM content_versions ORDER BY id DESC LIMIT 10)');
}

function write_content($file, $content) {
    $json = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $tmp = $file . '.tmp';
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        return false;
    }
    if (!rename($tmp, $file)) {
        if (is_file($tmp)) {
            unlink($tmp);
        }
        return false;
    }
    return true;
}

function latest_version(PDO $pdo) {
    $row = $pdo->query('SELECT id, created_at, username, json FROM content_versions ORDER BY id DESC LIMIT 1')->fetch();
    return $row ? $row : null;
}

$defs = pages_def();
$page = isset($_GET['page']) ? (string)$_GET['page'] : '';
if ($page !== '' && !isset($defs[$page])) {
    $page = '';
}
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'undo') {
        $version = latest_version($pdo);
        if ($version === null) {
            $error = 'There is no earlier version to go back to yet.';
        } else {
            // Saving the current state first makes the undo itself
            // undoable.
            snapshot_content($pdo, $contentFile, $user['username']);
            $tmp = $contentFile . '.tmp';
            if (file_put_contents($tmp, (string)$version['json'], LOCK_EX) === false || !rename($tmp, $contentFile)) {
                $error = 'The earlier version could not be restored. Nothing was changed.';
                if (is_file($tmp)) {
                    unlink($tmp);
                }
            } else {
                $notice = 'Undone. The page text is back to the version saved ' . $version['created_at'] . ' by ' . $version['username'] . '.';
            }
        }
    } elseif ($action === 'save') {
        $page = isset($_POST['page']) ? (string)$_POST['page'] : '';
        if (!isset($defs[$page])) {
            $error = 'That page is not on the editable list.';
        } else {
            $content = load_content($contentFile);
            $problems = array();
            foreach ($defs[$page]['blocks'] as $key => $def) {
                $value = trim((string)(isset($_POST['block_' . str_replace('.', '_', $key)]) ? $_POST['block_' . str_replace('.', '_', $key)] : ''));
                if (mb_strlen($value) > (int)$def['max']) {
                    $problems[] = $def['label'] . ' is too long (maximum ' . (int)$def['max'] . ' characters).';
                } else {
                    if ($value === '') {
                        unset($content['blocks'][$key]);
                    } else {
                        $content['blocks'][$key] = $value;
                    }
                }
            }
            if (count($problems) > 0) {
                $error = implode(' ', $problems);
            } else {
                snapshot_content($pdo, $contentFile, $user['username']);
                if (write_content($contentFile, $content)) {
                    $notice = 'Saved. The ' . $defs[$page]['title'] . ' now shows the new words. Clearing a field entirely brings back the built-in wording.';
                } else {
                    $error = 'The words could not be saved. Nothing was changed.';
                }
            }
        }
    } elseif ($action === 'photo') {
        $page = 'home';
        if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
            $error = 'No photo was received. Choose a photo and try again.';
        } else {
            $f = $_FILES['photo'];
            $err = (int)(isset($f['error']) ? $f['error'] : UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                $error = 'No photo was chosen.';
            } elseif ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                $error = 'That photo is larger than the server upload limit. Try a smaller one.';
            } elseif ($err !== UPLOAD_ERR_OK) {
                $error = 'The upload failed. Please try again.';
            } elseif ((int)(isset($f['size']) ? $f['size'] : 0) > 5 * 1024 * 1024) {
                $error = 'That photo is larger than 5 MB. Please use a smaller copy.';
            } else {
                $info = function_exists('getimagesize') ? @getimagesize((string)$f['tmp_name']) : false;
                $mime = is_array($info) && isset($info['mime']) ? (string)$info['mime'] : '';
                $exts = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp');
                if (!isset($exts[$mime])) {
                    $error = 'That file is not a photo the site can use. Choose a JPG, PNG, or WebP image.';
                } else {
                    $filename = 'home-photo.' . $exts[$mime];
                    if (!move_uploaded_file((string)$f['tmp_name'], $assetsDir . '/' . $filename)) {
                        $error = 'The photo could not be saved. Please try again.';
                    } else {
                        $content = load_content($contentFile);
                        $old = (string)$content['heroPhoto'];
                        snapshot_content($pdo, $contentFile, $user['username']);
                        $content['heroPhoto'] = $filename;
                        if (write_content($contentFile, $content)) {
                            if ($old !== '' && $old !== $filename && preg_match('/^home-photo\.(jpg|png|webp)$/', $old) === 1 && is_file($assetsDir . '/' . $old)) {
                                unlink($assetsDir . '/' . $old);
                            }
                            $notice = 'Photo saved. The home page now shows the new photo.';
                        } else {
                            $error = 'The photo was uploaded but could not be put on the page. Nothing else was changed.';
                        }
                    }
                }
            }
        }
    } elseif ($action === 'photo_remove') {
        $page = 'home';
        $content = load_content($contentFile);
        $old = (string)$content['heroPhoto'];
        snapshot_content($pdo, $contentFile, $user['username']);
        $content['heroPhoto'] = '';
        if (write_content($contentFile, $content)) {
            if ($old !== '' && preg_match('/^home-photo\.(jpg|png|webp)$/', $old) === 1 && is_file($assetsDir . '/' . $old)) {
                unlink($assetsDir . '/' . $old);
            }
            $notice = 'Photo removed. The home page is back to the lodge seal in that spot.';
        } else {
            $error = 'The photo could not be removed. Nothing was changed.';
        }
    }
}

$content = load_content($contentFile);
$version = latest_version($pdo);

render_header('Edit pages', $user);
echo '<h1>Edit a page</h1>';
echo '<p class="lede">Change the words on the public pages. Saving is instant, and the words that were there before are kept, so Undo can always bring them back. Leave a field empty to use the built-in wording.</p>';
if ($notice !== '') {
    echo '<p class="notice ok">' . e($notice) . '</p>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}
if ($version !== null) {
    echo '<div class="card"><h2>Undo</h2>';
    echo '<p>The last change was saved ' . e($version['created_at']) . ' by ' . e($version['username']) . '.</p>';
    echo '<form method="post" action="pages.php">';
    echo csrf_field();
    echo '<input type="hidden" name="action" value="undo">';
    echo '<p><button class="btn" type="submit">Undo last change</button></p>';
    echo '</form></div>';
}

if ($page === '') {
    echo '<div class="grid">';
    foreach ($defs as $key => $def) {
        echo '<a class="tile" href="pages.php?page=' . e($key) . '"><span class="tile-title">' . e($def['title']) . '</span>';
        echo '<span class="tile-text">Edit ' . count($def['blocks']) . ' piece' . (count($def['blocks']) === 1 ? '' : 's') . ' of wording.</span></a>';
    }
    echo '</div>';
} else {
    $def = $defs[$page];
    echo '<p><a href="pages.php">All pages</a></p>';
    echo '<div class="card"><h2>' . e($def['title']) . ' wording</h2>';
    echo '<form method="post" action="pages.php?page=' . e($page) . '">';
    echo csrf_field();
    echo '<input type="hidden" name="action" value="save">';
    echo '<input type="hidden" name="page" value="' . e($page) . '">';
    foreach ($def['blocks'] as $key => $block) {
        $fieldName = 'block_' . str_replace('.', '_', $key);
        $value = isset($content['blocks'][$key]) ? (string)$content['blocks'][$key] : '';
        echo '<label for="f-' . e($fieldName) . '">' . e($block['label']) . '</label>';
        echo '<p class="hint">' . e($block['hint']) . '</p>';
        echo '<textarea id="f-' . e($fieldName) . '" name="' . e($fieldName) . '" rows="' . (int)$block['rows'] . '" maxlength="' . (int)$block['max'] . '" data-count="' . (int)$block['max'] . '">' . e($value) . '</textarea>';
        echo '<p class="hint"><span class="count" data-count-for="f-' . e($fieldName) . '">' . (int)mb_strlen($value) . '</span> of ' . (int)$block['max'] . ' characters</p>';
    }
    echo '<p><button class="btn" type="submit">Save the words</button></p>';
    echo '</form></div>';

    if ($page === 'home') {
        echo '<div class="card"><h2>Home page photo</h2>';
        if ((string)$content['heroPhoto'] !== '') {
            echo '<p>The home page is showing the uploaded photo (' . e($content['heroPhoto']) . ') in the dinner photo spot.</p>';
        } else {
            echo '<p>The home page is showing the lodge seal in the dinner photo spot. Upload a photo of the lodge or a dinner to use it there instead.</p>';
        }
        echo '<form method="post" action="pages.php?page=home" enctype="multipart/form-data">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="photo">';
        echo '<label for="f-photo">Choose a photo (JPG, PNG, or WebP, up to 5 MB)</label>';
        echo '<input type="file" id="f-photo" name="photo" accept=".jpg,.jpeg,.png,.webp" required>';
        echo '<p><button class="btn" type="submit">Upload and use this photo</button></p>';
        echo '</form>';
        if ((string)$content['heroPhoto'] !== '') {
            echo '<form method="post" action="pages.php?page=home" onsubmit="return confirm(\'Remove the uploaded photo and go back to the seal?\');">';
            echo csrf_field();
            echo '<input type="hidden" name="action" value="photo_remove">';
            echo '<p><button class="btn small" type="submit">Remove the photo</button></p>';
            echo '</form>';
        }
        echo '</div>';
    }
}
echo '<script>(function(){var areas=document.querySelectorAll("textarea[data-count]");for(var i=0;i<areas.length;i++){(function(a){var out=document.querySelector("[data-count-for=\"" + a.id + "\"]");if(!out)return;var f=function(){out.textContent=String(a.value.length);};a.addEventListener("input",f);f();})(areas[i]);}})();</script>';
render_footer();
