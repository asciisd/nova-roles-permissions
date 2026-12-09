import path from 'path'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

export default defineConfig({
    plugins: [vue()],
    // Only this package's tests: vendor/ ships Nova's own suites.
    test: { include: ['resources/js/**/*.test.js'] },
    build: {
        outDir: path.resolve(__dirname, 'dist/js'),
        emptyOutDir: true,
        cssCodeSplit: false,
        lib: {
            entry: path.resolve(__dirname, 'resources/js/tool.js'),
            name: 'NovaRolesPermissions',
            formats: ['iife'],
            fileName: () => 'tool.js',
            cssFileName: 'tool',
        },
        rollupOptions: {
            // Both are provided by Nova at runtime: Vue, and laravel-nova-ui
            // (Button etc.) as window.LaravelNovaUi via Nova's ui.js.
            external: ['vue', 'laravel-nova-ui'],
            output: {
                globals: { vue: 'Vue', 'laravel-nova-ui': 'LaravelNovaUi' },
                assetFileNames: (asset) => (asset.name?.endsWith('.css') ? 'tool.css' : asset.name),
            },
        },
    },
})
