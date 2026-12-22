import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const removed = ['tabs', 'spinner', 'separator', 'label', 'field', 'empty', 'collapsible', 'radio-group'];
function sources(directory: string): string[] {
  return readdirSync(directory, { withFileTypes: true }).flatMap(entry => {
    const path = join(directory, entry.name);
    return entry.isDirectory() ? sources(path) : /\.(?:svelte|[cm]?[jt]s|css)$/.test(path) ? [path] : [];
  });
}

test('removed primitive directories stay absent and source consumers cannot import them', () => {
  for (const name of removed) expect(existsSync(join(root, 'src/lib/components/ui', name)), name).toBe(false);
  for (const path of sources(join(root, 'src'))) {
    expect(readFileSync(path, 'utf8'), path).not.toMatch(/components\/ui\/(?:tabs|spinner|separator|label|field|empty|radio-group)(?:[/'"]|$)/);
  }
});

test('payment consumers use native Woopify primitives without buyer-only imports', () => {
  for (const path of ['payments/PaymentMethodSelector.svelte', 'payments/InstantScanToPayDialog.svelte', 'transactions/InstantOperationDialog.svelte', 'transactions/RequestPickupDialog.svelte']) {
    const source = readFileSync(join(root, 'src/lib', path), 'utf8');
    expect(source, path).toContain('@yan-ad/woopify');
    expect(source, path).not.toMatch(/from\s*['"][^'"]*(?:buyer|checkout)[^'"]*['"]/);
  }
});

let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });
async function build() {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules/.payment-primitives-build-'));
  writeFileSync(join(directory, 'Host.svelte'), `<script>
    import Selector from '${join(root, 'src/lib/payments/PaymentMethodSelector.svelte')}';
    let { initial } = $props();
    let state = $state(initial), value = $state('');
    const changes = [];
    export function update(next) { state = { ...state, ...next }; }
    export function selection() { return value; }
    export function callbacks() { return changes; }
  </script><Selector {...state} idPrefix="payment" label="Payment method" balanceLabel="Balance" bind:value onValueChange={(next) => changes.push(next)} />`);
  writeFileSync(join(directory, 'entry.ts'), `export { mount, unmount, flushSync } from 'svelte'; export { default as Host } from './Host.svelte';`);
  const result = await Bun.build({ entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'browser', conditions: ['browser'], plugins: [{ name: 'native-payment-primitives', setup(builder) {
    builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
    builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({ contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
    builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({ contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
  } }] });
  if (!result.success) throw new Error(result.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}
async function fixture(initial: Record<string, unknown>) {
  const bytes = await (bundle ??= build());
  const directory = mkdtempSync(join(root, 'node_modules/.payment-primitives-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLInputElement: window.HTMLInputElement, HTMLMediaElement: window.HTMLMediaElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event };
  let runtime: any, host: any;
  const target = window.document.createElement('main'); window.document.body.append(target);
  async function cleanup() {
    try { if (host) await runtime.unmount(host); }
    finally {
      await window.happyDOM.abort();
      for (const [key, descriptor] of saved) { if (descriptor) Object.defineProperty(globalThis, key, descriptor); else delete (globalThis as any)[key]; }
      rmSync(directory, { recursive: true, force: true });
    }
  }
  try {
    for (const [key, value] of Object.entries(globals)) { saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key)); Object.defineProperty(globalThis, key, { configurable: true, writable: true, value }); }
    writeFileSync(join(directory, 'runtime.js'), bytes);
    runtime = await import(join(directory, 'runtime.js'));
    host = runtime.mount(runtime.Host, { target, props: { initial } });
    async function settle() { for (let i = 0; i < 10; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    return { target, host, settle, cleanup, radio: (value: string) => target.querySelector<HTMLInputElement>(`input[type="radio"][value="${value}"]`)! };
  } catch (error) { await cleanup(); throw error; }
}
const options = [
  { value: 'qris', title: 'QRIS', description: 'Scan to pay' },
  { value: 'credit', title: 'KA Credit', balance: 4000724100, description: 'Pay with credit' },
];
describe('real ChoiceList payment controls (Happy DOM, not browser layout)', () => {
  test('labels, native radio group, details IDs and selection callbacks remain connected', async () => {
    const h = await fixture({ options, required: true, invalid: true });
    try {
      const group = h.target.querySelector('fieldset[role="radiogroup"]')!;
      expect(h.target.querySelector(`#${group.getAttribute('aria-labelledby')}`)?.textContent).toContain('Payment method');
      expect(group.getAttribute('data-variant')).toBe('card');
      expect(group.getAttribute('aria-invalid')).toBe('true');
      expect([...h.target.querySelectorAll<HTMLInputElement>('input[type="radio"]')].map(node => node.value)).toEqual(['credit', 'qris']);
      for (const value of ['credit', 'qris']) {
        const input = h.radio(value);
        expect(input.required).toBe(true);
        expect(input.getAttribute('data-error')).toBe('true');
        expect(input.name).toBe('payment');
        expect(h.target.querySelector(`label[for="${input.id}"]`)).not.toBeNull();
        const descriptions = input.getAttribute('aria-describedby')!.split(/\s+/);
        expect(descriptions.length).toBe(2);
        for (const id of descriptions) expect(h.target.ownerDocument.getElementById(id)).not.toBeNull();
        expect(descriptions).toContain(group.getAttribute('aria-describedby')!);
        const label = h.target.querySelector(`label[for="${input.id}"]`)!;
        expect(input.closest('.woopify-choice-card')).not.toBeNull();
        expect(label.querySelector(`.graphic svg[data-payment-icon="${value === 'credit' ? 'ka-credit' : 'qris'}"]`)).not.toBeNull();
        expect(label.querySelector('.check-icon svg')).toBeNull();
      }
      expect(h.target.ownerDocument.getElementById(group.getAttribute('aria-describedby')!)?.textContent).toContain('Payment method');
      expect(h.target.textContent).toContain('Balance 4.000.724.100');
      h.radio('qris').click(); await h.settle();
      expect(h.host.selection()).toBe('qris'); expect(h.host.callbacks()).toEqual(['qris']);
      expect(h.radio('qris').closest('label')?.querySelector('.check-icon svg.lucide-circle-check')).not.toBeNull();
      const ids = [...h.target.querySelectorAll('svg [id]')].map(node => node.id);
      expect(new Set(ids).size).toBe(ids.length);
      for (const node of h.target.querySelectorAll('svg [fill], svg [clip-path]')) {
        const reference = (node.getAttribute('fill') || node.getAttribute('clip-path') || '').match(/^url\(#(.+)\)$/);
        if (reference) expect([...node.closest('svg')!.querySelectorAll('[id]')].some(target => target.id === reference[1])).toBe(true);
      }

      h.radio('credit').click(); await h.settle();
      expect(h.host.selection()).toBe('credit'); expect(h.host.callbacks()).toEqual(['qris', 'credit']);
      expect(h.radio('qris').checked).toBe(false);
      expect(h.radio('qris').closest('label')?.querySelector('.check-icon svg')).toBeNull();
      expect(h.radio('credit').closest('label')?.querySelector('.check-icon svg.lucide-circle-check')).not.toBeNull();
      h.host.update({ required: false, invalid: false }); await h.settle();
      expect(group.hasAttribute('aria-invalid')).toBe(false);
      expect(h.radio('credit').required).toBe(false); expect(h.radio('credit').hasAttribute('data-error')).toBe(false);
      h.host.update({ disabled: true }); await h.settle();
      expect((group as HTMLFieldSetElement).disabled).toBe(true);
      expect(h.radio('qris').disabled).toBe(true);
      h.radio('qris').click(); await h.settle();
      expect(h.host.callbacks()).toEqual(['qris', 'credit']);
    } finally { await h.cleanup(); }
  });
  test('disabled options cannot select or fire callbacks and invalid balances are not rendered as money', async () => {
    for (const balance of [undefined, null, -1, Infinity, NaN, '4000724100']) {
      const h = await fixture({ options: [{ value: 'credit', title: 'KA Credit', balance, disabled: true }, { value: 'qris', title: 'QRIS' }] });
      try {
        expect(h.target.textContent).not.toContain('Rp');
        expect(h.radio('credit').hasAttribute('aria-describedby')).toBe(false);
        h.radio('credit').click(); await h.settle();
        expect(h.host.selection()).toBe(''); expect(h.host.callbacks()).toEqual([]);
        h.radio('qris').click(); await h.settle();
        expect(h.radio('qris').checked).toBe(true); expect(h.host.callbacks()).toEqual(['qris']);
      } finally { await h.cleanup(); }
    }
  });
});
