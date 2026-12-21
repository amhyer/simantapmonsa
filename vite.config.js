import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/charts.js',
                'resources/css/halaman-publik.css',
                'resources/js/halaman-publik.js',
                'resources/css/tka-statistik.css',
                'resources/css/katex.css',
                'resources/js/katex.js',
                'resources/css/cbt-exam.css',
                'resources/css/auth-screens.css',
            ],
            refresh: true,
        }),
    ],
    server: {
        cors: true,
    },
});
