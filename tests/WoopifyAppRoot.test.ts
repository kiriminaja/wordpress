import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
const read = (path: string) => readFileSync(join(root, path), 'utf8');

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

// Match the configured overview's complete group structure, not only its toggles.
function overviewBootstrap() {
  const href = (section: string) => `/wp-admin/admin.php?page=kiriminaja-setting&section=${section}`;
  return {
    ...bootstrap(),
    groups: [
      { label: 'Configuration', items: [
        { key: 'account', label: 'Account Configuration', description: 'Manage your account connection.', icon: 'account', href: href('account') },
      ] },
      { label: 'Online Store', items: [
        { key: 'tracking', label: 'Tracking Page', description: 'Configure customer tracking.', icon: 'tracking', href: href('tracking') },
      ] },
      { label: 'Shipping', items: [
        { key: 'couriers', label: 'Courier List', description: 'Choose checkout couriers.', icon: 'courier', href: href('couriers'), status: '3 Enabled', statusTone: 'ready' },
        { key: 'insurance', label: 'Shipping Insurance', description: 'Require shipping insurance.', icon: 'insurance', toggle: 'insurance' },
        { key: 'cod', label: 'Cash on Delivery', description: 'Allow payment on receipt.', icon: 'cod', toggle: 'cod' },
        { key: 'locations', label: 'Manage Locations', description: 'Manage pickup addresses.', icon: 'location', href: '/wp-admin/admin.php?page=wc-settings&tab=kiriminaja_warehouses', status: 'Add default address', statusTone: 'warning' },
      ] },
      { label: 'Others', items: [
        { key: 'technical', label: 'Technical', description: 'Manage cache and diagnostic logs.', icon: 'technical', href: href('technical') },
      ] },
    ],
    i18n: {
      ...bootstrap().i18n,
      internationalInsurance: 'International Insurance', domesticInsurance: 'Domestic Insurance',
      comingSoon: 'Coming Soon', clearDataOnUninstall: 'Clear Data on Uninstall',
      clearDataUnavailable: 'Automatic data cleanup on uninstall is not available yet.',
    },
  };
}

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-app-root-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Compile real decoration and icon exports; only AJAX is substituted.
  put('ajax.ts', `export const requests = []; export const postWordPressRawAction = () => Promise.resolve({});
    export function postWordPressAction(action, data) {
      return new Promise((resolve, reject) => requests.push({ action, data, resolve, reject }));
    }`);
  put('Host.svelte', `<script>
    import SettingsRoot from '${join(root, 'src/lib/SettingsRoot.svelte')}';
    import AdminLayout from '${join(root, 'src/lib/workspace/AdminLayout.svelte')}';
    import { AppRoot, Page, Button } from '@yan-ad/woopify';
    let { mode, bootstrap } = $props();
  </script>
  {#if mode === 'settings'}
    <AdminLayout initialPage={{ key: 'settings', component: SettingsRoot, props: { bootstrap }, toolbar: bootstrap.toolbar }} />
  {:else}
    <AppRoot title="Fallback" titleHref="/wp-admin/admin.php?page=kiriminaja-setting" logo="/logo.svg">
      {#snippet actions()}<Button>Plugin update</Button>{/snippet}
      <Page heading="Shipments">
        {#snippet secondaryActions()}<Button href="/wp-admin/admin.php?page=kiriminaja-transactions">Refresh shipments</Button>{/snippet}
        <p>Page contents</p>
      </Page>
      <aside>Announcement</aside>
    </AppRoot>
  {/if}`);
  put('entry.ts', "import '../../src/lib/woopify-icons'; export { mount, unmount, flushSync } from 'svelte'; export { default as Host } from './Host.svelte'; export { requests } from './ajax';");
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
async function fixture(props: Record<string, unknown>) {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-app-root-runtime-'));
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
  window.document.body.innerHTML = '<div id="wpadminbar"></div><div id="wpcontent" style="padding-left: 20px"><div id="wpbody"><div id="wpbody-content"></div></div></div>';
  const target = window.document.createElement('main');
  window.document.getElementById('wpbody-content')!.append(target);
  const toolbar = window.document.getElementById('wpadminbar')!;
  toolbar.getBoundingClientRect = () => ({ bottom: 32 }) as any;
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
    return { target, window, host, runtime, settle, cleanup, unmount: async () => { await runtime.unmount(host); host = undefined; await settle(); } };
  } catch (error) { await cleanup(); throw error; }
}


