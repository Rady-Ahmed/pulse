# PulseCheck — Project Architecture & Technical Report

## 1. Project Idea & Problem Statement

**PulseCheck** is a full-stack Website & API Uptime Monitoring System built with PHP 8.2+ and Laravel 12.

Organizations and developers need immediate visibility when websites or HTTP APIs go down, slow down, or return unexpected HTTP status codes. Manual checking is unreliable, while external SaaS monitoring tools can be costly or lack local control. PulseCheck solves this by providing:

- Automated periodic HTTP health checks at configurable intervals (1, 5, 10, 30, or 60 minutes).
- Accurate response time measurement in milliseconds and HTTP status code logging.
- Threshold-based incident detection (avoiding false positives from transient network blips by requiring N consecutive failures).
- Automatic incident resolution with downtime duration calculation.
- Multi-channel alerting via Email (Laravel Mail / SMTP / Log) and encrypted Telegram Bot notifications.
- A modern, responsive SaaS dashboard built with Laravel Blade and Bootstrap 5.

---

## 2. System Architecture

PulseCheck follows a clean **Laravel MVC + Service Layer** architecture, keeping controllers thin and isolating business logic, validation, background jobs, and notification delivery:

- **Controllers (`app/Http/Controllers/`):**
  - `Auth\RegisteredUserController` & `Auth\AuthenticatedSessionController`: Registration, login, logout, session regeneration, rate limiting.
  - `DashboardController`: Aggregates per-user KPIs (total, operational, down, paused, average response time, 30-day uptime percentage), recent checks, monitors list, and latest incidents.
  - `MonitorController`: CRUD operations, search/status filtering, pause/resume toggle, immediate `Check Now`, and policy-enforced ownership.
  - `AlertChannelController` & `AlertSettingsController`: Manage Email and Telegram channels per monitor and inspect notification logs.
- **Policies & Form Requests:**
  - `MonitorPolicy`: Enforces strict user ownership on `view`, `update`, and `delete`.
  - `StoreMonitorRequest` & `StoreAlertChannelRequest`: Validate monitor intervals, timeouts, expected status codes, failure thresholds, email addresses, Telegram numeric chat IDs, and SSRF URL safety.
- **Service Layer (`app/Services/`):**
  - `PublicUrlValidator`: Blocks non-HTTP(S) schemes, embedded credentials, non-standard ports (anything other than 80/443), `localhost`, private/reserved/CGNAT/loopback/link-local IPs, and resolves DNS records before returning validated IPs.
  - `MonitorCheckService`: Acquires a per-monitor cache lock, pins resolved DNS via `CURLOPT_RESOLVE` to mitigate DNS rebinding, disables redirects, measures latency in milliseconds, persists `MonitorCheck`, updates monitor status inside a `DB::transaction` with `lockForUpdate()`, opens/resolves `Incident` records, and dispatches alerts after commit.
  - `UptimeCalculator`: Computes 30-day uptime percentage and average response latency.
- **Queue, Scheduler & Notifications:**
  - `DispatchDueMonitors` (`monitors:dispatch-due`): Scheduled every minute in `routes/console.php` with `withoutOverlapping()`. Atomically claims due active monitors by advancing `next_check_at` before dispatching `RunMonitorCheck` jobs, preventing duplicate jobs for the same schedule slot.
  - `RunMonitorCheck`: Queued job (`monitoring` queue) protected by `WithoutOverlapping` middleware.
  - `MonitorIncidentNotification` & `TelegramChannel`: Sends queued Email and Telegram alerts on `incident_opened` and `incident_resolved`.
  - `LogNotificationAttempt`: Listens to Laravel's `NotificationSent` and `NotificationFailed` events and persists sanitized delivery records to `notification_logs`.

---

## 3. Database Schema & Relationships

Core tables (with foreign keys, cascading deletes, and composite indexes):

1. `users` — Application users (`id`, `name`, `email`, `password`, timestamps).
2. `monitors` — Owned by `users` (`user_id` FK cascade). Stores URL, HTTP method, interval, timeout, expected status code, failure threshold, `is_active`, `current_status`, `last_checked_at`, `next_check_at`. Indexed on `(is_active, next_check_at)`.
3. `monitor_checks` — Belongs to `monitors` (`monitor_id` FK cascade). Stores `result` (`up`/`down`), `http_status_code`, `response_time_ms`, `error_type`, `error_message`, `checked_at`. Indexed on `(monitor_id, checked_at)` and `(monitor_id, result, checked_at)`.
4. `incidents` — Belongs to `monitors` (`monitor_id` FK cascade), with nullable references to `started_by_check_id` and `resolved_by_check_id` (`nullOnDelete`). Stores `status` (`open`/`resolved`), `reason`, `started_at`, `resolved_at`, `duration_seconds`. Indexed on `(monitor_id, status)`.
5. `alert_channels` — Belongs to `monitors` (`monitor_id` FK cascade). Stores `type` (`email`/`telegram`), `destination`, encrypted `secret`, `is_enabled`. Unique constraint on `(monitor_id, type, destination)`.
6. `notification_logs` — Belongs to `incidents` (`cascadeOnDelete`) and `alert_channels` (`nullOnDelete`). Tracks `event`, `status` (`sent`/`failed`), `error_message`, `sent_at`.

