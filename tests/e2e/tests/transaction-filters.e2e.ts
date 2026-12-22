import { test } from '@e2e-dev/web';
import { expect } from 'e2e';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../../', import.meta.url));
const filterSelector = '.filter-bar [role="search"]';
const actionSelector = '.woopify-data-table tbody .inline-row-actions';
const modalSelector = 'dialog[open]';
const longPrinted = 'Printed — shipping labels already prepared for the warehouse packing and dispatch team';
const longCourier = 'GoSend — same-day motorcycle delivery with a very long translated courier service label';
const longStatus = 'Awaiting payment confirmation with a very long translated shipment status description';
const fields = ['Shipment status', 'Payment', 'Print status', 'Courier', 'Created at', 'Pickup at', 'Shipped at', 'Finish at', 'AWB', 'KA Order ID', 'Order Number', 'Customer', 'Product'];
const i18n = {
  regularDelivery: 'Regular Delivery', instantDelivery: 'Instant Delivery', orderIssue: 'Order Issue', transactionScope: 'Transaction scope',
  processShipment: 'Process Shipment', requestPickup: 'Request Pickup', print: 'Print Labels', pageOf: 'of', search: 'Search order…',
  allDates: 'All Dates', apply: 'Apply', clear: 'Clear filters', clearFilters: 'Clear filters', allPayment: 'All Payment', cod: 'COD', nonCod: 'Non-COD',
  status: 'All Status', allCouriers: 'All Couriers', allPrints: 'All Prints', printed: longPrinted, unprinted: 'Unprinted',
  searchStatuses: 'Search statuses…', searchCouriers: 'Search couriers…', noFilterOptions: 'No matching options.', selectedFilters: '%s selected',
  items: 'items', order: 'Order / Transaction', expedition: 'Expedition & Service', airwaybill: 'Airwaybill / Order ID', route: 'Shipment Route', packages: 'Packages & Fee', action: 'Action',
  notFound: 'No transactions found.', emptyDescription: 'Transactions for the selected delivery type and date range will appear here.',
  emptyIssueTitle: 'No order issues found.', emptyIssueDescription: 'Orders with shipment issues for the selected date range will appear here.', emptyFilteredDescription: 'Try a different search or adjust the filters above.',
  autoRefresh: 'Auto Refresh Timer', selectAll: 'Select all orders', weight: 'Weight', actualShipping: 'Actual Shipping', shippingCost: 'Shipping', insurance: 'Insurance', codFee: 'COD Fee', itemDiscount: 'Item Discount', shippingDiscount: 'Shipping Discount',
  copyAwb: 'Copy AWB', copyKaOrderId: 'Copy KA Order ID', copied: 'Copied', refreshLabels: { '60': '1 minute', '180': '3 minutes', '300': '5 minutes' },
  scanToPay: 'Scan to Pay', detail: 'Shipment detail', liveTracking: 'Live tracking', instantRecheck: 'Recheck booking', instantCancel: 'Cancel Instant shipment', vehicle: 'Vehicle', vehicleUnavailable: 'Unavailable',
  instantClose: 'Close', instantResult_tracked: 'Tracking available', instantResult_unknown: 'Unknown outcome', instantTrackingDescription: 'Follow the courier tracking page for this shipment.',
  instantTrackingUnavailable: 'The courier has not provided a live tracking link for this shipment yet. Check again later.', instantTrackingEmbedHint: 'If the courier page does not display here, open it in a new tab.',
  instantTrackingPending: 'Tracking was checked recently or is still being checked. Please wait a moment before refreshing.', instantTrackingLoading: 'Loading live tracking…', instantTrackingRefresh: 'Refresh tracking',
  instantTrackingUnavailableTitle: 'Live tracking is not available yet', instantTrackingErrorTitle: 'Live tracking could not be loaded', instantTrackingError: 'Unable to load live tracking. Refresh tracking to try again.', openInNewTab: 'Open in new tab',
};