describe('Native AppRoot and Page shell (Happy DOM, not browser E2E)', () => {
  test('configured overview uses native edge-to-edge Sections, navigation rows and separate non-destructive controls', async () => {
    const data = overviewBootstrap();
    const h = await fixture({ mode: 'settings', bootstrap: data });
    try {
      const sections = [...h.target.querySelectorAll('section[aria-labelledby]')];
      expect(sections).toHaveLength(data.groups.length);
      for (const [index, section] of sections.entries()) {
        const group = data.groups[index];
        const heading = section.querySelector(':scope > header h2')!;
        expect(heading.textContent).toBe(group.label);
        expect(section.getAttribute('aria-labelledby')).toBe(heading.id);
        const body = section.querySelector(':scope > .body')!;
        // Native Section versions expose padding via a data attribute or .padded.
        expect(body.classList.contains('padded')).toBe(false);
        if (body.hasAttribute('data-padding')) expect(body.getAttribute('data-padding')).toBe('none');
        const links = [...body.querySelectorAll('a')];
        const items = group.items.filter((item) => 'href' in item);
        expect(links).toHaveLength(items.length);
        for (const [linkIndex, link] of links.entries()) {
          const item = items[linkIndex];
          expect(link.getAttribute('href')).toBe(item.href!);
          expect(link.getAttribute('data-fill')).toBe('true');
          expect(link.textContent).toContain(item.label);
          expect(link.textContent).toContain(item.description);
          expect(link.querySelectorAll('svg')).toHaveLength(2);
          expect(link.querySelector('[role="switch"], input, button')).toBeNull();
          expect(link.getAttribute('class') ?? '').not.toContain('kiriof-setting');
          expect(link.querySelector('[class*="kiriof-setting"], [class*="bg-"]')).toBeNull();
        }
        expect(body.querySelectorAll('[role="separator"][aria-orientation="horizontal"]')).toHaveLength(group.items.length - 1);
      }
      const shipping = sections[2];
      const insurance = shipping.querySelector('[role="switch"][aria-label="Shipping Insurance"]')!;
      const domestic = insurance.closest('div.border')!;
      expect(domestic.textContent).toContain(data.i18n.domesticInsurance);
      expect(shipping.textContent).not.toContain(data.i18n.internationalInsurance);
      expect(shipping.textContent).not.toContain(data.i18n.comingSoon);
      expect(domestic.parentElement?.textContent).not.toContain('Cash on Delivery');
      expect(shipping.querySelectorAll('[role="switch"]')).toHaveLength(2);
      expect(sections[3].textContent).not.toContain(data.i18n.clearDataOnUninstall);
      expect(sections[3].textContent).not.toContain(data.i18n.clearDataUnavailable);
      expect(h.runtime.requests).toHaveLength(0);
      expect(h.target.querySelectorAll('[role="switch"]')).toHaveLength(2);
    } finally { await h.cleanup(); }
  });

  test('overview preserves modified link clicks and dispatches ordinary internal navigation exactly once', async () => {
    const h = await fixture({ mode: 'settings', bootstrap: overviewBootstrap() });
    try {
      // Internal routing compares the current WordPress pathname as well as origin.
      h.window.history.replaceState(null, '', '/wp-admin/admin.php?page=kiriminaja-setting');
      const link = h.target.querySelector<HTMLAnchorElement>('a[href$="section=account"]')!;
      const navigations: string[] = [];
      h.window.addEventListener('kiriof:settings-navigate', ((event: CustomEvent) => navigations.push(event.detail.href)) as any);
      for (const modifiers of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
        const event = new h.window.MouseEvent('click', { bubbles: true, cancelable: true, ...modifiers });
        link.dispatchEvent(event);
        expect(event.defaultPrevented).toBe(false);
      }
      expect(navigations).toEqual([]);
      const ordinary = new h.window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
      link.dispatchEvent(ordinary);
      await h.settle();
      expect(ordinary.defaultPrevented).toBe(true);
      expect(navigations).toEqual([link.getAttribute('href')!]);
      expect(h.runtime.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('hoists Page heading and secondary actions into the built-in header', async () => {
    const h = await fixture({ mode: 'direct' });
    try {
      const header = h.target.querySelector('header')!;
      expect(header.querySelector('[aria-current="page"]')?.textContent).toBe('Shipments');
      expect(header.textContent).toContain('Plugin update');
      expect(header.textContent).toContain('Refresh shipments');
      expect(h.target.querySelector('.app-content')?.textContent).toContain('Page contents');
      expect(h.target.querySelector('.app-content')?.textContent).not.toContain('Refresh shipments');
      expect(h.target.querySelector('aside')?.textContent).toBe('Announcement');
    } finally { await h.cleanup(); }
  });

  test('production SettingsRoot renders native breadcrumb, decorative logo and keyboard menu links', async () => {
    const data = bootstrap();
    data.toolbar.title = 'Settings';
    Object.assign(data.toolbar, { menu: { label: 'Resources', items: [
      { label: 'Documentation', href: 'https://example.test/docs' },
      { label: 'Support', href: 'https://example.test/support' },
    ] } });
    const h = await fixture({ mode: 'settings', bootstrap: data });
    try {
      const header = h.target.querySelector('header')!;
      expect(header.classList.contains('app-header')).toBe(true);
      const crumbs = header.querySelector('[aria-label="Breadcrumbs"]')!;
      expect([...crumbs.querySelectorAll('a')].map((a) => a.textContent)).toEqual(['KiriminAja']);
      expect(crumbs.querySelector('a')?.getAttribute('href')).toBe(data.toolbar.rootUrl);
      expect(crumbs.querySelector('[aria-current="page"]')?.textContent).toBe('Settings');
      expect(crumbs.querySelector('[aria-current="page"]')?.tagName).toBe('SPAN');
      const logo = header.querySelector('img')!;
      expect(logo.getAttribute('src')).toBe('/logo.svg');
      expect(logo.getAttribute('alt')).toBe('');
      expect(logo.closest('a')?.getAttribute('aria-label')).toBeTruthy();
      const trigger = header.querySelector('button[aria-label="Resources"]')! as any;
      expect(trigger.querySelector('svg')).not.toBeNull();
      expect(trigger.querySelector('svg')?.querySelectorAll('circle').length).toBe(3);
      const panel = h.window.document.getElementById(trigger.getAttribute('data-command-for'))!;
      trigger.focus();
      trigger.dispatchEvent(new h.window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true, cancelable: true }));
      await h.settle();
      const links = [...panel.querySelectorAll('a')];
      expect(panel.getAttribute('data-fallback')).toBe('true');
      expect(h.window.document.activeElement).toBe(links[0]);
      expect(links[0].getAttribute('href')).toBe('https://example.test/docs');
      expect(links[0].getAttribute('target')).toBe('_blank');
      expect(links[0].getAttribute('rel')).toBe('noopener noreferrer');
      links[0].dispatchEvent(new h.window.KeyboardEvent('keydown', { key: 'End', bubbles: true, cancelable: true }));
      await h.settle();
      expect(h.window.document.activeElement).toBe(links[1]);
      links[1].dispatchEvent(new h.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
      await h.settle();
      expect(panel.getAttribute('data-fallback')).toBe('false');
      expect(h.window.document.activeElement).toBe(trigger);
    } finally { await h.cleanup(); }
  });

  test('production root omits the overflow trigger without menu data and omits redundant root breadcrumb', async () => {
    const data = bootstrap();
    data.toolbar.title = data.toolbar.rootLabel;
    const h = await fixture({ mode: 'settings', bootstrap: data });
    try {
      expect(h.target.querySelector('header [data-command-for]')).toBeNull();
      expect(h.target.querySelectorAll('[aria-label="Breadcrumbs"] a')).toHaveLength(0);
      expect(h.target.querySelector('[aria-label="Breadcrumbs"] [aria-current="page"]')?.textContent).toBe(data.toolbar.rootLabel);
    } finally { await h.cleanup(); }
  });

  test('unconfigured SettingsRoot uses the native password visibility control and retries failed form connections', async () => {
    const data = {
      ...bootstrap(),
      mode: 'unconfigured',
      helpUrl: 'https://example.test/connect',
      i18n: {
        setupKey: 'Setup key', setupKeyPlaceholder: 'Enter your setup key',
        enterSetupKey: 'Please enter a setup key', connect: 'Connect account',
        connecting: 'Connecting account', connectionFailed: 'Unable to connect',
        howToConnect: 'How to connect',
      },
    };
    const h = await fixture({ mode: 'settings', bootstrap: data });
    try {
      const input = h.target.querySelector<HTMLInputElement>('#kiriof-setup-key')!;
      const form = input.closest('form')!;
      const action = form.querySelector<HTMLButtonElement>('button[type="submit"]')!;
      const visibility = form.querySelector<HTMLButtonElement>('button[aria-label="Show password"]')!;
      expect(input.type).toBe('password');
      expect(form.querySelector(`label[for="${input.id}"]`)?.textContent).toContain(data.i18n.setupKey);
      expect(input.placeholder).toBe(data.i18n.setupKeyPlaceholder);
      expect(input.autocomplete).toBe('off');
      expect(visibility.type).toBe('button');
      expect(visibility.getAttribute('aria-controls')).toBe(input.id);
      expect(visibility.querySelector('svg path')).not.toBeNull();

      input.value = '  setup-key-secret  ';
      input.dispatchEvent(new h.window.Event('input', { bubbles: true }));
      await h.settle();
      visibility.click();
      await h.settle();
      expect(input.type).toBe('text');
      expect(visibility.getAttribute('aria-label')).toBe('Hide password');
      expect(visibility.querySelector('svg path')).not.toBeNull();
      visibility.click();
      await h.settle();
      expect(input.type).toBe('password');
      expect(visibility.getAttribute('aria-label')).toBe('Show password');
      expect(visibility.querySelector('svg path')).not.toBeNull();
      expect(input.value).toBe('  setup-key-secret  ');
      expect(h.runtime.requests).toHaveLength(0);

      // Exercise the form-submit path used by Enter, not a click-only handler.
      // Happy DOM does not emulate a browser's implicit keyboard submission.
      form.requestSubmit();
      await h.settle();
      expect(h.runtime.requests).toHaveLength(1);
      expect(h.runtime.requests[0].action).toBe('kiriof_store_integration_data');
      expect(h.runtime.requests[0].data).toEqual({ setup_key: 'setup-key-secret' });
      expect(action.disabled).toBe(true);
      expect(action.textContent).toContain(data.i18n.connecting);
      action.click();
      await h.settle();
      expect(h.runtime.requests).toHaveLength(1);

      h.runtime.requests[0].reject(new Error('Setup key was rejected'));
      await h.settle();
      expect(form.querySelector('.banner[role="alert"] .message')?.textContent?.trim()).toBe('Setup key was rejected');
      expect(action.disabled).toBe(false);
      expect(action.textContent).toContain(data.i18n.connect);
      expect(input.value).toBe('  setup-key-secret  ');
      form.requestSubmit();
      await h.settle();
      expect(h.runtime.requests).toHaveLength(2);
      expect(h.runtime.requests[1].action).toBe('kiriof_store_integration_data');
      expect(h.runtime.requests[1].data).toEqual({ setup_key: 'setup-key-secret' });
      expect(action.disabled).toBe(true);
      expect(form.querySelector('[role="alert"]')).toBeNull();
      h.runtime.requests[1].reject(new Error('Please try again later'));
      await h.settle();
      expect(action.disabled).toBe(false);
      expect(form.querySelector('.banner[role="alert"] .message')?.textContent?.trim()).toBe('Please try again later');
    } finally { await h.cleanup(); }
  });

  test('an explicitly supplied empty menu omits the overflow control', async () => {
    const data = bootstrap();
    Object.assign(data.toolbar, { menu: { label: 'Resources', items: [] } });
    const h = await fixture({ mode: 'settings', bootstrap: data });
    try {
      expect(h.target.querySelector('button[aria-label="Resources"]')).toBeNull();
    } finally { await h.cleanup(); }
  });

  test('integrates with WordPress toolbar and releases stylesheet, marker and offset listeners on unmount', async () => {
    const h = await fixture({ mode: 'direct' });
    try {
      const content = h.window.document.getElementById('wpcontent')!;
      const shell = h.target.querySelector('.woopify-app-root')! as any;
      expect(content.hasAttribute('data-woopify-app-content')).toBe(true);
      expect(content.style.paddingLeft).toBe('20px');
      expect(h.window.document.querySelectorAll('style[data-woopify-app-root-styles]')).toHaveLength(1);
      expect(shell.style.getPropertyValue('--app-toolbar-offset')).toBe('32px');
      await h.unmount();
      expect(content.hasAttribute('data-woopify-app-content')).toBe(false);
      expect(h.window.document.querySelector('[data-woopify-app-root-styles]')).toBeNull();
      expect(h.target.querySelector('.woopify-app-root')).toBeNull();
      h.window.document.getElementById('wpadminbar')!.getBoundingClientRect = () => ({ bottom: 99 }) as any;
      h.window.dispatchEvent(new h.window.Event('resize'));
      await h.settle();
      expect(shell.style.getPropertyValue('--app-toolbar-offset')).toBe('32px');
    } finally { await h.cleanup(); }
  });
});

const routedViews = [
  'SettingsRoot.svelte', 'settings/AccountSection.svelte', 'settings/CouriersSection.svelte',
  'settings/TechnicalSection.svelte', 'settings/TrackingSection.svelte',
  'transactions/TransactionsApp.svelte', 'payments/PaymentsList.svelte',
  'transaction-detail/TransactionDetail.svelte', 'pickup-detail/PickupDetail.svelte',
];

test('one persistent layout owns native chrome while all nine routes own only Page content', () => {
  expect(existsSync(join(root, 'src/lib/ui/Toolbar.svelte'))).toBe(false);
  expect(existsSync(join(root, 'src/lib/ui/ToolbarMenu.svelte'))).toBe(false);
  for (const path of routedViews) {
    const source = read(`src/lib/${path}`);
    expect(source, path).toMatch(/import\s*\{[^}]*\bPage\b[^}]*\}\s*from ['"]@yan-ad\/woopify['"]/);
    expect(source, path).not.toMatch(/<Toolbar\b|<AppHeader\b|ui\/Toolbar/);
    const ast = parse(source, { modern: true });
    const components: any[] = [];
    function walk(node: any) {
      if (!node || typeof node !== 'object') return;
      if (node.type === 'Component') components.push(node);
      for (const value of Object.values(node)) {
        if (Array.isArray(value)) value.forEach(walk);
        else if (value && typeof value === 'object') walk(value);
      }
    }
    walk(ast.fragment);
    expect(components.filter((node) => node.name === 'AppRoot'), path).toHaveLength(0);
    expect(components.filter((node) => node.name === 'Page'), path).toHaveLength(1);
    expect(source, path).not.toContain('headerMenu');
    expect(source, path).not.toContain('PluginUpdateDialog.svelte');
    expect(source, path).not.toContain('RevampAnnouncementDialog.svelte');
  }
  const source = read('src/lib/workspace/AdminLayout.svelte');
  expect((source.match(/<AppRoot\b/g) ?? [])).toHaveLength(1);
  expect(routedViews).toHaveLength(9);
  expect(source).not.toContain('{#key page.key}');
  expect(source).toMatch(/flushSync\(\(\) => \{ outlet = null; \}\);\s*await tick\(\);\s*if \(sequence !== replacementSequence\) return;\s*page = next;\s*outlet = next;/);
  expect(source).toContain('{#if outlet}');
  expect(source).toContain('<PageComponent bind:this={pageInstance} {...outlet.props} />');
  expect(source).toContain('moreActions={page.toolbar.menu?.items.length ? headerMenu : undefined}');
  expect(source).toContain('{#snippet actions()}');
  for (const name of ['PluginUpdateDialog', 'RevampAnnouncementDialog']) {
    expect(source).toContain(`import('$lib/ui/${name}.svelte')`);
    expect(source).not.toMatch(/import\s+\w+\s+from ['"][^'"]*(?:PluginUpdateDialog|RevampAnnouncementDialog)\.svelte['"]/);
  }
});
