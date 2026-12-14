# iTOUR — Explore Page Enhancements: Summary for the Manuscript

This document records what the Explore page enhancements added to iTOUR, as implemented on branch `feature/explore-enhancements` (December 2026). It is written for updating the capstone manuscript: the data dictionary, the workflow, the role and permission matrix, the notifications, and the new public pages.

Everything described here is implemented and covered by automated tests. Nothing here changes the system architecture (Laravel, PostgreSQL on Cloud SQL, Mapbox, Nginx, PWA). No new package or external service was added.

---

## 1. What was added

| Area | Addition |
|---|---|
| Festivals and events | New `tbl_events` table and an Events module for the PTO and LGU dashboards, with a review workflow (section 3). |
| Travel tips | New `tbl_travel_tips` table and a PTO-only Travel Tips module ("Know before you go" on Explore). |
| Public pages | `/events` (upcoming festivals and events) and `/events/{slug}` (one event). |
| Explore page | Photo header with search, municipality tiles, upcoming events, curated rows ("Places worth a visit"), travel tips, category chips with counts, and card actions (Details, Directions, Call). |
| Notifications | Three in-app notifications for the event review workflow (section 5). |

General notices stay in the existing Announcements module. Festivals and events with dates and a venue go to the Events module.

---

## 2. Data dictionary

Both tables follow the project conventions: the `tbl_` prefix, a 3-letter column prefix, `<prefix>_id` primary keys, and the existing `mun_id` foreign key. Both migrations are additive and have a working rollback.

### 2.1 `tbl_events` — festivals and events

