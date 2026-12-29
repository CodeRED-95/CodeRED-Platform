import { createHash } from 'node:crypto';
import { mkdir, mkdtemp, readFile, writeFile, readdir, rm, rename } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import { join, resolve, sep } from 'node:path';
import { build } from 'vite';

const root = process.cwd();
const pkg = JSON.parse(await readFile(join(root, 'package.json'), 'utf8'));
const versionSource = await readFile(join(root, 'src/shared/version.ts'), 'utf8');
if (!versionSource.includes(`'${pkg.version}'`)) throw new Error('Sincroniza la version antes de empaquetar.');
const release = join(root, 'release');
await mkdir(release, { recursive: true });
const temp = await mkdtemp(join(release, '.store-'));
const staged = join(temp, 'extension');
const temporaryZip = join(temp, 'package.zip');
const destination = join(release, `codered-chrome-store-${pkg.version}.zip`);

function run(command, args, cwd = root) {
  const result = spawnSync(command, args, { cwd, stdio: 'inherit' });
  if (result.error) throw result.error;
  if (result.status !== 0) throw new Error(`${command} termino con codigo ${result.status}`);
}

async function hashTree(directory, prefix = '') {
  const files = [];
  for (const item of (await readdir(directory, { withFileTypes: true })).sort((a, b) => a.name.localeCompare(b.name))) {
    const name = prefix + item.name;
    if (item.isDirectory()) files.push(...await hashTree(join(directory, item.name), name + '/'));
    else files.push([name, createHash('sha256').update(await readFile(join(directory, item.name))).digest('hex')]);
  }
  return files;
}

let originalDist;
try { originalDist = await hashTree(join(root, 'dist')); }
catch (error) { if (error.code !== 'ENOENT') throw error; }

try {
  // No vaciar dist: puede estar cargado en Chrome mientras se crea el ZIP.
  await build({ configFile: join(root, 'vite.config.ts'), build: { outDir: staged, emptyOutDir: true } });
  await build({ configFile: join(root, 'vite.content.config.ts'), build: { outDir: staged, emptyOutDir: false } });
  run(process.execPath, ['scripts/prepare-dist.mjs', staged]);
  const manifestPath = join(staged, 'manifest.json');
  const manifest = JSON.parse(await readFile(manifestPath, 'utf8'));
  delete manifest.key;
  delete manifest.update_url;
  await writeFile(manifestPath, JSON.stringify(manifest, null, 2) + '\n');
  run(process.execPath, ['scripts/validate-extension-build.mjs', staged]);

  if (process.platform === 'win32') {
    const quote = (value) => `'${value.replaceAll("'", "''")}'`;
    run('pwsh', ['-NoProfile', '-Command', `Add-Type -AssemblyName System.IO.Compression.FileSystem; [System.IO.Compression.ZipFile]::CreateFromDirectory(${quote(staged)}, ${quote(temporaryZip)})`]);
  } else run('zip', ['-r', temporaryZip, '.'], staged);
  if (originalDist && JSON.stringify(originalDist) !== JSON.stringify(await hashTree(join(root, 'dist')))) {
    throw new Error('dist cambio durante el empaquetado. No se entrega el ZIP.');
  }
  await rename(temporaryZip, destination);
  const data = await readFile(destination);
  console.log(`ZIP Chrome Web Store: ${destination}`);
  console.log(`Tamano: ${data.length} bytes`);
  console.log(`SHA-256: ${createHash('sha256').update(data).digest('hex')}`);
  console.log('La carpeta dist instalada se conservo sin cambios.');
} finally {
  const checked = resolve(temp);
  if (!checked.startsWith(resolve(release) + sep + '.store-')) throw new Error('Ruta temporal inesperada; no se elimina.');
  await rm(checked, { recursive: true, force: true });
}
