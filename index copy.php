<?php
session_start();

define('ADMIN_USER', 'admin');
define('ADMIN_PASS', password_hash('admin123', PASSWORD_DEFAULT));
define('DB_FILE', __DIR__ . '/data/clients.json');
define('HISTORY_FILE', __DIR__ . '/data/history.json');
define('TASKS_FILE', __DIR__ . '/data/tasks.json');
define('TASK_TYPES', [
    'Development',
    'Maintenance',
    'Support',
    'Consulting',
    'Bug Fix',
    'Custom',
]);

function loadData(): array {
    if (!file_exists(DB_FILE)) return [];
    return json_decode(file_get_contents(DB_FILE), true) ?? [];
}
function saveData(array $data): void {
    if (!is_dir(dirname(DB_FILE))) mkdir(dirname(DB_FILE), 0775, true);
    file_put_contents(DB_FILE, json_encode($data, JSON_PRETTY_PRINT));
}
function loadHistory(): array {
    if (!file_exists(HISTORY_FILE)) return [];
    return json_decode(file_get_contents(HISTORY_FILE), true) ?? [];
}
function saveHistory(array $data): void {
    if (!is_dir(dirname(HISTORY_FILE))) mkdir(dirname(HISTORY_FILE), 0775, true);
    file_put_contents(HISTORY_FILE, json_encode($data, JSON_PRETTY_PRINT));
}
function addHistory(string $cid, string $type, string $note): void {
    $history = loadHistory();
    if (!isset($history[$cid])) $history[$cid] = [];
    array_unshift($history[$cid], [
        'id' => uniqid(),
        'date' => date('Y-m-d H:i:s'),
        'type' => $type,
        'note' => $note,
        'user' => 'Admin',
    ]);
    $history[$cid] = array_slice($history[$cid], 0, 100);
    saveHistory($history);
}
function loadTasks(): array {
    if (!file_exists(TASKS_FILE)) return [];
    return json_decode(file_get_contents(TASKS_FILE), true) ?? [];
}
function saveTasks(array $data): void {
    if (!is_dir(dirname(TASKS_FILE))) mkdir(dirname(TASKS_FILE), 0775, true);
    file_put_contents(TASKS_FILE, json_encode($data, JSON_PRETTY_PRINT));
}
function getClientTasks(string $cid): array {
    return array_values(array_filter(loadTasks(), fn($t) => ($t['client_id'] ?? '') === $cid));
}
function genId(string $p): string {
    return $p . strtoupper(substr(md5(uniqid('', true)), 0, 8));
}
function daysUntil(string $date): int {
    if (!$date) return 9999;
    return (int)ceil((strtotime($date) - time()) / 86400);
}
function statusClass(int $d): string {
    if ($d < 0) return 'expired';
    if ($d <= 14) return 'critical';
    if ($d <= 30) return 'warning';
    return 'good';
}
function statusLabel(int $d): string {
    if ($d < 0) return 'Expired';
    if ($d <= 14) return 'Critical';
    if ($d <= 30) return 'Warning';
    return 'Active';
}
function clientMinDays(array $c): int {
  $vals = [daysUntil($c['server_exp'] ?? '')];
    if (!empty($c['domain_external']) && !empty($c['domain_exp'])) $vals[] = daysUntil($c['domain_exp']);
    if (!empty($c['email_free']) && !empty($c['email_exp'])) $vals[] = daysUntil($c['email_exp']);
  return min($vals);
}
function totalCost(array $c): float {
    return floatval($c['domain_cost'] ?? 0) + floatval($c['email_cost'] ?? 0) + floatval($c['server_cost'] ?? 0);
}
function getTaskStatus(int $progress): string {
    return $progress >= 100 ? 'completed' : ($progress > 0 ? 'in-progress' : 'pending');
}
function taskTotal(array $tasks): float {
    return array_sum(array_map(fn($t) => floatval($t['cost'] ?? 0), array_filter($tasks, fn($t) => ($t['status'] ?? '') === 'completed')));
}
function totalCostWithTasks(array $c): float {
    return totalCost($c) + taskTotal(getClientTasks($c['id']));
}
function buildClientFields(array $post, array $base = []): array {
  $domainExternal = isset($post['domain_external']) ? 1 : 0;
  $emailFree = isset($post['email_free']) ? 1 : 0;
  return array_merge($base, [
        'name' => trim($post['name'] ?? ''),
        'email' => trim($post['email'] ?? ''),
        'phone' => trim($post['phone'] ?? ''),
        'domain' => trim($post['domain'] ?? ''),
        'domain_external' => $domainExternal,
        'domain_exp' => $domainExternal ? trim($post['domain_exp'] ?? '') : '',
        'domain_cost' => $domainExternal ? floatval($post['domain_cost'] ?? 0) : 0,
        'email_free' => $emailFree,
        'client_email' => $emailFree ? trim($post['client_email'] ?? '') : '',
        'email_exp' => $emailFree ? trim($post['email_exp'] ?? '') : '',
        'email_plan' => $emailFree ? trim($post['email_plan'] ?? '') : '',
        'email_cost' => $emailFree ? floatval($post['email_cost'] ?? 0) : 0,
        'server' => trim($post['server'] ?? ''),
        'server_exp' => trim($post['server_exp'] ?? ''),
        'server_plan' => trim($post['server_plan'] ?? ''),
        'server_cost' => floatval($post['server_cost'] ?? 0),
        'notes' => trim($post['notes'] ?? ''),
    ]);
}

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

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

