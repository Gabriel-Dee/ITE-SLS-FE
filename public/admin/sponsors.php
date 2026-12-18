<?php
// Sponsors section: add and remove sponsors shown on the site. Saves data/sponsors.json and uploads/sponsors/.
// Entry shape: {"name": "...", "tier": "Bronze", "logo": "uploads/sponsors/x.png", "url": "https://..." (optional)}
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
                $sponsors[] = $entry;
                write_json('sponsors', $sponsors);
                $_SESSION['flash'] = ['ok', "Added $name ($tier). It's on the site now."];
            } elseif ($op === 'delete') {
                $i = filter_var($_POST['index'] ?? '', FILTER_VALIDATE_INT);
                if ($i === false || !isset($sponsors[$i])) throw new RuntimeException('That sponsor is already gone. Reload the page.');
                $gone = $sponsors[$i];
                array_splice($sponsors, $i, 1);
                write_json('sponsors', $sponsors);
                delete_upload($gone['logo'] ?? '');
                $_SESSION['flash'] = ['ok', 'Removed ' . $gone['name'] . '.'];
            }
        } catch (RuntimeException $e) {
            $_SESSION['flash'] = ['err', $e->getMessage()];
        }
        header('Location: index.php'); // post-redirect-get, so a reload doesn't resubmit
        exit;
    }

    $flash = '';
    if (!empty($_SESSION['flash'])) {
        [$kind, $text] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        $flash = '<div class="msg' . ($kind === 'err' ? ' err' : '') . '">' . h($text) . '</div>';
    }

    $sponsors = read_json('sponsors');
    $list = '';
    foreach (TIERS as $tier) {
        $list .= '<div class="tier">' . h($tier) . '</div>';
        $rows = '';
        foreach ($sponsors as $i => $s) {
            if (($s['tier'] ?? '') !== $tier) continue;
            $rows .= '<div class="row"><img src="../' . h($s['logo'] ?? '') . '" alt="">'
                . '<div class="name">' . h($s['name'] ?? '')
                . (!empty($s['url']) ? '<br><span class="muted">' . h($s['url']) . '</span>' : '') . '</div>'
                . '<form method="post" onsubmit="return confirm(this.dataset.q)" data-q="' . h('Remove ' . ($s['name'] ?? '') . ' from the site?') . '">'
                . csrf_field() . '<input type="hidden" name="op" value="delete"><input type="hidden" name="index" value="' . (int)$i . '">'
                . '<button class="danger">Remove</button></form></div>';
        }
        $list .= $rows ?: '<div class="row muted">None yet</div>';
    }

    $options = '';
    foreach (TIERS as $tier) $options .= '<option>' . h($tier) . '</option>';

    layout('Sponsors', $flash
        . '<div class="card"><h2>Add a sponsor</h2>'
        . '<form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="op" value="add">'
        . '<label for="tier">Tier</label><select id="tier" name="tier" required><option value="">Choose…</option>' . $options . '</select>'
        . '<label for="name">Company name</label><input type="text" id="name" name="name" required maxlength="100">'
        . '<label for="url">Website (optional)</label><input type="url" id="url" name="url" placeholder="https://">'
        . '<label for="logo">Logo</label><input type="file" id="logo" name="logo" required accept="image/png,image/jpeg,image/webp">'
        . '<p class="muted">PNG, JPG or WebP, up to 2 MB. A transparent PNG looks best.</p>'
        . '<button>Add sponsor</button></form></div>'
        . '<div class="card"><h2>On the site now</h2>'
        . ($sponsors ? '' : '<p class="muted">Nothing saved yet, so the site shows the list built into the code. Your first save replaces it, so add every current sponsor here.</p>')
        . $list . '</div>');
}
