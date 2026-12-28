# Operations runbook: STRATO PHP edition (happyalmere.nl)

> **Status: groundwork for release gates G10 (recovery) and G14 (operations), 7 Dec 2026.** This runbook is
> written and the backup/restore part is tested in CI, but G14 only passes once the owner has **named the
> people** in section 1, **switched on the monitor** in section 2 and **rehearsed** sections 4 and 5 once.
> Record each rehearsal in the log at the bottom.

## 1. Who does what (fill in before launch)

| Role | Name | How to reach | Backup person |
|---|---|---|---|
| Owner / final decision | _to fill_ | _to fill_ | _to fill_ |
| First responder (site down, errors) | _to fill_ | _to fill_ | _to fill_ |
| Privacy contact (data breach, AVG requests) | _to fill_ | privacy@happyalmere.nl | _to fill_ |
| STRATO account holder (Klantenlogin) | _to fill_ | STRATO support (Klantenlogin → Help & Contact) | _to fill_ |

## 2. Monitoring (what tells us something is wrong)

| Signal | How | Alert goes to | Status |
|---|---|---|---|
| Site and database up | External uptime monitor polls `https://happyalmere.nl/healthz` every 5 min. It answers `200 {"status":"ok"}`, or `503 {"status":"degraded"}` when MariaDB is unreachable. Any free monitor works (for example UptimeRobot or Better Stack); alert after 2 failed checks. | First responder (e-mail + phone app) | **To set up by owner** |
| English host | Same monitor on `https://happyalmere.com/healthz` | First responder | **To set up by owner** |
| TLS certificate | The same monitors warn 14 days before the certificate expires (STRATO renews Let's Encrypt automatically) | First responder | **To set up by owner** |
| Application errors | Every unexpected exception is written to the PHP error log with a reference id (`ref=…`) that the visitor also sees. Read it in STRATO Klantenlogin → Logfiles, or over SSH. Check once a week, and always when a user reports a `ref`. | First responder | Working (since PR #78) |
| Mollie payments | Mollie dashboard e-mails on failed webhooks. A paid order that stays "requested" in `/admin/partners` means the webhook did not arrive (see 5d). | Owner | After PR #80 is merged |
| Schema up to date | `/admin/systeem` lists the SQL scripts that are missing on live | Owner after each deploy | After PR #81 is merged |

## 3. Backups (G10)

**What:** a full SQL dump of every table (the dumper lists tables itself, so new tables are never missed), streamed over SSH to the operator's computer and gzipped. STRATO's own backups are a second, independent copy, not the only one.

**How often:** weekly, before every deploy, and before running any SQL script on live. Keep the last 8 weekly backups plus one per month for 3 months, on an encrypted disk (Windows: check that BitLocker or device encryption is on). Delete older ones by hand, once a month together with the restore drill: the privacy page promises that deleted data is gone from the backups after about 3 months.

```powershell
pwsh -File .\scripts\Backup-StratoDb.ps1 -SshTarget "<stu-account>@<host>.ssh.w1.strato.hosting"
```

The script refuses to save a dump without the completion line `-- HappyAlmere backup complete: N tables, M rows`, so a backup that was cut off half-way is never mistaken for a good one.

**Restore drill (monthly):** prove the newest backup can actually be restored, without touching STRATO:

```powershell
pwsh -File .\scripts\Test-StratoBackup.ps1 -BackupFile .\artifacts\strato-backups\happyalmere-<stamp>.sql.gz
```

It restores into a throwaway MariaDB container and compares the row count of every table with the counts written in the backup. CI runs the same dumper on every push and proves a backup → restore → compare round trip gives identical tables (checksums), including Dutch accented text.

## 4. Restore on live (only after the owner decides)

1. Put the site in maintenance: rename `public_html/index.php` to `index.php.off` and upload a static `index.html` that says "Onderhoud, we zijn zo terug".
2. Take a backup of the current (damaged) state first, so nothing is lost twice.
3. Run the restore drill (section 3) on the backup you plan to use, so you know it is complete.
4. In STRATO Klantenlogin → Datenbanken → phpMyAdmin, select the database, Import → the `.sql` file (unzip first). The dump drops and recreates each table.
5. Delete again every account that was removed after that backup was made; otherwise a deleted person comes back. Compare the `users` table of the backup from step 2 with the restored one: an `id` that is only in the restored table was deleted in between. (Skip this only if the `users` table itself was damaged, and write that in the incident log.)
6. Undo step 1, then check `/healthz`, a detail page, login, and `/admin/systeem`.
7. Write what happened in the incident log (section 6). Measure how long steps 1–6 took: that is your real recovery time.

## 5. Incident playbooks

**5a. Site down or `/healthz` says degraded.** Check STRATO status page and Klantenlogin. If the database is down, STRATO support. If PHP errors, read the error log for the newest `ref=`. If caused by a deploy, redeploy the previous tag (`git checkout strato-shared-v<previous>` and `Deploy-Strato.ps1`).

**5b. Suspected account takeover or admin misuse.** Demote the account in phpMyAdmin (`UPDATE users SET role='user' WHERE email=…`); since PR #78 this signs the account out on its next request. Changing the password also ends all other sessions. Check `portal_audit_events` for what the account did.

**5c. Personal data breach (AVG/GDPR).** Contain first (5b, or take the site offline). Then the privacy contact decides within 72 hours of discovery whether to notify the Autoriteit Persoonsgegevens (Meldloket datalekken), and whether to inform the people affected. Mollie must hear about it as well, within 48 hours of discovery (Mollie User Agreement, article 7.2): that is earlier than the 72 hours. Record every breach in the incident log, also the ones that are not reported.

**5d. Paid partner order not activated.** In Mollie dashboard find the payment, check its status. Mollie retries webhooks; once it arrives the order activates. If the webhook URL is wrong, fix `site_url` in `config.local.php`; for payments made in the meantime, ask Mollie support to resend the webhook or confirm the payment and activate the order by hand in `/admin/partners`.

**5d2. "Betaling vraagt aandacht" (e-mail and `/admin/partners`).** The message says what happened. *Paid but not activated:* fix the cause and press "Markeer betaald & activeer", or refund in Mollie. *Paid after cancelling:* refund in Mollie. *Refunded or charged back:* cancel the order when the package has to stop; that also makes the credit note. *Amount does not match:* compare the payment in Mollie with the order before doing anything.

**5e. Leaked secret** (`config.local.php`, DB password, `app_secret`, Mollie key). Rotate it at the source (STRATO DB password, Mollie dashboard), update `config.local.php`. A new `app_secret` invalidates open tip forms and makes the stored two-step login keys unreadable: administrators sign in with a recovery code, switch two-step login off and set it up again (or use 5f).

**5f. Administrator lost the phone and the recovery codes.** Check first that the request really comes from that administrator. Then run in phpMyAdmin: `UPDATE users SET totp_secret = NULL, totp_last_step = NULL WHERE email = '…';`. The next visit to `/admin` starts the set-up again. Anyone with the password can do that set-up too, so let the administrator do it right away.

## 6. Logs

**Incident log**

| Date | What happened | Impact | Fix | Follow-up |
|---|---|---|---|---|
| | | | | |

**Rehearsal log** (G14 needs at least one entry for section 4 and one for 5a/5b)

| Date | What was rehearsed | Who | Time taken | Problems found |
|---|---|---|---|---|
| 2026-12-07 | Backup → restore → compare (automated, CI and local) | Claude (engineering) | < 1 min | None. Not a substitute for a human rehearsal on the real backup. |
| 2026-12-10 | First live backup (`Backup-StratoDb.ps1`, main @ ea93d12) + restore drill (`Test-StratoBackup.ps1`) on the real backup `happyalmere-20261210-222331.sql.gz` | Owner (ran backup over SSH), Claude (file checks + drill) | ~15 min | None. 13 tables / 702 rows; header, completion marker, per-table counts and DROP/CREATE/INSERT counts consistent; no php-cgi header lines (PR #88 fix confirmed on STRATO); restore PASS 13/13. Note: PowerShell 7 installs as a Store app, so call `pwsh`, not `C:\Program Files\PowerShell\7\pwsh.exe`. Sections 4 and 5 still to rehearse. |
