import { copyFileSync } from 'node:fs';
import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';

// Optional LAN testing (e.g. scanning a QR code with a phone on the same
// Wi-Fi). When VITE_DEV_LAN_HOST is set to this PC's LAN IP in .env, the dev
// server listens on all interfaces and public/hot advertises that IP instead
// of localhost/[::1], which a phone cannot reach. Unset = default behavior.
const strLanHost = loadEnv('development', process.cwd(), '').VITE_DEV_LAN_HOST;

// Service worker rollback: build once with ITOUR_REMOVE_SERVICE_WORKER=true.
// No worker is generated or registered, and public/sw.js becomes one that
// unregisters the installed worker (resources/pwa/sw_remove.js).
const blnRemoveServiceWorker = loadEnv('production', process.cwd(), '').ITOUR_REMOVE_SERVICE_WORKER === 'true';

const objRemovalWorkerPlugin = {
    name: 'itour-remove-service-worker',
    apply: 'build',
    closeBundle() {
        copyFileSync('resources/pwa/sw_remove.js', 'public/sw.js');
    },
};
export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/ori_launcher.css',
                'resources/css/login.css',
                'resources/js/app.js',
                'resources/js/dashboard.js',
                'resources/js/establishment.js',
                'resources/js/storage_notice.js',
                'resources/js/user_account.js',
            ],
            refresh: true,
            // Only body text (Inter 400) and headings (Manrope 700) are
            // preloaded; the other weights load as soon as a page uses them
            // (font-display: swap), so they don't compete with the page's
            // main image on slow connections. Outfit is the landing hero
            // headline only, self-hosted here instead of a separate
            // render-blocking Google Fonts request, and never preloaded.
            fonts: [
                bunny('Inter', {
                    weights: [400, 500, 600, 700],
                    preload: [{ weight: 400 }],
                }),
                bunny('Manrope', {
                    weights: [500, 600, 700, 800],
                    preload: [{ weight: 700 }],
                }),
                bunny('Outfit', {
                    weights: [800, 900],
                    preload: false,
                }),
                // Sign-in page only (resources/css/login.css); never preloaded.
                bunny('Plus Jakarta Sans', {
                    weights: [400, 500, 600, 700, 800],
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
        // Installable app with an offline notice page. No iTOUR page, data or
        // image is cached for offline use.
        // The manifest is the hand-written public/manifest.webmanifest.
        VitePWA({
            disable: blnRemoveServiceWorker,
            // A new worker waits until every iTOUR tab is closed. There is no
            // prompt handler, so an open page is never reloaded.
            registerType: 'prompt',
            // Laravel/Blade has no single HTML entry for 'auto' injection to
            // hook into — resources/js/app.js registers the service worker
            // itself via the virtual:pwa-register module instead.
            injectRegister: false,
            // public/ is Laravel's document root, so the worker is /sw.js and
            // its scope is the whole site, not Vite's /build/ output folder.
            outDir: 'public',
            buildBase: '/',
            scope: '/',
            manifest: false,
            workbox: {
                navigateFallback: null,
                // Only two static public files are stored: the app icon and the
                // offline page that shows it. Add no page or image caching here.
                globPatterns: ['icons/icon-192.png', 'offline.html'],
                // Page navigations (GET only) always go to the network and are
                // never stored; offline.html is shown only when that fails.
                // POST requests and everything else are left to the browser.
                runtimeCaching: [
                    // Offline arrival forms. Only the two form pages, never
                    // other pages, API answers or POST requests. The visitor
                    // check-in page is public; the Record Arrival page is
                    // removed from the device when the establishment signs out.
                    {
                        urlPattern: ({ request, url }) => request.mode === 'navigate' && url.pathname.startsWith('/checkin/') && url.pathname.length === 45,
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'itour-checkin-form',
                            networkTimeoutSeconds: 4,
                            expiration: { maxEntries: 20, maxAgeSeconds: 7 * 24 * 60 * 60 },
                            cacheableResponse: { statuses: [200] },
                            precacheFallback: { fallbackURL: 'offline.html' },
                        },
                    },
                    {
                        urlPattern: ({ request, url }) => request.mode === 'navigate' && url.pathname === '/establishment/arrivals/record',
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'itour-establishment-record',
                            networkTimeoutSeconds: 4,
                            expiration: { maxEntries: 1, maxAgeSeconds: 7 * 24 * 60 * 60 },
                            cacheableResponse: { statuses: [200] },
                            precacheFallback: { fallbackURL: 'offline.html' },
                        },
                    },
                    // Scripts, styles and icon font the two forms need (hashed build files never change).
                    {
                        urlPattern: ({ url }) => url.origin === self.location.origin && url.pathname.startsWith('/build/'),
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'itour-form-assets',
                            expiration: { maxEntries: 80, maxAgeSeconds: 30 * 24 * 60 * 60 },
                            cacheableResponse: { statuses: [200] },
                        },
                    },
                    {
                        urlPattern: ({ url }) => url.origin === 'https://cdnjs.cloudflare.com',
                        handler: 'StaleWhileRevalidate',
                        options: {
                            cacheName: 'itour-form-icons',
                            expiration: { maxEntries: 20, maxAgeSeconds: 30 * 24 * 60 * 60 },
                            cacheableResponse: { statuses: [0, 200] },
                        },
                    },
                    {
                        urlPattern: ({ request }) => request.mode === 'navigate',
                        handler: 'NetworkOnly',
                        options: {
                            precacheFallback: { fallbackURL: 'offline.html' },
                        },
                    },
                ],
                // Deletes the caches of earlier worker versions.
                importScripts: ['sw-cleanup.js'],
            },
        }),
        ...(blnRemoveServiceWorker ? [objRemovalWorkerPlugin] : []),
    ],
    server: {
        ...(strLanHost ? {
            host: '0.0.0.0',
            hmr: { host: strLanHost },
            cors: true,
        } : {}),
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
