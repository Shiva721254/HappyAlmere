# HappyAlmere — STRATO Normal Hosting Deployment Guide (`https://happyalmere.nl`)

This guide deploys the **PHP 8 + MySQL/MariaDB edition (`strato-php/`)** directly onto **STRATO normal shared webhosting** (`PowerWeb Advanced` / `Hosting Advanced`) with **no VPS**, **no Docker**, and **€0/month extra**.

## Included Features (Verified 37/37 Locally in Apache 2.4 + PHP 8.3 + MariaDB 11.4)
- **R1 Public Almere Guide:** 34 curated Almere spots across all stadsdelen (`Almere Stad`, `Almere Haven`, `Almere Buiten`, `Almere Poort`, `Almere Hout`, `Almere Oosterwold`), warm sunlit cards, 15 inline vector SVG icons, Dutch stem search + category + stadsdeel filters, detail pages with allowlisted official links, `/over`, `/ondernemers`, `/privacy#correctie`, branded Dutch `404`, `/robots.txt`, and `/sitemap.xml`.
- **R2 User Accounts & Saved Favorites:** Zero-JS `/account/register`, `/account/login`, `/account`, Argon2id/bcrypt hashing, 12-char passphrase rule, 5-attempt lockout, DB rate limits, CSRF protection, `__Host-` HTTPS session cookies, Save/Remove Favorites, and AVG/GDPR self-service account deletion.
- **R3 Business Portal & Admin Moderation:** `/portal`, `/portal/aanmelden`, `/portal/claim/{slug}` with withdraw/IDOR protection, and `/admin/moderatie` (`role = 'admin'` only) where approving a submission publishes it **live immediately** into `discovery_entries`.
- **Security Hardening:** `.htaccess` blocks direct HTTP access to `app/` (`403`), dotfiles, and `.sql` files; enforces `CSP default-src 'none'` (zero JavaScript), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, and `HSTS` over HTTPS; 100% PDO prepared statements (`EMULATE_PREPARES = false`).

---

## Step 1 — Set PHP 8.3 & SSL on `happyalmere.nl` in STRATO Klantenlogin
1. Open your **STRATO `PowerWeb Advanced`** package.
2. Go to **Databases & webspace → PHP-versie instellen** → set **PHP 8.3** (or PHP 8.2/8.4) for `happyalmere.nl`.
3. Go to **Beveiliging → STRATO SSL** → ensure **SSL is active** for `happyalmere.nl` and enable **HTTPS automatisch afdwingen**.
4. Go to **Domeinen → Domeinbeheer** → note which webspace folder `happyalmere.nl` points to (e.g. `/happyalmere/`). Keep all MX records untouched so STRATO email (`info@happyalmere.nl` & `privacy@happyalmere.nl`) continues working.

## Step 2 — Create MySQL/MariaDB Database & Import Schema + 34 Almere Spots
1. Go to **Databases & webspace → Databases → Database aanmaken**.
2. Note the 4 values STRATO gives you: **Host** (e.g. `rdbms.strato.de`), **Database name**, **Username**, and your chosen **database secret**.
3. Open **phpMyAdmin** → **Import** tab → upload `strato-php/sql/01_schema_and_seed_almere.sql` → click **Import**.
4. Confirm all 7 tables are created and `discovery_entries` has **34 Almere rows**.

## Step 3 — Create Private `public_html/app/config.local.php`
Copy `strato-php/public_html/app/config.example.php` to `strato-php/public_html/app/config.local.php` (ignored by Git) and fill in your 4 STRATO database values:

```php
<?php
declare(strict_types=1);

return [
    'site_url' => 'https://happyalmere.nl',
    'db_host' => 'rdbms.strato.de',
    'db_port' => 3306,
    'db_name' => 'YOUR_STRATO_DB_NAME',
    'db_user' => 'YOUR_STRATO_DB_USER',
    'db_secret' => 'YOUR_STRATO_DB_SECRET',
    'app_secret' => 'PASTE_64_RANDOM_HEX_CHARACTERS',
    'portal_enabled' => true,
    'allow_indexing' => false,
];
```

