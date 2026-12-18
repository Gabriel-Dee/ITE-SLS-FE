<?php
// Shared helpers for the SLS admin: login, CSRF, JSON storage, flash messages, page layout.
// New admin sections: add a file like sponsors.php, a case in index.php and an entry in NAV below.
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

// Site root (public_html). Everything the admin writes lives in data/ and uploads/, which the
// GitHub deploy never uploads to, so a push can't overwrite what the admin saved.
const SITE_ROOT = __DIR__ . '/..';
// Config sits outside public_html so it can never be downloaded: /home/<user>/sls-admin-config.php
define('CONFIG_FILE', getenv('SLS_ADMIN_CONFIG') ?: dirname(__DIR__, 2) . '/sls-admin-config.php');
// Team members' logins (password hashes), also outside public_html, next to the config.
define('USERS_FILE', getenv('SLS_USERS_FILE') ?: dirname(CONFIG_FILE) . '/sls-users.json');

// Who can do what. The owner logs in as OWNER with the password in the config file and is the only one
// who sees Team. Managers add sponsors and make tickets. Check-in volunteers check people in and see the rest read-only.
const OWNER = 'admin';
const ROLES = ['manager' => 'Manager', 'checkin' => 'Check-in volunteer'];

// Same prices and colors as sponsorPackages in src/data.ts and .package-* in src/index.css; change both together.
const TIERS = ['Diamond', 'Gold', 'Silver', 'Bronze'];
const TIER_PRICES = ['Diamond' => 2000, 'Gold' => 1500, 'Silver' => 1000, 'Bronze' => 500];
const TIER_COLORS = ['Diamond' => '#1c3f6e', 'Gold' => '#b5893b', 'Silver' => '#6b7280', 'Bronze' => '#94572f'];

// Sidebar menu: action => [label, icon path (24x24 viewBox)].
const NAV = [
    'overview' => ['Overview', 'M3 13h8V3H3zm0 8h8v-6H3zm10 0h8V11h-8zm0-18v6h8V3z'],
    'sponsors' => ['Sponsors', 'M12 2 15 8.5l7 .9-5.1 4.8 1.3 6.9L12 17.8 5.8 21.1l1.3-6.9L2 9.4l7-.9z'],
    'tickets' => ['Tickets', 'M2 6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v3a3 3 0 0 0 0 6v3a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-3a3 3 0 0 0 0-6zm11 1h-2v2h2zm0 4h-2v2h2zm0 4h-2v2h2z'],
    'checkin' => ['Check-in', 'M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z'],
    'team' => ['Team', 'M16 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6m-8 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6m0 2c-2.3 0-7 1.2-7 3.5V19h14v-2.5C15 14.2 10.3 13 8 13m8 0c-.3 0-.6 0-1 .1 1.2.8 2 2 2 3.4V19h6v-2.5c0-2.3-4.7-3.5-7-3.5'],
];

date_default_timezone_set('America/New_York'); // ticket check-in times, sponsor dates

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($n) { return '$' . number_format($n); }

function config() {
    static $c = null;
    if ($c === null) $c = is_file(CONFIG_FILE) ? require CONFIG_FILE : [];
    return $c;
}

function start_session() {
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $local = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true);
    if (!$https && !$local) {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
        exit;
    }
    session_set_cookie_params(['lifetime' => 0, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
        'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    // Lax, not Strict: a ticket QR opened from the iPad camera app must arrive logged in. Every POST still needs the CSRF token.
    session_name('sls_admin');
    session_start();
    if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > 7200) { $_SESSION = []; } // 2 h idle timeout
    $_SESSION['seen'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
}

// Team members: [{"username": "maria", "name": "Maria Lopez", "role": "manager", "hash": "...", "added": "2026-12-18"}]
function read_users() {
    $d = is_file(USERS_FILE) ? json_decode(file_get_contents(USERS_FILE), true) : [];
    return is_array($d) ? $d : [];
}

function find_user($users, $username) {
    foreach ($users as $i => $u) if (($u['username'] ?? '') === $username) return $i;
    return -1;
}

// The logged-in person, read fresh each request so a removed member or changed role applies at once. Null if logged out.
function current_user() {
    $name = $_SESSION['user'] ?? '';
    if ($name === '') return null;
    if ($name === OWNER) return ['username' => OWNER, 'name' => OWNER, 'role' => 'owner'];
    $users = read_users();
    $i = find_user($users, $name);
    return $i < 0 ? null : $users[$i];
}

function logged_in() { return current_user() !== null; }
function is_owner() { return (current_user()['role'] ?? '') === 'owner'; }
function can_edit() { return in_array(current_user()['role'] ?? '', ['owner', 'manager'], true); }

function try_login($username, $password) {
    $username = strtolower(trim($username));
    if ($username === OWNER) {
        $hash = config()['password_hash'] ?? '';
    } else {
        $users = read_users();
        $i = find_user($users, $username);
        $hash = $i < 0 ? '' : $users[$i]['hash'];
    }
    if ($hash !== '' && password_verify($password, $hash)) {
        session_regenerate_id(true);
        $_SESSION['user'] = $username;
        return true;
    }
    sleep(2); // ponytail: slows guessing, no lockout; add a per-IP counter if the logs show brute forcing
    return false;
}

function csrf_field() { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }

function check_csrf() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Form expired. Go back, reload the page and try again.');
    }
}

