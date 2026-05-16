<?php
session_start();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/ui.php';

if (isset($_POST['action']) && $_POST['action'] === 'login') {
    if (($_POST['username'] ?? '') === ADMIN_USER && password_verify($_POST['password'] ?? '', ADMIN_PASS)) {
        $_SESSION['auth'] = true;
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    $loginError = 'Invalid credentials.';
}
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

$isAuth = !empty($_SESSION['auth']);
$data = $isAuth ? loadData() : [];

if ($isAuth && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'add':
            $id = genId('c');
            $data[$id] = array_merge(['id' => $id, 'created' => date('Y-m-d')], buildClientFields($_POST));
            saveData($data);
            addHistory($id, 'created', 'Client created');
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        case 'update':
            $id = $_POST['id'] ?? '';
            if ($id && isset($data[$id])) {
                $data[$id] = array_merge(buildClientFields($_POST, $data[$id]), ['id' => $id]);
                saveData($data);
                addHistory($id, 'updated', 'Client details updated');
            }
            header('Location: ' . (isset($_POST['from_detail']) ? '?view=' . $id : $_SERVER['PHP_SELF']));
            exit;
        case 'add_note':
            $cid = trim($_POST['client_id'] ?? '');
            $note = trim($_POST['note'] ?? '');
            if ($cid && $note && isset($data[$cid])) addHistory($cid, $_POST['note_type'] ?? 'note', $note);
            header('Location: ?view=' . $cid);
            exit;
        case 'renew':
            $cid = trim($_POST['client_id'] ?? '');
            $svc = trim($_POST['service'] ?? '');
            $exp = trim($_POST['new_exp'] ?? '');
            if ($cid && $svc && $exp && isset($data[$cid])) {
                $data[$cid][$svc . '_exp'] = $exp;
                saveData($data);
                addHistory($cid, 'renewal', ucfirst($svc) . ' renewed - new expiry: ' . $exp);
            }
            header('Location: ?view=' . $cid);
            exit;
        case 'add_task':
            $tasks = loadTasks();
            $tid = genId('t');
            $cid = trim($_POST['client_id'] ?? '');
            $progress = intval($_POST['progress'] ?? 0);
            $tasks[$tid] = [
                'id' => $tid,
                'client_id' => $cid,
                'type' => trim($_POST['task_type'] ?? 'Custom'),
                'description' => trim($_POST['task_desc'] ?? ''),
                'progress' => $progress,
                'status' => getTaskStatus($progress),
                'cost' => floatval($_POST['task_cost'] ?? 0),
                'created' => date('Y-m-d H:i:s'),
                'completed' => $progress >= 100 ? date('Y-m-d H:i:s') : null,
                'notes' => trim($_POST['task_notes'] ?? ''),
            ];
            saveTasks($tasks);
            addHistory($cid, 'task', 'Task created: ' . $tasks[$tid]['type'] . ' - ' . $tasks[$tid]['description']);
            if ($progress >= 100) addHistory($cid, 'task', 'Task completed at creation: ' . $tasks[$tid]['description'] . ' (Rs ' . number_format($tasks[$tid]['cost'], 2) . ' added to bill)');
            header('Location: ?view=' . $cid);
            exit;
        case 'update_task':
            $tasks = loadTasks();
            $tid = trim($_POST['task_id'] ?? '');
            if ($tid && isset($tasks[$tid])) {
                $old = $tasks[$tid];
                $tasks[$tid]['type'] = trim($_POST['task_type'] ?? $old['type']);
                $tasks[$tid]['description'] = trim($_POST['task_desc'] ?? $old['description']);
                $tasks[$tid]['cost'] = floatval($_POST['task_cost'] ?? $old['cost']);
                $tasks[$tid]['notes'] = trim($_POST['task_notes'] ?? $old['notes']);
                $newProgress = intval($_POST['progress'] ?? $old['progress'] ?? 0);
                $tasks[$tid]['progress'] = $newProgress;
                $tasks[$tid]['status'] = getTaskStatus($newProgress);
                if ($newProgress >= 100 && ($old['status'] ?? '') !== 'completed') {
                    $tasks[$tid]['completed'] = date('Y-m-d H:i:s');
                    addHistory($tasks[$tid]['client_id'], 'task', 'Task completed: ' . $tasks[$tid]['description'] . ' (Rs ' . number_format($tasks[$tid]['cost'], 2) . ' added to bill)');
                }
                saveTasks($tasks);
            }
            header('Location: ?view=' . ($_POST['client_id'] ?? ''));
            exit;
        case 'delete_task':
            $tasks = loadTasks();
            $tid = trim($_POST['task_id'] ?? '');
            $cid = trim($_POST['client_id'] ?? '');
            if ($tid && isset($tasks[$tid])) {
                $desc = $tasks[$tid]['description'] ?? '';
                unset($tasks[$tid]);
                saveTasks($tasks);
                addHistory($cid, 'task', 'Task deleted: ' . $desc);
            }
            header('Location: ?view=' . $cid);
            exit;
        case 'set_invoice_status':
            $cid = trim($_POST['client_id'] ?? '');
            $status = trim($_POST['status'] ?? 'pending');
            if ($cid && isset($data[$cid]) && in_array($status, ['pending', 'paid'], true)) {
                $data[$cid]['invoice_status'] = $status;
                saveData($data);
                addHistory($cid, 'invoice', 'Invoice marked as ' . ($status === 'paid' ? 'Paid' : 'Pending'));
            }
            header('Location: ?view=' . $cid);
            exit;
    }
}

