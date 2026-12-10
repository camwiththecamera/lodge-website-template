<?php
// Your Lodge Name: Dinner Board API.
// JSON in/out. Shares the portal SQLite database (../portal/data/portal.sqlite)
// and creates the dinners/slots tables plus the standard seed data if missing,
// so the board works even before the portal installer runs. No login: the
// board lives at an unlisted address and is shared with brothers by email.
header('Content-Type: application/json; charset=UTF-8');

function json_out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}
function field(array $src, string $key, int $max): string {
    $v = trim((string)($src[$key] ?? ''));
    $v = str_replace(["\r", "\n"], ' ', $v);
    return mb_substr($v, 0, $max);
}
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dir = __DIR__ . '/../portal/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $pdo = new PDO('sqlite:' . $dir . '/portal.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE IF NOT EXISTS dinners (id INTEGER PRIMARY KEY, date TEXT, note TEXT DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS slots (id INTEGER PRIMARY KEY, dinner_id INTEGER, label TEXT, claimed_by TEXT NULL, detail TEXT DEFAULT '', custom INTEGER DEFAULT 0)");
    // Older databases: a claim also records what the brother is bringing
    // (detail), and a brother-added dish is marked custom so releasing it
    // removes the row instead of returning it to the needed list.
    $slotCols = [];
    foreach ($pdo->query('PRAGMA table_info(slots)')->fetchAll(PDO::FETCH_ASSOC) as $col) {
        $slotCols[] = (string)$col['name'];
    }
    if (!in_array('detail', $slotCols, true)) {
        $pdo->exec("ALTER TABLE slots ADD COLUMN detail TEXT DEFAULT ''");
    }
    if (!in_array('custom', $slotCols, true)) {
        $pdo->exec("ALTER TABLE slots ADD COLUMN custom INTEGER DEFAULT 0");
    }
    $count = (int)$pdo->query('SELECT COUNT(*) FROM dinners')->fetchColumn();
    if ($count === 0) {
        $seedDinners = [
            ['[YYYY-MM-DD]', 'Raffle drawing night'],
            ['2027-01-07', ''],
            ['2027-01-21', ''],
            ['2027-02-04', ''],
            ['2027-02-18', ''],
            ['2027-03-04', ''],
            ['2027-03-18', ''],
        ];
        $seedSlots = ['Dinner lead / cook', 'Main dish', 'Side dish', 'Side dish', 'Bread / rolls', 'Drinks', 'Ice', 'Dessert', 'Plates / utensils'];
        $pdo->beginTransaction();
        $dStmt = $pdo->prepare('INSERT INTO dinners (date, note) VALUES (:date, :note)');
        $sStmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by) VALUES (:dinner_id, :label, NULL)');
        foreach ($seedDinners as $d) {
            $dStmt->execute([':date' => $d[0], ':note' => $d[1]]);
            $dinnerId = (int)$pdo->lastInsertId();
            foreach ($seedSlots as $label) {
                $sStmt->execute([':dinner_id' => $dinnerId, ':label' => $label]);
            }
        }
        $pdo->commit();
    }
    ensure_future_dinners($pdo);
    return $pdo;
}
function ensure_future_dinners(PDO $pdo): void {
    // The lodge meets on the [Your stated meeting nights], with dinner before the
    // meeting. Keep the board stocked with those dinners for the next ten
    // weeks so nobody has to add them by hand. Existing dinners and their
    // claims are never changed or removed.
    $labels = ['Dinner lead / cook', 'Main dish', 'Side dish', 'Side dish', 'Bread / rolls', 'Drinks', 'Ice', 'Dessert', 'Plates / utensils'];
    $today = new DateTimeImmutable('today');
    $last = $today->modify('+10 weeks');
    $check = $pdo->prepare('SELECT COUNT(*) FROM dinners WHERE date = :date');
    $dStmt = $pdo->prepare('INSERT INTO dinners (date, note) VALUES (:date, :note)');
    $sStmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by) VALUES (:dinner_id, :label, NULL)');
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
        $check->execute([':date' => $date]);
        if ((int)$check->fetchColumn() > 0) {
            continue;
        }
        $dStmt->execute([':date' => $date, ':note' => '']);
        $dinnerId = (int)$pdo->lastInsertId();
        foreach ($labels as $label) {
            $sStmt->execute([':dinner_id' => $dinnerId, ':label' => $label]);
        }
    }
    $pdo->commit();
}
function secretary_email(): string {
    // The Secretary's address lives in site.config.json; fall back to the
    // known address so a notice is never lost over a missing config file.
    try {
        $cfgFile = __DIR__ . '/../site.config.json';
        if (is_file($cfgFile)) {
            $cfg = json_decode((string)file_get_contents($cfgFile), true);
            if (is_array($cfg) && !empty($cfg['secretaryEmail']) && filter_var((string)$cfg['secretaryEmail'], FILTER_VALIDATE_EMAIL)) {
                return (string)$cfg['secretaryEmail'];
            }
        }
    } catch (Throwable $ignored) {
        // Fall through to the default address.
    }
    return 'secretary@example.com';
}
function notify_recipients(PDO $pdo, string $flag): array {
    // Notices go to the brothers who asked for them: active portal
    // accounts with an email address and the matching preference on.
    // When nobody qualifies (or the accounts table is not there yet, as
    // before the portal installer runs), the Secretary's address is the
    // fallback, so a notice is never lost before preferences are set.
    try {
        if (!in_array($flag, ['notify_claims', 'notify_releases', 'notify_items'], true)) {
            return [secretary_email()];
        }
        $stmt = $pdo->query("SELECT email FROM users WHERE active = 1 AND email IS NOT NULL AND email <> '' AND " . $flag . ' = 1');
        $emails = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $addr = (string)$row['email'];
            if (filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $addr;
            }
        }
        if ($emails) {
            return $emails;
        }
    } catch (Throwable $ignored) {
        // Fall through to the Secretary fallback below.
    }
    return [secretary_email()];
}
function notify_watchers(PDO $pdo, string $flag, string $subject, string $body): void {
    // Best effort only: a mail problem must never change the board's answer.
    try {
        $headers = "From: Your Lodge Website <website@example.com>\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";
        foreach (notify_recipients($pdo, $flag) as $to) {
            mail($to, $subject, $body, $headers);
        }
    } catch (Throwable $ignored) {
    }
}
function dinner_line(string $date, string $note): string {
    $line = date('l, F j, Y', strtotime($date)) . ' (' . $date . ')';
    if ($note !== '') {
        $line .= ' - ' . $note;
    }
    return $line;
}
function slot_notice(PDO $pdo, int $slotId): ?array {
    $stmt = $pdo->prepare('SELECT s.label AS label, s.claimed_by AS claimed_by, s.detail AS detail, s.custom AS custom, d.date AS date, d.note AS note FROM slots s JOIN dinners d ON d.id = s.dinner_id WHERE s.id = :id');
    $stmt->execute([':id' => $slotId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}
function board_state(PDO $pdo): array {
    $dinners = [];
    $dRows = $pdo->query('SELECT id, date, note FROM dinners ORDER BY date ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
    $sStmt = $pdo->prepare('SELECT id, label, claimed_by, detail, custom FROM slots WHERE dinner_id = :id ORDER BY id ASC');
    foreach ($dRows as $d) {
        $sStmt->execute([':id' => (int)$d['id']]);
        $slots = [];
        foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $slots[] = [
                'id' => (int)$s['id'],
                'label' => $s['label'],
                'claimed_by' => ($s['claimed_by'] === null || $s['claimed_by'] === '') ? null : $s['claimed_by'],
                'detail' => (string)($s['detail'] ?? ''),
                'custom' => (int)($s['custom'] ?? 0) === 1,
            ];
        }
        $dinners[] = [
            'id' => (int)$d['id'],
            'date' => $d['date'],
            'note' => $d['note'],
            'slots' => $slots,
        ];
    }
    return ['dinners' => $dinners];
}

$action = (string)($_GET['action'] ?? '');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    $pdo = db();
} catch (Throwable $e) {
    json_out(['error' => 'The dinner board database is not available right now. Please try again later.'], 500);
}

if ($action === 'state') {
    if ($method !== 'GET') {
        json_out(['error' => 'Method not allowed.'], 405);
    }
    json_out(board_state($pdo));
}

if (!in_array($action, ['claim', 'release', 'add_slot'], true)) {
    json_out(['error' => 'Unknown action.'], 400);
}
if ($method !== 'POST') {
    json_out(['error' => 'Method not allowed.'], 405);
}

// POST body: JSON first, form fields as a fallback.
$raw = file_get_contents('php://input');
$data = json_decode((string)$raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

// Honeypot: real brothers never see or fill this field. Pretend success.
if (!empty($data['website'] ?? '')) {
    json_out(['ok' => true]);
}

// Simple rate limit: one change per address per minute, mirroring the form handlers.
$lock = sys_get_temp_dir() . '/lodge-dinner-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.lock';
if (file_exists($lock) && (time() - filemtime($lock)) < 60) {
    json_out(['error' => 'Please wait a minute before making another change.'], 429);
}

try {
    if ($action === 'claim') {
        $slotId = (int)($data['slot_id'] ?? 0);
        $name = field($data, 'name', 80);
        $detail = field($data, 'detail', 120);
        if ($slotId <= 0 || $name === '' || $detail === '') {
            json_out(['error' => 'The board needs your name and what you are bringing.'], 422);
        }
        $stmt = $pdo->prepare("UPDATE slots SET claimed_by = :name, detail = :detail WHERE id = :id AND (claimed_by IS NULL OR claimed_by = '')");
        $stmt->execute([':name' => $name, ':detail' => $detail, ':id' => $slotId]);
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT claimed_by FROM slots WHERE id = :id');
            $check->execute([':id' => $slotId]);
            $row = $check->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                json_out(['error' => 'That item no longer exists.'], 404);
            }
            json_out(['error' => 'That item was just claimed by ' . $row['claimed_by'] . '. Please pick another.'], 409);
        }
        touch($lock);
        try {
            $notice = slot_notice($pdo, $slotId);
            if ($notice !== null) {
                notify_watchers($pdo, 'notify_claims',
                    '[example.com] Dinner board: item claimed',
                    "A dinner board item was claimed.\n\n"
                    . 'Dinner: ' . dinner_line((string)$notice['date'], (string)$notice['note']) . "\n"
                    . 'Item: ' . $notice['label'] . "\n"
                    . 'Bringing: ' . $detail . "\n"
                    . 'Brother: ' . $name . "\n"
                );
            }
        } catch (Throwable $ignored) {
            // The claim is saved; the notice is best effort.
        }
        json_out(['ok' => true, 'slot_id' => $slotId, 'claimed_by' => $name, 'detail' => $detail]);
    }

    if ($action === 'release') {
        $slotId = (int)($data['slot_id'] ?? 0);
        if ($slotId <= 0) {
            json_out(['error' => 'The board needs to know which item to release.'], 422);
        }
        // Read the slot first so the notice can name the brother who held
        // the claim, and so a missing slot still answers 404 as before.
        $before = slot_notice($pdo, $slotId);
        if ($before === null) {
            json_out(['error' => 'That item no longer exists.'], 404);
        }
        if ((int)($before['custom'] ?? 0) === 1) {
            $stmt = $pdo->prepare('DELETE FROM slots WHERE id = :id');
        } else {
            $stmt = $pdo->prepare("UPDATE slots SET claimed_by = NULL, detail = '' WHERE id = :id");
        }
        $stmt->execute([':id' => $slotId]);
        touch($lock);
        $releasedName = ($before['claimed_by'] === null || $before['claimed_by'] === '') ? '' : (string)$before['claimed_by'];
        if ($releasedName !== '') {
            notify_watchers($pdo, 'notify_releases',
                '[example.com] Dinner board: item released',
                "A dinner board claim was released.\n\n"
                . 'Dinner: ' . dinner_line((string)$before['date'], (string)$before['note']) . "\n"
                . 'Item: ' . $before['label'] . "\n"
                . 'Was claimed by: ' . $releasedName . "\n"
            );
        }
        json_out(['ok' => true, 'slot_id' => $slotId]);
    }

    // add_slot: with a name, the brother is adding a dish he is bringing,
    // so it lands already claimed by him (and marked custom). Without a
    // name it is an unclaimed item for the needed list, as before.
    $dinnerId = (int)($data['dinner_id'] ?? 0);
    $label = field($data, 'label', 80);
    $name = field($data, 'name', 80);
    if ($dinnerId <= 0 || $label === '') {
        json_out(['error' => 'The board needs the dinner and the item name.'], 422);
    }
    $check = $pdo->prepare('SELECT id FROM dinners WHERE id = :id');
    $check->execute([':id' => $dinnerId]);
    if ($check->fetch(PDO::FETCH_ASSOC) === false) {
        json_out(['error' => 'That dinner no longer exists.'], 404);
    }
    if ($name !== '') {
        $stmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by, detail, custom) VALUES (:dinner_id, :label, :name, \'\', 1)');
        $stmt->execute([':dinner_id' => $dinnerId, ':label' => $label, ':name' => $name]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO slots (dinner_id, label, claimed_by) VALUES (:dinner_id, :label, NULL)');
        $stmt->execute([':dinner_id' => $dinnerId, ':label' => $label]);
    }
    $newSlotId = (int)$pdo->lastInsertId();
    touch($lock);
    try {
        $lookup = $pdo->prepare('SELECT date, note FROM dinners WHERE id = :id');
        $lookup->execute([':id' => $dinnerId]);
        $dRow = $lookup->fetch(PDO::FETCH_ASSOC);
        if ($dRow !== false) {
            notify_watchers($pdo, 'notify_items',
                '[example.com] Dinner board: item added',
                "A new item was added to the dinner board.\n\n"
                . 'Dinner: ' . dinner_line((string)$dRow['date'], (string)$dRow['note']) . "\n"
                . 'Item: ' . $label . "\n"
                . ($name !== '' ? 'Brother: ' . $name . "\n" : '')
            );
        }
    } catch (Throwable $ignored) {
        // The item is saved; the notice is best effort.
    }
    json_out(['ok' => true, 'slot_id' => $newSlotId, 'dinner_id' => $dinnerId, 'label' => $label, 'claimed_by' => $name !== '' ? $name : null]);
} catch (Throwable $e) {
    json_out(['error' => 'The change could not be saved. Please try again.'], 500);
}
