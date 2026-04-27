import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { resolve } from 'path';

// Statamic's CP loads Vue 3 globally; addon components must use the host's
// Vue instance so they can be registered via Statamic.$components.register().
// We externalize `vue` and map it to the `Vue` global the CP provides.
export default defineConfig({
    plugins: [vue()],
    build: {
        outDir: 'resources/dist',
        emptyOutDir: true,
        manifest: false,
        rollupOptions: {
            input: resolve(__dirname, 'resources/js/cp.js'),
            external: ['vue'],
            output: {
                entryFileNames: 'js/cp.js',
                assetFileNames: 'assets/[name][extname]',
                globals: {
                    vue: 'Vue',
                },
                format: 'iife',
                name: 'MauveProducts',
            },
        },
    },
});
