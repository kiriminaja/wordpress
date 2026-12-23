import { test } from '@e2e-dev/web';
import { expect } from 'e2e';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import type { HomeBootstrap } from '../../../src/lib/home/types';

const root = fileURLToPath(new URL('../../../', import.meta.url));
const homeUrl = '/wp-admin/admin.php?page=kiriminaja-home';
const json = (value: unknown) => JSON.stringify(value).replace(/</g, '\\u003c');
const pixel = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg"/%3E';

const bootstrap: HomeBootstrap = {
  toolbar: { title: 'Home', rootLabel: 'Home', rootUrl: homeUrl, logoUrl: pixel },
  credit: { topUpUrl: 'https://fixture.test/credit/top-up', historyUrl: 'https://fixture.test/credit' },
  stats: {
    overview: { total: 204, onDelivery: 6, delivered: 7, returned: 1, problem: 1 },
    products: [{ id: 1, name: 'Baju Bagus', sku: 'bagus-01', image: pixel, sold: 132 }],
    couriers: Array.from({ length: 8 }, (_, index) => ({
      code: index ? `courier-${index}` : 'spx', name: index ? `Courier ${index}` : 'SPX', shipped: 5, delivered: 3, returned: index === 1 ? 1 : 0,
    })),
  },
  ajax: { url: '/wp-admin/admin-ajax.php', nonce: 'fixture' },
  // Production strings; no WordPress is started.
  i18n: JSON.parse(execFileSync('php', [root + 'tests/fixtures/home-bootstrap-runtime.php'], { encoding: 'utf8' })),
};

const html = `<!doctype html><html><head><meta charset="utf-8"><title>Home</title>
${['kiriminaja-kiriof-var.css', 'kiriminaja-kiriof-component.css', 'kiriminaja-admin-workspace.css'].map(name => `<link rel="stylesheet" href="/assets/admin/dist/${name}">`).join('')}
</head><body class="wp-admin"><div class="wrap kj-wrap kiriof-workspace-shell" data-kiriof-home-page><div data-kiriof-home-root aria-busy="true"></div><script type="application/json" data-kiriof-home-payload>${json(bootstrap)}</script></div>
<script type="module" src="/assets/admin/dist/kiriminaja-admin-workspace.js"></script></body></html>`;

async function serve(browser: any, ajax: (body: URLSearchParams) => unknown) {
  const requests: Record<string, string>[] = [];
  await browser.route('**/*', (route: any) => {
    const url = new URL(route.request.url);
    if (url.pathname === '/wp-admin/admin.php') return route.fulfill({ contentType: 'text/html', body: html });
    if (url.pathname === '/wp-admin/admin-ajax.php') {
      const body = new URLSearchParams(route.request.postData ?? '');
      requests.push(Object.fromEntries(body));
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(ajax(body)) });
    }
    if (/^\/assets\/admin\/dist\/(?:assets\/)?[\w.-]+\.(?:js|css)$/.test(url.pathname)) return route.fulfill({ contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(root + url.pathname.slice(1), 'utf8') });
    if (url.pathname.startsWith('/assets/buyer/img/couriers/')) return route.fulfill({ contentType: 'image/png', path: root + url.pathname.slice(1) });
    return route.fulfill({ status: 409, body: 'No live requests permitted' });
  });
  return requests;
}

const balance = { success: true, data: { status: 200, data: { balance: 2084429 } } };
// As large as real feed artwork, which must not stretch the card row.
const artwork = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" width="1440" height="810"/%3E';
const announcement = (id: number, title: string) => ({ id, title, description: `<p>Body of ${title}</p>`, image: artwork, link: 'https://fixture.test/reference', category: '1', date: '15 Dec 2026, 23:47' });
const about = (page = 1) => ({ success: true, data: { items: [announcement(page, page === 1 ? 'Latest announcement' : 'Older announcement')], page, totalPages: 2 } });
const respond = (body: URLSearchParams) => body.get('action') === 'kiriof_home_about' ? about(Number(body.get('page'))) : balance;

test('Home shows credit, logistics, sold items and courier pages', async ({ app, browser }) => {
  const requests = await serve(browser, respond);
  await app.open(homeUrl);
  const page = browser.locator('[data-kiriof-home-root].is-mounted');
  await expect(page).toBeVisible();
  for (const text of ['KA Credit', '2.084.429', 'Top Up Credit', 'Logistic Overview', '204', 'Sold Items', 'Baju Bagus', '132', 'Courier Performance', 'SPX', '60%', '20%']) {
    await expect(page).toContainText(text);
  }
  await expect(page).toContainText('1 / 2');
  await expect(page).toContainText('Courier 6');
  expect(await browser.evaluate(() => document.body.innerText.includes('Courier 7'))).toBe(false);
  await browser.locator('[data-kiriof-home-root] button:has-text("Next")').click();
  await expect(page).toContainText('Courier 7');
  // Page statistics come with the document; only the remote balance and feed are requested.
  expect([...requests].sort((a, b) => a.action.localeCompare(b.action))).toEqual([
    { action: 'kiriof_get_credit_balance', nonce: 'fixture' },
    { action: 'kiriof_home_about', nonce: 'fixture', page: '1' },
  ]);
});