- `app_secret` signs the anonymous tip-form tokens. Generate it once with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` (or any password manager, 64 hex characters). It must be at least 32 characters and must **not** be the database password. Without it the tip form on detail pages is hidden.
- Leave `trust_forwarded_proto` unset (false). STRATO serves TLS directly, so PHP sees HTTPS without trusting the client-controlled `X-Forwarded-Proto` header. Only set it to `true` behind a reverse proxy you control.
- Do not set `bootstrap_admin_email` on the live site; promote your admin once in phpMyAdmin (Step 5). The bootstrap only creates a missing account and never re-promotes an existing one.

## Step 4 — Upload `strato-php/public_html/` via SFTP
Connect to `sftp://ssh.strato.de` (port `22`) with FileZilla/WinSCP (enable **Force showing hidden files** so `.htaccess` files upload too!) and upload all contents of `strato-php/public_html/` into your `happyalmere.nl` folder:
- `.htaccess`, `index.php`, `favicon.svg`
- `assets/css/site.css`
- `app/.htaccess`, `app/bootstrap.php`, `app/config.example.php`, `app/config.local.php`, `app/presentation.php`, `app/repository.php`, `app/mollie.php`, `app/schema.php`, `app/i18n.php`, `app/cities.php`, `app/districts.php`, `app/guides.php`, `app/views.php`

## Step 5 — Verify Live & Promote Your Admin Account
1. Visit `https://happyalmere.nl` → all 34 Almere spots render with warm cards and SVG icons.
2. Visit `https://happyalmere.nl/healthz` → returns `{"status":"ok","city":"almere","engine":"php-mysql"}`.
3. Visit `https://happyalmere.nl/app/config.local.php` → returns **`403 Forbidden`**.
4. Register your own account at `https://happyalmere.nl/account/register`, then promote yourself to Admin once in STRATO phpMyAdmin:
   ```sql
   UPDATE users SET role = 'admin' WHERE email = 'jouw@email.nl';
   ```
   The new role applies on your next request (sessions are re-checked against the database), so `/admin/moderatie` opens right away.

## Step 5a — Check the Database Version (`/admin/systeem`)
Every script in `strato-php/sql/` records itself in the table `schema_migrations` when it runs. After each deploy, sign in as admin and open `https://happyalmere.nl/admin/systeem`: it lists which scripts are applied and which are missing. On a database created before 7 December 2026 the table does not exist yet: re-run all scripts once in phpMyAdmin, in number order (they are all safe to re-run and keep existing data). Online Mollie payments stay switched off until `12_mollie_partner_payments.sql` is recorded.

`13_add_almere_underground.sql` (10 December 2026) only adds one listing, the bowling and entertainment centre Almere Underground, so that a search for "bowling" finds both bowling venues in Almere. Run it in phpMyAdmin after the deploy; it is safe to re-run.

`14_privacy_retention.sql` (11 December 2026, G07 P1/P4) keeps partner orders and their invoice e-mail when an account is deleted (7-year fiscal retention; the foreign key becomes `ON DELETE SET NULL`) and adds `users.last_login_at`. **Make a backup first** (`Backup-StratoDb.ps1`), because it changes a foreign key; then run it in phpMyAdmin. It is safe to re-run. The code works before and after the script, so deploying the files first is fine.

## Step 5c — Privacy and security settings (G06/G07, 11 December 2026)
Add to `config.local.php` (all optional; defaults in brackets):
- `'controller_name'`, `'controller_address'`, `'controller_kvk'`: who is responsible, shown on `/privacy` (empty lines are left out).
- `'security_contact'` (`mailto:privacy@happyalmere.nl`): shown in `https://happyalmere.nl/.well-known/security.txt`.
- `'session_idle_minutes'` (30) and `'session_absolute_hours'` (12): sign-out after inactivity / after sign-in. After this deploy every signed-in user has to sign in once more.
- `'audit_retention_months'` (12) and `'tip_retention_months'` (12): automatic clean-up, runs at most once an hour.

## Step 5d — Service e-mail and password reset (22 December 2026)
1. Run `strato-php/sql/15_password_reset.sql` in phpMyAdmin (safe to re-run; only adds a table).
2. In the STRATO customer login, create or choose a mailbox, for example `noreply@happyalmere.nl`.
3. Add to `config.local.php`: `'smtp_host' => 'smtp.strato.de'`, `'smtp_port' => 465`, `'smtp_user'` (the full mailbox address), `'smtp_password'` and `'mail_from'` (the same address). Never put the password in Git or in a chat.
4. Sign in as admin, open `/admin/systeem` and press "Stuur testmail". If it fails, the reason is in the PHP error log on the line with "mail not sent".

Without these settings the site works as before: the "Wachtwoord vergeten?" link stays hidden and no e-mail is sent.