$page = 'dashboard';
$viewClient = null;
if ($isAuth && isset($_GET['view']) && isset($data[$_GET['view']])) {
    $page = 'detail';
    $viewClient = $data[$_GET['view']];
}
if ($isAuth && isset($_GET['invoice']) && isset($data[$_GET['invoice']])) {
    $page = 'invoice';
    $viewClient = $data[$_GET['invoice']];
}

$clients = $isAuth ? loadData() : [];
$stats = ['total' => 0, 'active' => 0, 'critical' => 0, 'expired' => 0, 'revenue' => 0];
$chartData = [];
$statusBuckets = ['Active' => 0, 'Warning' => 0, 'Critical' => 0, 'Expired' => 0];
if ($isAuth) {
    $stats['total'] = count($clients);
    foreach ($clients as $c) {
        $m = clientMinDays($c);
        if ($m < 0) $stats['expired']++;
        elseif ($m <= 14) $stats['critical']++;
        else $stats['active']++;
        $stats['revenue'] += totalCost($c);

        foreach (['domain' => $c['domain_exp'] ?? '', 'email' => $c['email_exp'] ?? '', 'server' => $c['server_exp'] ?? ''] as $k => $exp) {
            if (!$exp) continue;
            if ($k === 'domain' && empty($c['domain_external'])) continue;
            if ($k === 'email' && empty($c['email_free'])) continue;
            $mo = date('Y-m', strtotime($exp));
            $cutoff = date('Y-m', strtotime('+12 months'));
            if ($mo < date('Y-m') || $mo > $cutoff) continue;
            $chartData[$mo] = ($chartData[$mo] ?? 0) + 1;
        }
        if ($m < 0) $statusBuckets['Expired']++;
        elseif ($m <= 14) $statusBuckets['Critical']++;
        elseif ($m <= 30) $statusBuckets['Warning']++;
        else $statusBuckets['Active']++;
    }
    ksort($chartData);
}

if (!$isAuth):
?><!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>NexAdmin Login</title>

<link rel="stylesheet" href="assets/css/app.css">
<script src="assets/js/app.js" defer></script>
</head><body class="login-page">
<form class="card" method="post">
  <h1>NexAdmin</h1>
  <p style="margin-top:0;color:#a7b5d1">Client management control center</p>
  <?php if (!empty($loginError)): ?><div class="err"><?=h($loginError)?></div><?php endif; ?>
  <input type="hidden" name="action" value="login">
  <input name="username" placeholder="Username" autocomplete="username" required>
  <div style="height:10px"></div>
  <input name="password" type="password" placeholder="Password" autocomplete="current-password" required>
  <button type="submit">Sign In</button>
</form>
</body></html>
<?php exit; endif; ?>

<?php if ($page === 'invoice' && $viewClient): ?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Invoice - <?=h($viewClient['name'])?></title>

