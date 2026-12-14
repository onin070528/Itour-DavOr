# iTOUR — Technical Debt

Known shortcuts and inconsistencies that work today but should be cleaned up. Each item gives where it is, why it matters, and a suggested fix. Nothing here is a security hole; security issues are fixed immediately, not listed.

Last reviewed: 2026-12-09 (Explore page enhancements, Phase 4).

Status summary: items 4, 5 and 10 are **fixed** (see each item). Item 11 was found while fixing item 4. Item 12 was added with the event form improvements (2026-12-09). Item 13 records legacy status values and needs no change (2026-12-12). Everything else is open.

---

## 1. Home and Explore show different labels for the same category

The same stored `category` slug is labelled two ways. Home and the directory pages use `TourismCatalog::categories()`; the Explore page (chips, cards, table, map list) uses `TourismCatalog::exploreCategories()`. The Find Near Me panel builds its own labels from `tbl_categories.cat_name`.

| Slug | Home / directory (`categories()`) | Explore (`exploreCategories()`) | Find Near Me (`cat_name`) |
|---|---|---|---|
| `destinations` | Tourist Destinations | Tourist Destinations | Destinations (shortened in `find-near-me.blade.php`) |
| `restaurants` | Restaurants | Food & Dining | from `cat_name` |
| `transportation` | Transportation | Tourist Transport | from `cat_name` |
| `tour-guides` | Tour Guides | Travel & Tours | from `cat_name` |
| `local-delicacies` | Local Delicacies | Others | from `cat_name` |
| `others` (stored, no entry in either list) | raw slug `others` from `categoryLabel()`, icon falls back to `ti-photo` | Others (through `EXPLORE_CATEGORY_ALIASES`) | from `cat_name` |
| `farm-agri-tourism`, `wellness-spa`, `recreation-activities`, `mice-events` | not listed | listed; no listing uses these slugs yet, so the chips show 0 | — |

Why it matters: a tourist sees "Restaurants" on Home and "Food & Dining" on Explore for the same places, and the manuscript has to explain two vocabularies.

Suggested fix: choose one set of public labels (the PTO decides), keep it in one place (`TourismCatalog`), and let Home, Explore and Find Near Me read from it. The `others` slug should get a real entry in that list.

## 2. The modal field list is duplicated in `LandingController`

`LandingController::MODAL_FIELDS` (private constant) and `TourismCatalog::PUBLIC_MODAL_FIELDS` hold the same list of fields sent to `x-listing-details-modal`. Explore uses the `TourismCatalog` copy; Home kept its own because Home was out of scope for the Explore work.

Why it matters: a field added to one list and not the other makes the modal differ between Home and Explore, or exposes a field on one page that was meant to stay private.

Suggested fix: delete `LandingController::MODAL_FIELDS` and use `TourismCatalog::PUBLIC_MODAL_FIELDS`. The existing Home tests cover the modal.

## 3. Listing cards do not show photo credits

Event cards, event pages and the listing detail pages show the photo credit badge (`x-photo-credit-badge`). The listing cards on Home and Explore, and the curated-row cards, do not. The exception is the borrowed municipality photo on an Explore card, which shows its credit and the "Representative photo · {Municipality}" label.

Why it matters: credited photos (licensed or borrowed with permission) appear on cards without attribution.

Suggested fix: add a small credit badge to the card image, linking to the detail page where the full credit is shown. Check that it does not cover the category badge at 360px.

## 4. The floating Ask Ori launcher covers content on small screens — FIXED on Explore (commit 27ed379)

The launcher's stylesheet anchors it to the bottom-right corner. (The top-left position seen in the Phase 4 full-page screenshots came from the capture tool resizing the viewport, not from normal use.) Measured at 360px on Explore, the launcher did cover header content in two real cases: on short screens (560 to 600px of visible height) it sat over the end of the "Find places near me" bar, and after a rotation it stayed pinned over the search form (see item 11).

Fix: on phones, `resources/js/explore_ori_clearance.js` fades the launcher out while it would cover the Explore header content (title, listing count, search form, Find Near Me panel), and brings it back once the header scrolls away. It never moves Ori, stops once the visitor drags Ori somewhere, and runs only where `[data-explore-header]` exists. Ori on every other page is unchanged.

## 5. The Explore header band loads a 1920px image on phones — FIXED (commit 27ed379)

`components/explore/header-strip.blade.php` used `slide4-1920.webp` (378 KB) at every width. No smaller tracked copy of that photo exists (`slide4-portrait.webp` is untracked and 281 KB; see item 6).

