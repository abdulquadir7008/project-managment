<?php

if (!defined('ADMIN_USER')) {
    define('ADMIN_USER', 'admin');
}
if (!defined('ADMIN_PASS')) {
    define('ADMIN_PASS', password_hash('admin123', PASSWORD_DEFAULT));
}
if (!defined('DB_FILE')) {
    define('DB_FILE', __DIR__ . '/../data/clients.json');
}
if (!defined('HISTORY_FILE')) {
    define('HISTORY_FILE', __DIR__ . '/../data/history.json');
}
if (!defined('TASKS_FILE')) {
    define('TASKS_FILE', __DIR__ . '/../data/tasks.json');
}
if (!defined('TASK_TYPES')) {
    define('TASK_TYPES', [
        'Development',
        'Maintenance',
        'Support',
        'Consulting',
        'Bug Fix',
        'Custom',
    ]);
}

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
function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
