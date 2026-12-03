import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

// Compile the real detail component once; compile production once, import unique bundle bytes
// per Window so Svelte's cached native DOM getters never cross fixture boundaries.
// Only unrelated map/modal boundaries are substituted; native Sections, real
// icons, shipment markup, badges, and all amount logic remain production.
async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.transaction-detail-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  put('Empty.svelte', '<script>let {open = $bindable(false), action = $bindable(null)} = $props();</script>');
  // Header actions are hoisted by the real native root, now owned by the workspace.
  put('Host.svelte', `<script>
    import { AppRoot } from '@yan-ad/woopify';
    import Route from '${join(root, 'src/lib/transaction-detail/TransactionDetail.svelte')}';
    let { bootstrap } = $props();
  </script><AppRoot title={bootstrap.toolbar.title}><Route {bootstrap} /></AppRoot>`);
  put('entry.ts', `export {mount, unmount, flushSync} from 'svelte'; export {default as App} from './Host.svelte';`);
  const build = await Bun.build({ entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'browser', conditions: ['browser'], plugins: [{ name: 'transaction-detail-production-runtime', setup(builder) {
    builder.onResolve({ filter: /(?:PrintPreviewDialog|InstantProcessDialog|RequestPickupDialog|InstantRouteMap|TransactionActionDialogs|InstantOperationDialog)\.svelte$/ }, () => ({ path: join(directory, 'Empty.svelte') }));
    builder.onResolve({ filter: /^\$lib\// }, ({ path }) => {
      const base = join(root, 'src/lib', path.slice(5));
      const candidates = [base, base.replace(/\.js$/, '.ts'), `${base}.ts`, join(base, 'index.ts')];
      const found = candidates.find((candidate) => existsSync(candidate) && !readdirIsDirectory(candidate));
      if (!found) throw new Error(`Unresolved production alias: ${path}`);
      return { path: found };
    });
    builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
    builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({ contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
    builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({ contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
  } }] });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}
function readdirIsDirectory(path: string): boolean {
  try { readdirSync(path); return true; } catch { return false; }
}


async function fixture(options: { deliveryType?: string; print?: boolean; printUrl?: string; track?: boolean; supportsLiveTracking?: boolean; vehicle?: string | null; costs?: Record<string, number>; payment?: Record<string, string>; fallback?: boolean; cancel?: boolean; cancelDeficit?: boolean; contacts?: boolean; steps?: { label: string; date: string; completed: boolean }[]; printed?: boolean; createdAt?: string; status?: { label: string; tone: string }; pending?: string } = {}) {
  const directory = mkdtempSync(join(root, 'node_modules', '.transaction-detail-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test/wp-admin/' });
  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { location: window.location, history: window.history, HTMLAnchorElement: window.HTMLAnchorElement, window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) { saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key)); Object.defineProperty(globalThis, key, { configurable: true, writable: true, value }); }
  let runtime: any;
  let app: any;
  const target = window.document.createElement('main'); window.document.body.append(target);
  const bootstrap = {
    toolbar: { title: 'Transactions', rootLabel: 'KiriminAja', rootUrl: '/wp-admin/admin.php?page=kiriminaja-setting', logoUrl: '/logo.svg' }, bootstrapError: options.fallback ? 'Fallback detail available' : '',
    transaction: {
      deliveryType: options.deliveryType ?? 'express', vehicle: options.vehicle === undefined ? 'motor' : options.vehicle,
      id: 42, orderId: '42', orderNumber: '#42', orderUrl: '', createdAt: options.createdAt ?? '', printed: options.printed ?? false, paymentLabel: 'COD', isCod: false,
      supportsLiveTracking: options.supportsLiveTracking ?? false, pickupNumber: '', status: options.status ?? { label: 'Processed', tone: 'neutral' }, steps: options.steps ?? [],
      sender: { name: 'Sender', phone: options.contacts ? '0812345' : '', address: options.contacts ? ['Warehouse road', 'Jakarta 11560'] : [] }, recipient: { name: 'Recipient', phone: options.contacts ? '0812346' : '', email: options.contacts ? 'recipient@example.test' : '', address: options.contacts ? ['Delivery road', 'Jakarta 12910'] : [] },
      package: { weight: 100, length: 1, width: 2, height: 3 }, items: [], notes: [],
      shipment: {
        courier: { code: 'jne', service: 'REG' }, awb: '', printUrl: options.printUrl ?? '', trackingOrder: '', liveTrackingUrl: '', codValue: 0,
        paymentMethod: 'QRIS', paymentStatus: 'Paid', paymentId: 'PAY-42', ...options.payment,
        costs: { subtotal: 100000, orderTotal: 111000, totalShipping: 10000, actualShipping: 10000, shipping: 10000, shippingDiscount: 0, insurance: 0, codFee: 0, itemDiscount: 0, total: 11000, ...options.costs },
      },
      actions: { print: options.print, track: options.track ?? false, changeOrigin: false, adjustDeficit: false, cancelDeficit: options.cancelDeficit ?? false, cancel: options.cancel ?? false, data: {} },
    },
    ajax: { url: '/ajax', nonce: 'test', printPreviewNonce: 'print' }, shipmentLocations: [], locationsUrl: '',
    i18n: { liveTracking: 'Live Tracking', tracking: 'Tracking History', trackingEmpty: 'No tracking history', sender: 'Sender', recipient: 'Recipient', contactRecipient: 'Contact Recipient', printLabel: 'Print Label', cancel: 'Cancel', shipment: 'Shipment', orderId: 'Order ID', orderSubtotal: 'Order Subtotal', totalShipping: 'Total Shipping', actualShipping: 'Actual Shipping', shipping: 'Shipping', shippingDiscount: 'Shipping Discount', insurance: 'Insurance', codFee: 'COD Fee', adminFee: 'Admin Fee', total: 'Total', paymentMethod: 'Payment Method', paymentStatus: 'Payment Status', paymentId: 'Payment ID', pickup: 'Pickup', unpaid: 'Unpaid', vehicle: 'Vehicle', vehicleUnavailable: 'Vehicle unavailable', motor: 'Translated Motor', mobil: 'Translated Mobil', pending: options.pending },
  };
  async function cleanup() {
    if (app) await runtime.unmount(app);
    window.happyDOM.abort();
    for (const [key, descriptor] of saved) { if (descriptor) Object.defineProperty(globalThis, key, descriptor); else delete (globalThis as any)[key]; }
    rmSync(directory, { recursive: true, force: true });
  }
  try {
    writeFileSync(join(directory, 'runtime.js'), await (bundlePromise ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    app = runtime.mount(runtime.App, { target, props: { bootstrap } });
    for (let i = 0; i < 8; i++) { await Promise.resolve(); runtime.flushSync(); }
    const heading = [...target.querySelectorAll('section > header h2')].find((node) => node.textContent?.trim() === 'Shipment');
    expect(heading).toBeDefined();
    const card = heading!.closest('section')!;
    expect(card.getAttribute('aria-labelledby')).toBe(heading!.id);
    const rows = () => [...card.querySelectorAll('dl > div')].map((node) => [node.querySelector('dt')?.textContent?.trim(), node.querySelector('dd')?.textContent?.trim()]);
    const detailHeading = [...target.querySelectorAll('section > header h2')].find((node) => node.textContent?.includes('#42'))!;
    const detail = detailHeading.closest('section')!;
    const paymentRows = () => [...detail.querySelectorAll(':scope > header .actions span')].filter((node) => node.querySelector(':scope > strong')).map((node) => {
      const label = node.querySelector('strong')!;
      return [label.textContent!.replace(/:$/, ''), [...node.childNodes].filter((child) => child !== label).map((child) => child.textContent).join('').trim()];
    });
    return { card, detail, target, rows, paymentRows, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('TransactionDetail shipment (compiled production Svelte)', () => {
  for (const deliveryType of ['express', 'instant']) {
    for (const [print, printUrl, visible] of [[false, '/print/stale', false], [undefined, '/print/stale', false], [true, '', false], [true, '/print/42', true]] as const) {
      test(`${deliveryType} print flag ${print} and URL ${printUrl} control the toolbar`, async () => {
        const h = await fixture({ deliveryType, print, printUrl });
        try {
          const buttons = [...h.target.querySelectorAll('.app-header button')].filter(button => button.getAttribute('aria-label') === 'Print Label');
          expect(buttons).toHaveLength(visible ? 1 : 0);
        } finally { await h.cleanup(); }
      });
    }
  }

  test('express tracking capability keeps history without a toolbar Live Tracking action', async () => {
    const h = await fixture({ supportsLiveTracking: true });
    try {
      expect(h.target.querySelector('.app-header')?.textContent).not.toContain('Live Tracking');
      expect([...h.target.querySelectorAll('section > header h2')].map(node => node.textContent)).toContain('Tracking History');
      expect(h.target.textContent).toContain('No tracking history');
    } finally { await h.cleanup(); }
  });

  for (const track of [false, true]) test(`instant track ${track} controls exactly one modal toolbar action`, async () => {
    const h = await fixture({ deliveryType: 'instant', track });
    try {
      const header = h.target.querySelector('.app-header')!;
      expect([...header.querySelectorAll('button')].filter(button => button.textContent?.trim() === 'Live Tracking')).toHaveLength(track ? 1 : 0);
      expect([...header.querySelectorAll('a')].filter(link => link.textContent?.trim() === 'Live Tracking')).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  for (const deliveryType of ['express', 'instant']) test(`${deliveryType} detail uses native Section graphic and right-aligned payment/status badges`, async () => {
    const h = await fixture({ deliveryType, printed: true, createdAt: '02 Dec 2026, 10:30', status: { label: 'Delivered', tone: 'success' } });
    try {
      const header = h.detail.querySelector(':scope > header')!;
      const heading = header.querySelector('h2')!;
      expect(heading.textContent).toBe('Detail: #42');
      expect(h.detail.getAttribute('aria-labelledby')).toBe(heading.id);
      expect(h.detail.querySelector(':scope > .body')?.classList.contains('padded')).toBe(deliveryType !== 'instant');
      expect(header.querySelector('p')?.textContent).toBe('Created at: 02 Dec 2026, 10:30');
      expect(header.querySelector('[aria-hidden="true"] svg.lucide-inbox')).not.toBeNull();
      expect(header.querySelector('.title')?.textContent).not.toContain('Delivered');
      expect(header.querySelector('.actions')?.textContent).toContain('Delivered');
      expect(header.querySelector('.actions')?.textContent).toContain('Printed');
      expect(header.querySelector('.actions')?.textContent).not.toContain('Payment Method');
      expect(header.querySelector('.actions')?.textContent).not.toContain('Payment Status');
      expect(header.querySelector('.actions svg.lucide-printer')).not.toBeNull();
      expect(h.paymentRows()).toEqual([['Payment ID', 'PAY-42']]);
      expect(header.querySelector('.actions dl')).toBeNull();
      expect(h.target.querySelector('.kiriof-detail-carrier-payment')).toBeNull();
    } finally { await h.cleanup(); }
  });

  test('express preserves supplied dates and completed flags even after the first unfinished milestone', async () => {
    const h = await fixture({ steps: [
      { label: 'Created', date: '02 Dec 2026, 10:00', completed: true },
      { label: 'Pickup', date: '02 Dec 2026, 11:00', completed: false },
      { label: 'Shipped', date: '02 Dec 2026, 12:00', completed: true },
      { label: 'Delivered', date: '', completed: false },
    ] });
    try {
      const items = [...h.detail.querySelectorAll('.stepper ol > li')];
      expect(items.map((item) => item.getAttribute('data-status'))).toEqual(['complete', 'current', 'complete', 'pending']);
      expect(items.map((item) => item.querySelector('.description')?.textContent)).toEqual(['02 Dec 2026, 10:00', '02 Dec 2026, 11:00', '02 Dec 2026, 12:00', 'Pending']);
      expect(h.detail.querySelectorAll('[aria-current="step"]')).toHaveLength(1);
    } finally { await h.cleanup(); }
  });

  for (const completedCount of [0, 1, 2, 3, 4]) test(`express native Stepper maps ${completedCount} completed milestones and the first unfinished current`, async () => {
    const steps = ['Created', 'Pickup', 'Shipped', 'Delivered'].map((label, index) => ({ label, completed: index < completedCount, date: index < completedCount ? `02 Dec 2026, ${10 + index}:00` : '' }));
    const h = await fixture({ steps });
    try {
      const stepper = h.detail.querySelector('.stepper')!;
      expect(stepper).not.toBeNull();
      const list = stepper.querySelector('ol[aria-label="Shipment progress"]')!;
      const items = [...list.querySelectorAll(':scope > li')];
      expect(items).toHaveLength(4);
      expect(items.map((item) => item.querySelector('.label')?.textContent)).toEqual(steps.map((step) => step.label));
      expect(items.map((item) => item.querySelector('.description')?.textContent)).toEqual(steps.map((step) => step.date || 'Pending'));
      expect(items.map((item) => item.getAttribute('data-status'))).toEqual(steps.map((_, index) => index < completedCount ? 'complete' : index === completedCount ? 'current' : 'pending'));
      expect(items.filter((item) => item.getAttribute('aria-current') === 'step')).toHaveLength(completedCount < 4 ? 1 : 0);
      expect(h.detail.querySelector('[role="progressbar"], .kiriof-detail-progress, .kiriof-detail-steps')).toBeNull();
      expect(h.detail.querySelector(':scope > header .title')?.textContent).not.toContain('Printed');
    } finally { await h.cleanup(); }
  });

  test('express uses localized pending descriptions and omits the Stepper when milestones are absent', async () => {
    for (const steps of [[], [{ label: 'Pickup', completed: false, date: '' }]]) {
      const h = await fixture({ steps, pending: 'Menunggu' });
      try {
        expect(h.detail.querySelectorAll('.stepper')).toHaveLength(steps.length ? 1 : 0);
        if (steps.length) expect(h.detail.querySelector('.description')?.textContent).toBe('Menunggu');
      } finally { await h.cleanup(); }
    }
  });

  test('Instant renders its native Stepper above the immersive embedded map', async () => {
    const h = await fixture({ deliveryType: 'instant', steps: [{ label: 'Pickup', date: '', completed: false }] });
    try {
      expect(h.detail.querySelectorAll('.stepper')).toHaveLength(1);
      expect(h.detail.querySelector('ol[aria-label="Shipment progress"]')).not.toBeNull();
      expect(h.detail.querySelector(':scope > .body')?.classList.contains('padded')).toBe(false);
    }
    finally { await h.cleanup(); }
  });

  test('contact Sections keep names/email inline, plain phone links and a compact address block', async () => {
    const h = await fixture({ contacts: true });
    try {
      for (const title of ['Sender', 'Recipient']) {
        const heading = [...h.target.querySelectorAll('section > header h2')].find(node => node.textContent?.trim() === title)!;
        const section = heading.closest('section')!;
        const phone = [...section.querySelectorAll('a[href^="tel:"]')].find(link => !link.closest('header'))!;
        expect(phone).not.toBeNull();
        expect(phone.querySelector('svg')).toBeNull();
        expect(section.querySelector('p')?.textContent).toContain(title === 'Sender' ? 'Warehouse road, Jakarta 11560' : 'Delivery road, Jakarta 12910');
        if (title === 'Recipient') {
          const email = section.querySelector('a[href="mailto:recipient@example.test"]')!;
          expect(email.parentElement?.querySelector('strong')?.textContent).toBe('Recipient');
          expect(section.querySelector('header a')?.textContent?.trim()).toBe('Contact Recipient');
        }
      }
    } finally { await h.cleanup(); }
  });

  for (const deliveryType of ['express', 'instant']) test(`${deliveryType} cancellation is grouped beside secondary Print Label in the app header only`, async () => {
    const h = await fixture({ deliveryType, cancel: true, print: true, printUrl: '/print/42' });
    try {
      const header = h.target.querySelector('.app-header')!;
      const print = [...header.querySelectorAll('button')].find(button => button.getAttribute('aria-label') === 'Print Label')!;
      const cancel = [...header.querySelectorAll('button')].find(button => button.getAttribute('aria-label') === 'Cancel')!;
      expect(print.getAttribute('data-variant')).toBe('secondary');
      expect(cancel.getAttribute('data-variant')).toBe('secondary');
      expect(cancel.getAttribute('data-tone')).toBe('critical');
      expect(print.getAttribute('data-icon-only')).toBe('true');
      expect(cancel.getAttribute('data-icon-only')).toBe('true');
      expect(cancel.querySelector('svg.lucide-circle-x')).not.toBeNull();
      expect(print.closest('[role="group"]')).toBe(cancel.closest('[role="group"]'));
      expect(print.closest('[role="group"]')?.getAttribute('data-gap')).toBe('none');
      expect(h.card.querySelectorAll('button')).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  for (const deliveryType of ['express', 'instant']) {
    for (const fallback of [false, true]) test(`${deliveryType} ${fallback ? 'fallback' : 'normal'} collapses equal carrier amounts and keeps admin fee separate before Total`, async () => {
      const h = await fixture({ deliveryType, fallback, costs: { adminFee: 1000 } });
      try {
        expect(h.rows()).toEqual([['Order ID', '42'], ['Order Subtotal', 'Rp100.000'], ['Shipping', 'Rp10.000'], ['Admin Fee', 'Rp1.000'], ['Total', 'Rp111.000']]);
        expect(h.card.textContent).not.toContain('Actual Shipping');
        expect(h.card.textContent).not.toContain('Total Shipping');
      } finally { await h.cleanup(); }
    });
    test(`${deliveryType} defaults missing admin fee to zero and hides zero/negative fees`, async () => {
      for (const costs of [{}, { adminFee: 0 }, { adminFee: -100 }]) {
        const h = await fixture({ deliveryType, costs });
        try { expect(h.rows().map(([label]) => label)).not.toContain('Admin Fee'); }
        finally { await h.cleanup(); }
      }
    });
    test(`${deliveryType} displays exact available payment fields and neutral placeholders for absent values`, async () => {
      for (const payment of [{ paymentMethod: 'Wallet', paymentStatus: 'pending-provider', paymentId: 'INV/<42>' }, { paymentMethod: '', paymentStatus: '', paymentId: '' }]) {
        const h = await fixture({ deliveryType, payment });
        try {
          expect(h.paymentRows()).toEqual([['Payment ID', payment.paymentId || '—']]);
        } finally { await h.cleanup(); }
      }
    });
  }
  for (const costs of [
    { shipping: 8000, shippingDiscount: 2000 },
    { shippingDiscount: 500 },
    { actualShipping: 12000 },
    { totalShipping: 13000 },
    { totalShipping: 11000, insurance: 1000 },
    { totalShipping: 12000, codFee: 2000 },
  ]) test(`preserves carrier breakdown for ${JSON.stringify(costs)}`, async () => {
    const h = await fixture({ costs: { ...costs, adminFee: 1000 } });
    try {
      const labels = h.rows().map(([label]) => label);
      expect(labels).toContain('Total Shipping'); expect(labels).toContain('Actual Shipping'); expect(labels).toContain('Shipping');
      if (costs.shippingDiscount) expect(h.rows()).toContainEqual(['Shipping Discount', `−Rp${new Intl.NumberFormat('id-ID').format(costs.shippingDiscount)}`]);
      if (costs.insurance) expect(labels).toContain('Insurance');
      if (costs.codFee) expect(labels).toContain('COD Fee');
      expect(labels.slice(-2)).toEqual(['Admin Fee', 'Total']);
    } finally { await h.cleanup(); }
  });
  for (const [vehicle, label] of [['motor', 'Translated Motor'], ['mobil', 'Translated Mobil'], ['cargo-bike', 'cargo-bike'], [null, 'Vehicle unavailable']] as const) test(`Instant ${vehicle} vehicle occupies shipment header badge, not definition row`, async () => {
    const h = await fixture({ deliveryType: 'instant', vehicle });
    try {
      expect(h.card.querySelector(':scope > header')?.textContent).toContain(label);
      expect(h.rows().map(([name]) => name)).not.toContain('Vehicle');
      expect(h.card.textContent).not.toContain('Pickup');
    } finally { await h.cleanup(); }
  });
});