// Only WordPress/HTTP is synthetic: run the deployed entry, chunks and CSS.
// Every navigation response reflects all server-selected filter parameters.
function html(url: URL): string {
  const params = url.searchParams;
  const bootstrap = {
    toolbar: { rootUrl: '/wp-admin/admin.php?page=kiriminaja-setting', rootLabel: 'KiriminAja', title: 'Transactions', logoUrl: 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg"/%3E' },
    filters: Object.fromEntries(['delivery_type', 'status', 'key', 'courier', 'cod', 'print_status', 'month', 'date_from', 'date_to', 'pickup_from', 'pickup_to', 'shipped_from', 'shipped_to', 'finished_from', 'finished_to', 'awb', 'ka_order_id', 'order_number', 'customer', 'product'].map(key => [key, params.get(key) || (key === 'delivery_type' ? 'instant' : key === 'status' || key === 'month' ? 'all' : '')])),
    deliveryCounts: { regular: 0, instant: 0, issue: 0 },
    statusOptions: [{ value: 'all', label: 'All Status' }, { value: 'unpaid', label: longStatus }, { value: 'new', label: 'New' }, { value: 'order-issue', label: 'Order Issue' }],
    monthOptions: { all: 'All Dates', '2026-05': 'May 2026' }, couriers: [{ value: 'gosend', label: longCourier }, { value: 'grab', label: 'GrabExpress' }],
    shipmentLocations: [], locationsUrl: '/wp-admin/admin.php?page=kiriminaja-setting&tab=locations',
    pagination: { page: Number(params.get('cpage') || 1), totalPages: 1, total: params.get('row_actions') === '1' ? 1 : 0, perPage: Number(params.get('per_page') || 25) },
    rows: params.get('row_actions') === '1' ? [{
      id: 1, kaOrderId: 'KA-1', wcOrderId: 42, wcOrderUrl: '/order/42', detailUrl: '/detail/KA-1', deliveryType: 'instant',
      customer: { name: 'Fixture buyer', phone: '' }, courier: { code: 'fixture', service: 'Fixture courier', paymentLabel: 'NON COD' },
      vehicle: 'motorbike', status: { code: 105, label: 'Waiting for pickup', tone: 'info' }, printStatus: 'printed',
      route: { origin: 'Warehouse', destination: 'Destination', addressLines: [] }, package: { weight: 1000, quantity: 1, actualShipping: 12000, paidShipping: 12000 },
      selection: { disabled: true, canPickup: false, canPrint: false, title: '' },
      actions: { preview: true, paymentUrl: '/wp-admin/admin.php?page=kiriminaja-request-pickup&instant_payment_id=PAY-1&open_payment=1', print: true, cancel: true, process: true, track: true, reconcile: true },
      actionData: {}, awb: 'AWB-1', createdAt: '2026-01-02',
    }] : [],
    bulk: { showPrint: true, printAction: 'kiriof_print', printNonce: 'isolated', printPreviewNonce: 'isolated', ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'isolated', pickupUrl: '/wp-admin/admin.php?page=kiriminaja-request-pickup' }, i18n,
  };
  if (params.get('driver_not_found') === '1' && bootstrap.rows.length) {
    const row = JSON.parse(execFileSync('php', [root + 'tests/fixtures/transaction-instant-ui-runtime.php', JSON.stringify({ delivery_type: 'instant', service: 'gosend', status: 'request_pickup', order_id: 'KA-1', awb: 'AWB-1', instant_status_code: 101, instant_payment_id: 'PAY-1', instant_payment_status: 'paid' })], { encoding: 'utf8' }));
    bootstrap.rows[0].actions.cancel = row.actions.cancel;
  }
  return `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Transactions fixture</title><style>body{margin:0;font-family:Arial,sans-serif;background:#f0f0f1}input,button{font:inherit}</style>${['kiriminaja-kiriof-var.css', 'kiriminaja-kiriof-component.css', 'kiriminaja-admin-workspace.css'].map(name => `<link rel="stylesheet" href="/assets/admin/dist/${name}">`).join('')}</head><body><main class="kiriof-workspace-shell" data-kiriof-transactions-page><div data-kiriof-transactions-root></div><script type="application/json" data-kiriof-transactions-payload>${JSON.stringify(bootstrap).replace(/</g, '\\u003c')}</script></main><script type="module" src="/assets/admin/dist/kiriminaja-admin-workspace.js"></script></body></html>`;
}

async function fixture(browser: any, tracking?: { url: string; blocked?: boolean; failed?: boolean; pending?: boolean }) {
  const requests: URL[] = [], unexpected: string[] = [], trackingCalls: string[] = [];
  await browser.route('**/*', (route: any) => {
    const url = new URL(route.request.url);
    if (url.origin === 'https://fixture.test' && url.pathname === '/wp-admin/admin.php' && url.searchParams.get('page') === 'kiriminaja-transaction' && route.request.method === 'GET') {
      requests.push(url); return route.fulfill({ contentType: 'text/html', body: html(url) });
    }
    if (url.origin === 'https://fixture.test' && /^\/assets\/admin\/dist\/(?:assets\/)?[\w.-]+\.(?:js|css)$/.test(url.pathname)) return route.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(root + url.pathname.slice(1), 'utf8') });
    if (tracking && url.origin === 'https://fixture.test' && url.pathname === '/wp-admin/admin-ajax.php' && route.request.method === 'POST') {
      const body = new URLSearchParams(route.request.postData || '');
      if (body.get('action') !== 'kiriof_instant_tracking' || body.get('data[order_ids]') !== '["KA-1"]') { unexpected.push('Unexpected admin mutation'); return route.fulfill({ status: 409, body: 'Blocked' }); }
      trackingCalls.push(body.get('action')!);
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ status: 200, data: { rows: [{ id: 'KA-1', status: tracking.pending ? 'tracking_pending' : tracking.failed ? 'unknown' : tracking.url ? 'tracked' : 'tracking_unavailable', tracking_url: tracking.url, message: '' }] } }) });
    }
    if (tracking && url.origin === 'https://courier.fixture.test' && url.pathname === '/live') return route.fulfill({ contentType: 'text/html', headers: tracking.blocked ? { 'Content-Security-Policy': "frame-ancestors 'none'" } : {}, body: '<!doctype html><title>Fixture courier tracking</title><script>let parentAccess=false;try{parentAccess=Boolean(parent.document.body)}catch{}parent.postMessage({type:"tracking-fixture",parentAccess},"*")</script>' });
    if (url.pathname !== '/favicon.ico') unexpected.push(`${route.request.method} ${url.href}`);
    return route.fulfill({ status: 409, body: 'No live API or admin actions permitted' });
  });
  return { requests, unexpected, trackingCalls };
}

