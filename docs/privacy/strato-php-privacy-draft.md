# Privacy groundwork: STRATO PHP edition (G07 draft)

> **DRAFT for review, 7 Dec 2026. Not legal advice.** Written by engineering (Claude) from the actual database
> schema and code, so the privacy lead or adviser can check facts instead of collecting them. Every legal
> basis and retention period below is a *proposal*; the owner and a qualified privacy adviser decide.
> G07 passes only after that review and after the open points P1–P6 are resolved.

## 1. What personal data the PHP edition stores (from the schema)

| Table | Personal data | Purpose | Proposed legal basis (AVG art. 6) | Proposed retention |
|---|---|---|---|---|
| `users` | e-mail, password hash, role, failed-login counter, lock time, created date | User and business accounts | Contract (6.1.b) | Until the user deletes the account; inactive accounts: proposal 24 months after last login, after an e-mail warning (**not built**, see P4) |
| `user_favorites` | which places a user saved | Favourites feature | Contract | Deleted with the account (cascade, working) |
| `business_submissions`, `business_claims` | free text, contact note, claimant role, linked user | Add or claim a business listing | Contract / legitimate interest | Deleted with the account (cascade). Proposal: rejected items after 12 months |
| `partner_orders` | linked user, amounts, invoice reference, notes, Mollie payment id | Paid partner placements | Contract + legal obligation (tax) | **7 years** (Dutch fiscal retention). Today they are deleted with the account: see **P1** |
| `listing_correction_tips` | anonymous free text (may accidentally contain names or phone numbers) | Improve listings | Legitimate interest (6.1.f) | Proposal: 12 months after review |
| `portal_audit_events` | user id of the actor, action, short summary (titles, slugs, no e-mail) | Security and accountability | Legitimate interest | Proposal: 12 months (**no clean-up built**, P3) |
| `portal_rate_limits` | SHA-256 hash of IP address + scope | Abuse prevention | Legitimate interest | Proposal: 24 hours (**no clean-up built**, P3) |
| `entry_daily_stats` | none: only counters per listing per day | Owner statistics | n/a (no personal data) | n/a |
| Session files (on STRATO) | session id, user id, CSRF token | Keep the user signed in | Contract / strictly necessary | Until sign-out or PHP clean-up |
| Web server logs (STRATO) | IP address, URL, user agent | Hosting security | Legitimate interest | Set by STRATO: **check in the hosting contract** (P5) |
| Backups (off-STRATO) | everything above | Recovery | Legitimate interest | 8 weekly + 12 monthly (runbook section 3) |

No tracking cookies, no analytics scripts, no third-party scripts: the CSP forbids all scripts, so this claim on the privacy page is enforced technically.

## 2. Processors (verwerkers) to cover with an agreement

| Processor | What they process | Agreement |
|---|---|---|
| STRATO AG (hosting, database, e-mail) | all of the above | STRATO offers a data processing agreement (Auftragsverarbeitung) in the customer login: **owner to accept and file** |
| Mollie B.V. (after PR #80) | payer name, IBAN/card data at Mollie, amount, order id | Mollie's terms include a processing clause; Mollie is also an independent controller for payment data. **Owner to check and file** |

## 3. Open points found while writing this draft

| # | Finding | Why it matters | Suggested fix |
|---|---|---|---|
| P1 | Deleting an account also deletes its `partner_orders` (database `ON DELETE CASCADE`). | Dutch tax law requires keeping invoice records for 7 years, so the right to erasure does not cover them. | Keep orders, set `user_id` to NULL and store the invoice name/reference on the order. Needs an SQL script + code change; owner and adviser confirm first. |
| P2 | The privacy page does not name the controller (company name, address, KvK), the legal bases, retention periods, processors (STRATO, Mollie) or the right to complain to the Autoriteit Persoonsgegevens. | AVG art. 13 information duty. | Owner supplies company details; adviser approves text; engineering updates `view_privacy()`. |
| P3 | `portal_audit_events` and `portal_rate_limits` are never cleaned up; the IP hash is unsalted (also S3 in the security self-check). | Storage limitation (art. 5.1.e). | Daily clean-up when a request comes in (no cron needed), keyed hash. Small change. |
| P4 | No clean-up of inactive accounts. | Storage limitation. | Owner decides the period; then a warning e-mail + deletion job. |
| P5 | STRATO log retention unknown. | Must be stated in the privacy notice. | Owner looks it up in the STRATO contract. |
| P6 | Free-text fields (tips, submissions) can contain personal data about third parties. | Moderators may see it. | Hint text "do not enter personal data" next to the field (already done for search), and moderators delete such text. |

## 4. Data subject rights: how they work today

| Right | How | Status |
|---|---|---|
| Access (art. 15) | E-mail to privacy@happyalmere.nl; admin exports the user's rows by hand | Manual, works. Respond within 1 month. |
| Erasure (art. 17) | Self-service: My account → delete | Built and tested (harness). See P1 for invoices. |
| Rectification (art. 16) | Change password in account; e-mail for anything else | Works |
| Objection / restriction | E-mail | Manual |
| Breach notification (art. 33/34) | Runbook playbook 5c | Procedure written, not rehearsed |

## 4b. DPIA screening (first view, for the adviser)

No special categories of data, no profiling, no large-scale monitoring, no tracking. A full DPIA is probably **not** required, but the adviser should confirm this and record the screening in `dpia-dpo-screening.md`.

## 5. What a person must do for G07

1. Owner: supply controller details (P2), accept the STRATO processing agreement, check Mollie terms, look up STRATO log retention (P5), choose the inactive-account period (P4).
2. Privacy adviser: review sections 1–4, confirm or change bases and periods, approve the privacy page text.
3. Engineering (after those decisions): P1, P3, P6 code changes and the new privacy page.