Additional Laravel infrastructure tables: `jobs`, `job_batches`, `failed_jobs`, `cache`, `sessions`.

---

## 4. Queue & Scheduler Workflow

1. `php artisan schedule:work` runs `monitors:dispatch-due` every minute.
2. `DispatchDueMonitors` selects active monitors where `next_check_at` is null or `<= now()`.
3. Each due monitor is atomically updated (`next_check_at = now() + interval_seconds`) before `RunMonitorCheck::dispatch($id)` is pushed to the `monitoring` queue in MySQL (`jobs` table).
4. `php artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45` picks up each job, validates SSRF safety, performs the HTTP request, writes to `monitor_checks`, and updates incident state inside a database lock.
5. Exceptions or timeouts during one monitor check are caught and recorded as a failed check without interrupting other monitors or crashing the worker.

---

## 5. Security Controls

- **CSRF Protection:** All state-changing POST/PUT/PATCH/DELETE forms include `@csrf`.
- **Authorization:** `MonitorPolicy` ensures users can only view, edit, toggle, check, or delete monitors they own.
- **Secret Protection:** Telegram bot tokens are encrypted at rest via Laravel's `encrypted` Eloquent cast (`APP_KEY`), hidden from model array/JSON serialization (`$hidden = ['secret']`), and redacted from error logs (`bot[REDACTED]`).
- **SSRF & DNS Rebinding Mitigation:** `PublicUrlValidator` rejects `localhost`, private/reserved/CGNAT/link-local IPv4 & IPv6 ranges, embedded URL credentials, non-80/443 ports, and redirects (`allow_redirects => false`), while pinning the validated IP via `CURLOPT_RESOLVE`.

---

## 6. Testing Strategy

Automated tests in `tests/Feature/` cover:

- `AuthenticationTest`: Registration, login, invalid credentials, logout, welcome email dispatch, and guest route redirects.
- `MonitorManagementTest`: Monitor CRUD, pause/resume, authorization boundaries (403), `Check Now` HTTP status & response time persistence, dashboard metrics, and SSRF/validation rejections.
- `MonitoringEngineQueueSchedulerTest`: Consecutive failure threshold, incident opening & automatic recovery, `monitors:dispatch-due` anti-duplication, `database` queue job execution, minute schedule registration, encrypted Telegram tokens, welcome/test/report notifications, and `notification_logs` persistence.
- `AdvancedFeaturesTest`: Keyword response assertions, SSL certificate expiry warnings, public status pages (`/status/{slug}`), CSV exports, live dashboard JSON polling, account summary preferences, check retention pruning, and protected `/cron/dispatch` triggers.
- `PublicUrlValidatorAndUptimeTest`: SSRF range blocking (private, loopback, CGNAT, IPv4-mapped IPv6, credentials) and uptime/latency calculations.
- `LivePublicUrlIntegrationTest`: Real end-to-end HTTP check against `https://example.com`.

Run the full suite with:

```powershell
php artisan test
```

---

## 7. Cloud Deployment Architecture (Vercel + Supabase)

PulseCheck also includes serverless & container deployment configurations:

- **Vercel Serverless (`api/index.php` + `vercel.json`):** Runs Laravel 12 on `vercel-php@0.8.0` (PHP 8.4) using `/tmp/storage` for ephemeral view/cache/bootstrap paths and `LOG_CHANNEL=stderr`.
- **Supabase PostgreSQL:** Configured via `pgsql` connection in `config/database.php` with `DB_SSLMODE=require` over the IPv4-compatible Session Pooler (`port 5432`).
- **Scheduled Checks (`/cron/dispatch` + `.github/workflows/scheduler.yml`):** Protected endpoint verified via `CRON_SECRET` to trigger `monitors:dispatch-due` on serverless environments, alongside `Dockerfile`, `Procfile`, `railway.toml`, and `render.yaml` for container hosts.

