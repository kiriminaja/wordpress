import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog, escapeNativeDialog } from './helpers/native-dialog';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';

const runtimeTest = test;
const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
let bundleBuildCount = 0;
afterAll(() => { try { if (bundlePromise) expect(bundleBuildCount).toBe(1); } finally { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); } });

// Compile once; evaluate identical bytes at a unique path for each Window so
// Svelte's cached native DOM getters and module state never cross fixtures.
function compiledBundle(): Promise<Buffer> { return bundlePromise ??= buildBundle(); }

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.instant-dialog-build-'));
  bundleBuildCount++;
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  // Keep native controls and icons real; replace only transport and QR encoding.
  put('ajax.ts', `export function postWordPressAction(...args) { return globalThis.__instantDialogAjax(...args); }`);
  put('qr.ts', `export function qr(node, options) { node.setAttribute('data-test-qr', options.data); return {update(next) { node.setAttribute('data-test-qr', next.data); }, destroy() {}}; }`);
  let source = readFileSync(join(root, 'src/lib/transactions/InstantProcessDialog.svelte'), 'utf8');
  const substitutions: Record<string, string> = {
    '@svelte-put/qr/svg': './qr.ts',
    '$lib/utils': join(root, 'src/lib/utils.ts'),
    '$lib/payments/PaymentMethodSelector.svelte': join(root, 'src/lib/payments/PaymentMethodSelector.svelte'),
    '$lib/wordpress/ajax': './ajax.ts',
    '$lib/payments/ShipmentSummarySkeleton.svelte': join(root, 'src/lib/payments/ShipmentSummarySkeleton.svelte'),
    '$lib/payments/ShipmentOperationProgress.svelte': join(root, 'src/lib/payments/ShipmentOperationProgress.svelte'),
    './instant-process-session': join(root, 'src/lib/transactions/instant-process-session.ts'),
    './instant-payment-poller': join(root, 'src/lib/transactions/instant-payment-poller.ts'),
  };
  for (const [from, to] of Object.entries(substitutions)) source = source.replace(`'${from}'`, `'${to}'`);
  put('Production.svelte', source);
  put('Host.svelte', `<script>import Production from './Production.svelte'; let {props} = $props(); let open = $state(true); let orderIds = $state(props.orderIds); export function setOpen(value) {open = value;} export function setOrderIds(value) {orderIds = value;}</script><Production {...props} {orderIds} bind:open />`);
  put('entry.ts', `export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte';`);
  const build = await Bun.build({ entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'browser', conditions: ['browser'], plugins: [{ name: 'real-svelte-5', setup(builder) {
    builder.onResolve({ filter: /^\$lib\/utils\.js$/ }, () => ({ path: join(root, 'src/lib/utils.ts') }));
    builder.onResolve({ filter: /^\$lib\/utils$/ }, () => ({ path: join(root, 'src/lib/utils.ts') }));
    builder.onResolve({ filter: /^\$lib\/components\/ui\// }, (args) => ({ path: join(root, 'src/lib/components/ui', args.path.split('/')[3]!, 'index.ts') }));
    builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
    builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, async ({ path }) => {
      const input = readFileSync(path, 'utf8');
      const js = path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(input) : input;
      return { contents: compileModule(js, { filename: path, generate: 'client' }).js.code, loader: 'js' };
    });
    builder.onLoad({ filter: /\.svelte$/ }, async ({ path }) => ({ contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
  } }] });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

function deferred() {
  let resolve!: (value: any) => void, reject!: (reason: any) => void;
  const promise = new Promise<any>((yes, no) => { resolve = yes; reject = no; });
  return { promise, resolve, reject };
}
async function fixture(failSetup?: (stage: string, directory: string) => void) {
  const bundle = await compiledBundle();
  const directory = mkdtempSync(join(root, 'node_modules', '.instant-dialog-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  // Shim drawing only: keep the native Spinner and its lifecycle real.
  window.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
    ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map(name => [name, () => {}]),
  )) as any;
  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  let now = 1_700_000_000_000, timerId = 0;
  const timers = new Map<number, { callback: () => void; at: number }>();
  const requests: any[] = [];
  let completions = 0;
  const globals = { window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, HTMLInputElement: window.HTMLInputElement, HTMLSelectElement: window.HTMLSelectElement, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window),
    requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
    setTimeout: (callback: () => void, delay = 0) => { timers.set(++timerId, { callback, at: now + delay }); return timerId; },
    clearTimeout: (id: number) => timers.delete(id),
    __instantDialogAjax: (action: string, values: any, options: any) => { const task = deferred(); requests.push({ action, values, options, ...task }); return task.promise; },
  };
  const oldNow = Date.now;
  let r: any, host: any;
  let destroyed = false;
  async function settle() { for (let i = 0; i < 8; i++) { await Promise.resolve(); r?.flushSync(); } }
  async function destroy() { if (host && !destroyed) { destroyed = true; await r.unmount(host); await settle(); } }
  async function advance(ms: number) { const end = now + ms; let steps = 0; while (true) { const next = [...timers].sort((a, b) => a[1].at - b[1].at)[0]; if (!next || next[1].at > end) break; if (++steps > 1000) throw new Error('Timer loop'); now = next[1].at; timers.delete(next[0]); next[1].callback(); await settle(); } now = end; await settle(); }
  async function cleanup() {
    try { await destroy(); if (r) await advance(0); expect(timers.size).toBe(0); }
    finally {
      Date.now = oldNow;
      timers.clear();
      try { await window.happyDOM.abort(); }
      finally {
        try { for (const [key, descriptor] of saved) { if (descriptor) Object.defineProperty(globalThis, key, descriptor); else delete (globalThis as any)[key]; } }
        finally { rmSync(directory, { recursive: true, force: true }); }
      }
    }
  }
  try {
    for (const [key, value] of Object.entries(globals)) { saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key)); Object.defineProperty(globalThis, key, { configurable: true, writable: true, value }); }
    Date.now = () => now;
    failSetup?.('globals', directory);
    writeFileSync(join(directory, 'runtime.js'), bundle);
    r = await import(join(directory, 'runtime.js'));
    failSetup?.('imported', directory);
    const keys = [...readFileSync(join(root, 'src/lib/transactions/InstantProcessDialog.svelte'), 'utf8').matchAll(/text\('([^']+)'\)/g)].map(match => match[1]);
    const i18n = Object.fromEntries(keys.map(key => [key, key]));
    Object.assign(i18n, { creditDescription: 'Remaining Credit', instantResult_booked: 'BOOKED', instantResult_failed: 'FAILED', instantResult_unknown: 'UNKNOWN', instantResult_skipped: 'SKIPPED', instantTop: 'TOP', instantConfirmTop: 'I confirm this shipment', paymentMethod: 'Payment method' });
    const target = window.document.createElement('main'); window.document.body.append(target);
    const trigger = window.document.createElement('button'); trigger.textContent = 'Open shipment'; window.document.body.prepend(trigger); trigger.focus();
    host = r.mount(r.Host, { target, props: { props: { orderIds: ['1', '2', '3', '4', '5', '6'], ajaxUrl: '/ajax', nonce: 'nonce', i18n, onComplete: () => { completions++; } } } });
    failSetup?.('mounted', directory);
    await settle();
    failSetup?.('settled', directory);
    const query = (selector: string): any => target.querySelector(selector);
    const button = (label: string): any => [...target.querySelectorAll('button')].find((node: any) => node.textContent.includes(label));
    async function click(node: any) { expect(node).toBeTruthy(); node.click(); await settle(); await advance(0); }
    async function change(selector: string, value: string) { const node = query(selector); node.value = value; node.dispatchEvent(new window.Event(selector === '#instant-credit-pin' ? 'input' : 'change', { bubbles: true })); await settle(); }
    async function reply(data: any, index = requests.length - 1) { requests[index].resolve({ data }); await settle(); await advance(0); }
    function quote(token = 'quote-a', methods = ['top'], rows?: any[]) { return { token, expires_at: now / 1000 + 120, payment_methods: methods, credit_balance: 4000724100, batch_count: 1, rows: rows ?? Array.from({ length: 6 }, (_, i) => ({ id: String(i + 1), wc_order_number: `WC-${i + 1}`, before: 1000, after: 1000, eligible: true, changed: false, error: '' })) }; }
    return { target, trigger, query, button, click, change, reply, advance, quote, requests, timers, settle, destroy, cleanup, get completions() { return completions; }, close: async () => { host.setOpen(false); await settle(); }, setOrderIds: async (value: string[]) => { host.setOrderIds(value); await settle(); } };
  } catch (error) {
    await cleanup();
    throw error;
  }
}

test('fixture setup failures restore globals and remove temporary runtime paths', async () => {
  for (const stage of ['globals', 'imported', 'mounted', 'settled']) {
    const before = Object.getOwnPropertyDescriptors(globalThis);
    const oldNow = Date.now;
    let directory = '';
    const failure = new Error(`Injected setup failure: ${stage}`);
    function inject(current: string, path: string) { if (current === stage) { directory = path; throw failure; } }
    await expect(fixture(inject)).rejects.toBe(failure);
    expect(directory).not.toBe('');
    expect(existsSync(directory)).toBe(false);
    expect(Date.now).toBe(oldNow);
    const after = Object.getOwnPropertyDescriptors(globalThis);
    for (const key of ['window', 'document', 'navigator', 'Node', 'Element', 'HTMLElement', 'HTMLButtonElement', 'HTMLMediaElement', 'SVGElement', 'DocumentFragment', 'HTMLInputElement', 'HTMLSelectElement', 'Text', 'Comment', 'Event', 'CustomEvent', 'MutationObserver', 'ResizeObserver', 'getComputedStyle', 'requestAnimationFrame', 'cancelAnimationFrame', 'setTimeout', 'clearTimeout', 'fetch', '__instantDialogAjax', '__instantOperationAjax']) {
      expect(after[key]).toEqual(before[key]);
    }
  }
});

describe('InstantProcessDialog compiled Svelte 5 lifecycle (real DOM)', () => {
  for (const dismissal of ['close button', 'escape']) runtimeTest(`busy quote keeps the native modal open after ${dismissal}`, async () => {
    const h = await fixture(); try {
      const dialog = h.query('dialog[open]');
      expect(dialog.querySelector('h1').textContent).toBe('processShipment');
      if (dismissal === 'escape') escapeNativeDialog(dialog);
      else dialog.querySelector('header button').click();
      await h.settle();
      expect(h.query('dialog[open]') === dialog).toBe(true);
      expect(h.requests[0].options.signal.aborted).toBe(false);
    } finally { await h.cleanup(); }
  });
  runtimeTest('native row bodies retain amounts and shipment metadata while closed and after toggling', async () => {
    const h = await fixture(); try {
      const q = h.quote();
      q.rows[0] = { ...q.rows[0], courier: 'jne', service: 'REG', origin_label: 'Jakarta origin', destination_label: 'Bandung recipient' };
      await h.reply(q);
      const body = h.query('[data-order-id="1"]');
      const details = body.closest('details.woopify-collapsible');
      expect(details.open).toBe(false);
      expect(body.textContent).toContain('Rp1.000');
      expect([...body.querySelectorAll('dt')].map((node: any) => node.textContent.trim())).toEqual(['instantCourierService', 'instantOrigin', 'instantRecipient']);
      expect([...body.querySelectorAll('dd')].map((node: any) => node.textContent.trim().replace(/\s+/g, ' '))).toEqual(['jne REG', 'Jakarta origin', 'Bandung recipient']);
      await h.click(details.querySelector('summary'));
      expect(details.open).toBe(true);
      await h.click(details.querySelector('summary'));
      expect(details.open).toBe(false);
      expect(h.query('[data-order-id="1"]')).toBe(body);
      expect(body.textContent).toContain('Bandung recipient');
      expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  runtimeTest('idle native header close restores focus and clears quote timers', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote());
      await h.click(h.query('dialog[open] > header button'));
      expect(h.query('dialog[open]')).toBeNull();
      expect(h.trigger.ownerDocument.activeElement).toBe(h.trigger);
      expect(h.timers.size).toBe(0);
    } finally { await h.cleanup(); }
  });
  runtimeTest('QRIS status refresh retains QR and amount, centers it and places refresh beside Close', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('qris-only', ['qris']));
      await h.click(h.button('instantContinuePayment'));
      await h.reply({ rows: [{ id: '1', status: 'booked', awb: '', message: '' }], payments: [{ id: 'PAY-1', status: 'unpaid', amount: 12000, qr_content: 'booking-qr', order_ids: ['1'] }] });
      const footer = h.query('dialog[open] > footer');
      expect(footer.querySelectorAll('button')).toHaveLength(2);
      expect(footer.contains(h.button('instantClose'))).toBe(true);
      expect(footer.contains(h.button('instantRefreshPayment'))).toBe(true);
      expect(h.query('.kiriof-instant-payment-card').querySelector('button')).toBeNull();
      expect(h.query('.kiriof-instant-payment-qr').getAttribute('data-test-qr')).toBe('booking-qr');
      await h.click(h.button('instantRefreshPayment'));
      expect(h.button('instantRefreshPayment').disabled).toBe(true);
      await h.advance(6500);
      expect(h.requests[2].action).toBe('kiriof_instant_payment');
      await h.reply({ id: 'PAY-1', status: 'unpaid', amount: null, qr_content: '' });
      expect(h.query('.kiriof-instant-payment-qr').getAttribute('data-test-qr')).toBe('booking-qr');
      expect(h.query('.kiriof-instant-payment-card').textContent).toContain('Rp12.000');
      expect(h.button('instantRefreshPayment').disabled).toBe(false);
      await h.click(h.button('instantRefreshPayment')); await h.advance(6500);
      await h.reply({ id: 'PAY-1', status: 'paid', amount: 12000, qr_content: '' });
      expect(h.query('.kiriof-instant-payment-qr')).toBeNull();
      expect(h.button('instantRefreshPayment')).toBeUndefined();
      expect(h.target.querySelector('dialog[open]')).toBeNull();
      expect(h.completions).toBe(1);
      expect(h.timers.size).toBe(0);
      await h.advance(600000);
      expect(h.completions).toBe(1);
      expect(h.requests.filter((r: any) => r.action === 'kiriof_instant_dispatch')).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  runtimeTest('manual paid refresh after a failed poll closes the stale unpaid modal once', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('recover-paid', ['qris']));
      await h.click(h.button('instantContinuePayment'));
      await h.reply({ rows: [{ id: '1', status: 'booked', awb: '', message: '' }], payments: [{ id: 'PAY-1', status: 'unpaid', amount: 12000, qr_content: 'qr', order_ids: ['1'] }] });
      await h.advance(6500);
      h.requests.at(-1).reject(new Error('Unable to complete the Instant request. Please try again.'));
      await h.settle();
      expect(h.completions).toBe(0);
      expect(h.target.textContent).toContain('PAY-1');
      await h.click(h.button('instantRefreshPayment'));
      await h.advance(6500);
      expect(h.requests.at(-1).action).toBe('kiriof_instant_payment');
      await h.reply({ id: 'PAY-1', status: 'paid', amount: null, qr_content: '' });
      expect(h.target.querySelector('dialog[open]')).toBeNull();
      expect(h.completions).toBe(1);
      await h.advance(600000);
      expect(h.timers.size).toBe(0);
      expect(h.requests.filter((r: any) => r.action === 'kiriof_instant_dispatch')).toHaveLength(1);
      expect(h.completions).toBe(1);
    } finally { await h.cleanup(); }
  });
  for (const partial of [false, true]) runtimeTest(`last paid payment ${partial ? 'preserves partial booking errors' : 'closes the completed batch'}`, async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('last-paid', ['qris']));
      await h.click(h.button('instantContinuePayment'));
      await h.reply({ rows: [
        { id: '1', status: 'booked', awb: '', message: '' },
        { id: '2', status: 'booked', awb: '', message: '' },
        ...(partial ? [{ id: '3', status: 'failed', awb: '', message: 'Booking rejected' }] : []),
      ], payments: [
        { id: 'PAY-1', status: 'paid', amount: 12000, qr_content: '', order_ids: ['1'] },
        { id: 'PAY-2', status: 'unpaid', amount: 12000, qr_content: 'qr-2', order_ids: ['2'] },
      ] });
      expect(h.completions).toBe(0);
      await h.advance(6500);
      await h.reply({ id: 'PAY-2', status: 'paid', amount: null, qr_content: '' });
      expect(h.completions).toBe(partial ? 0 : 1);
      if (partial) expect(h.target.textContent).toContain('Booking rejected');
      else expect(h.target.querySelector('dialog[open]')).toBeNull();
      await h.advance(600000);
      expect(h.timers.size).toBe(0);
      expect(h.requests.filter((r: any) => r.action === 'kiriof_instant_dispatch')).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  runtimeTest('automatic paid confirmation closes once and refreshes the list without booking again', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('auto-paid', ['qris']));
      await h.click(h.button('instantContinuePayment'));
      await h.reply({ rows: [{ id: '1', status: 'booked', awb: '', message: '' }], payments: [{ id: 'PAY-1', status: 'unpaid', amount: 12000, qr_content: 'qr', order_ids: ['1'] }] });
      await h.advance(6500);
      await h.reply({ id: 'PAY-1', status: 'paid', amount: null, qr_content: '' });
      expect(h.target.querySelector('dialog[open]')).toBeNull();
      expect(h.completions).toBe(1);
      expect(h.timers.size).toBe(0);
      await h.advance(600000);
      expect(h.requests.filter((r: any) => r.action === 'kiriof_instant_dispatch')).toHaveLength(1);
      expect(h.completions).toBe(1);
    } finally { await h.cleanup(); }
  });
  for (const remaining of ['unpaid', 'refunded', 'failed', 'expired', 'request-error']) runtimeTest(`paid batch stays open while another payment is ${remaining}`, async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('batch-paid', ['qris']));
      await h.click(h.button('instantContinuePayment'));
      await h.reply({ rows: [{ id: '1', status: 'booked', awb: '', message: '' }, { id: '2', status: 'booked', awb: '', message: '' }], payments: [
        { id: 'PAY-1', status: 'unpaid', amount: 12000, qr_content: 'qr-1', order_ids: ['1'] },
        { id: 'PAY-2', status: 'unpaid', amount: 12000, qr_content: 'qr-2', order_ids: ['2'] },
      ] });
      await h.advance(6500);
      await h.reply({ id: 'PAY-1', status: 'paid', amount: null, qr_content: '' });
      expect(h.completions).toBe(0);
      await h.advance(6500);
      if (remaining === 'request-error') { h.requests.at(-1).reject(new Error('503')); await h.settle(); }
      else await h.reply({ id: 'PAY-2', status: remaining, amount: null, qr_content: '' });
      expect(h.target.textContent).toContain('PAY-2');
      expect(h.completions).toBe(0);
    } finally { await h.cleanup(); }
  });
  runtimeTest('loading and refresh show the actual collapsed-summary and payment-card layout before data arrives', async () => {
    const h = await fixture(); try {
      const loader = h.query('[data-loading-layout="instant"]');
      expect(loader).toBeTruthy(); expect(loader.getAttribute('aria-busy')).toBe('true');
      expect(loader.getAttribute('aria-label')).toBe('instantRefreshingPrices');
      expect(loader.querySelector('[data-loading-section="notice"]')).toBeTruthy();
      expect(loader.querySelector('[data-loading-section="order-trigger"]')).toBeTruthy();
      expect(loader.querySelector('[data-loading-section="totals"]')).toBeTruthy();
      expect(loader.querySelector('[data-loading-section="payment-methods"]')).toBeTruthy();
      expect(loader.querySelector('[data-loading-section="schedule"]')).toBeNull();
      expect(loader.querySelectorAll('[data-slot="skeleton"]').length).toBeGreaterThan(10);
      expect(h.target.querySelectorAll('input[type="radio"]')).toHaveLength(0);
      expect(h.target.querySelectorAll('[data-order-id]')).toHaveLength(0);
      await h.reply(h.quote()); expect(h.query('[data-loading-layout]')).toBeNull();
      const previousDetails = h.query('details.woopify-collapsible');
      await h.click(previousDetails.querySelector('summary'));
      expect(previousDetails.open).toBe(true);
      expect(h.target.querySelectorAll('[data-order-id]')).toHaveLength(6);
      await h.advance(120000);
      expect(h.requests).toHaveLength(1);
      expect(h.query('details.woopify-collapsible')).toBe(previousDetails);
      await h.click(h.button('instantRefreshPrices'));
      expect(h.query('[data-loading-layout="instant"]')).toBeTruthy();
      expect(h.target.querySelectorAll('[data-order-id]')).toHaveLength(0);
      await h.reply(h.quote('refresh')); expect(h.query('[data-loading-layout]')).toBeNull();
      expect(h.query('details.woopify-collapsible')).not.toBe(previousDetails);
      expect([...h.target.querySelectorAll('details.woopify-collapsible')].every((node: any) => !node.open)).toBe(true);
      expect(h.target.querySelectorAll('[data-order-id]')).toHaveLength(6);
      await h.close(); expect(h.target.querySelector('dialog[open]')).toBeNull();
    } finally { await h.cleanup(); }
  });
  runtimeTest('payment radio cards show the 4B balance and guard genuinely insufficient or unknown credit', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('balance', ['qris','credit']));
      expect([...h.target.querySelectorAll('input[type="radio"]')].map((radio: any)=>radio.value)).toEqual(['credit','qris']);
      expect(h.query('input[type="radio"][value="credit"]').checked).toBe(true);
      expect(h.target.textContent).toContain('Remaining Credit 4.000.724.100');
      expect(h.query('select')).toBeNull(); expect(h.query('[role="radiogroup"]')).toBeTruthy();
      expect(h.target.textContent).toContain('4.000.724.100');
      expect(h.query('#instant-credit-pin')).toBeNull();
      await h.click(h.query('input[type="radio"][value="credit"]'));
      expect(h.query('input[type="radio"][value="credit"]').checked).toBe(true);
      expect(h.button('instantContinuePayment').disabled).toBe(false);
      await h.click(h.button('instantContinuePayment')); await h.change('#instant-credit-pin', '123456');
      await h.click(h.button('instantBackSummary'));
      expect(h.query('#instant-credit-pin')).toBeNull();
      await h.click(h.button('instantContinuePayment'));
      expect(h.query('#instant-credit-pin').value).toBe('');
      expect(h.query('.banner[data-tone="info"]')).toBeNull();
      expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
    for (const balance of [null, 0, 5999, '4000724100', -1, Infinity]) {
      const h = await fixture(); try {
        await h.reply({ ...h.quote('balance', ['credit','qris']), credit_balance: balance });
        expect(h.query('input[type="radio"][value="credit"]').disabled).toBe(true);
        expect(h.query('input[type="radio"][value="qris"]').disabled).toBe(false);
        expect(h.query('input[type="radio"][value="qris"]').checked).toBe(true);
        await h.click(h.query('input[type="radio"][value="credit"]'));
        expect(h.query('input[type="radio"][value="credit"]').checked).toBe(false);
        expect(h.query('input[type="radio"][value="qris"]').checked).toBe(true);
        expect(h.requests).toHaveLength(1);
        expect(h.query('#instant-credit-pin')).toBeNull();
      } finally { await h.cleanup(); }
    }
  });
  runtimeTest('failed PIN validation stays retryable without booking and stale validation after close cannot dispatch', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('pin-retry', ['credit'])); await h.click(h.button('instantContinuePayment'));
      await h.change('#instant-credit-pin','123456'); await h.click(h.button('instantValidatePin'));
      expect(h.requests).toHaveLength(2); expect(h.button('instantBackSummary').disabled).toBe(true);
      expect(h.query('.banner[data-tone="info"]').getAttribute('role')).toBe('status');
      expect(h.query('.banner[data-tone="info"]').textContent).toContain('instantPinValidating');
      expect(h.query('.banner[data-tone="info"] svg')).toBeTruthy();
      expect(h.query('[data-loading-layout]')).toBeNull();
      expect(h.target.querySelectorAll('[data-pin-slot]')).toHaveLength(6);
      expect(h.button('instantPinValidating').getAttribute('aria-busy')).toBe('true');
      expect(h.button('instantPinValidating').querySelector('[role="status"] canvas')).not.toBeNull();
      h.requests[1].reject(new Error('PIN validation failed')); await h.settle();
      expect(h.query('#instant-credit-pin').value).toBe('');
      expect(h.target.textContent).toContain('PIN validation failed');
      expect(h.query('#instant-credit-pin').getAttribute('aria-invalid')).toBe('true');
      expect(h.requests.every((request)=>request.action !== 'kiriof_instant_dispatch')).toBe(true);
      await h.change('#instant-credit-pin','654321'); await h.click(h.button('instantValidatePin'));
      expect(h.requests).toHaveLength(3);
       await h.close(); expect(h.requests[2].options.signal.aborted).toBe(true);
      await h.reply({valid:true}); expect(h.requests).toHaveLength(3);
      expect(h.target.querySelector('dialog[open]')).toBeNull();
    } finally { await h.cleanup(); }
  });
  runtimeTest('TOP has no payment selector or checkbox; native order disclosures start closed and expand independently', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote());
      expect(h.query('#instant-payment-method')).toBeNull(); expect(h.query('#instant-pin')).toBeNull();
      expect(h.target.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
      expect(h.query('.banner')).not.toBeNull();
      const details = [...h.target.querySelectorAll('details.woopify-collapsible')] as any[];
      expect(details).toHaveLength(6);
      expect(details.every(node => !node.open)).toBe(true);
      expect(details.map(node => node.querySelector('summary .heading').textContent.trim())).toEqual(
        Array.from({ length: 6 }, (_, index) => `${index + 1} (#WC-${index + 1})`),
      );
      const trigger = details[0].querySelector('summary');
      expect(trigger.tagName).toBe('SUMMARY');
      expect(trigger.querySelector('button')).toBeNull();
      expect(trigger.querySelector('h3')).toBeNull();
      expect(trigger.querySelector('.chevron').getAttribute('aria-hidden')).toBe('true');
      expect(h.target.querySelectorAll('[data-order-id]')).toHaveLength(6);
      const body = details[0].querySelector('[data-order-id="1"]');
      expect(body.textContent).toContain('Rp1.000');
      const totals = h.query('section[aria-label="instantShippingInformation"]');
      expect([...totals.querySelectorAll('dd')].map((node: any) => node.textContent)).toEqual(['Rp6.000']);
      expect(h.target.textContent).not.toContain('instantOrdersChanged');
      expect(h.target.textContent).not.toContain('instantPriceGap');
      expect(h.target.textContent).not.toContain('instantQuoteValidity');
      expect(h.button('confirmProcess').disabled).toBe(false);
      trigger.focus();
      expect(h.target.ownerDocument.activeElement).toBe(trigger);
      // Native summary activation (including browser keyboard activation) uses
      // click's default action; do not replace details behavior with a mock.
      await h.click(trigger);
      expect(details.map(node => node.open)).toEqual([true, false, false, false, false, false]);
      await h.click(details[1].querySelector('summary'));
      expect(details.map(node => node.open)).toEqual([true, true, false, false, false, false]);
      expect(h.target.textContent).not.toContain('→');
      await h.click(trigger);
      expect(details.map(node => node.open)).toEqual([false, true, false, false, false, false]);
      expect(details[0].querySelector('[data-order-id="1"]')).toBe(body);
      expect(h.target.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
      expect(totals.textContent).toContain('Rp6.000');
      expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  runtimeTest('failed quote rows remain visible when collapsed and block the whole table selection', async () => {
    const h = await fixture(); try {
      const q = h.quote(); q.rows[1] = { ...q.rows[1], eligible: false, after: null, error: 'Unavailable' };
      await h.reply(q);
      const alert = h.query('[role="alert"]');
      expect(alert.textContent).toContain('Unavailable');
      expect(alert.textContent).toContain('2 (#WC-2)');
      expect(alert.closest('details')).toBeNull();
      const details = h.query('[data-order-id="2"]').closest('details');
      expect(details.open).toBe(false);
      expect(details.textContent).toContain('instantUnavailable');
      await h.click(details.querySelector('summary'));
      expect(details.open).toBe(true);
      expect(details.querySelector('[data-order-id="2"]').textContent).toContain('instantUnavailable');
      expect(alert.textContent).toContain('Unavailable');
      expect(h.button('confirmProcess').disabled).toBe(true);
      expect(h.target.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
      await h.click(h.button('confirmProcess')); expect(h.requests).toHaveLength(1);
      await h.click(h.button('instantClose')); expect(h.target.querySelector('dialog[open]')).toBeNull();
    } finally { await h.cleanup(); }
  });
  runtimeTest('saved and current admin-inclusive totals do not create a false price gap', async () => {
    const h = await fixture(); try {
      const q = h.quote();
      q.rows = q.rows.map((row: any) => ({ ...row, before: 12000, after: 12000, changed: false }));
      await h.reply(q);
      expect(h.query('[aria-label="instantShippingInformation"]').textContent).toContain('Rp72.000');
      expect(h.target.textContent).not.toContain('instantOrdersChanged');
      expect(h.target.textContent).not.toContain('instantPriceGap');
      await h.click(h.query('details.woopify-collapsible summary'));
      expect(h.target.textContent).not.toContain('→');
      expect(h.target.textContent).toContain('Rp12.000');
    } finally { await h.cleanup(); }
  });
  runtimeTest('fee-only changes compare two admin-inclusive totals', async () => {
    const h = await fixture(); try {
      const q = h.quote();
      q.rows = q.rows.map((row: any) => ({ ...row, before: 12000, after: 12000, changed: false }));
      q.rows[0] = { ...q.rows[0], after: 12500, changed: true };
      await h.reply(q);
      expect(h.query('[aria-label="instantShippingInformation"]').textContent).toContain('Rp72.500');
      expect(h.target.textContent).toContain('Rp500');
      await h.click(h.query('details.woopify-collapsible summary'));
      expect(h.target.textContent).toMatch(/Rp12\.000 →\s*Rp12\.500/);
    } finally { await h.cleanup(); }
  });
  runtimeTest('Confirm explicitly accepts changed prices for every selected row without extra consent', async () => {
    const h = await fixture(); try {
      const q = h.quote(); q.rows[0] = { ...q.rows[0], after: 1200, changed: true };
      await h.reply(q);
      expect(h.target.textContent).toContain('instantOrdersChanged');
      expect(h.target.textContent).toContain('instantPriceGap');
      expect(h.button('confirmProcess').disabled).toBe(false);
      await h.click(h.query('details.woopify-collapsible summary'));
      expect(h.target.textContent).toMatch(/Rp1\.000 →\s*Rp1\.200/);
      await h.click(h.button('confirmProcess'));
      expect(h.requests[1].values).toEqual({ token: 'quote-a', order_ids: '["1","2","3","4","5","6"]', method: 'top', pin: '', confirmed: 'yes' });
    } finally { await h.cleanup(); }
  });
  for (const invalid of ['missing row', 'unexpected row', 'duplicate row'] as const) runtimeTest(`rejects quote with ${invalid} instead of silently processing a subset`, async () => {
    const h = await fixture(); try {
      const q = h.quote();
      if (invalid === 'missing row') q.rows.pop();
      if (invalid === 'unexpected row') q.rows[0].id = '99';
      if (invalid === 'duplicate row') q.rows[1].id = '1';
      await h.reply(q);
      expect(h.query('[role="alert"]').textContent.trim()).toBe('instantQuoteRefreshFailed');
      expect(h.button('instantContinuePayment').disabled).toBe(true);
      expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  for (const amount of [null, NaN, Infinity, -1]) runtimeTest(`incomplete or invalid price ${amount} blocks dispatch`, async () => {
    const h = await fixture(); try {
      const q = h.quote(); q.rows[0].after = amount as any; await h.reply(q);
      expect(h.button('confirmProcess').disabled).toBe(true);
      await h.click(h.button('confirmProcess')); expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  runtimeTest('busy refresh blocks user Close, while external close aborts and ignores stale responses without timers', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote()); await h.advance(120000);
      expect(h.requests).toHaveLength(1);
      await h.click(h.button('instantRefreshPrices'));
      expect(h.requests).toHaveLength(2);
      expect(h.query('[role="status"]')).not.toBeNull();
      expect(h.button('instantClose').disabled).toBe(true);
      await h.click(h.button('instantClose'));
      expect(h.query('dialog[open]')).not.toBeNull();
      expect(h.requests[1].options.signal.aborted).toBe(false);
      await h.close(); await h.advance(0);
      expect(h.requests[1].options.signal.aborted).toBe(true);
      expect(h.target.querySelector('dialog[open]')).toBeNull(); expect(h.timers.size).toBe(0);
      await h.reply(h.quote('stale-refresh'), 1); await h.advance(600000);
      expect(h.target.querySelector('dialog[open]')).toBeNull(); expect(h.timers.size).toBe(0);
      expect(h.requests).toHaveLength(2);
    } finally { await h.cleanup(); }
  });
  runtimeTest('expired shipping prices show critical refresh guidance until a valid fresh quote arrives', async () => {
    const h = await fixture();
    try {
      await h.reply(h.quote());
      expect(h.target.textContent).not.toContain('instantQuoteExpired');
      await h.advance(120000);
      const notice = () => [...h.target.querySelectorAll('.banner[data-tone="critical"]')].find(node => node.textContent?.includes('instantQuoteExpired'));
      expect(notice()).toBeDefined();
      expect(notice()?.querySelector('svg.lucide-circle-alert')).not.toBeNull();
      expect(h.button('instantRefreshPrices').disabled).toBe(false);
      await h.click(h.button('instantRefreshPrices'));
      expect(h.target.querySelector<HTMLButtonElement>('footer button[data-variant="primary"]')?.disabled).toBe(true);
      await h.reply({ ...h.quote('invalid-refresh'), token: '' }, 1);
      expect(notice()).toBeDefined();
      expect(h.button('instantRefreshPrices').disabled).toBe(false);
      expect(h.button('instantReview')).toBeUndefined();
      await h.click(h.button('instantRefreshPrices'));
      expect(notice()).toBeDefined();
      await h.reply(h.quote('fresh-prices'), 2);
      expect(notice()).toBeUndefined();
      expect(h.target.querySelector('[role="alert"]')).toBeNull();
      expect(h.requests.every(request => request.action === 'kiriof_instant_quote')).toBe(true);
    } finally { await h.cleanup(); }
  });

  for (const invalid of ['missing token', 'invalid rows', 'invalid methods', 'invalid expiry', 'expired', 'same token'] as const) runtimeTest(`manual refresh rejects ${invalid} response once without an automatic retry`, async () => {
    const h = await fixture(); try {
      await h.reply(h.quote()); await h.advance(120000);
      expect(h.requests).toHaveLength(1);
      await h.click(h.button('instantRefreshPrices'));
      const response = h.quote('quote-b');
      if (invalid === 'missing token') response.token = '';
      if (invalid === 'invalid rows') response.rows = null as any;
      if (invalid === 'invalid methods') response.payment_methods = null as any;
      if (invalid === 'invalid expiry') response.expires_at = NaN;
      if (invalid === 'expired') response.expires_at -= 120;
      if (invalid === 'same token') response.token = 'quote-a';
      await h.reply(response, 1);
      expect(h.query('[role="alert"]').textContent.trim()).toBe('instantQuoteRefreshFailed');
      expect(h.target.querySelectorAll('details')).toHaveLength(0);
      expect(h.target.textContent).toContain('instantQuoteExpired');
      expect(h.button('instantRefreshPrices').disabled).toBe(false);
      expect(h.button('instantReview')).toBeUndefined();
      expect(h.button('instantContinuePayment')).toBeUndefined();
      await h.advance(600000);
      expect(h.requests).toHaveLength(2); expect(h.timers.size).toBe(0);
      await h.click(h.button('instantRefreshPrices'));
      expect(h.requests).toHaveLength(3);
      await h.reply(h.quote('recovered'));
      expect(h.query('[role="alert"]')).toBeNull();
      expect(h.target.textContent).not.toContain('instantQuoteExpired');
      expect([...h.target.querySelectorAll('details.woopify-collapsible')].every((node: any) => !node.open)).toBe(true);
    } finally { await h.cleanup(); }
  });
  for (const staleFirst of [true, false]) runtimeTest(`external orderIds change aborts pending quote, starts a new quote and ignores stale response ${staleFirst ? 'before' : 'after'} replacement`, async () => {
    const h = await fixture(); try {
      expect(h.requests).toHaveLength(1);
      await h.setOrderIds(['7']);
      expect(h.requests[0].options.signal.aborted).toBe(true);
      expect(h.requests).toHaveLength(2);
      expect(h.requests[1].action).toBe('kiriof_instant_quote');
      expect(h.requests[1].values).toEqual({ order_ids: '["7"]' });
      expect(h.requests[1].options.signal.aborted).toBe(false);
      const oldQuote = h.quote('old-selection');
      const nextQuote = h.quote('new-selection', ['top'], [{ ...oldQuote.rows[0], id: '7', wc_order_number: 'NEW-7' }]);
      if (staleFirst) {
        await h.reply(oldQuote, 0);
        expect(h.target.querySelectorAll('details')).toHaveLength(0);
        expect(h.query('[role="status"]')).not.toBeNull();
        expect(h.timers.size).toBe(0);
      }
      await h.reply(nextQuote, 1);
      if (!staleFirst) await h.reply(oldQuote, 0);
      expect(h.target.querySelectorAll('details.woopify-collapsible')).toHaveLength(1);
      expect(h.query('details.woopify-collapsible').open).toBe(false);
      expect(h.query('details.woopify-collapsible summary .heading').textContent.trim()).toBe('7 (#NEW-7)');
      expect(h.target.textContent).not.toContain('WC-1');
      await h.click(h.query('details.woopify-collapsible summary'));
      expect(h.query('[data-order-id="7"]')).not.toBeNull();
      expect(h.query('[data-order-id="1"]')).toBeNull();
      expect(h.target.textContent).toContain('NEW-7');
      expect(h.query('[role="alert"]')).toBeNull();
      expect(h.query('.banner[data-tone="info"]')).toBeNull();
      await h.advance(119000); expect(h.requests).toHaveLength(2);
      await h.advance(1000); expect(h.requests).toHaveLength(2);
      await h.click(h.button('instantRefreshPrices'));
      expect(h.requests).toHaveLength(3);
      expect(h.requests[2].values).toEqual({ order_ids: '["7"]' });
    } finally { await h.cleanup(); }
  });
  runtimeTest('server 120-second deadline waits for manual refresh, retains the quote and clears credit PIN', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('quote-a', ['credit']));
      expect(h.button('instantContinuePayment').textContent).toContain('(120s)');
      expect(h.query('#instant-credit-pin')).toBeNull();
      await h.click(h.button('instantContinuePayment'));
      await h.change('#instant-credit-pin', '123456');
      expect(h.button('instantValidatePin').disabled).toBe(false);
      await h.advance(119000); expect(h.requests).toHaveLength(1); expect(h.button('instantValidatePin').textContent).toContain('(1s)');
      await h.advance(1000);
      expect(h.requests).toHaveLength(1);
      expect(h.query('#instant-credit-pin')).toBeNull();
      expect(h.target.querySelectorAll('details.woopify-collapsible')).toHaveLength(6);
      expect(h.target.textContent).toContain('Rp6.000');
      expect(h.target.textContent).toContain('instantQuoteExpired');
      expect(h.query('[data-loading-layout]')).toBeNull();
      expect(h.button('instantContinuePayment')).toBeUndefined();
      expect(h.button('instantValidatePin')).toBeUndefined();
      expect(h.button('instantClose').disabled).toBe(false);
      expect(h.button('instantRefreshPrices').disabled).toBe(false);
      await h.advance(600000);
      expect(h.requests).toHaveLength(1);
      expect(h.target.querySelectorAll('details.woopify-collapsible')).toHaveLength(6);
      expect(h.button('instantClose').disabled).toBe(false);
      expect(h.button('instantRefreshPrices').disabled).toBe(false);
      expect(h.button('instantContinuePayment')).toBeUndefined();
      const refresh = h.button('instantRefreshPrices');
      await h.click(refresh);
      expect(h.requests).toHaveLength(2);
      expect(h.requests[1].action).toBe('kiriof_instant_quote');
      expect(refresh.disabled).toBe(true);
      expect(refresh.getAttribute('aria-busy')).toBe('true');
      expect(refresh.querySelector('[role="status"] canvas')).not.toBeNull();
      expect(h.button('instantClose').disabled).toBe(true);
      await h.click(refresh); await h.click(refresh);
      await h.advance(5000); expect(h.requests).toHaveLength(2);
      expect(h.target.textContent).toContain('instantQuoteExpired');
      await h.reply(h.quote('quote-b', ['credit']));
      expect(h.target.textContent).not.toContain('instantQuoteExpired');
      expect(h.button('instantRefreshPrices')).toBeUndefined();
      expect(h.button('instantContinuePayment').disabled).toBe(false);
      expect(h.button('instantContinuePayment').textContent).toContain('(120s)');
      expect(h.query('#instant-credit-pin')).toBeNull();
      await h.click(h.button('instantContinuePayment'));
      expect(h.query('#instant-credit-pin').value).toBe('');
      expect(h.button('instantValidatePin').disabled).toBe(true);
      expect(h.target.querySelectorAll('input[type="checkbox"]')).toHaveLength(0);
    } finally { await h.cleanup(); }
  });
  runtimeTest('failed manual refresh keeps the expiry notice and Refresh retry without automatic requests', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote()); await h.advance(120000);
      expect(h.requests).toHaveLength(1);
      await h.click(h.button('instantRefreshPrices'));
      h.requests[1].reject(new Error('Refresh unavailable')); await h.settle();
      expect(h.query('[role="alert"]').textContent.trim()).toBe('Refresh unavailable');
      await h.advance(600000); expect(h.requests).toHaveLength(2); expect(h.timers.size).toBe(0);
      expect(h.target.textContent).toContain('instantQuoteExpired');
      expect(h.button('instantRefreshPrices').disabled).toBe(false);
      expect(h.button('instantClose').disabled).toBe(false);
      expect(h.button('instantReview')).toBeUndefined();
      expect(h.button('instantContinuePayment')).toBeUndefined();
      await h.click(h.button('instantRefreshPrices')); expect(h.requests).toHaveLength(3);
      await h.reply(h.quote('recovered')); expect(h.query('[role="alert"]')).toBeNull();
      expect(h.target.textContent).not.toContain('instantQuoteExpired');
    } finally { await h.cleanup(); }
  });
  for (const action of ['close', 'destroy'] as const) runtimeTest(`${action} before quote response aborts and prevents stale DOM commit or timers`, async () => {
    const h = await fixture(); try {
      await h[action](); expect(h.requests[0].options.signal.aborted).toBe(true);
      await h.reply(h.quote()); await h.advance(300000);
      expect(h.target.querySelectorAll('details')).toHaveLength(0); expect(h.timers.size).toBe(0); expect(h.requests).toHaveLength(1);
    } finally { await h.cleanup(); }
  });
  runtimeTest('credit dispatch requires six digits and explicit POST intent; results stop refresh and never retry dispatch', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote('credit-token', ['credit']));
      expect(h.query('select')).toBeNull(); expect(h.query('#instant-credit-pin')).toBeNull();
      await h.click(h.button('instantContinuePayment')); expect(h.requests).toHaveLength(1);
      expect(h.target.querySelectorAll('[data-pin-slot]')).toHaveLength(6);
      expect(h.target.querySelectorAll('[data-slot="input-otp-group"]')).toHaveLength(0);
      expect(h.query('label[for="instant-credit-pin"]').textContent).toBe('instantPin');
      expect(h.target.textContent).toContain('instantPinDescription');
      expect(h.query('dialog[open]').getAttribute('data-size')).toBe('small');
      expect(h.query('dialog[open] h1').textContent).toBe('instantPinTitle');
      expect(h.query('.slots').getAttribute('data-gap')).toBe('base');
      expect(h.target.querySelector('.slots .separator')).toBeNull();
      expect(h.target.textContent).not.toContain('instantTotalShipment');
      expect(h.target.textContent).not.toContain('instantPinStep');
      expect(h.target.querySelectorAll('[data-slot="input-otp-separator"]')).toHaveLength(0);
      expect(h.query('#instant-credit-pin').getAttribute('pattern')).toBe('[0-9]{6}');
      expect(h.query('dialog[open] > footer').querySelectorAll('button')).toHaveLength(2);
      expect(h.button('instantClose')).toBeUndefined();
      expect(h.button('instantBackSummary')).toBeTruthy();
      for (const value of ['12345', '12a456']) { await h.change('#instant-credit-pin', value); expect(h.button('instantValidatePin').disabled).toBe(true); }
      await h.change('#instant-credit-pin', '123456'); expect(h.button('instantValidatePin').disabled).toBe(false);
      expect(h.query('#instant-credit-pin').type).toBe('password'); expect(h.target.textContent).not.toContain('123456');
      expect([...h.target.querySelectorAll('[data-pin-slot]')].map(slot => slot.querySelector('.masked-filled') ? '•' : (slot.querySelector('.digit') ?? slot).textContent.trim())).toEqual(Array(6).fill('•'));
      expect(h.query('#instant-credit-pin').autocomplete).toBe('off');
      expect(h.query('#instant-credit-pin').getAttribute('aria-describedby')).toBeNull();
      await h.click(h.button('instantValidatePin')); expect(h.requests).toHaveLength(2);
      expect(h.requests[1].action).toBe('kiriof_instant_validate_credit');
      expect(h.requests[1].values).toEqual({ token: 'credit-token', order_ids: '["1","2","3","4","5","6"]', pin: '123456' });
      await h.reply({ valid: true }); expect(h.requests).toHaveLength(3); expect(h.timers.size).toBe(0);
      expect(h.requests[2].action).toBe('kiriof_instant_dispatch');
      expect(h.requests[2].values).toEqual({ token: 'credit-token', order_ids: '["1","2","3","4","5","6"]', method: 'credit', pin: '123456', confirmed: 'yes' });
      await h.advance(300000); expect(h.requests).toHaveLength(3);
      await h.reply({ rows: [{ id: '1', status: 'booked', awb: 'AWB-123', message: '' }], payments: [] });
      expect(h.target.textContent).toContain('BOOKED'); expect(h.target.textContent).toContain('AWB-123'); expect(h.query('#instant-credit-pin')).toBeNull();
      await h.advance(600000); expect(h.requests).toHaveLength(3); expect(h.button('instantContinuePayment')).toBeUndefined();
    } finally { await h.cleanup(); }
  });
  runtimeTest('server rejected and unknown outcomes are displayed unchanged without inventing missing rows', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote()); await h.click(h.button('confirmProcess'));
      await h.reply({ rows: [{ id: '1', status: 'rejected', awb: '', message: 'Booking rejected' }, { id: '2', status: 'unknown', awb: '', message: 'Booking uncertain' }], payments: [] });
      expect(h.target.textContent).toContain('Booking rejected');
      expect(h.target.textContent).toContain('Booking uncertain');
      expect(h.target.textContent).not.toContain('WC-3');
      expect(h.button('instantReview')).toBeUndefined();
      await h.advance(600000); expect(h.requests).toHaveLength(2);
    } finally { await h.cleanup(); }
  });
  runtimeTest('dispatch network failure surfaces the actual error without inventing unknown results or retrying', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote()); await h.click(h.button('confirmProcess'));
      h.requests[1].reject(new Error('Connection lost')); await h.settle();
      expect(h.query('[role="alert"]').textContent.trim()).toBe('Connection lost');
      expect(h.target.textContent).not.toContain('UNKNOWN'); expect(h.button('instantReview')).toBeUndefined();
      await h.advance(600000); expect(h.requests).toHaveLength(2); expect(h.timers.size).toBe(0);
    } finally { await h.cleanup(); }
  });
  runtimeTest('partial batch retains earlier payment and presents restored rows without rerunning booking', async () => {
    const h = await fixture(); try {
      await h.reply(h.quote()); await h.click(h.button('confirmProcess'));
      await h.reply({ rows: [
        { id: '1', status: 'booked', awb: 'AWB-1', retryable: false, message: 'Accepted earlier group' },
        { id: '2', status: 'failed', awb: '', retryable: true, message: 'Original data restored. Close and request a new quote.' },
        { id: '3', status: 'skipped', awb: '', retryable: true, message: 'Not submitted; restored.' },
      ], payments: [{ id: 'EARLIER-PAYMENT', order_ids: ['1'], status: 'paid', amount: 1000, qr_content: '' }] });
      expect(h.target.textContent).toContain('BOOKED');
      expect(h.target.textContent).toContain('FAILED');
      expect(h.target.textContent).toContain('SKIPPED');
      expect(h.target.textContent).toContain('Original data restored');
      expect(h.target.textContent).toContain('EARLIER-PAYMENT');
      expect(h.button('instantReview')).toBeUndefined();
      expect(h.button('confirmProcess')).toBeUndefined();
      await h.advance(600000); expect(h.requests).toHaveLength(2);
    } finally { await h.cleanup(); }
  });
  runtimeTest('reused bundle evaluates fresh DOM and request state in successive Windows', async () => {
    let previous: Awaited<ReturnType<typeof fixture>> | undefined;
    for (let i = 0; i < 2; i++) {
      const h = await fixture(); try {
        expect(h.requests.map(request => request.action)).toEqual(['kiriof_instant_quote']);
        await h.reply(h.quote(`window-${i}`));
        expect(h.button('confirmProcess').ownerDocument).toBe(h.target.ownerDocument);
        expect([...h.target.querySelectorAll('*')].every(node => node.ownerDocument === h.target.ownerDocument)).toBe(true);
        if (previous) {
          expect(h.target.ownerDocument).not.toBe(previous.target.ownerDocument);
          expect(previous.target.querySelector('dialog[open]')).toBeNull();
          expect(previous.requests).toHaveLength(1);
          expect(previous.timers.size).toBe(0);
        }
      } finally { await h.cleanup(); }
      expect(h.timers.size).toBe(0);
      previous = h;
    }
  });

});
