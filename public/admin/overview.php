<?php
// Overview: headline numbers, sponsors by tier and the latest additions. Reads only; no forms.
if (!defined('SLS_ADMIN')) { http_response_code(404); exit; }

function overview_page() {
    $sponsors = read_json('sponsors');
    // Totals and charts count only sponsors on the site; hidden ones (pledged, not paid) show as "pledged".
    $count = $total = $pledged = 0;
    $byTier = array_fill_keys(TIERS, 0);
    foreach ($sponsors as $s) {
        if (!isset($byTier[$s['tier'] ?? ''])) continue;
        if (!empty($s['hidden'])) { $pledged += TIER_PRICES[$s['tier']]; continue; }
        $byTier[$s['tier']]++;
        $total += TIER_PRICES[$s['tier']];
        $count++;
    }
    $tiersFilled = count(array_filter($byTier));
    $top = 'None yet';
    foreach (TIERS as $t) if ($byTier[$t]) { $top = $t; break; }
    $latest = $sponsors ? end($sponsors) : null;
    $latestSub = $latest ? $latest['tier'] . (!empty($latest['added']) ? ' · ' . $latest['added'] : '') . (!empty($latest['hidden']) ? ' · hidden' : '') : 'add one from Sponsors';

    $cards = '<div class="cards">'
        . card('Sponsors', (string)$count, $count === 1 ? 'company on the site' : 'companies on the site')
        . card('Committed', money($total), $pledged ? 'plus ' . money($pledged) . ' pledged, not paid (hidden)' : 'from sponsorship tiers')
        . card('Tiers filled', "$tiersFilled of " . count(TIERS), 'top tier: ' . $top)
        . card('Latest sponsor', $latest ? $latest['name'] : 'None yet', $latestSub)
        . '</div>';

    // Bar chart: sponsors per tier, bars scaled to the busiest tier.
    $max = max(1, max($byTier));
    $bars = '';
    foreach (TIERS as $t) {
        $pct = round($byTier[$t] / $max * 100);
        $bars .= '<div class="bar-row"><span class="bar-label">' . h($t) . '</span>'
            . '<div class="bar-track"><div class="bar" style="width:' . $pct . '%;--tier:' . TIER_COLORS[$t] . '"></div></div>'
            . '<span class="bar-value">' . $byTier[$t] . '</span></div>';
    }

    // Stacked bar: share of committed dollars per tier.
    $stack = $legend = '';
    foreach (TIERS as $t) {
        $amount = $byTier[$t] * TIER_PRICES[$t];
        if ($amount) $stack .= '<div style="flex:' . $amount . ';--tier:' . TIER_COLORS[$t] . '" title="' . h($t) . ': ' . money($amount) . '"></div>';
        $legend .= '<li><span class="dot" style="--tier:' . TIER_COLORS[$t] . '"></span>' . h($t) . '<span class="legend-value">' . money($amount) . '</span></li>';
    }
    $stack = $stack ?: '<div class="stack-empty"></div>';

    $charts = '<div class="grid-2">'
        . '<section class="panel"><div class="panel-head"><h2>Sponsors by tier</h2></div><div class="panel-body">' . $bars . '</div></section>'
        . '<section class="panel"><div class="panel-head"><h2>Committed by tier</h2><span class="strong">' . money($total) . '</span></div>'
        . '<div class="panel-body"><div class="stack">' . $stack . '</div><ul class="legend">' . $legend . '</ul></div></section>'
        . '</div>';

    // Table: last five added, newest first.
    $rows = '';
    foreach (array_slice(array_reverse($sponsors), 0, 5) as $s) {
        $hidden = !empty($s['hidden']);
        $rows .= '<tr' . ($hidden ? ' class="is-hidden"' : '') . '><td><img class="logo-thumb" src="../' . h($s['logo'] ?? '') . '" alt=""></td>'
            . '<td class="strong">' . h($s['name'] ?? '') . ($hidden ? ' <span class="tag-hidden">Hidden</span>' : '') . '</td><td>' . tier_badge($s['tier'] ?? '') . '</td>'
            . '<td>' . money(TIER_PRICES[$s['tier'] ?? ''] ?? 0) . '</td><td class="muted">' . h($s['added'] ?? 'Earlier') . '</td></tr>';
    }
    $recent = '<section class="panel"><div class="panel-head"><h2>Recent sponsors</h2><a href="index.php?action=sponsors">View all</a></div>'
        . ($rows
            ? '<div class="table-wrap"><table><thead><tr><th>Logo</th><th>Company</th><th>Tier</th><th>Amount</th><th>Added</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            : '<div class="empty"><p class="strong">No sponsors saved yet</p><p class="muted">Sponsors you add here appear on the site straight away.</p>'
              . '<a class="btn" href="index.php?action=sponsors">Go to Sponsors</a></div>')
        . '</section>';

    layout('Overview', take_flash() . $cards . $charts . $recent, 'overview',
        '<a class="btn" href="index.php?action=sponsors">Manage sponsors</a>');
}

function card($label, $value, $sub) {
    return '<div class="card"><p class="card-label">' . h($label) . '</p><p class="card-value' . (mb_strlen($value) > 12 ? ' card-value-sm' : '') . '">' . h($value) . '</p><p class="card-sub">' . h($sub) . '</p></div>';
}
