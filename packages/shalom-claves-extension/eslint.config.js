import js from '@eslint/js';
import globals from 'globals';

const shared = { ShalomClavesRules: 'readonly', ShalomClavesStore: 'readonly', ShalomClavesSync: 'readonly', ShalomClavesVault: 'readonly' };

export default [
    { ignores: ['dist/**', 'release/**', 'node_modules/**'] },
    js.configs.recommended,
    {
        files: ['*.js'],
        ignores: ['eslint.config.js'],
        languageOptions: {
            sourceType: 'script',
            globals: { ...globals.browser, chrome: 'readonly', importScripts: 'readonly', ...shared },
        },
        rules: { 'no-unused-vars': ['error', { argsIgnorePattern: '^_' }] },
    },
    { files: ['scripts/**/*.mjs', 'tests/**/*.mjs'], languageOptions: { globals: globals.node } },
];
