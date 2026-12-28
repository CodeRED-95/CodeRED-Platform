import { cp, mkdir, rm } from 'node:fs/promises';
import { FILES } from './files.mjs';

await rm('dist', { recursive: true, force: true });
await mkdir('dist', { recursive: true });
for (const file of FILES) await cp(file, `dist/${file}`);
