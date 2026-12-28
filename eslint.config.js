import js from '@eslint/js';
import globals from 'globals';

export default [
    // Cada paquete tiene su propio lint; el resto es cÃ³digo de terceros o generado.
    { ignores: ['packages/**', 'vendor/**', 'public/**', 'storage/**', 'bootstrap/cache/**', '**/node_modules/**'] },
    js.configs.recommended,
    {
        rules: {
            // `_` marca lo que se descarta a propósito; un catch vacío es un fallo tolerado.
            'no-unused-vars': ['error', { argsIgnorePattern: '^_', caughtErrorsIgnorePattern: '^_' }],
            'no-empty': ['error', { allowEmptyCatch: true }],
        },
    },
    {
        files: ['resources/js/**/*.js'],
        languageOptions: { globals: globals.browser },
    },
    {
        files: ['tests/Frontend/**/*.js', '*.config.js'],
        languageOptions: { globals: globals.node },
    },
    {
        // Node, con funciones de Playwright que se evalúan dentro de la página.
        files: ['shalom-extractor/**/*.js'],
        languageOptions: { sourceType: 'commonjs', globals: { ...globals.node, ...globals.browser } },
    },
    {
        files: ['**/*.cjs'],
        languageOptions: { sourceType: 'commonjs', globals: globals.node },
    },
];
