<?php
// Team section (owner only): add team members, give each a role, reset their password, remove them.
// Saved in USERS_FILE outside public_html. You pick their first password and tell them; they log in with their username.
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

const ROLE_HELP = ['manager' => 'Adds and edits sponsors, makes tickets, checks people in.',
                   'checkin' => 'Checks people in at the door. Sees sponsors and tickets, read-only.'];

// Name, role and (when $needPassword or typed) password from the form, checked. Returns [name, role, password].
function member_fields($needPassword) {
    $name = trim(preg_replace('/\s+/u', ' ', $_POST['name'] ?? ''));
    $role = $_POST['role'] ?? '';
    $password = $_POST['password'] ?? '';
    if ($name === '' || mb_strlen($name) > 60) throw new RuntimeException('Enter a name of up to 60 characters.');
    if (!isset(ROLES[$role])) throw new RuntimeException('Pick a role.');
    if (($needPassword || $password !== '') && strlen($password) < 10) throw new RuntimeException('Passwords need at least 10 characters.');
    return [$name, $role, $password];
}

function team_page($isPost) {
    if ($isPost) {
        $op = $_POST['op'] ?? '';
        $username = strtolower(trim($_POST['username'] ?? ''));
        try {
            if ($op === 'add') {
                [$name, $role, $password] = member_fields(true);
                if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username) || $username === OWNER) {
                    throw new RuntimeException('Usernames are 3 to 30 lowercase letters, numbers, dots, dashes or underscores (and not "' . OWNER . '").');
                }
                update_locked_json(USERS_FILE, function (&$users) use ($username, $name, $role, $password) {
                    if (find_user($users, $username) >= 0) throw new RuntimeException("The username $username is taken.");
                    $users[] = ['username' => $username, 'name' => $name, 'role' => $role,
                        'hash' => password_hash($password, PASSWORD_DEFAULT), 'added' => date('Y-m-d')];
                });
                flash('ok', "Added $name as " . ROLES[$role] . ". Tell them: username $username and the password you chose.");
            } elseif ($op === 'edit') {
                [$name, $role, $password] = member_fields(false);
                update_locked_json(USERS_FILE, function (&$users) use ($username, $name, $role, $password) {
                    $i = find_user($users, $username);
                    if ($i < 0) throw new RuntimeException('That team member is gone. Reload the page.');
                    $users[$i]['name'] = $name;
                    $users[$i]['role'] = $role;
                    if ($password !== '') $users[$i]['hash'] = password_hash($password, PASSWORD_DEFAULT);
                });
                flash('ok', "Saved $name" . ($password !== '' ? ', with the new password.' : '.'));
            } elseif ($op === 'delete') {
                $name = update_locked_json(USERS_FILE, function (&$users) use ($username) {
                    $i = find_user($users, $username);
                    if ($i < 0) throw new RuntimeException('That team member is already gone. Reload the page.');
                    $name = $users[$i]['name'];
                    array_splice($users, $i, 1);
                    return $name;
                });
                flash('ok', "Removed $name. They're logged out and can't log in again.");
            }
        } catch (RuntimeException $e) {
            flash('err', $e->getMessage());
            if ($op === 'add') $_SESSION['reopen_add'] = true;
        }
        header('Location: index.php?action=team');
        exit;
    }

    $flash = take_flash();
    $reopen = !empty($_SESSION['reopen_add']);
    unset($_SESSION['reopen_add']);
    $users = read_users();

    $rows = '<tr><td class="strong">You</td><td class="muted">' . OWNER . '</td><td><span class="badge" style="--tier:#0b2341">Owner</span></td>'
        . '<td class="muted">Everything, plus this Team page</td><td></td></tr>';
    foreach ($users as $u) {
        $edit = json_encode(['username' => $u['username'], 'name' => $u['name'], 'role' => $u['role']]);
        $rows .= '<tr><td class="strong">' . h($u['name']) . '</td><td class="muted">' . h($u['username']) . '</td>'
            . '<td><span class="badge" style="--tier:' . ($u['role'] === 'manager' ? '#1c3f6e' : '#00788a') . '">' . h(ROLES[$u['role']] ?? $u['role']) . '</span></td>'
            . '<td class="muted" style="white-space:normal">' . h(ROLE_HELP[$u['role']] ?? '') . '</td>'
            . '<td class="right"><div class="row-actions">'
            . '<button type="button" class="act" data-edit="' . h($edit) . '" aria-label="Edit ' . h($u['name']) . '" title="Edit role or reset password">' . icon(ICON_EDIT) . '</button>'
            . '<button type="button" class="act act-danger" data-remove="' . h($u['username']) . '" data-name="' . h($u['name']) . '" aria-label="Remove ' . h($u['name']) . '" title="Remove">' . icon(ICON_TRASH) . '</button>'
            . '</div></td></tr>';
    }
    $table = '<div class="table-wrap"><table><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Can</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';

    $roleOptions = '';
    foreach (ROLES as $key => $label) $roleOptions .= '<option value="' . $key . '">' . h($label) . ' · ' . h(ROLE_HELP[$key]) . '</option>';

    $addDialog = '<dialog id="add-dialog" class="modal" aria-labelledby="add-title">'
        . '<form method="post" action="index.php?action=team">' . csrf_field() . '<input type="hidden" name="op" value="add">'
        . '<div class="modal-head"><h2 id="add-title">Add a team member</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body">'
        . '<label for="name">Name</label><input type="text" id="name" name="name" required maxlength="60" autocomplete="off">'
        . '<label for="username">Username</label><input type="text" id="username" name="username" required pattern="[a-z0-9._\-]{3,30}" maxlength="30" autocapitalize="none" autocomplete="off" placeholder="e.g. maria">'
        . '<p class="hint">Lowercase, what they type to log in.</p>'
        . '<label for="role">Role</label><select id="role" name="role" required><option value="">Choose a role</option>' . $roleOptions . '</select>'
        . '<label for="password">Password</label><input type="text" id="password" name="password" required minlength="10" autocomplete="off">'
        . '<p class="hint">At least 10 characters. You choose it and tell them in person or by text.</p></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn">Add team member</button></div>'
        . '</form></dialog>';

    $editDialog = '<dialog id="edit-dialog" class="modal" aria-labelledby="edit-title">'
        . '<form method="post" action="index.php?action=team">' . csrf_field() . '<input type="hidden" name="op" value="edit"><input type="hidden" name="username" id="edit-username">'
        . '<div class="modal-head"><h2 id="edit-title">Edit team member</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body">'
        . '<label for="edit-name">Name</label><input type="text" id="edit-name" name="name" required maxlength="60" autocomplete="off">'
        . '<label for="edit-role">Role</label><select id="edit-role" name="role" required>' . $roleOptions . '</select>'
        . '<label for="edit-password">New password <span class="muted">(optional)</span></label><input type="text" id="edit-password" name="password" minlength="10" autocomplete="off">'
        . '<p class="hint">Leave empty to keep their password. Fill it in if they forgot theirs.</p></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn">Save changes</button></div>'
        . '</form></dialog>';

    $removeDialog = '<dialog id="remove-dialog" class="modal modal-sm" aria-labelledby="remove-title">'
        . '<form method="post" action="index.php?action=team">' . csrf_field() . '<input type="hidden" name="op" value="delete"><input type="hidden" name="username" id="remove-username">'
        . '<div class="modal-head"><h2 id="remove-title">Remove team member?</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body"><p><span class="strong" id="remove-name"></span> will be logged out and can\'t log in again.</p></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-danger">Remove</button></div>'
        . '</form></dialog>';

    $script = '<script>
