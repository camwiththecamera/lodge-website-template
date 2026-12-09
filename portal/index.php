<?php
// Portal home. Members land on a hub: the library, the dinner board,
// announcements, the directory, and their account. Officers land on a
// task home in plain verbs, topped by a "This week" strip with the next
// dinner, the unread inbox count, and any account requests waiting.
// Administrators also see an attention line when a request has waited
// more than two days, and the Undo button when a page edit exists.

require __DIR__ . '/lib.php';
$user = require_login();
$pdo = db();

function pretty_dinner_date($d) {
    $ts = strtotime((string)$d);
    return $ts === false ? (string)$d : date('l, F j, Y', $ts);
}

if ($user['role'] === 'member') {
    // Announcements render here, straight from the same file the public
    // pages read, with the same expiry rule.
    $annFile = __DIR__ . '/../assets/announcements.json';
    $announcements = array();
    if (is_file($annFile)) {
        $data = json_decode((string)file_get_contents($annFile), true);
        if (is_array($data) && isset($data['items']) && is_array($data['items'])) {
            $today = date('Y-m-d');
            foreach ($data['items'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (!empty($item['expires']) && (string)$item['expires'] < $today) {
                    continue;
                }
                $announcements[] = $item;
            }
        }
    }

    render_header('Home', $user);
    echo '<h1>Welcome, ' . e($user['username']) . '</h1>';
    echo '<p class="lede">Your lodge pages. Everything here is one tap away.</p>';

    if ($announcements) {
        echo '<h2 id="announcements">Announcements</h2>';
        foreach ($announcements as $item) {
            echo '<div class="card">';
            if (!empty($item['title'])) {
                echo '<h2>' . e($item['title']) . '</h2>';
            }
            if (!empty($item['body'])) {
                echo '<p>' . nl2br(e($item['body'])) . '</p>';
            }
            echo '</div>';
        }
    }

    echo '<div class="grid">';
    echo '<a class="tile" href="member-library.php"><span class="tile-title">Library</span>';
    echo '<span class="tile-text">Read the books and documents the lodge keeps for its members.</span></a>';
    echo '<a class="tile" href="../dinner/"><span class="tile-title">Dinner Board</span>';
    echo '<span class="tile-text">See the dinner schedule and claim an item to bring.</span></a>';
    echo '<a class="tile" href="index.php#announcements"><span class="tile-title">Announcements</span>';
    echo '<span class="tile-text">The latest lodge notices, at the top of this page.</span></a>';
    echo '<a class="tile" href="directory.php"><span class="tile-title">Member Directory</span>';
    echo '<span class="tile-text">Phone numbers and emails of the brothers who asked to be listed.</span></a>';
    echo '<a class="tile" href="account.php"><span class="tile-title">My Account</span>';
    echo '<span class="tile-text">Your email, phone, directory listing, and notice choices.</span></a>';
    echo '</div>';
    render_footer();
    exit;
}

// ---- Officer home ---------------------------------------------------------

$unread = 0;
try {
    $unread = (int)$pdo->query('SELECT COUNT(*) FROM submissions WHERE is_read = 0')->fetchColumn();
} catch (Exception $ex) {
    $unread = 0;
}
$pendingRequests = 0;
try {
    $pendingRequests = (int)$pdo->query('SELECT COUNT(*) FROM account_requests')->fetchColumn();
} catch (Exception $ex) {
    $pendingRequests = 0;
}
$nextDinner = null;
$nextClaimed = 0;
$nextTotal = 0;
try {
    $stmt = $pdo->prepare('SELECT id, date, note FROM dinners WHERE date >= ? ORDER BY date ASC LIMIT 1');
    $stmt->execute(array(date('Y-m-d')));
    $nextDinner = $stmt->fetch();
    if ($nextDinner) {
        $stmt = $pdo->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN claimed_by IS NOT NULL AND claimed_by <> \'\' THEN 1 ELSE 0 END) AS claimed FROM slots WHERE dinner_id = ?');
        $stmt->execute(array((int)$nextDinner['id']));
        $counts = $stmt->fetch();
        if ($counts) {
            $nextTotal = (int)$counts['total'];
            $nextClaimed = (int)$counts['claimed'];
        }
    }
} catch (Exception $ex) {
    $nextDinner = null;
}
$staleRequests = 0;
if ($user['role'] === 'admin') {
    try {
        $cutoff = date('Y-m-d H:i:s', time() - 48 * 3600);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM account_requests WHERE created_at < ?');
        $stmt->execute(array($cutoff));
        $staleRequests = (int)$stmt->fetchColumn();
    } catch (Exception $ex) {
        $staleRequests = 0;
    }
}
$hasVersion = false;
if ($user['role'] === 'admin') {
    try {
        $hasVersion = (int)$pdo->query('SELECT COUNT(*) FROM content_versions')->fetchColumn() > 0;
    } catch (Exception $ex) {
        $hasVersion = false;
    }
}

