import { test } from '@e2e-dev/web';
import { expect } from 'e2e';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import type { SettingsBootstrap } from '../../../src/lib/settings/types';

const root = fileURLToPath(new URL('../../../', import.meta.url));
const settingsUrl = '/wp-admin/admin.php?page=kiriminaja-setting';
const detailUrl = '/wp-admin/admin.php?page=kiriminaja-transaction-detail&id=1';
const listUrl = '/wp-admin/admin.php?page=kiriminaja-transaction';
const json = (value: unknown) => JSON.stringify(value).replace(/</g, '\\u003c');
const toolbar = (title: string) => ({ title, rootLabel: 'KiriminAja', rootUrl: settingsUrl, logoUrl: 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg"/%3E' });
const settings: SettingsBootstrap = {
  view: 'root', mode: 'configured', toolbar: toolbar('Settings'), helpUrl: 'https://fixture.test/help',
  toggles: { insurance: true, cod: false },
  groups: [
    { label: 'General', items: [
      { key: 'account', label: 'Account', description: 'Manage your connected KiriminAja account.', icon: 'account', href: settingsUrl + '&section=account', status: 'Connected', statusTone: 'ready' },
      { key: 'tracking', label: 'Tracking', description: 'Manage shipment tracking pages.', icon: 'tracking', href: settingsUrl + '&section=tracking' },
    ] },
    { label: 'Shipping', items: [
      { key: 'couriers', label: 'Couriers', description: 'Choose couriers and services.', icon: 'courier', href: settingsUrl + '&section=couriers' },
      { key: 'insurance', label: 'Shipping insurance', description: 'Protect domestic shipments.', icon: 'insurance', toggle: 'insurance' },
      { key: 'cod', label: 'Cash on delivery', description: 'Enable COD payments.', icon: 'cod', toggle: 'cod' },
      { key: 'locations', label: 'Shipment locations', description: 'Manage pickup origins.', icon: 'location', href: settingsUrl + '&tab=locations' },
    ] },
    { label: 'Advanced', items: [{ key: 'technical', label: 'Technical', description: 'Cache, logs and callbacks.', icon: 'technical', href: settingsUrl + '&section=technical' }] },
  ],
  i18n: { setupKey: 'Setup key', setupKeyPlaceholder: 'Enter setup key', connect: 'Connect', connecting: 'Connecting', howToConnect: 'How to connect', enterSetupKey: 'Enter a setup key', connectionFailed: 'Connection failed', saveFailed: 'Save failed' },
};

// Production PHP view models, not dummy components. No WordPress or API is started.
function php(payload: unknown) {
  return JSON.parse(execFileSync('php', [root + 'tests/fixtures/shipment-detail-amounts-runtime.php', JSON.stringify(payload)], { encoding: 'utf8' }));
}
const shipment = { delivery_type: 'express', service: 'jne', service_name: 'REG', shipping_cost: 12000, wc_order: { paid: true } };
const detail = php({ ...shipment, mode: 'detail' });
detail.toolbar = toolbar('Shipment detail');
detail.map = { enabled: false };
detail.transaction.supportsLiveTracking = false;
const row = php(shipment);
row.detailUrl = detailUrl;
const list = {
  toolbar: toolbar('Transactions'), filters: { ...Object.fromEntries(['key', 'courier', 'cod', 'print_status', 'date_from', 'date_to', 'pickup_from', 'pickup_to', 'shipped_from', 'shipped_to', 'finished_from', 'finished_to', 'awb', 'ka_order_id', 'order_number', 'customer', 'product'].map(key => [key, ''])), delivery_type: 'express', status: 'all', month: 'all' },
  deliveryCounts: { regular: 1, instant: 0, issue: 0 }, statusOptions: [{ value: 'all', label: 'All Status' }],
  monthOptions: { all: 'All Dates' }, couriers: [], shipmentLocations: [], locationsUrl: settingsUrl + '&tab=locations',
  pagination: { page: 1, totalPages: 1, total: 1, perPage: 25 }, rows: [row],
  bulk: { showPrint: false, printAction: 'kiriof_print', printNonce: 'fixture', printPreviewNonce: 'fixture', ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'fixture', pickupUrl: '/wp-admin/admin.php?page=kiriminaja-request-pickup' },
  i18n: { regularDelivery: 'Regular Delivery', instantDelivery: 'Instant Delivery', orderIssue: 'Order Issue', transactionScope: 'Transaction scope', allDates: 'All Dates', allPayment: 'All Payment', allCouriers: 'All Couriers', allPrints: 'All Prints', status: 'All Status', search: 'Search order…', items: 'items', order: 'Order / Transaction', action: 'Action', detail: 'Shipment detail', autoRefresh: 'Auto Refresh Timer', refreshLabels: { '60': '1 minute', '180': '3 minutes', '300': '5 minutes' } },
};

function html(page: string) {
  const route = page === 'kiriminaja-setting' ? 'settings' : page === 'kiriminaja-transaction-detail' ? 'transaction-detail' : 'transactions';
  const payload = route === 'settings' ? settings : route === 'transaction-detail' ? detail : list;
  return `<!doctype html><html><head><meta charset="utf-8"><title>${payload.toolbar.title}</title>
  <script>const nativeError=console.error;console.error=(...args)=>{sessionStorage.setItem('navigationError',args.map(arg=>arg?.stack||String(arg)).join(' '));nativeError(...args)};window.__navigationErrors=[];window.addEventListener('error',e=>window.__navigationErrors.push(e.message));window.addEventListener('unhandledrejection',e=>window.__navigationErrors.push(String(e.reason)));</script>
  ${['kiriminaja-kiriof-var.css', 'kiriminaja-kiriof-component.css', 'kiriminaja-admin-workspace.css'].map(name => `<link rel="stylesheet" href="/assets/admin/dist/${name}">`).join('')}
  </head><body class="wp-admin"><div id="wpwrap"><div id="adminmenumain"><ul id="adminmenu"><li id="toplevel_page_kiriminaja-setting"><ul class="wp-submenu"><li${route === 'settings' ? ' class="current"' : ''}><a id="sidebar-settings" href="${settingsUrl}">Settings</a></li></ul></li></ul></div>
  <div id="wpcontent"><div id="wpbody"><div id="wpbody-content"><div class="wrap kj-wrap kiriof-workspace-shell" data-kiriof-${route}-page><div data-kiriof-${route}-root aria-busy="true"></div><script type="application/json" data-kiriof-${route}-payload>${json(payload)}</script></div></div></div></div></div>
  <script>window.ajaxurl='/wp-admin/admin-ajax.php';window.kiriofSettings={nonce:'fixture'};</script><script type="module" src="/assets/admin/dist/kiriminaja-admin-workspace.js"></script></body></html>`;
}

for (const origin of ['transactions', 'transaction-detail']) for (const link of ['sidebar', 'breadcrumb']) {
  test(`${origin} -> Settings via ${link} retains document and AppRoot`, async ({ app, browser }) => {
    const requests: { page: string; destination: string; workspace: string }[] = [];
    const unexpected: string[] = [];
    const errors: string[] = [];
    await browser.route('**/*', (route: any) => {
      const url = new URL(route.request.url);
      if (url.origin === 'https://fixture.test' && url.pathname === '/wp-admin/admin.php') {
        const headers = route.request.headers;
        requests.push({ page: url.searchParams.get('page') || '', destination: headers['x-kiriminaja-workspace'] === 'admin' ? 'fetch' : 'document', workspace: headers['x-kiriminaja-workspace'] || '' });
        return route.fulfill({ contentType: 'text/html', body: html(url.searchParams.get('page') || '') });
      }
      if (url.origin === 'https://fixture.test' && /^\/assets\/admin\/dist\/(?:assets\/)?[\w.-]+\.(?:js|css)$/.test(url.pathname)) return route.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(root + url.pathname.slice(1), 'utf8') });
      if (url.origin === 'https://fixture.test' && url.pathname.startsWith('/assets/buyer/img/couriers/')) return route.fulfill({ contentType: 'image/png', path: root + url.pathname.slice(1) });
      if (url.pathname !== '/favicon.ico') unexpected.push(url.href);
      return route.fulfill({ status: 409, body: 'No live requests permitted' });
    });
    await app.open(origin === 'transactions' ? listUrl : detailUrl);
    await expect(browser.locator(`[data-kiriof-${origin}-root].is-mounted`)).toBeVisible();
    await expect(browser.locator('.woopify-app-root')).toBeVisible();
    await browser.evaluate(() => {
      const state = window as any;
      state.__navigationDocument = document;
      state.__navigationRoot = document.querySelector('.woopify-app-root');
      state.__navigationHost = document.querySelector('.is-mounted');
    });
    const initialErrors = await browser.evaluate(() => (window as any).__navigationErrors);
    errors.push(...initialErrors);
    await browser.locator(link === 'sidebar' ? '#sidebar-settings' : '.woopify-app-root nav[aria-label="Breadcrumbs"] a').click();
    await expect(browser.locator('[data-kiriof-settings-root].is-mounted')).toBeVisible();
    await expect(browser.locator('[data-kiriof-settings-root]')).toContainText('Shipping insurance');
    const result = await browser.evaluate(() => {
      const state = window as any;
      return { document: state.__navigationDocument === document, appRoot: state.__navigationRoot === document.querySelector('.woopify-app-root'), host: state.__navigationHost === document.querySelector('[data-kiriof-settings-root]'), errors: state.__navigationErrors, navigationError: sessionStorage.getItem('navigationError'), url: location.href };
    });
    errors.push(...result.errors);
    expect(result.navigationError).toBe(null);
    expect(errors).toEqual([]);
    expect(unexpected).toEqual([]);
    expect(requests).toEqual([
      { page: origin === 'transactions' ? 'kiriminaja-transaction' : 'kiriminaja-transaction-detail', destination: 'document', workspace: '' },
      { page: 'kiriminaja-setting', destination: 'fetch', workspace: 'admin' },
    ]);
    expect(result.document).toBe(true);
    expect(result.appRoot).toBe(true);
    expect(result.host).toBe(true);
    expect(result.url).toBe('https://fixture.test' + settingsUrl);
  });
}

