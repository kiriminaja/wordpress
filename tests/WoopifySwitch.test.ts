import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog } from './helpers/native-dialog';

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
    expect(switches).toBe(4);
  });
});

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-switch-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Keep production decoration and real Lucide icons: native Icon requires
  // actual icon components, not a partial export inventory that drifts.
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
    let settings;
    export function guardNavigation(navigate) { return settings.guardNavigation(navigate); }
    const changes = [];
    export function getState() { return $state.snapshot(state); }
    export function getChanges() { return changes; }
    export function setState(next) { state = next; }
    export function setDisabled(next) { disabled = next; }
  </script>
  {#if mode === 'settings'}<SettingsRoot bind:this={settings} {bootstrap} />{:else}
    <Picker {couriers} {state} {disabled} showSearch={false} i18n={{}}
      onChange={(next) => { changes.push(next); if (acceptChanges) state = next; }} />
  {/if}`);
  put('entry.ts', "export { mount, unmount, flushSync } from 'svelte'; export { default as Host } from './Host.svelte'; export { requests } from './ajax';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'woopify-switch-runtime', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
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

  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { history: window.history, location: window.location, CSS: window.CSS, HTMLDialogElement: window.HTMLDialogElement, HTMLDivElement: window.HTMLDivElement, HTMLFormElement: window.HTMLFormElement, HTMLCanvasElement: window.HTMLCanvasElement, HTMLAnchorElement: window.HTMLAnchorElement, window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLInputElement: window.HTMLInputElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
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
    return { target, document: window.document, window, host, requests: runtime.requests, control, settle, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('Compiled production Woopify Switch consumers (Happy DOM, not browser E2E)', () => {
  const saveBar = (h: any) => h.document.querySelector('[data-woopify-save-bar-host] .positioner');
  const feedback = (h: any) => h.document.querySelector('.toast');
  const button = (h: any, label: string) => [...saveBar(h).querySelectorAll('button')].find((element: any) => element.textContent.trim() === label) as HTMLButtonElement;

  test('drafts make no requests; native Save persists both endpoints sequentially and disables switches while pending', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: bootstrap() });
    try {
      expect(saveBar(h).hidden).toBe(true);
      for (const [insurance, cod] of [[true, false], [false, true]]) {
        const before = h.requests.length;
        h.control('Insurance').click(); h.control('Cash on delivery').click(); await h.settle();
        expect(h.requests).toHaveLength(before);
        // The real shared feedback portal completes its 240ms toast/bar phase transition.
        await new Promise((resolve) => setTimeout(resolve, 300)); await h.settle();
        expect(saveBar(h).getAttribute('aria-hidden')).toBe('false');
        button(h, 'Save').click(); await h.settle();
        expect(h.requests).toHaveLength(before + 1);
        expect(h.requests[before].action).toBe('kiriof_store_insurance_data');
        expect(h.requests[before].data).toEqual({ enable_insurance: insurance ? 'yes' : 'no' });
        expect(feedback(h).textContent).toContain('Saving changes');
        expect(feedback(h).querySelector('.loading-indicator canvas')).not.toBeNull();
        for (const label of ['Insurance', 'Cash on delivery']) { expect(h.control(label).disabled).toBe(true); h.control(label).click(); }
        button(h, 'Save').click(); button(h, 'Discard').click(); await h.settle();
        expect(h.requests).toHaveLength(before + 1);
        h.requests[before].resolve({}); await h.settle();
        expect(h.requests).toHaveLength(before + 2);
        expect(h.requests[before + 1].action).toBe('kiriof_store_config_data');
        expect(h.requests[before + 1].data).toEqual({ enable_cod: cod ? 'yes' : 'no' });
        expect(h.control('Insurance').disabled).toBe(true);
        h.requests[before + 1].resolve({}); await h.settle();
        expect(feedback(h).textContent).toContain('Changes saved');
        expect(feedback(h).querySelector('.loading-indicator')).toBeNull();
        expect(saveBar(h).hidden).toBe(true);
        expect(h.control('Insurance').checked).toBe(insurance);
        expect(h.control('Cash on delivery').checked).toBe(cod);
        expect(h.control('Insurance').disabled).toBe(false);
      }
    } finally { await h.cleanup(); }
  });

  test('rejected saves preserve drafts and dirty navigation guard; retry persists the same draft', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: bootstrap() });
    try {
      let navigations = 0;
      expect(await h.host.guardNavigation(() => { navigations++; })).toBe(true);
      h.control('Insurance').click(); await h.settle();
      expect(h.requests).toHaveLength(0);
      expect(await h.host.guardNavigation(() => { navigations++; })).toBe(false);
      button(h, 'Save').click(); await h.settle();
      h.requests[0].reject(new Error('Insurance save rejected')); await h.settle();
      expect(feedback(h).textContent).toContain('Insurance save rejected');
      expect(feedback(h).classList.contains('is-error')).toBe(true);
      expect(feedback(h).querySelector('.loading-indicator')).toBeNull();
      expect(h.control('Insurance').checked).toBe(true);
      expect(h.control('Insurance').disabled).toBe(false);
      expect(await h.host.guardNavigation(() => { navigations++; })).toBe(false);
      expect(navigations).toBe(1);
      button(h, 'Save').click(); await h.settle();
      expect(h.requests).toHaveLength(2);
      expect(h.requests[1].data).toEqual({ enable_insurance: 'yes' });
      h.requests[1].resolve({}); await h.settle();
      expect(saveBar(h).hidden).toBe(true);
      expect(await h.host.guardNavigation(() => { navigations++; })).toBe(true);
      expect(navigations).toBe(2);
    } finally { await h.cleanup(); }
  });

  test('partial success advances only its baseline and retry sends only the failed endpoint', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: bootstrap() });
    try {
      h.control('Insurance').click(); h.control('Cash on delivery').click(); await h.settle();
      button(h, 'Save').click(); await h.settle();
      h.requests[0].resolve({}); await h.settle();
      h.requests[1].reject('non-Error rejection'); await h.settle();
      expect(feedback(h).textContent).toContain('Unable to save');
      expect(h.control('Insurance').checked).toBe(true);
      expect(h.control('Cash on delivery').checked).toBe(false);
      button(h, 'Save').click(); await h.settle();
      expect(h.requests).toHaveLength(3);
      expect(h.requests[2].action).toBe('kiriof_store_config_data');
      expect(h.requests[2].data).toEqual({ enable_cod: 'no' });
      h.requests[2].resolve({}); await h.settle();
      expect(saveBar(h).hidden).toBe(true);
    } finally { await h.cleanup(); }
  });

  test('Discard restores the successful partial-save baseline, shows toast and allows navigation without a request', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: bootstrap() });
    try {
      h.control('Insurance').click(); h.control('Cash on delivery').click(); await h.settle();
      button(h, 'Save').click(); await h.settle();
      h.requests[0].resolve({}); await h.settle();
      h.requests[1].reject(new Error('COD failed')); await h.settle();
      button(h, 'Discard').click(); await h.settle();
      expect(h.requests).toHaveLength(2);
      expect(h.control('Insurance').checked).toBe(true);
      expect(h.control('Cash on delivery').checked).toBe(true);
      expect(saveBar(h).hidden).toBe(true);
      expect(feedback(h).textContent).toContain('Changes discarded');
      expect(h.target.querySelector('.banner[role="alert"]')).toBeNull();
      let navigated = false;
      expect(await h.host.guardNavigation(() => { navigated = true; })).toBe(true);
      expect(navigated).toBe(true);
    } finally { await h.cleanup(); }
  });

  test('courier and service toggles update parent selection and follow external parent changes', async () => {
    const h = await fixture({ mode: 'picker', couriers, initialState: { selection: {}, remembered: {} } });
    try {
      expect(h.target.querySelector('[aria-label="Enable Regular for Alpha"]')).toBeNull();
      h.target.querySelector<HTMLButtonElement>('button[aria-label="Show Alpha services"]')!.click(); await h.settle();
      const courier = h.control('Enable Alpha services');
      const regular = h.control('Enable Regular for Alpha');
      const express = h.control('Enable Express for Alpha');
      courier.click(); await h.settle();
      expect(h.host.getState().selection).toEqual({ alpha: ['REG', 'EXP'] });
      expect([courier.checked, regular.checked, express.checked]).toEqual([true, true, true]);
      regular.click(); await h.settle();
      expect(h.host.getState().selection).toEqual({ alpha: ['EXP'] });
      expect([courier.checked, regular.checked, express.checked]).toEqual([true, false, true]);
      expect(h.target.textContent).toContain('1 of 3 services on');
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
      for (const name of ['Alpha', 'Gone']) h.target.querySelector<HTMLButtonElement>(`button[aria-label="Show ${name} services"]`)!.click();
      await h.settle();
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
