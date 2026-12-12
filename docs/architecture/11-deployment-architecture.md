# 11 — Deployment Architecture Diagram

## 1. Current Implemented Deployment Topology

Based on `start.sh`, `config/database.php`, `config/session.php`, `config/queue.php`, `routes/console.php`, `routes/web.php`, and `AppServiceProvider.php`, **iRepairLink** is currently structured as a **Single-Node Monolithic Web Deployment** capable of running locally (via Herd Lite / `php artisan serve`) or on traditional shared/VPS hosting (Apache/Nginx + PHP + MySQL). Go-live steps are in section 4.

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
            PrivatePhotos["storage/app/private/repair-photos/"]
            BackupFiles["storage/app/backups/"]
        end
    end

    subgraph DataTier["Database & External"]
        MySQL[("MySQL / MariaDB")]
        GmailSMTP["SMTP Server"]
        S3[("Amazon S3")]
    end

    StaffBrowser & CustMobile -->|"HTTP/S"| WebEntry
    WebEntry --> ViteAssets & WebApp
    WebApp --> MySQL
    WebApp --> PublicStorage & PrivatePhotos
    WebApp --> SyncMail --> GmailSMTP

    Scheduler --> BackupFiles
    Scheduler --> GmailSMTP & S3
```

---

## 2. Environment & Infrastructure Details Observed in Code

| Component | Current Configuration | Evidence |
|---|---|---|
| **Runtime Launcher** | `start.sh` checks `DB_CONNECTION`; if `sqlite` and file missing, runs `migrate --seed --force`; launches `php artisan serve --host=127.0.0.1 --port=${PORT:-8000}`. | `start.sh` |
| **Database Selection** | `config/database.php` uses `DB_CONNECTION` (default `mysql`). The silent SQLite fallback was removed; a database outage now shows an error page. | `config/database.php` |
| **Session & Cache Store** | `SESSION_DRIVER=database` (`sessions` table, `lifetime=120`, `http_only=true`, `same_site=lax`), `CACHE_STORE=database` (`cache` table). | `.env.example`, `config/session.php` |
| **Queue Configuration** | `QUEUE_CONNECTION=database` (`jobs` table exists), **however** no Mailable or Listener implements `ShouldQueue`, so emails execute synchronously in the web request. | `.env.example`, `app/Listeners/*.php`, `app/Mail/*.php` |
| **File & Photo Serving** | Repair photos are stored on the private disk (`storage/app/private/repair-photos/`) and served only through the signed-in `repairs.photos.view` route. `AppServiceProvider` attempts the `public/storage` symlink; `routes/web.php` serves `/storage/{path}` when the symlink is missing and refuses `repair-photos/` and `portal-attachments/`. | `RepairTicketService.php`, `AppServiceProvider.php`, `routes/web.php` |
| **Scheduled Jobs** | `routes/console.php` schedules `backup:offsite` daily at `ShopSetting::getValue('backup_auto_time', '02:00')` (requires OS cron `* * * * * php artisan schedule:run`). | `routes/console.php` |
| **Data Sync Utilities** | `php artisan db:sync-sqlite-to-mysql` transfers SQLite data to MySQL. For a SQL dump, use **Backup & Restore** in the app. | `app/Console/Commands/*.php` |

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
| **Database Routing** | Resolved 2026-12-13: the silent SQLite fallback was removed. | — |
| **Async Workers** | Synchronous mail sending inside HTTP requests | Enable `ShouldQueue` on email listeners/mailables and run `php artisan queue:work` under Supervisor. |
| **Scheduled Tasks** | Requires manual cron setup to invoke `schedule:run` | Add OS crontab entry `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. |

---

## 4. Go-Live Checklist (Shared Hosting: Apache + MySQL)

The root `.htaccess` sends every request to `public/` and blocks `.env`, `storage/`, `vendor/` and other private paths, so the app can be uploaded as one folder. `public/.htaccess` also blocks direct URLs to `repair-photos/` and `storage/portal-attachments/`.

**Before upload (on your own computer)**

1. Check the host runs **PHP 8.4.1 or newer** with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` and `gd`. `composer.json` requires `^8.4.1`.
2. `composer install --no-dev --optimize-autoloader`
3. `npm ci && npm run build`. Upload `public/build/`; it is not in git.
4. Do not upload `.env`, `node_modules/`, `tests/`, `database/database.sqlite` or old files in `storage/logs/` and `storage/app/backups/`.

**On the server**

5. Create the MySQL database and user in the hosting panel.
6. Copy `.env.production.example` to `.env` and fill it in. Keep `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true`, and set `APP_URL` to the `https://` address.
7. `APP_KEY`: new install → `php artisan key:generate`. Moving an existing install → copy the old key. A changed key breaks the saved SMTP password and every customer inquiry link.
8. Make `storage/` and `bootstrap/cache/` writable by the web server.
9. Database:
   - New database: `php artisan migrate --force`.
   - Existing live database without SSH: import `database/migrations/hosted/irepairlink-schema-update.sql` in phpMyAdmin, then run the migrations when SSH or a terminal is available.
   - The migration `2026_12_13_042100_move_legacy_repair_photos_to_private_storage` moves old public repair photos to private storage. Upload the old `public/repair-photos/` and `storage/app/public/` folders first, so it can find them.
10. **Never run `php artisan db:seed` in production.** The seeder creates staff accounts with the password `password` and now refuses to run when `APP_ENV=production`. Create the first admin with `php artisan tinker` or copy the `users` row from the existing database.
11. `php artisan storage:link` (if the host blocks symlinks, the `/storage/{path}` route serves the files instead).
12. `php artisan optimize` (caches config, routes, events and views). Run it again after every `.env` change or code upload.
13. Add a cron job: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. It runs the nightly off-site backup.
14. Turn on HTTPS (AutoSSL / Let's Encrypt) in the hosting panel. The app builds every link as `https://` in production.

**After go-live**

15. Open `/up` (health check), the landing page, `/{STAFF_LOGIN_PATH}` and a missing page. The missing page must show the plain "404 Not Found" page, not a stack trace.
16. Sign in as admin, set SMTP under Settings, send a test email, and run one manual backup from **Backup & Restore**.
17. Check `storage/logs/laravel-*.log` after the first day.
18. Updates: upload the code, then `composer install --no-dev -o`, `php artisan migrate --force`, `php artisan optimize`.

