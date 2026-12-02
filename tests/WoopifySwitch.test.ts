import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const read = (path: string) => readFileSync(join(root, path), 'utf8');
const consumers = ['src/lib/SettingsRoot.svelte', 'src/lib/couriers/CourierServicePicker.svelte'];

function visit(node: any, callback: (node: any) => void): void {
  if (!node || typeof node !== 'object') return;
  callback(node);
  for (const value of Object.values(node)) {
    if (Array.isArray(value)) value.forEach((child) => visit(child, callback));
    else if (value && typeof value === 'object') visit(value, callback);
  }
}

describe('Direct Woopify Switch migration boundaries', () => {
  test('removes both adapters and imports native switches without custom presentation props', () => {
    expect(existsSync(join(root, 'src/lib/ui/SettingSwitch.svelte'))).toBe(false);
    expect(existsSync(join(root, 'src/lib/components/ui/switch'))).toBe(false);
    let switches = 0;
    for (const path of consumers) {
      const source = read(path);
      expect(source, path).toMatch(/import\s*\{[^}]*\bSwitch\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
      expect(source, path).not.toMatch(/SettingSwitch|components\/ui\/switch/);
      visit(parse(source, { modern: true }).fragment, (node) => {
        if (node.type !== 'Component' || node.name !== 'Switch') return;
        switches++;
        expect(node.attributes.some((attribute: any) => attribute.type === 'BindDirective' && attribute.name === 'checked'), path).toBe(true);
        for (const attribute of node.attributes) {
          expect(attribute.type, path).not.toBe('SpreadAttribute');
          expect(attribute.name ?? '', path).not.toMatch(/^(?:class|style|size|onCheckedChange)$/);
        }
      });
    }
    expect(switches).toBe(3);
  });
});

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-switch-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Only surrounding decoration and the network boundary are replaced. Both
  // production consumers, selection helpers and the pinned Switch are compiled.
  put('Decoration.svelte', '<span aria-hidden="true"></span>');
  put('icons.ts', "export { default as IconSearch, default as IconChevronRight, default as IconLink, default as ExternalLink, default as X, default as Package } from './Decoration.svelte';");
  put('ajax.ts', `export const requests = []; export const postWordPressRawAction = () => Promise.resolve({});
    export function postWordPressAction(action, data) {
      return new Promise((resolve, reject) => requests.push({ action, data, resolve, reject }));
    }`);
  put('Host.svelte', `<script>
    import SettingsRoot from '${join(root, consumers[0])}';
    import Picker from '${join(root, consumers[1])}';
    let { mode, bootstrap, couriers, initialState, acceptChanges = true } = $props();
    let state = $state(initialState);
    let disabled = $state(false);
    const changes = [];
    export function getState() { return $state.snapshot(state); }
    export function getChanges() { return changes; }
    export function setState(next) { state = next; }
    export function setDisabled(next) { disabled = next; }
  </script>
  {#if mode === 'settings'}<SettingsRoot {bootstrap} />{:else}
    <Picker {couriers} {state} {disabled} showSearch={false} i18n={{}}
      onChange={(next) => { changes.push(next); if (acceptChanges) state = next; }} />
  {/if}`);
  put('entry.ts', "export { mount, unmount, flushSync } from 'svelte'; export { default as Host } from './Host.svelte'; export { requests } from './ajax';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'woopify-switch-runtime', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onResolve({ filter: /^@tabler\/icons-svelte$/ }, () => ({ path: join(directory, 'icons.ts') }));
      builder.onResolve({ filter: /(?:^|\/)(?:SettingsIcon|CourierLogo)\.svelte$/ }, () => ({ path: join(directory, 'Decoration.svelte') }));
      builder.onResolve({ filter: /wordpress\/ajax$/ }, () => ({ path: join(directory, 'ajax.ts') }));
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

const bootstrap = (toggles = { insurance: false, cod: true }) => ({
  mode: 'configured', toggles, toolbar: { title: 'Transactions', rootLabel: 'KiriminAja', rootUrl: '/wp-admin/admin.php?page=kiriminaja-setting', logoUrl: '/logo.svg' },
  groups: [{ label: 'Shipping', items: [
    { label: 'Insurance', description: 'Insure shipments', icon: 'insurance', toggle: 'insurance' },
    { label: 'Cash on delivery', description: 'Accept COD', icon: 'cod', toggle: 'cod' },
  ] }],
  i18n: { saveFailed: 'Unable to save' },
});
const couriers = [
  { code: 'alpha', name: 'Alpha', services: [
    { code: 'REG', name: 'Regular' }, { code: 'EXP', name: 'Express' },
    { code: 'OLD', name: 'Retired', unavailable: true },
  ] },
  { code: 'gone', name: 'Gone', unavailable: true, services: [{ code: 'OLD', name: 'Historical', unavailable: true }] },
  { code: 'empty', name: 'Empty', services: [] },
];

async function fixture(props: Record<string, unknown>) {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-switch-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  // Happy DOM has no canvas renderer. Shim only its drawing API, keeping the
  // real Spinner, loading status and component lifecycle in the compiled tree.
  window.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
    ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map(name => [name, () => {}]),
  )) as any;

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
    const control = (label: string): HTMLInputElement => {
      const element = target.querySelector(`input[role="switch"][aria-label="${label}"]`);
      if (!element) throw new Error(`Missing native switch: ${label}`);
      return element as unknown as HTMLInputElement;
    };
    return { target, host, requests: runtime.requests, control, settle, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('Compiled production Woopify Switch consumers (Happy DOM, not browser E2E)', () => {
  test('saves both settings in both directions and blocks repeat clicks while pending', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: bootstrap() });
    try {
      for (const [label, action, field, initial] of [
        ['Insurance', 'kiriof_store_insurance_data', 'enable_insurance', false],
        ['Cash on delivery', 'kiriof_store_config_data', 'enable_cod', true],
      ] as const) {
        const input = h.control(label);
        expect(input.type).toBe('checkbox');
        expect(input.classList.contains('woopify-switch')).toBe(true);
        expect(input.checked).toBe(initial);
        for (const checked of [!initial, initial]) {
          const before = h.requests.length;
          input.click(); await h.settle();
          expect(input.checked).toBe(checked);
          expect(input.disabled).toBe(true);
          expect(h.requests).toHaveLength(before + 1);
          const request = h.requests[before];
          expect(request.action).toBe(action);
          expect(request.data).toEqual({ [field]: checked ? 'yes' : 'no' });
          input.click(); await h.settle();
          expect(h.requests).toHaveLength(before + 1);
          request.resolve({}); await h.settle();
          expect(input.disabled).toBe(false);
          expect(input.checked).toBe(checked);
          expect(h.target.querySelector('[role="alert"]')).toBeNull();
        }
      }
    } finally { await h.cleanup(); }
  });

  test('rolls back rejected settings saves in both directions and permits retry', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: bootstrap() });
    try {
      for (const [label, initial, failure, message] of [
        ['Insurance', false, new Error('Insurance save rejected'), 'Insurance save rejected'],
        ['Cash on delivery', true, 'non-Error rejection', 'Unable to save'],
      ] as const) {
        const input = h.control(label);
        input.click(); await h.settle();
        expect(input.checked).toBe(!initial);
        expect(input.disabled).toBe(true);
        // The same real native input must reflect restored parent state, not just
        // an error message or a remounted control hiding broken bind rollback.
        h.requests.at(-1).reject(failure); await h.settle();
        expect(h.control(label)).toBe(input);
        expect(input.checked).toBe(initial);
        expect(input.disabled).toBe(false);
        const error = h.target.querySelector('.banner[role="alert"]')!;
        expect(error.getAttribute('data-tone')).toBe('critical');
        expect(error.querySelector('.icon[aria-hidden="true"] svg')).not.toBeNull();
        expect(error.querySelector('.message')?.textContent?.trim()).toBe(message);
        input.click(); await h.settle();
        expect(input.checked).toBe(!initial);
        expect(h.target.querySelector('[role="alert"]')).toBeNull();
        h.requests.at(-1).resolve({}); await h.settle();
        expect(input.checked).toBe(!initial);
        expect(input.disabled).toBe(false);
      }
    } finally { await h.cleanup(); }
  });

  test('courier and service toggles update parent selection and follow external parent changes', async () => {
    const h = await fixture({ mode: 'picker', couriers, initialState: { selection: {}, remembered: {} } });
    try {
      const courier = h.control('Enable Alpha services');
      const regular = h.control('Enable Regular for Alpha');
      const express = h.control('Enable Express for Alpha');
      courier.click(); await h.settle();
      expect(h.host.getState().selection).toEqual({ alpha: ['REG', 'EXP'] });
      expect([courier.checked, regular.checked, express.checked]).toEqual([true, true, true]);
      regular.click(); await h.settle();
      expect(h.host.getState().selection).toEqual({ alpha: ['EXP'] });
      expect([courier.checked, regular.checked, express.checked]).toEqual([true, false, true]);
      expect(h.target.textContent).toContain('Partially enabled');
      courier.click(); await h.settle();
      expect(h.host.getState().selection).toEqual({});
      expect(express.checked).toBe(false);
      courier.click(); await h.settle();
      expect(h.host.getState().selection).toEqual({ alpha: ['EXP'] });
      expect(express.checked).toBe(true);
      h.host.setState({ selection: { alpha: ['REG'] }, remembered: {} }); await h.settle();
      expect([courier.checked, regular.checked, express.checked]).toEqual([true, true, false]);
      expect(h.host.getChanges()).toHaveLength(4);
    } finally { await h.cleanup(); }
  });

  test('disabled and unavailable choices cannot enable; selected historical choices can be removed', async () => {
    const h = await fixture({ mode: 'picker', couriers, initialState: { selection: { gone: ['OLD'] }, remembered: {} } });
    try {
      const retired = h.control('Enable Retired for Alpha');
      const empty = h.control('Enable Empty services');
      expect(retired.disabled).toBe(true);
      expect(empty.disabled).toBe(true);
      retired.click(); empty.click(); await h.settle();
      expect(h.host.getChanges()).toHaveLength(0);
      h.host.setDisabled(true); await h.settle();
      const inputs = [...h.target.querySelectorAll('input[role="switch"]')];
      expect(inputs.length).toBe(7);
      for (const input of inputs) { expect((input as any).disabled).toBe(true); (input as any).click(); }
      await h.settle();
      expect(h.host.getChanges()).toHaveLength(0);
      expect(h.host.getState().selection).toEqual({ gone: ['OLD'] });
      h.host.setDisabled(false); await h.settle();
      const historical = h.control('Enable Historical for Gone');
      const gone = h.control('Enable Gone services');
      expect(historical.checked).toBe(true);
      expect(historical.disabled).toBe(false);
      expect(gone.disabled).toBe(false);
      historical.click(); await h.settle();
      expect(h.host.getState().selection.gone ?? []).toEqual([]);
      expect(historical.checked).toBe(false);
      expect(historical.disabled).toBe(true);
      expect(gone.checked).toBe(false);
      expect(gone.disabled).toBe(true);
      gone.click(); historical.click(); await h.settle();
      expect(h.host.getChanges()).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
});
