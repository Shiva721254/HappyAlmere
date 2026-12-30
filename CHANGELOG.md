# Governance and integration chronology — 19 November 2026

## Who is responsible for what (30 December 2026)

- New page `/verantwoordelijkheid` and `/responsibility` (`app/responsibility.php`), linked in the footer: what visitors can expect, what they arrange with the business or organiser, company details and contact point, rules for users, and how to report illegal content.
- Sign-up and the forms for places, changes, events and photos say that the rules apply. Listings and events link to the report route.
- An administrator must give a reason when declining, and the e-mail says how to object.
- Texts no longer say "zonder reclame" or "ad-free", because partners can pay for a labelled, highlighted place.

## Data is kept no longer than needed (28 December 2026)

- Accounts without a sign-in for 24 months are deleted, 30 days after a warning e-mail (NL + EN). Signing in once keeps the account. Administrators and owners with a running partner package are left out, and without an accepted warning nothing is deleted.
- Accounts that never confirm their e-mail address are deleted after 30 days; the confirmation e-mail says so. Declined submissions and claims are deleted 12 months after the decision.
- Orders and invoices stay for 7 years, without a link to the account.
- The privacy page names these periods, the backups (about 3 months), the server logs (6 weeks, error logs 5 days) and submitted events, and calls the host by its current name, STRATO GmbH.
- New SQL `25_account_retention.sql`, which also switches the clean-up on.

## Terms of sale for partner packages (28 December 2026)

- New page `/voorwaarden` and the same text as `/voorwaarden.pdf` (`app/terms.php`), with a link in the footer. Prices come from the catalogue that the order form charges. The refund rule: the full amount back until 14 days after the start of a new package, then none.
- The order form has a required checkbox for the terms, and the server refuses an order without it. The accepted version is kept with the order (new SQL `24_order_terms.sql`) and shown on `/admin/partners`.
- `/ondernemers` and `/business` say that the partner prices do not include VAT.
- New optional setting `company_phone`: the public phone number in the terms, on `/ondernemers` and `/business`, and on the privacy page.
- Uploading the files publishes the terms, so the owner decides when.

## Security review fixes (28 December 2026)

- A payment that was refunded or charged back before the package started no longer starts it. Administrators are told to cancel the order.
- `/admin/moderatie` separates "Goedkeuren als eigenaar" from "Alleen wijziging verwerkt", and shows who sent the request and who owns the listing now. Replacing an existing owner needs an extra tick.
- `returnUrl` refuses every control character, so a login link cannot lead to another site.
- Login limits count first and decide afterwards, and one password or code is checked at a time per account, so simultaneous requests get no extra attempts.
- Logging in with an unknown address takes as long as with a known one. The claim form has the same limit as the other forms: 10 in 10 minutes.
- PHP messages are never shown to visitors, whatever the server's own setting is.

## Honest text about paid partners (28 December 2026)

- The page of a listing with an active partner package no longer says "zonder betaalde plaatsing" / "no paid placement" next to the partner label. It now says that the business has a paid partner package, and that this gives no higher place in the search results. Other listings keep their text.
- `/over` and `/about` no longer say that there are no paid placements or sponsored labels at all. They say that search results cannot be bought and that paid partners are always labelled.

## Account password checks and company details (27 December 2026)

- Changing the password and deleting the account now count wrong passwords like the login page does: after five the account is locked for 15 minutes. "Download my data" already did.
- The privacy page shows the VAT ID (`company_vat_id`) with the other company details. Dutch law requires it on a site that sells something.
- `/ondernemers` and `/business` no longer say that there is no paid placement at all: search results cannot be bought, but a partner can have a labelled highlight on a district page.

## Paid packages: nothing gets lost (27 December 2026)

- A renewal now starts when the running period ends. It used to start on the day of payment, so an owner who renewed early lost the remaining time. While a package runs, only the same package can be ordered.
- Cancelling one order keeps the package of another paid order for the same listing. A cancelled order can no longer be activated.
- Administrators get an e-mail and a notice on `/admin/partners` when money needs a decision: paid but not activated, paid after cancelling, wrong amount, refunded or charged back. Before, this was only in the server log or nowhere.
- New slogan and button texts in a request no longer appear at once on a listing with a running package. They are in the notes of the order.

## Online payment: checkout and duplicate payments (27 December 2026)

