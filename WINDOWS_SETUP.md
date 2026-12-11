# PulseCheck — Windows Setup Guide (XAMPP + MySQL + Laravel 12)

This guide explains how to install, configure, and run **PulseCheck** locally on Windows.

---

## Prerequisites

Make sure the following are installed on your Windows machine:

1. **PHP 8.2 or newer** (PHP 8.3 recommended) with extensions enabled in `php.ini`:
   - `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `curl`, `fileinfo`, `xml`, `ctype`, `tokenizer`, `bcmath`, `zip`
2. **Composer 2** (`composer --version`)
3. **XAMPP** (for Apache/phpMyAdmin and MySQL) or standalone **MySQL 8+**

Verify PHP and Composer in PowerShell:

```powershell
php -v
composer --version
php -m
```

---

## 1. Install Dependencies

Open PowerShell inside the `pulsecheck` project directory (where `artisan` and `composer.json` live):

```powershell
composer install
```

---

## 2. Configure Environment

Create `.env` from `.env.example` and generate the Laravel application encryption key:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

---

## 3. Create the MySQL Database

1. Open **XAMPP Control Panel** and click **Start** next to **MySQL** (and **Apache** if you want to use phpMyAdmin).
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Click **New**, create a database named:

   `pulsecheck`

   (Collation: `utf8mb4_unicode_ci`).
4. Open `.env` and confirm your MySQL settings:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pulsecheck
DB_USERNAME=root
DB_PASSWORD=
```

> If your local MySQL `root` user has a password, put it in `DB_PASSWORD`.

---

## 4. Run Database Migrations

Clear cached configuration and run all migrations:

```powershell
php artisan optimize:clear
php artisan migrate
```

This creates all required tables (`users`, `monitors`, `monitor_checks`, `incidents`, `alert_channels`, `notification_logs`, `jobs`, `failed_jobs`, `cache`, `sessions`).

---

## 5. Run the System (3 Terminals)

PulseCheck requires **3 PowerShell terminals** running inside the project folder so the web UI, background checks, and minute scheduler all work together:

### Terminal 1 — Web Application Server

```powershell
php artisan serve
```

- **Role:** Serves the PulseCheck web interface and handles user requests.
- **URL:** `http://127.0.0.1:8000`

### Terminal 2 — Database Queue Worker

```powershell
php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45
```

- **Role:** Processes queued `RunMonitorCheck` jobs and queued alert notifications (`MonitorIncidentNotification`) in the background using the MySQL `jobs` table.

### Terminal 3 — Laravel Scheduler

```powershell
php artisan schedule:work
```

- **Role:** Runs every minute and executes `monitors:dispatch-due`, which finds active monitors whose `next_check_at` is due and dispatches one job per monitor onto the `monitoring` queue.

---

## 6. Stopping and Restarting Services

- **To stop any service:** Click inside its PowerShell window and press `Ctrl + C`.
- **After changing `.env`:** Run `php artisan optimize:clear`, then restart `php artisan serve` and `php artisan queue:work ...` so workers reload the new configuration.
- **To stop MySQL:** Click **Stop** next to MySQL in XAMPP Control Panel.

---

## 7. Email & Telegram Notifications

### Email (Default: Log Mailer)
By default `.env.example` sets:

```dotenv
MAIL_MAILER=log
```

Outgoing emails are written to `storage/logs/laravel.log` so you can test alerts without an SMTP server. To send real emails, configure SMTP in `.env`:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your_username
MAIL_PASSWORD=your_password
MAIL_FROM_ADDRESS="alerts@yourdomain.com"
MAIL_FROM_NAME="PulseCheck"
```

### Telegram
1. Message `@BotFather` on Telegram and create a new bot to get your **Bot Token**.
2. Open a chat with your bot and send `/start`.
3. Get your numeric **Chat ID** (or group Chat ID).
4. In PulseCheck, open **Alert Settings** (from the sidebar) or a monitor's details page, select **Telegram**, enter your Chat ID and Bot Token, and save. The token is encrypted before being saved in MySQL.

---

## 8. Run Automated Tests

```powershell
php artisan test
```
