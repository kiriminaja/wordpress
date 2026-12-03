import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

// Like DateRangeFilterRuntime: compile production once, import unique bundle bytes
// per Window so Svelte's cached native DOM getters never cross fixture boundaries.
// TransactionsApp, native Woopify DataTable, FilterBar, Checkbox and AutoRefresh are
// unchanged. Only unrelated heavyweight modal boundaries and SVG
// artwork are substituted; no production filter or navigation code is extracted.
async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.transaction-print-build-'));
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  put('Empty.svelte', '<script>let {open = $bindable(false), action = $bindable(null), mode, orderIds} = $props();</script>{#if open || action || mode}<output data-dialog-boundary>{JSON.stringify({open, action, mode, orderIds})}</output>{/if}');
  put('Boundary.svelte', '<script>let {children} = $props();</script>{@render children?.()}');
  put('Icon.svelte', '<script>let props = $props();</script><svg aria-hidden="true" {...props}></svg>');
  const iconNames = new Set<string>();
  for (const file of readdirSync(join(root, 'src'), { recursive: true })) {
    if (typeof file !== 'string' || !/\.(svelte|ts)$/.test(file)) continue;
    for (const name of readFileSync(join(root, 'src', file), 'utf8').match(/\bIcon[A-Z]\w*/g) ?? []) iconNames.add(name);
  }
  put('icons.ts', `export {${[...iconNames].map((name) => `default as ${name}`).join(',')}} from './Icon.svelte';`);
  put('Host.svelte', `<script>
    import { AppRoot } from '@yan-ad/woopify';
    import Route from '${join(root, 'src/lib/transactions/TransactionsApp.svelte')}';
    let { bootstrap, onNavigate } = $props();
    let route;
    export function updateBootstrap(next) { return route.updateBootstrap(next); }
  </script><AppRoot title={bootstrap.toolbar.title}><Route bind:this={route} {bootstrap} {onNavigate} /></AppRoot>`);
  put('entry.ts', `export {mount, unmount, flushSync} from 'svelte'; export {default as App} from './Host.svelte';`);
  const build = await Bun.build({ entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'browser', conditions: ['browser'], plugins: [{ name: 'transaction-print-production-runtime', setup(builder) {
    builder.onResolve({ filter: /(?:PrintPreviewDialog|InstantProcessDialog|RequestPickupDialog|TransactionActionDialogs|InstantOperationDialog)\.svelte$/ }, () => ({ path: join(directory, 'Empty.svelte') }));
    builder.onResolve({ filter: /^@tabler\/icons-svelte$/ }, () => ({ path: join(directory, 'icons.ts') }));
    builder.onResolve({ filter: /^\$lib\// }, ({ path }) => {
      const base = join(root, 'src/lib', path.slice(5));
      const candidates = [base, base.replace(/\.js$/, '.ts'), `${base}.ts`, join(base, 'index.ts')];
      const found = candidates.find((candidate) => existsSync(candidate) && !readdirIsDirectory(candidate));
      if (!found) throw new Error(`Unresolved production alias: ${path}`);
      return { path: found };
    });

    builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
    builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({ contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
    // Happy DOM has no canvas renderer; replace decorative Spinner only, not Button.
    builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({ contents: compile(path.endsWith('/woopify/dist/components/feedback/Spinner.svelte') ? '<span data-test-spinner aria-hidden="true"></span>' : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
  } }] });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}
function readdirIsDirectory(path: string): boolean {
  try { readdirSync(path); return true; } catch { return false; }
}

const baseUrl = 'https://fixture.test/wp-admin/admin.php?page=kiriminaja-transactions&delivery_type=instant&key=parcel+42&status=processed%2Cwaiting_for_shipment&courier=gosend%2Cgrab&month=2026-01&date_from=2026-01-02&date_to=2026-01-27&per_page=50&cpage=4&print_status=0&cod=1&search_by=awb';
const transactionHeaders = ['Order', 'Created At', 'Pickup At', 'Shipped At', 'Finished At', 'Customer Name', 'Customer Phone', 'Courier', 'Payment', 'Shipment status', 'Print status', 'AWB', 'KA Order ID', 'Products', 'Shipping fee', 'Insurance', 'COD Fee', 'COD Value', 'Item Price', 'Admin Fee'];
const hiddenHeaders = ['Pickup At', 'Shipped At', 'Finished At', 'COD Fee', 'Item Price', 'Admin Fee'];
const defaultHeaders = transactionHeaders.filter(header => !hiddenHeaders.includes(header));
const advancedValues = {
  pickup_from: '2026-01-03', pickup_to: '2026-01-04',
  shipped_from: '2026-01-05', shipped_to: '2026-01-06',
  finished_from: '2026-01-07', finished_to: '2026-01-08',
  awb: 'AWB_10%,AWB2', ka_order_id: 'KA-10,KA-20', order_number: 'INV-10,INV-20',
  customer: 'Jane Doe,John Smith', product: 'Blue shirt,Red bag',
};
async function fixture(deliveryType = 'instant', initialPrint = '0', rows: any[] = [], filterOverrides: Record<string, string> = {}) {
  const directory = mkdtempSync(join(root, 'node_modules', '.transaction-print-runtime-'));
  const initialUrl = new URL(baseUrl);
  initialUrl.searchParams.set('delivery_type', deliveryType);
  if (initialPrint) initialUrl.searchParams.set('print_status', initialPrint);
  else initialUrl.searchParams.delete('print_status');
  for (const [key, value] of Object.entries(filterOverrides)) {
    if (key in advancedValues) initialUrl.searchParams.set(key, value);
  }
  const window = new happy.Window({ url: initialUrl.href });
  installNativeDialog(window);
  // Drive the actual AutoRefresh interval callback deterministically, without a
  // minute of wall-clock waits or replacing the component's countdown behavior.
  const timers = new Map<number, () => void>();
  let timerId = 0;
  window.setInterval = ((callback: () => void) => { timers.set(++timerId, callback); return timerId; }) as any;
  window.clearInterval = ((id: number) => { timers.delete(id); }) as any;
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { location: window.location, history: window.history, HTMLAnchorElement: window.HTMLAnchorElement, window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, HTMLInputElement: window.HTMLInputElement, HTMLSelectElement: window.HTMLSelectElement, Text: window.Text, Comment: window.Comment, KeyboardEvent: window.KeyboardEvent, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) { saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key)); Object.defineProperty(globalThis, key, { configurable: true, writable: true, value }); }
  const navigations: string[] = [];
  let completeNavigation: (() => void) | undefined;
  let runtime: any;
  let app: any;
  const target = window.document.createElement('main'); window.document.body.append(target);
  const bootstrap = {
    toolbar: { title: 'Transactions', rootLabel: 'KiriminAja', rootUrl: '/wp-admin/admin.php?page=kiriminaja-setting', logoUrl: '/logo.svg' },
    filters: { delivery_type: deliveryType, key: 'parcel 42', month: '2026-01', date_from: '2026-01-02', date_to: '2026-01-27', status: 'processed,waiting_for_shipment', courier: 'gosend,grab', cod: '1', print_status: initialPrint },
    pagination: { page: 4, perPage: 50, total: 200, totalPages: 4 },
    rows, couriers: [{ value: 'gosend', label: 'GoSend', count: 2 }, { value: 'grab', label: 'Grab', count: 1 }],
    statusOptions: [{ value: 'all', label: 'All', count: 3 }, { value: 'processed', label: 'Processed', count: 2 }, { value: 'waiting_for_shipment', label: 'Waiting for shipment', count: 1 }],
    deliveryCounts: { regular: 2, instant: 3, issue: 0 }, bulk: { ajaxUrl: '/ajax', nonce: 'test', printPreviewNonce: 'print' }, shipmentLocations: [],
    i18n: { scanToPay: 'Scan to Pay', action: 'Actions', detail: 'Detail', instantRecheck: 'Recheck', instantCancel: 'Cancel Instant', liveTracking: 'Live tracking', vehicle: 'Vehicle', changeOrigin: 'Change origin', adjustDeficit: 'Adjust deficit', cancel: 'Cancel', regularDelivery: 'Regular', instantDelivery: 'Instant', orderIssue: 'Order issue', transactionScope: 'Delivery workspace', print: 'Print', processShipment: 'Process shipment', requestPickup: 'Request pickup', allDates: 'Date range', apply: 'Apply', clearFilters: 'All', clear: 'Clear filters', allPrints: 'Print status', printed: 'Printed', unprinted: 'Unprinted', allPayment: 'Payment', cod: 'COD', nonCod: 'Non COD', status: 'Status', allCouriers: 'All couriers', search: 'Search', autoRefresh: 'Refresh transactions', refreshLabels: {}, notFound: 'No transactions', items: 'items', pageOf: 'of', searchStatuses: 'Search statuses', searchCouriers: 'Search couriers', selectedFilters: 'selected', noFilterOptions: 'No options' },
  };
  Object.assign(bootstrap.filters, filterOverrides);
  Object.assign(bootstrap.i18n, {
    order: 'Order',
    unprintedLabel: 'Not Printed',
    emptyDescription: 'Transactions for the selected delivery type and date range will appear here.',
    emptyIssueTitle: 'No order issues found.',
    emptyIssueDescription: 'Orders with shipment issues for the selected date range will appear here.',
    emptyFilteredDescription: 'Try a different search or adjust the filters above.',
  });
  async function cleanup() {
    completeNavigation?.();
    if (app) await runtime.unmount(app);
    window.happyDOM.abort();
    for (const [key, descriptor] of saved) { if (descriptor) Object.defineProperty(globalThis, key, descriptor); else delete (globalThis as any)[key]; }
    rmSync(directory, { recursive: true, force: true });
  }
  try {
    writeFileSync(join(directory, 'runtime.js'), await (bundlePromise ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    app = runtime.mount(runtime.App, { target, props: { bootstrap, onNavigate: async (url: URL) => {
      navigations.push(url.href);
      await new Promise<void>((resolve) => { completeNavigation = resolve; });
      // Model the admin AJAX navigation updating its address before completion.
      window.history.replaceState(null, '', url.href);
    } } });
    async function settle() {
      for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); }
      // Bundled dynamic imports resolve on the module-loader task queue, not only
      // the microtask queue; let deferred action fixtures finish their handoff.
      await new Promise((resolve) => setTimeout(resolve, 0));
      for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); }
    }
    await settle();
    async function finish() { completeNavigation?.(); completeNavigation = undefined; await settle(); }
    const trigger = (label: string) => target.querySelector<HTMLButtonElement>(`button[aria-label^="${label}:"]`)!;
    async function select(label: string, value: string) {
      if (value === 'all') target.querySelector<HTMLButtonElement>('button[aria-label="Remove Print status filter"]')!.click();
      else {
        if (!window.document.querySelector('[role="group"][aria-label="Print status"]')) {
          trigger('Print status').click(); await settle();
        }
        const group = window.document.querySelector('[role="group"][aria-label="Print status"]')!;
        const text = value === '1' ? 'Printed' : 'Unprinted';
        const checkbox = [...group.querySelectorAll<HTMLInputElement>('input[type="checkbox"]')].find(input => input.closest('label')?.textContent?.trim() === text)!;
        checkbox.click();
      }
      await settle();
    }
    async function openViewOptions() {
      const panel = window.document.querySelector<HTMLElement>('[popover][aria-label="Toggle view options"]')!;
      // Native Popover keeps its controls mounted even while closed. Happy DOM
      // uses Woopify's fallback, so DOM presence alone cannot prove it opened.
      expect(panel.getAttribute('data-fallback')).toBe('false');
      target.querySelector<HTMLButtonElement>('button[aria-label="Toggle view options"]')!.click();
      await settle();
      expect(panel.getAttribute('data-fallback')).toBe('true');
      return panel;
    }
    return { target, window, navigations, initialUrl, bootstrap, timers, updateBootstrap: (next: typeof bootstrap) => app.updateBootstrap(next), settle, finish, select, trigger, openViewOptions, cleanup, tick: async (seconds: number) => { for (let i = 0; i < seconds; i++) { for (const callback of [...timers.values()]) callback(); await settle(); } } };
  } catch (error) { await cleanup(); throw error; }
}

