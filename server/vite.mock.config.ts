import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

export default defineConfig({
    root: fileURLToPath(new URL('./resources/mock', import.meta.url)),
    cacheDir: fileURLToPath(new URL('./node_modules/.vite-mock', import.meta.url)),
    publicDir: fileURLToPath(new URL('./public', import.meta.url)),
    plugins: [tailwindcss(), vue()],
    define: {
        'import.meta.env.VITE_MOCK': JSON.stringify('1'),
        __VUE_I18N_LEGACY_API__: false,
        __VUE_I18N_FULL_INSTALL__: false,
    },
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
    },
    server: {
        port: 5199,
        strictPort: true,
        fs: { allow: [fileURLToPath(new URL('.', import.meta.url))] },
    },
});
