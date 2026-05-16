# NexAdmin — Client Management Panel
## Complete Feature Documentation

---

## 🚀 Setup

1. Upload the `admin/` folder to your PHP server (Apache/Nginx/cPanel)
2. Make the `data/` folder writable:
   chmod 755 data/
3. Open `index.php` in your browser

---

## 🔐 Default Login

Username: admin
Password: admin123

Change password — edit line 6 in index.php:
  define('ADMIN_PASS', password_hash('YOUR_NEW_PASSWORD', PASSWORD_DEFAULT));

---

## ⚙️ Configuration (top of index.php)

  define('NOTIFY_EMAIL',    'abquadir@gmail.com');    // Your business email for alerts
  define('NOTIFY_FROM',     'noreply@nexadmin.local'); // Sender email (change to your domain)
  define('NOTIFY_DAYS',     15);                       // Alert when this many days remain
  define('WA_PHONE',        '919876543210');           // WhatsApp number (country code + number, no +)
  define('WA_ENABLED',      true);                     // Set false to hide WhatsApp features

---

## ✅ All 14 Features

1.  Login & Security — session auth, password_hash
2.  Client Management — Add, Edit, Delete
3.  Domain Tracking — with "Managed Externally" toggle
4.  Email Tracking — with "Free Email" toggle
5.  Server / Hosting Tracking
6.  Dashboard Charts — expiry timeline + status doughnut
7.  Email Notifications — manual send + force resend
8.  Auto Cron Email — notify.php runs daily via cron
9.  WhatsApp Notifications — dashboard, per-alert, per-client
10. Client Detail Page — full view with all info
11. Quick Renewal — update expiry dates directly
12. Activity History & Notes — auto-logged + manual notes
13. Print / PDF Invoice — clean printable invoice per client
14. Export CSV — full client list download

---

## ⏰ Cron Setup (Auto Email Daily at 8 AM)

  0 8 * * * /usr/bin/php /path/to/admin/notify.php >> /path/to/admin/data/cron.log 2>&1

---

## 📁 File Structure

  admin/
  ├── index.php           ← Main application
  ├── notify.php          ← Cron email script
  ├── data/
  │   ├── clients.json    ← Client data
  │   ├── history.json    ← Activity logs
  │   └── notify_log.json ← Email dedup log
  └── README.md

---

## Requirements

- PHP 7.4+ with json extension
- Write permission on data/ directory
- PHP mail() working on server (standard on cPanel hosts)
