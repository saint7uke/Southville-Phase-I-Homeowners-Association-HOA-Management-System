import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/filament.css',
                'resources/css/filament-auth.css',
                'resources/css/landing.css',
                'resources/js/app.js',
                'resources/js/filament-alerts.js',
                'resources/js/locale.js',
                'resources/js/homeowner-profile-validation.js',
                'resources/js/react/main.jsx',
            ],
            refresh: true,
        }),
        tailwindcss(),
        react(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
