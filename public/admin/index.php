<?php
// SLS 2027 admin: https://ite.domains.unf.edu/admin/
// Setup and how to add sections: see README.md in the repo, "Admin".
define('SLS_ADMIN', true);
require __DIR__ . '/lib.php';
require __DIR__ . '/sponsors.php';
require __DIR__ . '/overview.php';
require __DIR__ . '/tickets.php';

start_session();
$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

// First run: no password set yet. Show a hash to paste into the config file; this page never writes it,
// so a stranger who finds the page first can't claim the admin.
if (empty(config()['password_hash'])) {
    $out = '';
    if ($isPost && strlen($_POST['password'] ?? '') >= 12) {
        $line = "<?php return ['password_hash' => '" . password_hash($_POST['password'], PASSWORD_DEFAULT) . "'];";
        $out = '<div class="msg">In cPanel File Manager, create <code>' . h(CONFIG_FILE) . '</code> (outside public_html) with exactly this line, then reload this page:<br><br><code>' . h($line) . '</code></div>';
    } elseif ($isPost) {
        $out = '<div class="msg err">Use at least 12 characters.</div>';
    }
    layout('Set up', '<h1 class="auth-title">Set the admin password</h1>' . $out
        . '<form method="post"><label for="p">New password (12+ characters)</label><input type="password" id="p" name="password" required minlength="12" autocomplete="new-password">'
        . '<button class="btn btn-block">Make config line</button></form>');
    exit;
}

if (!logged_in()) {
    // A scanned ticket QR lands here when the volunteer isn't logged in yet: go back to it after login.
    if ($action === 'checkin' && !$isPost) $_SESSION['after_login'] = 'index.php?action=checkin&t=' . clean_id($_GET['t'] ?? '');
    $err = '';
    if ($isPost && $action === 'login') {
        check_csrf();
        if (try_login($_POST['password'] ?? '')) { header('Location: ' . ($_SESSION['after_login'] ?? 'index.php')); unset($_SESSION['after_login']); exit; }
        $err = '<div class="msg err">Wrong password.</div>';
    }
    layout('Log in', '<h1 class="auth-title">Log in</h1><p class="muted">Manage sponsors and site content.</p>' . $err
        . '<form method="post" action="index.php?action=login">' . csrf_field()
        . '<label for="p">Password</label><input type="password" id="p" name="password" required autofocus autocomplete="current-password">'
        . '<button class="btn btn-block">Log in</button></form>');
    exit;
}

if ($isPost) check_csrf();

switch ($action) {
    case 'logout':
        $_SESSION = [];
        session_destroy();
        header('Location: index.php');
        exit;
    case 'sponsors':
        sponsors_page($isPost);
        break;
    case 'tickets':
        tickets_page($isPost);
        break;
    case 'checkin':
        checkin_page($isPost);
        break;
    // New sections go here, e.g. case 'schedule': schedule_page($isPost); break;
    default:
        overview_page();
}