const $ = id => document.getElementById(id);
document.querySelectorAll("[data-open]").forEach(b => b.onclick = () => $(b.dataset.open).showModal());
document.querySelectorAll("[data-close]").forEach(b => b.onclick = () => b.closest("dialog").close());
document.querySelectorAll("dialog").forEach(d => d.addEventListener("click", e => { if (e.target === d) d.close(); }));
document.querySelectorAll("[data-edit]").forEach(b => b.onclick = () => {
  const u = JSON.parse(b.dataset.edit);
  $("edit-username").value = u.username; $("edit-name").value = u.name; $("edit-role").value = u.role; $("edit-password").value = "";
  $("edit-dialog").showModal();
});
document.querySelectorAll("[data-remove]").forEach(b => b.onclick = () => {
  $("remove-username").value = b.dataset.remove;
  $("remove-name").textContent = b.dataset.name;
  $("remove-dialog").showModal();
});
' . ($reopen ? '$("add-dialog").showModal();' : '') . '
</script>';

    layout('Team',
        $flash . '<section class="panel"><div class="panel-head"><h2>Team members</h2><span class="muted">' . count($users) . ' plus you</span></div>' . $table . '</section>'
        . $addDialog . $editDialog . $removeDialog . $script,
        'team',
        '<button type="button" class="btn" data-open="add-dialog">+ Add team member</button>');
}