- Fixed: in Chrome, Edge and Safari the order form and "Nu betalen" did not open Mollie. Those browsers apply `form-action 'self'` of the security policy to the redirect after a form as well. The site now shows a short page that moves on to Mollie, with a button for when that does not happen. The security policy is unchanged.
- Fixed: when Mollie gave an error while the site looked up a running payment, a second payment was started and the first one lost its link to the order. A new payment now starts only when Mollie says that the previous one has ended.
- Coming back from Mollie, the owner sees what really happened: paid, failed or not confirmed yet. A paid package is active at once, also when the webhook is late.

## Backup on PHP 8.5 (27 December 2026)

- The dumper that came with the photos used a constant that PHP 8.5 deprecates. The shell of STRATO runs 8.5, and there the notice could end up between the SQL lines, which makes the backup impossible to restore. The dumper no longer triggers it, and sends any other PHP message to stderr.
- The backup and restore test now runs the dumper the way STRATO does: on PHP 8.5 as CGI, read from standard input.

## Photos of a listing (27 December 2026)

- A verified owner can add up to 3 photos (JPG, PNG or WebP, up to 10 MB) to a listing. Visitors see a photo only after an administrator approved it.
- Every upload is drawn again as a new JPEG of at most 1200 pixels. The original file is never stored, so hidden code, the GPS position and camera data are gone. The content decides what a file is, not its name.
- The owner describes the photo for screen readers and confirms having permission from the maker and from recognisable people.
- Owners delete their photos at any time. A declined photo is erased at once; photos disappear with the account or when the owner is unlinked.
- Photos are stored in the database: part of the backup, the restore test and "download my data", and no folder in the web root is writable for uploads.
- New SQL `22_listing_photos.sql`; needs the PHP extension `gd`. Without either, photos stay hidden.

## E-mail confirmation at sign-up (27 December 2026)

- A new account gets an e-mail with a link (valid for 48 hours) to confirm the address. Until then it can sign in, save favourites and manage the account, but not send in listings, claims, changes, events or partner orders.
- Existing accounts, administrators included, count as confirmed and notice nothing.
- The link opens a page with a button, so mail scanners that open links cannot confirm an address. The link is signed with `app_secret`; nothing extra is stored.
- A new link can be requested every 5 minutes. A completed password reset confirms the address too.
- Without working e-mail settings nobody has to confirm. New SQL `21_email_confirmation.sql`.

## Map of Almere (27 December 2026)

- New page `/kaart` (`/map` in English) with every listing that has an address, filters for category and district, zooming to street level, and a full text list below the map.
- Each listing with a known address shows a small map and a link to places nearby.
- Our own server draws the map as SVG: no JavaScript, no map provider and no change to the security policy. The background comes from open government data (BRT TOP10NL, Kadaster / PDOK, CC BY 4.0), made with `strato-php/tools/build-map-background.py`.
- New and changed addresses are looked up at PDOK (free, no account). A changed address hides the old point at once.
- `/admin/systeem` shows how many listings are on the map and which addresses do not exist.
- New SQL `20_map_locations.sql` with the points of 38 existing listings.
- Fixed afterwards: street names that end in a number. RataPlan Almere Stad ("Markerkant 10", number 30) is now found.
- New SQL `23_listing_corrections.sql`: the point of RataPlan, the new addresses of Marina Muiderzand and Upcyclecentrum, and a closing note (until about June 2027) for the Upcyclecentrum and Recyclingperron Almere Haven. Values changed by hand are kept.

## Event times, decline reason and first-submission details (27 December 2026)

- Recurring events show their stored start and end time next to the note ("Elke zaterdag · 10:00 – 14:00"), so visitors see an edited time right away. The form no longer accepts times inside the note, which kept old times visible.
- "De tijden wisselen per keer" hides the time for events without a fixed one; set for the two repair cafés, the library help desks and the nature walks.
- Search engines get the start in Dutch local time; it was wrongly marked as UTC, one or two hours off.
- A declined event shows the reason to the submitter in `/portal` (and in the e-mail, when e-mail is on).
- The form for a new listing asks for address, postal code and opening hours; approval copies them to the listing.
- New SQL `19_event_times_and_details.sql`. Until it has run, everything works as before.

## Event management (22 December 2026)

- Administrators edit every event at `/admin/agenda/{id}/bewerken`; status and web address stay the same.
- Submitters see their events with status, date and a link in `/portal`; the decision e-mail points there.
- New optional end time and English recurrence note. The three event forms share one set of rules (`app/events.php`), which now also refuses dates that do not exist and texts that are too long.
- No new SQL.

