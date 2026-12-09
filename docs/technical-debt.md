# iTOUR — Technical Debt

Known shortcuts and inconsistencies that work today but should be cleaned up. Each item gives where it is, why it matters, and a suggested fix. Nothing here is a security hole; security issues are fixed immediately, not listed.

Last reviewed: 2026-12-09 (Explore page enhancements, Phase 4).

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

## 4. The floating Ask Ori launcher covers content on small screens

At 360px the fixed launcher in the top-left corner sits over the page header and logo while scrolling. It is part of the site layout, not the Explore page.

Suggested fix: move it to the bottom-right corner on narrow screens, or shrink it after the first scroll.

## 5. The Explore header band loads a 1920px image on phones

`components/explore/header-strip.blade.php` uses `slide4-1920.webp` at every width. The band is decorative (`alt=""`) and only about 300px tall on a phone.

Suggested fix: add `srcset`/`sizes` with the smaller variants that already exist for the hero slides.

## 6. Hero portrait images are not tracked in git

The Home hero refers to `*-portrait.webp` files under `storage/app/public/itour-images/` (`hero-dahican-sunrise-portrait.webp`, `slide1-portrait.webp`, `slide3-portrait.webp`, `slide4-portrait.webp`, `slide5-portrait.webp`). They exist only in the working tree, so a fresh checkout or deployment shows a broken hero on portrait screens.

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

## 10. Role-check refusals are not written to the security log

`App\Http\Middleware\EnsureUserHasRole` (the `role:` middleware) refuses a user with the wrong role with `abort_unless(..., 403)` but does not call `SecurityLogger`. So an LGU user who opens a PTO-only URL directly (for example `/pto/travel-tips` or `/pto/events`) gets 403, but no row is written to `tbl_security_logs`. Policy denials are logged (`Gate::after` → `SecurityLogger::lguPolicyDenied()`), which covers cross-municipality and LGU-archive attempts.

Why it matters: CLAUDE.md section 5 lists "a direct LGU request for a PTO-only action" as a denial to record. This is older than the Explore work and affects every `role:`-protected route.

Suggested fix: in `EnsureUserHasRole`, call `SecurityLogger::accessDenied()` before the 403, with the role ability (for example `role:pto_administrator`) and no request data. This changes every protected route, so it needs approval and a regression test.