function expectedFilterUrl(initial: URL, printStatus: string, deliveryType = 'instant'): string {
  const expected = new URL(initial);
  expected.searchParams.set('delivery_type', deliveryType);
  expected.searchParams.set('cpage', '1');
  expected.searchParams.delete('search_by');
  expected.searchParams.delete('key');
  expected.searchParams.set('order_number', 'parcel 42');
  if (printStatus === 'all') expected.searchParams.delete('print_status');
  else expected.searchParams.set('print_status', printStatus);
  return expected.href;
}

describe('TransactionsApp print filters (compiled production Svelte and native Woopify fields)', () => {
  test('scope labels show inline global counts including zero, without badges', async () => {
    const h = await fixture();
    try {
      const scope = [...h.target.querySelectorAll<HTMLButtonElement>('button')].find(button => button.textContent?.trim() === 'Regular (2)' || button.textContent?.trim() === 'Instant (3)')!;
      expect(scope).toBeDefined();
      scope.click(); await h.settle();
      const menu = h.window.document.getElementById(scope.getAttribute('data-command-for')!)!;
      const labels = [...menu.querySelectorAll('button')].map(option => option.textContent?.trim());
      expect(labels).toContain('Regular (2)');
      expect(labels).toContain('Instant (3)');
      expect(labels).toContain('Order issue (0)');
      expect(menu.querySelector('.badge')).toBeNull();
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('all thirteen native filter fields retain their schema order and text token semantics', () => {
    const source = readFileSync(join(root, 'src/lib/transactions/TransactionsApp.svelte'), 'utf8');
    const ast = parse(source, { modern: true });
    const declarations = ast.instance!.content.body.flatMap((node: any) => node.declarations ?? []);
    const schema = declarations.find((node: any) => node.id?.name === 'filterFields').init.arguments[0];
    const definitions = schema.elements.map((node: any) => Object.fromEntries(node.properties.map((property: any) => [property.key.name, property.value.value])));
    const fields = definitions.map((field: any) => [field.key, field.type]);
    expect(fields).toEqual([
      ['status', 'options'], ['cod', 'options'], ['print', 'options'], ['courier', 'options'],
      ['date', 'dateRange'], ['pickup_date', 'dateRange'], ['shipped_date', 'dateRange'], ['finished_date', 'dateRange'],
      ['awb', 'values'], ['ka_order_id', 'values'], ['order_number', 'values'], ['customer', 'values'], ['product', 'values'],
    ]);
    for (const key of ['customer', 'product']) expect(definitions.find((field: any) => field.key === key).spaced).toBe(true);
    for (const key of ['awb', 'ka_order_id', 'order_number']) expect(definitions.find((field: any) => field.key === key).spaced).toBe(false);
  });

  for (const [key, label] of [['awb', 'AWB'], ['ka_order_id', 'KA Order ID'], ['order_number', 'Order Number'], ['customer', 'Customer'], ['product', 'Product']]) {
    test(`native ${label} token removal changes only its query parameter`, async () => {
      const h = await fixture('express', '1', [], advancedValues);
      try {
        expect(h.navigations).toEqual([]);
        const input = h.target.querySelector('input.woopify-filter-input');
        const remove = h.target.querySelector<HTMLButtonElement>(`button[aria-label="Remove ${label} filter"]`);
        expect(remove).not.toBeNull();
        remove!.click(); await h.settle();
        expect(h.navigations).toHaveLength(1);
        const url = new URL(h.navigations[0]);
        expect(url.searchParams.has(key)).toBe(false);
        expect(url.searchParams.get('cpage')).toBe('1');
        expect(url.searchParams.has('search_by')).toBe(false);
        for (const [other, value] of Object.entries(advancedValues)) {
          if (other !== key) expect(url.searchParams.get(other)).toBe(value);
        }
        await h.finish();
      expect(h.target.querySelector('input.woopify-filter-input')).toBe(input);
      expect(h.target.querySelector('input.woopify-filter-input')).toBe(input);
        expect(h.target.querySelector('input.woopify-filter-input')).toBe(input);
        expect(h.navigations).toHaveLength(1);
      } finally { await h.cleanup(); }
    });
  }

  test('mount and native pagination cause no unsolicited query and only one explicit navigation', async () => {
    const h = await fixture('express', '', [], { cod: '', print_status: '' });
    try {
      expect(h.navigations).toEqual([]);
      const panel = await h.openViewOptions();
      const sizes = panel.querySelector('[role="group"][aria-label="Rows per page"]')!;
      expect([...sizes.querySelectorAll('button')].map(button => button.textContent?.trim())).toEqual(['25', '50', '100', '200']);
      expect(sizes.querySelector('[aria-pressed="true"]')?.textContent?.trim()).toBe('50');
      expect(h.target.querySelectorAll('select')).toHaveLength(0);
      expect(h.target.querySelectorAll('input.woopify-filter-input')).toHaveLength(1);
      h.target.querySelector<HTMLButtonElement>('button[aria-label="Toggle view options"]')!.click();
      await h.settle();
      expect(panel.getAttribute('data-fallback')).toBe('false');
      expect(h.navigations).toEqual([]);
      const previous = h.target.querySelector<HTMLButtonElement>('button[aria-label="Previous page"]')!;
      previous.click(); await h.settle();
      expect(h.navigations).toHaveLength(1);
      expect(new URL(h.navigations[0]).searchParams.get('cpage')).toBe('3');
      await h.finish(); expect(h.navigations).toHaveLength(1);
    } finally { await h.cleanup(); }
  });

  test('native empty state spans every flat column and keeps mount navigation-free', async () => {
    const h = await fixture();
    try {
      expect(h.target.querySelector('tbody td[colspan]')?.getAttribute('colspan')).toBe('1');
      expect(h.target.textContent).toContain('No transactions');
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('Rows per page uses native segmented options and resets the page with one navigation', async () => {
    for (const size of ['25', '100', '200']) {
      const h = await fixture();
      try {
        const panel = await h.openViewOptions();
        const option = [...panel.querySelectorAll<HTMLButtonElement>('[role="group"][aria-label="Rows per page"] button')]
          .find(button => button.textContent?.trim() === size)!;
        expect(option).toBeDefined();
        option.click(); await h.settle();
        const expected = new URL(h.initialUrl);
        expected.searchParams.set('cpage', '1');
        expected.searchParams.set('per_page', size);
        expected.searchParams.delete('search_by');
        expect(h.navigations).toEqual([expected.href]);
        for (const key of ['delivery_type', 'key', 'status', 'courier', 'month', 'date_from', 'date_to', 'print_status', 'cod']) {
          expect(new URL(h.navigations[0]).searchParams.get(key)).toBe(h.initialUrl.searchParams.get(key));
        }
        await h.finish();
        expect(h.navigations).toHaveLength(1);
      } finally { await h.cleanup(); }
    }
  });

  const transactionRow = (deliveryType: string, paymentUrl: string) => ({
    id: 1, kaOrderId: 'KA-1', wcOrderId: 42, wcOrderUrl: '/order/42', detailUrl: '/detail/KA-1', deliveryType,
    customer: { name: 'Fixture buyer', phone: '' }, courier: { code: 'fixture', service: 'Fixture courier', paymentLabel: 'NON COD' },
    vehicle: 'motorbike', status: { code: 105, label: 'Waiting for pickup', tone: 'info' }, printStatus: 'printed',
    route: { origin: 'Warehouse', destination: 'Destination', addressLines: [] },
    package: { weight: 1000, quantity: 1, actualShipping: 12000, paidShipping: 12000, insurance: 500, codFee: 1500, codValue: 75000, itemPrice: 60000, adminFee: 2500 },
    selection: { disabled: true, canPickup: false, canPrint: false, title: '' },
    actions: { preview: true, paymentUrl, print: true, cancel: false, process: false, track: false, reconcile: false },
    actionData: {}, awb: 'AWB-1', createdAt: 'Jan 02, 2026 08:00',
    pickupAt: 'Jan 03, 2026 09:15', shippedAt: 'Jan 04, 2026 10:30', finishedAt: 'Jan 05, 2026 11:45', products: 'Fixture shirt × 2, Fixture bag × 1',
  });
  test('native settings list all twenty columns in schema order with six hidden defaults', async () => {
    const h = await fixture('express', '', [transactionRow('express', '')]);
    try {
      const headers = [...h.target.querySelectorAll('thead th')].map(cell => cell.textContent?.trim());
      expect(headers.slice(1, -1)).toEqual(defaultHeaders);
      const panel = await h.openViewOptions();
      const settings = [...panel.querySelectorAll<HTMLButtonElement>('button[aria-label]')]
        .map(button => button.getAttribute('aria-label')!)
        .filter(label => /^(Show|Hide) .+ column$/.test(label));
      expect(settings).toEqual(transactionHeaders.map(header => `${hiddenHeaders.includes(header) ? 'Show' : 'Hide'} ${header} column`));
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });
  for (const [header, value] of [
    ['Pickup At', 'Jan 03, 2026 09:15'], ['Shipped At', 'Jan 04, 2026 10:30'],
    ['Finished At', 'Jan 05, 2026 11:45'], ['COD Fee', 'Rp1.500'],
    ['Item Price', 'Rp60.000'], ['Admin Fee', 'Rp2.500'],
  ]) {
    test(`native settings reveal ${header} with its actual transaction value`, async () => {
      const h = await fixture('express', '', [transactionRow('express', '')]);
      try {
        const headers = () => [...h.target.querySelectorAll('thead th')].map(cell => cell.textContent?.trim());
        expect(headers()).not.toContain(header);
        const panel = await h.openViewOptions();
        panel.querySelector<HTMLButtonElement>(`button[aria-label="Show ${header} column"]`)!.click();
        await h.settle();
        expect(headers().slice(1, -1)).toEqual(transactionHeaders.filter(label => defaultHeaders.includes(label) || label === header));
        const cells = [...h.target.querySelectorAll('tbody tr:first-child > td')];
        expect(cells[headers().indexOf(header)].textContent?.replace(/\s/g, ' ')).toBe(value);
        expect(cells[headers().indexOf('Products')].textContent).toBe('Fixture shirt × 2, Fixture bag × 1');
        expect(h.navigations).toEqual([]);
      } finally { await h.cleanup(); }
    });
  }
  test('updateBootstrap refreshes native filters and rows without replacing headers or configured columns', async () => {
    const row = { ...transactionRow('express', ''), selection: { disabled: false, canPickup: true, canPrint: true, title: '' } };
    const h = await fixture('express', '0', [row]);
    try {
      const panel = await h.openViewOptions();
      panel.querySelector<HTMLButtonElement>('button[aria-label="Hide Customer Name column"]')!.click();
      await h.settle();
      h.target.querySelector<HTMLInputElement>('tbody input[type="checkbox"]')!.click();
      await h.settle();
      h.target.querySelector<HTMLButtonElement>('#kj-print-btn')!.click();
      await h.settle();
      expect(h.target.querySelector('[data-dialog-boundary]')).not.toBeNull();
      const table = h.target.querySelector('table');
      const header = h.target.querySelector('thead');
      const headers = [...h.target.querySelectorAll('thead th')];
      const next = structuredClone(h.bootstrap);
      next.filters = { ...next.filters, key: 'replacement', print_status: '1', status: 'processed', courier: 'grab', month: '', date_from: '', date_to: '' };
      next.rows = [{ ...row, kaOrderId: 'KA-NEW', wcOrderId: 99, wcOrderUrl: '/order/99', awb: 'AWB-NEW' }];
      next.pagination = { page: 1, perPage: 25, total: 1, totalPages: 1 };
      h.updateBootstrap(next);
      await h.settle();
      expect(h.target.querySelector('table') === table).toBe(true);
      expect(h.target.querySelector('thead') === header).toBe(true);
      expect([...h.target.querySelectorAll('thead th')].every((cell, index) => cell === headers[index])).toBe(true);
      expect(h.target.querySelector('tbody')?.textContent).toContain('AWB-NEW');
      expect(h.target.querySelector('tbody')?.textContent).not.toContain('AWB-1');
      expect(h.target.querySelector('a[href="/order/99"]')).not.toBeNull();
      expect(h.target.textContent).toContain('replacement');
      expect(h.trigger('Print status').textContent).toContain('Printed');
      expect([...h.target.querySelectorAll('thead th')].map(cell => cell.textContent?.trim())).not.toContain('Customer Name');
      expect(h.target.querySelector('[data-dialog-boundary]')).toBeNull();
      expect(h.target.querySelector<HTMLInputElement>('tbody input[type="checkbox"]')!.checked).toBe(false);
      expect(h.target.querySelector<HTMLButtonElement>('#kj-print-btn')!.disabled).toBe(true);
      expect(h.navigations).toEqual([]);
      await h.tick(7);
      const intervals = [...h.timers.entries()];
      expect(intervals).toHaveLength(1);
      const countdown = h.target.querySelector('button[aria-label="Refresh transactions"]')!.textContent;
      h.updateBootstrap(next);
      await h.settle();
      expect([...h.timers.keys()]).toEqual(intervals.map(([id]) => id));
      expect([...h.timers.values()].every((callback, index) => callback === intervals[index][1])).toBe(true);
      expect(h.target.querySelector('button[aria-label="Refresh transactions"]')!.textContent).toBe(countdown);
      // Mutating the caller's payload must not mutate the mounted workspace.
      next.rows[0].awb = 'MUTATED';
      next.filters.key = 'mutated';
      await h.settle();
      expect(h.target.querySelector('tbody')?.textContent).toContain('AWB-NEW');
      expect(h.target.textContent).not.toContain('MUTATED');
      expect(h.target.textContent).toContain('replacement');
      const options = await h.openViewOptions();
      expect(options.querySelector('button[aria-label="Show Customer Name column"]')).not.toBeNull();
      expect(options.querySelector('[role="group"][aria-label="Rows per page"] [aria-pressed="true"]')?.textContent?.trim()).toBe('25');
    } finally { await h.cleanup(); }
  });
  test('native column settings hide production headers and cells and preserve other schema columns', async () => {
    const row = transactionRow('instant', '');
    row.route.addressLines = ['Street', 'District'];
    const h = await fixture('instant', '', [row]);
    try {
      const headers = () => [...h.target.querySelectorAll('thead th')].map(cell => cell.textContent?.trim());
      const cells = () => [...h.target.querySelectorAll('tbody tr:first-child > td')].map(cell => cell.textContent?.trim());
      const originalHeaders = headers();
      const originalCells = cells();
      const customerIndex = originalHeaders.indexOf('Customer Name');
      expect(originalCells[customerIndex]).toBe('Fixture buyer');
      let panel = await h.openViewOptions();
      panel.querySelector<HTMLButtonElement>('button[aria-label="Hide Customer Name column"]')!.click();
      await h.settle();
      expect(headers()).toEqual(originalHeaders.filter((_, index) => index !== customerIndex));
      expect(cells()).toEqual(originalCells.filter((_, index) => index !== customerIndex));
      panel = await h.openViewOptions();
      expect(panel.querySelector('button[aria-label="Show Customer Name column"]')).not.toBeNull();
      panel.querySelector<HTMLButtonElement>('button[aria-label="Hide Products column"]')!.click();
      await h.settle();
      expect(headers()).not.toContain('Customer Name');
      expect(headers()).not.toContain('Products');
      expect(cells()).not.toContain(row.products);
      expect(cells()[headers().indexOf('Courier')]).toBe('Fixture courier');
      panel = await h.openViewOptions();
      expect(panel.querySelector('button[aria-label="Show Customer Name column"]')).not.toBeNull();
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });
  test('native column settings reorder production headers and cells without navigation', async () => {
    const row = transactionRow('instant', '');
    row.route.addressLines = ['Street', 'District'];
    const h = await fixture('instant', '', [row]);
    try {
      const headers = () => [...h.target.querySelectorAll('thead th')].map(cell => cell.textContent?.trim());
      const cells = () => [...h.target.querySelectorAll('tbody tr:first-child > td')].map(cell => cell.textContent?.trim());
      const originalHeaders = headers();
      const originalCells = cells();
      const customerIndex = originalHeaders.indexOf('Customer Name');
      const phoneIndex = originalHeaders.indexOf('Customer Phone');
      expect(customerIndex).toBeGreaterThan(0);
      expect(originalCells[customerIndex]).toBe('Fixture buyer');
      const panel = await h.openViewOptions();
      // The installed FilterBarViewOptions moves directly with arrow keys;
      // it does not require Space/Enter to start or commit a keyboard drag.
      const handle = panel.querySelector<HTMLButtonElement>('button[aria-label="Reorder Customer Name"]')!;
      handle.focus();
      handle.dispatchEvent(new h.window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true, cancelable: true }));
      await h.settle();
      // Reordering rebuilds the native table and its toolbar; inspect the new table below.
      const reorderedHeaders = [...originalHeaders];
      const reorderedCells = [...originalCells];
      [reorderedHeaders[customerIndex], reorderedHeaders[phoneIndex]] = [reorderedHeaders[phoneIndex], reorderedHeaders[customerIndex]];
      [reorderedCells[customerIndex], reorderedCells[phoneIndex]] = [reorderedCells[phoneIndex], reorderedCells[customerIndex]];
      expect(headers()).toEqual(reorderedHeaders);
      expect(cells()).toEqual(reorderedCells);
      expect(cells()[headers().indexOf('Products')]).toBe(row.products);
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });
  test('native row click delegates to Details once and ignores modified clicks and controls', async () => {
    const h = await fixture('express', '', [transactionRow('express', '')]);
    try {
      const row = h.target.querySelector('tbody tr')!;
      const detail = row.querySelector<HTMLAnchorElement>('a[aria-label="Detail"]')!;
      let clicks = 0;
      detail.addEventListener('click', event => { event.preventDefault(); clicks++; });
      row.dispatchEvent(new h.window.MouseEvent('click', { bubbles: true, button: 0 }));
      await h.settle();
      expect(clicks).toBe(1);
      row.dispatchEvent(new h.window.MouseEvent('click', { bubbles: true, button: 0, ctrlKey: true }));
      row.querySelector<HTMLInputElement>('input[type="checkbox"]')!.click();
      await h.settle();
      expect(clicks).toBe(1);
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });

  test('Regular checkbox identity stays isolated when rows share empty KA order IDs', async () => {
    const first = { ...transactionRow('express', ''), kaOrderId: '', selection: { disabled: false, canPickup: true, canPrint: false, title: '' } };
    const second = { ...first, id: 2, wcOrderId: 43 };
    const h = await fixture('express', '', [first, second]);
    try {
      const boxes = [...h.target.querySelectorAll<HTMLInputElement>('tbody input[type="checkbox"]')];
      boxes[0].click(); await h.settle();
      expect(boxes.map(box => box.checked)).toEqual([true, false]);
      expect(h.target.querySelectorAll('tbody tr.selected')).toHaveLength(1);
      expect(h.target.querySelector('#kj-request-pickup-btn')?.textContent).toContain('1 of 1');
      boxes[0].click(); await h.settle();
      expect(boxes.map(box => box.checked)).toEqual([false, false]);
      expect(h.target.querySelector<HTMLButtonElement>('#kj-request-pickup-btn')?.disabled).toBe(true);
    } finally { await h.cleanup(); }
  });

  test('Regular status icons use canonical keys rather than English labels', async () => {
    const row = transactionRow('express', '');
    row.status = { ...row.status, key: 'request_pickup', label: 'Permintaan penjemputan', tone: 'info' } as typeof row.status;
    const h = await fixture('express', '', [row]);
    try {
      const badge = [...h.target.querySelectorAll('tbody .badge')].find(node => node.textContent?.trim() === row.status.label)!;
      expect(badge.querySelector('svg.lucide-clock')).not.toBeNull();
      expect(badge.getAttribute('data-tone')).toBe('info');
    } finally { await h.cleanup(); }
  });

  test('native selection excludes disabled and wrong-workspace rows and bulk print retains eligible IDs', async () => {
    const eligible = transactionRow('express', '');
    eligible.selection = { disabled: false, canPickup: true, canPrint: true, title: '' };
    const disabled = { ...transactionRow('express', ''), id: 2, kaOrderId: 'KA-2', wcOrderId: 43 };
    const other = { ...transactionRow('instant', ''), id: 3, kaOrderId: 'KA-3', wcOrderId: 44, selection: eligible.selection };
    const h = await fixture('express', '', [eligible, disabled, other]);
    try {
      expect(h.navigations).toEqual([]);
      const inputs = [...h.target.querySelectorAll<HTMLInputElement>('tbody input[type="checkbox"]')];
      expect(inputs.map(input => input.getAttribute('aria-label'))).toEqual(['Select row 1', 'Select row 2', 'Select row 3']);
      expect(inputs[0].disabled).toBe(false);
      for (const input of inputs.slice(1)) {
        expect(input.disabled).toBe(true);
        expect(input.checked).toBe(false);
        input.click(); await h.settle();
        expect(input.disabled).toBe(true);
        expect(input.checked).toBe(false);
      }
      expect(h.target.querySelectorAll('tbody tr.selected')).toHaveLength(0);
      expect(h.target.querySelector<HTMLButtonElement>('#kj-print-btn')!.disabled).toBe(true);
      inputs[0].click(); await h.settle();
      expect(h.target.querySelectorAll('tbody tr.selected')).toHaveLength(1);
      expect(h.navigations).toEqual([]);
      h.target.querySelector<HTMLButtonElement>('#kj-print-btn')!.click(); await h.settle();
      expect(JSON.parse(h.target.querySelector('[data-dialog-boundary]')!.textContent!).orderIds).toEqual(['KA-1']);
    } finally { await h.cleanup(); }
  });

  test('native header selection checks only eligible rows and bulk print receives native selected IDs', async () => {
    const eligible = { ...transactionRow('express', ''), selection: { disabled: false, canPickup: true, canPrint: true, title: '' } };
    const second = { ...eligible, id: 4, kaOrderId: 'KA-4', wcOrderId: 45 };
    const disabled = { ...transactionRow('express', ''), id: 2, kaOrderId: 'KA-2' };
    const other = { ...eligible, id: 3, kaOrderId: 'KA-3', deliveryType: 'instant' };
    const h = await fixture('express', '', [eligible, disabled, other, second]);
    try {
      const header = h.target.querySelector<HTMLInputElement>('thead input[aria-label="Select all rows on this page"]')!;
      expect(header).not.toBeNull();
      header.click(); await h.settle();
      expect(header.checked).toBe(true);
      expect(header.indeterminate).toBe(false);
      const inputs = [...h.target.querySelectorAll<HTMLInputElement>('tbody input[type="checkbox"]')];
      expect(inputs.map(input => input.disabled)).toEqual([false, true, true, false]);
      expect(inputs.map(input => input.checked)).toEqual([true, false, false, true]);
      expect([...h.target.querySelectorAll('tbody tr')].map(row => row.classList.contains('selected'))).toEqual([true, false, false, true]);
      expect(h.target.querySelector('#kj-print-btn')?.textContent).toContain('2');
      expect(h.navigations).toEqual([]);
      h.target.querySelector<HTMLButtonElement>('#kj-print-btn')!.click(); await h.settle();
      expect(JSON.parse(h.target.querySelector('[data-dialog-boundary]')!.textContent!).orderIds).toEqual(['KA-1', 'KA-4']);
    } finally { await h.cleanup(); }
  });

  test('order labels are bold and only cancelled text is struck through and subdued', async () => {
    const cancelled = { ...transactionRow('express', ''), cancelled: true };
    const active = { ...transactionRow('express', ''), id: 2, kaOrderId: 'KA-2', wcOrderId: 43, cancelled: false };
    const h = await fixture('express', '', [cancelled, active]);
    try {
      const rows = [...h.target.querySelectorAll('tbody tr')];
      expect(rows[0].querySelector('a[href="/order/42"]')?.closest('strong')?.classList.contains('line-through')).toBe(true);
      const cancelledText = [...rows[0].querySelectorAll('.line-through.opacity-75')];
      expect(cancelledText.length).toBeGreaterThan(5);
      expect(rows[1].querySelector('strong a')).not.toBeNull();
      expect(rows[1].querySelector('.line-through')).toBeNull();
      expect(rows[0].querySelector('.badge')?.closest('.line-through, .opacity-75')).toBeNull();
      expect(rows[0].querySelector('button')?.closest('.line-through, .opacity-75')).toBeNull();
    } finally { await h.cleanup(); }
  });

  test('flat rows expose distinct fields without courier logos and group all actions without gaps', async () => {
    const row = transactionRow('instant', '/payment');
    row.route.addressLines = ['Street', 'District'];
    row.customer.phone = '082243374043';
    const h = await fixture('instant', '', [row]);
    try {
      const cells = [...h.target.querySelectorAll('tbody tr:first-child > td')];
      const orderLink = h.target.querySelector<HTMLAnchorElement>('tbody a[href="/order/42"]')!;
      const phoneLink = h.target.querySelector<HTMLAnchorElement>('tbody a[href^="tel:"]')!;
      expect(orderLink.getAttribute('data-tone')).toBe('neutral');
      expect(phoneLink.getAttribute('data-tone')).toBe('neutral');
      expect((orderLink.closest('td') as HTMLElement).style.width).toBe('80px');

      const headers = [...h.target.querySelectorAll('thead th')].map((header) => header.textContent?.trim());
      expect(cells.length).toBe(defaultHeaders.length + 2);
      expect(cells[headers.indexOf('Customer Name')].textContent).toBe('Fixture buyer');
      expect(headers).toContain('Order');
      expect(headers).toContain('Payment');
      expect(headers).toContain('Shipment status');
      expect(headers.some(header => /^All\s/.test(header || ''))).toBe(false);
      expect(headers).not.toContain('Expedition & Service');
      expect(cells[headers.indexOf('Courier')].textContent).toBe('Fixture courier');
      expect(cells[headers.indexOf('Products')].textContent).toBe(row.products);
      expect(headers).not.toContain('Origin');
      expect(headers).not.toContain('Address 1');
      expect(headers).not.toContain('Quantity');
      expect(h.target.querySelector('tbody img')).toBeNull();
      expect(h.target.querySelector('tbody [role="group"][aria-label="Actions #42"]')?.getAttribute('data-gap')).toBe('none');
      const header = h.target.querySelector<HTMLElement>('thead th:last-child')!;
      const actions = cells.at(-1) as HTMLElement;
      expect(header.textContent?.trim()).toBe('Actions');
      for (const cell of [header, actions]) {
        expect(cell.classList.contains('pinned')).toBe(true);
        expect(cell.style.getPropertyValue('position')).toBe('sticky');
        expect(cell.style.getPropertyValue('inset-inline-end')).toBe('0px');
      }
      const group = actions.querySelector<HTMLElement>('[role="group"][aria-label="Actions #42"]')!;
      expect(group.hasAttribute('style')).toBe(false);
      expect([...group.children].every(child => child.matches('button.woopify-button, a.woopify-button'))).toBe(true);
      for (const button of group.querySelectorAll('button, a')) {
        expect(button.classList.contains('woopify-button')).toBe(true);
        expect(button.hasAttribute('style')).toBe(false);
      }
      expect(h.target.querySelector('header button[aria-label="Refresh transactions"]')).not.toBeNull();
    } finally { await h.cleanup(); }
  });

  test('Request Pickup and Not Printed use native Woopify badges with decorative icons', async () => {
    const row = {
      ...transactionRow('express', ''),
      status: { code: 'new', label: 'Request Pickup', tone: 'primary' },
      printStatus: 'unprinted',
    };
    const h = await fixture('express', '0', [row]);
    try {
      const transaction = h.target.querySelector('tbody tr')!;
      const badges = [...transaction.querySelectorAll('.badge[data-tone]')];
      for (const [label, tone] of [['Request Pickup', 'primary'], ['Unprinted', 'neutral'], ['NON COD', 'neutral']]) {
        const matches = badges.filter((badge) => badge.querySelector('.badge-content')?.textContent?.trim() === label);
        expect(matches).toHaveLength(1);
        const badge = matches[0];
        expect(badge.getAttribute('data-tone')).toBe(tone);
        expect(badge.getAttribute('data-color')).toBe('base');
        expect(badge.getAttribute('data-size')).toBe('base');
        expect(badge.classList.contains('has-icon')).toBe(true);
        expect(badge.querySelectorAll('.badge-icon [aria-hidden="true"] svg')).toHaveLength(1);
        expect(badge.querySelector('svg path')).not.toBeNull();
        expect(badge.querySelector('[role="img"], [aria-label], title')).toBeNull();
      }
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });
  test('Order issue keeps original invalid phone and excludes pickup selection', async () => {
    const row = { ...transactionRow('express', ''), customer: { name: 'Buyer', phone: '+6285451111000000', phoneInvalid: true }, status: { label: 'Invalid recipient phone', tone: 'warning', issue: 'Correct the recipient phone.' } };
    const h = await fixture('express', '', [row], { status: 'order-issue' });
    try {
      expect(h.target.querySelector('tbody')?.textContent).toContain(row.customer.phone);
      expect(h.target.querySelector('a[href^="tel:"]')).toBeNull();
      expect(h.target.querySelector('table input[type="checkbox"]')).toBeNull();
      expect(h.target.querySelector('tbody')?.textContent).toContain('Order issue');
    } finally { await h.cleanup(); }
  });
  test('eligible Instant Scan to Pay is a grouped row action, never courier content', async () => {
    const paymentUrl = '/wp-admin/admin.php?page=kiriminaja-request-pickup&instant_payment_id=PAY-1&open_payment=1';
    const h = await fixture('instant', '0', [transactionRow('instant', paymentUrl)]); try {
      const row = h.target.querySelector('tbody tr')!;
      expect(h.target.querySelector('[data-slot="empty"]')).toBeNull();
      const payment = row.querySelector<HTMLAnchorElement>('a[aria-label="Scan to Pay"]')!;
      expect(payment.getAttribute('href')).toBe(paymentUrl);
      expect(payment.closest('td')).toBe(row.lastElementChild);
      expect(row.children[2].querySelector('[aria-label="Scan to Pay"]')).toBeNull();
      const group = row.querySelector('[role="group"][aria-label="Actions #42"]')!;
      expect(group.getAttribute('role')).toBe('group');
      expect(group.getAttribute('aria-label')).toBe('Actions #42');
      expect([...group.querySelectorAll('a, button')].map(button => button.getAttribute('aria-label'))).toEqual(['Detail', 'Scan to Pay', 'Print']);
      expect(h.navigations).toEqual([]);
    } finally { await h.cleanup(); }
  });
  test('ineligible Instant and Regular rows never render a Scan to Pay action', async () => {
    for (const [type, url] of [['instant', ''], ['express', '/must-not-render']]) {
      const h = await fixture(type, '0', [transactionRow(type, url)]); try {
        expect(h.target.querySelector('[aria-label="Scan to Pay"]')).toBeNull();
        expect(h.target.querySelector('tbody td [role="group"]')).not.toBeNull();
      } finally { await h.cleanup(); }
    }
  });
  test('tooltip-composed Instant actions keep their click handlers and order identity', async () => {
    for (const [flag, label, mode] of [['reconcile', 'Recheck', 'reconcile'], ['track', 'Live tracking', 'tracking'], ['cancel', 'Cancel Instant', 'cancel'], ['process', 'Process shipment', ''], ['print', 'Print', '']]) {
      const row = transactionRow('instant', ''); row.actions = { ...row.actions, print: false, [flag]: true };
      const h = await fixture('instant', '0', [row]); try {
        h.target.querySelector<HTMLButtonElement>(`tbody td button[aria-label="${label}"]`)!.click(); await h.settle();
        const dialogs = [...h.target.querySelectorAll('[data-dialog-boundary]')].map(node => JSON.parse(node.textContent!));
        expect(dialogs.some(dialog => dialog.orderIds?.[0] === 'KA-1' && (mode ? dialog.mode === mode : dialog.open))).toBe(true);
        expect(h.navigations).toEqual([]);
      } finally { await h.cleanup(); }
    }
  });
  test('tooltip-composed Express actions preserve origin, deficit and cancel handlers', async () => {
    for (const [flag, label, kind] of [['changeOrigin', 'Change origin', 'origin'], ['adjustDeficit', 'Adjust deficit', 'adjust-deficit'], ['adjustDeficit', 'Cancel', 'cancel-deficit'], ['cancel', 'Cancel', 'cancel']]) {
      const row = transactionRow('express', ''); row.actions = { ...row.actions, [flag]: true }; row.actionData = { orderId: 'KA-1' };
      const h = await fixture('express', '0', [row]); try {
        h.target.querySelector<HTMLButtonElement>(`tbody td button[aria-label="${label}"]`)!.click(); await h.settle();
        const dialog = JSON.parse(h.target.querySelector('[data-dialog-boundary]')!.textContent!);
        expect(dialog.action).toEqual({ kind, data: { orderId: 'KA-1' } });
        if (flag === 'adjustDeficit') expect(h.target.querySelector('tbody td button[aria-label="Print"]')).toBeNull();
      } finally { await h.cleanup(); }
    }
  });
  test('tracking always opens the iframe dialog rather than navigating to a stored URL', async () => {
    for (const url of ['https://tracking.example.test/KA-1', 'javascript:alert(1)']) {
      const row = transactionRow('instant', ''); row.actions = { ...row.actions, track: true, liveTrackingUrl: url };
      const h = await fixture('instant', '0', [row]); try {
        const control = h.target.querySelector<HTMLElement>('tbody td [aria-label="Live tracking"]')!;
        expect(control.tagName).toBe('BUTTON'); control.click(); await h.settle();
        expect(JSON.parse(h.target.querySelector('[data-dialog-boundary]')!.textContent!).mode).toBe('tracking');
      } finally { await h.cleanup(); }
    }
  });
  test('Instant native print tokens allow both values and preserve other query state', async () => {
    const h = await fixture(); try {
       expect(h.target.querySelectorAll('select')).toHaveLength(0);
       expect(h.target.querySelector('[role="group"][aria-label="Rows per page"]')).not.toBeNull();
      expect(h.target.querySelector('button[aria-label^="Payment:"]')).not.toBeNull();
      let label = 'Print status';
      for (const [value, expectedValue] of [['1', '0,1'], ['0', '1'], ['all', 'all']]) {
        await h.select(label, value);
        expect(h.navigations.at(-1)).toBe(expectedFilterUrl(h.initialUrl, expectedValue));
        expect(h.target.querySelector('[aria-busy="true"]')).not.toBeNull(); // async onNavigate remains in flight
        await h.finish();
        expect(h.target.querySelector('[aria-busy="true"]')).toBeNull();
        label = 'Print status';
      }
      expect(h.navigations).toHaveLength(3);
    } finally { await h.cleanup(); }
  });

  test('empty-state clear filters wins the native pagination reset and navigates once', async () => {
    const h = await fixture('express');
    try {
      const button = h.target.querySelector<HTMLButtonElement>('.woopify-data-table .empty-visible button')!;
      expect(button).not.toBeNull();
      button.click(); await h.settle();
      expect(h.navigations).toHaveLength(1);
      const url = new URL(h.navigations[0]);
      expect(url.searchParams.get('status')).toBe('all');
      for (const key of ['key', 'courier', 'cod', 'print_status', 'order_number', 'month', 'date_from', 'date_to']) expect(url.searchParams.has(key)).toBe(false);
      expect(url.searchParams.get('cpage')).toBe('1');
    } finally { await h.cleanup(); }
  });

  test('native clear resets tokens and dates once while retaining workspace and page size', async () => {
    const h = await fixture('instant', '1'); try {
      h.target.querySelector<HTMLButtonElement>('button[aria-label="Clear all filters"]')!.click(); await h.settle();
      expect(h.navigations).toHaveLength(1);
      const url = new URL(h.navigations[0]);
      for (const key of ['key', 'courier', 'cod', 'print_status', 'search_by', 'month', 'date_from', 'date_to']) expect(url.searchParams.has(key)).toBe(false);
      expect(url.searchParams.get('status')).toBe('all');
      expect(url.searchParams.get('per_page')).toBe('50');
      expect(url.searchParams.get('delivery_type')).toBe('instant');
      await h.finish(); expect(h.navigations).toHaveLength(1);
    } finally { await h.cleanup(); }
  });

  test('manual and timed refresh retain the current print filter and page without applying draft filters', async () => {
    const h = await fixture('instant', '1', [], advancedValues); try {
      const input = h.target.querySelector('input.woopify-filter-input');
      const expected = new URL(h.initialUrl); expected.searchParams.delete('search_by');
      const refresh = h.target.querySelector<HTMLButtonElement>('button[aria-label="Refresh transactions"]:not([data-command-for])');
      expect(refresh).not.toBeNull(); refresh!.click(); await h.settle();
      expect(h.navigations).toEqual([expected.href]); expect(h.target.querySelector<HTMLButtonElement>('button[aria-label="Refresh transactions"]:not([data-command-for])')!.disabled).toBe(true);
      await h.tick(60); expect(h.navigations).toHaveLength(1); // no duplicate while awaiting navigation
      await h.finish(); expect(h.target.querySelector<HTMLButtonElement>('button[aria-label="Refresh transactions"]:not([data-command-for])')!.disabled).toBe(false);
      await h.tick(59); expect(h.navigations).toHaveLength(1);
      await h.tick(1); expect(h.navigations).toEqual([expected.href, expected.href]);
      await h.finish();
    } finally { await h.cleanup(); }
  });

  test('Express retains its payment selector/COD behavior and the same print filter transitions', async () => {
    const h = await fixture('express'); try {
      expect(h.target.querySelectorAll('select')).toHaveLength(0);
      expect(h.target.querySelector('[role="group"][aria-label="Rows per page"]')).not.toBeNull();
      expect(h.trigger('Payment')).toBeDefined();
      let label = 'Print status';
      for (const [value, expectedValue] of [['1', '0,1'], ['0', '1'], ['all', 'all']]) {
        await h.select(label, value);
        expect(h.navigations.at(-1)).toBe(expectedFilterUrl(h.initialUrl, expectedValue, 'express'));
        await h.finish(); label = 'Print status';
      }
      expect(h.trigger('Payment').disabled).toBe(false);
    } finally { await h.cleanup(); }
  });
});