## Invoices for partner packages (22 December 2026)

- A paid partner package gets a PDF invoice with a consecutive number (`F-2026-0001`), after a Mollie payment and after "Markeer betaald & activeer". For a bank transfer an administrator can make the invoice before payment.
- Cancelling an invoiced order makes a credit note. An issued invoice never changes: its contents are frozen in `partner_invoices` and the PDF is made from that copy (`app/invoices.php`, no dependencies).
- Payments with a Mollie test key use the separate series `TEST` and are marked "TESTFACTUUR".
- The order form asks for company name, address and an optional VAT number. Owners download their own invoices in `/portal`, administrators all of them in `/admin/partners`.
- New SQL `18_partner_invoices.sql`; on once `controller_*` and `company_vat_id` are set in `config.local.php`.

## Download my data (22 December 2026)

- Account holders download everything stored with their account as a JSON file on `/account` (AVG/GDPR art. 15 and 20), after confirming their password (`app/data_export.php`).
- Password hash, two-step key and recovery codes are never in the file. Wrong passwords count towards the account lock; each download is in the security log.
- No new SQL.

## Owners edit their own listing (22 December 2026)

- Verified owners change name, description, opening hours, address, website and features of their listing in a form (`/portal/plek/{slug}/bewerken`), in Dutch and English. Nothing is public before approval.
- `/admin/moderatie` shows the live and the proposed value side by side; one click applies only the changed fields. A new proposal replaces the previous one, so an approval always matches what was shown.
- New SQL `17_listing_edits.sql`; the owner gets an e-mail about the decision.

## Two-step login for administrators, G06 S1 (22 December 2026)

- Administrators sign in with their password and a 6-digit code from an authenticator app (TOTP). After SQL `16_admin_two_factor.sql`, the first visit to `/admin` starts the set-up with a QR code made on our own server (`app/qr.php`).
- 8 single-use recovery codes; codes cannot be replayed; five wrong passwords or codes lock the account for 15 minutes; switching it on or off ends all other sessions.
- The key is stored encrypted with `app_secret` (AES-256-GCM), recovery codes as hashes. Lost phone: runbook 5f.

## Service e-mail and password reset (22 December 2026)

- New `app/mail.php`: small SMTP client (TLS with certificate check, no dependencies). Off until `smtp_host` and `mail_from` are set in `config.local.php`; admins can send a test mail from `/admin/systeem`.
- "Wachtwoord vergeten?" (`/account/wachtwoord-vergeten`): single-use link, valid 60 minutes, only its hash is stored (new SQL `15_password_reset.sql`). A reset ends all sessions and lifts a lockout. Limits: 5 requests per IP per 15 minutes, 3 links per account per hour; known and unknown addresses get the same answer.
- Submitters get an e-mail (Dutch and English) when a submission, claim or event is approved or declined; account holders when their password changes.
- Preview has a local test mailbox (`tests/mail-sink`) that never delivers.

## G06 security and G07 privacy: engineering final (11 December 2026)

- S2: sessions end after 30 minutes idle and 12 hours after sign-in (application-enforced); existing sessions sign in once more after deploy.
- S3/P3: rate-limit key is an HMAC of scope + IP with `app_secret`; hourly housekeeping deletes rate-limit rows after 1 day, audit events and handled tips after 12 months (configurable).
- S4: `/.well-known/security.txt` (RFC 9116); other dot-paths stay blocked.
- P1: new SQL `14_privacy_retention.sql`: partner orders survive account deletion (FK `ON DELETE SET NULL`, `customer_email` kept for the 7-year fiscal retention); adds `users.last_login_at` (P4 groundwork).
- P2: privacy page (NL/EN) names the controller (from config), data/purpose/basis/retention table, STRATO and Mollie, all AVG rights and the complaint right at the Autoriteit Persoonsgegevens.
- P6: "no personal data" hints on tip, submission and claim fields.
- 17 new harness checks (256 total). Self-check and privacy record rewritten as engineering finals with owner decisions D1-D3 (G06) and D1-D7 (G07).

## Search: filters no longer hide results, second bowling venue (10 December 2026)

