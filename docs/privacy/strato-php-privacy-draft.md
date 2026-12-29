# Privacy record: STRATO PHP edition (G07)

> **Engineering final, 11 Dec 2026** (was the 7 Dec 2026 draft). **Not legal advice.** Written by engineering
> (Claude) from the actual database schema and code. Findings P1, P3 and P6 are fixed with automated tests;
> P2 is built and needs the owner's company details; P4 and P5 are owner decisions. Every legal basis and
> retention period below is still a *proposal* until the owner (and, recommended, a privacy adviser) confirms
> it. G07 passes only after the decisions in section 5.
>
> **28 Dec 2026:** the owner agreed to the retention periods (D2, D5, D6 and the new R3, R5 and R6 in section 5). They are built in `app/retention.php`; the privacy page is updated.

## 1. What personal data the PHP edition stores (from the schema)

| Table | Personal data | Purpose | Legal basis (AVG art. 6) | Retention (as built) |
|---|---|---|---|---|
| `users` | e-mail, password hash, role, failed-login counter, lock time, created date, last sign-in (`last_login_at`, new in SQL 14), whether the address is confirmed and when the link was last sent (SQL 21) | User and business accounts | Contract (6.1.b) | Until the user deletes the account, or after 24 months without sign-in (warning e-mail 30 days before, `inactive_warned_at`, SQL 25). Never confirmed address: 30 days |
| `password_reset_tokens` (new in SQL 15) | link to the account, SHA-256 hash of the reset link, created and expiry time | Password reset | Contract (6.1.b) | Valid 60 minutes; deleted after use, with the account, or by housekeeping one day after expiry |
| `user_favorites` | which places a user saved | Favourites feature | Contract | Deleted with the account (cascade) |
| `business_submissions`, `business_claims` | free text, business address and opening hours (optional), contact note, claimant role, linked user | Add or claim a business listing | Contract | Deleted with the account (cascade); a declined one 12 months after the decision |
| `local_events` | event text, linked user | Public events calendar | Contract | The event can stay after account deletion, without the link to the account |
| `listing_photos` (SQL 22) | photo (re-encoded, without GPS and camera data; may show recognisable people), description, linked user | Show a business to visitors | Contract with the owner; legitimate interest (6.1.f) for people in the photo, with the owner's confirmation that they agree and a check by an administrator | Until the owner deletes it, or with the account (cascade); a declined picture is erased at once |
| `partner_orders` | linked user (nullable), `customer_email` (new in SQL 14), billing name, address and optional VAT number (SQL 18), amounts, invoice reference, notes, Mollie payment id | Paid partner placements | Contract + legal obligation (6.1.c, art. 52 AWR) | **7 years**; kept after account deletion, unlinked from the account (P1 fixed) |
| `partner_invoices` (SQL 18) | issued invoices and credit notes: frozen copy of billing details, amounts and invoice number | Bookkeeping | Legal obligation (6.1.c, art. 52 AWR) | **7 years**; never changed, kept after account deletion |
| `listing_correction_tips` | anonymous free text (may accidentally contain names) | Improve listings | Legitimate interest (6.1.f) | Deleted 12 months after review (P3 fixed, `tip_retention_months`) |
| `portal_audit_events` | user id of the actor, action, short summary (no e-mail) | Security and accountability | Legitimate interest | Deleted after 12 months (P3 fixed, `audit_retention_months`) |
| `portal_rate_limits` | HMAC of scope + IP address with `app_secret` | Abuse prevention | Legitimate interest | Deleted after 1 day (P3 fixed) |
| `entry_daily_stats` | none: only counters per listing per day | Owner statistics | n/a | n/a |
| Session files (on STRATO) | session id, user id, CSRF token, sign-in and last-activity time | Keep the user signed in | Strictly necessary / contract | Sign-out, 30 min idle or 12 h (S2) |
| Web server logs (STRATO) | IP address, URL, user agent | Hosting security | Legitimate interest | 6 weeks for access logs, 5 days for error logs, according to [STRATO's help page](https://www.strato.de/faq/hosting/wo-finde-ich-meine-logfiles/); **owner still checks this in the customer login (D6)** |
| Backups (off-STRATO, owner's PC) | everything above | Recovery | Legitimate interest | 8 weekly + 3 monthly (runbook section 3) |

No tracking cookies, no analytics, no third-party scripts: the CSP forbids all scripts, so this claim on the privacy page is enforced technically.

**How the clean-up runs without a cron job:** the first rate-limited request (login, register, tip, API, portal form) after an hour has passed runs `happy_housekeeping()`. Example: on a quiet night nobody logs in, so nothing is deleted; the first visitor who searches via the API at 08:00 triggers the clean-up of everything that expired overnight. A failure is logged and never shown to the visitor.

## 2. Processors (verwerkers)

| Party | Role | What they process | Agreement |
|---|---|---|---|
| STRATO GmbH (Berlin, data centres in Germany) | Processor (hosting, database, e-mail) | everything above | STRATO offers a data processing agreement (Auftragsverarbeitungsvertrag, AVV) in the customer login: **owner accepts and files it (D4)** |
| PDOK / Kadaster (Dutch government) | Receives only the public address of a listing, from our server, to find its point on the map | street, house number, postal code of a published listing; no visitor data | Not needed: open government service. The map itself is drawn by our own server |
| Mollie B.V. (Amsterdam) | Independent controller for payment data (Mollie's own terms) | payer name, IBAN/card data at Mollie, amount, order id | Covered by Mollie's user agreement; no separate processing agreement needed. **Owner keeps a copy of the accepted terms (D4)** |

## 3. Findings and their status

| # | Finding | Status 11 Dec 2026 | Proof |
|---|---|---|---|
| P1 | Deleting an account also deleted its `partner_orders` (ON DELETE CASCADE), against the 7-year fiscal retention. | **Fixed** by `sql/14_privacy_retention.sql`: FK becomes ON DELETE SET NULL, the e-mail at the time of ordering is copied to `customer_email` (also backfilled for existing orders). `/admin/partners` marks such orders "account verwijderd, factuurgegevens bewaard". | Harness 6b + re-run check |
| P2 | Privacy page did not name the controller, legal bases, retention, processors or the complaint right (AVG art. 13). | **Built** (NL + EN): controller block, table with data/purpose/basis/retention, STRATO and Mollie, all rights, Autoriteit Persoonsgegevens, security.txt link. Controller name, address and KvK come from `config.local.php`; **owner supplies them (D1)**. | Harness 2c (3 checks); a11y passes |
| P3 | Audit events and rate-limit rows never cleaned; IP hash unsalted. | **Fixed**: hourly housekeeping (section 1), HMAC key (S3). | Harness 8d |
| P4 | No clean-up of inactive accounts. | **Fixed** (28 Dec 2026): `app/retention.php` warns by e-mail and then deletes; never administrators or owners with a running package, and never without a warning that the mail server accepted. | Harness 8e |
| P5 | STRATO log retention unknown. | The privacy page gives 6 weeks and 5 days (STRATO's help page). **Owner checks it in the customer login (D6).** | - |
| P6 | Free-text fields can contain personal data about third parties. | **Fixed**: hints next to the tip, submission and claim fields ("noem geen persoonsgegevens"), linked with `aria-describedby`; handled tips auto-deleted after 12 months. Moderators delete personal data they still see. | Harness section 3 tip check |

## 4. Data subject rights

| Right | How | Status |
|---|---|---|
| Access (art. 15) / portability (art. 20) | "Mijn gegevens downloaden" on `/account` (JSON, password required; `app/data_export.php`), or e-mail to privacy@happyalmere.nl | Self-service. Respond to e-mails within 1 month. **A new table with personal data must be added to the export.** |
| Erasure (art. 17) | Self-service: My account -> delete | Built and tested. Invoices stay (legal obligation, art. 17.3.b) |
| Rectification (art. 16) | Change password in account; e-mail for anything else | Works |
| Objection / restriction (art. 18, 21) | E-mail | Manual |
| Breach notification (art. 33/34) | Runbook playbook 5c (72 hours to the AP) | Procedure written, not rehearsed |

## 4b. DPIA screening

No special categories of data, no profiling, no large-scale monitoring, no tracking, no children's data on purpose. A DPIA is therefore **not required** (none of the AP's list of mandatory DPIA processing types applies). Owner confirms and records this in `dpia-dpo-screening.md` (D7). A data protection officer (FG) is not required either (no core activity of large-scale monitoring).

## 5. Decisions only the owner can make (G07)

| # | Decision | Recommendation |
|---|---|---|
| D1 | Controller details on the privacy page: legal name (eenmanszaak or company), postal address, KvK number | Fill `controller_name`, `controller_address`, `controller_kvk` in the live `config.local.php`. Without a KvK number yet: your own name + a correspondence address. |
| D2 | Retention periods as built: tips 12 months after review, audit log 12 months, rate limits 1 day, invoices 7 years | **Decided 28 Dec 2026: accepted as built.** |
| D3 | Have a privacy adviser review this page and the privacy page text | Optional for a site this small; recommended once paying partners arrive. |
| D4 | Processing agreements | Accept the STRATO AVV in the STRATO customer login and save the PDF; save a copy of Mollie's terms. |
| D5 | Inactive accounts | **Decided 28 Dec 2026:** delete after 24 months without sign-in, warning e-mail 30 days before; not for administrators or owners with a running package. Built. |
| D6 | STRATO web server log retention | **Decided 28 Dec 2026:** publish 6 weeks (access) and 5 days (error). **Still to do:** check it in the STRATO customer login under Databases en webspace, Statistiek, Logfiles. |
| D7 | DPIA not required | Confirm. |
| R3 | Accounts that never confirm their address | **Decided 28 Dec 2026:** delete after 30 days. Built. |
| R5 | Backups on the owner's PC | **Decided 28 Dec 2026:** 8 weekly + 3 monthly copies on an encrypted disk. The owner deletes older copies by hand. |
| R6 | Declined submissions and claims | **Decided 28 Dec 2026:** delete 12 months after the decision. Built. Declined listing changes and events are not part of this decision and stay with the account. |