// Chunk styles as Enqueue::enqueue_workspace_chunk_styles() prints them for the settings page.
function settingsChunkStyles(): string[] {
  const manifest = JSON.parse(readFileSync(root + 'assets/admin/dist/workspace-manifest.json', 'utf8'));
  const styles = new Set<string>();
  const seen = new Set<string>();
  const visit = (key: string) => {
    if (seen.has(key)) return;
    seen.add(key);
    for (const file of manifest[key].css ?? []) if (file.startsWith('assets/')) styles.add(file);
    (manifest[key].imports ?? []).forEach(visit);
  };
  visit('src/entries/admin-workspace.ts');
  visit('src/lib/SettingsRoot.svelte');
  return [...styles];
}

for (const failure of ['never', 'once', 'always'] as const) for (const how of ['404', 'dropped'] as const) {
  test(`a linked route style that fails ${failure} (${how}) ${{ never: 'is requested once', once: 'is requested again before mounting', always: 'shows Retry, not an unstyled page' }[failure]}`, async ({ app, browser }) => {
    const styles = settingsChunkStyles();
    expect(styles.length).toBeGreaterThan(0);
    const attempts: Record<string, number> = {};
    await browser.route('**/*', (route: any) => {
      const url = new URL(route.request.url);
      if (url.pathname === '/wp-admin/admin.php') {
        const links = styles.map(file => `<link crossorigin rel="stylesheet" id="kiriof-workspace-chunk-${file.slice(7, -4)}-css" href="/assets/admin/dist/${file}">`).join('');
        return route.fulfill({ contentType: 'text/html', body: html('kiriminaja-setting').replace('</head>', links + '</head>') });
      }
      const chunk = styles.find(file => url.pathname.endsWith(file));
      if (chunk) {
        attempts[chunk] = (attempts[chunk] ?? 0) + 1;
        if (failure === 'always' || (failure === 'once' && attempts[chunk] === 1)) return how === '404' ? route.fulfill({ status: 404, contentType: 'text/html', body: 'Not found' }) : route.abort();
      }
      if (/^\/assets\/admin\/dist\/(?:assets\/)?[\w.-]+\.(?:js|css)$/.test(url.pathname)) return route.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(root + url.pathname.slice(1), 'utf8') });
      return route.fulfill({ status: 409, body: 'No live requests permitted' });
    });
    await app.open(settingsUrl);
    if (failure !== 'always') {
      await expect(browser.locator('[data-kiriof-settings-root].is-mounted')).toBeVisible();
      expect(await browser.evaluate(() => Array.from(document.querySelectorAll<HTMLLinkElement>('link[id^="kiriof-workspace-chunk-"]')).every(link => link.sheet!.cssRules.length > 0))).toBe(true);
    } else {
      await expect(browser.locator('[data-kiriof-settings-page] button')).toHaveText('Retry');
      expect(await browser.evaluate(() => document.querySelector('.is-mounted') === null)).toBe(true);
    }
    expect(attempts).toEqual(Object.fromEntries(styles.map(file => [file, failure === 'never' ? 1 : 2])));
  });
}