- Home search: when a category, district or practical filter is still selected and the search term finds nothing inside it, the search widens to the whole city and says which filter it dropped (before: "0 plekken" for "bowling" with "Almere Stad" selected).
- Typo-tolerant fallback: two-letter edits only from 8 letters, so "bowling" no longer matches "boating" (Havenkom); exact matches elsewhere beat loose typo matches inside a filter.
- New SQL `13_add_almere_underground.sql`: Almere Underground (Schippergarage 7, bowling, laser game, VR) added to Almere Stad; 7 new search checks in `verify-strato-php.ps1`.

## Release-gate groundwork G10, G13, G14, G06/G07 (7 December 2026)

- G10: backup dumper moved to `strato-php/tools/dump-database.php`, dumps every table (no fixed list), consistent snapshot, completion marker; CI proves backup -> restore -> identical tables; `scripts/Test-StratoBackup.ps1` restore drill.
- G13: axe-core WCAG 2.2 A/AA checks on 23 pages + keyboard skip-link checks in CI; language-switch label fixed (WCAG 2.5.3).
- G14: `docs/operations/RUNBOOK-STRATO-PHP.md` (monitoring, backups, restore, incident playbooks).
- G06/G07 drafts: `docs/security/strato-php-security-self-check.md`, `docs/privacy/strato-php-privacy-draft.md` (need owner and qualified review).

## R4 Mollie partner billing (7 December 2026)

- Partner packages can be paid online via Mollie (iDEAL etc.) when `mollie_api_key` is set; amount incl. VAT; verified webhook activation; "Nu betalen" in the owner portal.
- New SQL migration `12_mollie_partner_payments.sql`; Mollie API test double and `verify-mollie-billing.ps1` (27 checks) in CI.

## Review hardening F6 to F8 (7 December 2026)

- F6: `X-Forwarded-Proto` honoured only when `trust_forwarded_proto` is configured.
- F7: bootstrap admin is created once and never re-promoted.
- F8: tip-form tokens signed with a dedicated `app_secret` instead of the DB password.
- Preview script waits for `/healthz` before tests run.

## Acceptance review remediation (7 December 2026)

- **STRATO PHP edition PRs #66 to #77 recorded** (events, insights, R4 partner tiers, R5 multi-city/API/PWA, fuzzy search); see PROJECT_STATUS.md.
- **F1 fixed (High):** both editions revalidate the signed-in account on every request, so demotion, deletion and password changes apply to existing sessions. New tests in both editions.
- **F5 fixed:** partner orders require verified ownership of the listing, at request and at activation.
- **F4 fixed:** PHP catch-all logs a correlation id and exception without personal data.
- **F2/F9 fixed:** PHP harness runs on Linux; new CI job `verify-strato-php`.
- **Owner decisions:** R5 public API v1 accepted; R4 partner billing stays pending.

## R2 + R3 & STRATO Launch-Readiness Chronology (2 December 2026)

- **PR #62 (`cbdf588`, tag `r1-rc3`):** Added 3-way filter preservation, Dutch OpenGraph metadata, expanded opt-in Almere seed to 34 venues across all stadsdelen, and synced release docs.
- **PR #63 (`47d5b7f`):** Implemented R2 opt-in User Accounts, hardened cookie auth sessions, saved Almere favorites, AVG/GDPR self-service account deletion, and isolated `portal` PostgreSQL schema (`PortalMigrations/InitialPortal`, `happy_portal_app`, `bootstrap-portal.sh`).
- **PR #64 (`99d84db`, tag `r2-r3-rc1`):** Implemented R3 Business Self-Service Portal (`/portal`, `/portal/aanmelden`, `/portal/claim/{slug}`), Admin Moderation Queue (`/admin/moderatie`), audit trail, and least-privilege live catalog publication (`happy_catalog_moderator`).
- **PR #65 (`407131b`, tag `r2-r3-rc2`):** Added fail-closed `Seo:AllowIndexing` toggle, dynamic city-scoped `/sitemap.xml` & `/robots.txt`, and opt-in R2/R3/SEO env hooks in `infrastructure/deploy/compose.prod.yaml`.
- **`feature/strato-php-edition`:** Added zero-dependency STRATO normal shared-hosting PHP 8 + MySQL/MariaDB edition (`strato-php/`) with full R1/R2/R3 parity, 34 Almere venues, Dutch stem search, `.htaccess` security hardening, Apache 2.4 + PHP 8.3 + MariaDB 11.4 Docker preview (`scripts/Start-StratoPhpPreview.ps1`), and 37/37 passing end-to-end tests (`strato-php/tests/verify-strato-php.ps1`).

