import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import vue from '@vitejs/plugin-vue';

const path = require('path');

export default defineConfig({
    base: '/build/',
    publicDir: false,
    test: {
        environment: 'jsdom',
        // Só resources/: storage/ (o Pest no container o deixa com dono root) dava EACCES na varredura.
        dir: 'resources',
        setupFiles: ['resources/ts/vitest.setup.ts'],
        exclude: ['**/node_modules/**', '**/e2e/**'],
    },
    build: {
        manifest: true,
        assetsDir: '.',
        sourcemap: true
    },
    plugins: [
        laravel([
            'resources/cms/cms.tsx',
            'resources/cms/cms.sass',
            'resources/sass/index.sass',
            'resources/ts/index.ts',
        ]),
        // Sem fast refresh no Vitest: o preamble dele não existe fora do browser e quebra teste de componente.
        react({ fastRefresh: !process.env.VITEST }),
        vue()
    ],
    resolve: {
        alias: {
            '@components': path.resolve(__dirname, 'resources/@components'),
            '@cms': path.resolve(__dirname, 'resources/cms'),
            '@sass': path.resolve(__dirname, 'resources/sass'),
            '@ts': path.resolve(__dirname, 'resources/ts'),
            '@public': path.resolve(__dirname, 'public'),
            vue: "vue/dist/vue.esm-bundler.js"
        }
    },
});