function path(scope: string, active: boolean) {
  const params = new URLSearchParams({ page: 'kiriminaja-transaction', delivery_type: scope === 'instant' ? 'instant' : 'express', status: scope === 'issue' ? 'order-issue' : active ? 'unpaid' : 'all', per_page: '25', cpage: '3' });
  if (active) { params.set('courier', 'gosend'); params.set('print_status', '1'); params.set('order_number', 'KA-123'); }
  return '/wp-admin/admin.php?' + params;
}

async function geometry(browser: any) {
  const measured = await browser.evaluate(() => {
    const bar = document.querySelector<HTMLElement>('.filter-bar [role="search"]')!;
    const r = bar.getBoundingClientRect();
    return { left: r.left, right: r.right, width: innerWidth, overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      legacy: document.querySelectorAll('.kiriof-transactions-filterrow,[data-slot="select-trigger"]').length,
      input: !!bar.querySelector('input[role="combobox"]') };
  });
  expect(measured.left).toBeGreaterThanOrEqual(0); expect(measured.right).toBeLessThanOrEqual(measured.width);
  expect(measured.overflow).toBeLessThanOrEqual(1); expect(measured.legacy).toBe(0); expect(measured.input).toBe(true);
}

for (const width of [1440, 1100, 390]) {
  test(`Native transaction FilterBar tokens and retained navigation at ${width}px`, async ({ app, browser }) => {
    await browser.setViewport({ width, height: 1000 });
    const state = await fixture(browser);
    for (const scope of ['instant', 'regular', 'issue']) for (const active of [false, true]) {
      await app.open(path(scope, active));
      await expect(browser.locator(filterSelector)).toBeVisible();
      const empty = browser.locator('.woopify-data-table .empty-visible');
      await expect(empty).toContainText(scope === 'issue' && !active ? i18n.emptyIssueTitle : i18n.notFound);
      await expect(empty).toContainText(active ? i18n.emptyFilteredDescription : scope === 'issue' ? i18n.emptyIssueDescription : i18n.emptyDescription);
      await geometry(browser);
      if (active) {
        const before = state.requests.length;
        if (scope === 'regular') await browser.locator('.woopify-data-table .empty-visible button').click();
        else await browser.locator(filterSelector + ' button[aria-label="Clear all filters"]').click();
        await expect.poll(() => state.requests.length).toBe(before + 1);
        const requested = state.requests.at(-1)!;
        expect(requested.searchParams.get('delivery_type')).toBe(scope === 'instant' ? 'instant' : 'express');
        expect(requested.searchParams.get('status')).toBe(scope === 'issue' ? 'order-issue' : 'all');
        for (const key of ['order_number', 'courier', 'print_status']) expect(requested.searchParams.get(key) || '').toBe('');
        expect(requested.searchParams.get('cpage')).toBe('1'); expect(requested.searchParams.get('per_page')).toBe('25');
      }
    }
    await app.open(path('instant', false));
    const input = browser.locator(filterSelector + ' input[role="combobox"]');
    await input.click();
    await expect.poll(() => browser.evaluate(() => Array.from(document.querySelectorAll('[role="listbox"][aria-label="Filters"] [role="option"]')).map(node => node.textContent?.trim()))).toEqual(fields);
    await browser.keyboard.press('Escape');
    await app.open(path('instant', true) + '&awb=AWB-1,AWB-2&customer=Jane+Doe&product=Blue+Shirt&month=2026-05');
    await expect(browser.locator(filterSelector)).toBeVisible();
    // Prove this is an in-place workspace update, not merely equivalent remounted HTML.
    await browser.evaluate(() => { (window as any).__filterInput = document.querySelector('.filter-bar input[role="combobox"]'); });
    await browser.locator('[data-filter-chip]').filter({ hasText: 'Print status' }).click();
    const editor = browser.locator('[role="dialog"][aria-label="Print status filter"]');
    await expect(editor).toBeVisible();
    const before = state.requests.length;
    await browser.locator('[role="dialog"][aria-label="Print status filter"] label').filter({ hasText: i18n.unprinted }).click();
    await expect.poll(() => state.requests.length).toBe(before + 1);
    const requested = state.requests.at(-1)!;
    expect(requested.searchParams.get('print_status')).toBe('1,0');
    for (const [key, value] of Object.entries({ delivery_type: 'instant', status: 'unpaid', courier: 'gosend', order_number: 'KA-123', awb: 'AWB-1,AWB-2', customer: 'Jane Doe', product: 'Blue Shirt', month: '2026-05', per_page: '25', cpage: '1' })) expect(requested.searchParams.get(key)).toBe(value);
    await expect.poll(() => browser.evaluate(() => (window as any).__filterInput === document.querySelector('.filter-bar input[role="combobox"]'))).toBe(true);
    await browser.keyboard.press('Escape'); await geometry(browser);
    expect(state.unexpected).toEqual([]);
  });
}

