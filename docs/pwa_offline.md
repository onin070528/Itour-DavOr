# iTOUR — Installable App and Offline Directory

What the progressive web app does and does not do, and what deployment needs.

## What works without a connection

- A static page, `public/offline.html`, appears when a page cannot be reached.
- If the browser holds a valid saved directory, that page lists it, with search, category and municipality filters, and listing details.

Nothing else works offline. Maps, directions, photos, the chatbot, feedback, QR check-in, sign-in, dashboards and every submission need a connection. Nothing is queued or sent later.

## What is stored on the visitor's device

| Cache Storage name | Contents | Created by |
|---|---|---|
| `workbox-precache-v2-…` | `/offline.html`, `/icons/icon-192.png` | Service worker (`vite.config.js`) |
| `itour-offline-directory-v1` | `/offline-directory.json` | `resources/js/offline_snapshot.js` |
| `mapbox-tiles` | Map tiles, after a map is viewed | The Mapbox GL library, not iTOUR |

The service worker sends page navigations to the network and stores none of them.

## Saved directory

- **Source:** `GET /offline-directory.json` (`OfflineDirectoryController`), outside the `web` middleware group: no session, no cookies.
- **Listings:** `Listing::publiclyVisible()` only. Edits waiting for PTO approval are not included.
- **Fields:** slug, name, category, type, municipality, barangay, description (as published). The response also carries `version`, `generatedAt` and `maxAgeHours`.
- **Left out:** contact details, opening hours, fees, ratings, photos, coordinates, announcements, hotlines, weather.
- **Refresh:** on public pages, when the copy is more than 15 minutes old. The service worker registers only after the page has finished loading, and the refresh then waits for an idle moment (at most 5 seconds), so neither competes with the page on a slow phone connection. The copy is replaced as a whole.
- **Age limit:** 24 hours. An expired copy is not displayed, and is deleted the next time an iTOUR page or the offline page checks it. A device that is not used keeps the file until then.
- **Size limit:** 1 MB.
- **Deleted when:** expired, invalid, or the server answers 410 or 404.
- **Settings:** `config/tourism_directory.php`, key `offline_snapshot`.

The limits and field list appear in both `resources/js/offline_snapshot.js` and `public/offline.html`. Change them together, and raise `version` when the fields change.

## Deployment

- Run `npm run build`. `public/sw.js` and `public/workbox-*.js` are not in Git.
- Service workers need HTTPS (or `localhost`).
- Nginx must pass `/offline-directory.json` to Laravel instead of treating it as a missing static file.
- Serve `sw.js` with `Cache-Control: no-cache`, and `.webmanifest` as `application/manifest+json`.
- A new worker, including a changed offline page, takes over after all iTOUR tabs are closed.

## Switching off

- **Saved directory only:** set `OFFLINE_SNAPSHOT_ENABLED=false` (and rebuild the configuration cache if used). Browsers delete their copy the next time they check.
- **Service worker:** build once with `ITOUR_REMOVE_SERVICE_WORKER=true npm run build` and deploy it. Visitors' workers unregister on their next visit. Removing `sw.js` alone is not reliable.

## Capstone manuscript

Sections that may need updating: system architecture (client side: PWA caching), functional requirements (public offline browsing), data privacy and security (data stored on the visitor's device), interface documentation (offline page), and testing.
