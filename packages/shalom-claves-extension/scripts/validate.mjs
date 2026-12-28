// Valida la raíz o dist/: archivos presentes, sintaxis y versión sincronizada.
import { existsSync, readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { join } from 'node:path';
import { FILES } from './files.mjs';

const dir = process.argv[2] ?? '.';
const errors = FILES.filter((file) => !existsSync(join(dir, file))).map((file) => `Falta ${file}`);

for (const file of FILES.filter((name) => name.endsWith('.js') && existsSync(join(dir, name)))) {
    const result = spawnSync(process.execPath, ['--check', join(dir, file)], { encoding: 'utf8' });
    if (result.status !== 0) errors.push(`${file}: ${result.stderr}`);
}

const manifest = JSON.parse(readFileSync(join(dir, 'manifest.json'), 'utf8'));
const { version } = JSON.parse(readFileSync('package.json', 'utf8'));
if (manifest.version !== version) errors.push(`manifest ${manifest.version} y package ${version} no coinciden`);

if (errors.length > 0) {
    console.error(errors.join('\n'));
    process.exit(1);
}
console.log(`${dir}: válido.`);