// One message shown on the next page load, after a post-redirect-get.
function flash($kind, $text) { $_SESSION['flash'] = [$kind, $text]; }
function take_flash() {
    if (empty($_SESSION['flash'])) return '';
    [$kind, $text] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="msg' . ($kind === 'err' ? ' err' : '') . '" role="status">' . h($text) . '</div>';
}

// JSON lists in data/. Writes go to a temp file and are renamed into place, so the site never reads half a file.
function read_json($name) {
    $f = SITE_ROOT . "/data/$name.json";
    if (!is_file($f)) return [];
    $d = json_decode(file_get_contents($f), true);
    return is_array($d) ? $d : [];
}

// Read, change and save a JSON list outside public_html under a file lock, so two people saving at once can't lose an entry.
function update_locked_json($file, callable $change) {
    $fp = fopen($file, 'c+');
    if (!$fp) throw new RuntimeException('Could not open a file on the server.');
    flock($fp, LOCK_EX);
    $list = json_decode(stream_get_contents($fp), true) ?: [];
    try {
        $result = $change($list);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode(array_values($list), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        fflush($fp);
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    @chmod($file, 0600);
    return $result;
}

function write_json($name, $data) {
    $dir = SITE_ROOT . '/data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $tmp = tempnam($dir, $name);
    file_put_contents($tmp, json_encode(array_values($data), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    chmod($tmp, 0644);
    rename($tmp, "$dir/$name.json");
}

// Saves an uploaded image under uploads/<folder>/ and returns its path relative to the site root.
// Only PNG, JPEG and WebP, checked from the file's bytes; the name is generated, never the uploader's.
// ponytail: no SVG, since an SVG opened directly can run script on this domain; allow it behind a CSP header if sponsors need it.
function save_image($field, $folder, $label) {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Choose a logo file.');
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('The logo must be 2 MB or smaller.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('The upload failed. Try again.');
    $types = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime]) || !getimagesize($f['tmp_name'])) {
        throw new RuntimeException('The logo must be a PNG, JPG or WebP image.');
    }
    $dir = SITE_ROOT . "/uploads/$folder";
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-') ?: 'logo';
    $name = substr($slug, 0, 40) . '-' . bin2hex(random_bytes(4)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Could not save the logo on the server.');
    chmod("$dir/$name", 0644);
    return "uploads/$folder/$name";
}

function delete_upload($path) {
    // Only ever delete inside uploads/, whatever the JSON says.
    if (preg_match('#^uploads/[a-z0-9-]+/[a-z0-9-]+\.(png|jpg|webp)$#', $path)) @unlink(SITE_ROOT . '/' . $path);
}

function tier_badge($tier) {
    return '<span class="badge" style="--tier:' . h(TIER_COLORS[$tier] ?? '#6b6d70') . '">' . h($tier) . '</span>';
}

function icon($path) {
    return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="' . $path . '" fill="currentColor"/></svg>';
}

// Logged in: sidebar + top bar with the page title and optional action buttons. Logged out: a centered card.
function layout($title, $body, $active = '', $actions = '') {
    $v = @filemtime(__DIR__ . '/admin.css');
    $head = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . ' · SLS 2027 admin</title>'
        . '<link rel="icon" href="../favicon-32.png"><link rel="stylesheet" href="admin.css?v=' . $v . '"></head><body>';

    if (!logged_in()) {
        echo $head . '<main class="auth"><img class="auth-logo" src="logo-white.png" alt="ITE UNF Student Chapter" width="180">'
            . '<div class="auth-card">' . $body . '</div><p class="auth-foot">SLS 2027 admin</p></main></body></html>';
        return;
    }

    $links = '';
    foreach (NAV as $key => [$label, $path]) {
        if ($key === 'team' && !is_owner()) continue;
        $links .= '<a href="index.php?action=' . $key . '"' . ($key === $active ? ' class="active" aria-current="page"' : '') . '>'
            . icon($path) . h($label) . '</a>';
    }
    echo $head . '<div class="shell"><aside class="side">'
        . '<a class="brand" href="index.php"><img src="logo-white.png" alt="" width="40"><span>SLS 2027<small>Admin</small></span></a>'
        . '<nav class="side-nav" aria-label="Admin">' . $links . '</nav>'
        . '<div class="side-foot"><p class="side-user">' . h(current_user()['name']) . '<small>' . h(current_user()['role'] === 'owner' ? 'Owner' : ROLES[current_user()['role']]) . '</small></p>'
        . '<a href="../" target="_blank" rel="noopener">' . icon('M14 3h7v7h-2V6.4l-9.3 9.3-1.4-1.4L17.6 5H14zM5 5h6v2H7v10h10v-4h2v6H5z') . 'View site</a>'
        . '<form method="post" action="index.php?action=logout">' . csrf_field()
        . '<button class="side-btn">' . icon('M10 17l1.4-1.4L8.8 13H20v-2H8.8l2.6-2.6L10 7l-5 5zM4 5h8V3H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8v-2H4z') . 'Log out</button></form></div>'
        . '</aside><main class="main"><header class="top"><h1>' . h($title) . '</h1><div class="top-actions">' . $actions . '</div></header>'
        . '<div class="content">' . $body . '</div></main></div></body></html>';
}