if (!$isAuth):
?><!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>NexAdmin Login</title>
<style>
*{box-sizing:border-box}
body{
  margin:0;
  min-height:100vh;
  display:grid;
  place-items:center;
  padding:24px;
  color:#ecf2ff;
  font-family:"Segoe UI Variable","Segoe UI",system-ui,sans-serif;
  background:
    radial-gradient(circle at 20% 20%, rgba(99,102,241,.32), transparent 26%),
    radial-gradient(circle at 80% 0%, rgba(20,184,166,.20), transparent 24%),
    radial-gradient(circle at 50% 100%, rgba(245,158,11,.14), transparent 26%),
    linear-gradient(160deg,#040816 0%,#081122 48%,#050b15 100%);
}
body::before{
  content:"";
  position:fixed;
  inset:0;
  pointer-events:none;
  background-image:
    linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
  background-size:64px 64px;
  mask-image:linear-gradient(180deg, rgba(0,0,0,.42), transparent 88%);
}
.card{
  width:min(440px,92vw);
  position:relative;
  overflow:hidden;
  border-radius:28px;
  padding:30px;
  background:linear-gradient(180deg, rgba(13,18,35,.88), rgba(8,12,24,.92));
  border:1px solid rgba(148,163,184,.14);
  box-shadow:0 30px 90px rgba(0,0,0,.45);
  backdrop-filter:blur(24px);
}
.card::before{
  content:"";
  position:absolute;
  inset:0;
  background:linear-gradient(135deg, rgba(99,102,241,.18), transparent 26%, transparent 74%, rgba(20,184,166,.16));
  pointer-events:none;
}
h1{
  margin:0 0 10px;
  font-size:38px;
  line-height:1;
  letter-spacing:-0.06em;
}
p{position:relative;z-index:1}
input,button{
  position:relative;
  z-index:1;
  width:100%;
  padding:13px 15px;
  border-radius:14px;
  border:1px solid rgba(255,255,255,.09);
  background:rgba(255,255,255,.04);
  color:#ecf2ff;
  font:inherit;
}
input:focus{
  outline:none;
  border-color:rgba(99,102,241,.5);
  box-shadow:0 0 0 4px rgba(99,102,241,.16);
}
button{
  margin-top:12px;
  border:none;
  font-weight:800;
  cursor:pointer;
  background:linear-gradient(135deg,#7c3aed 0%, #2563eb 55%, #06b6d4 100%);
  box-shadow:0 16px 32px rgba(37,99,235,.28);
}
button:hover{filter:brightness(1.04);transform:translateY(-1px)}
.err{
  position:relative;
  z-index:1;
  color:#fecaca;
  margin:10px 0;
  padding:10px 12px;
  border-radius:12px;
  background:rgba(239,68,68,.12);
  border:1px solid rgba(239,68,68,.22);
}
</style></head><body>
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
<style>
*{box-sizing:border-box}
body{
  margin:0;
  padding:28px;
  color:#0f172a;
  font-family:"Segoe UI Variable","Segoe UI",system-ui,sans-serif;
  background:
    radial-gradient(circle at top left, rgba(14,165,233,.18), transparent 28%),
    radial-gradient(circle at bottom right, rgba(16,185,129,.12), transparent 24%),
    linear-gradient(180deg,#edf2f7 0%, #f7fafc 100%);
}
.shell{
  max-width:1120px;
  margin:0 auto;
  overflow:hidden;
  border-radius:28px;
  background:rgba(255,255,255,.84);
  border:1px solid rgba(148,163,184,.24);
  box-shadow:0 28px 70px rgba(15,23,42,.14);
  backdrop-filter:blur(18px);
}
.top{height:8px;background:linear-gradient(90deg,#0f766e,#22c55e 45%,#38bdf8 100%)}
.head{
  display:flex;
  justify-content:space-between;
  gap:20px;
  padding:30px;
  border-bottom:1px solid rgba(148,163,184,.18);
}
.meta{text-align:right}
.meta strong{display:block;font-size:22px;letter-spacing:.08em}
.badge{
  display:inline-flex;
  align-items:center;
  padding:8px 14px;
  border-radius:999px;
  border:1px solid rgba(15,118,110,.18);
  background:rgba(236,253,245,.94);
  color:#0f766e;
  font-weight:800;
  margin-left:8px;
}
.body{padding:30px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px}
.box{
  background:linear-gradient(180deg, rgba(248,250,252,.96), rgba(241,245,249,.92));
  border:1px solid rgba(148,163,184,.18);
  border-radius:18px;
  padding:18px;
}
table{
  width:100%;
  border-collapse:collapse;
  border:1px solid rgba(148,163,184,.2);
  border-radius:16px;
  overflow:hidden;
  box-shadow:0 12px 24px rgba(15,23,42,.06);
}
th,td{padding:14px;border-bottom:1px solid rgba(226,232,240,.92);text-align:left;vertical-align:top}
th{
  background:linear-gradient(135deg,#0f172a,#0f2a43);
  color:#fff;
  font-size:12px;
  letter-spacing:.08em;
  text-transform:uppercase;
}
.amt{text-align:right;white-space:nowrap;font-weight:800}
.total td{background:#ecfdf5;font-weight:800}
.notice{
  margin-top:16px;
  background:linear-gradient(180deg,#f8fafc,#eef2f7);
  border:1px solid rgba(148,163,184,.22);
  border-radius:16px;
  padding:14px;
}
.btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;padding:0 30px 30px}
button,a.btn{
  padding:12px 18px;
  border-radius:14px;
  border:none;
  background:linear-gradient(135deg,#10b981,#059669);
  color:#fff;
  text-decoration:none;
  font-weight:800;
  cursor:pointer;
  box-shadow:0 14px 28px rgba(16,185,129,.24);
}
a.gray{
  background:#e2e8f0;
  color:#0f172a;
  box-shadow:none;
}
@media print{body{padding:0;background:#fff}.btns{display:none}.shell{border:none;border-radius:0;box-shadow:none}.head{padding:20px}.body{padding:20px}}
</style></head><body>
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
<style>
*{box-sizing:border-box}
:root{
  --bg-0:#050816;
  --bg-1:#08111f;
  --surface:rgba(12,18,35,.82);
  --surface-strong:rgba(10,15,28,.92);
  --line:rgba(148,163,184,.14);
  --line-strong:rgba(99,102,241,.20);
  --text:#e7eefc;
  --muted:#9aa8c4;
  --accent:#6366f1;
  --accent-2:#22c55e;
  --accent-3:#06b6d4;
  --warning:#f59e0b;
  --critical:#fb7185;
  --shadow:0 24px 70px rgba(0,0,0,.36);
}
body{
  margin:0;
  min-height:100vh;
  color:var(--text);
  font-family:"Segoe UI Variable","Segoe UI",system-ui,sans-serif;
  background:
    radial-gradient(circle at 10% 10%, rgba(99,102,241,.22), transparent 24%),
    radial-gradient(circle at 88% 0%, rgba(6,182,212,.16), transparent 22%),
    radial-gradient(circle at 50% 100%, rgba(245,158,11,.10), transparent 26%),
    linear-gradient(160deg,var(--bg-0) 0%, #09111f 52%, #050912 100%);
}
body::before,
body::after{
  content:"";
  position:fixed;
  inset:0;
  pointer-events:none;
  z-index:0;
}
body::before{
  background-image:
    linear-gradient(rgba(255,255,255,.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255,255,255,.03) 1px, transparent 1px);
  background-size:72px 72px;
  mask-image:linear-gradient(180deg, rgba(0,0,0,.34), transparent 90%);
}
body::after{
  background:
    radial-gradient(circle at 20% 20%, rgba(99,102,241,.18), transparent 18%),
    radial-gradient(circle at 80% 80%, rgba(34,197,94,.10), transparent 20%);
  filter:blur(24px);
  opacity:.9;
}
a{color:inherit}
.wrap{
  position:relative;
  z-index:1;
  max-width:1560px;
  margin:0 auto;
  padding:28px;
}
.topbar{
  display:grid;
  grid-template-columns:minmax(0,1fr) minmax(320px,460px) auto;
  align-items:center;
  gap:18px;
  padding:18px 22px;
  margin-bottom:22px;
  border-radius:28px;
  background:linear-gradient(135deg, rgba(10,15,28,.84), rgba(15,23,42,.74));
  border:1px solid rgba(148,163,184,.13);
  box-shadow:var(--shadow);
  backdrop-filter:blur(20px);
}
.brand h1{
  margin:0;
  font-size:28px;
  line-height:1;
  letter-spacing:-.06em;
  font-weight:800;
}
.brand p{
  margin:8px 0 0;
  color:var(--muted);
  font-size:13px;
}
.brand-mark{display:flex;align-items:center;gap:10px}
.brand-dot{
  width:14px;
  height:14px;
  border-radius:50%;
  background:linear-gradient(135deg,#22c55e,#38bdf8 55%,#6366f1);
  box-shadow:0 0 18px rgba(99,102,241,.45);
}
.btn{
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:8px;
  padding:10px 16px;
  border-radius:999px;
  text-decoration:none;
  border:none;
  cursor:pointer;
  font-weight:800;
  letter-spacing:.01em;
  transition:transform .18s ease, box-shadow .18s ease, filter .18s ease;
}
.btn:hover{transform:translateY(-2px);filter:brightness(1.05)}
.btn:focus-visible{outline:3px solid rgba(99,102,241,.35);outline-offset:2px}
.btn-green{background:linear-gradient(135deg,#12b981,#059669);color:#fff;box-shadow:0 14px 30px rgba(16,185,129,.22)}
.btn-blue{background:linear-gradient(135deg,#4f46e5,#2563eb);color:#fff;box-shadow:0 14px 30px rgba(59,130,246,.22)}
.btn-gray{background:rgba(255,255,255,.05);color:#d9e3f4;border:1px solid rgba(255,255,255,.08)}
.btn-red{background:linear-gradient(135deg,#ef4444,#dc2626);color:#fff;box-shadow:0 14px 30px rgba(239,68,68,.22)}
.layout{display:grid;grid-template-columns:300px 1fr;gap:22px}
.sidebar-card{
  position:sticky;
  top:24px;
  overflow:hidden;
  border-radius:28px;
  padding:22px;
  background:linear-gradient(180deg, rgba(8,12,24,.94), rgba(11,17,31,.86));
  border:1px solid rgba(148,163,184,.12);
  box-shadow:var(--shadow);
  backdrop-filter:blur(20px);
}
.sidebar-card::before{
  content:"";
  position:absolute;
  inset:0 0 auto 0;
  height:4px;
  background:linear-gradient(90deg,#6366f1,#06b6d4,#22c55e,#f59e0b);
}
.sidebar-card::after{
  content:"";
  position:absolute;
  inset:auto -60px -60px auto;
  width:160px;
  height:160px;
  background:radial-gradient(circle, rgba(99,102,241,.22), transparent 68%);
  pointer-events:none;
}
.brand-card{
  position:relative;
  padding:0 0 18px;
  margin-bottom:18px;
  border-bottom:1px solid rgba(255,255,255,.08);
}
.brand-card h2{margin:0;font-size:24px;line-height:1;letter-spacing:-.05em;font-weight:800}
.brand-card p{color:var(--muted);margin:10px 0 0;font-size:13px;line-height:1.55}
.sidebar-title{
  font-size:11px;
  text-transform:uppercase;
  letter-spacing:.18em;
  color:#91a0ba;
  margin:16px 0 10px;
  font-weight:700;
}
.sidebar-link{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:10px;
  padding:12px 14px;
  border-radius:14px;
  text-decoration:none;
  color:#d2dbec;
  border:1px solid transparent;
  background:rgba(255,255,255,.02);
  transition:transform .18s ease, border-color .18s ease, background .18s ease;
  margin-bottom:8px;
}
.sidebar-link:hover,.sidebar-link.active{
  background:linear-gradient(135deg,rgba(99,102,241,.16),rgba(6,182,212,.08));
  border-color:rgba(99,102,241,.26);
  color:#fff;
  transform:translateX(4px);
}
.side-chip{
  display:inline-flex;
  align-items:center;
  gap:6px;
  font-size:12px;
  color:#d2dbec;
  background:linear-gradient(135deg,rgba(99,102,241,.10),rgba(6,182,212,.06));
  padding:8px 12px;
  border-radius:999px;
  border:1px solid rgba(99,102,241,.18);
  margin:6px 6px 6px 0;
}
.main-panel{min-width:0}
.stats{
  display:grid;
  grid-template-columns:repeat(5,minmax(0,1fr));
  gap:16px;
  margin-bottom:8px;
}
.card{
  position:relative;
  overflow:hidden;
  border-radius:24px;
  padding:18px;
  background:linear-gradient(180deg, rgba(255,255,255,.05), rgba(255,255,255,.025));
  border:1px solid rgba(255,255,255,.08);
  box-shadow:0 18px 40px rgba(0,0,0,.24);
  transition:transform .2s ease, border-color .2s ease, box-shadow .2s ease;
  animation:fadeUp .7s ease both;
}
.card::before{
  content:"";
  position:absolute;
  inset:0 auto 0 0;
  width:4px;
  background:linear-gradient(180deg, rgba(99,102,241,.95), rgba(6,182,212,.95));
  opacity:.9;
}
.card:nth-child(1){background:linear-gradient(180deg,rgba(99,102,241,.16),rgba(255,255,255,.02))}
.card:nth-child(2){background:linear-gradient(180deg,rgba(59,130,246,.16),rgba(255,255,255,.02))}
.card:nth-child(3){background:linear-gradient(180deg,rgba(245,158,11,.16),rgba(255,255,255,.02))}
.card:nth-child(4){background:linear-gradient(180deg,rgba(16,185,129,.16),rgba(255,255,255,.02))}
.card:nth-child(5){background:linear-gradient(180deg,rgba(239,68,68,.16),rgba(255,255,255,.02))}
.card:hover{transform:translateY(-4px);border-color:rgba(148,163,184,.18);box-shadow:0 24px 48px rgba(0,0,0,.3)}
.stat{
  font-size:11px;
  color:#afbad3;
  text-transform:uppercase;
  letter-spacing:.14em;
  font-weight:700;
}
.val{
  font-size:30px;
  font-weight:800;
  margin-top:12px;
  color:#fff;
  letter-spacing:-.06em;
}
.hero-banner{
  position:relative;
  overflow:hidden;
  margin-top:20px;
  padding:24px 24px 22px;
  border-radius:28px;
  background:
    linear-gradient(135deg, rgba(99,102,241,.18), rgba(6,182,212,.10) 48%, rgba(34,197,94,.10)),
    linear-gradient(180deg, rgba(14,21,38,.88), rgba(10,15,27,.82));
  border:1px solid rgba(99,102,241,.18);
  box-shadow:0 24px 60px rgba(0,0,0,.26);
  animation:fadeUp .7s ease both;
}
.hero-banner::before{
  content:"";
  position:absolute;
  inset:0;
  background:
    radial-gradient(circle at top right, rgba(255,255,255,.12), transparent 20%),
    radial-gradient(circle at bottom left, rgba(245,158,11,.12), transparent 24%);
  pointer-events:none;
}
.hero-banner h3{
  position:relative;
  margin:0;
  font-size:32px;
  line-height:1;
  letter-spacing:-.06em;
  font-weight:800;
}
.hero-banner p{
  position:relative;
  margin:10px 0 0;
  max-width:780px;
  color:#d0daec;
  font-size:14px;
  line-height:1.7;
}
.chart-grid{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr);gap:16px;margin-top:20px}
.chart-card{
  position:relative;
  overflow:hidden;
  background:linear-gradient(180deg, rgba(12,18,35,.88), rgba(9,13,25,.86));
  border:1px solid rgba(99,102,241,.14);
  border-radius:26px;
  padding:18px;
  box-shadow:0 18px 40px rgba(0,0,0,.24);
  animation:fadeUp .7s ease both;
}
.chart-card::before{
  content:"";
  position:absolute;
  inset:0 auto 0 0;
  width:1px;
  background:linear-gradient(180deg, transparent, rgba(99,102,241,.35), transparent);
}
.chart-card h3{margin:0;font-size:18px;line-height:1.1;font-weight:800;color:#fff;letter-spacing:-.04em}
.chart-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.chart-meta{color:var(--muted);font-size:12px;margin-top:6px;line-height:1.5}
.chart-pill{
  display:inline-flex;
  align-items:center;
  gap:8px;
  padding:8px 12px;
  border-radius:999px;
  border:1px solid rgba(99,102,241,.22);
  background:rgba(99,102,241,.08);
  color:#dce5f6;
  font-size:12px;
  font-weight:700;
}
.chart-wrap{
  position:relative;
  height:320px;
  width:100%;
  margin-top:8px;
  border-radius:18px;
  overflow:hidden;
  background:
    linear-gradient(180deg, rgba(255,255,255,.03), rgba(255,255,255,.01)),
    radial-gradient(circle at top, rgba(99,102,241,.10), transparent 38%);
}
.chart-wrap canvas{display:block;width:100%;height:100%}
.toolbar{
  display:flex;
  align-items:center;
  gap:12px;
  flex-wrap:wrap;
  margin-top:18px;
  padding:16px 18px;
  border-radius:24px;
  background:linear-gradient(135deg, rgba(10,15,28,.82), rgba(12,18,35,.78));
  border:1px solid rgba(99,102,241,.12);
  box-shadow:0 18px 40px rgba(0,0,0,.22);
}
.toolbar input,.toolbar select{max-width:none}
.float-rail{
  position:fixed;
  right:18px;
  top:128px;
  display:flex;
  flex-direction:column;
  gap:12px;
  z-index:8;
}
.rail-btn{
  width:46px;
  height:46px;
  border-radius:50%;
  display:grid;
  place-items:center;
  text-decoration:none;
  font-size:18px;
  font-weight:900;
  color:#fff;
  border:1px solid rgba(255,255,255,.12);
  background:linear-gradient(180deg,rgba(59,130,246,.95),rgba(37,99,235,.88));
  box-shadow:0 16px 28px rgba(37,99,235,.26);
  transition:transform .2s ease, box-shadow .2s ease, filter .2s ease;
}
.rail-btn:hover{transform:translateY(-4px) scale(1.03);filter:brightness(1.06)}
.rail-btn.task{background:linear-gradient(180deg,rgba(245,158,11,.95),rgba(217,119,6,.9))}
.rail-btn.help{background:linear-gradient(180deg,rgba(236,72,153,.95),rgba(190,24,93,.9))}
.rail-btn.event{background:linear-gradient(180deg,rgba(14,165,233,.95),rgba(2,132,199,.9))}
.rail-btn.settings{background:linear-gradient(180deg,rgba(148,163,184,.95),rgba(71,85,105,.9))}
input:not([type="checkbox"]):not([type="radio"]),select,textarea{
  width:100%;
  padding:11px 14px;
  border-radius:14px;
  border:1px solid rgba(255,255,255,.08);
  background:rgba(255,255,255,.04);
  color:#ecf2ff;
  font:inherit;
  color-scheme: dark;
  transition:transform .18s ease, border-color .18s ease, background .18s ease, box-shadow .18s ease;
}
select option{
  background:#0b1220;
  color:#ecf2ff;
}
select option:checked,
select option:hover{
  background:#1d4ed8;
  color:#fff;
}
input[type="checkbox"]{
  width:auto;
  padding:0;
  margin:0;
  accent-color:#4f46e5;
}
input::placeholder,textarea::placeholder{color:#90a0bc}
input:focus,select:focus,textarea:focus{
  border-color:rgba(99,102,241,.46);
  background:rgba(99,102,241,.08);
  outline:none;
  box-shadow:0 0 0 4px rgba(99,102,241,.12);
}
table{
  width:100%;
  border-collapse:collapse;
  background:transparent;
  border:1px solid rgba(255,255,255,.03);
  border-radius:12px;
  overflow:hidden;
}
th,td{padding:13px 15px;border-bottom:1px solid rgba(255,255,255,.04);vertical-align:top}
th{
  background:linear-gradient(135deg,rgba(15,23,42,.95),rgba(10,18,35,.95));
  color:#aab8d2;
  padding:15px;
  text-align:left;
  font-size:11px;
  text-transform:uppercase;
  letter-spacing:.1em;
  font-weight:800;
}
tbody tr{transition:background .16s ease}
tbody tr:hover{background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(6,182,212,.04))}
.good{color:#34d399;font-weight:800}
.warning{color:#f59e0b;font-weight:800}
.critical{color:#fb7185;font-weight:800}
.expired{color:#fb7185;font-weight:800}
.badge{
  padding:7px 12px;
  border-radius:999px;
  border:1px solid rgba(255,255,255,.08);
  display:inline-block;
  font-size:12px;
  background:rgba(99,102,241,.1);
  color:#fff;
  font-weight:700;
}
.panel{
  background:linear-gradient(180deg, rgba(12,18,35,.82), rgba(9,13,25,.82));
  border:1px solid rgba(99,102,241,.14);
  border-radius:24px;
  padding:18px;
  margin-top:18px;
  box-shadow:0 18px 40px rgba(0,0,0,.24);
  animation:fadeUp .7s ease both;
}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.modal{
  display:none;
  position:fixed;
  inset:0;
  background:rgba(2,6,23,.68);
  padding:20px;
  overflow:auto;
  backdrop-filter:blur(6px);
  z-index:40;
}
.modal.open{display:block}
.dialog{
  max-width:900px;
  margin:40px auto;
  background:linear-gradient(135deg,rgba(12,18,35,.96),rgba(10,15,30,.96));
  border-radius:24px;
  overflow:hidden;
  box-shadow:0 30px 80px rgba(0,0,0,.6);
  border:1px solid rgba(99,102,241,.16);
}
.dhead,.dfoot{
  padding:16px 20px;
  border-bottom:1px solid rgba(255,255,255,.04);
  display:flex;
  justify-content:space-between;
  align-items:center;
}
.dbody{padding:20px}
.fgrid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.full{grid-column:1/-1}
.toggle-row{
  display:flex;
  align-items:center;
  gap:10px;
  min-height:44px;
  padding:2px 2px 0;
  color:#ecf2ff;
  font-weight:700;
}
.toggle-row span{line-height:1.2}
.field-group{margin-top:2px}
.task{
  border:1px solid rgba(99,102,241,.18);
  border-radius:18px;
  padding:16px;
  margin-bottom:12px;
  background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(6,182,212,.04));
  transition:transform .18s ease, border-color .18s ease, background .18s ease;
}
.task:hover{transform:translateY(-2px);border-color:rgba(99,102,241,.32);background:linear-gradient(135deg,rgba(99,102,241,.12),rgba(6,182,212,.06))}
.task h4{margin:0 0 6px;color:#fff;font-weight:800}
.muted{color:var(--muted)}
.task-row{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center}
.client-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(352px,1fr));gap:18px;margin-top:20px}
.client-card{
  position:relative;
  overflow:hidden;
  background:linear-gradient(180deg,rgba(99,102,241,.10),rgba(6,182,212,.04));
  border:1px solid rgba(99,102,241,.18);
  border-radius:22px;
  box-shadow:0 18px 40px rgba(99,102,241,.10);
  transition:transform .25s cubic-bezier(.2,.8,.2,1), border-color .25s ease, box-shadow .25s ease;
  display:flex;
  flex-direction:column;
}
.client-card::before{
  content:"";
  position:absolute;
  inset:0;
  background:linear-gradient(135deg, rgba(255,255,255,.06), transparent 26%, transparent 74%, rgba(255,255,255,.04));
  opacity:0;
  transition:opacity .25s ease;
  pointer-events:none;
}
.client-card:hover{
  transform:translateY(-8px);
  border-color:rgba(99,102,241,.34);
  box-shadow:0 28px 60px rgba(99,102,241,.20);
}
.client-card:hover::before{opacity:1}
.card-header{
  padding:18px 18px 16px;
  border-bottom:1px solid rgba(99,102,241,.16);
  display:flex;
  justify-content:space-between;
  align-items:flex-start;
  gap:12px;
}
.card-title h3{margin:0;font-size:17px;font-weight:800;color:#fff;letter-spacing:-.03em}
.card-title p{margin:5px 0 0;font-size:12px;color:#b0b8d4}
.card-body{padding:16px 18px;flex:1}
.info-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px}
.info-item{display:flex;flex-direction:column}
.info-item label{
  font-size:11px;
  text-transform:uppercase;
  letter-spacing:.08em;
  color:#94a3b8;
  margin-bottom:4px;
  font-weight:800;
}
.info-item .value{font-size:14px;font-weight:800;color:#ecf2ff}
.info-item .subtext{font-size:12px;color:#9aa6bd;margin-top:2px}
.cost-box{
  background:linear-gradient(135deg,rgba(16,185,129,.14),rgba(59,130,246,.10));
  border:1px solid rgba(16,185,129,.24);
  border-radius:14px;
  padding:14px;
  display:flex;
  justify-content:space-between;
  align-items:center;
}
.cost-label{
  font-size:12px;
  color:#9aa6bd;
  text-transform:uppercase;
  letter-spacing:.08em;
  font-weight:800;
}
.cost-value{font-size:18px;font-weight:800;color:#fff}
.card-footer{
  padding:14px 18px 18px;
  border-top:1px solid rgba(99,102,241,.16);
  display:flex;
  gap:8px;
  flex-wrap:wrap;
}
.card-footer .btn{flex:1;min-width:70px;font-size:13px;padding:9px 10px}
@keyframes fadeUp{from{opacity:0;transform:translateY(18px) scale(.985)}to{opacity:1;transform:translateY(0) scale(1)}}
@keyframes pulseGlow{0%,100%{box-shadow:0 0 0 0 rgba(59,130,246,.2)}50%{box-shadow:0 0 0 14px rgba(59,130,246,0)}}
.card:nth-child(1),.card:nth-child(2),.card:nth-child(3),.card:nth-child(4),.card:nth-child(5){animation:fadeUp .7s ease both}
.card:nth-child(1){animation-delay:.02s}.card:nth-child(2){animation-delay:.08s}.card:nth-child(3){animation-delay:.14s}.card:nth-child(4){animation-delay:.20s}.card:nth-child(5){animation-delay:.26s}
.hero-banner,.chart-card,.client-card,.sidebar-card{animation:fadeUp .7s ease both}
.chart-card:nth-child(1){animation-delay:.16s}.chart-card:nth-child(2){animation-delay:.24s}
.chart-card:hover,.client-card:hover{transform:translateY(-8px)}
canvas{image-rendering:auto}
@media (max-width:1100px){
  .layout{grid-template-columns:1fr}
  .stats{grid-template-columns:repeat(2,minmax(0,1fr))}
  .topbar{grid-template-columns:1fr;justify-items:stretch}
  .sidebar-card{position:relative;top:auto}
  .float-rail{display:none}
}
@media (max-width:900px){
  .chart-grid,.grid2{grid-template-columns:1fr}
  .client-grid{grid-template-columns:repeat(auto-fill,minmax(280px,1fr))}
  .info-row{grid-template-columns:1fr}
}
@media (max-width:600px){
  .wrap{padding:16px}
  .stats{grid-template-columns:1fr}
  .client-grid{grid-template-columns:1fr}
  .card-footer .btn{flex:0 1 auto;min-width:60px}
  .hero-banner h3{font-size:26px}
}
@media print{.no-print{display:none}body{background:#fff;color:#111}}
</style>
</head>
<body>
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

    <script>window.taskLookup = <?=json_encode(array_column($clientTasks, null, 'id'), JSON_UNESCAPED_SLASHES)?>;</script>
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

<script>
function filterTable() {
  const q = (document.getElementById('globalSearch')?.value || document.getElementById('searchInput')?.value || '').toLowerCase();
  const topSearch = document.getElementById('globalSearch');
  const toolbarSearch = document.getElementById('searchInput');
  if (topSearch && toolbarSearch && topSearch !== toolbarSearch) toolbarSearch.value = topSearch.value;
  if (topSearch && toolbarSearch && topSearch !== toolbarSearch && document.activeElement !== toolbarSearch) topSearch.value = toolbarSearch.value;
  const s = document.getElementById('statusFilter')?.value || 'all';
  document.querySelectorAll('#clientTable .client-card').forEach(r => {
    const mq = !q || ['name', 'domain', 'email'].some(k => (r.dataset[k] || '').includes(q));
    const ms = s === 'all' || r.dataset.status === s;
    r.style.display = mq && ms ? '' : 'none';
  });
}
<?php if ($page === 'dashboard'): ?>
const expiryChartLabels = <?=json_encode(array_keys($chartData), JSON_UNESCAPED_SLASHES)?>;
const expiryChartValues = <?=json_encode(array_values($chartData), JSON_UNESCAPED_SLASHES)?>;
const statusChartLabels = <?=json_encode(array_keys($statusBuckets), JSON_UNESCAPED_SLASHES)?>;
const statusChartValues = <?=json_encode(array_values($statusBuckets), JSON_UNESCAPED_SLASHES)?>;
function fitCanvas(canvas) {
  const ratio = window.devicePixelRatio || 1;
  const rect = canvas.getBoundingClientRect();
  canvas.width = Math.max(1, Math.floor(rect.width * ratio));
  canvas.height = Math.max(1, Math.floor(rect.height * ratio));
  const ctx = canvas.getContext('2d');
  ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
  return ctx;
}
function drawNoData(ctx, w, h) {
  ctx.fillStyle = '#94a3b8';
  ctx.font = '600 14px Arial';
  ctx.textAlign = 'center';
  ctx.fillText('No chart data available', w / 2, h / 2);
}
function drawExpiryChart(canvas, labels, values) {
  const ctx = fitCanvas(canvas);
  const w = canvas.getBoundingClientRect().width;
  const h = canvas.getBoundingClientRect().height;
  ctx.clearRect(0, 0, w, h);
  const max = Math.max(0, ...values);
  if (!values.length || max <= 0) { drawNoData(ctx, w, h); return; }
  const padL = 42, padR = 16, padT = 20, padB = 42;
  const chartW = w - padL - padR;
  const chartH = h - padT - padB;
  const gridLines = 4;
  ctx.strokeStyle = 'rgba(148,163,184,.18)';
  ctx.fillStyle = '#94a3b8';
  ctx.lineWidth = 1;
  ctx.font = '12px Arial';
  for (let i = 0; i <= gridLines; i++) {
    const y = padT + (chartH / gridLines) * i;
    ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(w - padR, y); ctx.stroke();
    ctx.textAlign = 'right';
    ctx.fillText(String(Math.round(max - (max / gridLines) * i)), padL - 8, y + 4);
  }
  const stepX = values.length > 1 ? chartW / (values.length - 1) : 0;
  const points = values.map((v, i) => {
    const x = padL + stepX * i;
    const y = padT + chartH - (v / max) * chartH;
    return { x, y, v, label: labels[i] || '' };
  });
  if (points.length === 1) points[0].x = padL + chartW / 2;
  ctx.beginPath();
  points.forEach((p, i) => i === 0 ? ctx.moveTo(p.x, p.y) : ctx.lineTo(p.x, p.y));
  ctx.strokeStyle = '#6366f1';
  ctx.lineWidth = 3;
  ctx.stroke();
  const fill = ctx.createLinearGradient(0, padT, 0, padT + chartH);
  fill.addColorStop(0, 'rgba(99,102,241,.34)');
  fill.addColorStop(1, 'rgba(99,102,241,0)');
  ctx.lineTo(points[points.length - 1].x, padT + chartH);
  ctx.lineTo(points[0].x, padT + chartH);
  ctx.closePath();
  ctx.fillStyle = fill;
  ctx.fill();
  points.forEach((p, i) => {
    ctx.beginPath();
    ctx.arc(p.x, p.y, 4.5, 0, Math.PI * 2);
    ctx.fillStyle = '#14b8a6';
    ctx.fill();
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = '#cbd5e1';
    ctx.textAlign = 'center';
    ctx.fillText(p.label, p.x, h - 18);
  });
}
function drawStatusChart(canvas, labels, values) {
  const ctx = fitCanvas(canvas);
  const w = canvas.getBoundingClientRect().width;
  const h = canvas.getBoundingClientRect().height;
  ctx.clearRect(0, 0, w, h);
  const total = values.reduce((a, b) => a + b, 0);
  if (!total) { drawNoData(ctx, w, h); return; }
  const colors = ['#16a34a', '#f59e0b', '#fb7185', '#ef4444'];
  const cx = w * 0.34, cy = h * 0.44;
  const radius = Math.min(w, h) * 0.24;
  let start = -Math.PI / 2;
  values.forEach((v, i) => {
    const angle = (v / total) * Math.PI * 2;
    ctx.beginPath();
    ctx.moveTo(cx, cy);
    ctx.arc(cx, cy, radius, start, start + angle);
    ctx.closePath();
    ctx.fillStyle = colors[i % colors.length];
    ctx.fill();
    start += angle;
  });
  ctx.beginPath();
  ctx.arc(cx, cy, radius * 0.62, 0, Math.PI * 2);
  ctx.fillStyle = '#0b1220';
  ctx.fill();
  ctx.fillStyle = '#e2e8f0';
  ctx.textAlign = 'center';
  ctx.font = '700 24px Arial';
  ctx.fillText(String(total), cx, cy - 2);
  ctx.font = '12px Arial';
  ctx.fillStyle = '#94a3b8';
  ctx.fillText('Total statuses', cx, cy + 18);
  const lx = w * 0.62;
  const ly = h * 0.22;
  ctx.textAlign = 'left';
  ctx.font = '13px Arial';
  labels.forEach((label, i) => {
    const y = ly + i * 34;
    ctx.fillStyle = colors[i % colors.length];
    ctx.beginPath(); ctx.arc(lx, y, 6, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#e2e8f0';
    ctx.fillText(label, lx + 14, y + 4);
    ctx.fillStyle = '#9ca3af';
    ctx.fillText(String(values[i] ?? 0), lx + 14, y + 18);
  });
}
const expiryCanvas = document.getElementById('expiryChart');
const statusCanvas = document.getElementById('statusChart');
if (expiryCanvas) drawExpiryChart(expiryCanvas, expiryChartLabels, expiryChartValues);
if (statusCanvas) drawStatusChart(statusCanvas, statusChartLabels, statusChartValues);
window.addEventListener('resize', () => {
  if (expiryCanvas) drawExpiryChart(expiryCanvas, expiryChartLabels, expiryChartValues);
  if (statusCanvas) drawStatusChart(statusCanvas, statusChartLabels, statusChartValues);
});
<?php endif; ?>
function openClientModal(c = null) {
  document.getElementById('clientModal').classList.add('open');
  document.getElementById('clientFormAction').value = c ? 'update' : 'add';
  document.getElementById('clientModalTitle').textContent = c ? 'Edit Client' : 'Add Client';
  if (!c) {
    document.querySelector('#clientModal form').reset();
    document.getElementById('clientId').value = '';
    updateClientFieldGroups();
    return;
  }
  document.getElementById('clientId').value = c.id || '';
  ['name','email','phone','domain','server','server_plan','server_exp','server_cost','domain_exp','domain_cost','client_email','email_plan','email_exp','email_cost','notes'].forEach(k => {
    const el = document.getElementById('f_' + k);
    if (el) el.value = c[k] ?? '';
  });
  document.getElementById('f_domain_external').checked = !!c.domain_external;
  document.getElementById('f_email_free').checked = !!c.email_free;
  updateClientFieldGroups();
}
function closeClientModal() { document.getElementById('clientModal').classList.remove('open'); }
function updateClientFieldGroups() {
  const domainEnabled = document.getElementById('f_domain_external')?.checked;
  const emailEnabled = document.getElementById('f_email_free')?.checked;
  const domainGroup = document.getElementById('domainFieldGroup');
  const emailGroup = document.getElementById('emailFieldGroup');
  if (domainGroup) domainGroup.style.display = domainEnabled ? '' : 'none';
  if (emailGroup) emailGroup.style.display = emailEnabled ? '' : 'none';
  ['f_domain_exp', 'f_domain_cost'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.disabled = !domainEnabled;
  });
  ['f_client_email', 'f_email_plan', 'f_email_exp', 'f_email_cost'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.disabled = !emailEnabled;
  });
}
document.getElementById('f_domain_external')?.addEventListener('change', updateClientFieldGroups);
document.getElementById('f_email_free')?.addEventListener('change', updateClientFieldGroups);
function openTaskForm(clientId, taskId = null) {
  document.getElementById('taskModal').classList.add('open');
  document.getElementById('taskClientId').value = clientId;
  const form = document.getElementById('taskModal').querySelector('form');
  const fields = {
    taskType: document.getElementById('taskType'),
    taskDesc: document.getElementById('taskDesc'),
    taskCost: document.getElementById('taskCost'),
    taskProgress: document.getElementById('taskProgress'),
    taskProgressValue: document.getElementById('taskProgressValue'),
    taskNotes: document.getElementById('taskNotes'),
    taskFormAction: document.getElementById('taskFormAction'),
    taskId: document.getElementById('taskId'),
  };
  if (taskId && window.taskLookup && window.taskLookup[taskId]) {
    const t = window.taskLookup[taskId];
    document.getElementById('taskModalTitle').textContent = 'Edit Task';
    fields.taskFormAction.value = 'update_task';
    fields.taskId.value = t.id || '';
    fields.taskType.value = t.type || '';
    fields.taskDesc.value = t.description || '';
    fields.taskCost.value = t.cost ?? '';
    fields.taskProgress.value = t.progress ?? 0;
    fields.taskProgressValue.value = (t.progress ?? 0) + '%';
    fields.taskNotes.value = t.notes || '';
  } else {
    document.getElementById('taskModalTitle').textContent = 'Add Task';
    form.reset();
    fields.taskFormAction.value = 'add_task';
    fields.taskId.value = '';
    fields.taskClientId.value = clientId;
    fields.taskProgressValue.value = '0%';
  }
}
function closeTaskModal() { document.getElementById('taskModal').classList.remove('open'); }
document.getElementById('taskProgress')?.addEventListener('input', function() {
  document.getElementById('taskProgressValue').value = this.value + '%';
});
</script>
</body>
</html>
