<?php
// Secretary and administrators: manage the meeting dinners behind the
// dinner board. Add a dinner, edit its note, or remove a future dinner
// that nobody has claimed an item for yet. The [Your stated meeting night]
// dinners are added automatically; this page is for changes.

require __DIR__ . '/lib.php';
$user = require_officer();
$pdo = db();

function dinner_slot_labels() {
    return array(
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
}

function valid_dinner_date($d) {
    $dt = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pretty_date($d) {
    $ts = strtotime((string)$d);
    return $ts === false ? (string)$d : date('l, F j, Y', $ts);
}

$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'add') {
        $date = trim((string)(isset($_POST['date']) ? $_POST['date'] : ''));
        $note = trim((string)(isset($_POST['note']) ? $_POST['note'] : ''));
        if (!valid_dinner_date($date)) {
            $error = 'Choose a valid dinner date.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM dinners WHERE date = ?');
            $stmt->execute(array($date));
            if ((int)$stmt->fetchColumn() > 0) {
                $error = 'A dinner already exists for ' . pretty_date($date) . '. Edit its note below instead.';
            } else {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO dinners (date, note) VALUES (?, ?)');
                $stmt->execute(array($date, mb_substr($note, 0, 200)));
                $dinnerId = (int)$pdo->lastInsertId();
                $sStmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by) VALUES (?, ?, NULL)');
                foreach (dinner_slot_labels() as $label) {
                    $sStmt->execute(array($dinnerId, $label));
                }
                $pdo->commit();
                $notice = 'Dinner added for ' . pretty_date($date) . ' with the standard nine items.';
            }
        }
    } elseif ($action === 'note') {
        $dinnerId = (int)(isset($_POST['dinner_id']) ? $_POST['dinner_id'] : 0);
        $note = trim((string)(isset($_POST['note']) ? $_POST['note'] : ''));
        $stmt = $pdo->prepare('SELECT id, date FROM dinners WHERE id = ?');
        $stmt->execute(array($dinnerId));
        $target = $stmt->fetch();
        if (!$target) {
            $error = 'That dinner no longer exists.';
        } else {
            $stmt = $pdo->prepare('UPDATE dinners SET note = ? WHERE id = ?');
            $stmt->execute(array(mb_substr($note, 0, 200), $dinnerId));
            $notice = 'Note saved for ' . pretty_date($target['date']) . '.';
        }
    } elseif ($action === 'delete') {
        $dinnerId = (int)(isset($_POST['dinner_id']) ? $_POST['dinner_id'] : 0);
        $stmt = $pdo->prepare('SELECT id, date FROM dinners WHERE id = ?');
        $stmt->execute(array($dinnerId));
        $target = $stmt->fetch();
        if (!$target) {
            $error = 'That dinner no longer exists.';
        } elseif ((string)$target['date'] < date('Y-m-d')) {
            $error = 'Only future dinners can be deleted.';
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM slots WHERE dinner_id = ? AND claimed_by IS NOT NULL AND claimed_by <> ''");
            $stmt->execute(array($dinnerId));
            if ((int)$stmt->fetchColumn() > 0) {
                $error = 'That dinner cannot be deleted because one or more items are already claimed. Release the claims on the dinner board first.';
            } else {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('DELETE FROM slots WHERE dinner_id = ?');
                $stmt->execute(array($dinnerId));
                $stmt = $pdo->prepare('DELETE FROM dinners WHERE id = ?');
                $stmt->execute(array($dinnerId));
                $pdo->commit();
                $notice = 'Dinner for ' . pretty_date($target['date']) . ' deleted.';
            }
        }
    }
}

$stmt = $pdo->prepare('SELECT d.id, d.date, d.note, COUNT(s.id) AS slot_count, SUM(CASE WHEN s.claimed_by IS NOT NULL AND s.claimed_by <> \'\' THEN 1 ELSE 0 END) AS claimed_count FROM dinners d LEFT JOIN slots s ON s.dinner_id = d.id WHERE d.date >= ? GROUP BY d.id ORDER BY d.date ASC, d.id ASC');
$stmt->execute(array(date('Y-m-d')));
$dinners = $stmt->fetchAll();

render_header('Dinners', $user);
echo '<h1>Dinners</h1>';
echo '<p class="lede">Meeting dinners for the [Your stated meeting nights] are added automatically for the next ten weeks. Use this page for extra dinners, note changes, and removing a future dinner nobody has claimed yet.</p>';
if ($notice !== '') {
    echo '<p class="notice ok">' . e($notice) . '</p>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}

echo '<div class="card"><h2>Add a dinner</h2>';
echo '<form method="post" action="dinners.php">';
echo csrf_field();
echo '<input type="hidden" name="action" value="add">';
echo '<label for="f-date">Date</label>';
echo '<input type="date" id="f-date" name="date" required>';
echo '<label for="f-note">Note (optional)</label>';
echo '<input type="text" id="f-note" name="note" maxlength="200" placeholder="Example: Raffle drawing night">';
echo '<p><button class="btn" type="submit">Add dinner with the standard items</button></p>';
echo '</form></div>';

echo '<div class="card"><h2>Upcoming dinners</h2>';
if (!$dinners) {
    echo '<p>No upcoming dinners on the board.</p>';
} else {
    echo '<div class="table-scroll"><table>';
    echo '<thead><tr><th>Date</th><th>Claimed</th><th>Note</th><th>Delete</th></tr></thead><tbody>';
    foreach ($dinners as $row) {
        $claimed = isset($row['claimed_count']) ? (int)$row['claimed_count'] : 0;
        $total = (int)$row['slot_count'];
        echo '<tr>';
        echo '<td>' . e(pretty_date($row['date'])) . '<br>' . e($row['date']) . '</td>';
        echo '<td>' . $claimed . ' of ' . $total . '</td>';
        echo '<td><form method="post" action="dinners.php" class="inline">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="note">';
        echo '<input type="hidden" name="dinner_id" value="' . (int)$row['id'] . '">';
        echo '<input type="text" name="note" value="' . e(isset($row['note']) ? $row['note'] : '') . '" maxlength="200" placeholder="Note">';
        echo '<button class="btn small" type="submit">Save</button>';
        echo '</form></td>';
        echo '<td><form method="post" action="dinners.php" class="inline" onsubmit="return confirm(\'Delete this dinner?\');">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="delete">';
        echo '<input type="hidden" name="dinner_id" value="' . (int)$row['id'] . '">';
        echo '<button class="btn small" type="submit">Delete</button>';
        echo '</form></td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    echo '<p>A dinner can only be deleted while none of its items are claimed.</p>';
}
echo '</div>';
render_footer();
