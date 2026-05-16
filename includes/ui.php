<?php

function render_shell_sidebar(string $brand, string $subtitle, array $links, array $chips = []): void {
    echo '<aside class="sidebar-card no-print">';
    echo '<div class="brand-card">';
    echo '<div class="brand-mark"><span class="brand-dot"></span><h2>' . h($brand) . '</h2></div>';
    echo '<p>' . h($subtitle) . '</p>';
    echo '</div>';
    echo '<div class="sidebar-title">Navigation</div>';
    foreach ($links as $link) {
        $label = h($link['label'] ?? '');
        $href = h($link['href'] ?? '#');
        $count = h($link['count'] ?? '');
        $target = !empty($link['target']) ? ' target="' . h($link['target']) . '"' : '';
        echo '<a class="sidebar-link" href="' . $href . '"' . $target . '><span>' . $label . '</span><small>' . $count . '</small></a>';
    }
    if ($chips) {
        echo '<div class="sidebar-title" style="margin-top:14px">Quick Stats</div>';
        foreach ($chips as $chip) {
            echo '<span class="side-chip">' . h($chip) . '</span>';
        }
    }
    echo '</aside>';
}

function render_shell_topbar(string $title, string $subtitle, string $searchPlaceholder, array $actions): void {
    echo '<div class="topbar no-print">';
    echo '<div class="brand"><h1>' . h($title) . '</h1><p>' . h($subtitle) . '</p></div>';
    echo '<label class="toolbar-search" style="display:flex;align-items:center;gap:10px;padding:0 14px;border-radius:999px;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.06);min-height:44px">';
    echo '<span style="color:#94a3b8;font-size:14px">&#128269;</span>';
    echo '<input id="globalSearch" placeholder="' . h($searchPlaceholder) . '" oninput="filterTable()" style="border:none;background:transparent;padding:0;min-width:0;max-width:none">';
    echo '</label>';
    echo '<div style="display:flex;align-items:center;gap:18px;justify-content:flex-end;flex-wrap:wrap">';
    foreach ($actions as $action) {
        echo $action;
    }
    echo '</div>';
    echo '</div>';
}

function render_float_rail(array $items): void {
    echo '<div class="float-rail no-print" aria-label="Quick actions">';
    foreach ($items as $item) {
        $class = h($item['class'] ?? 'help');
        $href = h($item['href'] ?? '#');
        $title = h($item['title'] ?? '');
        $label = h($item['label'] ?? '');
        $target = !empty($item['target']) ? ' target="' . h($item['target']) . '"' : '';
        echo '<a class="rail-btn ' . $class . '" href="' . $href . '"' . $target . ' title="' . $title . '">' . $label . '</a>';
    }
    echo '</div>';
}
