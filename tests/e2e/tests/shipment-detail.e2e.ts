import { test } from '@e2e-dev/web';
import { expect } from 'e2e';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import type { TransactionDetailBootstrap } from '../../../src/lib/transaction-detail/types';

const root = fileURLToPath(new URL('../../../', import.meta.url));
type Delivery = 'express' | 'instant';
type Scenario = 'simple' | 'discount' | 'missing';
const paymentIdentifier = (delivery: Delivery, scenario: Scenario) => (delivery === 'express' ? 'XID-EXPRESS-10' : 'INSTANT-PERSISTED-10') + (scenario === 'discount' ? '-LONG-SAVED-PAYMENT-REFERENCE'.repeat(6) : '');
const json = (value: unknown) => JSON.stringify(value).replace(/</g, '\\u003c');
function php(name: string, payload: unknown): any {
  return JSON.parse(execFileSync('php', [root + 'tests/fixtures/' + name, JSON.stringify(payload)], { encoding: 'utf8' }));
}

function data(delivery: Delivery, scenario: Scenario) {
  const paymentId = paymentIdentifier(delivery, scenario);
  const row = {
    delivery_type: delivery, service: delivery === 'express' ? 'jne' : 'gosend', service_name: delivery === 'express' ? 'REG' : 'Instant', vehicle: 'motor',
    shipping_cost: 11000, discount_amount: scenario === 'discount' ? 2000 : 0,
    ...(scenario === 'missing' ? {} : delivery === 'express' ? { pickup_number: paymentId } : {
      instant_payment_id: paymentId, instant_payment_status: 'paid', instant_payment_method: 'qris',
    }),
  };
  const fees = scenario === 'missing' ? [] : [{ type: 'instant_admin_fee', total: 1000 }];
  // Real controller/service/PHP template output with native Woo fee collection.
  const metabox = php('order-metabox-shipping-runtime.php', {
    row, wc_order: { subtotal: 20000, total: 32000, shipping: scenario === 'discount' ? 9000 : 11000, fees,
      needs_payment: false, meta: { _kiriof_instant_admin_fee: 9000 } },
    ...(delivery === 'express' && scenario !== 'missing' ? { carrier_payment: { pickup_number: paymentId, status: 'paid', method: 'qris' } } : {}),
  }) as { html: string; payment_lookup: string[] };
  // Production view-model fixture hardcodes different Woo totals and has no
  // Express PaymentRepository. Overrides below are rendering-boundary evidence,
  // not a claim that this fixture calculated the scenario totals/payment lookup.
  const bootstrap = php('shipment-detail-amounts-runtime.php', {
    mode: 'detail', ...row, wc_order: { paid: true, fees, meta: { _kiriof_instant_admin_fee: 9000 } },
  }) as TransactionDetailBootstrap;
  expect(bootstrap.transaction.shipment.costs.adminFee).toBe(scenario === 'missing' ? 0 : 1000);
  expect(metabox.payment_lookup).toEqual(delivery === 'express' && scenario !== 'missing' ? [paymentId] : []);
  const payment = ['Payment method', 'Payment status', 'Payment ID'].map(label => {
    const match = metabox.html.match(new RegExp(`<td>${label}</td>\\s*<td>(.*?)</td>`, 's'));
    if (!match) throw new Error('Missing real PHP payment row: ' + label);
    return match[1].trim() === '—' ? '' : match[1].trim();
  });
  bootstrap.toolbar.logoUrl = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg"/%3E';
  bootstrap.map = { enabled: delivery === 'instant', tiles: 'https://fixture.test/tiles/{z}/{x}/{y}.svg', attribution: 'Fixture tiles' };
  if (delivery === 'instant') bootstrap.transaction.shipment.routeMap = {
    origin: { latitude: -6.2, longitude: 106.8 }, destination: { latitude: -6.22, longitude: 106.84 }, points: [], mode: 'illustration',
  };
  bootstrap.transaction.supportsLiveTracking = false;
  bootstrap.transaction.shipment.printUrl = '';
  bootstrap.transaction.shipment.paymentMethod = payment[0];
  bootstrap.transaction.shipment.paymentStatus = payment[1];
  bootstrap.transaction.shipment.paymentId = payment[2];
  bootstrap.transaction.shipment.buyerPaymentStatus = 'Paid';
  bootstrap.transaction.shipment.costs = {
    subtotal: 20000, orderTotal: 32000, totalShipping: 11000, actualShipping: 11000,
    shipping: scenario === 'discount' ? 9000 : 11000, shippingDiscount: scenario === 'discount' ? 2000 : 0,
    insurance: 0, codFee: 0, itemDiscount: 0, total: 12000,
    ...(scenario === 'missing' ? {} : { adminFee: bootstrap.transaction.shipment.costs.adminFee }),
  };
  bootstrap.transaction.recipient.phone = '08123456789';
  bootstrap.transaction.actions.changeOrigin = false;
  return { bootstrap, metabox };
}
const cssNames = ['kiriminaja-kiriof-var.css', 'kiriminaja-kiriof-component.css', 'kiriminaja-admin-workspace.css'];
const metaboxStyles = readFileSync(root + 'templates/order/metabox-shipping.php', 'utf8').match(/<style>([\s\S]*?)<\/style>/)![1];
function html(delivery: Delivery, scenario: Scenario, screen: 'detail' | 'metabox') {
  const { bootstrap, metabox } = data(delivery, scenario);
  const content = screen === 'detail'
    ? `<div class="wrap kj-wrap kiriof-workspace-shell" data-kiriof-transaction-detail-page><div data-kiriof-transaction-detail-root aria-busy="true"></div><script type="application/json" data-kiriof-transaction-detail-payload>${json(bootstrap)}</script></div>`
    : `<div class="wrap"><div id="kiriminaja-shipping-info"><div data-kiriof-order-metabox-root></div><script type="application/json" data-kiriof-order-metabox-payload>${json({ html: metabox.html })}</script></div></div>`;
  return `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#f0f0f1;font:14px Arial,sans-serif}.wrap{margin:20px}input,button{font:inherit}</style>${screen === 'detail' && delivery === 'instant' ? '<link rel="stylesheet" href="/assets/lib/leaflet/leaflet.css"><script src="/assets/lib/leaflet/leaflet.js"></script>' : ''}${cssNames.map(name => `<link rel="stylesheet" href="/assets/admin/dist/${name}">`).join('')}<style>${metaboxStyles}</style></head><body>${content}<script type="module" src="/assets/admin/dist/kiriminaja-${screen === 'detail' ? 'admin-workspace' : 'order-metabox'}.js"></script></body></html>`;
}
async function fixture(browser: any) {
  const unexpected: string[] = [];
  await browser.route('**/*', (route: any) => {
    const url = new URL(route.request.url);
    if (url.origin === 'https://fixture.test' && route.request.method === 'GET') {
      const delivery = url.searchParams.get('delivery_type'), scenario = url.searchParams.get('scenario');
      const screen = url.pathname === '/wp-admin/admin.php' && url.searchParams.get('page') === 'kiriminaja-transaction-detail' && url.searchParams.get('id') === '10' ? 'detail'
        : url.pathname === '/wp-admin/post.php' && url.searchParams.get('post') === '10' && url.searchParams.get('action') === 'edit' ? 'metabox' : null;
      if (screen && (delivery === 'express' || delivery === 'instant') && ['simple', 'discount', 'missing'].includes(scenario || '')) return route.fulfill({ contentType: 'text/html', body: html(delivery, scenario as Scenario, screen) });
      if (/^\/tiles\/\d+\/\d+\/\d+\.svg$/.test(url.pathname)) return route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><rect width="256" height="256" fill="#e5e7eb"/></svg>' });
      if (/^\/assets\/(?:lib\/leaflet\/leaflet|admin\/dist\/(?:assets\/)?[\w.-]+)\.(?:js|css)$/.test(url.pathname)) return route.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(root + url.pathname.slice(1), 'utf8') });
      if (/^\/assets\/buyer\/img\/couriers\/(?:jne|gosend)\.png$/.test(url.pathname)) return route.fulfill({ contentType: 'image/png', path: root + url.pathname.slice(1) });
    }
    if (url.pathname !== '/favicon.ico') unexpected.push(`${route.request.method} ${url.href}`);
    return route.fulfill({ status: 409, body: 'No live API or admin actions permitted' });
  });
  return unexpected;
}

