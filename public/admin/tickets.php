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

function update_tickets(callable $change) { return update_locked_json(TICKETS_FILE, $change); }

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
            . '<td class="right">' . (can_edit() ? '<button type="button" class="act act-danger" data-remove="' . h($t['id']) . '" data-name="' . h($t['name']) . '" aria-label="Remove ' . h($t['name']) . '\'s ticket" title="Remove">' . icon(ICON_TRASH) . '</button>' : '') . '</td></tr>';
    }
    $table = $rows
        ? '<div class="table-wrap"><table><thead><tr><th>Ticket</th><th>Name</th><th>Type</th><th>Organization</th><th>Checked in</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<div class="empty"><p class="strong">No tickets yet</p><p class="muted">Make one per registered attendee. Each gets a unique code and QR, and downloads as a PDF in the SLS ticket design.</p>'
          . (can_edit() ? '<button type="button" class="btn" data-open="add-dialog">Make the first ticket</button>' : '') . '</div>';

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
        can_edit() ? '<button type="button" class="btn" data-open="add-dialog">+ Make ticket</button>' : '<a class="btn" href="index.php?action=checkin">Check-in</a>');
}

// Door check-in. A scanned ticket QR opens index.php?action=checkin&t=<code> (the iPad camera app opens it in Safari);
// or type a name or code in the search box. One tap checks them in, then the page is ready for the next person.
function checkin_page($isPost) {
    if ($isPost) {
        $id = clean_id($_POST['id'] ?? '');
        $when = date('D M j, g:i A');
        $t = update_tickets(function (&$tickets) use ($id, $when) {
            $i = find_ticket($tickets, $id);
            if ($i < 0) return null;
            $before = $tickets[$i]['checked_in'];
            if ($before === '') $tickets[$i]['checked_in'] = $when;
            return $tickets[$i] + ['was' => $before];
        });
        if (!$t) flash('err', 'That ticket was removed. Find the person by name.');
        elseif ($t['was']) flash('err', $t['name'] . ' was already checked in at ' . $t['was'] . '. Let them in; no second badge.');
        else flash('ok', '✓ ' . $t['name'] . ' is checked in. Give them a ' . $t['type'] . ' badge.');
        header('Location: index.php?action=checkin');
        exit;
    }

    // Everyone is listed A to Z; the box filters as you type (checkin.js). A scanned code (?t=) pre-fills the box.
    $q = trim($_GET['q'] ?? $_GET['t'] ?? '');
    $tickets = read_tickets();
    usort($tickets, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    $search = '<form method="get" action="index.php" class="panel panel-body checkin-search" role="search"><input type="hidden" name="action" value="checkin">'
        . '<label for="q">Name or ticket code</label><div class="search-row">'
        . '<input type="search" id="q" name="q" value="' . h($q) . '" autocomplete="off" autocorrect="off" spellcheck="false" placeholder="Start typing a name, or 1234 5678">'
        . '<button type="button" class="btn" id="scan-btn">' . icon('M3 3h7v7H3zm2 2v3h3V5zm9-2h7v7h-7zm2 2v3h3V5zM3 14h7v7H3zm2 2v3h3v-3zm9-2h3v3h-3zm4 0h3v3h-3zm-4 4h3v3h-3zm4 0h3v3h-3z') . 'Scan ticket</button></div>'
        . '<p class="hint">The list narrows as you type. Scan opens the camera; point it at the QR on the ticket.</p></form>';

    $rows = '';
    $in = 0;
    foreach ($tickets as $t) {
        if ($t['checked_in'] !== '') $in++;
        $action = $t['checked_in']
            ? '<span class="muted">Checked in ' . h($t['checked_in']) . '</span>'
            : '<form method="post" action="index.php?action=checkin">' . csrf_field() . '<input type="hidden" name="id" value="' . h($t['id']) . '"><button class="btn">Check in</button></form>';
        $rows .= '<tr data-find="' . h(mb_strtolower($t['name'] . ' ' . $t['org'] . ' ' . $t['id'])) . '"' . ($t['checked_in'] ? ' class="is-done"' : '') . '>'
            . '<td class="strong" style="font-size:18px;white-space:normal">' . h($t['name']) . '</td><td>' . type_badge($t['type']) . '</td>'
            . '<td class="muted" style="white-space:normal">' . h($t['org']) . '</td><td class="muted" style="font-family:ui-monospace,Menlo,monospace">' . h(ticket_code($t['id'])) . '</td>'
            . '<td class="right">' . $action . '</td></tr>';
    }
    $list = $rows
        ? '<section class="panel"><div class="table-wrap"><table><tbody id="checkin-list">' . $rows . '</tbody></table></div>'
          . '<p class="empty muted" id="no-match" hidden>No ticket matches that. Check the spelling, or try part of the name.</p></section>'
        : '<div class="empty"><p class="strong">No tickets yet</p><p class="muted">Tickets made in Tickets show up here for check-in.</p></div>';

    $scanner = '<dialog id="scan-dialog" class="modal" aria-labelledby="scan-title"><div class="modal-head"><h2 id="scan-title">Scan a ticket</h2>'
        . '<button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body"><video id="scan-video" class="scan-video" playsinline muted></video><p class="hint" id="scan-note">Starting the camera…</p></div></dialog>';

    layout('Check-in', take_flash() . $search . $list . $scanner
        . '<script src="checkin.js?v=' . @filemtime(__DIR__ . '/checkin.js') . '"></script>',
        'checkin', '<span class="muted">' . $in . ' of ' . count($tickets) . ' checked in</span>');
}