for (const width of [390, 1440]) {
  test(`Native pinned transaction actions retain connected hit targets at ${width}px`, async ({ app, browser }) => {
    const state = await fixture(browser); await browser.setViewport({ width, height: 1000 });
    await app.open('/wp-admin/admin.php?page=kiriminaja-transaction&delivery_type=instant&row_actions=1');
    await expect(browser.locator(actionSelector + ' a[aria-label="Scan to Pay"]')).toBeVisible();
    const measured = await browser.evaluate(() => {
      const group = document.querySelector<HTMLElement>('.inline-row-actions [role="group"]')!;
      const cell = group.closest('td')!;
      const buttons = Array.from(group.querySelectorAll<HTMLElement>('a,button'));
      return { label: group.getAttribute('aria-label'), pinned: getComputedStyle(cell).position,
        labels: buttons.map(button => button.getAttribute('aria-label')),
        sizes: buttons.map(button => ({ width: button.getBoundingClientRect().width, height: button.getBoundingClientRect().height })),
        gaps: buttons.slice(1).map((button, index) => button.getBoundingClientRect().left - buttons[index].getBoundingClientRect().right),
        headings: Array.from(document.querySelectorAll('table thead:first-of-type th')).map(th => th.textContent?.trim()),
        paymentHref: group.querySelector('a[aria-label="Scan to Pay"]')?.getAttribute('href') };
    });
    expect(measured.label).toBe('Action #42'); expect(measured.pinned).toBe('sticky');
    expect(measured.labels).toEqual(['Shipment detail', 'Scan to Pay', 'Recheck booking', 'Live tracking', 'Cancel Instant shipment', 'Process Shipment', 'Print Labels']);
    for (const size of measured.sizes) { expect(size.width).toBeGreaterThanOrEqual(28); expect(size.height).toBeGreaterThanOrEqual(28); }
    for (const gap of measured.gaps) expect(Math.abs(gap)).toBeLessThanOrEqual(1);
    expect(measured.headings).not.toContain(i18n.expedition); expect(measured.headings).not.toContain(i18n.packages);
    expect(measured.paymentHref).toBe('/wp-admin/admin.php?page=kiriminaja-request-pickup&instant_payment_id=PAY-1&open_payment=1');
    await browser.evaluate(() => document.querySelector<HTMLAnchorElement>('.inline-row-actions a[aria-label="Shipment detail"]')!.focus());
    await browser.keyboard.press('Tab');
    await expect.poll(() => browser.evaluate(() => document.activeElement?.getAttribute('aria-label'))).toBe('Scan to Pay');
    expect(state.requests).toHaveLength(1); expect(state.unexpected).toEqual([]);
  });
}

