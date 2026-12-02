import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const read = (path: string) => readFileSync(join(root, path), 'utf8');

function files(directory: string): string[] {
  return readdirSync(join(root, directory), { withFileTypes: true }).flatMap((entry) => {
    const path = `${directory}/${entry.name}`;
    return entry.isDirectory() ? files(path) : /\.(?:svelte|[jt]s|css)$/.test(path) ? [path] : [];
  });

}

function visit(node: unknown, callback: (node: any) => void): void {
  if (!node || typeof node !== 'object') return;
  callback(node);
  for (const value of Object.values(node)) {
    if (Array.isArray(value)) value.forEach((child) => visit(child, callback));
    else if (value && typeof value === 'object') visit(value, callback);
  }
}

describe('native Woopify Banner migration boundaries', () => {
  test('removes local Alert imports and uses direct Banner without presentation overrides', () => {
    expect(existsSync(join(root, 'src/lib/components/ui/alert'))).toBe(false);
    let banners = 0;
    for (const path of files('src/lib')) {
      const source = read(path);
      expect(source, path).not.toMatch(/components\/ui\/alert|<Alert(?:[.\s>])|import\s+\*\s+as\s+Alert/);
      if (!path.endsWith('.svelte')) continue;
      visit(parse(source, { modern: true }).fragment, node => {
        if (node.type !== 'Component' || node.name !== 'Banner') return;
        banners++;
        expect(source, path).toMatch(/import\s*\{[^}]*\bBanner\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
        for (const attribute of node.attributes) {
          expect(attribute.type, path).not.toBe('SpreadAttribute');
          expect(attribute.name ?? '', path).not.toMatch(/^(?:class|style|role)(?::|$)/);
        }
        expect(node.attributes.some(attribute => attribute.name === 'tone'), path).toBe(true);
        expect(node.attributes.some(attribute => attribute.name === 'icon'), path).toBe(true);
      });
    }
    expect(banners).toBeGreaterThan(30);
  });
});

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-banner-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Compile the real Banner and custom Lucide icon, without feedback mocks.
  put('Host.svelte', `<script>
    import { Banner } from '@yan-ad/woopify';
    import { Package } from '@lucide/svelte';
    let {label} = $props();
    const tones = ['primary', 'purple', 'violet', 'indigo', 'blue', 'cyan', 'teal', 'green', 'lime', 'yellow', 'orange', 'red', 'pink', 'gray', 'success', 'warning', 'critical'];
  </script>
  <Banner id="default" heading={label} icon={Package}>{label}</Banner>
  {#each tones as tone}<Banner id={tone} {tone} heading="Status" icon={Package}>{label}</Banner>{/each}`);
  put('entry.ts', "export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'woopify-banner-runtime', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code,
        loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture() {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-banner-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  let runtime: any;
  let host: any;
  const target = window.document.createElement('main');
  window.document.body.append(target);
  async function cleanup() {
    if (host) await runtime.unmount(host);
    window.happyDOM.abort();
    for (const [key, descriptor] of saved) {
      if (descriptor) Object.defineProperty(globalThis, key, descriptor);
      else delete (globalThis as any)[key];
    }
    rmSync(directory, { recursive: true, force: true });
  }
  try {
    // A distinct evaluated bundle per Window prevents Svelte's DOM cache leaking.
    writeFileSync(join(directory, 'runtime.js'), await (bundlePromise ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    host = runtime.mount(runtime.Host, { target, props: { label: '<img src=x onerror=alert(1)> & "quoted"' } });
    async function settle() { for (let i = 0; i < 12; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    return { target, window, settle, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('Real Woopify Banner runtime (Happy DOM, not browser E2E)', () => {
  test('escapes heading and message, defaults to info/status and renders a decorative real Lucide icon', async () => {
    const h = await fixture();
    try {
      const banner = h.target.querySelector('#default')!;
      const label = '<img src=x onerror=alert(1)> & "quoted"';
      expect(banner.classList.contains('banner')).toBe(true);
      expect(banner.getAttribute('data-tone')).toBe('info');
      expect(banner.getAttribute('role')).toBe('status');
      expect(banner.querySelector('h2')?.textContent).toBe(label);
      expect(banner.querySelector('.message')?.textContent).toBe(label);
      expect(h.target.querySelector('img, script, [onerror]')).toBeNull();
      expect(banner.querySelectorAll('svg')).toHaveLength(1);
      const icon = banner.querySelector('.icon[aria-hidden="true"] svg')!;
      expect(icon).not.toBeNull();
      expect(icon.getAttribute('viewBox')).toBe('0 0 24 24');
      expect(icon.querySelector('path')).not.toBeNull();
      expect(banner.querySelector('[role="img"], title')).toBeNull();
    } finally { await h.cleanup(); }
  });

  test('preserves wide color tones and reserves assertive alert semantics for critical errors', async () => {
    const h = await fixture();
    try {
      for (const tone of ['primary', 'purple', 'violet', 'indigo', 'blue', 'cyan', 'teal', 'green', 'lime', 'yellow', 'orange', 'red', 'pink', 'gray', 'success', 'warning', 'critical']) {
        const banner = h.target.querySelector(`#${tone}`)!;
        expect(banner.getAttribute('data-tone')).toBe(tone);
        expect(banner.getAttribute('role')).toBe(tone === 'critical' ? 'alert' : 'status');
        expect(banner.querySelector('h2')?.textContent).toBe('Status');
        expect(banner.querySelector('.icon[aria-hidden="true"] svg path')).not.toBeNull();
      }
      expect(h.target.querySelectorAll('[role="alert"]')).toHaveLength(1);
      expect(h.target.querySelector('[role="alert"]')?.id).toBe('critical');
    } finally { await h.cleanup(); }
  });
});
