# NiceShare

**NiceShare** is a self-hosted PHP web application designed for personal use and small groups/friends. It combines **file sharing**, **text/note sharing**, and an **encrypted real-time chat** in a single lightweight deployment with a built-in **First-Run Setup Wizard** (supporting both **MySQL/MariaDB** and **SQLite**) and a unified administration panel.

### Live Demo
Try the running instance at **[https://nicemensclub.com](https://nicemensclub.com)**.

---

## Core Modules

### 1. File Sharing (`index.php`, `upload_file.php`, `view.php`, `serve_preview.php`)
- **Anonymous or Account-Based Uploads:** Share files without registration, or sign in to manage your uploads.
- **Multi-File ZIP Bundling:** Uploading multiple files packages them into a `.zip` archive via `ZipArchive`.
- **Short Clean URLs:** Apache `.htaccess` rewrite rules map `/<7-char>dsy` directly to `view.php?f=...`.
- **Expiration & Download Limits:** Configurable expiry duration and max view/download count (up to 999) with automatic cleanup (`cron_cleanup.php`).
- **CSP-Sandboxed Previews:** `serve_preview.php` serves inline previews with `script-src 'none'`.

### 2. Text & Note Sharing (`index.php`, `share_text.php`, `view.php`)
- **Quick Pastes & Notes:** Share formatted text/code snippets with short URLs (`/<7-char>mtn`), expiration timers, and view limits.
- **Three Protection Modes (Files & Texts):**
  - `0` — Link-only access.
  - `1` — Password-protected (`password_hash` / `password_verify`).
  - `2` — Client-side End-to-End Encrypted (E2EE) via `CryptoJS` before upload.

### 3. Encrypted Chat (`chat/index.php`)
- **Public & Private Rooms:** Group chat (`chat_public_messages`) and direct encrypted messages (`chat_private_messages`).
- **Encryption at Rest:** AES-256-CBC message encryption using the server's generated `SECRET_KEY`.
- **Presence & Abuse Controls:** Online status tracking, user-agent session binding, CSRF verification, and per-IP registration/login rate limiting.
- **Dual-DB Compatible:** Uses `db_pdo()` with portable SQL compatible with both MySQL and SQLite.

### 4. First-Run Setup Wizard (`install.php` / `/setup`)
- Automatically intercepts unconfigured installations and guides setup in 4 steps:
  1. **Environment & Permissions Check** (PHP >= 8.0, `pdo_mysql`, `mysqli`, `pdo_sqlite`, `openssl`, `ZipArchive`, writable paths).
  2. **Database Selection & Live Connection Test** (**MySQL/MariaDB** `utf8mb4` or **SQLite** WAL mode in protected `data/`).
  3. **Initial Admin Account** with full permissions (`admin`, `ALL` pages/tables) and strong `Argon2id`/`bcrypt` hashing.
  4. **Idempotent Schema Creation, Atomic `config.local.php` Generation & Hard Lock (`.installed.lock`)** — locks `/install.php` and `/setup` with HTTP 403 once completed.

### 5. Administration Panel (`admin.php`, `admin/`, `app/auth.php`)
- Role-based access control (`admin` with granular page/table/edit/delete permissions and full-access superadmin) with zero hardcoded accounts.
- Unified **Dispatch** design system (`assets/niceshare.css`) shared across Setup Wizard, File/Text Sharing, Chat, and Admin Panel.
- All internal admin pages are cleanly grouped under `admin/` (`admin/adminpaneli.php`, `admin/dosya.php`, `admin/kullanicilariyonet.php`, `admin/yetkili_yonetim.php`, `admin/mesajlari_yonet.php`, `admin/sohbetadmin.php`, etc.), while core backend libraries live in HTTP-protected `app/`.

---

## Directory Structure

```text
niceshare/
├── index.php                  # File & text sharing home
├── install.php                # 4-step First-Run Setup Wizard (/setup)
├── upload_file.php            # File upload handler
├── share_text.php             # Text paste handler
├── view.php                   # Shared file/text viewer & downloader
├── serve_preview.php          # CSP-sandboxed inline preview
├── result.php                 # Share link result page
├── admin.php                  # Admin login entry (/admin)
├── config.php                 # Environment & config.local.php loader
├── config.example.php         # Manual configuration template
├── cron_cleanup.php           # Expired items cleanup script
├── server.sh                  # Local PHP dev server manager
├── app/                       # Internal core (HTTP access denied)
│   ├── db.php                 # Dual MySQL/SQLite PDO & compatibility layer
│   ├── database.php           # Connection factory & legacy helpers
│   ├── bootstrap.php          # Session, settings & first-run gate
│   ├── auth.php               # RBAC helpers
│   ├── users.php              # User auth & profile queries
│   ├── rate_limiter.php       # Per-IP rate limiter
│   ├── maintenance_check.php  # Maintenance status helper
│   └── security/              # IP/fingerprint blocker & security helpers
├── admin/                     # Admin panel pages (dashboard, files, chat, users)
├── chat/                      # Encrypted public/private chat module
├── assets/                    # Shared Dispatch CSS design system
├── fotolar/                   # Brand assets
└── uploads/                   # Runtime upload storage (gitignored, PHP blocked)
```

---

## Requirements

- **PHP:** 8.0+
- **Required Extensions:** `PDO`, `openssl`, and at least one database driver (`pdo_mysql` + `mysqli` for MySQL/MariaDB, or `pdo_sqlite` for SQLite)
- **Recommended Extensions:** `zip` (`ZipArchive` for multi-file uploads), `mbstring`
- **Web Server:** Apache with `mod_rewrite` and `mod_headers` (or PHP built-in server for local development)

---

## Quick Start

### Option A: Local Development Server
```bash
chmod +x server.sh
./server.sh start        # Starts PHP dev server at http://127.0.0.1:8080
./server.sh status       # Check PID & status
./server.sh logs         # Tail server logs
./server.sh stop         # Gracefully stop managed PID
```
Open `http://127.0.0.1:8080` — you will be redirected to `/install.php` to complete setup.

### Option B: Self-Hosting (VPS / Shared Hosting / InfinityFree)
1. Upload the project files to your web root (`htdocs/` or `public_html/`).
2. Ensure the web root (for initial `config.local.php` & `.installed.lock`), `uploads/`, and `data/` (if using SQLite) are writable by PHP.
3. Visit `https://your-domain.com/` — complete the 4-step wizard at `/install.php`.
   - Alternatively, copy `config.example.php` to `config.local.php`, fill in your database settings, run `db_create_schema()`, and create `.installed.lock`.
4. *(Optional)* Schedule periodic cleanup of expired files/texts:
   ```cron
   */10 * * * * /usr/bin/php /path/to/niceshare/cron_cleanup.php >/dev/null 2>&1
   ```

### Option C: Docker (VPS / Local)
```bash
# SQLite mode (zero-config, single container)
docker compose up -d --build

# Or with MariaDB included
docker compose --profile mysql up -d --build
```
Then open `http://localhost:8080` to finish the 4-step setup wizard.

### Option D: Automatic FTP/FTPS Deploy via GitHub Actions
`.github/workflows/deploy-infinityfree.yml` syncs pushes on `main` using `lftp` while preserving server-side `config.local.php`, `.installed.lock`, `data/`, `uploads/`, and `archives/`. Configure these Repository Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, and `FTP_SERVER_DIR`.

### Cron-Free Lazy Cleanup
On shared hosts without OS cron jobs (such as InfinityFree), `app/bootstrap.php` runs a lightweight timestamp-gated cleanup (at most once per hour) to purge expired files and texts automatically.

---

## Security Notes for Self-Hosters

- **Protected Files:** `.htaccess` denies direct HTTP access to dotfiles, `config.local.php`, `.installed.lock`, `*.sqlite*`, `*.db`, `data/`, and blocks PHP execution inside `uploads/`.
- **Upload Filtering:** `upload_file.php` rejects executable script extensions (`php`, `phtml`, `phar`, `htaccess`, `sh`, etc.) and sanitizes download headers (`Content-Disposition`).
- **Never Commit Secrets:** `config.local.php`, `.installed.lock`, `data/`, `uploads/*`, `.server.pid`, and `.server.log` are ignored via `.gitignore`.
- **Geo-Restriction (`Sadece TR Erişimi`):** Optional country restriction toggleable from the Admin Panel (`app/geo.php`). Uses `O(1)` `HTTP_CF_IPCOUNTRY` when `GEO_TRUST_CLOUDFLARE_HEADER` is enabled in `config.local.php`, or a 6-hour cached lookup with 1.5s timeout on non-Cloudflare servers. Local/LAN IPs and authenticated admins are automatically exempt. Allowed countries are configurable via `GEO_ALLOWED_COUNTRIES` (default: `['TR']`).
- **Maintenance Mode:** Toggleable from the Admin Panel (`bakim_modu_aktif`); blocks public traffic with HTTP `503` / `/maintenance.php` while allowing authenticated administrators full access.
- **No Built-In CAPTCHA:** CAPTCHA/Turnstile has been removed in favor of CSRF protection, per-IP rate limiting, and reverse-proxy/Cloudflare edge protection.

---

## License

This project is licensed under the **GNU General Public License v3.0 (GPL-3.0)** — see the [LICENSE](LICENSE) file for details.

---

*Self-hosted PHP application — File Sharing, Text Sharing & Encrypted Chat.*