<link rel="stylesheet" href="assets/css/app.css">
<script src="assets/js/app.js" defer></script>
</head><body class="invoice-page">
<div class="shell">
  <div class="top"></div>
  <div class="head">
    <div>
      <h1 style="margin:0">TangibleTechnosis</h1>
      <div style="color:#64748b;margin-top:6px">Digital Services Management</div>
      <div style="color:#64748b">Gunjarpur, Post Bhairpur, Cuttack 754200, Odisha</div>
      <div style="color:#64748b;margin-top:10px;font-size:13px">Generated: <?=date('d M Y, H:i')?></div>
    </div>
    <div class="meta">
      <strong>SERVICE INVOICE</strong>
      <div style="margin-top:8px;color:#64748b">INV-<?=strtoupper(substr($viewClient['id'],1,6))?>-<?=date('Y')?></div>
      <div style="margin-top:4px;color:#64748b">Date: <?=date('d M Y')?></div>
      <div style="margin-top:12px">
        <span class="badge">RENEWAL NOTICE</span>
        <span class="badge"><?=($viewClient['invoice_status'] ?? 'pending') === 'paid' ? 'PAID' : 'PENDING'?></span>
      </div>
    </div>
  </div>
  <div class="body">
    <div class="grid">
      <div class="box">
        <div style="font-size:12px;letter-spacing:1px;color:#64748b;font-weight:700">BILLED TO</div>
        <div style="font-size:18px;font-weight:800;margin:14px 0"><?=h($viewClient['name'])?></div>
        <div><?=h($viewClient['email'])?></div>
        <div><?=h($viewClient['phone'] ?: '—')?></div>
      </div>
      <div class="box">
        <div style="font-size:12px;letter-spacing:1px;color:#64748b;font-weight:700">SERVICE DETAILS</div>
        <div style="margin-top:14px">Domain: <strong><?=h($viewClient['domain'])?></strong></div>
        <div>Client ID: <code><?=h($viewClient['id'])?></code></div>
        <div>Client Since: <?=h($viewClient['created'] ?? '—')?></div>
      </div>
    </div>
    <table>
      <thead><tr><th>Service</th><th>Description</th><th>Expiry Date</th><th class="amt">Annual Cost (Rs)</th></tr></thead>
      <tbody>
        <?php if (!empty($viewClient['domain_external'])): ?>
        <tr><td>Domain Registration</td><td><?=h($viewClient['domain'])?></td><td><?=h($viewClient['domain_exp'] ?: '—')?></td><td class="amt">Rs <?=number_format($viewClient['domain_cost'] ?? 0, 2)?></td></tr>
        <?php endif; ?>
        <?php if (!empty($viewClient['email_free'])): ?>
        <tr><td>Email Service</td><td><?=h($viewClient['email_plan'] ?: $viewClient['client_email'] ?: '—')?></td><td><?=h($viewClient['email_exp'] ?: '—')?></td><td class="amt">Rs <?=number_format($viewClient['email_cost'] ?? 0, 2)?></td></tr>
        <?php endif; ?>
        <tr><td>Hosting / Server</td><td><?=h($viewClient['server_plan'] ?: $viewClient['server'] ?: '—')?></td><td><?=h($viewClient['server_exp'] ?: '—')?></td><td class="amt">Rs <?=number_format($viewClient['server_cost'] ?? 0, 2)?></td></tr>
        <?php foreach (getClientTasks($viewClient['id']) as $task): if (($task['type'] ?? '') !== 'Maintenance' || ($task['status'] ?? '') !== 'completed') continue; ?>
        <tr><td>Maintenance</td><td><?=h($task['description'] ?: $task['notes'] ?: $task['type'])?></td><td><?=h($task['completed'] ?: '—')?></td><td class="amt">Rs <?=number_format($task['cost'] ?? 0, 2)?></td></tr>
        <?php endforeach; ?>
        <tr class="total"><td colspan="3">Total Annual Renewal (incl. Maintenance)</td><td class="amt">Rs <?=number_format(totalCostWithTasks($viewClient), 2)?></td></tr>
      </tbody>
    </table>
    <?php if (!empty($viewClient['notes'])): ?><div class="notice"><strong>Notes:</strong> <?=nl2br(h($viewClient['notes']))?></div><?php endif; ?>
  </div>
  <div class="btns">
    <button onclick="window.print()">Print</button>
    <a href="?view=<?=h($viewClient['id'])?>" class="btn gray">Back</a>
  </div>
