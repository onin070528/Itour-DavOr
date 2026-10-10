# DTA-1 Arrival Recording — Verification Record

Verification date: 2026-10-10. Scope: Record Arrival (Manual Entry), public QR Check-in, Arrival Records (verification workflow), monthly report safeguards, and the official report outputs, as aligned with DOT Form DTA-1 (Tourism Attraction Visitor Record).

Reference form: `reports-templates/Form DTA-1  Tourism Attraction Visitor Record.xlsx`. Place of residence: under "Philippines" — This City/Municipality, Other City/Municipality, Other Province — and Foreign Country Residence, each Male / Female / Total. Form note: "Total number must be reported. Sex and Residence entries are optional."

## 1. How the browser checks were run

- Headless Google Chrome, driven over the Chrome DevTools Protocol by small Node scripts (no new project dependency; nothing added to `package.json` or `composer.json`).
- A throwaway PHP server on port 8010 using a **disposable SQLite copy**, migrated and seeded for the run. The development database `itour_db` was never used (its arrival count was checked before and after).
- Sign-in was done by creating a session for a seeded user directly in the disposable database (no passwords, no Turnstile).
- Viewports: desktop 1366×900; phones 390×844 and 360×800 (mobile emulation, touch enabled).
- Evidence (scripts, screenshots, generated PDFs and Excel files) is kept outside the repository at `C:\Users\tinoy\itour\verification-evidence\2026-10-10-dta1-arrival-recording\`. Files named `pdf_*` and `d_record.png` show the state **before** the fixes in section 3; `pdf2_*` and the other screenshots show the fixed state.

## 2. Results

| Area | Checked | Result |
|---|---|---|
| Manual Entry | Live summary and completeness, breakdown larger than the total blocks submit, saved values, form reset | Pass |
| Duplicate protection | Triple-click submit; the same request sent twice with one submission key | Pass — one record |
| QR Check-in (phone) | Counters, conditional province/country fields, client-side over-total guard, success step, "Register Another Group" | Pass — saved as Pending |
| Arrival Records | Filters, record-count cards, details modal (DTA-1 table, history, overlap hint), Approve, Return (reason required), Resubmit, Edit on Behalf | Pass |
| Monthly report | Draft counts Manual Entries and approved QR only; pending QR blocks submission; returned QR is excluded and does not block | Pass |
| Report locks | No edit/approve/resubmit after submission; direct edit URL redirected; recording into a locked month refused | Pass |
| Late QR Check-in | Pending registration in a submitted/verified month can only be returned, with a reason; the report is unchanged | Pass |
| Report chain | Establishment → LGU review/verify → consolidate → PTO approve | Pass |
| Official outputs | A4 preview, PDF (establishment and PTO), Excel (municipal and provincial) with "Not Specified" columns | Pass |
| LGU paper report | Required total, optional breakdown, over-total breakdown rejected, Not Specified in preview | Pass |
| Authorization | PTO / LGU / other-establishment / other-municipality / signed-out access to arrival and report routes | Pass — 403 or login redirect; denials security-logged |
| Layout | No horizontal overflow; every QR counter button tappable and inside its cell at 390 and 360 px | Pass |

## 3. Defects found and fixed during verification

1. Record Arrival's live summary never updated: Alpine started before the script's constants were initialised.
2. QR form on phones: the Female counter was clipped by the card edge and the age-group buttons were 16 px wide.
3. Excel export wrote zero figures as blank cells.
4. The PDF cut off the last "Not Specified" column on A4.
5. The monthly report page did not say that pending QR check-ins block submission until Submit was pressed.
6. A resubmitted record still showed its old reason as the current "Return reason".

Each fix has a regression test in `tests/Feature/ArrivalVerificationTest.php` (section "Regressions found in browser verification").

## 4. Testing limitations

- **No automated browser tests in the suite.** The project has no browser-testing dependency (adding one, such as Pest's browser plugin, needs approval). The JavaScript and layout fixes are guarded by source and markup tests, which check the fixed structure but do not execute JavaScript or measure layout. The browser scripts in the evidence folder are not part of the repository or of `php artisan test`.
- **Emulated phones, not real devices.** Phone checks used Chrome's mobile emulation. Real-device checks (iOS Safari, Android Chrome, different font sizes) have not been performed.
- **PDF text is not machine-checked.** DomPDF subsets its fonts, so the PDFs were checked as valid files and visually (rendered in Chrome); their text was not extracted.
- **Single browser engine.** Only Chromium was used.
- **Overlap hints are a heuristic.** A Manual Entry and a QR Check-in on the same date with the same lead name or the same total are flagged for staff review; the data cannot prove two records are the same visitors, so nothing is merged automatically.

## 5. Re-running the checks

1. Create an empty SQLite file outside the project and point `DB_DATABASE` in the evidence folder's `scripts/env.sh` at it (never at `itour_db`).
2. `source scripts/env.sh`, then from the project root: `php artisan migrate --force` and `php artisan db:seed --force`.
3. From `public/`: `php -S 127.0.0.1:8010 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`.
4. Run the scripts with Node 22 (`node s4_qr.mjs`, and so on). Screenshots are written to `scripts/out/`.
