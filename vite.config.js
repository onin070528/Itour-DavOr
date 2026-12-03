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
                'resources/js/app.js',
                'resources/js/dashboard.js',
                'resources/js/establishment.js',
                'resources/js/storage_notice.js',
                'resources/js/user_account.js',
            ],
            refresh: true,
            fonts: [
                bunny('Inter', {
                    weights: [400, 500, 600, 700],
                }),
                bunny('Manrope', {
                    weights: [500, 600, 700, 800],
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
