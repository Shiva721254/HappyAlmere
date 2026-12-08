# HappyAlmere — STRATO Shared Hosting Edition (PHP 8 + MySQL/MariaDB)

Runs **100% natively on STRATO normal shared webhosting** (`PowerWeb Advanced` / `Hosting Advanced`) at **`https://happyalmere.nl`** with **€0 extra monthly server cost** and **no VPS required**.

## Included Features (R1 + R2 + R3)
- **R1 Public Almere Guide:** 34 curated Almere spots across all stadsdelen (`Almere Stad`, `Almere Haven`, `Almere Buiten`, `Almere Poort`, `Almere Hout`, `Almere Oosterwold`), warm sunlit cards with 15 inline SVG icons, combined search + category + stadsdeel filters, detail pages with allowlisted official links, `/over`, `/ondernemers`, `/privacy#correctie`, branded Dutch `404`, dynamic `/robots.txt` & `/sitemap.xml`.
- **R2 User Accounts & Saved Favorites:** Zero-JS registration/login, Argon2id/bcrypt password hashing, 12-char passphrase rule, 5-attempt lockout, DB-backed rate limits, CSRF tokens, `__Host-` HTTPS session cookies, Save/Remove Favorites, and AVG/GDPR self-service account deletion.
- **R3 Business Portal & Admin Moderation:** Self-service `/portal/aanmelden` & `/portal/claim/{slug}` with withdraw/IDOR protection, `/admin/moderatie` queue (strictly `admin` role only) where approving a submission publishes it **live into HappyAlmere immediately**, plus audit log.
- **Security Hardening:** `.htaccess` blocks HTTP access to `app/`, dotfiles, and `.sql` files; enforces `CSP default-src 'none'` (zero JavaScript on every page except the typing practice page, which allows only its own first-party script via `script-src 'self'`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, and `HSTS` over HTTPS; 100% PDO prepared statements.
- **Typing practice (`/typen`, `/typing`):** free typing trainer for young people with Dutch and English texts at three levels, a 30 s / 1 min / 2 min timer, live words per minute, accuracy and mistakes, red marking of wrong characters and a result card with the keys to practise. Runs fully in the browser (`assets/js/typing.js`); nothing is sent or stored. Texts live in `app/typing.php`.

## Quick Deploy to STRATO Shared Hosting (5 Minutes)
1. **Create MySQL/MariaDB database** in STRATO Klantenlogin → *Databases & webspace* → *Databases*, then open **phpMyAdmin** and import `sql/01_schema_and_seed_almere.sql`.
2. **Create `public_html/app/config.local.php`** locally by copying `public_html/app/config.example.php` and filling in your STRATO DB host (`rdbms.strato.de`), database name, username, and secret.
3. **Upload contents of `public_html/`** via SFTP (FileZilla / WinSCP) into your `happyalmere.nl` webroot folder on STRATO (make sure hidden `.htaccess` files are uploaded too!).
4. **Enable STRATO SSL** for `happyalmere.nl` and set PHP version to **PHP 8.3** in STRATO Klantenlogin.
5. **Promote your own Admin account:** Register at `https://happyalmere.nl/account/register`, then run in phpMyAdmin:
   ```sql
   UPDATE users SET role = 'admin' WHERE email = 'jouw@email.nl';
   ```
6. **Go live on Google:** When ready, set `'allow_indexing' => true` in `public_html/app/config.local.php`.

## Local Docker Testing (Apache 2.4 + PHP 8.3 + MariaDB 11.4)
```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\Start-StratoPhpPreview.ps1
powershell -ExecutionPolicy Bypass -File .\strato-php\tests\verify-strato-php.ps1
```
