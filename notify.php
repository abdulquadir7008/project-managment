<?php
/**
 * NexAdmin — Expiry Notification Cron Script
 * ─────────────────────────────────────────────────────────────────────────────
 * Run this daily via cron to auto-send email alerts.
 *
 * CRON SETUP (runs every day at 8:00 AM):
 *   0 8 * * * /usr/bin/php /path/to/admin/notify.php >> /path/to/admin/data/cron.log 2>&1
 *
 * Or run manually from terminal:
 *   php notify.php
 *   php notify.php --force    (re-send even if already sent today)
 * ─────────────────────────────────────────────────────────────────────────────
 */

define('ADMIN_USER',      'admin');
define('ADMIN_PASS',      password_hash('admin123', PASSWORD_DEFAULT));
define('DB_FILE',         __DIR__ . '/data/clients.json');
define('NOTIFY_EMAIL',    'abquadir@gmail.com');
define('NOTIFY_FROM',     'noreply@nexadmin.local');
define('NOTIFY_FROM_NAME','NexAdmin Alerts');
define('NOTIFY_DAYS',     15);
define('NOTIFY_LOG',      __DIR__ . '/data/notify_log.json');

$isCLI = PHP_SAPI === 'cli';
$force  = $isCLI ? in_array('--force', $argv ?? []) : isset($_GET['force']);

// ─── HELPERS ──────────────────────────────────────────────────────────────────
function loadData(): array {
    if (!file_exists(DB_FILE)) return [];
    return json_decode(file_get_contents(DB_FILE), true) ?? [];
}

function loadNotifyLog(): array {
    if (!file_exists(NOTIFY_LOG)) return [];
    return json_decode(file_get_contents(NOTIFY_LOG), true) ?? [];
}

function saveNotifyLog(array $log): void {
    file_put_contents(NOTIFY_LOG, json_encode($log, JSON_PRETTY_PRINT));
}

function daysUntil(string $date): int {
    return (int)ceil((strtotime($date) - time()) / 86400);
}

function notifyKey(string $cid, string $type, string $exp): string {
    return $cid . '|' . $type . '|' . $exp . '|' . date('Y-m-d');
}

function log_line(string $msg): void {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    echo $line;
}

// ─── SCAN FOR EXPIRIES ────────────────────────────────────────────────────────
$clients = loadData();
$log     = loadNotifyLog();
$alerts  = [];

foreach ($clients as $c) {
    $services = [
        'Domain'        => $c['domain_exp']  ?? '',
        'Email Service' => $c['email_exp']   ?? '',
        'Server/Host'   => $c['server_exp']  ?? '',
    ];
    foreach ($services as $type => $expDate) {
        if (empty($expDate)) continue;
        $days = daysUntil($expDate);
        if ($days > NOTIFY_DAYS) continue;

        $key = notifyKey($c['id'], $type, $expDate);
        if (!$force && isset($log[$key])) {
            log_line("SKIP  [{$c['name']}] {$type} ({$expDate}) — already notified today");
            continue;
        }
        $alerts[] = [
            'client'   => $c['name'],
            'domain'   => $c['domain'],
            'type'     => $type,
            'exp_date' => $expDate,
            'days'     => $days,
        ];
        $log[$key] = date('Y-m-d H:i:s');
        log_line("ALERT [{$c['name']}] {$type} expires {$expDate} ({$days} days)");
    }
}

if (empty($alerts)) {
    log_line("OK    No services expiring within " . NOTIFY_DAYS . " days. No email sent.");
    exit(0);
}

// ─── BUILD EMAIL ──────────────────────────────────────────────────────────────
$rows = '';
foreach ($alerts as $a) {
    $color = $a['days'] < 0 ? '#ff3d71' : ($a['days'] <= 7 ? '#ff6b35' : '#f5a623');
    $label = $a['days'] < 0
        ? 'EXPIRED ' . abs($a['days']) . 'd ago'
        : $a['days'] . ' days left';
    $rows .= "
    <tr>
      <td style='padding:14px 16px;border-bottom:1px solid #1e2d45;'>
        <strong style='color:#e2eaf6;font-size:14px;'>{$a['client']}</strong>
      </td>
      <td style='padding:14px 16px;border-bottom:1px solid #1e2d45;color:#00d4ff;font-family:monospace;font-size:13px;'>{$a['domain']}</td>
      <td style='padding:14px 16px;border-bottom:1px solid #1e2d45;color:#5a7299;font-size:13px;'>{$a['type']}</td>
      <td style='padding:14px 16px;border-bottom:1px solid #1e2d45;color:#5a7299;font-family:monospace;font-size:12px;'>{$a['exp_date']}</td>
      <td style='padding:14px 16px;border-bottom:1px solid #1e2d45;'>
        <span style='background:rgba(255,107,53,.15);color:{$color};padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;'>{$label}</span>
      </td>
    </tr>";
}

