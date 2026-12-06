import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
        vue(),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('apexcharts') || id.includes('vue3-apexcharts')) return 'charts';
                    if (id.includes('/node_modules/vue/') || id.includes('@vue/')) return 'vue';
                    if (id.includes('@heroicons/vue')) return 'icons';
                },
            },
        },
    },
});