Fix: a `<picture>` source gives phones (up to 767px) the existing, tracked `pujada-bay.jpg` (1280px, 134 KB), cropped to its darker lower part with a slightly stronger overlay so white text keeps at least 4.5:1. Tablets and desktops keep `slide4-1920.webp`. If the same photo is wanted on phones, add a tracked 1280px copy of slide4 and point the source at it.

## 6. Hero portrait images are not tracked in git

The Home hero refers to `*-portrait.webp` files under `storage/app/public/itour-images/` (`hero-dahican-sunrise-portrait.webp`, `slide1-portrait.webp`, `slide3-portrait.webp`, `slide4-portrait.webp`, `slide5-portrait.webp`). `components/hero-section.blade.php` builds each slide's `<source media="(max-aspect-ratio: 3/4)">` from them, and `tests/Feature/TestingReadinessTest.php` checks that they exist. The reference and the test were committed in `32326a4`, but the image files never were. They exist only in the working tree and are not gitignored (`storage/app/public/.gitignore` allows `itour-images/**`). So a fresh checkout fails that test and shows a broken hero on portrait screens.

Suggested fix: commit them with the other `itour-images` files, or copy them during deployment, and add them to the deployment checklist.

## 7. The Explore showcase loads every published listing on each request

`App\Services\ExploreShowcase` reads all publicly visible listings and their published images (two queries) to build the municipality tiles, the curated rows and the fallback photos in memory. This is fine at province scale (hundreds of listings). The work order said not to cache yet.

Suggested fix: if the directory grows into the thousands, cache the pool for a few minutes and clear it when a listing or image is published, unpublished or archived.

## 8. Explore keeps an eager-load it may not need

`ExploreController` still eager-loads `categoryRecord` for the grid. The showcase pool in `ExploreShowcase` builds the same card entries without it, and the query-count test shows no extra queries there. So the Explore grid may no longer need it now that labels come from `exploreCategories()`.

Suggested fix: confirm that no grid field reads `categoryRecord` (for example `Listing::categoryName()`). If none does, remove the eager-load (one query less per page).

## 9. Two near-identical image fallback paths

`x-listing-photo` now has three branches: the listing photo, the borrowed municipality photo (`fallbackUrl`), and the category icon placeholder. The municipality tiles have their own branded placeholder markup.

Suggested fix: if a third caller needs a placeholder, move the placeholder into one small component.

## 10. Role-check refusals are not written to the security log — FIXED (commit b97670c)

