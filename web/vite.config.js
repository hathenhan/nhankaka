import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Fonts are self-hosted: resources/css/app.css declares the @font-face rules and
// points at the woff2 files of the @fontsource packages, so Vite fingerprints and
// ships only the latin + vietnamese subsets that are referenced there.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            buildDirectory: process.env.VITE_BUILD_DIRECTORY || 'build',
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        // Fonts and icons stay separate, cacheable files instead of base64 inside the CSS.
        assetsInlineLimit: 0,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
