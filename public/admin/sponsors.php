<?php
// Sponsors section: add, edit, hide/show and remove sponsors shown on the site. Saves data/sponsors.json and uploads/sponsors/.
// Entry shape: {"name": "...", "tier": "Bronze", "logo": "uploads/sponsors/x.png", "url": "https://..." (optional), "added": "2026-12-18",
// "hidden": true (optional: pledged but not paid, kept off the site; missing means shown)}
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

const ICON_EDIT = 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75z';
const ICON_EYE = 'M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5M12 17a5 5 0 1 1 0-10 5 5 0 0 1 0 10m0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6';
const ICON_EYE_OFF = 'M12 7a5 5 0 0 1 5 5c0 .65-.13 1.26-.36 1.83l2.92 2.92A11.8 11.8 0 0 0 23 12c-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7M2 4.27l2.28 2.28.46.46A11.8 11.8 0 0 0 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65a3 3 0 0 0 3 3c.22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53a5 5 0 0 1-5-5c0-.79.2-1.53.53-2.2m4.31-.78 3.15 3.15.02-.16a3 3 0 0 0-3-3z';
const ICON_TRASH = 'M6 19a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V7H6zM19 4h-3.5l-1-1h-5l-1 1H5v2h14z';

// Name, tier and website from the add or edit form, checked. Returns [name, tier, url].
function sponsor_fields() {
    $tier = $_POST['tier'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $url = trim($_POST['url'] ?? '');
    if (!in_array($tier, TIERS, true)) throw new RuntimeException('Pick a tier.');
    if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Enter a name of up to 100 characters.');
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url))) {
        throw new RuntimeException('The website must start with http:// or https://');
    }
    return [$name, $tier, $url];
}

function sponsor_index($sponsors) {
    $i = filter_var($_POST['index'] ?? '', FILTER_VALIDATE_INT);
    if ($i === false || !isset($sponsors[$i])) throw new RuntimeException('That sponsor is gone. Reload the page.');
    return $i;
}

