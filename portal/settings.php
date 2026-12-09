<?php
// Administrator only: edits a fixed list of fields in site.config.json.
// Every other key in the file is carried through untouched, so the shop
// settings, links, and analytics values are never at risk here.

require __DIR__ . '/lib.php';
$user = require_role('admin');

$configPath = __DIR__ . '/../site.config.json';

$fields = array(
    'lodgeName' => 'Lodge name',
    'lodgeNameFull' => 'Lodge name (full form)',
    'phone' => 'Phone',
    'lodgeEmail' => 'Lodge email',
    'secretaryEmail' => 'Secretary email',
    'addressStreet' => 'Street address',
    'city' => 'City',
    'state' => 'State',
    'zip' => 'ZIP code',
);
$emailFields = array('lodgeEmail', 'secretaryEmail');
$meetingFields = array(
    'statedMeetings' => 'Stated meetings',
    'dinnerTime' => 'Dinner time',
    'meetingTime' => 'Meeting time',
    'dress' => 'Dress',
);

function load_config($path) {
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

$config = load_config($configPath);
$notice = '';
$error = '';

if ($config === null) {
    render_header('Settings', $user);
    echo '<h1>Settings</h1>';
    echo '<p class="notice error">The site settings file (site.config.json) could not be read. Nothing was changed.</p>';
    render_footer();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $problems = array();
    foreach ($fields as $key => $label) {
        $value = trim((string)(isset($_POST[$key]) ? $_POST[$key] : ''));
        if (strlen($value) > 200) {
            $problems[] = $label . ' is too long.';
        }
        if (in_array($key, $emailFields, true) && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $problems[] = $label . ' does not look like an email address.';
        }
        $config[$key] = $value;
    }
    if (!isset($config['meetingInfo']) || !is_array($config['meetingInfo'])) {
        $config['meetingInfo'] = array();
    }
    foreach ($meetingFields as $key => $label) {
        $value = trim((string)(isset($_POST['meeting_' . $key]) ? $_POST['meeting_' . $key] : ''));
        if (strlen($value) > 200) {
            $problems[] = $label . ' is too long.';
        }
        $config['meetingInfo'][$key] = $value;
    }
    if ($config['lodgeName'] === '') {
        $problems[] = 'Lodge name cannot be empty.';
    }
    if (count($problems) > 0) {
        $error = implode(' ', $problems);
    } else {
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $error = 'The settings could not be prepared for saving. Nothing was changed.';
        } else {
            $tmpPath = $configPath . '.tmp';
            if (file_put_contents($tmpPath, $json . "\n", LOCK_EX) === false || !rename($tmpPath, $configPath)) {
                $error = 'The settings file could not be written. Nothing was changed.';
                if (is_file($tmpPath)) {
                    unlink($tmpPath);
                }
            } else {
                $notice = 'Settings saved. The public site picks the new values up right away.';
                $config = load_config($configPath);
            }
        }
    }
}

render_header('Settings', $user);
echo '<h1>Settings</h1>';
echo '<p class="lede">These are the lodge details the public site reads from its settings file. Only the fields on this page can be changed here; everything else in the file stays as it is.</p>';
if ($notice !== '') {
    echo '<p class="notice ok">' . e($notice) . '</p>';
}
if ($error !== '') {
    echo '<p class="notice error">' . e($error) . '</p>';
}

echo '<div class="card"><form method="post" action="settings.php">';
echo csrf_field();
foreach ($fields as $key => $label) {
    $value = isset($config[$key]) && is_string($config[$key]) ? $config[$key] : '';
    $type = in_array($key, $emailFields, true) ? 'email' : 'text';
    echo '<label for="f-' . e($key) . '">' . e($label) . '</label>';
    echo '<input type="' . $type . '" id="f-' . e($key) . '" name="' . e($key) . '" value="' . e($value) . '" maxlength="200">';
}
echo '<h2>Meeting information</h2>';
$meeting = isset($config['meetingInfo']) && is_array($config['meetingInfo']) ? $config['meetingInfo'] : array();
foreach ($meetingFields as $key => $label) {
    $value = isset($meeting[$key]) && is_string($meeting[$key]) ? $meeting[$key] : '';
    echo '<label for="f-meeting-' . e($key) . '">' . e($label) . '</label>';
    echo '<input type="text" id="f-meeting-' . e($key) . '" name="meeting_' . e($key) . '" value="' . e($value) . '" maxlength="200">';
}
echo '<p><button class="btn" type="submit">Save settings</button></p>';
echo '</form></div>';
render_footer();
