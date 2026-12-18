<?php
// Shared helpers for the SLS admin: login, CSRF, JSON storage, page layout.
// New admin sections: add a file like sponsors.php, a case in index.php and a nav link in layout().
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

// Site root (public_html). Everything the admin writes lives in data/ and uploads/, which the
// GitHub deploy never uploads to, so a push can't overwrite what the admin saved.
const SITE_ROOT = __DIR__ . '/..';
// Config sits outside public_html so it can never be downloaded: /home/<user>/sls-admin-config.php
define('CONFIG_FILE', getenv('SLS_ADMIN_CONFIG') ?: dirname(__DIR__, 2) . '/sls-admin-config.php');
const TIERS = ['Diamond', 'Gold', 'Silver', 'Bronze'];

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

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
        'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_name('sls_admin');
    session_start();
    if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > 7200) { $_SESSION = []; } // 2 h idle timeout
    $_SESSION['seen'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
}

function logged_in() { return !empty($_SESSION['admin']); }

function try_login($password) {
    $hash = config()['password_hash'] ?? '';
    if ($hash !== '' && password_verify($password, $hash)) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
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

// JSON lists in data/. Writes go to a temp file and are renamed into place, so the site never reads half a file.
function read_json($name) {
    $f = SITE_ROOT . "/data/$name.json";
    if (!is_file($f)) return [];
    $d = json_decode(file_get_contents($f), true);
    return is_array($d) ? $d : [];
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

function layout($title, $body) {
    $nav = logged_in()
        ? '<nav><a href="index.php">Sponsors</a><a href="../" target="_blank" rel="noopener">View site</a>'
          . '<form method="post" action="index.php?action=logout">' . csrf_field() . '<button class="link">Log out</button></form></nav>'
        : '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . ' · SLS 2027 admin</title><style>
body{font:16px/1.5 system-ui,sans-serif;margin:0;color:#111;background:#f4f4f4}
header{background:#0b2238;color:#fff;padding:12px 24px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
header a,header .link{color:#fff}
nav{display:flex;gap:16px;align-items:center}nav form{margin:0}
main{max-width:860px;margin:0 auto;padding:24px}
.card{background:#fff;border:1px solid #ddd;padding:20px;margin-bottom:24px}
h2{margin-top:0}
label{display:block;font-weight:600;margin:12px 0 4px}
input[type=text],input[type=url],input[type=password],select{width:100%;padding:8px;border:1px solid #bbb;font:inherit;box-sizing:border-box}
button{background:#0b2238;color:#fff;border:0;padding:10px 18px;font:inherit;cursor:pointer;margin-top:16px}
button.link{background:none;padding:0;margin:0;text-decoration:underline;color:inherit}
button.danger{background:#a4161a;margin:0;padding:6px 12px}
.msg{padding:12px 16px;margin-bottom:16px;background:#e6f4ea;border:1px solid #9bd3ae}
.err{background:#fde8e8;border-color:#f5a3a3}
.tier{margin-top:16px;font-weight:600;color:#555}
.row{display:flex;align-items:center;gap:16px;padding:10px 0;border-top:1px solid #eee}
.row img{width:140px;height:60px;object-fit:contain;background:#f4f4f4}
.row .name{flex:1}.muted{color:#666;font-size:14px}
code{background:#eee;padding:2px 4px;word-break:break-all}
</style></head><body><header><strong>SLS 2027 admin</strong>' . $nav . '</header><main>' . $body . '</main></body></html>';
}
