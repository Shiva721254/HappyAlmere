# Security self-check: STRATO PHP edition (G06)

> **Engineering final, 11 Dec 2026** (was the 7 Dec 2026 draft). Written by engineering (Claude), **not an
> independent assessment**. Every finding S1-S5 now has a code fix with an automated test, or a proposed
> owner disposition with a reason and an expiry date. Release gate G06 still needs (a) the owner's decisions
> in section 3 and (b) the independent test S5: under `docs/governance/residual-risk-policy.md` no agent can
> accept a residual risk or pass the gate.

Reference: [OWASP ASVS 4.0.3](https://owasp.org/www-project-application-security-verification-standard/) level 1, the subset that applies to a server-rendered PHP site without file uploads or JavaScript.

## 1. Controls in place (with proof)

| Area | What is in place | Proof |
|---|---|---|
| Passwords | Argon2id (bcrypt cost 12 fallback), minimum 12-character passphrase, lockout after 5 failed attempts, database rate limits per IP | `app/bootstrap.php`, code review. Registration and login are tested (harness section 4); lockout and rate limits have **no automated test yet** |
| Guessable passwords (30 Dec 2026) | A common word with digits or symbols around it is refused as a new password | `happy_passphrase_is_guessable()`; harness 7f |
| Administrator alerts (30 Dec 2026) | E-mail and log entry for every administrator sign-in, and when five wrong attempts lock the account | `happy_admin_login_notice()`; harness 7f |
| Sessions | `__Host-` cookie on HTTPS, `HttpOnly`, `SameSite=Lax`, strict mode, new session id at login; role, deletion and password change are re-checked on **every** request, so a demoted or deleted account is signed out at once (F1); signed out after 30 min idle and 12 h after sign-in (S2) | `happy_current_user()`, `happy_session_within_time_limits()`; harness sections 7a-7d (9 checks) |
| CSRF | Token on every POST form, compared with `hash_equals` | harness sections 4–7 |
| Authorisation | Admin routes require role `admin`; business owners can only act on listings they own (F4); partner orders only for own listings | harness sections 4, 7; F4 check |
| Injection | All SQL with prepared statements (only fixed `SELECT 1` outside); all output escaped with `e()` or cast (`(int)`, `rawurlencode`) | code review 7 Dec 2026, 414 `e()` calls in views |
| Browser hardening | Strict CSP (`default-src 'none'`, no script at all), HSTS on HTTPS, `X-Frame-Options DENY`, `nosniff`, `Referrer-Policy no-referrer`, Permissions-Policy | `.htaccess`, `happy_send_security_headers()`; harness section 1 |
| Header spoofing | `X-Forwarded-Proto` ignored unless `trust_forwarded_proto` is set (F6) | harness section 8a |
| Secrets | `config.local.php` blocked by `.htaccess`, not in Git; tip tokens signed with a separate `app_secret` (F8) | harness sections 2, 8b |
| Errors | No stack traces to visitors; logged with a reference id (F3) | harness |
| Payments (after PR #80) | Webhook trusts nothing it receives: it fetches the payment from Mollie and checks status, currency, amount and order id | `verify-mollie-billing.ps1` (28 checks) |
| Abuse protection | Database rate limits per scope; key is an HMAC of scope + IP with `app_secret` (S3); rows older than 1 day removed by the hourly housekeeping | `happy_rate_limit_bucket()`, `happy_housekeeping()`; harness section 8d |
| Disclosure | `/.well-known/security.txt` (RFC 9116) with contact and a rolling expiry date; all other dot-paths stay blocked (S4) | `index.php` route 2b, `.htaccess`; harness section 2b |
| Dependencies | No Composer packages at all: only PHP 8.3 and its PDO extension (nothing third-party to patch) | `strato-php/` |
| Backups | Full dump of every table, restore proven in CI | `docs/operations/RUNBOOK-STRATO-PHP.md` |

## 2. Findings and their status

| # | Finding | Risk | Status 11 Dec 2026 | Proof |
|---|---|---|---|---|
| S1 | Admin accounts had a password only, no second factor (MFA). | Medium | **Built 22 Dec 2026**: TOTP is mandatory for every `/admin` page once SQL 16 is applied; encrypted key, single-use codes, 8 hashed recovery codes, shared lockout with the password. Effective on the live site after the owner deploys it and completes the set-up. | Harness 7f |
| S2 | No session time-out in the application. | Low-medium | **Fixed.** Signed out after 30 min without a request and 12 h after sign-in, regardless of PHP's garbage collector. Sessions from before this change count as expired (everyone signs in once more after the deploy). Configurable: `session_idle_minutes`, `session_absolute_hours`. | Harness 7d (3 checks) |
| S3 | Rate-limit keys were an unsalted SHA-256 of the IP address (reversible by brute force); the table was never cleaned. | Low | **Fixed.** HMAC-SHA256 with `app_secret` (falls back to the old hash only when `app_secret` is missing, so rate limiting never switches off). Rows older than 1 day deleted by the hourly housekeeping. | Harness 8d (2 checks) |
| S4 | No `/.well-known/security.txt`. | Low | **Fixed**, contact `mailto:privacy@happyalmere.nl` by default (config `security_contact`). Owner confirms the address (D2). | Harness 2b (4 checks) |
| S5 | No independent penetration test yet. | **Blocks G06** | **Open, owner action** (D3). Scope below. | - |

### Scope for the independent test (S5)

Grey-box, against a staging copy with synthetic data (`scripts/Start-StratoPhpPreview.ps1` gives one in minutes), not against the live site:
the 23 public pages in the accessibility list, register/login/password change/account deletion, `/portal` (submissions, claims, partner orders), `/admin/*`, the Mollie webhook `/webhooks/mollie`, the public API `/api/v1/*`, `.htaccess` file protection and `security.txt`.
Give the tester this page and `docs/security/security-risk-register.md`. Expected effort: 1-2 days. Options: a freelance tester with OSCP/CEH or a small Dutch security firm; a student pentest from a university of applied sciences (for example as a project assignment) is a cheaper option if a qualified supervisor signs the report.

## 3. Decisions only the owner can make (G06)

| # | Decision | Recommendation | Why |
|---|---|---|---|
| D1 | S1 admin MFA: build TOTP now, or accept the risk until a date | **Build TOTP** (about half a day of work; works with any authenticator app; no extra costs) before the first live partner payment. If you accept instead: expiry **1 March 2027**. | The admin account can publish content and activate paid packages; a password alone is the weakest point left. |
| D2 | S4 contact address in `security.txt` | Keep `privacy@happyalmere.nl`, or create `security@happyalmere.nl` (STRATO mail) and set `security_contact`. | A researcher needs an address that someone reads. |
| D3 | S5 who does the independent test, and when | Book it after the S1 decision, before you advertise partner packages. | Required by G06; nobody can waive it. |

## 4. What happens after the test

1. Fix every high/critical result, retest, and record the outcome in `docs/governance/release-evidence-register.md`.
2. The owner signs off remaining medium/low results with an expiry date (residual-risk policy).
3. Only then mark G06 PASSED in `docs/governance/production-release-gates.md`.