for (const width of [390, 1440]) for (const mode of ['available', 'unavailable', 'failed', 'pending', 'unsafe', 'blocked'] as const) {
  test(`Native tracking Modal ${mode} at ${width}px`, async ({ app, browser }) => {
    const url = mode === 'unsafe' ? 'javascript:alert(1)' : mode === 'available' || mode === 'blocked' ? 'https://courier.fixture.test/live?token=fixture%2Bmap' : '';
    const tracking = { url, failed: mode === 'failed', pending: mode === 'pending', blocked: mode === 'blocked' };
    const state = await fixture(browser, tracking); await browser.setViewport({ width, height: 900 });
    await app.open('/wp-admin/admin.php?page=kiriminaja-transaction&delivery_type=instant&row_actions=1&driver_not_found=1');
    expect(await browser.evaluate(() => document.querySelectorAll('.inline-row-actions button[aria-label="Cancel Instant shipment"]').length)).toBe(0);
    await browser.evaluate(() => {
      (window as any).__trackingFrameMessages = [];
      window.addEventListener('message', event => {
        const frame = document.querySelector<HTMLIFrameElement>('iframe.kiriof-live-tracking-frame');
        if (event.source === frame?.contentWindow && event.data?.type === 'tracking-fixture') (window as any).__trackingFrameMessages.push({ origin: event.origin, parentAccess: event.data.parentAccess });
      });
    });
    await browser.locator(actionSelector + ' button[aria-label="Live tracking"]').click();
    const modal = browser.locator(modalSelector); await expect(modal).toBeVisible();
    if (mode === 'available' || mode === 'blocked') {
      await expect(browser.locator('iframe.kiriof-live-tracking-frame')).toHaveAttribute('src', url);
      await expect(browser.locator('iframe.kiriof-live-tracking-frame')).toHaveAttribute('sandbox', 'allow-scripts');
      await expect(browser.locator(modalSelector + ' a')).toHaveAttribute('href', url); await expect(browser.locator(modalSelector + ' a')).toHaveAttribute('target', '_blank');
      await expect(browser.locator(modalSelector + ' a')).toHaveAttribute('rel', 'noopener noreferrer');
      await expect(modal).toContainText(i18n.instantTrackingEmbedHint);
      if (mode === 'available') await expect.poll(() => browser.evaluate(() => (window as any).__trackingFrameMessages)).toEqual([{ origin: 'null', parentAccess: false }]);
    } else {
      await expect(modal).toContainText(mode === 'failed' ? i18n.instantTrackingErrorTitle : i18n.instantTrackingUnavailableTitle);
      await expect(browser.locator('dialog[open] [role="alert"], dialog[open] [role="status"]')).toContainText(mode === 'failed' ? i18n.instantTrackingError : mode === 'pending' ? i18n.instantTrackingPending : i18n.instantTrackingUnavailable);
      expect(await browser.evaluate(() => document.querySelectorAll('dialog[open] iframe,dialog[open] a').length)).toBe(0);
    }
    const bounds = await browser.evaluate(() => {
      const modal = document.querySelector<HTMLDialogElement>('dialog[open]')!, r = modal.getBoundingClientRect();
      return { modal: modal.matches(':modal'), inside: r.left >= 0 && r.right <= innerWidth && r.height <= innerHeight, overflow: modal.scrollWidth - modal.clientWidth, url: location.href };
    });
    expect(bounds.modal).toBe(true); expect(bounds.inside).toBe(true); expect(bounds.overflow).toBeLessThanOrEqual(1);
    expect(bounds.url).toContain('page=kiriminaja-transaction'); expect(state.trackingCalls).toHaveLength(1);
    if (mode === 'pending') { tracking.pending = false; tracking.url = 'https://courier.fixture.test/live'; }
    await browser.locator(modalSelector + ' button').filter({ hasText: i18n.instantTrackingRefresh }).click();
    await expect.poll(() => state.trackingCalls.length).toBe(2);
    if (mode === 'pending') await expect(browser.locator('iframe.kiriof-live-tracking-frame')).toHaveAttribute('src', tracking.url);
    await browser.locator(modalSelector + ' button').filter({ hasText: i18n.instantClose }).click();
    await expect(modal).not.toBeVisible(); expect(state.unexpected).toEqual([]);
  });
}
