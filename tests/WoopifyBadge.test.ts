import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { normalizeBadgeTone } from '../src/lib/admin-list/badge-tone';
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

describe('Woopify badge migration boundaries', () => {
  test('admin source and styles cannot restore legacy custom badge classes', () => {
    const legacyBadge = /\bkiriof-(?:transaction-status|print-status|payment-type|linked-profile__badge|diagnostics?__badge|setting-item__status)\b/;
    for (const path of [...files('src/lib'), ...files('src/styles')]) {
      expect(read(path), path).not.toMatch(legacyBadge);
    }
    expect(read('src/lib/transaction-detail/TransactionDetail.svelte')).not.toMatch(/rounded-full bg-(?:sky|amber)-100/);
  });

  test('removes the obsolete badge recipe and status wrapper', () => {
    expect(existsSync(join(root, 'src/lib/components/ui/badge'))).toBe(false);
    expect(existsSync(join(root, 'src/lib/admin-list/StatusBadge.svelte'))).toBe(false);
    for (const path of files('src/lib')) {
      expect(read(path), path).not.toMatch(/(?:components\/ui\/badge|StatusBadge|badgeVariants)/);
    }
  });

  test('all admin badges import Woopify directly with native props and default sizing', () => {
    let badges = 0;
    const consumers = new Set<string>();
    for (const path of files('src/lib').filter((path) => path.endsWith('.svelte'))) {
      const source = read(path);
      visit(parse(source, { modern: true }).fragment, (node) => {
        if (node.type !== 'Component' || node.name !== 'Badge') return;
        badges++;
        consumers.add(path);
        expect(source, path).toMatch(/import\s*\{[^}]*\bBadge\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
        for (const attribute of node.attributes) {
          expect(attribute.type, path).not.toBe('SpreadAttribute');
          expect(attribute.name ?? '', path).not.toMatch(/^(?:class|style|variant|size|inlineSize)(?::|$)/);
        }
        visit(node.fragment, (child) => {
          // Glyphs must use Badge's icon prop, not child components or raw SVGs.
          expect(child.type, path).not.toBe('Component');
          if (child.type === 'RegularElement') expect(child.name, path).not.toBe('svg');
          expect(child.type, path).not.toBe('HtmlTag');
        });
      });
    }
    expect(badges).toBeGreaterThan(15);
    expect([...consumers].sort()).toEqual([
      'src/lib/SettingsRoot.svelte',
      'src/lib/couriers/CourierServicePicker.svelte',
      'src/lib/onboarding/OnboardingApp.svelte',
      'src/lib/pickup-detail/PickupDetail.svelte',
      'src/lib/settings/AccountSection.svelte',
      'src/lib/settings/GoogleMapsIntegration.svelte',
      'src/lib/settings/TechnicalSection.svelte',
      'src/lib/transaction-detail/TransactionDetail.svelte',
      'src/lib/transactions/TransactionsApp.svelte',
      'src/lib/ui/KiriofMultiFilter.svelte',
      'src/lib/ui/PluginUpdateDialog.svelte',
    ]);
  });

  test('buyer code remains independent of Woopify and admin badge helpers', () => {
    const buyerFiles = files('src/buyer');
    expect(buyerFiles.length).toBeGreaterThan(0);
    for (const path of buyerFiles) {
      expect(read(path), path).not.toContain('@yan-ad/woopify');
      expect(read(path), path).not.toMatch(/(?:components\/ui\/badge|admin-list\/(?:badge-tone|StatusBadge))/);
    }
  });
});

describe('normalizeBadgeTone', () => {
  for (const [input, expected] of [
    ['danger', 'critical'],
    ...['primary', 'purple', 'violet', 'indigo', 'blue', 'cyan', 'teal', 'green', 'lime', 'yellow', 'orange', 'red', 'pink', 'gray', 'auto', 'neutral', 'info', 'success', 'caution', 'warning', 'critical'].map((tone) => [tone, tone]),
    ...['', 'unknown', 'WARNING', ' danger ', '<script>', 'constructor', '__proto__'].map((tone) => [tone, 'neutral']),
  ]) test(`${JSON.stringify(input)} becomes ${expected}`, () => {
    expect(normalizeBadgeTone(input)).toBe(expected);
  });
});

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-badge-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Compile the pinned real Badge and Lucide icon; neither is mocked.
  put('Host.svelte', `<script>
    import { Badge } from '@yan-ad/woopify';
    import { Package } from '@lucide/svelte';
    let {label} = $props();
  </script>
  <Badge id="default">{label}</Badge>
  <Badge id="warning" tone="warning" icon={Package}>{label}</Badge>
  <Badge id="teal" tone="teal" icon={Package}>Teal</Badge>
  <Badge id="purple" tone="purple">Purple</Badge>
  <Badge id="primary" tone="primary">Primary</Badge>
  <Badge id="strong" tone="critical" color="strong">Critical</Badge>`);
  put('entry.ts', "export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'woopify-badge-runtime', setup(builder) {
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
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-badge-runtime-'));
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

describe('Real Woopify Badge runtime (Happy DOM, not browser E2E)', () => {
  test('escapes labels and preserves native default tone, color and size', async () => {
    const h = await fixture();
    try {
      const badge = h.target.querySelector('#default')!;
      expect(badge.classList.contains('badge')).toBe(true);
      expect(badge.getAttribute('data-tone')).toBe('auto');
      expect(badge.getAttribute('data-color')).toBe('base');
      expect(badge.getAttribute('data-size')).toBe('base');
      expect(badge.querySelector('.badge-content')?.textContent).toBe('<img src=x onerror=alert(1)> & "quoted"');
      expect(h.target.querySelector('img, script, [onerror]')).toBeNull();
      expect(badge.querySelector('svg, .badge-icon')).toBeNull();
      expect(badge.classList.contains('has-icon')).toBe(false);
      for (const tone of ['primary', 'teal', 'purple']) {
        expect(h.target.querySelector(`#${tone}`)?.getAttribute('data-tone')).toBe(tone);
      }
      const strong = h.target.querySelector('#strong')!;
      expect(strong.getAttribute('data-tone')).toBe('critical');
      expect(strong.getAttribute('data-color')).toBe('strong');
      expect(strong.getAttribute('data-size')).toBe('base');
    } finally { await h.cleanup(); }
  });

  test('renders the native warning tone and a decorative real Lucide icon', async () => {
    const h = await fixture();
    try {
      const badge = h.target.querySelector('#warning')!;
      expect(badge.getAttribute('data-tone')).toBe('warning');
      expect(badge.getAttribute('data-color')).toBe('base');
      expect(badge.getAttribute('data-size')).toBe('base');
      expect(badge.classList.contains('has-icon')).toBe(true);
      expect(badge.querySelectorAll('svg')).toHaveLength(1);
      const icon = badge.querySelector('.badge-icon [aria-hidden="true"] svg')!;
      expect(icon).not.toBeNull();
      expect(icon.getAttribute('viewBox')).toBe('0 0 24 24');
      expect(icon.querySelector('path')).not.toBeNull();
      expect(badge.querySelector('[role="img"], [aria-label], title')).toBeNull();
      expect(badge.querySelector('.badge-content')?.textContent).toBe(h.target.querySelector('#default .badge-content')?.textContent);
    } finally { await h.cleanup(); }
  });
});
