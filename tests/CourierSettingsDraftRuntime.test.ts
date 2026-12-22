import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

// Compile the actual settings, picker, onboarding, AJAX, and Woopify feedback.
// Only fetch is controlled: no component/controller/toast replacements.
async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.courier-draft-build-'));
  writeFileSync(join(directory, 'entry.ts'), `
    export { mount, unmount, flushSync } from 'svelte';
    export { default as Settings } from '${join(root, 'src/lib/settings/CouriersSection.svelte')}';
    export { default as Onboarding } from '${join(root, 'src/lib/onboarding/OnboardingApp.svelte')}';
  `);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'courier-draft-production', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onResolve({ filter: /^@tabler\/icons-svelte$/ }, () => ({ path: join(root, 'node_modules/@tabler/icons-svelte/dist/tabler-icons-svelte.js') }));
      builder.onResolve({ filter: /^\$lib\// }, ({ path }) => {
        const base = join(root, 'src/lib', path.slice(5));
        const found = [base, base.replace(/\.js$/, '.ts'), `${base}.ts`, join(base, 'index.ts')]
          .find(candidate => existsSync(candidate) && statSync(candidate).isFile());
        if (!found) throw new Error(`Unresolved alias ${path}`);
        return { path: found };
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

const couriers = [
  { code: 'beta', name: 'Beta', services: [{ code: 'ECO', name: 'Economy' }] },
  { code: 'alpha', name: 'Alpha', services: [{ code: 'REG', name: 'Regular' }, { code: 'EXP', name: 'Express' }] },
  { code: 'gosend', name: 'GoSend', services: [{ code: 'instant', name: 'Instant' }] },
];
const payload = () => ({ couriers, whitelist_ids: ['alpha'], service_selection: { alpha: ['REG'] } });
const settingsBootstrap = {
  toolbar: { title: 'Couriers', rootLabel: 'KiriminAja', rootUrl: '/wp-admin/admin.php', logoUrl: '/logo.svg' },
  i18n: { loading: 'Loading couriers', loadFailed: 'Unable to load couriers', saveFailed: 'Unable to save couriers', noCouriers: 'No couriers', saving: 'Saving courier draft', saved: 'Courier draft saved', discarded: 'Courier draft discarded' },
};
const onboardingBootstrap = {
  initialStep: 'couriers', ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'fixture-nonce', shippingUrl: '/shipping',
  steps: ['account', 'address', 'couriers', 'shipping', 'complete'].map(key => ({ key, label: key, done: key === 'account' || key === 'address' })),
  i18n: { back: 'Back', continue: 'Continue', finish: 'Finish', networkError: 'Network failed', courierRequired: 'Select a courier', couriersSaved: 'Couriers saved' },
  account: { connected: true, profileError: false, profile: null, title: 'Account', description: '', helpUrl: '', i18n: {} },
  address: { title: 'Address', description: '', values: {}, i18n: {} },
  couriers: { title: 'Couriers', description: 'Choose services', i18n: { loading: 'Loading couriers', enableAll: 'Enable all', disableAll: 'Disable all' } },
  shipping: { title: 'Shipping', description: '', shippingReady: true, locationsReady: true, settingsUrl: '/shipping', i18n: {} },
};

type Request = { url: string; options: RequestInit; body: URLSearchParams; resolve: (response: Response) => void; reject: (reason: Error) => void };
async function fixture(mode: 'Settings' | 'Onboarding' = 'Settings') {
  const directory = mkdtempSync(join(root, 'node_modules', '.courier-draft-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test/wp-admin/admin.php' });
  // Happy DOM has no drawing surface; preserve the real Spinner and lifecycle.
  window.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
    ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map(name => [name, () => {}]),
  )) as any;
  (window as any).kiriofSettings = { ajaxurl: '/wp-admin/admin-ajax.php', nonce: 'fixture-nonce' };
  const requests: Request[] = [];
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = {
    window, document: window.document, navigator: window.navigator, location: window.location, history: window.history, Node: window.Node,
    Element: window.Element, HTMLElement: window.HTMLElement, HTMLAnchorElement: window.HTMLAnchorElement,
    HTMLButtonElement: window.HTMLButtonElement, HTMLInputElement: window.HTMLInputElement,
    HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment,
    Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent,
    MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver,
    getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window),
    cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
    fetch: (url: string, options: RequestInit) => new Promise<Response>((resolve, reject) => {
      requests.push({ url, options, body: new URLSearchParams(String(options.body ?? '')), resolve, reject });
    }),
  };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  let runtime: any;
  let component: any;
  async function cleanup() {
    try { if (component) await runtime.unmount(component); }
    finally {
      window.happyDOM.abort();
      for (const [key, descriptor] of saved) {
        if (descriptor) Object.defineProperty(globalThis, key, descriptor);
        else delete (globalThis as any)[key];
      }
      rmSync(directory, { recursive: true, force: true });
    }
  }
  try {
    // Separate module URL per Window avoids Svelte's cached native DOM prototypes.
    writeFileSync(join(directory, 'runtime.js'), await (bundle ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    const target = window.document.createElement('main');
    window.document.body.append(target);
    component = runtime.mount(runtime[mode], { target, props: { bootstrap: mode === 'Settings' ? settingsBootstrap : onboardingBootstrap } });
    async function settle(delay = 0) {
      for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); }
      if (delay) { await new Promise(resolve => setTimeout(resolve, delay)); runtime.flushSync(); }
    }
    const button = (label: string): HTMLButtonElement => {
      const found = [...window.document.querySelectorAll('button')].find(node => node.getAttribute('aria-label') === label || node.textContent?.trim() === label);
      if (!found) throw new Error(`Missing native button: ${label}`);
      return found as unknown as HTMLButtonElement;
    };
    const control = (label: string): HTMLInputElement => {
      const found = target.querySelector(`input[role="switch"][aria-label="${label}"]`);
      if (!found) throw new Error(`Missing native switch: ${label}`);
      return found as unknown as HTMLInputElement;
    };
    const positioner = () => window.document.querySelector('[data-woopify-save-bar-host] .positioner')!;
    const toast = () => window.document.querySelector('.toast:not([hidden])');
    async function respond(index: number, data: unknown = {}, status = 200) {
      requests[index].resolve(new Response(JSON.stringify({ status, data, message: status === 200 ? 'OK' : 'Courier save rejected' }), { status: 200 }));
      await settle();
    }
    await settle(30);
    return { window, target, component, requests, settle, button, control, positioner, toast, respond, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('Courier drafts (compiled production components, Happy DOM, not browser E2E)', () => {
  test('loads asynchronously, starts collapsed, and saves only an explicit draft with native feedback', async () => {
    const h = await fixture();
    try {
      expect(h.requests).toHaveLength(1);
      expect(h.requests[0].body.get('action')).toBe('kiriof_get_courier_whitelist');
      expect(h.target.querySelector('[role="status"]')?.textContent).toContain('Loading couriers');
      expect(h.target.querySelector('input[role="switch"]')).toBeNull();
      await h.respond(0, payload());
      expect(h.positioner().hasAttribute('hidden')).toBe(true);
      expect(h.control('Enable Alpha services').checked).toBe(true);
      expect(h.target.querySelector('[aria-label="Enable Regular for Alpha"]')).toBeNull();
      expect([...h.target.querySelectorAll('h3')].map(node => node.textContent?.trim())).toEqual(['Alpha', 'Beta']);
      const expand = h.button('Show Alpha services');
      expect(expand.classList.contains('woopify-button')).toBe(true);
      expand.click(); await h.settle();
      expect(h.control('Enable Regular for Alpha').checked).toBe(true);
      expect(h.control('Enable Express for Alpha').checked).toBe(false);
      h.control('Enable Express for Alpha').click(); await h.settle(260);
      expect(h.requests).toHaveLength(1);
      expect(h.positioner().hasAttribute('hidden')).toBe(false);
      let navigations = 0;
      expect(await h.component.guardNavigation(() => { navigations++; })).toBe(false);
      expect(navigations).toBe(0);
      const saveButton = h.button('Save');
      saveButton.click(); await h.settle(150);
      expect(h.requests).toHaveLength(2);
      expect(Object.fromEntries(h.requests[1].body)).toEqual({
        action: 'kiriof_store_courier_whitelist', 'data[nonce]': 'fixture-nonce',
        'data[service_selection]': JSON.stringify({ alpha: ['REG', 'EXP'] }),
        'data[whitelist_ids]': 'alpha', 'data[whitelist_names]': 'Alpha',
      });
      expect(h.requests[1].options.credentials).toBe('same-origin');
      // Woopify prioritizes the SaveBar while dirty; its real loading toast
      // remains mounted but hidden until the save phase completes.
      const loadingToast = h.window.document.querySelector('.toast')!;
      expect(loadingToast.textContent).toContain('Saving courier draft');
      expect(loadingToast.querySelector('canvas')).not.toBeNull();
      expect(h.control('Enable Alpha services').disabled).toBe(true);
      expect(saveButton.disabled).toBe(true);
      saveButton.click(); await h.settle();
      expect(h.requests).toHaveLength(2);
      await h.respond(1); await h.settle(260);
      expect(h.toast()?.textContent).toContain('Courier draft saved');
      expect(h.toast()?.querySelector('canvas')).toBeNull();
      expect(h.positioner().hasAttribute('hidden')).toBe(true);
      expect(h.control('Enable Alpha services').disabled).toBe(false);
      expect(await h.component.guardNavigation(() => { navigations++; })).toBe(true);
      expect(navigations).toBe(1);
    } finally { await h.cleanup(); }
  });

  test('a rejected save keeps the draft for retry; discard restores saved remembered service choices', async () => {
    const h = await fixture();
    try {
      await h.respond(0, payload());
      h.button('Show Alpha services').click(); await h.settle();
      // Persist an OFF snapshot remembering only REG, then dirty remembered state.
      h.control('Enable Alpha services').click(); await h.settle(260);
      h.button('Save').click(); await h.settle();
      await h.respond(1); await h.settle(260);
      h.control('Enable Alpha services').click(); await h.settle();
      h.control('Enable Express for Alpha').click(); await h.settle(260);
      h.button('Save').click(); await h.settle();
      await h.respond(2, {}, 500); await h.settle(260);
      expect(h.toast()?.classList.contains('is-error')).toBe(true);
      expect(h.toast()?.textContent).toContain('Courier save rejected');
      expect(h.control('Enable Express for Alpha').checked).toBe(true);
      expect(h.control('Enable Alpha services').disabled).toBe(false);
      h.button('Dismiss notification').click(); await h.settle(260);
      h.button('Save').click(); await h.settle();
      expect(h.requests).toHaveLength(4);
      expect(h.requests[3].body.get('data[service_selection]')).toBe(JSON.stringify({ alpha: ['REG', 'EXP'] }));
      await h.respond(3, {}, 500); await h.settle(260);
      h.button('Dismiss notification').click(); await h.settle(260);
      h.button('Discard').click(); await h.settle(260);
      expect(h.control('Enable Alpha services').checked).toBe(false);
      expect(h.positioner().hasAttribute('hidden')).toBe(true);
      expect(h.toast()?.textContent).toContain('Courier draft discarded');
      h.control('Enable Alpha services').click(); await h.settle();
      expect(h.control('Enable Regular for Alpha').checked).toBe(true);
      expect(h.control('Enable Express for Alpha').checked).toBe(false);
      expect(h.requests).toHaveLength(4);
    } finally { await h.cleanup(); }
  });

  test('native search, delivery buttons and row expansion retain selections without save requests', async () => {
    const h = await fixture();
    try {
      await h.respond(0, payload());
      const search = h.target.querySelector('input[aria-label="Search couriers or services"]') as unknown as HTMLInputElement;
      expect(search).not.toBeNull();
      search.value = 'Economy'; search.dispatchEvent(new h.window.Event('input', { bubbles: true })); await h.settle();
      expect([...h.target.querySelectorAll('h3')].map(node => node.textContent?.trim())).toEqual(['Beta']);
      search.value = ''; search.dispatchEvent(new h.window.Event('input', { bubbles: true })); await h.settle();
      expect(h.button('Express: 2').getAttribute('data-variant')).toBe('secondary');
      expect(h.button('Instant: 1').getAttribute('data-variant')).toBe('secondary');
      expect(h.button('Express: 2').querySelector('svg.lucide-check')).not.toBeNull();
      expect(h.button('Instant: 1').querySelector('svg.lucide-check')).toBeNull();
      h.button('Instant: 1').click(); await h.settle();
      expect(h.button('Instant: 1').querySelector('svg.lucide-check')).not.toBeNull();
      expect(h.button('Express: 2').querySelector('svg.lucide-check')).toBeNull();
      expect(h.control('Enable GoSend services').checked).toBe(false);
      expect(h.target.querySelector('button[aria-label="Show GoSend services"]')).toBeNull();
      expect(h.target.querySelector('input[aria-label="Enable Instant for GoSend"]')).toBeNull();
      h.control('Enable GoSend services').click(); await h.settle();
      h.button('Express: 2').click(); await h.settle();
      expect(h.control('Enable Alpha services').checked).toBe(true);
      h.button('Show Alpha services').click(); await h.settle();
      const regular = h.control('Enable Regular for Alpha');
      expect([...h.target.querySelectorAll(`label[for="${regular.id}"]`)].some(label => label.textContent?.includes('Regular'))).toBe(true);
      h.button('Hide Alpha services').click(); await h.settle();
      expect(h.target.querySelector('[aria-label="Enable Regular for Alpha"]')).toBeNull();
      expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
  });

  test('onboarding asynchronous load preserves existing choices and requires explicit Continue', async () => {
    const h = await fixture('Onboarding');
    try {
      expect(h.requests).toHaveLength(1);
      expect(h.requests[0].body.get('action')).toBe('kiriof_get_courier_whitelist');
      expect(h.button('Continue').disabled).toBe(true);
      await h.respond(0, payload());
      expect(h.control('Enable Alpha services').checked).toBe(true);
      expect(h.control('Enable Beta services').checked).toBe(false);
      h.button('Show Alpha services').click(); await h.settle();
      expect(h.control('Enable Regular for Alpha').checked).toBe(true);
      expect(h.control('Enable Express for Alpha').checked).toBe(false);
      h.control('Enable Express for Alpha').click(); await h.settle();
      expect(h.requests).toHaveLength(1);
      expect(h.button('Continue').disabled).toBe(false);
      h.button('Continue').click(); await h.settle(30);
      expect(h.requests).toHaveLength(2);
      expect(h.requests[1].body.get('action')).toBe('kiriof_store_courier_whitelist');
      expect(h.requests[1].body.get('data[service_selection]')).toBe(JSON.stringify({ alpha: ['REG', 'EXP'] }));
      expect(h.control('Enable Alpha services').disabled).toBe(true);
      await h.respond(1);
      expect(h.target.textContent).toContain('Shipping');
    } finally { await h.cleanup(); }
  });
});


test('courier summaries and layout use native Section/Text semantics', () => {
  const source = readFileSync(join(root, 'src/lib/couriers/CourierServicePicker.svelte'), 'utf8');
  expect(source).toContain("i18n.allServicesOn ?? 'All %s services on'");
  expect(source).toContain("i18n.partialServicesOn ?? '%1$s of %2$s services on'");
  expect(source).toContain("i18n.allServicesOff ?? 'All services off'");
  expect(source).toContain("tone={status.count === 0 ? 'critical' : status.count < courier.services.length ? 'warning' : 'auto'}");
  expect(source).toContain('{#snippet secondaryActions()}');
  expect(source).toContain('heading={deliveryType');
  expect(source).toContain('{#snippet accessory()}');
  expect(source).not.toContain('services enabled');
  expect(source).not.toContain('noSelectionHint');
  expect(source).not.toContain('Customers cannot use KiriminAja shipping');
  expect(source).toContain('({enabled} / {available.length})');
  const expanded = source.slice(source.indexOf('{#if open && courier.services.length > 1}'));
  expect(expanded.indexOf('<Switch')).toBeLessThan(expanded.indexOf('<label'));
  expect(expanded).toContain('ml-[76px]');
  expect(source).toContain('<Stack direction="block" gap="none">');
  const page = readFileSync(join(root, 'src/lib/settings/CouriersSection.svelte'), 'utf8');
  expect(page).toContain('inlineSize="base"');
  expect(page).not.toMatch(/class="[^"]*\bw-full\b/);
  expect(page).not.toContain('maxInlineSize="720px"');
  expect(page).not.toContain('<Box');
});
