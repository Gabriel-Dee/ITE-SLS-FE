<?php
// Tickets section: one ticket per attendee (name, Student or Professional, organization) with a unique 8-digit
// code. "Download PDF" fills the SLS ticket design in the browser (tickets.js); you email the PDF yourself.
// The QR opens the check-in page below, which only logged-in admins can use.
// Names are personal data, so they're kept outside public_html in TICKETS_FILE, never in data/.
// Entry: {"id": "48210937", "name": "Jane Doe", "type": "Student", "org": "UF", "email": "", "created": "2026-12-18", "checked_in": ""}
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

const TICKET_TYPES = ['Student', 'Professional'];
const TICKET_COLORS = ['Student' => '#00B2E2', 'Professional' => '#A7A8A9'];
define('TICKETS_FILE', getenv('SLS_TICKETS_FILE') ?: dirname(CONFIG_FILE) . '/sls-tickets.json');

// Read, change and save the list under a file lock, so two admins adding at once can't lose a ticket.
function update_tickets(callable $change) {
    $fp = fopen(TICKETS_FILE, 'c+');
    if (!$fp) throw new RuntimeException('Could not open the ticket list on the server.');
    flock($fp, LOCK_EX);
    $tickets = json_decode(stream_get_contents($fp), true) ?: [];
    try {
        $result = $change($tickets);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode(array_values($tickets), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        fflush($fp);
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    @chmod(TICKETS_FILE, 0600);
    return $result;
}

function read_tickets() {
    $d = is_file(TICKETS_FILE) ? json_decode(file_get_contents(TICKETS_FILE), true) : [];
    return is_array($d) ? $d : [];
}

function find_ticket($tickets, $id) {
    foreach ($tickets as $i => $t) if (($t['id'] ?? '') === $id) return $i;
    return -1;
}

function ticket_code($id) { return substr($id, 0, 4) . ' ' . substr($id, 4); }
function clean_id($s) { return substr(preg_replace('/\D/', '', (string)$s), 0, 8); }

function type_badge($type) {
    return '<span class="badge" style="--tier:' . h(TICKET_COLORS[$type] ?? '#6b6d70') . '">' . h($type) . '</span>';
}

// The address a scanned QR opens: this admin's check-in page for that code.
function checkin_base() {
    return 'https://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/index.php?action=checkin&t=';
}

function tickets_page($isPost) {
    if ($isPost) {
        $op = $_POST['op'] ?? '';
        try {
            if ($op === 'add') {
                $name = trim(preg_replace('/\s+/u', ' ', $_POST['name'] ?? ''));
                $type = $_POST['type'] ?? '';
                $org = trim(preg_replace('/\s+/u', ' ', $_POST['org'] ?? ''));
                $email = trim($_POST['email'] ?? '');
                if ($name === '' || mb_strlen($name) > 60) throw new RuntimeException('Enter a name of up to 60 characters.');
                if (!in_array($type, TICKET_TYPES, true)) throw new RuntimeException('Pick Student or Professional.');
                if (mb_strlen($org) > 80) throw new RuntimeException('Keep the organization under 80 characters.');
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('That email address doesn\'t look right.');
                $id = update_tickets(function (&$tickets) use ($name, $type, $org, $email) {
                    $used = array_column($tickets, 'id');
                    do { $id = (string)random_int(10000000, 99999999); } while (in_array($id, $used, true));
                    $tickets[] = ['id' => $id, 'name' => $name, 'type' => $type, 'org' => $org, 'email' => $email,
                        'created' => date('Y-m-d'), 'checked_in' => ''];
                    return $id;
                });
                $_SESSION['download'] = $id;   // the page downloads this one's PDF straight away
                flash('ok', 'Ticket ' . ticket_code($id) . " made for $name. The PDF is downloading; email it to them.");
            } elseif ($op === 'delete') {
                $id = clean_id($_POST['id'] ?? '');
                $name = update_tickets(function (&$tickets) use ($id) {
                    $i = find_ticket($tickets, $id);
                    if ($i < 0) throw new RuntimeException('That ticket is already gone. Reload the page.');
                    $name = $tickets[$i]['name'];
                    array_splice($tickets, $i, 1);
                    return $name;
                });
                flash('ok', "Removed $name's ticket. Its code no longer checks in.");
            }
        } catch (RuntimeException $e) {
            flash('err', $e->getMessage());
            if ($op === 'add') $_SESSION['reopen_add'] = true;
        }
        header('Location: index.php?action=tickets');
        exit;
    }

    $flash = take_flash();
    $reopen = !empty($_SESSION['reopen_add']);
    $download = $_SESSION['download'] ?? '';
    unset($_SESSION['reopen_add'], $_SESSION['download']);
    $tickets = read_tickets();

    $rows = '';
    $in = 0;
    foreach (array_reverse($tickets) as $t) {   // newest first
        if (!empty($t['checked_in'])) $in++;
        $rows .= '<tr><td style="white-space:nowrap"><div class="strong" style="font-family:ui-monospace,Menlo,monospace;margin-bottom:6px">' . h(ticket_code($t['id'])) . '</div>'
            . '<button type="button" class="btn btn-sm" data-pdf="' . h($t['id']) . '" data-name="' . h($t['name']) . '" data-type="' . h($t['type']) . '" data-org="' . h($t['org']) . '">Download PDF</button></td>'
            . '<td style="white-space:normal;min-width:160px"><span class="strong">' . h($t['name']) . '</span>' . ($t['email'] ? '<br><span class="muted">' . h($t['email']) . '</span>' : '') . '</td>'
            . '<td>' . type_badge($t['type']) . '</td><td style="white-space:normal;min-width:160px">' . h($t['org']) . '</td>'
            . '<td>' . ($t['checked_in'] ? h($t['checked_in']) : '<span class="muted">Not yet</span>') . '</td>'
            . '<td class="right"><button type="button" class="btn btn-ghost btn-sm" data-remove="' . h($t['id']) . '" data-name="' . h($t['name']) . '">Remove</button></td></tr>';
    }
    $table = $rows
        ? '<div class="table-wrap"><table><thead><tr><th>Ticket</th><th>Name</th><th>Type</th><th>Organization</th><th>Checked in</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<div class="empty"><p class="strong">No tickets yet</p><p class="muted">Make one per registered attendee. Each gets a unique code and QR, and downloads as a PDF in the SLS ticket design.</p>'
          . '<button type="button" class="btn" data-open="add-dialog">Make the first ticket</button></div>';

    $options = '';
    foreach (TICKET_TYPES as $type) $options .= '<option value="' . h($type) . '">' . h($type) . '</option>';

    $addDialog = '<dialog id="add-dialog" class="modal" aria-labelledby="add-title">'
        . '<form method="post" action="index.php?action=tickets">' . csrf_field() . '<input type="hidden" name="op" value="add">'
        . '<div class="modal-head"><h2 id="add-title">Make a ticket</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body">'
        . '<label for="name">Attendee name</label><input type="text" id="name" name="name" required maxlength="60" autocomplete="off">'
        . '<label for="type">Ticket type</label><select id="type" name="type" required><option value="">Choose</option>' . $options . '</select>'
        . '<p class="hint">Sponsors\' guests are Professional.</p>'
        . '<label for="org">University or company <span class="muted">(optional)</span></label><input type="text" id="org" name="org" maxlength="80" autocomplete="off">'
        . '<label for="email">Email <span class="muted">(optional, so you know where to send it)</span></label><input type="email" id="email" name="email" autocomplete="off">'
        . '</div><div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn">Make ticket and download PDF</button></div>'
        . '</form></dialog>';

    $removeDialog = '<dialog id="remove-dialog" class="modal modal-sm" aria-labelledby="remove-title">'
        . '<form method="post" action="index.php?action=tickets">' . csrf_field() . '<input type="hidden" name="op" value="delete"><input type="hidden" name="id" id="remove-id">'
        . '<div class="modal-head"><h2 id="remove-title">Remove ticket?</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body"><p><span class="strong" id="remove-name"></span>\'s ticket code will stop working at check-in, including any PDF already sent.</p></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-danger">Remove</button></div>'
        . '</form></dialog>';

    $script = '<script>
document.querySelectorAll("[data-open]").forEach(b => b.onclick = () => document.getElementById(b.dataset.open).showModal());
document.querySelectorAll("[data-close]").forEach(b => b.onclick = () => b.closest("dialog").close());
document.querySelectorAll("dialog").forEach(d => d.addEventListener("click", e => { if (e.target === d) d.close(); }));
document.querySelectorAll("[data-remove]").forEach(b => b.onclick = () => {
  document.getElementById("remove-id").value = b.dataset.remove;
  document.getElementById("remove-name").textContent = b.dataset.name;
  document.getElementById("remove-dialog").showModal();
});
' . ($reopen ? 'document.getElementById("add-dialog").showModal();' : '') . '
</script><script type="module" src="tickets.js?v=' . @filemtime(__DIR__ . '/tickets.js') . '"></script>';

    layout('Tickets',
        $flash . '<section class="panel" id="tickets" data-checkin="' . h(checkin_base()) . '" data-download="' . h($download) . '">'
        . '<div class="panel-head"><h2>All tickets</h2><span class="muted">' . count($tickets) . ' made · ' . $in . ' checked in</span></div>' . $table . '</section>'
        . $addDialog . $removeDialog . $script,
        'tickets',
        '<button type="button" class="btn" data-open="add-dialog">+ Make ticket</button>');
}

// Door check-in: the ticket QR opens index.php?action=checkin&t=<code>. Shows who it is; one tap records it.
function checkin_page($isPost) {
    $id = clean_id($_POST['id'] ?? $_GET['t'] ?? '');
    if ($isPost) {
        $when = date('D M j, g:i A');
        update_tickets(function (&$tickets) use ($id, $when) {
            $i = find_ticket($tickets, $id);
            if ($i >= 0 && empty($tickets[$i]['checked_in'])) $tickets[$i]['checked_in'] = $when;
        });
        header('Location: index.php?action=checkin&t=' . $id);
        exit;
    }

    $tickets = read_tickets();
    $i = find_ticket($tickets, $id);
    $find = '<form method="get" action="index.php" style="margin-top:24px"><input type="hidden" name="action" value="checkin">'
        . '<label for="t">Type a ticket code</label><input type="text" id="t" name="t" inputmode="numeric" autocomplete="off" placeholder="1234 5678">'
        . '<button class="btn btn-block">Look up</button></form>';
    if ($i < 0) {
        $card = $id === ''
            ? '<p class="muted">Scan a ticket QR with the phone camera, or type the 8-digit code.</p>'
            : '<div class="msg err" role="status"><span class="strong">No ticket ' . h(ticket_code($id)) . '.</span> Check the code, or find the person by name in Tickets.</div>';
        layout('Check-in', $card . $find, 'tickets');
        return;
    }

    $t = $tickets[$i];
    $who = '<p style="font-size:28px;font-weight:600;margin:8px 0 4px">' . h($t['name']) . '</p>'
        . '<p>' . type_badge($t['type']) . ' <span class="muted">' . h($t['org']) . '</span></p>'
        . '<p class="muted" style="font-family:ui-monospace,Menlo,monospace">' . h(ticket_code($t['id'])) . '</p>';
    if ($t['checked_in']) {
        $card = '<div class="msg err" role="status"><span class="strong">Already checked in</span> at ' . h($t['checked_in']) . '. Let them in; no second badge.</div>' . $who;
    } else {
        $card = $who . '<form method="post" action="index.php?action=checkin">' . csrf_field() . '<input type="hidden" name="id" value="' . h($t['id']) . '">'
            . '<button class="btn btn-block" style="font-size:18px;padding:14px">Check in · give ' . h($t['type']) . ' badge</button></form>';
    }
    layout('Check-in', '<section class="panel"><div class="panel-body">' . $card . '</div></section>' . $find, 'tickets');
}
