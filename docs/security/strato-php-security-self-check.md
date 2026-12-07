# Security self-check: STRATO PHP edition (G06 groundwork)

> **DRAFT, 7 Dec 2026, written by engineering (Claude), not an independent assessment.** Release gate G06
> asks for an *independent* security test by a qualified person and for every blocker to be resolved.
> This self-check prepares that test: it lists what is in place, where the proof is, and what is still open,
> so the tester does not start from zero. It does not replace the test.

Reference: [OWASP ASVS 4.0.3](https://owasp.org/www-project-application-security-verification-standard/) level 1, the subset that applies to a server-rendered PHP site without file uploads or JavaScript.

## 1. Controls in place (with proof)

| Area | What is in place | Proof |
|---|---|---|
| Passwords | Argon2id (bcrypt cost 12 fallback), minimum 12-character passphrase, lockout after 5 failed attempts, database rate limits per IP | `app/bootstrap.php`, code review. Registration and login are tested (harness section 4); lockout and rate limits have **no automated test yet** |
| Sessions | `__Host-` cookie on HTTPS, `HttpOnly`, `SameSite=Lax`, strict mode, new session id at login; role, deletion and password change are re-checked on **every** request, so a demoted or deleted account is signed out at once (F1) | `happy_current_user()`; harness section 7 (6 checks) |
| CSRF | Token on every POST form, compared with `hash_equals` | harness sections 4–7 |
| Authorisation | Admin routes require role `admin`; business owners can only act on listings they own (F4); partner orders only for own listings | harness sections 4, 7; F4 check |
| Injection | All SQL with prepared statements (only fixed `SELECT 1` outside); all output escaped with `e()` or cast (`(int)`, `rawurlencode`) | code review 7 Dec 2026, 414 `e()` calls in views |
| Browser hardening | Strict CSP (`default-src 'none'`, no script at all), HSTS on HTTPS, `X-Frame-Options DENY`, `nosniff`, `Referrer-Policy no-referrer`, Permissions-Policy | `.htaccess`, `happy_send_security_headers()`; harness section 1 |
| Header spoofing | `X-Forwarded-Proto` ignored unless `trust_forwarded_proto` is set (F6) | harness section 8a |
| Secrets | `config.local.php` blocked by `.htaccess`, not in Git; tip tokens signed with a separate `app_secret` (F8) | harness sections 2, 8b |
| Errors | No stack traces to visitors; logged with a reference id (F3) | harness |
| Payments (after PR #80) | Webhook trusts nothing it receives: it fetches the payment from Mollie and checks status, currency, amount and order id | `verify-mollie-billing.ps1` (27 checks) |
| Dependencies | No Composer packages at all: only PHP 8.3 and its PDO extension (nothing third-party to patch) | `strato-php/` |
| Backups | Full dump of every table, restore proven in CI | `docs/operations/RUNBOOK-STRATO-PHP.md` |

## 2. Open items found in this self-check

| # | Finding | Risk | Suggested fix | Decision by |
|---|---|---|---|---|
| S1 | Admin accounts have a password only, no second factor (MFA). One phished admin password gives full control. | Medium | Add TOTP for the `admin` role, or limit `/admin` to known IP addresses in `.htaccess`. | Owner |
| S2 | No session time-out in the application. A session ends when the browser closes or when PHP's garbage collector removes it, which on shared hosting is not guaranteed. | Low–medium | Sign out after 30 min idle and 12 h absolute (store `last_seen` in the session). | Engineering, small change |
| S3 | Rate-limit keys are an unsalted SHA-256 of the IP address. IPv4 has only 4 billion values, so the hash can be reversed; the table is never cleaned. | Low (also a privacy point, see P3) | Hash with `app_secret` as key, delete rows older than 1 day. | Engineering, small change |
| S4 | No `/.well-known/security.txt`, so a researcher who finds a problem has no official contact. | Low | Add `security.txt` with the security e-mail and an expiry date. | Owner (which address) |
| S5 | No independent penetration test yet. | Blocks G06 | Scope: the 23 pages in the accessibility list, login/register/reset, portal, admin, Mollie webhook. Grey-box, against a staging copy with synthetic data. | Owner hires a tester |

## 3. What a person must do for G06

1. Decide S1–S4 (fix now, or accept with a date, per `docs/governance/residual-risk-policy.md`).
2. Arrange the independent test (S5) and give the tester this page plus `docs/security/security-risk-register.md`.
3. Fix every high/critical result, retest, and record the outcome in `docs/governance/release-evidence-register.md`.