$count       = count($alerts);
$generatedAt = date('d M Y, H:i:s');
$plural      = $count > 1 ? 's' : '';

$html = "<!DOCTYPE html>
<html>
<head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'></head>
<body style='margin:0;padding:0;background:#080c14;font-family:\"Segoe UI\",Arial,sans-serif;'>
<table width='100%' cellpadding='0' cellspacing='0' style='background:#080c14;padding:40px 20px;'>
<tr><td align='center'>
<table width='620' cellpadding='0' cellspacing='0' style='background:#0e1420;border:1px solid #1e2d45;border-radius:16px;overflow:hidden;'>

  <tr>
    <td style='background:linear-gradient(135deg,#00d4ff22,#7b5ea722);padding:32px 36px;border-bottom:1px solid #1e2d45;'>
      <table width='100%' cellpadding='0' cellspacing='0'><tr>
        <td>
          <div style='display:inline-block;background:linear-gradient(135deg,#00d4ff,#7b5ea7);border-radius:10px;width:40px;height:40px;text-align:center;line-height:40px;font-size:20px;margin-bottom:12px;'>🛡</div>
          <h1 style='margin:0;color:#e2eaf6;font-size:22px;font-weight:800;'>Nex<span style='color:#00d4ff;'>Admin</span> Renewal Alert</h1>
          <p style='margin:6px 0 0;color:#5a7299;font-size:13px;font-family:monospace;'>// Automated expiry notification — {$generatedAt}</p>
        </td>
        <td align='right' valign='top'>
          <span style='background:rgba(255,107,53,.15);color:#ff6b35;padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;'>{$count} Alert{$plural}</span>
        </td>
      </tr></table>
    </td>
  </tr>

  <tr>
    <td style='padding:28px 36px;'>
      <p style='color:#e2eaf6;font-size:15px;margin:0 0 8px;'>Hello Admin,</p>
      <p style='color:#5a7299;font-size:14px;margin:0 0 24px;line-height:1.6;'>
        The following client service{$plural} are expiring within <strong style='color:#f5a623;'>" . NOTIFY_DAYS . " days</strong>
        or have already expired. Please renew them immediately.
      </p>
      <table width='100%' cellpadding='0' cellspacing='0' style='background:#131b2a;border:1px solid #1e2d45;border-radius:10px;overflow:hidden;'>
        <thead>
          <tr style='background:#0e1420;'>
            <th style='padding:12px 16px;text-align:left;color:#5a7299;font-size:11px;text-transform:uppercase;letter-spacing:1px;border-bottom:1px solid #1e2d45;'>Client</th>
            <th style='padding:12px 16px;text-align:left;color:#5a7299;font-size:11px;text-transform:uppercase;letter-spacing:1px;border-bottom:1px solid #1e2d45;'>Domain</th>
            <th style='padding:12px 16px;text-align:left;color:#5a7299;font-size:11px;text-transform:uppercase;letter-spacing:1px;border-bottom:1px solid #1e2d45;'>Service</th>
            <th style='padding:12px 16px;text-align:left;color:#5a7299;font-size:11px;text-transform:uppercase;letter-spacing:1px;border-bottom:1px solid #1e2d45;'>Expires</th>
            <th style='padding:12px 16px;text-align:left;color:#5a7299;font-size:11px;text-transform:uppercase;letter-spacing:1px;border-bottom:1px solid #1e2d45;'>Status</th>
          </tr>
        </thead>
        <tbody>{$rows}</tbody>
      </table>
    </td>
  </tr>

  <tr>
    <td style='padding:20px 36px 28px;border-top:1px solid #1e2d45;'>
      <p style='color:#5a7299;font-size:12px;margin:0;font-family:monospace;'>
        This is an automated message from NexAdmin. Do not reply.<br>
        To stop receiving alerts, disable the cron job on your server.
      </p>
    </td>
  </tr>

</table>
</td></tr>
</table>
</body>
</html>";

// ─── SEND EMAIL ───────────────────────────────────────────────────────────────
$subject = "[NexAdmin] {$count} Service{$plural} Expiring Soon — Action Required";
$headers  = "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: text/html; charset=UTF-8\r\n";
$headers .= "From: " . NOTIFY_FROM_NAME . " <" . NOTIFY_FROM . ">\r\n";
$headers .= "X-Mailer: NexAdmin-Cron/1.0\r\n";
$headers .= "X-Priority: 1\r\n";

$ok = mail(NOTIFY_EMAIL, $subject, $html, $headers);

if ($ok) {
    saveNotifyLog($log);
    log_line("SENT  Alert email delivered to " . NOTIFY_EMAIL . " ({$count} alert{$plural})");
    exit(0);
} else {
    log_line("ERROR Failed to send email. Check your server's mail() configuration.");
    log_line("TIP   On shared hosting use SMTP (install PHPMailer via Composer).");
    exit(1);
}
