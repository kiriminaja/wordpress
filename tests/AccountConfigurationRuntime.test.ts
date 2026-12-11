import { afterAll, describe, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import type { AccountBootstrap } from '../src/lib/settings/types';
import { happy } from './helpers/ui-runtime';
import { escapeNativeDialog, installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

// Real production components, navigation and AJAX. Only the transport is controlled.
async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.account-build-'));
  writeFileSync(join(directory, 'entry.ts'), `export { mount, unmount, flushSync } from 'svelte'; export { default as App } from '${join(root, 'src/lib/settings/AccountSection.svelte')}';`);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'account-production', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!result.success) throw new Error(result.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

const bootstrap: AccountBootstrap = {
  view: 'account', toolbar: { title: 'Account configuration', rootLabel: 'KiriminAja', rootUrl: '/wp-admin/admin.php', logoUrl: '/logo.svg' },
  connected: true, profileError: false,
  profile: { name: 'Fixture Merchant', email: 'merchant@example.test', status: 'active', paymentMethod: 'Deposit' },
  couriers: [{ code: 'jne', name: 'JNE' }, { code: 'jnt', name: 'J&T' }],
  termsUrl: 'https://fixture.test/terms', privacyUrl: 'https://fixture.test/privacy', dashboardUrl: 'https://dashboard.fixture.test/',
  i18n: {
    refresh: 'Refresh', credentialsHelp: 'How to obtain credentials', couriersEnabled: '%s couriers enabled',
    enabledCouriers: 'Enabled couriers', connection: 'Connection', setupKey: 'Setup key', setupKeyPlaceholder: 'Paste your setup key',
    connect: 'Connect account', updateConnection: 'Update connection', linkedAccount: 'Linked account', credentialsTitle: 'Obtain credentials',
    privacyTitle: 'Data privacy', credentialsSteps: ['Visit dashboard', 'Copy setup key', 'Paste key here'], connecting: 'Connecting',
    disconnect: 'Disconnect', disconnecting: 'Disconnecting', disconnectConfirm: 'Disconnect?', accountUnavailable: 'Account unavailable',
    connectedUnavailable: 'Connected profile unavailable', enterSetupKey: 'Enter a setup key', connectionFailed: 'Connection failed',
    disconnectFailed: 'Disconnect failed', agreementPrefix: 'You agree to our', terms: 'Terms', agreementAnd: 'and', privacy: 'Privacy policy',
  },
};
type Request = { url: string; options: RequestInit; body: URLSearchParams; resolve: (response: Response) => void; reject: (reason: unknown) => void };

async function fixture(overrides: Partial<AccountBootstrap> = {}) {
  const directory = mkdtempSync(join(root, 'node_modules', '.account-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test/wp-admin/admin.php?page=kiriminaja-setting&section=account' });
  installNativeDialog(window);
  // Happy DOM lacks a drawing surface; keep the actual native loading Spinner.
  window.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
    ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map(name => [name, () => {}]),
  )) as any;
  (window as any).kiriofSettings = { ajaxurl: '/wp-admin/admin-ajax.php', nonce: 'account-nonce' };
  const requests: Request[] = [];
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = {
    window, document: window.document, navigator: window.navigator, location: window.location, history: window.history,
    Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLAnchorElement: window.HTMLAnchorElement,
    HTMLButtonElement: window.HTMLButtonElement, HTMLInputElement: window.HTMLInputElement, HTMLMediaElement: window.HTMLMediaElement,
    SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment,
    Event: window.Event, CustomEvent: window.CustomEvent, KeyboardEvent: window.KeyboardEvent,
    MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver,
    getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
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
    // A unique import per Window isolates Svelte's cached DOM prototypes.
    writeFileSync(join(directory, 'runtime.js'), await (bundle ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    const target = window.document.createElement('main');
    window.document.body.append(target);
    component = runtime.mount(runtime.App, { target, props: { bootstrap: { ...bootstrap, ...overrides } } });
    async function settle() {
      for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); }
      await new Promise(resolve => setTimeout(resolve, 30));
      runtime.flushSync();
    }
    const button = (label: string) => {
      const found = [...window.document.querySelectorAll('button')].find(node => (node.querySelector('.label')?.textContent ?? node.textContent)?.trim() === label || node.getAttribute('aria-label') === label);
      if (!found) throw new Error(`Missing native button: ${label}`);
      return found;
    };
    const input = () => target.querySelector('input#kiriof-account-key')!;
    async function fill(value: string) { input().value = value; input().dispatchEvent(new window.Event('input', { bubbles: true })); await settle(); }
    async function submit() { const event = new window.Event('submit', { bubbles: true, cancelable: true }); target.querySelector('form')!.dispatchEvent(event); expect(event.defaultPrevented).toBe(true); await settle(); }
    async function respond(index: number, data: unknown, status = 200, message = 'OK') {
      requests[index].resolve(new Response(JSON.stringify({ success: true, data: { status, data, message } }), { status: 200 }));
      await settle();
    }
    await settle();
    return { window, target, requests, settle, button, input, fill, submit, respond, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('Account configuration (compiled production, Happy DOM; not browser E2E)', () => {
  test('disconnected accounts render one connect form without stale profile or connection warnings', async () => {
    const h = await fixture({ connected: false, profile: null, profileError: true, couriers: [] });
    try {
      expect(h.target.querySelectorAll('form')).toHaveLength(1);
      expect(h.target.querySelectorAll('#kiriof-account-key')).toHaveLength(1);
      expect(h.target.textContent).not.toContain('Fixture Merchant');
      expect(h.target.textContent).not.toContain('Linked account');
      expect(h.target.textContent).not.toContain('Account unavailable');
      expect(h.target.textContent).not.toContain('Connected profile unavailable');
      expect(h.target.querySelectorAll('.badge')).toHaveLength(0);
      expect(h.button('Connect account').disabled).toBe(true);
      expect(h.input().type).toBe('password');
      expect(h.input().required).toBe(true);
      await h.fill('draft-key');
      h.button('Show password').click(); await h.settle();
      expect(h.input().type).toBe('text');
      h.button('Hide password').click(); await h.settle();
      expect(h.input().type).toBe('password');
      expect(h.input().value).toBe('draft-key');
      expect(h.button('Connect account').disabled).toBe(false);
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('uses one Connection section, native profile badges, required password form and policy links without courier logos/sidebar', async () => {
    const h = await fixture();
    try {
      expect(h.target.querySelector('h1')?.textContent).toBe('Account configuration');
      expect([...h.target.querySelectorAll('section > header h2')].map(node => node.textContent)).toEqual(['Connection']);
      expect(h.target.textContent).toContain('Fixture Merchant');
      expect(h.target.textContent).toContain('merchant@example.test');
      const badges = [...h.target.querySelectorAll('.badge')].map(node => node.textContent?.trim());
      expect(badges).toEqual(['Deposit', '2 couriers enabled', 'Linked account']);
      expect(h.target.querySelector('aside, img, [data-slot="card-header"]')).toBeNull();
      expect(h.target.textContent).not.toContain('JNE');
      expect(h.target.textContent).not.toContain('J&T');
      expect(h.input().type).toBe('password');
      expect(h.input().required).toBe(true);
      expect(h.input().autocomplete).toBe('off');
      const submit = h.button('Update connection');
      expect(submit.type).toBe('submit');
      expect(submit.form).toBe(h.target.querySelector('form'));
      expect(submit.disabled).toBe(true);
      for (const [label, href] of [['Terms', bootstrap.termsUrl], ['Privacy policy', bootstrap.privacyUrl]]) {
        const link = [...h.target.querySelectorAll('form a')].find(node => node.textContent === label)!;
        expect(link.href).toBe(href);
        expect(link.target).toBe('_blank');
        expect(link.closest('[role="status"], [role="alert"], .woopify-banner')).not.toBeNull();
      }
      await h.fill('   ');
      expect(submit.disabled).toBe(true);
      await h.submit();
      expect(h.requests).toHaveLength(0);
      expect(h.target.textContent).toContain('Enter a setup key');
    } finally { await h.cleanup(); }
  });

  test('submits the raw trimmed key through production AJAX, locks busy actions and updates profile/connection while clearing the key', async () => {
    const h = await fixture({ connected: false, profile: null });
    try {
      let refreshes = 0;
      let reloads = 0;
      let assignments = 0;
      const href = h.window.location.href;
      h.window.addEventListener('kiriof:workspace-refresh', () => { refreshes++; });
      h.window.location.reload = () => { reloads++; };
      h.window.location.assign = () => { assignments++; };
      const raw = '  key+/=&<raw>  ';
      await h.fill(raw);
      expect(h.input().value).toBe(raw);
      expect(h.button('Connect account').disabled).toBe(false);
      h.button('Connect account').click(); await h.settle();
      expect(h.requests).toHaveLength(1);
      expect(h.requests[0].url).toBe('/wp-admin/admin-ajax.php');
      expect(Object.fromEntries(h.requests[0].body)).toEqual({ action: 'kiriof_store_integration_data', 'data[nonce]': 'account-nonce', 'data[setup_key]': raw.trim() });
      expect(h.requests[0].options.method).toBe('POST');
      expect(h.requests[0].options.credentials).toBe('same-origin');
      expect(h.input().disabled).toBe(true);
      expect(h.button('Connecting').disabled).toBe(true);
      expect(h.button('Connecting').querySelector('canvas')).not.toBeNull();
      expect(h.button('Refresh').disabled).toBe(true);
      h.button('Connecting').click(); await h.submit();
      expect(h.requests).toHaveLength(1);
      expect(refreshes).toBe(0);
      await h.respond(0, { connected: true, profile: { name: 'Updated Merchant', email: 'updated@example.test', paymentMethod: 'COD', status: 'active' }, profileError: false });
      expect(h.target.textContent).toContain('Updated Merchant');
      expect(h.target.textContent).toContain('updated@example.test');
      expect(h.target.textContent).toContain('COD');
      expect(h.target.textContent).toContain('Linked account');
      expect(h.input().value).toBe('');
      expect(h.input().disabled).toBe(false);
      expect(h.button('Update connection').disabled).toBe(true);
      expect(h.button('Refresh').disabled).toBe(false);
      expect(refreshes).toBe(1);
      expect(reloads).toBe(0);
      expect(assignments).toBe(0);
      expect(h.window.location.href).toBe(href);
    } finally { await h.cleanup(); }
  });

  test('service and transport errors retain the key and existing profile for retry', async () => {
    const h = await fixture();
    try {
      let refreshes = 0;
      h.window.addEventListener('kiriof:workspace-refresh', () => { refreshes++; });
      await h.fill('  retry-secret  '); await h.submit();
      await h.respond(0, {}, 422, 'Setup key rejected');
      expect(h.target.textContent).toContain('Setup key rejected');
      expect(h.input().value).toBe('  retry-secret  ');
      expect(h.target.textContent).toContain('Fixture Merchant');
      expect(h.button('Update connection').disabled).toBe(false);
      await h.submit();
      expect(h.target.textContent).not.toContain('Setup key rejected');
      h.requests[1].reject(new Error('Network unavailable')); await h.settle();
      expect(h.target.textContent).toContain('Network unavailable');
      expect(h.input().value).toBe('  retry-secret  ');
      expect(h.input().disabled).toBe(false);
      await h.submit();
      h.requests[2].reject('non-Error transport failure'); await h.settle();
      expect(h.target.textContent).toContain('Connection failed');
      expect(h.input().value).toBe('  retry-secret  ');
      expect(refreshes).toBe(0);
    } finally { await h.cleanup(); }
  });

  test('help opens/closes the real native Modal and Refresh dispatches internal navigation without reloading', async () => {
    const h = await fixture();
    try {
      const dialog = h.window.document.querySelector('dialog')!;
      expect(dialog.open).toBe(false);
      h.button('How to obtain credentials').click(); await h.settle();
      expect(dialog.open).toBe(true);
      expect(dialog.textContent).toContain('Obtain credentials');
      expect([...dialog.querySelectorAll('li')]).toHaveLength(3);
      expect(dialog.querySelector('a')?.href).toBe(bootstrap.dashboardUrl);
      escapeNativeDialog(dialog); await h.settle();
      expect(dialog.open).toBe(false);
      h.button('How to obtain credentials').click(); await h.settle();
      expect(dialog.open).toBe(true);
      const close = dialog.querySelector('button[aria-label="Close dialog"]')!;
      expect(close).not.toBeNull(); close.click(); await h.settle();
      expect(dialog.open).toBe(false);
      const navigations: unknown[] = [];
      h.window.addEventListener('kiriof:settings-navigate', (event: any) => navigations.push(event.detail));
      let reloads = 0;
      let assignments = 0;
      h.window.location.reload = () => { reloads++; };
      h.window.location.assign = () => { assignments++; };
      const href = h.window.location.href;
      h.button('Refresh').click(); await h.settle();
      expect(navigations).toEqual([{ href }]);
      expect(reloads).toBe(0); expect(assignments).toBe(0);
      expect(h.window.location.href).toBe(href);
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });
});

test('AccountSection delegates presentation to native components rather than custom cards', () => {
  const source = readFileSync(join(root, 'src/lib/settings/AccountSection.svelte'), 'utf8');
  const nodes: any[] = [];
  function walk(node: any) {
    if (!node || typeof node !== 'object') return;
    nodes.push(node);
    for (const value of Object.values(node)) {
      if (Array.isArray(value)) value.forEach(walk);
      else if (value && typeof value === 'object') walk(value);
    }
  }
  walk(parse(source, { modern: true }).fragment);
  expect(nodes.filter(node => node.type === 'Component' && node.name === 'Section')).toHaveLength(1);
  for (const name of ['Page', 'Section', 'Box', 'PasswordField', 'Banner', 'Badge', 'Modal', 'Link']) {
    expect(nodes.some(node => node.type === 'Component' && node.name === name), name).toBe(true);
  }
  for (const node of nodes.filter(node => ['Component', 'RegularElement'].includes(node.type))) {
    expect(node.attributes.some((attribute: any) => ['class', 'style'].includes(attribute.name)), node.name).toBe(false);
  }
  expect(source).not.toMatch(/<style|<aside|<img|courierLogo|section-card|account-card/);
  const help = nodes.find(node => node.type === 'Component' && node.name === 'Button' && node.attributes.some((attribute: any) => attribute.name === 'commandFor'));
  expect(help.attributes.find((attribute: any) => attribute.name === 'command').value[0].data).toBe('--show');
});
