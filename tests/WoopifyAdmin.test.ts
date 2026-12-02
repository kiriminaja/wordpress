import { afterAll, describe, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const read = (path: string) => readFileSync(join(root, path), 'utf8');

function files(directory: string): string[] {
  return readdirSync(join(root, directory), { withFileTypes: true }).flatMap((entry) => {
    const path = `${directory}/${entry.name}`;
    return entry.isDirectory() ? files(path) : /\.(?:svelte|[jt]s)$/.test(path) ? [path] : [];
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

describe('Woopify admin migration boundaries', () => {
  test('pins the runtime package and exports the actual Button instead of a wrapper', () => {
    expect(JSON.parse(read('package.json')).dependencies['@yan-ad/woopify']).toBe('0.1.1');
    expect(read('bun.lock')).toContain('"@yan-ad/woopify": "0.1.1"');
    expect(read('bun.lock')).toContain('@yan-ad/woopify@0.1.1');
    expect(read('src/lib/components/ui/button/index.ts')).toContain(
      "export { Button, Button as Root } from '@yan-ad/woopify';",
    );
  });

  test('admin Buttons use supported props and all admin popovers use Woopify', () => {
    let buttons = 0;
    let popovers = 0;
    for (const path of files('src/lib').filter((path) => path.endsWith('.svelte') && !path.includes('/components/ui/'))) {
      const source = read(path);
      expect(source, path).not.toMatch(/from\s+['"][^'"]*(?:components\/ui\/popover|bits-ui[^'"]*popover)/);
      visit(parse(source, { modern: true }).fragment, (node) => {
        if (node.type !== 'Component') return;
        if (node.name === 'Button') {
          buttons++;
          for (const attribute of node.attributes) {
            expect(attribute.name ?? '', path).not.toMatch(/^(?:class|size|aria-.+)$/);
          }
        }
        if (node.name === 'Popover' || node.name?.startsWith('Popover.')) {
          popovers++;
          expect(node.name, path).toBe('Popover');
          expect(source, path).toMatch(/import\s*\{[^}]*\bPopover\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
        }
      });
    }
    expect(buttons).toBeGreaterThan(50);
    expect(popovers).toBeGreaterThan(5);
  });

  test('keeps buyer code independent of Woopify and the admin shared Button', () => {
    const buyerFiles = files('src/buyer');
    expect(buyerFiles.length).toBeGreaterThan(0);
    for (const path of buyerFiles) {
      expect(read(path), path).not.toContain('@yan-ad/woopify');
      expect(read(path), path).not.toMatch(/(?:\$lib|lib|\.\.)\/components\/ui\/button/);
    }
  });

  test('retains native loading, action labels, command popups and grouped refresh controls', () => {
    for (const path of ['src/lib/ui/ActionTooltip.svelte', 'src/lib/transactions/TransactionRowAction.svelte']) {
      expect(read(path), path).toContain("from '@yan-ad/woopify'");
      expect(read(path), path).toContain('<Tooltip content={label}>');
      expect(read(path), path).toContain('accessibilityLabel={label}');
    }
    expect(read('src/lib/ui/KiriofDialog.svelte')).toContain('loading={primaryLoading}');
    for (const path of ['src/lib/payments/PaymentsList.svelte', 'src/lib/transactions/TransactionsApp.svelte']) {
      expect(read(path), path).toContain('loading={refreshing}');
    }
    const refresh = read('src/lib/ui/AutoRefresh.svelte');
    expect(refresh).toContain('<ButtonGroup gap="none" accessibilityLabel={hint}>');
    expect(refresh).toContain('commandFor={popoverId}');
    expect(refresh).toContain('command="--toggle"');
    expect(refresh).toContain('<ActionTooltip label={hint} {disabled}>');
    expect(read('src/lib/transactions/TransactionsApp.svelte')).toContain('<ButtonGroup accessibilityLabel={`${bootstrap.i18n.action} #${row.wcOrderId}`}>');
  });
});

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-admin-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Compile the production adapters and real pinned Woopify controls. Only
  // decorative icons and canvas spinner are replaced; no Button, Tooltip or Popover is mocked.
  put('Icon.svelte', '<svg aria-hidden="true"></svg>');
  put('icons.ts', "export {default as IconDotsVertical, default as IconExternalLink} from './Icon.svelte';");
  put('Host.svelte', `<script>
    import RowAction from '${join(root, 'src/lib/transactions/TransactionRowAction.svelte')}';
    import ActionTooltip from '${join(root, 'src/lib/ui/ActionTooltip.svelte')}';
    import ToolbarMenu from '${join(root, 'src/lib/ui/ToolbarMenu.svelte')}';
    let {onAction} = $props();
    let loading = $state(false);
    export function setLoading(value) { loading = value; }
  </script>
  <RowAction label="Print shipment" {loading} onclick={onAction}>Print</RowAction>
  <ActionTooltip label="Shipment help" focusable><span>Help</span></ActionTooltip>
  <ActionTooltip label="Disabled hint" disabled><span>Plain text</span></ActionTooltip>
  <ToolbarMenu menu={{label: 'More actions', items: [{label: 'Documentation', href: 'https://example.test/docs'}]}} />`);
  put('entry.ts', "export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'woopify-admin-runtime', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onResolve({ filter: /^@tabler\/icons-svelte$/ }, () => ({ path: join(directory, 'icons.ts') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code,
        loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        // Happy DOM has no canvas renderer. Replace only the decorative spinner;
        // the real Button still owns loading, disabling and accessible content.
        contents: compile(path.endsWith('/woopify/dist/components/feedback/Spinner.svelte')
          ? '<span data-test-spinner aria-hidden="true"></span>'
          : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture() {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-admin-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  let runtime: any;
  let host: any;
  let actions = 0;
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
    host = runtime.mount(runtime.Host, { target, props: { onAction: () => actions++ } });
    async function settle() { for (let i = 0; i < 12; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    const button = (label: string) => {
      const element = target.querySelector(`button[aria-label="${label}"]`);
      if (!element) throw new Error(`Missing native action: ${label}`);
      return element as HTMLButtonElement;
    };
    return { target, window, button, settle, cleanup, actions: () => actions, setLoading: async (value: boolean) => { host.setLoading(value); await settle(); } };
  } catch (error) { await cleanup(); throw error; }
}

describe('Compiled production Woopify admin controls (Happy DOM, not browser E2E)', () => {
  test('labels real native actions, blocks loading clicks and retains the accessible text', async () => {
    const h = await fixture();
    try {
      const button = h.button('Print shipment');
      expect(button.classList.contains('woopify-button')).toBe(true);
      expect(button.type).toBe('button');
      button.click(); await h.settle();
      expect(h.actions()).toBe(1);
      await h.setLoading(true);
      expect(button.disabled).toBe(true);
      expect(button.getAttribute('aria-busy')).toBe('true');
      expect(button.querySelector('.sr-only')?.textContent).toBe('Print');
      button.click(); await h.settle();
      expect(h.actions()).toBe(1);
      await h.setLoading(false);
      expect(button.disabled).toBe(false);
      button.click(); await h.settle();
      expect(h.actions()).toBe(2);
    } finally { await h.cleanup(); }
  });

  test('associates focused tooltips and bypasses disabled tooltip wrappers', async () => {
    const h = await fixture();
    try {
      for (const label of ['Print shipment', 'Shipment help']) {
        const button = h.button(label);
        expect(button.closest('[role="group"]')).not.toBeNull();
        button.focus(); await h.settle();
        const tooltip = h.window.document.getElementById(button.getAttribute('aria-describedby')!);
        expect(tooltip?.getAttribute('role')).toBe('tooltip');
        expect(tooltip?.textContent).toBe(label);
        expect(tooltip?.getAttribute('data-open')).toBe('true');
        h.window.document.dispatchEvent(new h.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await h.settle();
        expect(tooltip?.getAttribute('data-open')).toBe('false');
      }
      expect(h.target.querySelector('[aria-label="Disabled hint"]')).toBeNull();
      expect([...h.target.querySelectorAll('[role="tooltip"]')].some((node) => node.textContent === 'Disabled hint')).toBe(false);
      expect([...h.target.querySelectorAll('span')].find((node) => node.textContent === 'Plain text')?.closest('[role="group"]')).toBeNull();
    } finally { await h.cleanup(); }
  });

  test('routes the toolbar toggle command to its real anchored popup', async () => {
    const h = await fixture();
    try {
      const trigger = h.button('More actions');
      const panel = h.window.document.getElementById(trigger.getAttribute('data-command-for')!);
      expect(panel).not.toBeNull();
      expect(panel?.getAttribute('aria-label')).toBe('More actions');
      trigger.click(); await h.settle();
      expect(panel?.getAttribute('data-fallback')).toBe('true');
      const link = panel?.querySelector('a');
      expect(link?.getAttribute('href')).toBe('https://example.test/docs');
      expect(link?.getAttribute('rel')).toBe('noopener noreferrer');
      trigger.click(); await h.settle();
      expect(panel?.getAttribute('data-fallback')).toBe('false');
    } finally { await h.cleanup(); }
  });
});
