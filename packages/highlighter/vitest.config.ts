import { resolve } from 'node:path';
import { defineConfig } from 'vitest/config';

// Tests des Kerns (#155), der Browser-Erweiterung (#153) und reiner Hilfsfunktionen der App ohne Laravel-Plugins; DOM über happy-dom
export default defineConfig({
    resolve: {
        alias: { '@': resolve(import.meta.dirname, '../../resources/js') },
    },
    test: {
        root: resolve(import.meta.dirname, '../..'),
        environment: 'happy-dom',
        include: [
            'packages/**/test/**/*.test.ts',
            'extension/test/**/*.test.ts',
            'resources/js/lib/**/*.test.ts',
        ],
    },
});
