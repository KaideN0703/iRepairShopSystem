# 11 — Deployment Architecture Diagram

## 1. Current Implemented Deployment Topology

Based on `start.sh`, `config/database.php`, `config/session.php`, `config/queue.php`, `routes/console.php`, `routes/web.php`, and `AppServiceProvider.php`, **iRepairLink** is currently structured as a **Single-Node Monolithic Web Deployment** capable of running locally (via Herd Lite / `php artisan serve`) or on traditional shared/VPS hosting (Apache/Nginx + PHP + MySQL with SQLite fallback).

```mermaid
flowchart TB
    subgraph Clients["Client Devices"]
        StaffBrowser["Staff Browser"]
        CustMobile["Customer Mobile"]
    end

    subgraph Server["Application Host"]
        WebEntry["HTTP Entry\n(public/index.php)"]
        ViteAssets["Vite Assets\n(public/build/)"]

        subgraph LaravelRuntime["Laravel 13 / PHP 8.4"]
            WebApp["Web Application"]
            Scheduler["Daily Scheduler\n(backup:offsite)"]
            SyncMail["Sync Mailer"]
        end

        subgraph LocalDisk["Local Filesystem"]
            PublicStorage["storage/app/public/"]
            PublicCopies["public/repair-photos/"]
            BackupFiles["storage/app/backups/"]
            SqliteFile[("database.sqlite\n(Fallback)")]
        end
    end

    subgraph DataTier["Database & External"]
        MySQL[("MySQL / MariaDB")]
        GmailSMTP["SMTP Server"]
        S3[("Amazon S3")]
    end

    StaffBrowser & CustMobile -->|"HTTP/S"| WebEntry
    WebEntry --> ViteAssets & WebApp
    WebApp -->|"Primary"| MySQL
    WebApp -.->|"Fallback"| SqliteFile
    WebApp --> PublicStorage & PublicCopies
    WebApp --> SyncMail --> GmailSMTP

    Scheduler --> BackupFiles
    Scheduler --> GmailSMTP & S3
```

---

## 2. Environment & Infrastructure Details Observed in Code

| Component | Current Configuration | Evidence |
|---|---|---|
| **Runtime Launcher** | `start.sh` checks `DB_CONNECTION`; if `sqlite` and file missing, runs `migrate --seed --force`; launches `php artisan serve --host=127.0.0.1 --port=${PORT:-8000}`. | `start.sh` |
| **Database Selection** | `config/database.php` executes a live `PDO` connection check (1s timeout) on `mysql`; on any exception, silently falls back to `sqlite` (`database/database.sqlite`). | `config/database.php` lines 20–45 |
| **Session & Cache Store** | `SESSION_DRIVER=database` (`sessions` table, `lifetime=120`, `http_only=true`, `same_site=lax`), `CACHE_STORE=database` (`cache` table). | `.env.example`, `config/session.php` |
| **Queue Configuration** | `QUEUE_CONNECTION=database` (`jobs` table exists), **however** no Mailable or Listener implements `ShouldQueue`, so emails execute synchronously in the web request. | `.env.example`, `app/Listeners/*.php`, `app/Mail/*.php` |
| **File & Photo Serving** | `AppServiceProvider` attempts `@symlink(storage_path('app/public'), public_path('storage'))`; `RepairTicketService` also copies photos to `public/repair-photos/` and `public/storage/`; `routes/web.php` defines `/storage/{path}` fallback with SVG placeholder if missing. | `app/Providers/AppServiceProvider.php`, `RepairTicketService.php`, `routes/web.php` |
| **Scheduled Jobs** | `routes/console.php` schedules `backup:offsite` daily at `ShopSetting::getValue('backup_auto_time', '02:00')` (requires OS cron `* * * * * php artisan schedule:run`). | `routes/console.php` |
| **Data Sync Utilities** | `php artisan db:sync-sqlite-to-mysql` transfers SQLite data to MySQL; `php artisan db:export-sql` generates `database/irepairshopsystem.sql`. | `app/Console/Commands/*.php` |

---

## 3. Recommended Production Deployment Architecture (Proposed)

For live shop production beyond local capstone demonstration:

```mermaid
flowchart LR
    User(["Staff & Customers"]) -->|"HTTPS"| Nginx["Nginx Reverse Proxy"]
    Nginx --> PHPFPM["PHP-FPM 8.4\n(Laravel 13)"]
    PHPFPM --> MySQL[("Managed MySQL")]
    PHPFPM --> QueueDB[("Queue Store")]
    Worker["Queue Worker"] --> QueueDB
    Worker --> SMTP["SMTP Provider"]
    Cron["OS Cron"] --> Backup["Off-site Backup\n(S3 / Email)"]
    PHPFPM --> Storage["Private Storage"]
```

| Area | Current Implementation | Proposed Production Improvement |
|---|---|---|
| **Web Server** | `php artisan serve` (single-threaded dev server in `start.sh`) or `.htaccess` | Nginx + PHP-FPM behind HTTPS/TLS with `SESSION_SECURE_COOKIE=true` and `APP_DEBUG=false`. |
| **Database Routing** | Silent auto-fallback from MySQL to SQLite on connection error | Remove silent fallback in production so a transient DB outage raises a clear 503 error instead of causing split-brain writes to SQLite. |
| **Async Workers** | Synchronous mail sending inside HTTP requests | Enable `ShouldQueue` on email listeners/mailables and run `php artisan queue:work` under Supervisor. |
| **Scheduled Tasks** | Requires manual cron setup to invoke `schedule:run` | Add OS crontab entry `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. |