## R1-rc1 to R1-rc3 Mainline Chronology (23 November – 2 December 2026)

- **PR #55 (`672e392`):** Synchronized `PROJECT_STATUS.md`, `HANDOVER.md`, and `CHANGELOG.md` for `r1-rc1`.
- **PR #56 (`7b77bf6`):** Added 1-command local Docker CI runner (`scripts/Run-LocalCi.ps1`) and documentation (`docs/deployment/local-docker-ci.md`).
- **PR #3 (`a38107d`, tag `r1-rc1`):** Promoted verified `integration/ha-001-v02` into protected `main`.
- **PR #57 (`d3bf063`):** Added isolated local Docker preview (`scripts/Start-LocalPreview.ps1` on `127.0.0.1:8088`) and opt-in curated Almere seed (`infrastructure/deploy/seed-almere-r1-draft.sql`).
- **PR #58 (`9d366ce`, tag `r1-rc2`):** Added `/ontdek/{slug}` detail pages, dynamic Almere stadsdeel filtering (`/?district=...`), and live Dutch FTS relevance ranking on `/`.
- **PR #59 (`4e80dab`):** Added `/Home/Over` (`/over`), full AVG/GDPR `Privacy.cshtml` with `#correctie` takedown channel, `Business.cshtml` FAQ, branded Dutch `404` page, SVG favicon (`/favicon.svg`), and `R1PolishTrustTests`.
- **PR #60 (`649b8ba`):** Added per-category palettes, strictly allowlisted official venue website buttons (`DiscoveryPresentation`), hero quick-search chips, enriched Almere descriptions, and `R1VisualContentPolishTests`.
- **PR #61 (`52fe700`):** Added 15 context-matched inline vector SVG venue icons (`_VenueIcon.cshtml`), warmer sunlit card palette with frosted medallions, and UTF-8 `docker cp` seed loading in `Start-LocalPreview.ps1`.
- **`feature/r1-rc3-final-polish` (2 December 2026):** Added 3-way filter preservation (`q` retained across category pills), Dutch `<meta name="description">` & OpenGraph tags, expanded Almere Poort & Oosterwold seed coverage (34 venues total), and synced `r1-rc3` documentation.

## R1-rc1 Integration Chronology (22–23 November 2026)

