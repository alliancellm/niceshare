# NiceShare

**NiceShare** is a self-hosted PHP cloud file and text sharing web application with expiration controls, optional password protection, client-side end-to-end encryption (E2EE), view/download limits, an encrypted real-time chat module, and a full role-based administration panel.

---

## Features

### File & Text Sharing
- **Anonymous or Authenticated Uploads:** Share files or text snippets without requiring an account, or register/sign in to manage your shared items.
- **Multi-File Bundling:** Uploading multiple files at once automatically packages them into a `.zip` archive (`ZipArchive`).
- **Short Clean URLs:** Apache `.htaccess` rewrite rules map short IDs (`/<7-char>dsy` for files, `/<7-char>mtn` for texts) directly to `view.php`.
- **Expiration & Auto-Cleanup:** Configurable expiration times (minutes/hours/days) with automatic removal of expired files and texts via `cron_cleanup.php` and `cleanExpiredItems()`.
- **View & Download Limits:** Set a maximum view/download count (up to 999); once reached, items are automatically archived/removed.
- **Safe Inline Previews:** `serve_preview.php` serves previews with strict `Content-Security-Policy` headers (`script-src 'none'`).

### Security & Privacy
- **Three Protection Modes:**
  - `0` — Public (link-only access).
  - `1` — Password-protected (server-side `password_hash` / `password_verify`).
  - `2` — End-to-End Encrypted (E2EE) using client-side `CryptoJS` encryption before upload.
- **CSRF Protection:** Session-based CSRF tokens verified with `hash_equals` on upload, text sharing, and chat endpoints.
- **Rate Limiting:** Database-backed per-IP rate limiting (`rate_limiter.php`) for file uploads (`10 req / 10 min`) and text shares (`20 req / 10 min`).
- **Cloudflare Turnstile:** Optional bot protection toggleable from the `ayarlar` database table.
- **IP & Fingerprint Blocking:** Security logging (`security_logs`, `attack_logs`, `yanlis_girisler`), IP bans (`banned_ips`), and fingerprint bans (`banned_users`) via `blocker.php` and `guvenlik.php`.
- **Maintenance Mode:** Global maintenance toggle (`bakim_modu_aktif`) controlled via `prefix.php` and `maintenance.php` with `god` role bypass.
- **Security Headers:** `.htaccess` enforces `X-XSS-Protection`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Strict-Transport-Security`, and disables directory indexing (`Options -Indexes`).

### Built-in Chat (`chat/`)
- Public and private messaging (`chat_public_messages`, `chat_private_messages`).
- AES-256-CBC message encryption at rest.
- Online presence tracking (`chat_online`), user-agent session binding, and IP action logging.

### Administration Panel
- **Role-Based Access Control (`auth.php`):** Supports `god`, `admin`, and `user` roles with granular `allowed_pages`, `allowed_tables`, `can_edit`, and `can_delete` permissions.
- **Management Modules:**
  - `admin.php` / `adminpaneli.php` — Admin authentication (with brute-force lockout & AES-256-CBC credentials) and main dashboard.
  - `dosya.php` — File & share management.
  - `kullanicilariyonet.php` & `yetkili_yonetim.php` — User and admin account management.
  - `mesajlari_yonet.php` & `sohbetadmin.php` — Support tickets (`gelen_mesajlar`) and chat moderation.
  - `sql_sorgu.php`, `searchalltables.php`, `export_table.php`, `toplusil.php` — Database inspection, search, export, and bulk deletion tools.
  - `yanlisloginleritut.php` — Failed login monitoring.

---

## Tech Stack

- **Backend:** PHP 8+ (`mysqli`, `PDO`, `openssl`, `ZipArchive`)
- **Database:** MySQL / MariaDB (`utf8mb4`)
- **Web Server:** Apache with `mod_rewrite` and `mod_headers`
- **Frontend:** Vanilla HTML5, CSS3 (`assets/niceshare.css`), JavaScript, Font Awesome 6, CryptoJS 4.1.1, Cloudflare Turnstile

---

## Project Structure

```text
niceshare/
├── index.php                  # Main landing page & upload/text sharing UI
├── upload_file.php            # File upload handler (single, multi-zip, E2EE)
├── share_text.php             # Text paste handler (public, password, E2EE)
├── view.php                   # Content viewer, downloader & view-limit archiver
├── result.php                 # Share link result page
├── serve_preview.php          # CSP-sandboxed inline file preview endpoint
├── config.php                 # Database credentials & timezone configuration
├── database.php               # DB connection, schema bootstrap & cleanup helpers
├── prefix.php                 # Global bootstrap, settings loader & maintenance gate
├── auth.php                   # Role-based access control (RBAC) helpers
├── users.php                  # User registration, login & profile queries
├── user_settings.php          # User dashboard & account settings
├── rate_limiter.php           # IP-based rate limiter
├── cron_cleanup.php           # Scheduled cleanup script for expired items
├── blocker.php / guvenlik.php # Security checks, IP/fingerprint blocking
├── admin.php                  # Admin login portal
├── adminpaneli.php            # Main admin dashboard
├── dosya.php                  # Admin file manager
├── chat/
│   └── index.php              # Encrypted public/private chat application
├── assets/
│   └── niceshare.css          # Core stylesheet & theme variables
├── fotolar/
│   └── logo.png               # Brand logo
├── uploads/                   # Uploaded file storage (gitignored)
└── .htaccess                  # URL rewrites, upload limits & security headers
```

---

## Database Schema

`database.php` (`createTables()`) automatically creates all required tables on initialization:

| Category | Tables |
| :--- | :--- |
| **Core Sharing** | `files`, `texts`, `ayarlar` |
| **Users & Auth** | `users`, `admin_hesaplari`, `gelen_mesajlar` |
| **Chat** | `chat_users`, `chat_public_messages`, `chat_private_messages`, `chat_online`, `chat_ip_logs` |
| **Security & Logs** | `rate_limits`, `banned_ips`, `banned_users`, `security_logs`, `attack_logs`, `action_logs`, `admin_giris_loglari`, `yanlis_girisler`, `sistem_analiz`, `non_tr_logs`, `non_tr_logs_iki` |

---

## Installation & Setup

1. **Requirements:**
   - PHP 8.0+ with `mysqli`, `pdo_mysql`, `openssl`, `zip`, and `mbstring` extensions enabled.
   - MySQL 5.7+ or MariaDB 10.3+.
   - Apache with `mod_rewrite` and `mod_headers` enabled (`AllowOverride All`).

2. **Configure Environment & Database:**
   Edit `config.php` or set environment variables (`NICESHARE_DB_HOST`, `NICESHARE_DB_USER`, `NICESHARE_DB_PASS`, `NICESHARE_DB_NAME`, `NICESHARE_SECRET_KEY`, `NICESHARE_TURNSTILE_SECRET`).

3. **Initialize Database Tables:**
   Run `createTables()` from `database.php` once (or import your existing schema) to create all tables and default settings.

4. **Directory Permissions:**
   Ensure the web server has write permissions to `uploads/` and `archives/`.

5. **Set Up Cron Cleanup (Recommended):**
   Schedule `cron_cleanup.php` to automatically purge expired files and texts:
   ```cron
   */10 * * * * /usr/bin/php /path/to/niceshare/cron_cleanup.php >/dev/null 2>&1
   ```

6. **Security Hardening (Production):**
   - Set a strong random `NICESHARE_SECRET_KEY` environment variable (or update `SECRET_KEY` in `config.php`).
   - Set `php_value display_errors Off` in `.htaccess` for production deployments.
