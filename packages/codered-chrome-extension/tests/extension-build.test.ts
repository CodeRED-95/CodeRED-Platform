import { afterEach, describe, expect, it } from 'vitest';
import { mkdtemp, mkdir, writeFile, rm, readFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';

const temporaryDirectories: string[] = [];

async function fixture() {
  const directory = await mkdtemp(join(tmpdir(), 'codered-build-test-'));
  temporaryDirectories.push(directory);
  await mkdir(join(directory, 'assets'));
  const { version } = JSON.parse(await readFile('package.json', 'utf8'));
  await writeFile(join(directory, 'manifest.json'), JSON.stringify({
    version, background: { service_worker: 'background.js', type: 'module' },
    action: { default_popup: 'popup.html' }, options_page: 'options.html',
    content_scripts: [{ js: ['content.js'] }],
  }));
  await writeFile(join(directory, 'background.js'), 'import { value } from "./assets/shared.js"; globalThis.value = value;');
  await writeFile(join(directory, 'assets/shared.js'), 'export const value = 1;');
  await writeFile(join(directory, 'assets/popup.js'), 'import "./shared.js";');
  await writeFile(join(directory, 'assets/options.js'), 'import "./shared.js";');
  await writeFile(join(directory, 'content.js'), '(() => {})();');
  for (const page of ['popup', 'options']) {
    await writeFile(join(directory, `${page}.html`), `<script type="module" src="./assets/${page}.js"></script>`);
  }
  return directory;
}

function validate(directory: string) {
  const result = spawnSync(process.execPath, ['scripts/validate-extension-build.mjs', directory], { encoding: 'utf8' });
  return { status: result.status, output: result.stdout + result.stderr };
}

afterEach(async () => {
  for (const directory of temporaryDirectories.splice(0)) await rm(directory, { recursive: true, force: true });
});

describe('extension build script graph', () => {
  it('accepts a complete module worker with local static imports', async () => {
    expect(validate(await fixture()).status).toBe(0);
  });

  it('rejects missing transitive scripts before creating a release', async () => {
    const directory = await fixture();
    await writeFile(join(directory, 'assets/shared.js'), 'export { value } from "./missing.js";');
    const result = validate(directory);
    expect(result.status).toBe(1);
    expect(result.output).toContain('missing.js');
  });

  it('rejects dynamic imports inside worker dependencies', async () => {
    const directory = await fixture();
    await writeFile(join(directory, 'assets/shared.js'), 'export const value = () => import("./other.js");');
    const result = validate(directory);
    expect(result.status).toBe(1);
    expect(result.output).toContain('dinamico');
  });

  it('rejects remote code and imports outside the archive', async () => {
    const directory = await fixture();
    await writeFile(join(directory, 'background.js'), 'import "https://example.test/code.js";');
    expect(validate(directory).output).toContain('import no local');
    await writeFile(join(directory, 'background.js'), 'import "../outside.js";');
    expect(validate(directory).output).toContain('fuera del paquete');
  });

  it('checks the module graph of the popup as well as the worker', async () => {
    const directory = await fixture();
    await writeFile(join(directory, 'assets/popup.js'), 'import "./popup-missing.js";');
    expect(validate(directory).output).toContain('popup-missing.js');
  });

  it('does not interpret import text inside a string as executable code', async () => {
    const directory = await fixture();
    await writeFile(join(directory, 'assets/shared.js'), 'export const value = "import( is only text";');
    expect(validate(directory).status).toBe(0);
  });
});