All eight R1 engineering PRs merged into `integration/ha-001-v02` (latest merge commit `f1e00fe05e91079bf27893541925824012dcca1a`), with protected `main` (`0e7739d3f72f08b095c3316e6680053ae99915f6`) and `develop` (`c2964eeff4232dd1f925c63af06f8c97c751b161`) preserved untouched pending separate owner release-gate approval on [PR #3](https://github.com/Shiva721254/HappyAlmere/pull/3):

- **PR #48 (`HA-006-A`, `30d0f39`):** Multi-city context foundation (`ICityContext`, `PostgresCityResolver`, `CityContextMiddleware`, isolated disabled/enabled recovery & HTTP suites).
- **PR #46 (`HA-010-A`, `ed45b92`):** 24 security, privacy, DPIA, compliance, and release-governance Markdown documents (`docs/security/`, `docs/privacy/`, `docs/compliance/`, `docs/governance/`).
- **PR #49 (`R1 UX-I01`, `64adb9f`):** Mobile-first, search-first Razor UI refresh (`_Layout.cshtml`, `Index.cshtml`, `_DiscoveryCard.cshtml`, `site.css`) preserving all Playwright 320–1920px accessibility and security invariants.
- **PR #50 (`eaa6d33`):** Synchronized `PROJECT_STATUS.md` and `HANDOVER.md`.
- **PR #51 (`HA-009`, `a72657d`):** Opt-in fail-closed `TrustedProxyConfiguration`, 8 `TrustedProxyTests`, production `Dockerfile`, `compose.prod.yaml`, `Caddyfile`, `postgres-start.sh`, `backup-offbox.sh`, and `docs/deployment/r1-vps-deployment.md`.
- **PR #52 (`1ebdbd9`):** Opt-in live-domain allowlist (`CityResolution:AllowLiveDomains`), `GET /healthz`, 12 `R1LaunchReadinessTests`, and `.github/workflows/container-build.yml`.
- **PR #53 (`1def0b1`):** End-to-end 3-container dry-run hardening (`.dockerignore`, `bootstrap-db.sh`, `10.89.0.0/26` subnet, `web-keys` volume, `ASPNETCORE_HTTP_PORTS=8080`).
- **PR #54 (`HA-005-A`, `f1e00fe`):** PostgreSQL 18 Dutch Full-Text Search (`20261123113902_DutchFullTextSearch` weighted A/B/C `search_vector` + GIN index, `plainto_tsquery('dutch', ...)` ranked search + compound-word fallback, `FullTextSearchTests`, forward/rollback fault verification, `docs/phases/HA-005-A.md`).

## HA-003-A-ARCH-R01 - current remediation (20 November 2026)

**Latest verified implementation: 3714b59d3a9e6af0074072789d57b5ffafb8be1c.** Fresh push44715760735 and PR44715769012 both passed105 disabled /238 enabled tests, recovery, browser/security and dependency checks. Authority-query p95 max7.1313ms <25ms; discovery budgets unchanged and met. Both34-entry original archives were downloaded/content-inspected; all21 PNGs match the visually reviewed reference. HANDOVER.md contains exact metrics, commands, hashes, expiry and retained failed attempts. Subsequent documentation-head CI/submission is identified in Issue#34/PR#32; independent G08/G10 confirmation, G11 owner acceptance and G12 merge are not self-approved. This supersedes progress snapshots below.


This section supersedes prior candidate-status statements below; historical evidence remains historical. Owner decisions D01-D08 and bounded G05-G09 authority are recorded in [Issue #34](https://github.com/Shiva721254/HappyAlmere/issues/34#issuecomment-7025018945). The owner-approved post-download evidence clarification and successful G05 preflight are recorded in [comment 7035023769](https://github.com/Shiva721254/HappyAlmere/issues/34#issuecomment-7035023769).

Branch `feature/ha-003-a`, draft PR #32; exact start `c5b61a362fd35522718401e558961e12d1b24bab`, accepted base `216df25c5656a979fcf67dfe3a16d07d7d66f154`. Exactly thirteen existing paths are authorized; no new tracked files, migrations, dependencies or workflow edits. No merge, public authentication, production data or next milestone. Claude independently reviews G10; G11 owner acceptance and G12 merge authority remain separate.

Actual current changes: expanded the Identity runtime authority query and safe failure cleanup; added lifecycle, cancellation, reopen, all-table DML mutation and separately timed authority-query tests; extended the independent verifier with cross-schema raw/effective ACL, ownership, membership, defaults and routine inventories, mutation cleanup and four-path checks; added bounded post-download ZIP content inspection. Updated existing scoped documentation. No migration, model, dependency, CI or public feature changes. Verification history on 20 November: inventory SQLSTATE22023 corrected with valid acldefault column semantics; role-switch test aligned with fail-closed scalar-true rule; c41e82a passed both fresh CI runs. Prior a6df1ae PR discovery p95 failure (409.0267ms >250ms) is retained without claiming a proven cause. Follow-up3714b59 buffers immutable expected policy/small test records to avoid repeated large JSON serialization; all assertions/samples remain. Fresh follow-up CI passed; independent review remains a gate.


## HA-003-A current execution update

Current branch `feature/ha-003-a`, exact accepted baseline `216df25c5656a979fcf67dfe3a16d07d7d66f154`. [IAM-G04 authorization](https://github.com/Shiva721254/HappyAlmere/issues/28#issuecomment-7023159754) and [approved #28 contract](https://github.com/Shiva721254/HappyAlmere/issues/28) supersede historical execution snapshots below only within the bounded persistence scope. [INT-G12 passed](https://github.com/Shiva721254/HappyAlmere/issues/27#issuecomment-7022990043); [IAM-G05 passed before implementation](https://github.com/Shiva721254/HappyAlmere/issues/28#issuecomment-7023218886).

IAM-A01–02 preflight complete; A03–07 entities/context/migration/roles/minimal DI implemented locally; A08–09 verification in progress; A10 draft PR/handover pending. Identity defaults off, with seven functional tables and separate context/history. Existing catalog/discovery source, migrations, original tests and performance thresholds are preserved. Exact authorized changes remain within the 34-path maximum. [Technical dictionary/runbook](docs/database/identity-foundation.md), [acceptance](ACCEPTANCE.md) and [handover](HANDOVER.md) own detailed evidence. Debug/Release builds pass with zero warnings/errors; 157 enabled .NET tests and all 105 original tests with Identity disabled pass (zero failures/skips). Eleven isolated database rehearsal checks, 42 responsive cases, 190 functional/security assertions and five rate assertions pass. NuGet/npm audits report no known vulnerabilities. Implementation head d4ec551 passed both push and PR CI; actual links/artifacts are in HANDOVER.md. Final documentation-head CI is reported in the GitHub submission ledger. Independent review remains outstanding.

Owner remains migration coordinator and final approval authority; ChatGPT performs independent HA-003-A-ARCH-01 review. No merge, deployment, public auth endpoints, real accounts, business features or later Identity phases. IAM-OPEN-01–10 and IAM-PRE-D01/D02 are approved as recorded in #28; future cryptographic/session/resource policies remain deferred. Final commit, draft PR and push/PR CI are recorded in the GitHub submission ledger after actual synchronization; no self-referential commit hash is fabricated. Historical content below remains intact.

These entries add observed events; older chronological records below are preserved unchanged. Documentation dates do not invent decision dates.

- HA-GOV-001 historical submission 871e7a3 from 3287994 created eleven Markdown navigation/governance records, intentionally skipped database CI under its old scope, and remained draft PR #9; not accepted by Issue #5 closure.
- HA-002-R02 at 6da4b25 received independent ARCH-04 review and [owner development acceptance](https://github.com/Shiva721254/HappyAlmere/issues/21#issuecomment-7021312167) with all eight mandatory future deferrals. Three private/production criteria remain partial.
- PR #6 integrated through ordinary two-parent merge719dbcc; accepted tree 7965cf8 preserved. [INT-G11](https://github.com/Shiva721254/HappyAlmere/issues/22#issuecomment-7022022047) confirms both integrated workflows passed; G08 administrative visibility limitation and G12 governance gate remain.
- HA-GOV-R01: [owner-authorized](https://github.com/Shiva721254/HappyAlmere/issues/23#issuecomment-7022146146) reconstruction of eleven Markdown paths on docs/ha-gov-r01 from exact719dbcc, preserving application/migrations/evidence and historical branch. Adds current status, roadmap, tasks, decision/acceptance indexes and canonical navigation; reconciles five overlapping documents. Fresh unchanged push/PR synthetic CI required, results in Issue #23/new draft PR. No feature, local DB, merge or deployment changes.

## Prior chronological records (historical)

## Current HA-002-R02 verification closure

[Issue #14](https://github.com/Shiva721254/HappyAlmere/issues/14) authorizes bounded verification/evidence work only. See [current report](docs/reports/HA-002-implementation-report.md) and [HANDOVER](HANDOVER.md). Applicable privilege/grant-option checks, independent SQL-only definitions and correction-specific rollback/no-op proof extend verification while preserving existing application/migrations/security/thresholds. No merge, deployment, new features or independent acceptance claim. Earlier entries below retain historical evidence.

## HA-002-R01 ? remediation review candidate, 19 November 2026

- Trusted synthetic city-domain resolution and bounded category translation fallback.
- New forward supported-region and multi-row hierarchy correction; existing migrations retained.
- Exact SQLSTATE/failpoint verification; expanded restored schema/role comparisons and deny-by-default future table grants.
- Committed concurrency, metadata parity, actual EF deep-query plans and safe elapsed-only monitoring tests.
- Current/historical documentation reconciliation and governance integration plan; no merge/deployment or self-acceptance.

# Changelog

Only observed Git history and actual local changes are recorded. Dates use Europe/Amsterdam.

## HA-002-A forward migration - 2026-11-19

- Implement owner-approved six-table catalog and preserved discovery UUID migration without rewriting initial history or modifying the original source database.
- Add bounded filter-bound keyset pagination and explicit catalog/inactive-city constraints; preserve Dutch discovery content and publication behavior.
- Rehearse failure rollback, fresh recovery, restricted backup/restore and separated database roles; add relational/performance evidence and CI coverage.
- Pin original initialization to its baseline; require explicit isolated environment for new application tests. Retain volumes and isolate governance PR #9.
- Independent acceptance remains pending; no identity/business implementation, merge or deployment.

## HA-002-A recovery/design - 2026-11-19

- Add protected synthetic-only PostgreSQL inventory/backup/isolated restore with exact reconciliation and negative input/archive checks; preserve the source and existing migrations.
- Verify 68 existing tests and HTTPS/browser regressions against the restored database; add the same recovery gate to CI.
- Document non-destructive migration mapping for independent review; forward migration, UUID conversion, role changes and pagination remain pending.
- Correct CI baseline-reference portability and record successful Linux recovery/regression workflows for c238b36.
- Record owner-confirmed unavailability of standalone HA-002-ARCH-01; use repository specifications without inventing findings.

## Shared handoff policy - 2026-11-19

- Record GitHub as the shared source of truth, independent ChatGPT review and final owner approval.
- Add root HANDOVER.md with implementation commits, existing evidence, unresolved gaps and the review boundary; extend existing instructions and closure progress record.
- Synchronize only approved scoped changes; preserve requirements/history and prohibit unapproved main merges or production deployments. No runtime changes.

## HA-001-CLOSE - 2026-11-19
- Merge verified foundation through protected PR #2 and preserve an approved checkpoint.
- Reconcile existing PostgreSQL history on integration/ha-001-v02, retaining security/layout/tests; no new database schema or feature.
- Map the supplied HA-002 master against the existing implementation; additional work awaits independent gap review.
- Record the owner's limited residual-risk acceptance and conditional V0.1 approval.
- Correct the unattended Windows CI certificate trust prompt without weakening TLS validation.
- Authorize protected foundation integration and history-preserving reconciliation; additional database features remain out of scope.

## Unreleased - HA-001-R02 - 2026-11-19
- Verify actual loopback listeners and local non-loopback connection rejection; clarify that Host filtering and noindex do not isolate a network service.
- Pin development-only Playwright/Chromium tooling with an npm lockfile and repeatable trusted-HTTPS Windows harness.
- Preserve responsive/security/rate coverage and add a Windows browser CI job with immutable action pins and read-only repository permissions.
- Format compressed Razor, CSS and configuration without changing application behaviour.
- Record the independent audit's 15 findings, future milestones and acceptance decisions in a permanent risk register.
- Verify the actual successful GitHub run for submitted R01 commit 7b6e082; revised R02 remote execution remains pending authorized push.
- No HA-002/HA-003, merge, public deployment or final V0.1 approval.

## Unreleased - HA-001-R01 - 2026-11-19
- Re-execute builds, 33 foundation tests, live security/rate checks and expanded 42-layout browser regression; publish separate fresh evidence and preserve failed sandbox attempts.
- Verify the HappyAlmere GitHub remote and retain independent review/owner approval gates.
- Correct long accepted text wrapping and intrinsic flex/grid sizing without hiding page overflow.
- Centralize category identifiers and reuse the application search-length limit in Razor.
- Partition discovery rate limits by normalized transport IP, preserving 120/minute and zero queue; supply Retry-After when available and ignore spoofed forwarding headers.
- Add peer-isolation, mapped-IP, forwarding-header and valid/tampered CSRF regression tests; expand browser coverage to all seven required widths and long-category boundaries.
- Add permanent engineering guidance, root security documentation, development instructions and acceptance/remediation evidence.
- Pin existing CI actions to verified immutable v6 checkout/v5 setup-dotnet refs and select ubuntu-24.04; remote CI execution is not claimed.
- This entry is not a release or architect/product-owner acceptance.

## V0.1 foundation - 2026-11-19 - ebc99a0
- Added root solution, SDK pin, shared build settings, VS Code tasks/debug profile and CI.
- Established service/repository boundaries, bounded discovery filter and typed view model.
- Strengthened security headers and antiforgery configuration; preserved HTTPS and HSTS.
- Added 31 foundation tests and original five-width browser smoke script.
- Added architecture, security and verification documentation.

## Original source checkpoint - 2026-11-19 - 9637633
- Preserved the original MVC workspace before foundation modifications.

## Branch provenance (not included in this remediation)
The existing develop branch contains bc79fb9 (branch workflow documentation) and
c2964ee (V0.2 database discovery), both dated 2026-11-19. HA-001-R01 branches from
ebc99a0 and does not include or modify those changes. Their existence does not
establish formal V0.1 acceptance. No development history or approval is inferred.

- HA-001-CLOSE reconciliation: 68 local and remote PostgreSQL-backed tests, 42
  responsive cases, 190 security assertions and five rate assertions passed; NUL
  input now returns 400 before database I/O. Draft PR #3 awaits independent review.

- Persisted the supplied independent ARCH-03 decision and consolidated HA-002 database
  specification/18 acceptance criteria at the requested paths. Updated the gap analysis
  with per-criterion source and recorded runtime evidence; no database feature changes.