// Resolve native Section via its own heading, not removed card/data-slot hooks.
async function shipmentRows(browser: any, detail: boolean): Promise<string[][]> {
  return browser.evaluate((detail: boolean) => {
    const section = Array.from(document.querySelectorAll('section')).find(section => section.querySelector(':scope > header h2')?.textContent?.trim() === 'Shipment');
    if (detail && !section) return [];
    const container = detail ? section! : document.querySelector('#kiriminaja-shipping-info');
    return Array.from(container?.querySelectorAll(detail ? 'dl > div' : 'tbody > tr') ?? []).map(row => Array.from(row.querySelectorAll(detail ? 'dt,dd' : 'td')).map(cell => cell.textContent?.trim() || ''));
  }, detail);
}

for (const width of [1440, 390]) for (const delivery of ['express', 'instant'] as const) {
  test(`Shipment native Section and PHP financial parity: ${delivery} at ${width}px`, async ({ app, browser }) => {
    await browser.setViewport({ width, height: 1000 });
    const unexpected = await fixture(browser);
    for (const scenario of ['simple', 'discount', 'missing'] as const) {
      const snapshots: string[][][] = [];
      for (const screen of ['metabox', 'detail'] as const) {
        const query = `delivery_type=${delivery}&scenario=${scenario}`;
        await app.open(screen === 'detail' ? `/wp-admin/admin.php?page=kiriminaja-transaction-detail&id=10&${query}` : `/wp-admin/post.php?post=10&action=edit&${query}`);
        await expect.poll(async () => (await shipmentRows(browser, screen === 'detail')).find(([label]) => label === 'Total')?.[1]).toBe('Rp32.000');
        const values = await shipmentRows(browser, screen === 'detail');
        const labels = values.map(([label]) => label);
        const get = (label: string) => values.filter(([name]) => name === label);
        expect(get('Shipping')).toHaveLength(1);
        if (screen === 'metabox' && scenario === 'discount') {
          expect(get('Shipping')[0][1]).toContain('Rp11.000'); expect(get('Discounted Shipping')).toEqual([['Discounted Shipping', 'Rp9.000']]);
        } else expect(get('Shipping')).toEqual([['Shipping', scenario === 'discount' ? 'Rp9.000' : 'Rp11.000']]);
        expect(get('Total')).toEqual([['Total', 'Rp32.000']]);
        expect(get('Admin Fee')).toEqual(scenario === 'missing' ? [] : [['Admin Fee', 'Rp1.000']]);
        if (scenario === 'discount') {
          expect(get('Total Shipping')).toHaveLength(1);
          if (screen === 'detail') expect(get('Actual Shipping')).toEqual([['Actual Shipping', 'Rp11.000']]);
          expect(values.some(([label, value]) => label.startsWith('Shipping Discount') && value.includes('2.000'))).toBe(true);
        } else { expect(labels).not.toContain('Actual Shipping'); expect(labels).not.toContain('Total Shipping'); }
        if (scenario !== 'missing') { expect(labels.indexOf('Admin Fee')).toBeGreaterThan(labels.indexOf('Shipping')); expect(labels.indexOf('Admin Fee')).toBeLessThan(labels.indexOf('Total')); }
        // Only financial rows are shared now: native detail places carrier payment
        // ID in the Detail header and payment status in the Shipment accessory.
        snapshots.push(values.filter(([label]) => ['Shipping', 'Admin Fee', 'Total'].includes(label)).map(([label, value]) => [label, screen === 'metabox' && scenario === 'discount' && label === 'Shipping' ? get('Discounted Shipping')[0][1] : value]));
        if (screen === 'metabox') {
          expect(get('Payment ID')).toEqual([['Payment ID', scenario === 'missing' ? '—' : paymentIdentifier(delivery, scenario)]]);
          expect(get('Payment method')).toEqual([['Payment method', scenario === 'missing' ? '—' : 'qris']]);
          expect(get('Payment status')).toEqual([['Payment status', scenario === 'missing' ? '—' : 'paid']]);
          expect(get('Buyer Payment Status')).toEqual([['Buyer Payment Status', 'Paid']]);
        } else {
          const measured = await browser.evaluate(() => {
            const section = (title: string) => Array.from(document.querySelectorAll<HTMLElement>('section')).find(section => section.querySelector(':scope > header h2')?.textContent?.trim() === title)!;
            const shipment = section('Shipment'), recipient = section('Recipient'), sender = section('Sender');
            const detail = Array.from(document.querySelectorAll('section')).find(section => section.querySelector(':scope > header h2')?.textContent?.trim().startsWith('Detail:'))!;
            const rect = shipment.getBoundingClientRect();
            const contact = recipient.querySelector<HTMLAnchorElement>('a[href^="tel:"]')!;
            return { labelled: shipment.getAttribute('aria-labelledby') === shipment.querySelector('h2')?.id,
              header: shipment.querySelector(':scope > header')?.textContent || '', detailHeader: detail.querySelector(':scope > header')?.textContent || '',
              left: rect.left, right: rect.right, width: innerWidth, overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
              contact: { text: contact?.textContent?.trim(), href: contact?.getAttribute('href'), height: contact?.getBoundingClientRect().height },
              senderContact: sender.querySelectorAll('a[href^="tel:"]').length,
              loaded: Array.from(shipment.querySelectorAll<HTMLImageElement>('img')).every(image => image.complete && image.naturalWidth > 0) };
          });
          expect(measured.labelled).toBe(true); expect(measured.left).toBeGreaterThanOrEqual(0); expect(measured.right).toBeLessThanOrEqual(width);
          expect(measured.overflow).toBeLessThanOrEqual(1); expect(measured.loaded).toBe(true);
          expect(measured.contact.text).toBe('Contact Recipient'); expect(measured.contact.href).toBe('tel:08123456789'); expect(measured.contact.height).toBeGreaterThanOrEqual(28);
          expect(measured.senderContact).toBe(0);
          expect(measured.detailHeader).toContain(scenario === 'missing' ? 'Payment ID: —' : paymentIdentifier(delivery, scenario));
          if (delivery === 'instant') { expect(measured.header).toContain('Motor'); expect(labels).not.toContain('Vehicle'); expect(measured.header).not.toContain('COD'); }
          else if (scenario !== 'missing') expect(measured.header).toContain('paid');
          // Map behavior belongs to courier/maps tests. Here ensure real bundled
          // Leaflet still mounts inside the detail surface with intercepted tiles.
          if (delivery === 'instant') await expect(browser.locator('.leaflet-container')).toBeVisible();
          if (scenario === 'discount') await app.screenshot(`native-shipment-${delivery}-${width}`);
        }
      }
      expect(snapshots[0]).toEqual(snapshots[1]);
    }
    expect(unexpected).toEqual([]);
  });
}
