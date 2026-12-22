import { afterAll, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle() {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules/.persistent-layout-build-'));
  // These are deliberately small route bodies, not replacement AppRoot/Page chrome.
  for (const name of ['List', 'Detail']) {
    writeFileSync(join(directory, `${name}.svelte`), `<script>
      import { onDestroy, untrack } from 'svelte';
      import { Page, Button } from '@yan-ad/woopify';
      let { bootstrap, events } = $props();
      let data = $state(untrack(() => bootstrap));
      let count = $state(0);
      events.push('${name}:mount');
      onDestroy(() => events.push('${name}:cleanup'));
      export function updateBootstrap(next) { data = next; events.push('${name}:refresh'); }
      export async function guardNavigation(navigate) {
        events.push('${name}:guard');
        if (data.blocked) return false;
        await navigate();
        return true;
      }
    </script>
    <Page heading={data.heading}>
      {#snippet secondaryActions()}<Button>${name} action</Button>{/snippet}
      <button data-local onclick={() => count++}>Local {count}</button>
      <output data-page="${name}">{data.value}</output>
    </Page>`);
  }
  writeFileSync(join(directory, 'Plain.svelte'), `<script>import { Page } from '@yan-ad/woopify';</script><Page><p>Plain content</p></Page>`);
  writeFileSync(join(directory, 'entry.ts'), `
    export { mount, unmount, flushSync } from 'svelte';
    export { default as Layout } from '${join(root, 'src/lib/workspace/AdminLayout.svelte')}';
    export { default as List } from './List.svelte';
    export { default as Detail } from './Detail.svelte';
    export { default as Plain } from './Plain.svelte';
  `);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'persistent-native-layout', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onResolve({ filter: /^\$lib\// }, ({ path }) => {
        const base = join(root, 'src/lib', path.slice(5));
        return { path: [base, base.replace(/\.js$/, '.ts'), `${base}.ts`, join(base, 'index.ts')]
          .find(candidate => existsSync(candidate) && statSync(candidate).isFile()) ?? base };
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
  if (!result.success) throw new Error(result.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture(onNavigate?: (url: URL) => Promise<void>) {
  const directory = mkdtempSync(join(root, 'node_modules/.persistent-layout-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test/wp-admin/admin.php?page=kiriminaja-setting' });
  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = {
    window, document: window.document, navigator: window.navigator, location: window.location, history: window.history,
    CSS: window.CSS, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement,
    HTMLDivElement: window.HTMLDivElement, HTMLAnchorElement: window.HTMLAnchorElement, HTMLFormElement: window.HTMLFormElement,
    HTMLInputElement: window.HTMLInputElement, HTMLButtonElement: window.HTMLButtonElement, HTMLDialogElement: window.HTMLDialogElement,
    HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment,
    Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent,
    MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver,
    getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window),
    cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
  };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  let app: any;
  let runtime: any;
  async function settle() { for (let i = 0; i < 16; i++) { await Promise.resolve(); runtime.flushSync(); } }
  async function unmount() { if (app) { await runtime.unmount(app); app = undefined; await settle(); } }
  async function cleanup() {
    try { await unmount(); } finally {
      window.happyDOM.abort();
      for (const [key, descriptor] of saved) {
        if (descriptor) Object.defineProperty(globalThis, key, descriptor);
        else delete (globalThis as any)[key];
      }
      rmSync(directory, { recursive: true, force: true });
    }
  }
  try {
    window.document.body.innerHTML = '<div id="wpadminbar"></div><div id="wpcontent"><div id="wpbody-content"><main></main></div></div>';
    window.document.getElementById('wpadminbar')!.getBoundingClientRect = () => ({ bottom: 32 }) as any;
    const target = window.document.querySelector('main')!;
    writeFileSync(join(directory, 'runtime.js'), await (bundle ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    const events: string[] = [];
    const toolbar = (title: string) => ({ title, rootLabel: 'KiriminAja', rootUrl: '/wp-admin/admin.php?page=kiriminaja-setting', logoUrl: '/logo.svg', menu: { label: `${title} resources`, items: [{ label: `${title} docs`, href: `https://example.test/${title}` }] } });
    const page = (name: 'List' | 'Detail', key = name, blocked = false) => ({ component: runtime[name], key, toolbar: toolbar(name), props: { bootstrap: { heading: `${name} heading`, value: `${name} rows`, blocked }, events } });
    app = runtime.mount(runtime.Layout, { target, props: { initialPage: page('List'), onNavigate } });
    await settle();
    return { target, window, runtime, events, page, toolbar, layout: app, settle, unmount, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

test('real AdminLayout routes ordinary breadcrumb clicks once without replacing the native shell, but leaves modified and external clicks native', async () => {
  const navigations: URL[] = [];
  const h = await fixture(async (url) => { navigations.push(url); });
  try {
    const shell = h.target.querySelector('.woopify-app-root')!;
    const header = h.target.querySelector('.app-header')!;
    const breadcrumbs = header.querySelector('[aria-label="Breadcrumbs"]')!;
    const anchor = breadcrumbs.querySelector('a')!;
    expect(anchor).not.toBeNull();
    const destination = new URL(anchor.href);
    const click = new h.window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    anchor.dispatchEvent(click);
    expect(click.defaultPrevented).toBe(true);
    await h.settle();
    expect(navigations).toHaveLength(1);
    expect(navigations[0]).toBeInstanceOf(URL);
    expect(navigations[0].href).toBe(destination.href);
    expect(destination.href).toBe('https://fixture.test/wp-admin/admin.php?page=kiriminaja-setting');
    expect(h.target.querySelector('.woopify-app-root')).toBe(shell);
    expect(h.target.querySelector('.app-header')).toBe(header);
    expect(header.querySelector('[aria-label="Breadcrumbs"]')).toBe(breadcrumbs);

    // Observe production handling before suppressing happy-dom's native default.
    const nativeClick = async (ctrlKey = false) => {
      let intercepted: boolean | undefined;
      h.window.document.addEventListener('click', (event) => {
        intercepted = event.defaultPrevented;
        event.preventDefault();
      }, { once: true });
      anchor.dispatchEvent(new h.window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ctrlKey }));
      await h.settle();
      expect(intercepted).toBe(false);
      expect(navigations).toHaveLength(1);
    };
    await nativeClick(true);
    anchor.href = 'https://external.test/wp-admin/admin.php?page=kiriminaja-setting';
    await nativeClick();
    expect(h.target.querySelector('.woopify-app-root')).toBe(shell);
    expect(h.target.querySelector('.app-header')).toBe(header);
  } finally { await h.cleanup(); }
});

test('real AdminLayout retains root/header identity while keyed Page bodies replace actions and metadata, and releases everything on unmount', async () => {
  const h = await fixture();
  try {
    const shell = h.target.querySelector('.woopify-app-root')!;
    const header = h.target.querySelector('.app-header')!;
    const logo = header.querySelector('img')!;
    const breadcrumbs = header.querySelector('[aria-label="Breadcrumbs"]')!;
    expect(shell).not.toBeNull();
    expect(header.textContent).toContain('List heading');
    expect(header.textContent).toContain('List action');
    expect(header.querySelector('button[aria-label="List resources"]')).not.toBeNull();
    const oldPage = h.target.querySelector('[data-page="List"]')!;
    await h.layout.updatePage(h.page('Detail'));
    await h.settle();
    expect(h.target.querySelectorAll('.woopify-app-root')).toHaveLength(1);
    expect(h.target.querySelector('.woopify-app-root')).toBe(shell);
    expect(h.target.querySelector('.app-header')).toBe(header);
    expect(header.querySelector('img')).toBe(logo);
    expect(header.querySelector('[aria-label="Breadcrumbs"]')).toBe(breadcrumbs);
    expect(header.textContent).toContain('Detail heading');
    expect(header.textContent).toContain('Detail action');
    expect(header.textContent).not.toContain('List action');
    expect(header.textContent).not.toContain('List heading');
    expect(header.querySelector('button[aria-label="Detail resources"]')).not.toBeNull();
    expect(h.target.querySelector('[data-page="List"]')).toBeNull();
    expect(oldPage.isConnected).toBe(false);
    expect(h.events).toEqual(['List:mount', 'List:cleanup', 'Detail:mount']);
    await h.layout.updatePage({ component: h.runtime.Plain, key: 'plain', props: {}, toolbar: h.toolbar('Plain') });
    await h.settle();
    expect(h.target.querySelector('.app-header')).toBe(header);
    expect(header.textContent).toContain('Plain');
    expect(header.textContent).not.toContain('Detail action');
    expect(header.textContent).not.toContain('Detail heading');
    expect(h.layout.canUpdateBootstrap()).toBe(false);
    let navigated = false;
    expect(await h.layout.guardNavigation(async () => { navigated = true; })).toBe(true);
    expect(navigated).toBe(true);
    await h.unmount();
    expect(h.events.filter(event => event.endsWith(':cleanup'))).toEqual(['List:cleanup', 'Detail:cleanup']);
    expect(h.target.querySelector('.woopify-app-root')).toBeNull();
    expect(h.window.document.querySelector('[data-woopify-app-root-styles]')).toBeNull();
    expect(h.window.document.getElementById('wpcontent')!.hasAttribute('data-woopify-app-content')).toBe(false);
    h.window.document.getElementById('wpadminbar')!.getBoundingClientRect = () => ({ bottom: 99 }) as any;
    h.window.dispatchEvent(new h.window.Event('resize'));
    await h.settle();
    expect((shell as HTMLElement).style.getPropertyValue('--app-toolbar-offset')).toBe('32px');
  } finally { await h.cleanup(); }
});

test('real AdminLayout forwards bootstrap and guard calls to the retained list, preserving local state and refreshing toolbar metadata', async () => {
  const h = await fixture();
  try {
    const header = h.target.querySelector('.app-header')!;
    const child = h.target.querySelector('[data-page="List"]')!;
    const local = h.target.querySelector<HTMLButtonElement>('[data-local]')!;
    local.click();
    await h.settle();
    expect(h.layout.canUpdateBootstrap()).toBe(true);
    await h.layout.updateBootstrap({ heading: 'Fresh heading', value: 'Fresh rows', blocked: true, toolbar: { ...h.toolbar('Fresh'), rootLabel: 'Fresh brand', logoUrl: '/fresh-logo.svg' } });
    await h.settle();
    expect(h.target.querySelector('[data-page="List"]')).toBe(child);
    expect(child.textContent).toBe('Fresh rows');
    expect(h.target.querySelector('[data-local]')).toBe(local);
    expect(local.textContent).toBe('Local 1');
    expect(h.target.querySelector('.app-header')).toBe(header);
    expect(header.textContent).toContain('Fresh heading');
    expect(header.querySelector('[aria-label="Breadcrumbs"]')!.textContent).toContain('Fresh brand');
    expect(header.querySelector('img')!.getAttribute('src')).toBe('/fresh-logo.svg');
    const trigger = header.querySelector('button[aria-label="Fresh resources"]')!;
    expect(trigger).not.toBeNull();
    const panel = h.window.document.getElementById(trigger.getAttribute('data-command-for')!)!;
    expect(panel.textContent).toContain('Fresh docs');
    expect(panel.querySelector('a')!.getAttribute('href')).toBe('https://example.test/Fresh');
    let navigations = 0;
    expect(await h.layout.guardNavigation(async () => { navigations++; })).toBe(false);
    expect(navigations).toBe(0);
    await h.layout.updateBootstrap({ heading: 'Allowed', value: 'Allowed rows', blocked: false });
    expect(await h.layout.guardNavigation(async () => { await Promise.resolve(); navigations++; })).toBe(true);
    expect(navigations).toBe(1);
    expect(h.events).toEqual(['List:mount', 'List:refresh', 'List:guard', 'List:refresh', 'List:guard']);
  } finally { await h.cleanup(); }
});