test('Home never shows an unverified balance as zero', async ({ app, browser }) => {
  await serve(browser, () => ({ success: true, data: { status: 400, data: { balance: null } } }));
  await app.open(homeUrl);
  const page = browser.locator('[data-kiriof-home-root].is-mounted');
  await expect(page).toContainText('Unable to verify credit balance.');
});

test('a period filter refetches only its widget and reports a failed refetch', async ({ app, browser }) => {
  let fail = false;
  const requests = await serve(browser, body => {
    if (body.get('action') !== 'kiriof_home_stats') return respond(body);
    return fail ? { success: false } : { success: true, data: [{ id: 2, name: 'Filtered product', sku: 'f-1', image: pixel, sold: 9 }] };
  });
  await app.open(homeUrl);
  const page = browser.locator('[data-kiriof-home-root].is-mounted');
  await expect(page).toBeVisible();

  const trigger = 'button[aria-label="Sold Items: Filter by date"]';
  await browser.locator(trigger).click();
  // A preset only fills the calendar; nothing is requested before Apply.
  await browser.locator('button:visible:has-text("Yesterday")').click();
  expect(requests.filter(request => request.action === 'kiriof_home_stats')).toEqual([]);
  await browser.locator('button:visible:has-text("Apply")').click();
  const yesterday = await browser.evaluate(() => {
    const date = new Date(Date.now() - 86_400_000);
    return [date.getFullYear(), date.getMonth() + 1, date.getDate()].map(part => String(part).padStart(2, '0')).join('-');
  });
  await expect(browser.locator(trigger)).toContainText('Yesterday');
  await expect(page).toContainText('Filtered product');
  await expect(page).toContainText('204');
  expect(requests.filter(request => request.action === 'kiriof_home_stats')).toEqual([
    { action: 'kiriof_home_stats', nonce: 'fixture', widget: 'products', date_from: yesterday, date_to: yesterday, date_type: 'created_at' },
  ]);

  fail = true;
  await browser.locator(trigger).click();
  await browser.locator('button:visible:has-text("Reset")').click();
  // Figures from the previous period must not stay after the refetch fails.
  await expect(page).toContainText('Unable to load statistics.');
  expect(await browser.evaluate(() => document.body.innerText.includes('Filtered product'))).toBe(false);
});

test('About sits beside KA Credit and opens the announcements', async ({ app, browser }) => {
  await serve(browser, respond);
  await app.open(homeUrl);
  const page = browser.locator('[data-kiriof-home-root].is-mounted');
  await expect(page).toContainText('Latest announcement');
  expect(await browser.evaluate(() => {
    const [credit, aboutCard] = ['KA Credit', 'About KiriminAja'].map(label => // The last child of a Section is the visible card.
    document.querySelector(`[aria-label="${label}"]`)!.lastElementChild!.getBoundingClientRect());
    // Neither card may clip its own actions.
    const filled = ['KA Credit', 'About KiriminAja'].every(label => {
      const body = document.querySelector(`[aria-label="${label}"]`)!.lastElementChild!;
      return Math.abs(body.firstElementChild!.getBoundingClientRect().bottom - body.getBoundingClientRect().bottom) < 1;
    });
    const fits = filled && [...document.querySelectorAll('[aria-label="KA Credit"] a, [aria-label="KA Credit"] button')].every(action => action.getBoundingClientRect().bottom <= credit.bottom);
    return fits && credit.top === aboutCard.top && credit.right < aboutCard.left && credit.height === aboutCard.height;
  })).toBe(true);
  await browser.locator('[data-kiriof-home-root] button:has-text("See More")').click();
  const dialog = browser.locator('dialog[open]');
  await expect(dialog).toContainText('Body of Latest announcement');
  await browser.locator('dialog[open] button:has-text("Load more")').click();
  await expect(dialog).toContainText('Body of Older announcement');
  expect(await browser.evaluate(() => document.querySelector('dialog[open]')!.textContent!.includes('Load more'))).toBe(false);
});

test('a failed feed leaves the rest of Home usable', async ({ app, browser }) => {
  await serve(browser, body => body.get('action') === 'kiriof_home_about' ? { success: false } : balance);
  await app.open(homeUrl);
  const page = browser.locator('[data-kiriof-home-root].is-mounted');
  await expect(page).toContainText('Unable to load content.');
  await expect(page).toContainText('2.084.429');
  await expect(page).toContainText('204');
});

test('the overview filter applies its date type with the range', async ({ app, browser }) => {
  const requests = await serve(browser, body => body.get('action') === 'kiriof_home_stats'
    ? { success: true, data: { total: 3, onDelivery: 1, delivered: 1, returned: 0, problem: 0 } }
    : respond(body));
  await app.open(homeUrl);
  await expect(browser.locator('[data-kiriof-home-root].is-mounted')).toBeVisible();
  const trigger = 'button[aria-label="Logistic Overview: Filter by date"]';
  await browser.locator(trigger).click();
  await browser.locator('button:visible:has-text("Last 7 Days")').click();
  await browser.locator('button:visible:has-text("Created At")').click();
  await browser.locator('[role="option"]:visible:has-text("Shipped")').click();
  await browser.locator('button:visible:has-text("Apply")').click();
  await expect(browser.locator(trigger)).toContainText('Shipped: Last 7 Days');
  expect(requests.filter(request => request.action === 'kiriof_home_stats').map(request => [request.widget, request.date_type])).toEqual([['overview', 'shipped_at']]);
});
