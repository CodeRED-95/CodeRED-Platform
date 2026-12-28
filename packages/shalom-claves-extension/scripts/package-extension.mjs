import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { buildZip } from './zip.mjs';

const { name, version } = JSON.parse(await readFile('package.json', 'utf8'));
await mkdir('release', { recursive: true });
await writeFile(`release/${name}-${version}.zip`, buildZip('dist'));
console.log(`Paquete generado: release/${name}-${version}.zip`);
