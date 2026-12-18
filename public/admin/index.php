<?php
// SLS 2027 admin: https://ite.domains.unf.edu/admin/
// Setup and how to add sections: see README.md in the repo, "Admin".
define('SLS_ADMIN', true);
require __DIR__ . '/lib.php';
require __DIR__ . '/sponsors.php';
require __DIR__ . '/overview.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/team.php';

start_session();
$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

// First run: no password set yet. Show a hash to paste into the config file; this page never writes it,
// so a stranger who finds the page first can't claim the admin.
if (empty(config()['password_hash'])) {
    $out = '';
    if ($isPost && strlen($_POST['password'] ?? '') >= 12) {
        $line = "<?php return ['password_hash' => '" . password_hash($_POST['password'], PASSWORD_DEFAULT) . "'];";
        $out = '<div class="msg">In cPanel File Manager, create <code>' . h(CONFIG_FILE) . '</code> (outside public_html) with exactly this line, then reload this page and log in with the username <code>' . OWNER . '</code> and this password:<br><br><code>' . h($line) . '</code></div>';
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
        if (try_login($_POST['username'] ?? '', $_POST['password'] ?? '')) { header('Location: ' . ($_SESSION['after_login'] ?? 'index.php')); unset($_SESSION['after_login']); exit; }
        $err = '<div class="msg err">Wrong username or password.</div>';
    }
    layout('Log in', '<h1 class="auth-title">Log in</h1><p class="muted">SLS 2027 team: sponsors, tickets and check-in.</p>' . $err
        . '<form method="post" action="index.php?action=login">' . csrf_field()
        . '<label for="u">Username</label><input type="text" id="u" name="username" required autofocus autocapitalize="none" autocomplete="username" value="' . h($_POST['username'] ?? '') . '">'
        . '<label for="p">Password</label><input type="password" id="p" name="password" required autocomplete="current-password">'
        . '<button class="btn btn-block">Log in</button></form>');
    exit;
}

if ($isPost) check_csrf();

// Roles: only the owner opens Team; only the owner and managers change sponsors and tickets. Everyone can check people in.
if (($action === 'team' && !is_owner()) || ($isPost && in_array($action, ['sponsors', 'tickets'], true) && !can_edit())) {
    http_response_code(403);
    layout('Not allowed', '<div class="msg err" role="status">Your role can\'t do that. Ask the owner if you need it.</div>');
    exit;
}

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
    case 'team':
        team_page($isPost);
        break;
    // New sections go here, e.g. case 'schedule': schedule_page($isPost); break;
    default:
        if (current_user()['role'] === 'checkin') checkin_page(false); // volunteers land on check-in
        else overview_page();
}
