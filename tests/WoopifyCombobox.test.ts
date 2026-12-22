import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-combobox-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  put('Host.svelte', `<script>
import Courier from '${join(root, 'src/lib/transactions/CourierCombobox.svelte')}';
import Service from '${join(root, 'src/lib/transactions/CourierOptionCombobox.svelte')}';
import Location from '${join(root, 'src/lib/transactions/ShipmentLocationCombobox.svelte')}';
import Subdistrict from '${join(root, 'src/lib/onboarding/SubdistrictCombobox.svelte')}';
let { mode, initialValue = '', options = [], locations = [], currentLocation, currentLocationId = 1 } = $props();
let value = $state(initialValue), disabled = $state(false), areas = $state([]), loading = $state(false);
let parentQuery = $state(''), committed = $state(initialValue);
const changes = [], searches = [], selections = [];
function change(next) { changes.push(next); value = next; }
export function getChanges() { return changes; }
export function getSearches() { return searches; }
export function getSelections() { return selections; }
export function setValue(next) { value = next; }
export function setDisabled(next) { disabled = next; }
export function replaceAreas(next, pending = false) { areas = next; loading = pending; }
</script>
{#if mode === 'courier'}<Courier {value} {options} {disabled} placeholder="Courier" onChange={change} />
{:else if mode === 'service'}<Service {value} {options} {disabled} placeholder="Service" selectedLabel={(option) => option.service_name + ' delivery'} onChange={change} />
{:else if mode === 'location'}<Location {value} {locations} {currentLocation} {currentLocationId} {disabled} placeholder="Location" onChange={change} />
{:else}<Subdistrict value={parentQuery || committed || ''} {areas} {loading} placeholder="Subdistrict"
loadingText="Searching areas" noResultsText="No areas" typeMoreText="Type three characters"
onSearch={(query) => { searches.push(query); parentQuery = query; loading = query.trim().length >= 3; areas = []; }}
onSelect={(area) => { selections.push(area); committed = String(area.text ?? area.label ?? ''); parentQuery = ''; }} />{/if}`);
  put('entry.ts', "import '../../src/lib/woopify-icons'; export { mount, unmount, flushSync } from 'svelte'; export { default as Host } from './Host.svelte';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'woopify-combobox-runtime', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onResolve({ filter: /^\$lib\// }, ({ path }) => {
        const base = join(root, 'src/lib', path.slice(5));
        const resolved = [base, base.replace(/\.js$/, '.ts'), `${base}.ts`, join(base, 'index.ts')].find((candidate) => existsSync(candidate) && statSync(candidate).isFile());
        return { path: resolved ?? join(base, 'index.ts') };
      });
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code,
        loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code,
        loader: 'js',
      }));
    } }],
  });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture(props: Record<string, unknown>) {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-combobox-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { HTMLAnchorElement: window.HTMLAnchorElement, window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLInputElement: window.HTMLInputElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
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
    // Evaluate a separate bundle per Window: Svelte caches native DOM prototypes.
    writeFileSync(join(directory, 'runtime.js'), await (bundlePromise ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    host = runtime.mount(runtime.Host, { target, props });
    async function settle() { for (let i = 0; i < 12; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    const input = target.querySelector('input[role="combobox"]') as any;
    const options = () => [...window.document.querySelectorAll('[role="option"]')] as any[];
    async function key(key: string) { input.dispatchEvent(new window.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })); await settle(); }
    async function search(text: string) { input.value = text; input.dispatchEvent(new window.Event('input', { bubbles: true })); await settle(); }
    return { target, window, host, input, options, key, search, settle, cleanup };
  } catch (error) { await cleanup(); throw error; }
}


describe('Production native domain Combobox fields (Happy DOM, not browser E2E)', () => {
  test('courier filters case-insensitively, skips disabled keyboard choices and reports one selected value', async () => {
    const h = await fixture({ mode: 'courier', options: [
      { value: 'old', label: 'Retired', disabled: true },
      { value: 'jne', label: 'JNE Express' }, { value: 'jnt', label: 'J&T Cargo' },
    ] });
    try {
      expect(h.input.classList.contains('woopify-combobox-input')).toBe(true);
      expect(h.input.getAttribute('aria-label')).toBe('Courier');
      expect(h.target.querySelector('.indicator svg')).not.toBeNull();
      await h.key('ArrowDown');
      expect(h.window.document.getElementById(h.input.getAttribute('aria-activedescendant'))?.textContent).toContain('JNE Express');
      h.options()[0].click(); await h.settle();
      expect(h.host.getChanges()).toEqual([]);
      await h.key('Enter');
      expect(h.host.getChanges()).toEqual(['jne']);
      expect(h.input.value).toBe('JNE Express');
      await h.search('cArGo');
      expect(h.options().map((option) => option.textContent)).toEqual(['J&T Cargo']);
      await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getChanges()).toEqual(['jne', 'jnt']);
      await h.search('missing');
      expect(h.options()).toHaveLength(0);
      expect(h.window.document.body.textContent).toContain('No courier found.');
      await h.key('Escape');
      expect(h.input.value).toBe('J&T Cargo');
      h.host.setValue('jne'); await h.settle();
      expect(h.input.value).toBe('JNE Express');
      h.host.setDisabled(true); await h.settle();
      expect(h.input.disabled).toBe(true);
      await h.key('ArrowDown'); await h.key('Enter');
      expect(h.input.getAttribute('aria-expanded')).toBe('false');
      expect(h.host.getChanges()).toHaveLength(2);
    } finally { await h.cleanup(); }
  });

  test('service labels retain formatted and numeric prices, and callbacks use the service composite key', async () => {
    const h = await fixture({ mode: 'service', options: [
      { service_code: 'OLD', service_name: 'Retired', raw_price: 9000, disabled: true },
      { service_code: 'REG', service_name: 'Regular', price: 'Rp 12.345' },
      { service_code: 'EXP', service_name: 'Express', raw_price: 25000 },
      { service_code: 'FREE', service_name: 'Free', raw_price: 0 },
    ] });
    try {
      await h.key('ArrowDown');
      expect(h.options().map((option) => option.textContent)).toEqual([
        'Retired delivery — Rp9.000', 'Regular delivery — Rp 12.345',
        'Express delivery — Rp25.000', 'Free delivery — Rp0',
      ]);
      expect(h.options()[0].getAttribute('aria-disabled')).toBe('true');
      h.options()[0].click(); await h.settle();
      expect(h.host.getChanges()).toEqual([]);
      await h.key('Enter');
      expect(h.host.getChanges()).toEqual(['REG|Regular']);
      expect(h.input.value).toBe('Regular delivery — Rp 12.345');
      await h.search('25.000'); await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getChanges()).toEqual(['REG|Regular', 'EXP|Express']);
      h.host.setDisabled(true); await h.settle();
      expect(h.input.disabled).toBe(true);
      await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getChanges()).toHaveLength(2);
    } finally { await h.cleanup(); }
  });

  test('shipment prepends the absent current location, disables it and selects an alternate string id', async () => {
    const current = { id: 1, name: 'Current warehouse', address: 'Jakarta' };
    const h = await fixture({ mode: 'location', currentLocation: current, locations: [
      { id: 2, name: 'Bandung warehouse', address: 'Bandung' }, { id: 3, name: 'Solo', address: '' },
    ] });
    try {
      expect(h.input.value).toBe('Current warehouse — Jakarta');
      await h.key('ArrowDown');
      expect(h.options().map((option) => option.textContent)).toEqual(['Current warehouse — Jakarta', 'Bandung warehouse — Bandung', 'Solo']);
      expect(h.options()[0].getAttribute('aria-disabled')).toBe('true');
      h.options()[0].click(); await h.settle();
      expect(h.host.getChanges()).toEqual([]);
      await h.key('Enter');
      expect(h.host.getChanges()).toEqual(['2']);
      expect(h.input.value).toBe('Bandung warehouse — Bandung');
      await h.search('solo'); await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getChanges()).toEqual(['2', '3']);
      h.host.setDisabled(true); await h.settle();
      expect(h.input.disabled).toBe(true);
      await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getChanges()).toHaveLength(2);
    } finally { await h.cleanup(); }
  });

  test('shipment does not duplicate a current location already in results', async () => {
    const current = { id: 1, name: 'Current', address: '' };
    const h = await fixture({ mode: 'location', currentLocation: current, locations: [current] });
    try {
      await h.key('ArrowDown');
      expect(h.options()).toHaveLength(1);
      expect(h.input.hasAttribute('aria-activedescendant')).toBe(false);
      await h.key('Enter');
      expect(h.host.getChanges()).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('onboarding mirrors the parent search query and retains the committed label across asynchronous result replacement', async () => {
    const h = await fixture({ mode: 'subdistrict', initialValue: 'Original district' });
    const area = { id: 12, text: 'Bandung district' };
    try {
      expect(h.input.value).toBe('Original district');
      await h.search('ba');
      expect(h.host.getSearches()).toEqual(['ba']);
      expect(h.window.document.body.textContent).toContain('Type three characters');
      await h.key('Escape');
      expect(h.input.value).toBe('Original district');
      await h.search('ban');
      expect(h.window.document.body.textContent).toContain('Searching areas');
      h.host.replaceAreas([area]); await h.settle();
      expect(h.options().map((option) => option.textContent)).toEqual(['Bandung district']);
      await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getSelections()).toEqual([area]);
      expect(h.input.value).toBe('Bandung district');
      expect(h.host.getSearches()).toEqual(['ba', 'ban']);
      // Same shape as OnboardingApp: onSearch changes value immediately while
      // results are pending; it must not overwrite the committed selection.
      await h.search('sol');
      h.input.dispatchEvent(new h.window.Event('blur')); await h.settle();
      expect(h.input.value).toBe('Bandung district');
      h.host.replaceAreas([{ id: '20', label: 'Solo district' }]); await h.settle();
      expect(h.input.value).toBe('Bandung district');
      await h.key('ArrowDown');
      const retained = h.options().find((option) => option.textContent === 'Bandung district');
      expect(retained?.getAttribute('aria-disabled')).toBe('true');
      retained.click(); await h.settle();
      expect(h.host.getSelections()).toHaveLength(1);
      await h.key('Escape'); await h.search('sol');
      h.host.replaceAreas([{ id: '20', label: 'Solo district' }]); await h.settle();
      await h.key('ArrowDown'); await h.key('Enter');
      expect(h.host.getSelections()).toEqual([area, { id: '20', label: 'Solo district' }]);
      expect(h.input.value).toBe('Solo district');
      await h.search('zzz'); h.host.replaceAreas([]); await h.settle();
      expect(h.options()).toHaveLength(0);
      expect(h.window.document.body.textContent).toContain('No areas');
      await h.key('Escape');
      expect(h.input.value).toBe('Solo district');
      expect(h.host.getSearches()).toEqual(['ba', 'ban', 'sol', 'sol', 'zzz']);
    } finally { await h.cleanup(); }
  });
});
