# Accessibility check: STRATO PHP edition (G13 groundwork)

> **Status, 7 Dec 2026: automated part done, manual part still open.** G13 needs both. Automated tools find
> only part of the problems (roughly a third of WCAG issues); keyboard and screen-reader testing by a person
> is required before G13 can pass. Engineering target: WCAG 2.2 level AA.

## 1. Automated checks (in CI on every push)

`strato-php/tests/a11y/verify-a11y.cjs` runs [axe-core](https://github.com/dequelabs/axe-core) 4.14.1 in Chromium against the disposable preview, with the rule sets WCAG 2.0, 2.1 and 2.2 level A and AA. A serious or critical violation fails the build; minor and moderate ones are listed for review.

| Pages checked (23) | Result 7 Dec 2026 |
|---|---|
| NL: home, detail page, search results, agenda, district page, guide, about, privacy, business info, login, register | Pass |
| EN (happyalmere.com): home, events, about | Pass |
| Signed in as admin: places list, new place form, agenda, statistics, moderation, partners, my account, business portal | Pass |
| Keyboard: first Tab lands on the skip link, focus ring visible, skip target `#main` exists | Pass |

**Fixed in this change:** the language switch (`EN` / `NL` link in the header) had a screen-reader name that did not contain its visible text ("Switch to English"). Someone using voice control who says "click EN" could not activate it (WCAG 2.5.3 *Label in Name*). The name now starts with the visible text: "EN, switch to English (happyalmere.com)".

Run locally: start the preview, then `cd strato-php/tests/a11y && npm ci && npx playwright install chromium && node verify-a11y.cjs`.

## 2. Manual checks (to do by a person, record results here)

Use the live staging or preview site. For each row write Pass / Fail + a note.

| # | Check | How | Result |
|---|---|---|---|
| M1 | Whole site usable with keyboard only | Tab / Shift+Tab / Enter through home → detail → favourite → login → register → account deletion. No trap, logical order, focus always visible. | |
| M2 | Screen reader, desktop | NVDA + Firefox (Windows) or VoiceOver + Safari (Mac): headings list makes sense, links are understandable out of context, form errors are read out. | |
| M3 | Screen reader, phone | VoiceOver (iPhone) or TalkBack (Android) on home, search and detail page. | |
| M4 | Zoom 200 % and 400 % | Browser zoom; no text cut off, no horizontal scrolling at 400 % on a 1280 px window (reflow). | |
| M5 | Text spacing | Apply the WCAG text-spacing bookmarklet; nothing overlaps. | |
| M6 | Forms | Login, register, tip form, business submission: every field has a visible label, errors say what is wrong and how to fix it. | |
| M7 | Colour | Information is never shown by colour alone (status badges in portal/admin). | |
| M8 | Long Dutch words | Long compound words (for example "Natuurbelevingscentrum") do not overflow on a 320 px screen. | |
| M9 | Partner labels | Paid "Lokale partner" placements are announced as such to screen-reader users, not only shown visually. | |

Tester, date, browser + assistive technology version: _to fill_.

## 3. What still needs a person

- Manual checks M1–M9 above (can be done by the team; about half a day).
- Whether the European Accessibility Act applies to HappyAlmere (small business exemption, which services) is a legal question for the adviser in `regulatory-applicability.md`, not an engineering one.
- An accessibility statement page (toegankelijkheidsverklaring) once M1–M9 are done.