## Step 5e — Two-step login for administrators (22 December 2026)
1. Have an authenticator app ready on your phone (for example Google Authenticator or Microsoft Authenticator).
2. Run `strato-php/sql/16_admin_two_factor.sql` in phpMyAdmin (safe to re-run). It needs `app_secret` (at least 32 characters) in `config.local.php`.
3. Open `/admin/systeem` right away: the site sends you to the set-up page. Scan the QR code, enter your password and the code, and save the recovery codes in a password manager.

Lost phone: sign in with a recovery code. No codes left either: runbook 5f.

## Step 5f — Owners edit their own listing (22 December 2026)
Run `strato-php/sql/17_listing_edits.sql` in phpMyAdmin (safe to re-run; only adds a table). Until then the portal shows the old text box for changes.

## Step 5g — Invoices for partner packages (22 December 2026)
1. Make a backup, then run `strato-php/sql/18_partner_invoices.sql` in phpMyAdmin (safe to re-run; adds columns and two tables).
2. Add to `config.local.php`: `'company_vat_id'` (your btw-identificatienummer) and, for customers who pay by bank transfer, `'company_iban'`. The three `controller_*` lines of step 5c must be filled in too; until all four are set, no invoices are made and the site works as before.
3. **Let your bookkeeper check one test invoice and the VAT rate** (`'vat_rate_percent'`) before the first real sale. With a VAT exemption, set the rate to 0 and put the required sentence in `'invoice_vat_note'`. Ask too whether the series `F-<year>-0001` can start next to your existing invoices.
4. The Mollie **test** key makes invoices in the series `TEST`, marked "TESTFACTUUR", so a test payment does not use a real number.

Never delete or change rows in `partner_invoices` or `invoice_counters`: the numbers must stay consecutive and invoices must be kept for 7 years. Correct a mistake by cancelling the order, which makes a credit note.

## Step 5h — Event times and first-submission details (27 December 2026)
Run `strato-php/sql/19_event_times_and_details.sql` in phpMyAdmin after the files (safe to re-run; adds columns). Then open `/admin/agenda` and check the line "In de agenda" of every recurring event: from now on visitors see those times.

## Step 5i — Map of Almere (27 December 2026)
Upload the folder `assets/map/` (65 SVG files) and the changed files, then run `strato-php/sql/20_map_locations.sql` in phpMyAdmin (safe to re-run). Until the script has run, `/kaart` opens without markers.
Then open `/admin/systeem`, section "Kaart". If addresses still have to be looked up, choose "Zoek adressen op"; this also shows whether the server can reach PDOK (`api.pdok.nl`). Correct the addresses listed under "Niet gevonden" in `/admin/plekken`; the marker appears by itself after saving.

## Step 5j — E-mail confirmation at sign-up (27 December 2026)
Needs working e-mail (step 5d) and `app_secret`. Upload the files, then run `strato-php/sql/21_email_confirmation.sql` in phpMyAdmin (safe to re-run). It switches the feature on for accounts created from then on; existing accounts are not affected.
Check: create an account with an address of your own, open the link and press the button.
To let someone in whose mail does not arrive: `UPDATE users SET email_unconfirmed = 0 WHERE email = '...';`

## Step 5k — Photos of a listing (27 December 2026)
1. Check in the STRATO PHP settings that the extension `gd` is on. Upload the files, including `.user.ini` in the web root (it allows uploads up to 12 MB). If a `.user.ini` already exists there, add the two lines to it instead of replacing it.
2. Run `strato-php/sql/22_listing_photos.sql` in phpMyAdmin (safe to re-run; only adds a table). Until then, and without `gd`, photos stay hidden and the rest of the site works as before.
3. Open `/admin/systeem`, section "Foto's": it says whether photos are on and how large they may be. PHP can take 5 minutes to read a new `.user.ini`.
4. **Use the new `strato-php/tools/dump-database.php` for backups from now on.** The older version damages photos.

New photos wait in `/admin/moderatie`. An approved photo can be taken off the site there as well, for example when someone in the picture objects.

## Step 5l — Listing corrections (27 December 2026)
Upload `app/schema.php`, then run `strato-php/sql/23_listing_corrections.sql` in phpMyAdmin (after 22, safe to re-run). It changes a value only while the old one is still there.

## Step 5m — Terms of sale for partner packages (28 December 2026)
**First let a legal adviser read `/voorwaarden`, and approve the text yourself.** Uploading the files publishes it.
1. Make a backup, upload the files, then run `strato-php/sql/24_order_terms.sql` in phpMyAdmin (safe to re-run; adds one column). Until it has run, orders work but the accepted version is not stored.
2. Add `'company_phone'` to `config.local.php` to show the public phone number in the terms, on `/ondernemers` and on `/privacy`. The `controller_*` lines and `company_vat_id` fill in the company details.
3. Send a test e-mail to `info@happyalmere.nl`: customers cancel through that address.