Migration: `database/migrations/2026_12_09_000000_create_events_table.php`. Model: `App\Models\TourismEvent`.

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `evt_id` | bigint, primary key | No | auto | Event identifier. |
| `evt_title` | varchar(150) | No | | Event name, e.g. "Sambuokan Festival". |
| `evt_slug` | varchar(255), unique | No | | Public URL key (`/events/{slug}`). Generated once from the title and kept when the title changes. |
| `evt_description` | text | No | | Plain-text description (up to 5,000 characters on the form). Shown with escaping, never as HTML. |
| `mun_id` | bigint, FK → `tbl_municipalities.mun_id` | No | | Municipality where the event is held. Deleting a municipality that has events is refused (restrict). For an LGU, this is always the LGU's own municipality, set by the server. |
| `evt_venue` | varchar(200) | Yes | | Venue name and address. Optional (made nullable by `2026_12_09_000200_make_evt_venue_nullable_on_events_table`); when empty, public pages hide the venue line and show only the municipality. |
| `evt_lat` | double precision | Yes | | Venue latitude in decimal degrees. Optional; both coordinates or neither, inside the Davao Oriental coordinate guard. |
| `evt_lng` | double precision | Yes | | Venue longitude in decimal degrees. |
| `evt_start_date` | date | No | | First day of the event. |
| `evt_end_date` | date | No | | Last day of the event; not before the start date. The event leaves the public "upcoming" lists after this date (Asia/Manila). |
| `evt_image` | varchar(255) | Yes | | Stored path of the event photo (folder `event-images`, random file name). The upload is checked by its real file type (JPG, PNG or WebP) and a 5 MB limit. Almost any photo is accepted: the shortest side must be at least 200 px (`tourism_directory.event_image_min_shortest_side_px`), a floor that only blocks icons and thumbnails. Under 800 px (`event_image_soft_shortest_side_px`) the form shows a non-blocking note that the photo may look soft; it is never blocked. Photos are resized to at most 1600 px wide and never upscaled. Portrait posters are accepted. |
| `evt_photo_credit` | varchar(255) | Yes | | Full photo credit. Required unless the photo is the office's own. |
| `evt_photo_credit_short` | varchar(50) | Yes | | Short credit shown on the photo badge. |
| `evt_photo_source_url` | varchar(500) | Yes | | Link to the photo source, if any. |
| `evt_image_focus_x` | smallint | Yes | 50 | Focus point across the photo, 0–100 (percent from the left). Cropped cards (Explore, `/events`, the form's live preview) use it as the CSS `object-position`; the event modal and `/events/{slug}` show the whole photo. Validated as a whole number from 0 to 100; a missing value keeps the saved one. Added by `2026_12_09_000300_add_image_focus_to_events_table`. |
| `evt_image_focus_y` | smallint | Yes | 50 | Focus point down the photo, 0–100 (percent from the top). Same rules as `evt_image_focus_x`. Staff set both by clicking or tapping the photo in "Choose what stays visible" on the event form (arrow keys move it; "Reset to center" returns to 50/50). |
| `evt_photo_status` | varchar(20) | No | `own` | Photo ownership status, using the same values as listing photos. |
| `evt_contact_info` | varchar(255) | Yes | | Public contact for the event (phone, office or page). |
| `evt_status` | varchar(20) | No | `DRAFT` | Workflow status (section 3). Set only by the application, never from form input. |
| `evt_review_remarks` | text | Yes | | PTO remarks when the event is returned for correction. |
| `evt_created_by` | bigint, FK → `tbl_users.usr_id` | Yes | | User who created the event; set to null if that user is deleted. Seeded sample events have none. |
| `evt_updated_by` | bigint, FK → `tbl_users.usr_id` | Yes | | User who last changed the event; set to null if that user is deleted. |
| `evt_created_at` | timestamp | Yes | | Creation time. |
| `evt_updated_at` | timestamp | Yes | | Last change time. |

Indexes: (`evt_status`, `evt_start_date`) for the public upcoming list; `mun_id` for municipality scoping.

### 2.2 `tbl_travel_tips` — "Know before you go"

Migration: `database/migrations/2026_12_09_000100_create_travel_tips_table.php`. Model: `App\Models\TravelTip`.

| Column | Type | Null | Default | Description |
|---|---|---|---|---|
| `tip_id` | bigint, primary key | No | auto | Tip identifier. |
| `tip_title` | varchar(100) | No | | Tip heading, e.g. "Best time to visit". |
| `tip_icon` | varchar(50) | No | | Icon class, chosen from the list in `config/tourism_directory.php` (`travel_tip_icons`). |
| `tip_content` | text | No | | Plain-text tip (up to 2,000 characters on the form). Shown with escaping. |
| `tip_link_route` | varchar(50) | Yes | | Optional link to an existing public page, chosen from an allowlist in `config/tourism_directory.php` (`travel_tip_link_routes`). Today the only entry is `hotlines` (Emergency Hotlines page). A tip can never link outside the site or to a private page. |
| `tip_sort_order` | integer | No | 0 | Display order on Explore, lowest first. |
| `tip_is_published` | boolean | No | false | Whether the tip is shown on Explore. |
| `tip_created_by` | bigint, FK → `tbl_users.usr_id` | Yes | | Creator; null if the user is deleted. |
| `tip_updated_by` | bigint, FK → `tbl_users.usr_id` | Yes | | Last editor; null if the user is deleted. |
| `tip_created_at` | timestamp | Yes | | Creation time. |
| `tip_updated_at` | timestamp | Yes | | Last change time. |

Index: (`tip_is_published`, `tip_sort_order`).

Travel tips have no review workflow: they are written and published by the PTO only.

---

## 3. Event workflow

### 3.1 Statuses

| Stored value (`evt_status`) | Meaning | Public? |
|---|---|---|
| `DRAFT` | Being prepared. Every new event starts here. | No |
| `FOR_PTO_REVIEW` | Sent by the LGU to the PTO for review. | No |
| `FOR_CORRECTION` | Returned by the PTO with remarks (`evt_review_remarks`). | No |
| `PUBLISHED` | Approved and shown on the public site. | Yes |
| `ARCHIVED` | Taken off the public site and kept as a record. Never deleted. | No |

`TourismEvent::isPubliclyVisible()` is the single rule for public visibility: only `PUBLISHED`. A published event appears in the upcoming lists until its end date. After that, its own page stays reachable and shows an "This event has ended" note.

Note: events store `ARCHIVED` in capitals, while listings store `Archived`. These are separate tables and separate status lists.

On screen, the statuses are named in sentence case, the same on the event list, the event page, the form panel, the buttons, and the toasts: Draft, For PTO review, For correction, Published, Archived (`TourismEvent::STATUS_LABELS`).

### 3.2 Flow

```text
LGU event:  DRAFT → FOR_PTO_REVIEW → PUBLISHED → ARCHIVED
                        ↓      ↑
                   FOR_CORRECTION

PTO event:  DRAFT → PUBLISHED → ARCHIVED     (the PTO may publish its own events)

ARCHIVED → DRAFT (PTO restore; must be published again)
```

### 3.3 Transitions as implemented (`App\Services\TourismEventService`)

| Action | Who | From | To | Notes |
|---|---|---|---|---|
| Create | PTO, LGU | — | `DRAFT` | The PTO chooses the municipality. For the LGU it is always its own municipality. |
| Edit | LGU | `DRAFT`, `FOR_CORRECTION` (own municipality) | unchanged | The LGU cannot edit an event under review, published or archived. |
| Edit | PTO | any status except `ARCHIVED` | unchanged | An archived event must be restored first. |
| Submit for review | LGU | `DRAFT`, `FOR_CORRECTION` (own municipality) | `FOR_PTO_REVIEW` | Notifies the PTO. |
| Withdraw | LGU | `FOR_PTO_REVIEW`, `FOR_CORRECTION` (own municipality) | `DRAFT` | |
| Publish | PTO | `FOR_PTO_REVIEW`, or a `DRAFT` created by the PTO | `PUBLISHED` | An LGU draft must be submitted first. Notifies the LGU when the event was sent for review. |
| Return for correction | PTO | `FOR_PTO_REVIEW` | `FOR_CORRECTION` | Remarks are required. Notifies the LGU. |
| Archive | PTO | any status except `ARCHIVED` | `ARCHIVED` | |
| Restore | PTO | `ARCHIVED` | `DRAFT` | Must be published again before it is public. |
| Delete | PTO | `DRAFT` only | removed | Hard delete; the photo file is removed. Recorded in the operation log. Events in any other status cannot be deleted. |

Every status change re-checks the status under a row lock, so two administrators cannot act on the same event at once.

### 3.4 Save buttons on the event form (combined actions)

The add and edit form saves and, when asked, runs the next workflow step in the same request. `TourismEventService::saveAndContinue()` saves first, then calls the same `submit()` or `publish()` as the buttons on the event page. So every step keeps its status check, row lock, operation log entry, and notifications. The form posts the chosen action in `after_save` (`draft`, `submit` or `publish`).

| Who | Event status | Primary button | Secondary button |
|---|---|---|---|
| PTO | new event | Save and publish | Save as draft |
| PTO | `DRAFT` created by the PTO, or `FOR_PTO_REVIEW` | Save and publish | Save changes |
| PTO | `PUBLISHED`, `FOR_CORRECTION`, or a `DRAFT` created by an LGU | Save changes | — |
| LGU | new event or `DRAFT` | Save and submit for review | Save as draft |
| LGU | `FOR_CORRECTION` | Save and resubmit | Save as draft |

`TourismEventService::formActionsFor()` decides which buttons appear. The buttons do not grant anything; the server checks each request:

- `SaveTourismEventRequest::authorize()` asks the policy for the step (`submit` or `publish`) before anything is saved. An LGU request with `after_save=publish`, or one for another municipality's event, gets 403 and is recorded once at the 403 by `SecurityLogger::forbiddenResponse()` (since 2026-12-12; before that, through `Gate::after`).
- If the step is refused after a successful save (for example, the event changed status in another tab, or the PTO tries to publish an LGU draft that was never sent for review), the changes are kept and the toast says the next step did not run, and why.
- "Save as draft" saves without changing the status. A returned event saved this way stays For correction, so the PTO remarks stay visible.
- Notifications are the same as for the event page buttons: an LGU submit or resubmit notifies the active PTO users; a PTO publish of an event sent for review notifies that municipality's LGU users; a PTO publishing its own event sends no LGU notice.
- Operation log: a combined action writes the save entry (`create` or `update`) and then the step entry (`submit` or `publish`).

When the end date is before today, the first click on Save and publish, Save and submit, or Save and resubmit shows "This event has already ended and won't appear in upcoming events." A second click continues. Save as draft is never held. This check runs in the browser only; the server does not refuse past events.

### 3.5 The event form

The form is the same for the PTO and the LGU (`x-dashboard.event-form`):

- **Fields:** title, description, start and end dates, contact information, municipality (the PTO chooses it; the LGU's is fixed), venue (optional), map location, and photo with its credit. The description placeholder shows an example, with the hint "One or two sentences is enough. Plain text; line breaks are kept."
- **Map location:** hidden behind an "Add map location" button. It opens on its own when the event already has coordinates, or when the form comes back with a coordinate value or error. The latitude and longitude fields and the map picker (with "Clear location") are inside it. Saving and validation are unchanged.
- **Returned events:** the PTO remarks are shown at the top of the form.
- **Guidance panel:** from 1280 px wide, the panel sits to the right of the form and stays in view while scrolling. On tablets and phones it is a collapsible "Preview" section above the form. It has:
  - **Live preview:** the public event card (`x-event-card`, the same component as Explore and `/events`), updated while typing. It shows the title, date block, dates, venue and municipality, and the chosen photo (shown in the browser before upload; a placeholder icon when there is none). Text is set with `textContent` only (`resources/js/form_preview_panel.js`).
  - **After you save:** the steps for the role (LGU: Draft → For PTO review → Published → Appears on Explore; PTO: Draft → Published → Appears on Explore). The current status is highlighted when editing.
  - **Make it engaging:** a checklist (title and dates, municipality, photo, contact information, map location). It is a suggestion only and never blocks saving.
  - **The save buttons** (wide screens; the same buttons are also under the form).

The travel tip form uses the same layout: a live preview of the tip card (`x-explore.travel-tip-card`, shared with Explore) with its icon and opened text, a status card (Draft or Published), and the buttons "Save and publish" (primary) and "Save as draft".

---

## 4. Role and permission matrix (as implemented)

Authorization is enforced on the server by `App\Policies\TourismEventPolicy`, `App\Policies\TravelTipPolicy`, the `role:` and `lgu.municipality` middleware, and the service status checks. Hiding buttons in the page is never the only protection.

### 4.1 Events

| Action | PTO Administrator | LGU Tourism Administrator | Public user |
|---|---|---|---|
| View the management list | All municipalities | Own municipality only | — |
| View one event (dashboard) | All | Own municipality only | — |
| Create | Yes (any municipality) | Yes (own municipality, set by the server) | — |
| Edit | Any status except Archived | Draft and For Correction, own municipality | — |
| Submit for review | — | Own municipality | — |
| Withdraw to Draft | — | Own municipality (Pending Review, For Correction) | — |
| Publish | Yes (submitted events and its own drafts) | No | — |
| Return for correction (with remarks) | Yes | No | — |
| Archive | Yes | **No** — a direct attempt returns 403 and is logged | — |
| Restore to Draft | Yes | No | — |
| Delete | Draft only | No | — |
| See on public pages | — | — | Published events only; any other status returns 404 |

An LGU request for another municipality's event, or an LGU archive attempt, returns HTTP 403. These policy denials are recorded through `SecurityLogger::accessDenied()` (table `tbl_security_logs`). An LGU opening a PTO-only page (for example Travel Tips) is refused with 403 by the existing `role:` middleware, which does not write to the security log (see `docs/technical-debt.md`, item 10).

### 4.2 Travel tips

| Action | PTO Administrator | LGU Tourism Administrator | Public user |
|---|---|---|---|
| List, create, edit, publish/unpublish, delete | Yes | No (403 from the role check on PTO routes) | — |
| See on Explore | — | — | Published tips only, in sort order |

### 4.3 Dashboard menu

- PTO dashboard: "Events" and "Travel Tips".
- LGU dashboard: "Events".

---

## 5. Notifications

In-app notifications use Laravel's database channel and appear in the existing notification list. The recipients follow the same rules as the existing listing review notifications.

| Notification | Sent when | Recipients | Message | Opens |
|---|---|---|---|---|
| `TourismEventSubmittedForReview` | The LGU submits an event for review | Every active PTO Administrator | "Event for Review: {title} submitted by {sender}" | The event in the PTO dashboard |
| `TourismEventReturned` | The PTO returns an event for correction | Every LGU user of the event's municipality | "PTO returned the event "{title}": {remarks}" | The event in the LGU dashboard |
| `TourismEventPublished` | The PTO publishes an event that the LGU sent for review | Every LGU user of the event's municipality | "PTO published the event "{title}". It is now on the public site until it ends." | The event in the LGU dashboard |

No LGU notification is sent when the PTO publishes an event it created itself. Dashboard toasts show event titles as plain text, never as HTML.

---

## 6. Logging

The existing two-log design is unchanged; no new log table was added.

- **Operation log** (`App\Support\OperationLogger`, `tbl_operation_logs`), with entity type `event` or `travel_tip`:
  - events: created, updated, submitted, withdrawn, published, returned, archived, restored, deleted;
  - travel tips: created, updated (including publish and unpublish), deleted.
- **Security log** (`App\Support\SecurityLogger::accessDenied()`, `tbl_security_logs`): refused policy checks, such as an LGU archive attempt or an LGU opening another municipality's event.

---

## 7. New and changed public pages

| Page | Route | What it shows |
|---|---|---|
| Upcoming festivals and events | `GET /events` (`events.index`) | Published events that have not ended, soonest first: "Happening now", then grouped by month. Optional municipality filter. Empty state when there are none. |
| Event detail | `GET /events/{slug}` (`events.show`) | Photo with credit, dates, venue, contact, description, and a Mapbox map when the venue has coordinates. Shows an "ended" note after the end date. Unpublished events return 404. |
| Explore | `GET /explore` (`explore`) | See below. |

Both events routes use the existing public rate limit (`throttle:public-directory`).

**Event details window.** On Explore's "Upcoming festivals and events" and on `/events`, a plain click on an event card opens its details in a window (`x-event-details-modal`, `resources/js/event_details_modal.js`). The window follows the listing details window: same styling, a close button, Escape and a click outside to close, focus moved into the window and back to the card, and the page behind it does not scroll. It shows the whole photo (contained, not cropped), the title, dates, municipality, venue (hidden when empty), description with line breaks, contact information when there is any, and a Mapbox pin when the event has coordinates (the same on-demand loading and "Map can't be displayed" message as the event page). "Copy link" copies the `/events/{slug}` address and shows "Link copied".

- Each card is still a normal link to `/events/{slug}`. Ctrl or Cmd-click, middle-click, "open in new tab", and browsing without JavaScript still open the event page.
- There is no JSON route. The page embeds the public fields of the events it shows (`TourismEvent::publicDetails()`, through Blade `@json`), for published events only. Text is set with `textContent`, never as HTML.
- `/events/{slug}` is unchanged. It stays the page for shared links and keeps the "This event has ended" note.

Explore page sections, top to bottom:

1. **Header band** with the page title, the number of verified listings, search, municipality and destination-type filters, and a "Near me" button. The button opens the existing Find Near Me panel but never asks for the location by itself.
2. **Browse by municipality**: one tile per municipality with its count of published listings and a photo from one of them. Municipalities without published listings show a "Coming soon" tile.
3. **Upcoming festivals and events**: up to 6 published upcoming events, with "View all events". The section is hidden when there are none.
4. **Places worth a visit**: curated rows (top-rated, waterfalls or must-see destinations, places to stay, places to eat). A row appears only when it has at least 3 listings.
5. **Know before you go**: published travel tips. Tips with text open and close (accordions); a tip with a link opens that page.
6. **All listings**: category chips with counts (zero-count chips are shown but disabled), then the existing grid, table and map views. Each card has Details, Directions (opens the Mapbox map in the details window; no Google Maps), and Call (when a valid phone number exists). A listing without its own photo shows a photo from its municipality, labelled "Representative photo · {Municipality}".

Sections 2–5 appear only on the first page with no filters, so filtered results stay focused. If one section fails to load, only that section is hidden and the error is reported to the application log; the rest of the page still works.

Accessibility checks done in Phase 4:
- every tile, chip, card action, tip and event card can be reached and used with the keyboard, with a visible focus outline;
- every image has alt text (decorative images use an empty alt);
- white header text has a contrast ratio of at least 4.5:1 against the photo band at 360, 768 and 1440 px;
- no horizontal scrolling at those widths.

---

## 8. Sample content for demonstrations

`Database\Seeders\ExploreSampleContentSeeder` adds 3 published events and 4 travel tips, all titled "SAMPLE …", so the Explore sections can be shown before real content is entered.

- It is not part of `DatabaseSeeder`.
- It refuses to run in production.
- It sets no creator, so no real user is linked to the sample data.
- Running it again does not create duplicates or overwrite edits.

- The deployment entrypoint (`docker/start.sh`) never runs it, so a deployed Explore page cannot show SAMPLE cards.

Run it only on a development or demonstration database:

```bash
php artisan db:seed --class=ExploreSampleContentSeeder
```

Remove the SAMPLE records again with the matching command, which deletes
only records whose title starts with "SAMPLE":

```bash
php artisan explore:remove-sample-content
```

---

## 9. Manuscript sections that may need updating

- **Data dictionary / database design (ERD):** add `tbl_events` (related to `tbl_municipalities` and `tbl_users`) and `tbl_travel_tips` (related to `tbl_users`).
- **System features / functional requirements:** festival and event management with review, travel tips, and the new Explore sections and public events pages.
- **User roles and access matrix:** the event and travel-tip permissions in section 4.
- **Process flow / workflow diagrams:** the event workflow in section 3, next to the existing listing workflow.
- **User interface design (screens):** the event form with its guidance panel and combined save buttons (sections 3.4 and 3.5), and the public event details window (section 7).
- **Notifications:** the three event notifications.
- **Use case diagrams:** public "View upcoming events"; LGU "Submit event for review" and "Withdraw event"; PTO "Review, publish, return, archive and restore events" and "Manage travel tips".
- **Screenshots / user interface section:** the new Explore page, `/events`, the event detail page, and the dashboard Events and Travel Tips screens.