function sponsors_page($isPost) {
    if ($isPost) {
        $sponsors = read_json('sponsors');
        $op = $_POST['op'] ?? '';
        try {
            if ($op === 'add') {
                [$name, $tier, $url] = sponsor_fields();
                $entry = ['name' => $name, 'tier' => $tier, 'logo' => save_image('logo', 'sponsors', $name)];
                if ($url !== '') $entry['url'] = $url;
                $entry['added'] = date('Y-m-d');
                if (!empty($_POST['hidden'])) $entry['hidden'] = true;
                $sponsors[] = $entry;
                write_json('sponsors', $sponsors);
                flash('ok', "Added $name ($tier). " . (empty($entry['hidden']) ? "It's on the site now." : 'It stays hidden until you show it.'));
            } elseif ($op === 'edit') {
                $i = sponsor_index($sponsors);
                [$name, $tier, $url] = sponsor_fields();
                $s = &$sponsors[$i];
                $s['name'] = $name;
                $s['tier'] = $tier;
                if ($url !== '') $s['url'] = $url; else unset($s['url']);
                $oldLogo = null;
                if (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) { // empty field keeps the current logo
                    $oldLogo = $s['logo'] ?? '';
                    $s['logo'] = save_image('logo', 'sponsors', $name);
                }
                unset($s);
                write_json('sponsors', $sponsors);
                if ($oldLogo) delete_upload($oldLogo);
                flash('ok', "Saved $name.");
            } elseif ($op === 'toggle') {
                $i = sponsor_index($sponsors);
                $hide = empty($sponsors[$i]['hidden']);
                if ($hide) $sponsors[$i]['hidden'] = true; else unset($sponsors[$i]['hidden']);
                write_json('sponsors', $sponsors);
                flash('ok', $sponsors[$i]['name'] . ($hide ? ' is hidden from the site.' : ' is on the site now.'));
            } elseif ($op === 'delete') {
                $i = sponsor_index($sponsors);
                $gone = $sponsors[$i];
                array_splice($sponsors, $i, 1);
                write_json('sponsors', $sponsors);
                delete_upload($gone['logo'] ?? '');
                flash('ok', 'Removed ' . $gone['name'] . '.');
            }
        } catch (RuntimeException $e) {
            flash('err', $e->getMessage());
            // Show the form again so they can fix it.
            if ($op === 'add') $_SESSION['reopen'] = 'add';
            if ($op === 'edit') $_SESSION['reopen'] = (int)($_POST['index'] ?? -1);
        }
        header('Location: index.php?action=sponsors'); // post-redirect-get, so a reload doesn't resubmit
        exit;
    }

    $flash = take_flash();
    $reopen = $_SESSION['reopen'] ?? null;
    unset($_SESSION['reopen']);
    $sponsors = read_json('sponsors');

    // Rows in tier order (Diamond first), keeping each entry's index in the JSON for the actions.
    $rows = '';
    $hiddenCount = 0;
    foreach (TIERS as $tier) {
        foreach ($sponsors as $i => $s) {
            if (($s['tier'] ?? '') !== $tier) continue;
            $name = $s['name'] ?? '';
            $hidden = !empty($s['hidden']);
            $hiddenCount += $hidden;
            $site = !empty($s['url'])
                ? '<a href="' . h($s['url']) . '" target="_blank" rel="noopener noreferrer">' . h(preg_replace('#^https?://(www\.)?#i', '', rtrim($s['url'], '/'))) . '</a>'
                : '<span class="muted">None</span>';
            $edit = json_encode(['name' => $name, 'tier' => $tier, 'url' => $s['url'] ?? '', 'logo' => $s['logo'] ?? '']);
            $toggle = $hidden ? ['Show on the site', ICON_EYE] : ['Hide from the site', ICON_EYE_OFF];
            $rows .= '<tr' . ($hidden ? ' class="is-hidden"' : '') . '><td><img class="logo-thumb" src="../' . h($s['logo'] ?? '') . '" alt=""></td>'
                . '<td class="strong">' . h($name) . ($hidden ? ' <span class="tag-hidden">Hidden</span>' : '') . '</td><td>' . tier_badge($tier) . '</td>'
                . '<td>' . money(TIER_PRICES[$tier]) . '</td><td>' . $site . '</td>'
                . '<td class="muted">' . h($s['added'] ?? 'Earlier') . '</td>'
                . (!can_edit() ? '<td></td></tr>' : '<td class="right"><div class="row-actions">'
                . '<button type="button" class="act" data-edit=""' . (int)$i . '" data-sponsor="' . h($edit) . '" aria-label="Edit ' . h($name) . '" title="Edit">' . icon(ICON_EDIT) . '</button>'
                . '<form method="post" action="index.php?action=sponsors">' . csrf_field() . '<input type="hidden" name="op" value="toggle"><input type="hidden" name="index" value="' . (int)$i . '">'
                . '<button class="act" aria-label="' . $toggle[0] . ': ' . h($name) . '" title="' . $toggle[0] . '">' . icon($toggle[1]) . '</button></form>'
                . '<button type="button" class="act act-danger" data-remove="' . (int)$i . '" data-name="' . h($name) . '" aria-label="Remove ' . h($name) . '" title="Remove">' . icon(ICON_TRASH) . '</button>'
                . '</div></td></tr>');
        }
    }
    $table = $rows
        ? '<div class="table-wrap"><table><thead><tr><th>Logo</th><th>Company</th><th>Tier</th><th>Amount</th><th>Website</th><th>Added</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<div class="empty"><p class="strong">No sponsors saved yet</p><p class="muted">Sponsors you add here appear on the site straight away, under their tier.</p>'
          . (can_edit() ? '<button type="button" class="btn" data-open="add-dialog">Add the first sponsor</button>' : '') . '</div>';

    $options = '';
    foreach (TIERS as $tier) $options .= '<option value="' . h($tier) . '">' . h($tier) . ' · ' . money(TIER_PRICES[$tier]) . '</option>';

    $addDialog = '<dialog id="add-dialog" class="modal" aria-labelledby="add-title">'
        . '<form method="post" action="index.php?action=sponsors" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="op" value="add">'
        . '<div class="modal-head"><h2 id="add-title">Add a sponsor</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body">'
        . '<label for="tier">Tier</label><select id="tier" name="tier" required><option value="">Choose a tier</option>' . $options . '</select>'
        . '<label for="name">Company name</label><input type="text" id="name" name="name" required maxlength="100" autocomplete="off">'
        . '<label for="url">Website <span class="muted">(optional)</span></label><input type="url" id="url" name="url" placeholder="https://">'
        . '<label for="logo">Logo</label><input type="file" id="logo" name="logo" required accept="image/png,image/jpeg,image/webp,application/pdf" data-logo>'
        . '<p class="hint" id="logo-note">PNG, JPG or WebP up to 2 MB, or a PDF (turned into a PNG for you). A transparent background looks best.</p>'
        . '<img id="logo-preview" class="logo-preview" alt="Logo preview" hidden>'
        . '<label class="check"><input type="checkbox" name="hidden" value="1"> Keep it off the site for now (not paid yet)</label></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn">Add sponsor</button></div>'
        . '</form></dialog>';

    $editDialog = '<dialog id="edit-dialog" class="modal" aria-labelledby="edit-title">'
        . '<form method="post" action="index.php?action=sponsors" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="op" value="edit"><input type="hidden" name="index" id="edit-index">'
        . '<div class="modal-head"><h2 id="edit-title">Edit sponsor</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body">'
        . '<label for="edit-tier">Tier</label><select id="edit-tier" name="tier" required>' . $options . '</select>'
        . '<label for="edit-name">Company name</label><input type="text" id="edit-name" name="name" required maxlength="100" autocomplete="off">'
        . '<label for="edit-url">Website <span class="muted">(optional)</span></label><input type="url" id="edit-url" name="url" placeholder="https://">'
        . '<label for="edit-logo">New logo <span class="muted">(optional)</span></label>'
        . '<img id="edit-current" class="logo-thumb" alt="Current logo">'
        . '<input type="file" id="edit-logo" name="logo" accept="image/png,image/jpeg,image/webp,application/pdf" data-logo>'
        . '<p class="hint" id="edit-logo-note">Leave empty to keep the current logo. PNG, JPG or WebP up to 2 MB, or a PDF.</p>'
        . '<img id="edit-logo-preview" class="logo-preview" alt="New logo preview" hidden></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn">Save changes</button></div>'
        . '</form></dialog>';

    $removeDialog = '<dialog id="remove-dialog" class="modal modal-sm" aria-labelledby="remove-title">'
        . '<form method="post" action="index.php?action=sponsors">' . csrf_field() . '<input type="hidden" name="op" value="delete"><input type="hidden" name="index" id="remove-index">'
        . '<div class="modal-head"><h2 id="remove-title">Remove sponsor?</h2><button type="button" class="icon-btn" data-close aria-label="Close">×</button></div>'
        . '<div class="modal-body"><p><span class="strong" id="remove-name"></span> and its logo will be taken off the site.</p></div>'
        . '<div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-danger">Remove</button></div>'
        . '</form></dialog>';

    $reopenJs = $reopen === 'add' ? 'document.getElementById("add-dialog").showModal();'
        : (is_int($reopen) ? 'document.querySelector(\'[data-edit="' . $reopen . '"]\')?.click();' : '');
    $script = '<script>
const $ = id => document.getElementById(id);
document.querySelectorAll("[data-open]").forEach(b => b.onclick = () => $(b.dataset.open).showModal());
document.querySelectorAll("[data-close]").forEach(b => b.onclick = () => b.closest("dialog").close());
document.querySelectorAll("dialog").forEach(d => d.addEventListener("click", e => { if (e.target === d) d.close(); }));
document.querySelectorAll("[data-edit]").forEach(b => b.onclick = () => {
  const s = JSON.parse(b.dataset.sponsor);
  $("edit-index").value = b.dataset.edit; $("edit-name").value = s.name; $("edit-tier").value = s.tier; $("edit-url").value = s.url;
  $("edit-current").src = "../" + s.logo;
  $("edit-logo").value = ""; $("edit-logo").dispatchEvent(new Event("change"));
  $("edit-dialog").showModal();
});
document.querySelectorAll("[data-remove]").forEach(b => b.onclick = () => {
  $("remove-index").value = b.dataset.remove;
  $("remove-name").textContent = b.dataset.name;
  $("remove-dialog").showModal();
});
' . $reopenJs . '
</script><script type="module" src="logo-input.js?v=' . @filemtime(__DIR__ . '/logo-input.js') . '"></script>';

    $count = count($sponsors) - $hiddenCount;
    layout('Sponsors',
        $flash . '<section class="panel"><div class="panel-head"><h2>All sponsors</h2><span class="muted">' . $count . ' on the site'
        . ($hiddenCount ? ' · ' . $hiddenCount . ' hidden' : '') . '</span></div>' . $table . '</section>'
        . $addDialog . $editDialog . $removeDialog . $script,
        'sponsors',
        can_edit() ? '<button type="button" class="btn" data-open="add-dialog">+ Add sponsor</button>' : '<span class="muted">View only</span>');
}