Raise `HAPPY_TERMS_VERSION` in `app/terms.php` with every change of meaning. Customers with a running package must get an e-mail at least 15 days before.

## Step 5n — Retention of accounts and declined requests (28 December 2026)
Needs working e-mail (step 5d) and `app_secret`.
1. **Check first**, because the new privacy page says so: the STRATO logs go back 6 weeks (customer login, Databases en webspace, Statistiek, Logfiles), and backups older than about 3 months are deleted from your computer.
2. Make a backup. Upload the files, then run `strato-php/sql/25_account_retention.sql` in phpMyAdmin right away (safe to re-run). It adds one column and **switches the automatic deletion on**; until then the site deletes nothing extra.

From then on, at most once an hour: accounts without a confirmed address go after 30 days, declined submissions and claims 12 months after the decision, and accounts without a sign-in for 24 months after a warning e-mail 30 days before. Sign-ins are recorded since SQL 14, so the first warning for inactivity cannot go out before November 2028. Deletions are in `portal_audit_events` (`account.inactive_deleted`, `account.unconfirmed_deleted`).

## Step 5o — Responsibility page and rules for users (30 December 2026)
Files only, no SQL. **Uploading the files publishes `/verantwoordelijkheid` and `/responsibility`**, so approve the text first. The company details come from `controller_*`, `company_vat_id` and `company_phone`.
1. Send a test e-mail to `info@happyalmere.nl`: it is the contact point and the address for reports of illegal content.
2. From then on, for every report: confirm receipt, decide, and e-mail the decision with the reason. If you hide a published listing in `/admin/plekken`, e-mail the owner the reason yourself; the site does not do that.

Change `HAPPY_RULES_DATE` in `app/responsibility.php` with every change of meaning, and tell account holders beforehand.

## Step 5b — Optional: Online Partner Payments via Mollie (R4)
1. In STRATO phpMyAdmin, run `strato-php/sql/12_mollie_partner_payments.sql` (safe to re-run).
2. In the Mollie dashboard (my.mollie.com), enable iDEAL and copy the **test** API key (`test_...`).
3. Add to `config.local.php`: `'mollie_api_key' => 'test_...'` and, if needed, `'vat_rate_percent' => 21`.
4. In a normal browser (Chrome, Edge or Safari), as a verified owner, request a partner package on `https://happyalmere.nl/portal/partner`, finish the Mollie test checkout with status "paid", and check that `/portal` shows "Betaald & actief" and the listing shows the partner badge. Mollie must reach `https://happyalmere.nl/webhooks/mollie` (public HTTPS).
5. Only then replace the key with the **live** key (`live_...`). Without any key, orders stay manual invoices.

## Step 6 — Open to Google Search (1-Line Flip)
When ready for public search indexing, set `'allow_indexing' => true` in `app/config.local.php`, confirm `https://happyalmere.nl/robots.txt` advertises `Sitemap: https://happyalmere.nl/sitemap.xml`, and submit the sitemap in your Google Search Console **Domain** property (`sc-domain:happyalmere.nl`).

## Step 7 — Ongoing Operations (1-Command Deploy & Off-STRATO Backup)
- **Deploy future updates safely (preserves remote `config.local.php`):**
  ```powershell
  powershell -ExecutionPolicy Bypass -File .\scripts\Deploy-Strato.ps1 -SshTarget "stu45915271@59923623.ssh.w1.strato.hosting"
  ```
- **Take an independent off-STRATO gzipped database backup (`artifacts/strato-backups/`):**
  ```powershell
  powershell -ExecutionPolicy Bypass -File .\scripts\Backup-StratoDb.ps1 -SshTarget "stu45915271@59923623.ssh.w1.strato.hosting"
  ```
- **Prove a backup can be restored (monthly restore drill, PowerShell 7 + Docker, never touches STRATO):**
  ```powershell
  pwsh -File .\scripts\Test-StratoBackup.ps1 -BackupFile .\artifacts\strato-backups\happyalmere-<stamp>.sql.gz
  ```
- **Monitoring, restore on live and incident playbooks:** see [`docs/operations/RUNBOOK-STRATO-PHP.md`](../docs/operations/RUNBOOK-STRATO-PHP.md).