</div>
</body></html>
<?php exit; endif; ?>

<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>NexAdmin - Client Management</title>

<link rel="stylesheet" href="assets/css/app.css">
<script src="assets/js/app.js" defer></script>
</head>
<body class="app-page">
<div class="wrap">
  <?php if ($page === 'dashboard'): ?>
    <div class="float-rail no-print" aria-label="Quick actions">
      <a class="rail-btn task" href="#clientTable" title="Tasks">01</a>
      <a class="rail-btn help" href="?view=<?=h($clients ? array_key_first($clients) : '')?>" title="Help">?</a>
      <a class="rail-btn event" href="#chartsRow" title="Reports">02</a>
      <a class="rail-btn settings" href="?logout=1" title="Logout">03</a>
    </div>
    <div class="layout">
      <aside class="sidebar-card no-print">
        <div class="brand-card">
          <div class="brand-mark"><span class="brand-dot"></span><h2>NexAdmin</h2></div>
          <p>Client management, renewals, tasks, and billing in one place.</p>
        </div>
        <div class="sidebar-title">Navigation</div>
        <a class="sidebar-link" href="#chartsRow"><span>Dashboard Graphs</span><small>01</small></a>
        <a class="sidebar-link" href="#clientTable"><span>Client Table</span><small>02</small></a>
        <a class="sidebar-link" href="?view=<?=h($clients ? array_key_first($clients) : '')?>"><span>Tasks & Projects</span><small>03</small></a>
        <a class="sidebar-link" href="?send_notify=1"><span>Email Alerts</span><small>04</small></a>
        <a class="sidebar-link" href="?send_notify=1&force=1"><span>Force Notify</span><small>05</small></a>
        <div class="sidebar-title" style="margin-top:14px">Quick Stats</div>
        <span class="side-chip">Total: <?=count($clients)?></span>
        <span class="side-chip">Revenue: Rs <?=number_format($stats['revenue'],0)?></span>
        <span class="side-chip">Critical: <?=$stats['critical']?></span>
      </aside>

      <main class="main-panel">
    <div class="topbar no-print">
      <div class="brand">
        <h1>NexAdmin</h1>
        <p>Client management, tasks, and invoices</p>
      </div>
      <label class="toolbar-search" style="display:flex;align-items:center;gap:10px;padding:0 14px;border-radius:999px;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.06);min-height:44px">
        <span style="color:#94a3b8;font-size:14px">⌕</span>
        <input id="globalSearch" placeholder="Search anything's" oninput="filterTable()" style="border:none;background:transparent;padding:0;min-width:0;max-width:none">
      </label>
      <div style="display:flex;align-items:center;gap:18px;justify-content:flex-end;flex-wrap:wrap">
        <a href="#chartsRow" style="color:#cbd5e1;text-decoration:none;font-size:14px;font-weight:600">Reports &amp; Analytics</a>
        <a href="#clientTable" style="color:#cbd5e1;text-decoration:none;font-size:14px;font-weight:600">Help</a>
        <a class="btn btn-blue" href="?logout=1">Logout</a>
      </div>
    </div>

    <div class="stats no-print">
      <div class="card"><div class="stat">Total Clients</div><div class="val"><?=count($clients)?></div></div>
      <div class="card"><div class="stat">Active</div><div class="val"><?=$stats['active']?></div></div>
      <div class="card"><div class="stat">Critical</div><div class="val"><?=$stats['critical']?></div></div>
      <div class="card"><div class="stat">Expired</div><div class="val"><?=$stats['expired']?></div></div>
      <div class="card"><div class="stat">Annual Revenue</div><div class="val">Rs <?=number_format($stats['revenue'], 0)?></div></div>
    </div>



    <div id="chartsRow" class="chart-grid no-print">
      <div class="chart-card">
        <div class="chart-head">
          <div>
            <h3>Expiry Timeline - Next 12 Months</h3>
            <div class="chart-meta">Renewals due by month with an animated line view.</div>
          </div>
          <span class="chart-pill">Overview</span>
        </div>
        <div class="chart-wrap"><canvas id="expiryChart"></canvas></div>
      </div>
      <div class="chart-card">
        <div class="chart-head">
          <div>
            <h3>Status Breakdown</h3>
            <div class="chart-meta">Active, warning, critical, and expired clients.</div>
          </div>
          <span class="chart-pill">Live</span>
        </div>
        <div class="chart-wrap"><canvas id="statusChart"></canvas></div>
      </div>
    </div>

    <div class="toolbar no-print">
      <input id="searchInput" placeholder="Search name, domain, email" oninput="filterTable()" style="max-width:360px">
      <select id="statusFilter" onchange="filterTable()" style="max-width:220px">
        <option value="all">All Status</option>
        <option value="good">Active</option>
        <option value="warning">Warning</option>
        <option value="critical">Critical</option>
        <option value="expired">Expired</option>
      </select>
      <button class="btn btn-green" onclick="openClientModal()">+ Add Client</button>
    </div>

    <div id="clientTable" class="client-grid">
      <?php foreach ($clients as $c): $min = clientMinDays($c); ?>
        <div class="client-card" data-name="<?=h(strtolower($c['name'] ?? ''))?>" data-domain="<?=h(strtolower($c['domain'] ?? ''))?>" data-email="<?=h(strtolower($c['email'] ?? ''))?>" data-status="<?=statusClass($min)?>">
          <div class="card-header">
            <div class="card-title">
              <h3><?=h($c['name'] ?? '')?></h3>
              <p><?=h($c['email'] ?? '')?></p>
            </div>
            <span class="badge <?=statusClass($min)?>"><?=statusLabel($min)?></span>
          </div>
          <div class="card-body">
            <div class="info-row">
              <div class="info-item">
                <label>Domain</label>
                <div class="value"><?=h($c['domain'] ?? '—')?></div>
                <div class="subtext"><?=!empty($c['domain_external']) ? h($c['domain_exp'] ?? '—') : 'Hidden'?></div>
              </div>
              <div class="info-item">
                <label>Server</label>
                <div class="value"><?=h($c['server'] ?? '—')?></div>
                <div class="subtext"><?=h($c['server_exp'] ?? '—')?></div>
              </div>
            </div>
            <div class="cost-box">
              <span class="cost-label">Annual Cost</span>
              <span class="cost-value">Rs <?=number_format(totalCost($c), 0)?></span>
            </div>
          </div>
          <div class="card-footer">
            <a class="btn btn-blue" href="?view=<?=h($c['id'])?>">View</a>
            <button class="btn btn-green" onclick='openClientModal(<?=json_encode($c)?>)'>Edit</button>
            <a class="btn btn-gray" href="?invoice=<?=h($c['id'])?>" target="_blank">Invoice</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
      </main>
    </div>

  <?php elseif ($page === 'detail' && $viewClient): ?>
    <?php
      $history = loadHistory();
      $ch = $history[$viewClient['id']] ?? [];
      $clientTasks = getClientTasks($viewClient['id']);
    ?>
    <div class="float-rail no-print" aria-label="Quick actions">
      <a class="rail-btn task" href="#tasks-anchor" title="Tasks">01</a>
      <a class="rail-btn help" href="#history-anchor" title="History">02</a>
      <a class="rail-btn event" href="?invoice=<?=h($viewClient['id'])?>" target="_blank" title="Invoice">03</a>
      <a class="rail-btn settings" href="<?=h($_SERVER['PHP_SELF'])?>" title="Back">04</a>
    </div>
    <div class="layout">
      <aside class="sidebar-card no-print">
        <div class="brand-card">
          <div class="brand-mark"><span class="brand-dot"></span><h2>NexAdmin</h2></div>
          <p>Client detail workspace for renewals, tasks, billing, and history.</p>
        </div>
        <div class="sidebar-title">Navigation</div>
        <a class="sidebar-link" href="#tasks-anchor"><span>Tasks & Projects</span><small>01</small></a>
        <a class="sidebar-link" href="#history-anchor"><span>History</span><small>02</small></a>
        <a class="sidebar-link" href="#renewals-anchor"><span>Renewals</span><small>03</small></a>
        <a class="sidebar-link" href="?invoice=<?=h($viewClient['id'])?>" target="_blank"><span>Print Invoice</span><small>04</small></a>
        <a class="sidebar-link" href="<?=h($_SERVER['PHP_SELF'])?>"><span>Back to Dashboard</span><small>05</small></a>
        <div class="sidebar-title" style="margin-top:14px">Client Stats</div>
        <span class="side-chip">Tasks: <?=count($clientTasks)?></span>
        <span class="side-chip">Renewal: Rs <?=number_format(totalCostWithTasks($viewClient), 0)?></span>
        <span class="side-chip">Status: <?=statusLabel(clientMinDays($viewClient))?></span>
      </aside>

      <main class="main-panel">
        <div class="topbar no-print">
          <div class="brand">
            <h1><?=h($viewClient['name'])?></h1>
            <p>Client detail, renewals, tasks, and history</p>
          </div>
          <label class="toolbar-search" style="display:flex;align-items:center;gap:10px;padding:0 14px;border-radius:999px;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.06);min-height:44px">
            <span style="color:#94a3b8;font-size:14px">⌕</span>
            <input id="globalSearch" placeholder="Search tasks, history, notes" oninput="filterTable()" style="border:none;background:transparent;padding:0;min-width:0;max-width:none">
          </label>
          <div style="display:flex;align-items:center;gap:18px;justify-content:flex-end;flex-wrap:wrap">
            <a href="?invoice=<?=h($viewClient['id'])?>" target="_blank" style="color:#cbd5e1;text-decoration:none;font-size:14px;font-weight:600">Invoice</a>
            <a href="#tasks-anchor" style="color:#cbd5e1;text-decoration:none;font-size:14px;font-weight:600">Tasks</a>
            <a class="btn btn-blue" href="<?=h($_SERVER['PHP_SELF'])?>">Back</a>
          </div>
        </div>

    <div class="panel no-print" id="renewals-anchor">
      <div class="grid2">
        <div>
          <h2 style="margin-top:0"><?=h($viewClient['name'])?></h2>
          <div class="muted"><?=h($viewClient['email'])?></div>
          <div class="muted"><?=h($viewClient['phone'] ?? '')?></div>
          <div style="margin-top:10px">Domain: <strong><?=h($viewClient['domain'])?></strong></div>
          <div>Server: <strong><?=h($viewClient['server'])?></strong></div>
        </div>
        <div>
          <div class="actions" style="justify-content:flex-end">
            <a class="btn btn-blue" href="?invoice=<?=h($viewClient['id'])?>" target="_blank">Print Invoice</a>
            <button class="btn btn-green" onclick="openTaskForm('<?=h($viewClient['id'])?>')">+ Add Task</button>
            <button class="btn btn-gray" onclick='openClientModal(<?=json_encode($viewClient)?>)'>Edit Client</button>
            <a class="btn btn-gray" href="<?=h($_SERVER['PHP_SELF'])?>">Back</a>
          </div>
          <form method="post" class="grid2" style="margin-top:12px">
            <input type="hidden" name="action" value="set_invoice_status">
            <input type="hidden" name="client_id" value="<?=h($viewClient['id'])?>">
            <button class="btn btn-green" name="status" value="paid" type="submit">Mark Paid</button>
            <button class="btn btn-red" name="status" value="pending" type="submit">Mark Pending</button>
          </form>
        </div>
      </div>
    </div>

    <div class="panel no-print">
      <h3 style="margin-top:0">Renewal Dates</h3>
      <div class="grid2">
        <?php foreach (['domain','email','server'] as $svc): ?>
          <form method="post" class="card" style="background:#0b1220">
            <input type="hidden" name="action" value="renew">
            <input type="hidden" name="client_id" value="<?=h($viewClient['id'])?>">
            <input type="hidden" name="service" value="<?=h($svc)?>">
            <div class="small" style="margin-bottom:8px"><?=ucfirst($svc)?> expiry</div>
            <input type="date" name="new_exp" value="<?=h($viewClient[$svc . '_exp'] ?? '')?>">
            <div style="height:8px"></div>
            <button class="btn btn-blue" type="submit">Update <?=ucfirst($svc)?></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="panel no-print" id="tasks-anchor">
      <div class="task-row"><h3 style="margin:0">Tasks & Projects</h3><button class="btn btn-green" onclick="openTaskForm('<?=h($viewClient['id'])?>')">+ Add Task</button></div>
      <?php if (!$clientTasks): ?>
        <p class="muted">No tasks yet.</p>
      <?php else: foreach ($clientTasks as $t): ?>
        <div class="task">
          <div class="task-row">
            <div>
              <h4><?=h($t['type'] ?? 'Task')?></h4>
              <div><?=h($t['description'] ?? '')?></div>
              <div class="muted">Completed: <?=h($t['completed'] ?: '—')?></div>
            </div>
            <div class="actions">
              <button class="btn btn-gray" onclick='openTaskForm(<?=json_encode($viewClient['id'])?>, <?=json_encode($t['id'])?>)'>Edit</button>
              <form method="post" onsubmit="return confirm('Delete this task?')" style="display:inline">
                <input type="hidden" name="action" value="delete_task">
                <input type="hidden" name="client_id" value="<?=h($viewClient['id'])?>">
                <input type="hidden" name="task_id" value="<?=h($t['id'])?>">
                <button class="btn btn-red" type="submit">Delete</button>
              </form>
            </div>
          </div>
          <form method="post" class="grid2" style="margin-top:12px;align-items:end">
            <input type="hidden" name="action" value="update_task">
            <input type="hidden" name="client_id" value="<?=h($viewClient['id'])?>">
            <input type="hidden" name="task_id" value="<?=h($t['id'])?>">
            <input type="hidden" name="task_desc" value="<?=h($t['description'] ?? '')?>">
            <input type="hidden" name="task_type" value="<?=h($t['type'] ?? '')?>">
            <input type="hidden" name="task_cost" value="<?=h($t['cost'] ?? 0)?>">
            <input type="hidden" name="task_notes" value="<?=h($t['notes'] ?? '')?>">
            <div>
              <div class="small">Progress</div>
              <input type="range" name="progress" min="0" max="100" value="<?=h($t['progress'] ?? 0)?>">
            </div>
            <div><button class="btn btn-blue" type="submit">Update Progress</button></div>
          </form>
          <div class="small" style="margin-top:8px">Cost: Rs <?=number_format($t['cost'] ?? 0, 2)?> | Status: <?=h(ucfirst($t['status'] ?? ''))?></div>
        </div>
      <?php endforeach; endif; ?>
      <?php if ($clientTasks && taskTotal($clientTasks) > 0): ?>
        <div class="task"><strong>Completed Tasks Total: Rs <?=number_format(taskTotal($clientTasks), 2)?></strong></div>
      <?php endif; ?>
    </div>

    <div class="panel no-print" id="history-anchor">
      <h3 style="margin-top:0">History</h3>
      <?php if (!$ch): ?><p class="muted">No history yet.</p><?php else: foreach ($ch as $e): ?>
        <div class="small" style="padding:6px 0;border-bottom:1px solid #243043"><?=h($e['date'])?> - <?=h($e['type'])?> - <?=h($e['note'])?></div>
      <?php endforeach; endif; ?>
      <form method="post" style="margin-top:12px" class="grid2 no-print">
        <input type="hidden" name="action" value="add_note">
        <input type="hidden" name="client_id" value="<?=h($viewClient['id'])?>">
        <select name="note_type">
          <option value="note">Note</option>
          <option value="renewal">Renewal</option>
          <option value="updated">Update</option>
          <option value="whatsapp">WhatsApp</option>
        </select>
        <div></div>
        <input class="full" type="text" name="note" placeholder="Add a note" style="grid-column:1/-1">
        <button class="btn btn-blue" type="submit">Add Note</button>
      </form>
    </div>
      </main>
    </div>
  <?php endif; ?>
