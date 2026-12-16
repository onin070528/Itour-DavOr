# iTOUR — Production Deployment Checklist

Use this list for every production deployment. It covers the server settings that iTOUR's code relies on and how to confirm them on the live server. It does not assume a hosting provider. The documented architecture is Nginx in front of the Laravel application, with PostgreSQL on Google Cloud SQL (`CLAUDE.md` section 2).

`.env.example` is a development template. It has `APP_ENV=local`, `APP_DEBUG=true`, `LOG_LEVEL=debug`, `SESSION_SECURE_COOKIE=false` and Cloudflare test keys, so never copy it to production unchanged. Every check below is done **on the deployed server**, not by reading `.env.example`.

Related documents: `docs/pwa_offline.md` (service worker and Nginx rules), `docs/ori_chatbot_ai.md` (AI fallback), `docs/technical-debt.md` item 6 (hero images).

---

## 1. Required environment settings

| Setting | Production value | Why |
|---|---|---|
| `APP_ENV` | `production` | Turns on production behaviour. The demo account seeder (`RbacDemoAccountSeeder`) refuses to run, and the Cloudflare test keys are refused (`App\Rules\Turnstile`). |
| `APP_DEBUG` | `false` (**mandatory**) | With debug on, an error page shows the stack trace, file paths, request data and environment values. That can include database credentials and API keys. `config/app.php` already defaults to `false` when the setting is missing; set it explicitly anyway. |
| `APP_KEY` | Set once, kept secret | Signs sessions and encrypts cookies. Changing it signs everyone out. |
| `APP_URL` | The public `https://` address | Used for links, QR codes and asset URLs. |
| `LOG_LEVEL` | `warning` or higher, not `debug` | Keeps routine detail out of the production logs. |
| `SESSION_SECURE_COOKIE` | `true` | Session cookies are then sent only over HTTPS. |
| `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` | The real keys for the production hostname | The test keys in `.env.example` only work when `APP_ENV` is `local` or `testing`. Anywhere else, sign-in and feedback refuse them. |
| `MAPBOX_SECRET_KEY` | A **public** Mapbox token (`pk.`), restricted by URL | See section 3. Despite the variable name, the value must be a public token. |
| `DB_*` | The Cloud SQL connection | Never point production at a test or development database. |
| `MAIL_*` | A working mail service | New staff accounts receive a welcome email with their first password (`App\Services\UserAccountProvisioner`), and "Forgot password?" sends reset links. If `MAIL_MAILER` is missing, mail only goes to the log. |
| `MAIL_MAILER=brevo` / `BREVO_API_KEY` | On hosts that block SMTP ports (Render's free plan blocks 25, 465 and 587) | Sends mail over Brevo's HTTPS API (`App\Mail\BrevoApiTransport`) instead of SMTP. `MAIL_FROM_ADDRESS` must be a sender verified in Brevo. |
| `TRANSLATION_PROVIDER` and its key | `openai` or `gemini` with its own key | Feedback translation (Objective 4). Without a key, non-English feedback is marked failed and can be retried later. |
| `CHATBOT_AI_ENABLED` | `false`, unless the blocker in `docs/ori_chatbot_ai.md` is resolved | The Gemini terms do not allow use on a site likely to be used by people under 18. |
| `SEED_DEMO_PASSWORD` | Not set | Demo accounts are for local and staging use only (`docs/DEV_ACCOUNTS.md`). |
| `IMAGE_UPLOADS_TO_IMGBB` / `IMGBB_API_KEY` | `true` and a key **only while the server has no persistent disk** | A container disk that is wiped on redeploy loses every uploaded photo. With both set, photos go to ImgBB instead and the database keeps the returned URL. Temporary — see item 14 of `docs/technical-debt.md`. Leave `false` on a server with real storage. |

## 2. Confirm debug mode is off on the live server

Do this after every deployment and after every change to the server's `.env`. Run the commands on the deployed server, from the application folder, as the user the application runs as.

1. Rebuild the configuration cache so the server reads the current `.env`:
   ```bash
   php artisan config:cache
   ```
   While the cache exists, edits to `.env` have no effect until you run this again.
2. Check the environment summary:
   ```bash
   php artisan about --only=environment
   ```
   It must show **Environment: production** and **Debug Mode: OFF**. This summary does not print passwords or keys.
3. Check the single value:
   ```bash
   php artisan config:show app.debug
   ```
   It must print `false`.
4. Send the home page a request method it does not accept. From any computer:
   ```bash
   curl -s -X DELETE https://<production host>/ | head -40
   ```
   - **Expected:** a short "Method Not Allowed" or generic error page.
   - **Debug mode is on** if you see a stack trace, file paths, `Illuminate\` class names or a developer error page. Stop and fix it before going live.
   - Don't use a missing address (404) for this test. iTOUR's 404 page looks the same whether debug mode is on or off.

Do not run `config:show` on `database`, `services`, `mail` or `app.key`. Those print secret values to the terminal.

## 3. Mapbox token

- The token the browser receives must be a public token (`pk.`). Never use a secret (`sk.`) or temporary (`tk.`) token.
- The application has one Mapbox setting: `config('services.mapbox.token')`, read from `MAPBOX_SECRET_KEY`. Every page gets the token only through `App\Support\MapboxToken::browserToken()`. If the configured value is not a `pk.` token, the maps show "Map can't be displayed right now" and the rest of the page keeps working. If that message appears, fix the token in the configuration; do not work around the check.
- In the Mapbox account, use a separate production token restricted by URL to the production hostname. Development may use an unrestricted public token.
- **To verify:**
  - Open a published listing that has coordinates, at `/listings/<slug>`. Confirm the map loads.
  - In the page source, confirm the `data-mapbox-token` value starts with `pk.`.
  - Do not copy the token value into tickets, chat or logs.

## 4. Keep secrets on the server

- These stay server-side only:
  - `.env`
  - database credentials
  - `APP_KEY`
  - `TURNSTILE_SECRET_KEY`
  - `OPENAI_API_KEY`, `GEMINI_API_KEY` and `GEMINI_CHATBOT_API_KEY`
  - mail credentials
  - any cloud storage keys
- **Where `.env` lives:**
  - Never commit `.env` to Git or place it under `public/`.
  - Nginx's document root must be the `public/` folder, never the project root.
- **Browser-visible values:**
  - Anything named `VITE_*` is compiled into the browser JavaScript by `npm run build`. Never put a secret in a `VITE_*` variable.
  - The only keys meant for the browser are the Turnstile site key and the public Mapbox token.
- **Logs:**
  - Never log or print secret values while troubleshooting.
  - Authorization refusals go to `tbl_security_logs` (`SecurityLogger`) without request data. Keep it that way.

## 5. Build and release steps

1. Install PHP dependencies without development packages:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
2. Build the front end:
   ```bash
   npm ci
   npm run build
   ```
   `public/build`, `public/sw.js` and `public/workbox-*.js` are not in Git, so they must be built on every deployment (`docs/pwa_offline.md`).
3. Back up the database, then apply new migrations:
   ```bash
   php artisan migrate --force
   ```
   Never run any of these on production:
   - `migrate:fresh`
   - `migrate:reset`
   - `db:wipe`
   - the demo seeders
4. Link public storage (once per server):
   ```bash
   php artisan storage:link
   ```
   Listing, activity and event pictures are served from `storage/itour-images` and `storage/`.
5. Copy the hero portrait images, which are not in Git (`docs/technical-debt.md` item 6), into `storage/app/public/itour-images/`.
6. Cache the configuration, routes and views:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
7. Run the scheduler every minute, for example with this cron entry:
   ```text
   * * * * * cd /path/to/itour && php artisan schedule:run >> /dev/null 2>&1
   ```
   `php artisan schedule:list` should show both scheduled tasks:
   - `establishment-images:purge`, daily
   - `reports:send-reminders`, daily at 08:00
8. Apply the Nginx rules in `docs/pwa_offline.md`:
   - serve over HTTPS
   - pass `/offline-directory.json` to Laravel
   - serve `sw.js` with `Cache-Control: no-cache`
   - serve `.webmanifest` as `application/manifest+json`

## 6. Checks after deployment

- [ ] Section 2 passed: production environment, debug mode off, plain 404 page.
- [ ] Section 3 passed: maps load and the token starts with `pk.`.
- [ ] Sign-in works with the real Turnstile widget.
- [ ] The public directory, a listing detail page and Find Near Me work over HTTPS.
- [ ] Find Near Me still works when location is denied.
- [ ] A QR check-in page opens from an establishment QR code.
- [ ] A test staff account receives its welcome email. Remove the test account afterwards through the admin screens.
- [ ] `php artisan schedule:list` shows the two scheduled tasks.
- [ ] The PWA installs, and `sw.js` is served with `Cache-Control: no-cache`.
- [ ] No secret value appears in the page source, the browser console or `storage/logs`.
