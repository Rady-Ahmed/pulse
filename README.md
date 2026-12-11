# PulseCheck — Website Uptime Monitoring System

PulseCheck is a full-stack Website & API Uptime Monitoring application built with **PHP 8.2+**, **Laravel 12**, **Laravel Blade**, **Bootstrap 5**, **MySQL**, **Database Queue**, and **Laravel Scheduler**.

## Key Features

- **Authentication & Authorization:** Register, login, logout, session regeneration, password hashing, welcome email on signup, and strict user ownership via `MonitorPolicy`.
- **Modern SaaS UI & Branding:** Custom SVG brand logo and favicon, dark-slate sidebar navigation, KPI stat cards, animated live engine badge, 30-second silent dashboard auto-refresh, Chart.js response-time charts, and uptime history bars.
- **Website Monitoring:** Create, search/filter, edit, pause/resume, delete, and manually check (`Check Now` with loading state) HTTP/HTTPS endpoints at 1, 5, 10, 30, or 60-minute intervals.
- **Keyword & SSL Monitoring:** Optional response keyword assertions (`expected_keyword`) and automatic HTTPS TLS certificate expiry tracking with 14-day and 7-day alerts.
- **Public Status Pages & CSV Export:** Shareable unauthenticated status pages (`/status/{slug}`) and downloadable CSV exports for check and incident history.
- **Queue, Scheduler & Pruning:** `monitors:dispatch-due` runs every minute, `monitors:send-daily-reports` sends scheduled summary reports, and `monitors:prune-checks --days=90` prunes old check rows daily.
- **Notifications & Logs:** Email (default `MAIL_MAILER=log`, SMTP configurable via `.env`) and encrypted Telegram Bot alerts (welcome confirmation, test alert button, incident open/recovery, SSL warnings, single-monitor & unified account reports, and sanitized `notification_logs`).
- **SSRF & Security Controls:** Blocks localhost, private/reserved/CGNAT IPs, embedded credentials, non-80/443 ports, and redirects (`allow_redirects => false`), while pinning DNS (`CURLOPT_RESOLVE`).

## Documentation

- [WINDOWS_SETUP.md](WINDOWS_SETUP.md) — Step-by-step Windows setup guide (`start-pulsecheck.ps1` / `stop-pulsecheck.ps1`).
- [تشغيل_المشروع_بالعربي.md](تشغيل_المشروع_بالعربي.md) — دليل التشغيل باللغة العربية خطوة بخطوة.
- [PROJECT_REPORT.md](PROJECT_REPORT.md) — Architecture, database relationships, queue/scheduler design, security, and testing report.

## Deployment Files

- `Dockerfile`, `Procfile`, and `deploy/start.sh` (`APP_ROLE=web|worker|scheduler|all`) are included for Railway, Render, or Docker-based hosting.

## Quick Start (Windows PowerShell)

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan optimize:clear
php artisan migrate
.\start-pulsecheck.ps1
```

Run tests:

```powershell
php artisan test
```