</div>

<div class="modal" id="clientModal">
  <div class="dialog">
    <div class="dhead"><strong id="clientModalTitle">Add Client</strong><button class="btn btn-gray" onclick="closeClientModal()" type="button">Close</button></div>
    <form method="post">
      <div class="dbody">
        <input type="hidden" name="action" id="clientFormAction" value="add">
        <input type="hidden" name="id" id="clientId">
        <?php if ($page === 'detail'): ?><input type="hidden" name="from_detail" value="1"><?php endif; ?>
        <div class="fgrid">
          <div><label>Name</label><input name="name" id="f_name"></div>
          <div><label>Email</label><input name="email" id="f_email"></div>
          <div><label>Phone</label><input name="phone" id="f_phone"></div>
          <div><label>Domain</label><input name="domain" id="f_domain"></div>
          <div><label>Server</label><input name="server" id="f_server"></div>
          <div><label>Server Plan</label><input name="server_plan" id="f_server_plan"></div>
          <div><label>Server Expiry</label><input type="date" name="server_exp" id="f_server_exp"></div>
          <div><label>Server Cost</label><input type="number" step="0.01" name="server_cost" id="f_server_cost"></div>
          <div class="full"><label class="toggle-row"><input type="checkbox" name="domain_external" id="f_domain_external"><span>Domain External</span></label></div>
          <div class="full"><label class="toggle-row"><input type="checkbox" name="email_free" id="f_email_free"><span>Premium Email</span></label></div>
          <div class="full field-group" id="domainFieldGroup" style="display:none">
            <div class="fgrid">
              <div><label>Domain Expiry</label><input type="date" name="domain_exp" id="f_domain_exp"></div>
              <div><label>Domain Cost</label><input type="number" step="0.01" name="domain_cost" id="f_domain_cost"></div>
            </div>
          </div>
          <div class="full field-group" id="emailFieldGroup" style="display:none">
            <div class="fgrid">
              <div><label>Email Account</label><input name="client_email" id="f_client_email"></div>
              <div><label>Email Plan</label><input name="email_plan" id="f_email_plan"></div>
              <div><label>Email Expiry</label><input type="date" name="email_exp" id="f_email_exp"></div>
              <div><label>Email Cost</label><input type="number" step="0.01" name="email_cost" id="f_email_cost"></div>
            </div>
          </div>
          <div class="full"><label>Notes</label><textarea name="notes" id="f_notes" rows="4"></textarea></div>
        </div>
      </div>
      <div class="dfoot"><button type="button" class="btn btn-gray" onclick="closeClientModal()">Cancel</button><button class="btn btn-blue" type="submit">Save Client</button></div>
    </form>
  </div>