Fixed: `EnsureUserHasRole` now calls `SecurityLogger::accessDenied()` (ability `role_required`, with the user's role, the required roles and the route name; never the query string or request data) before the unchanged 403. `tests/Feature/RoleMiddlewareDenialLoggingTest.php` covers it. Original finding:

`App\Http\Middleware\EnsureUserHasRole` (the `role:` middleware) refuses a user with the wrong role with `abort_unless(..., 403)` but does not call `SecurityLogger`. So an LGU user who opens a PTO-only URL directly (for example `/pto/travel-tips` or `/pto/events`) gets 403, but no row is written to `tbl_security_logs`. Policy denials are logged (`Gate::after` → `SecurityLogger::lguPolicyDenied()`), which covers cross-municipality and LGU-archive attempts.

Why it matters: CLAUDE.md section 5 lists "a direct LGU request for a PTO-only action" as a denial to record. This is older than the Explore work and affects every `role:`-protected route.

Suggested fix: in `EnsureUserHasRole`, call `SecurityLogger::accessDenied()` before the 403, with the role ability (for example `role:pto_administrator`) and no request data. This changes every protected route, so it needs approval and a regression test.

## 11. Ori stays pinned where a resize leaves it, on every page

`resources/js/ori_widget.js` calls `clampInPlace()` on every window resize. That replaces the stylesheet's bottom-right anchor with a fixed left/top position. After a phone rotation (portrait, landscape, portrait) the launcher stays at its landscape height (y 243 at 360x640) instead of returning to the corner, so it can sit over page content. On Explore, item 4's fix hides it while it would cover the header. On other pages it stays where it was left.

Suggested fix: in `ori_widget.js`, remember whether the visitor has dragged the launcher. If not, clear the inline left/top on resize so the corner anchor applies again. This changes Ori on every page, so it needs approval.

## 12. Apply the preview side panel pattern to the Activities, Announcements and Directory forms (future)

The event and travel tip forms now have a guidance panel: a live preview of the public card, the steps after saving, a "Make it engaging" checklist, and the save buttons. It sits beside the form from 1280 px and is a collapsible "Preview" section on smaller screens (`resources/js/form_preview_panel.js`, `x-dashboard.form-save-actions`, `x-event-card` and `x-explore.travel-tip-card` in preview mode). The Activities, Announcements and Tourism Directory forms still use a single column with no preview.

Why it matters: content managers see how an event will look before saving, but not an activity, an announcement, or a listing. The forms now behave differently.

Suggested fix: give `x-activity-tile`, the announcement banner, and the listing card the same `preview` mode and data-preview hooks, then reuse the panel layout and `form-save-actions`. Each form's workflow and buttons differ (the listing form uses `ListingPublishWorkflow`), so do one form at a time, each with its own tests.

## 13. Legacy status values kept for compatibility (2026-12-12)

Three stored status values are defined in code but are not part of the current workflows. They stay as they are: they are not removed, renamed or migrated, and no stored value changes. They are documented here so that new work, such as the planned action-required counts, does not treat them as live workflow states.

| Value | Defined in | Written today? | How the code reads it |
|---|---|---|---|
| Municipal report `DRAFT` | `MunicipalReport::STATUS_DRAFT` (`tbl_municipal_reports.mrp_status`) | No. The column defaults to `SUBMITTED`, and the LGU's consolidate action (`Lgu\MonthlyReportsController::consolidate()`) writes `SUBMITTED` directly. | Nothing checks for it. If a row ever had it, the PTO lists (`Pto\MunicipalReportsController::statusLabel()`, `TourismAnalytics`) would show "Not Submitted", and it would never be awaiting a PTO decision (`MunicipalReport::isAwaitingPtoDecision()`). |
| Municipal report `REVIEWED` | `MunicipalReport::STATUS_REVIEWED` | No. The PTO's decisions write only `APPROVED` or `RETURNED`. | Read as a synonym of `SUBMITTED`: "For Review" in the PTO lists and analytics, "For PTO Review" on the LGU screen, awaiting a PTO decision, and "already sent" for the LGU's monthly reminder (`MonthlyReportReminder`). |
| Arrival `Under Review` | `ArrivalStatus::UnderReview` (`tbl_arrivals.arr_status`) | No. Manual entries are saved as `Recorded`, and QR check-ins start as `Pending`. Only old seeded rows may carry it. | Labelled "Under Review (legacy)" with a neutral badge. `isCounted()` is false, so it is never counted in arrival totals or official reports (`tests/Feature/DtaOneReportExportTest.php`). It is not `Pending`, so it is not in the verification queue. The Arrival Records status filter still accepts it. |

**Action-required counts.** None of the three values is counted in the planned badges, dashboard cards or "Needs action" tabs. The one exception follows from existing behaviour: a municipal report in `REVIEWED` is already treated as awaiting a PTO decision, so it is counted wherever `SUBMITTED` is counted, through the same `isAwaitingPtoDecision()` rule. Municipal `DRAFT` and arrival `Under Review` are never counted.

Why it matters: a future reader may take these values for live states and build new logic on them.

Suggested fix: none for now. Removing a value would need a data check on every environment and approval, because old rows may still hold it.

## 14. Photos are hosted on ImgBB as a temporary measure (2026-12-14)

The deployment's container disk is wiped on every redeploy, so establishment, event and activity photos written to it disappear. Until persistent object storage is chosen, a deployment can send uploaded photos to ImgBB instead: set `IMAGE_UPLOADS_TO_IMGBB=true` and `IMGBB_API_KEY` in the environment. Off by default, so local development keeps writing to the ordinary disks.

Only the storage step changed. Validation, re-encoding, resizing, hashing, duplicate checks, the approval workflow and the operation log are untouched, and `App\Services\ImageFileStore` is the single place that decides between a disk and the host. The existing `varchar(255)` path columns (`img_path`, `img_thumbnail_path`, `evt_image`, `act_image`) hold either a disk path as before or an `https://` URL, so no table or data migration was needed and rows written earlier keep working.

What is owed:

- **Hosted photos cannot be deleted.** ImgBB's free API has no delete call an API key alone can make. Removing a photo, replacing one, and `images:purge-archived` all clear the reference and stop the application serving it, but the file stays on ImgBB.
- **Establishment photos are proxied.** They must stay behind `App\Policies\ImagePolicy`, so `EstablishmentImageFileController` fetches the bytes from the host and streams them rather than linking to the public ImgBB URL. The bytes are cached for a day (`services.imgbb.cache_seconds`), so the host is called once per photo rather than once per page view; the first call still costs a second or two. Event and activity photos are public anyway and are linked directly.
- **A missing hosted photo shows a broken image, not the placeholder.** `ChecksStoredFiles` treats a hosted reference as present without a network call, because checking it would make every page that shows a photo wait on the host.
- **Third-party dependency.** The photos sit on an account iTOUR does not control, and an ImgBB URL is public to anyone holding it.

Suggested fix: move to object storage (S3-compatible) and replace `ImageFileStore`'s host branch with a disk. Nothing else should need to change.