render_header('Home', $user);
echo '<h1>Home</h1>';
echo '<p class="lede">Welcome, ' . e($user['username']) . '. Pick a task below.</p>';

if ($staleRequests > 0) {
    echo '<p class="notice error">' . $staleRequests . ' account request' . ($staleRequests === 1 ? ' has' : 's have') . ' been waiting more than 2 days. <a href="users.php">Review them in Users</a>.</p>';
}

echo '<div class="card week-strip"><h2>This week</h2>';
if ($nextDinner) {
    $open = $nextTotal - $nextClaimed;
    echo '<p class="week-item"><strong>Next dinner:</strong> ' . e(pretty_dinner_date($nextDinner['date']));
    if (!empty($nextDinner['note'])) {
        echo ' (' . e($nextDinner['note']) . ')';
    }
    echo '<br>';
    if ($nextTotal === 0) {
        echo 'No items on the board yet.';
    } elseif ($open === 0) {
        echo 'All slots claimed (' . $nextClaimed . ' of ' . $nextTotal . ').';
    } else {
        echo $nextClaimed . ' of ' . $nextTotal . ' items claimed, ' . $open . ' still open.';
    }
    echo ' <a href="dinners.php">Open Dinners</a></p>';
} else {
    echo '<p class="week-item"><strong>Next dinner:</strong> none on the schedule. <a href="dinners.php">Add one</a></p>';
}
echo '<p class="week-item"><strong>Inbox:</strong> ';
echo $unread > 0 ? $unread . ' unread message' . ($unread === 1 ? '' : 's') . '.' : 'Nothing unread.';
echo ' <a href="inbox.php">Open the Inbox</a></p>';
echo '<p class="week-item"><strong>Account requests:</strong> ';
echo $pendingRequests > 0 ? $pendingRequests . ' waiting for review.' : 'None waiting.';
echo ' <a href="users.php">Open Users</a></p>';
echo '</div>';

echo '<div class="grid">';
if ($user['role'] === 'admin') {
    echo '<a class="tile" href="settings.php"><span class="tile-title">Change meeting details</span>';
    echo '<span class="tile-text">Lodge name, contact details, address, and meeting information.</span></a>';
    echo '<a class="tile" href="pages.php"><span class="tile-title">Edit a page</span>';
    echo '<span class="tile-text">Change the words on the home, visit, and FAQ pages.</span></a>';
}
echo '<a class="tile" href="announcements.php"><span class="tile-title">Post an announcement</span>';
echo '<span class="tile-text">Put a short notice on the home page, the events page, and the member home.</span></a>';
echo '<a class="tile" href="library.php"><span class="tile-title">Add a book</span>';
echo '<span class="tile-text">Upload and manage the files in the members-only library.</span></a>';
echo '<a class="tile" href="dinners.php"><span class="tile-title">Add a dinner</span>';
echo '<span class="tile-text">Add meeting dinners, edit their notes, and see how many items are claimed.</span></a>';
echo '<a class="tile" href="inbox.php"><span class="tile-title">Read messages</span>';
echo '<span class="tile-text">Messages to the Secretary, sickness and distress reports, and interest inquiries from the website.</span>';
if ($unread > 0) {
    echo '<span class="badge">' . $unread . ' unread</span>';
}
echo '</a>';
echo '<a class="tile" href="users.php"><span class="tile-title">Accounts and requests</span>';
echo '<span class="tile-text">Review account requests and manage portal accounts.</span>';
if ($pendingRequests > 0) {
    echo '<span class="badge">' . $pendingRequests . ' waiting</span>';
}
echo '</a>';
echo '<a class="tile" href="events.php"><span class="tile-title">Lodge events</span>';
echo '<span class="tile-text">Add and edit the lodge events shown on the public site.</span></a>';
echo '<a class="tile" href="../dinner/"><span class="tile-title">Dinner Board</span>';
echo '<span class="tile-text">See the dinner schedule and who has claimed each item.</span></a>';
echo '</div>';

if ($hasVersion) {
    echo '<div class="card"><h2>Page wording</h2>';
    echo '<p>A page edit has been saved from the Pages editor. If it was a mistake, the words that were there before are kept.</p>';
    echo '<form method="post" action="pages.php">';
    echo csrf_field();
    echo '<input type="hidden" name="action" value="undo">';
    echo '<p><button class="btn" type="submit">Undo last change</button></p>';
    echo '</form></div>';
}
render_footer();
