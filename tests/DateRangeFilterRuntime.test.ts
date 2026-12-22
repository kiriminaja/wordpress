import { afterAll, describe, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
let bundleBuildCount = 0;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.date-range-build-'));
  bundleBuildCount++;
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Only icon decoration and deferred module transport are replaced. Native
  // Woopify DateField validation, bindings, buttons and popovers stay real.
  put('Icon.svelte', `<script>let props = $props();</script><svg aria-hidden="true" {...props}></svg>`);
  put('icons.ts', `export {default as IconCalendar, default as IconChevronDown, default as IconLoader2} from './Icon.svelte';`);
  put('panel-load.ts', `let next; export let panelLoadCount = 0; export function delayPanel(){let resolve, reject; next = new Promise((yes, no) => {resolve = yes; reject = no}); return {resolve, reject};} export function loadPanel(loader){panelLoadCount++; const gate = next ?? Promise.resolve(); next = undefined; return gate.then(loader);}`);
  put('Host.svelte', `<script>import Production from '${join(root, 'src/lib/ui/DateRangeFilter.svelte')}'; let {props} = $props(); let current = $state(props); export function update(next){current = {...current, ...next};}</script><Production {...current} />`);
  put('entry.ts', `export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte'; export {delayPanel, panelLoadCount} from './panel-load.ts';`);
  const build = await Bun.build({ entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'browser', conditions: ['browser'], plugins: [{ name: 'date-range-svelte-runtime', setup(builder) {
    builder.onResolve({ filter: /^@tabler\/icons-svelte$/ }, () => ({ path: join(directory, 'icons.ts') }));
    builder.onResolve({ filter: /^\$lib\/utils(?:\.js)?$/ }, () => ({ path: join(root, 'src/lib/utils.ts') }));
    builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
    builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({ contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
    builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => {
      let source = readFileSync(path, 'utf8');
      if (path === join(root, 'src/lib/ui/DateRangeFilter.svelte')) {
        const seam = "panelPromise = import('./DateRangePanel.svelte');";
        if (!source.includes(seam)) throw new Error('Missing deferred date panel seam');
        source = source.replace('<script lang="ts">', `<script lang="ts">import {loadPanel} from '${join(directory, 'panel-load.ts')}';`).replace(seam, "panelPromise = loadPanel(() => import('./DateRangePanel.svelte'));");
      }
      return { contents: compile(source, { filename: path, generate: 'client' }).js.code, loader: 'js' };
    });
  } }] });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

type Range = { date_from: string; date_to: string; month: string };
async function fixture(props: Record<string, unknown> = {}) {
  const directory = mkdtempSync(join(root, 'node_modules', '.date-range-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const changes: Range[] = [];
  const globals = { window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, HTMLInputElement: window.HTMLInputElement, HTMLSelectElement: window.HTMLSelectElement, HTMLMediaElement: window.HTMLMediaElement, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) { saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key)); Object.defineProperty(globalThis, key, { configurable: true, writable: true, value }); }
  let runtime: any;
  let host: any;
  const target = window.document.createElement('main'); window.document.body.append(target);
  async function cleanup() {
    if (host) { await runtime.unmount(host); host = undefined; }
    window.happyDOM.abort();
    for (const [key, descriptor] of saved) { if (descriptor) Object.defineProperty(globalThis, key, descriptor); else delete (globalThis as any)[key]; }
    rmSync(directory, { recursive: true, force: true });
  }
  try {
    writeFileSync(join(directory, 'runtime.js'), await (bundlePromise ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    host = runtime.mount(runtime.Host, { target, props: { props: { label: 'Date range', applyLabel: 'Apply', clearLabel: 'All', onChange: (range: Range) => changes.push(range), ...props } } });
    async function settle() { for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    function button(text: string): HTMLButtonElement {
      const found = [...target.querySelectorAll('button')].find(element => element.textContent?.trim() === text);
      if (!found) throw new Error(`Missing button: ${text}`);
      return found as HTMLButtonElement;
    }
    function field(index: number): HTMLInputElement {
      const input = target.querySelectorAll<HTMLInputElement>('input.woopify-input[type="text"]')[index];
      if (!input) throw new Error(`Missing native date field: ${index}`);
      return input;
    }
    async function enter(index: number, value: string) {
      const input = field(index);
      input.value = value;
      input.dispatchEvent(new window.Event('input', { bubbles: true }));
      await settle();
      input.dispatchEvent(new window.Event('change', { bubbles: true }));
      await settle();
    }
    const dates = () => [...target.querySelectorAll<HTMLInputElement>('.date-control input[type="hidden"]')].map(input => input.value);
    const trigger = () => target.querySelector('button[aria-label="Date range"]') as HTMLButtonElement;
    async function toggle() { trigger().click(); await settle(); }
    return { target, changes, settle, cleanup, trigger, button, field, enter, dates, toggle, delayPanel: () => runtime.delayPanel(), panelLoadCount: () => runtime.panelLoadCount, update: async (next: Record<string, unknown>) => { host.update(next); await settle(); } };
  } catch (error) { await cleanup(); throw error; }
}

function expectRange(actual: Range[], start: string, end: string) {
  expect(actual).toEqual([{ date_from: start, date_to: end, month: '' }]);
}

describe('DateRangeFilter with real native Woopify DateFields', () => {
  test('defers the panel until opened and renders native fields after loading', async () => {
    const h = await fixture({ dateFrom: '2024-02-10', dateTo: '2024-02-14', loadingLabel: 'Loading dates' }); try {
      expect(h.panelLoadCount()).toBe(0); expect(h.dates()).toEqual([]);
      const pending = h.delayPanel(); await h.toggle();
      expect(h.panelLoadCount()).toBe(1);
      expect(h.target.querySelector('[role="status"]')?.textContent).toBe('Loading dates');
      expect(h.dates()).toEqual([]);
      pending.resolve(); await h.settle();
      expect(h.dates()).toEqual(['2024-02-10', '2024-02-14']);
      expect(h.target.querySelector('[role="status"]')).toBeNull();
      for (const [index, label] of ['Start date', 'End date'].entries()) {
        expect(h.target.querySelector(`label[for="${h.field(index).id}"]`)?.textContent).toContain(label);
      }
    } finally { await h.cleanup(); }
  });

  test('late import cannot restore a closed panel or stale dates after reopening', async () => {
    const h = await fixture({ dateFrom: '2024-02-10', dateTo: '2024-02-14' }); try {
      const pending = h.delayPanel(); await h.toggle(); await h.toggle();
      await h.update({ dateFrom: '2024-03-04', dateTo: '2024-03-06' });
      expect(h.dates()).toEqual([]);
      await h.toggle(); expect(h.dates()).toEqual(['2024-03-04', '2024-03-06']);
      pending.resolve(); await h.settle();
      expect(h.dates()).toEqual(['2024-03-04', '2024-03-06']); expect(h.changes).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('closing during loading ignores completion and reopening reads current props', async () => {
    const h = await fixture(); try {
      const pending = h.delayPanel(); await h.toggle(); await h.toggle();
      pending.resolve(); await h.settle(); expect(h.dates()).toEqual([]);
      await h.update({ dateFrom: '2024-03-04', dateTo: '2024-03-06' });
      await h.toggle(); expect(h.dates()).toEqual(['2024-03-04', '2024-03-06']);
    } finally { await h.cleanup(); }
  });

  test('resolving after destruction does not mount fields', async () => {
    const h = await fixture(); const pending = h.delayPanel();
    await h.toggle(); await h.cleanup(); pending.resolve(); await h.settle();
    expect(h.dates()).toEqual([]); expect(h.changes).toEqual([]);
  });

  test('failed load offers explicit retry and restores the current range', async () => {
    const h = await fixture({ dateFrom: '2024-02-10', dateTo: '2024-02-14', errorLabel: 'Dates unavailable', retryLabel: 'Try dates again' }); try {
      const pending = h.delayPanel(); await h.toggle(); pending.reject(new Error('chunk unavailable')); await h.settle();
      expect(h.target.querySelector('[role="alert"]')?.textContent?.trim()).toBe('Dates unavailable');
      h.button('Try dates again').click(); await h.settle();
      expect(h.panelLoadCount()).toBe(2); expect(h.dates()).toEqual(['2024-02-10', '2024-02-14']);
      expect(h.changes).toEqual([]);
    } finally { await h.cleanup(); }
  });

  for (const [name, start, end, expectedStart, expectedEnd] of [
    ['same-day inclusive range', '2024-02-12', '2024-02-12', '2024-02-12', '2024-02-12'],
    ['cross-month leap-day inclusive range', '2024-02-28', '2024-03-02', '2024-02-28', '2024-03-02'],
    ['reverse-order range', '2024-02-20', '2024-02-18', '2024-02-18', '2024-02-20'],
  ]) {
    test(`native input/change commits ${name} only on Apply`, async () => {
      const h = await fixture({ dateFrom: '2024-02-10', dateTo: '2024-02-14', month: '2023-12' }); try {
        await h.toggle(); await h.enter(0, start); await h.enter(1, end);
        expect(h.changes).toEqual([]); expect(h.trigger().textContent?.trim()).toBe('2024-02-10 – 2024-02-14');
        expect(h.button('Apply').disabled).toBe(false);
        h.button('Apply').click(); await h.settle();
        expectRange(h.changes, expectedStart, expectedEnd); expect(h.dates()).toEqual([]);
      } finally { await h.cleanup(); }
    });
  }

  test('parent updates preserve the open draft; closing discards it and reloads current props', async () => {
    const h = await fixture({ dateFrom: '2024-02-10', dateTo: '2024-02-14' }); try {
      await h.toggle(); await h.enter(0, '2024-02-18'); await h.enter(1, '2024-02-20');
      await h.update({ dateFrom: '2024-03-04', dateTo: '2024-03-06', applyLabel: 'Use dates' });
      expect(h.panelLoadCount()).toBe(1); expect(h.dates()).toEqual(['2024-02-18', '2024-02-20']);
      await h.toggle(); expect(h.changes).toEqual([]); await h.toggle();
      expect(h.dates()).toEqual(['2024-03-04', '2024-03-06']);
      h.button('Use dates').click(); await h.settle(); expectRange(h.changes, '2024-03-04', '2024-03-06');
    } finally { await h.cleanup(); }
  });

  test('incomplete and invalid native drafts disable Apply and expose validation, then recover', async () => {
    const h = await fixture({ dateFrom: '2024-02-10' }); try {
      await h.toggle(); expect(h.button('Apply').disabled).toBe(true);
      h.button('Apply').click(); expect(h.changes).toEqual([]);
      await h.enter(1, '2024-02-30');
      expect(h.field(1).validity.valid).toBe(false); expect(h.field(1).validationMessage).toContain('valid date');
      expect(h.button('Apply').disabled).toBe(true);
      await h.enter(1, '2024-02-29'); expect(h.field(1).validity.valid).toBe(true);
      expect(h.button('Apply').disabled).toBe(false);
      await h.enter(0, ''); expect(h.button('Apply').disabled).toBe(true); expect(h.changes).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('invalid stored endpoint is empty while a valid endpoint is retained', async () => {
    const h = await fixture({ dateFrom: 'not-a-date', dateTo: '2024-02-14' }); try {
      await h.toggle(); expect(h.dates()).toEqual(['', '2024-02-14']);
      expect(h.button('Apply').disabled).toBe(true); expect(h.changes).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('All clears both endpoints and legacy month even from an invalid draft', async () => {
    const h = await fixture({ dateFrom: '2024-02-10', month: '2024-02' }); try {
      await h.toggle(); await h.enter(1, 'invalid'); h.button('All').click(); await h.settle();
      expectRange(h.changes, '', ''); expect(h.dates()).toEqual([]);
      await h.update({ dateFrom: '', dateTo: '', month: '' });
      expect(h.trigger().textContent?.trim()).toBe('Date range');
      await h.toggle(); expect(h.dates()).toEqual(['', '']); expect(h.button('Apply').disabled).toBe(true);
    } finally { await h.cleanup(); }
  });

  test('disabled trigger cannot open or emit; legacy month remains its label', async () => {
    const h = await fixture({ disabled: true, month: '2024-02' }); try {
      expect(h.trigger().disabled).toBe(true); expect(h.trigger().textContent?.trim()).toBe('2024-02');
      await h.toggle(); expect(h.dates()).toEqual([]); expect(h.panelLoadCount()).toBe(0); expect(h.changes).toEqual([]);
      await h.update({ disabled: false }); await h.toggle(); expect(h.button('Apply').disabled).toBe(true);
    } finally { await h.cleanup(); }
  });

  test('compiles once with isolated DOM and native field state per Window', async () => {
    const first = await fixture(); const document = first.target.ownerDocument;
    try { await first.toggle(); await first.enter(0, '2024-02-22'); } finally { await first.cleanup(); }
    const second = await fixture({ dateFrom: '2024-03-04', dateTo: '2024-03-06' }); try {
      expect(second.target.ownerDocument).not.toBe(document); await second.toggle();
      expect(second.dates()).toEqual(['2024-03-04', '2024-03-06']); expect(second.changes).toEqual([]); expect(bundleBuildCount).toBe(1);
    } finally { await second.cleanup(); }
  });
});
