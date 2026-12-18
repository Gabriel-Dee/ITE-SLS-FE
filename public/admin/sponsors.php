<?php
// Sponsors section: add and remove sponsors shown on the site. Saves data/sponsors.json and uploads/sponsors/.
// Entry shape: {"name": "...", "tier": "Bronze", "logo": "uploads/sponsors/x.png", "url": "https://..." (optional), "added": "2026-12-18"}
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

function sponsors_page($isPost) {
    if ($isPost) {
        $sponsors = read_json('sponsors');
        $op = $_POST['op'] ?? '';
        try {
            if ($op === 'add') {
                $tier = $_POST['tier'] ?? '';
                $name = trim($_POST['name'] ?? '');
                $url = trim($_POST['url'] ?? '');
                if (!in_array($tier, TIERS, true)) throw new RuntimeException('Pick a tier.');
                if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Enter a name of up to 100 characters.');
                if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url))) {
                    throw new RuntimeException('The website must start with http:// or https://');
                }
                $entry = ['name' => $name, 'tier' => $tier, 'logo' => save_image('logo', 'sponsors', $name)];
                if ($url !== '') $entry['url'] = $url;
                $entry['added'] = date('Y-m-d');
                $sponsors[] = $entry;
                write_json('sponsors', $sponsors);
                flash('ok', "Added $name ($tier). It's on the site now.");
            } elseif ($op === 'delete') {
                $i = filter_var($_POST['index'] ?? '', FILTER_VALIDATE_INT);
                if ($i === false || !isset($sponsors[$i])) throw new RuntimeException('That sponsor is already gone. Reload the page.');
                $gone = $sponsors[$i];
                array_splice($sponsors, $i, 1);
                write_json('sponsors', $sponsors);
                delete_upload($gone['logo'] ?? '');
                flash('ok', 'Removed ' . $gone['name'] . '.');
            }
        } catch (RuntimeException $e) {
            flash('err', $e->getMessage());
            if ($op === 'add') $_SESSION['reopen_add'] = true; // show the form again so they can fix it
        }
        header('Location: index.php?action=sponsors'); // post-redirect-get, so a reload doesn't resubmit
        exit;
    }

    $flash = take_flash();
    $reopen = !empty($_SESSION['reopen_add']);
    unset($_SESSION['reopen_add']);
    $sponsors = read_json('sponsors');

    // Rows in tier order (Diamond first), keeping each entry's index in the JSON for delete.
    $rows = '';
    foreach (TIERS as $tier) {
        foreach ($sponsors as $i => $s) {
            if (($s['tier'] ?? '') !== $tier) continue;
            $site = !empty($s['url'])
                ? '<a href="' . h($s['url']) . '" target="_blank" rel="noopener noreferrer">' . h(preg_replace('#^https?://(www\.)?#i', '', rtrim($s['url'], '/'))) . '</a>'
                : '<span class="muted">None</span>';
            $rows .= '<tr><td><img class="logo-thumb" src="../' . h($s['logo'] ?? '') . '" alt=""></td>'
                . '<td class="strong">' . h($s['name'] ?? '') . '</td><td>' . tier_badge($tier) . '</td>'
                . '<td>' . money(TIER_PRICES[$tier]) . '</td><td>' . $site . '</td>'
                . '<td class="muted">' . h($s['added'] ?? 'Earlier') . '</td>'
                . '<td class="right"><button type="button" class="btn btn-ghost btn-sm" data-remove="' . (int)$i . '" data-name="' . h($s['name'] ?? '') . '">Remove</button></td></tr>';
        }
    }
    $table = $rows
        ? '<div class="table-wrap"><table><thead><tr><th>Logo</th><th>Company</th><th>Tier</th><th>Amount</th><th>Website</th><th>Added</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<div class="empty"><p class="strong">No sponsors saved yet</p><p class="muted">Sponsors you add here appear on the site straight away, under their tier.</p>'
          . '<button type="button" class="btn" data-open="add-dialog">Add the first sponsor</button></div>';

    $options = '';
    foreach (TIERS as $tier) $options .= '<option value="' . h($tier) . '">' . h($tier) . ' · ' . money(TIER_PRICES[$tier]) . '</option>';

    $addDialog = '<dialog id="add-dialog" class="modal" aria-labelledby="add-title">'
        . '<form method="post" action="index.php?action=sponsors" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="op" value="add">'
        . '<div class="modal-head"><h2 id="add-title">Add a sponsor</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body">'
        . '<label for="tier">Tier</label><select id="tier" name="tier" required><option value="">Choose a tier</option>' . $options . '</select>'
        . '<label for="name">Company name</label><input type="text" id="name" name="name" required maxlength="100" autocomplete="off">'
        . '<label for="url">Website <span class="muted">(optional)</span></label><input type="url" id="url" name="url" placeholder="https://">'
        . '<label for="logo">Logo</label><input type="file" id="logo" name="logo" required accept="image/png,image/jpeg,image/webp,application/pdf">'
        . '<p class="hint" id="logo-note">PNG, JPG or WebP up to 2 MB, or a PDF (turned into a PNG for you). A transparent background looks best.</p>'
        . '<img id="logo-preview" class="logo-preview" alt="Logo preview" hidden></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn">Add sponsor</button></div>'
        . '</form></dialog>';

    $removeDialog = '<dialog id="remove-dialog" class="modal modal-sm" aria-labelledby="remove-title">'
        . '<form method="post" action="index.php?action=sponsors">' . csrf_field() . '<input type="hidden" name="op" value="delete"><input type="hidden" name="index" id="remove-index">'
        . '<div class="modal-head"><h2 id="remove-title">Remove sponsor?</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body"><p><span class="strong" id="remove-name"></span> and its logo will be taken off the site.</p></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-danger">Remove</button></div>'
        . '</form></dialog>';

    $script = '<script>
document.querySelectorAll("[data-open]").forEach(b => b.onclick = () => document.getElementById(b.dataset.open).showModal());
document.querySelectorAll("[data-close]").forEach(b => b.onclick = () => b.closest("dialog").close());
document.querySelectorAll("dialog").forEach(d => d.addEventListener("click", e => { if (e.target === d) d.close(); }));
document.querySelectorAll("[data-remove]").forEach(b => b.onclick = () => {
  document.getElementById("remove-index").value = b.dataset.remove;
  document.getElementById("remove-name").textContent = b.dataset.name;
  document.getElementById("remove-dialog").showModal();
});
' . ($reopen ? 'document.getElementById("add-dialog").showModal();' : '') . '
</script><script type="module" src="logo-input.js?v=' . @filemtime(__DIR__ . '/logo-input.js') . '"></script>';

    $count = count($sponsors);
    layout('Sponsors',
        $flash . '<section class="panel"><div class="panel-head"><h2>All sponsors</h2><span class="muted">' . $count . ' on the site</span></div>' . $table . '</section>'
        . $addDialog . $removeDialog . $script,
        'sponsors',
        '<button type="button" class="btn" data-open="add-dialog">+ Add sponsor</button>');
}