</div>

<div class="modal" id="taskModal">
  <div class="dialog">
    <div class="dhead"><strong id="taskModalTitle">Add Task</strong><button class="btn btn-gray" onclick="closeTaskModal()" type="button">Close</button></div>
    <form method="post">
      <div class="dbody">
        <input type="hidden" name="action" id="taskFormAction" value="add_task">
        <input type="hidden" name="client_id" id="taskClientId">
        <input type="hidden" name="task_id" id="taskId">
        <div class="fgrid">
          <div>
            <label>Task Type</label>
            <select name="task_type" id="taskType">
              <?php foreach (TASK_TYPES as $type): ?><option value="<?=h($type)?>"><?=h($type)?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <label>Cost (Rs)</label>
            <input type="number" step="0.01" name="task_cost" id="taskCost">
          </div>
          <div class="full">
            <label>Description</label>
            <input name="task_desc" id="taskDesc">
          </div>
          <div>
            <label>Progress</label>
            <input type="range" min="0" max="100" value="0" name="progress" id="taskProgress">
          </div>
          <div>
            <label>Progress Value</label>
            <input type="text" id="taskProgressValue" value="0%" readonly>
          </div>
          <div class="full">
            <label>Notes</label>
            <textarea name="task_notes" id="taskNotes" rows="4"></textarea>
          </div>
        </div>
      </div>
      <div class="dfoot"><button type="button" class="btn btn-gray" onclick="closeTaskModal()">Cancel</button><button class="btn btn-blue" type="submit">Save Task</button></div>
    </form>
  </div>
</div>

<script id="app-state" type="application/json"><?=json_encode([
  'page' => $page,
  'expiryChartLabels' => array_keys($chartData),
  'expiryChartValues' => array_values($chartData),
  'statusChartLabels' => array_keys($statusBuckets),
  'statusChartValues' => array_values($statusBuckets),
  'taskLookup' => isset($clientTasks) ? array_column($clientTasks, null, 'id') : new stdClass(),
], JSON_UNESCAPED_SLASHES)?></script>
</body>
</html>
