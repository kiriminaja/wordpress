import { afterAll, describe, expect, test } from 'bun:test';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import type { OnboardingBootstrap } from '../src/lib/onboarding/types';
import { happy } from './helpers/ui-runtime';
import { escapeNativeDialog, installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => {
  if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true });
});

function bootstrap(): OnboardingBootstrap {
  const data: OnboardingBootstrap = JSON.parse(execFileSync('php', [
    join(root, 'tests/fixtures/onboarding-navigation-runtime.php'),
  ], { encoding: 'utf8' }));
  data.initialStep = 'account';
  data.steps = data.steps.map((step) => ({ ...step, done: false }));
  data.account = { ...data.account, connected: false, profile: null, profileError: false };
  // The completion-only PHP fixture supplies no origin values. Populate the same
  // empty string fields an unfinished store receives before rendering address inputs.
  data.address.values = Object.fromEntries([
    'origin_name', 'origin_phone', 'origin_address', 'origin_zip_code',
    'origin_sub_district_id', 'origin_sub_district_name', 'origin_latitude', 'origin_longitude',
  ].map((key) => [key, '']));
  return data;
}

function productBootstrap(): OnboardingBootstrap {
  const data = bootstrap();
  data.initialStep = 'shipping';
  data.shipping.shippingReady = true;
  data.shipping.locationsReady = true;
  data.steps = data.steps.map((step) => ({ ...step, done: step.key !== 'shipping' }));
  data.products = {
    title: 'Product Volumetric Configurations', description: 'Set weight, length, width, and height for every product and variation.',
    ready: false, total: 9, incomplete: 3, settingsUrl: 'https://fixture.test/wp-admin/edit.php?post_type=product',
    i18n: { openSettings: 'Review products', checkAgain: 'Check again', ready: 'All products ready', pending: 'Products need attention', empty: 'No products yet' },
    editorI18n: {
      weight: 'Weight', length: 'Length', width: 'Width', height: 'Height',
      variations: 'Edit variations', backToProducts: 'Back to products', optional: 'Optional variation',
      inheritanceHint: 'Leave variation fields blank to inherit the parent product values.',
      loading: 'Loading products', loadFailed: 'Unable to load products', retry: 'Retry',
      previous: 'Previous page', next: 'Next page', empty: 'No products to edit', search: 'Search products',
    },
  };
  return data;
}

const productValues = { weight: '1.25', length: '20', width: '10', height: '5' };
const blankValues = { weight: '', length: '', width: '', height: '' };
function productListing(parentId = 0) {
  return {
    rows: parentId ? [{
      id: 102, name: 'Fixture shirt / Blue', parentId, variation: true, hasVariations: false,
      values: { ...blankValues }, inherited: { ...productValues },
    }] : [{
      id: 101, name: 'Fixture shirt', parentId: 0, variation: false, hasVariations: true,
      values: { ...productValues }, inherited: { ...blankValues },
    }],
    page: 1, pages: 1, total: 1, units: { weight: 'kg', dimension: 'cm' },
  };
}

function productInput(h: Awaited<ReturnType<typeof fixture>>, id: number, field: string): HTMLInputElement {
  const input = h.dialog()!.querySelector<HTMLInputElement>(`input[id$="-${id}-${field}"]`);
  if (!input) throw new Error(`Missing product input: ${id} ${field}`);
  return input;
}

async function editProduct(h: Awaited<ReturnType<typeof fixture>>, id: number, field: string, value: string) {
  const input = productInput(h, id, field);
  input.value = value;
  input.dispatchEvent(new h.window.Event('input', { bubbles: true }));
  await h.settle();
}

async function buildBundle() {
  const directory = (buildDirectory = mkdtempSync(join(root, 'node_modules', '.onboarding-dialog-build-')));
  // Both components and the lazy import are production code; only browser gaps and HTTP are faked.
  writeFileSync(join(directory, 'entry.ts'), `
    export { mount, unmount, flushSync } from 'svelte';
    export { default as App } from '${join(root, 'src/lib/onboarding/OnboardingDialog.svelte')}';
    export { default as Wizard } from '${join(root, 'src/lib/onboarding/OnboardingApp.svelte')}';
  `);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')],
    outdir: directory,
    naming: 'runtime.js',
    target: 'browser',
    conditions: ['browser'],
    plugins: [
      {
        name: 'onboarding-dialog-production',
        setup(builder) {
          builder.onResolve({ filter: /^@tabler\/icons-svelte$/ }, () => ({
            path: join(root, 'node_modules/@tabler/icons-svelte/dist/tabler-icons-svelte.js'),
          }));
          builder.onResolve({ filter: /^\$lib\// }, ({ path }) => {
            const base = join(root, 'src/lib', path.slice(5));
            const found = [
              base,
              base.replace(/\.js$/, '.ts'),
              `${base}.ts`,
              join(base, 'index.ts'),
            ].find((candidate) => existsSync(candidate) && statSync(candidate).isFile());
            if (!found) throw new Error(`Unresolved alias ${path}`);
            return { path: found };
          });
          builder.onResolve({ filter: /^svelte$/ }, () => ({
            path: join(root, 'node_modules/svelte/src/index-client.js'),
          }));
          builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
            contents: compileModule(
              path.endsWith('.ts')
                ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8'))
                : readFileSync(path, 'utf8'),
              { filename: path, generate: 'client' },
            ).js.code,
            loader: 'js',
          }));
          builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
            contents: compile(readFileSync(path, 'utf8'), {
              filename: path,
              generate: 'client',
            }).js.code,
            loader: 'js',
          }));
        },
      },
    ],
  });
  if (!result.success) throw new Error(result.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture(data = bootstrap(), standalone = false, visible = true, narrow = false) {
  const directory = mkdtempSync(join(root, 'node_modules', '.onboarding-dialog-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test/wp-admin/admin.php?page=kiriminaja-setting' });
  installNativeDialog(window);
  // Happy DOM has no canvas drawing surface; keep the production loading Spinner.
  window.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
    ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map((name) => [name, () => {}]),
  )) as any;
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = {
    window,
    document: window.document,
    navigator: window.navigator,
    Node: window.Node,
    Element: window.Element,
    HTMLElement: window.HTMLElement,
    HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement,
    HTMLInputElement: window.HTMLInputElement,
    SVGElement: window.SVGElement,
    DocumentFragment: window.DocumentFragment,
    Text: window.Text,
    Comment: window.Comment,
    Event: window.Event,
    KeyboardEvent: window.KeyboardEvent,
    CustomEvent: window.CustomEvent,
    MutationObserver: window.MutationObserver,
    ResizeObserver: window.ResizeObserver,
    getComputedStyle: window.getComputedStyle.bind(window),
    requestAnimationFrame: window.requestAnimationFrame.bind(window),
    cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
  };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, {
      configurable: true,
      writable: true,
      value,
    });
  }
  const requests: { url: string; options: RequestInit; body: URLSearchParams }[] = [];
  let respond: (body: URLSearchParams) => unknown = () => {
    throw new Error('Unexpected AJAX request');
  };
  saved.set('fetch', Object.getOwnPropertyDescriptor(globalThis, 'fetch'));
  Object.defineProperty(globalThis, 'fetch', {
    configurable: true,
    writable: true,
    value: async (url: string, options: RequestInit) => {
      const body = new URLSearchParams(String(options.body));
      requests.push({ url, options, body });
      return new Response(JSON.stringify({ success: true, data: respond(body) }), {
        headers: { 'Content-Type': 'application/json' },
      });
    },
  });
  let runtime: any;
  let component: any;
  let finishes = 0;
  const progress: OnboardingBootstrap['steps'][] = [];
  async function cleanup() {
    try {
      if (component) await runtime.unmount(component);
      window.happyDOM.abort();
    } finally {
      for (const [key, descriptor] of saved) {
        if (descriptor) Object.defineProperty(globalThis, key, descriptor);
        else delete (globalThis as any)[key];
      }
      rmSync(directory, { recursive: true, force: true });
    }
  }
  try {
    // Each fixture gets fresh Svelte/DOM module caches, including the bundled lazy wizard.
    writeFileSync(join(directory, 'runtime.js'), await (bundle ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    const target = window.document.createElement('main');
    window.document.body.append(target);
    component = runtime.mount(standalone ? runtime.Wizard : runtime.App, {
      target,
      props: standalone ? {
        bootstrap: data,
        onfinish: () => { finishes++; },
        onprogress: (steps: OnboardingBootstrap['steps']) => {
          progress.push(steps.map((step) => ({ ...step })));
        },
      } : { bootstrap: data, visible, narrow },
    });
    async function settle() {
      for (let i = 0; i < 20; i++) {
        await Promise.resolve();
        runtime.flushSync();
      }
      await new Promise((resolve) => setTimeout(resolve, 30));
      runtime.flushSync();
    }
    const button = (label: string): HTMLButtonElement => {
      const found = [...window.document.querySelectorAll('button')].find(
        (candidate) => candidate.textContent?.trim() === label,
      );
      if (!found) throw new Error(`Missing button: ${label}`);
      return found;
    };
    const dialog = () => window.document.querySelector<HTMLDialogElement>('dialog[open]');
    async function open(label = 'Complete setup (0/4)') {
      button(label).focus();
      button(label).click();
      await settle();
    }
    await settle();
    return {
      data, window, target, requests, progress, button, dialog, open, settle, cleanup,
      finishes: () => finishes,
      respond: (handler: typeof respond) => { respond = handler; },
    };
  } catch (error) {
    await cleanup();
    throw error;
  }
}

describe('onboarding dialog (compiled production components)', () => {
  test.each([false, true])('banner uses workspace gutters without extra horizontal padding (narrow=%s)', async (narrow) => {
    const h = await fixture(bootstrap(), false, true, narrow);
    try {
      const wrapper = h.target.firstElementChild!;
      expect(wrapper.classList.contains('w-full')).toBe(true);
      expect(wrapper.classList.contains('min-w-0')).toBe(true);
      expect(wrapper.classList.contains('max-w-[966px]')).toBe(narrow);
      expect(wrapper.classList.contains('mx-auto')).toBe(narrow);
      expect([...wrapper.classList].some((name) => /(?:^|:)px-/.test(name))).toBe(false);
    } finally { await h.cleanup(); }
  });

  test('visible=false suppresses the banner and setup action even with incomplete onboarding', async () => {
    const h = await fixture(bootstrap(), false, false);
    try {
      expect(h.data.steps.some((step) => !step.done)).toBe(true);
      expect(h.target.textContent?.trim()).toBe('');
      expect(h.target.textContent).not.toContain(h.data.i18n.welcomeTitle!);
      expect(h.target.querySelector('button')).toBeNull();
      expect(h.target.querySelector('dialog')).toBeNull();
      expect(h.target.querySelector('.kiriof-onboarding-app')).toBeNull();
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('shows a welcome banner without auto-opening or mounting the wizard; setup opens a native modal', async () => {
    const h = await fixture();
    try {
      expect(h.target.textContent).toContain(h.data.i18n.welcomeTitle!);
      expect(h.target.querySelector('dialog')).toBeNull();
      expect(h.target.querySelector('.kiriof-onboarding-app')).toBeNull();
      expect(h.requests).toHaveLength(0);
      await h.open();
      expect(h.dialog()).not.toBeNull();
      expect(h.dialog()!.querySelector('h1')?.textContent).toBe(h.data.i18n.dialogTitle);
      expect(h.dialog()!.querySelector('#setup-key')).not.toBeNull();
      expect(h.dialog()!.textContent).toContain('1 of 4');
      expect(h.dialog()!.querySelector('footer')?.textContent).toContain('Connect account');
      expect(h.dialog()!.querySelector('.body')?.textContent).not.toContain('Connect account');
      expect([...h.dialog()!.querySelectorAll('footer button')].some((button) => button.textContent?.trim() === h.data.i18n.close)).toBe(false);
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('closing with the header or native Escape and reopening preserves the setup-key draft', async () => {
    const h = await fixture();
    try {
      await h.open();
      const input = h.dialog()!.querySelector<HTMLInputElement>('#setup-key')!;
      input.value = 'unsaved-setup-key';
      input.dispatchEvent(new h.window.Event('input', { bubbles: true }));
      await h.settle();
      for (const close of [() => h.dialog()!.querySelector<HTMLButtonElement>('header button')!.click(), () => escapeNativeDialog(h.dialog()!)]) {
        close();
        await h.settle();
        expect(h.dialog()).toBeNull();
        await h.open();
        const reopened = h.dialog()!.querySelector<HTMLInputElement>('#setup-key')!;
        expect(reopened.value).toBe('unsaved-setup-key');
      }
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('saving the account posts the nonce and trimmed key and retains updated progress after reopening', async () => {
    const h = await fixture();
    try {
      h.respond((body) => {
        if (body.get('action') === 'kiriof_onboarding_products') return productListing();
        expect(body.get('action')).toBe('kiriof_store_integration_data');
        return { connected: true, profile: { name: 'Fixture account', email: 'shop@fixture.test', status: 'active', paymentMethod: 'deposit' } };
      });
      await h.open();
      expect(h.button('Connect account').disabled).toBe(true);
      const input = h.dialog()!.querySelector<HTMLInputElement>('#setup-key')!;
      input.value = '  fixture-setup-key  ';
      input.dispatchEvent(new h.window.Event('input', { bubbles: true }));
      await h.settle();
      h.button('Connect account').click();
      await h.settle();
      expect(h.requests).toHaveLength(1);
      const request = h.requests[0];
      expect(request.url).toBe(h.data.ajaxUrl);
      expect(request.options.method).toBe('POST');
      expect(request.options.credentials).toBe('same-origin');
      expect(request.body.get('nonce')).toBe(h.data.nonce);
      expect(request.body.get('data[nonce]')).toBe(h.data.nonce);
      expect(request.body.get('setup_key')).toBe('fixture-setup-key');
      expect(request.body.get('data[setup_key]')).toBe('fixture-setup-key');
      expect(h.button('Complete setup (1/4)')).toBeDefined();
      expect(h.dialog()!.textContent).toContain('2 of 4');
      expect(h.dialog()!.textContent).not.toContain('✓. Account');
      expect(h.dialog()!.querySelector('#origin-name')).not.toBeNull();
      expect(h.dialog()!.querySelector('footer')?.textContent).toContain(h.data.i18n.back);
      expect(h.dialog()!.querySelector('footer')?.textContent).toContain(h.data.i18n.continue);
      h.dialog()!.querySelector<HTMLButtonElement>('header button')!.click();
      await h.settle();
      await h.open('Complete setup (1/4)');
      h.button(h.data.i18n.back).click();
      await h.settle();
      expect(h.dialog()!.textContent).toContain('Fixture account');
      expect(h.dialog()!.querySelector('#setup-key')).toBeNull();
    } finally { await h.cleanup(); }
  });

  test('completion calls the supplied callback instead of rendering or following a navigation link', async () => {
    const data = bootstrap();
    data.initialStep = 'complete';
    data.steps = data.steps.map((step) => ({ ...step, done: true }));
    data.account.connected = true;
    const h = await fixture(data, true);
    try {
      const before = h.window.location.href;
      const finish = h.button(`${data.i18n.dashboard} (5)`);
      expect(finish.tagName).toBe('BUTTON');
      expect(finish.hasAttribute('href')).toBe(false);
      expect(h.target.querySelector(`a[href="${data.dashboardUrl}"]`)).toBeNull();
      finish.click();
      await h.settle();
      expect(h.finishes()).toBe(1);
      expect(h.window.location.href).toBe(before);
      expect(h.requests).toHaveLength(0);
      expect(h.progress.at(-1)?.every((step) => step.done)).toBe(true);
    } finally { await h.cleanup(); }
  });

  test('the dialog completion callback closes the modal without navigating', async () => {
    const data = bootstrap();
    data.initialStep = 'complete';
    // An incomplete bootstrap keeps the banner available to exercise the parent callback.
    const h = await fixture(data);
    try {
      const before = h.window.location.href;
      await h.open();
      h.button(`${data.i18n.dashboard} (5)`).click();
      await h.settle();
      expect(h.dialog()).toBeNull();
      expect(h.window.location.href).toBe(before);
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('the finished dialog counts down and closes itself once', async () => {
    const data = bootstrap();
    data.initialStep = 'complete';
    const realSetInterval = globalThis.setInterval;
    const ticks: (() => void)[] = [];
    globalThis.setInterval = ((handler: () => void, delay?: number) => {
      if (delay !== 1000) return realSetInterval(handler, delay);
      ticks.push(handler);
      return 0;
    }) as unknown as typeof setInterval;
    const h = await fixture(data);
    try {
      await h.open();
      expect(h.dialog()!.textContent).not.toContain('Achievement unlocked');
      expect(ticks).toHaveLength(1);
      for (let remaining = 4; remaining > 0; remaining--) {
        ticks[0]!();
        await h.settle();
        expect(h.button(`${data.i18n.dashboard} (${remaining})`)).toBeDefined();
      }
      ticks[0]!();
      await h.settle();
      expect(h.dialog()).toBeNull();
      expect(h.requests).toHaveLength(0);
    } finally {
      globalThis.setInterval = realSetInterval;
      await h.cleanup();
    }
  });

  test('a completed bootstrap has no setup banner or automatically opened dialog', async () => {
    const data = bootstrap();
    data.initialStep = 'complete';
    data.steps = data.steps.map((step) => ({ ...step, done: true }));
    const h = await fixture(data);
    try {
      expect(h.target.textContent?.trim()).toBe('');
      expect(h.target.querySelector('dialog')).toBeNull();
      expect(h.requests).toHaveLength(0);
    } finally { await h.cleanup(); }
  });

  test('ready shipping needs no screen or request: products is the last step', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond((body) => body.get('action') === 'kiriof_onboarding_products' ? productListing() : { completed: true });
      await h.open('Complete setup (3/4)');
      expect(h.dialog()!.textContent).toContain('4 of 4');
      expect(h.dialog()!.textContent).toContain(h.data.products!.title);
      expect(h.dialog()!.textContent).not.toContain(h.data.shipping.i18n.methodTitle);
      h.button(h.data.i18n.finish).click();
      await h.settle();
      expect(h.requests.map(({ body }) => body.get('action'))).toEqual(['kiriof_onboarding_products', 'kiriof_finish_onboarding']);
      expect(h.dialog()!.textContent).toContain("You're done");
      expect(h.target.textContent).not.toContain('Complete setup (3/4)');
    } finally { await h.cleanup(); }
  });

  test.each([true, false])('finishing enables unready shipping and reports missing locations (locations=%s)', async (locations) => {
    const data = productBootstrap();
    data.shipping.shippingReady = false;
    data.shipping.locationsReady = false;
    const h = await fixture(data);
    try {
      h.respond((body) => {
        if (body.get('action') === 'kiriof_onboarding_products') return productListing();
        if (body.get('action') === 'kiriof_enable_shipping_method') return { locations_ready: locations };
        return { completed: true };
      });
      await h.open('Complete setup (3/4)');
      h.button(data.i18n.finish).click();
      await h.settle();
      expect(h.requests.map(({ body }) => body.get('action'))).toEqual([
        'kiriof_onboarding_products', 'kiriof_finish_onboarding', 'kiriof_enable_shipping_method',
      ]);
      expect(h.dialog()!.textContent).toContain("You're done");
      expect(h.dialog()!.textContent!.includes(data.i18n.shippingLocationsRequired)).toBe(!locations);
      // A warning stays on screen: no countdown closes it.
      expect(h.button(locations ? `${data.i18n.dashboard} (5)` : data.i18n.dashboard!)).toBeDefined();
    } finally { await h.cleanup(); }
  });

  test('measurements use the store separators on screen and a plain decimal when saved', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond((body) => {
        if (body.get('action') !== 'kiriof_onboarding_products') return { saved: true, completed: true };
        const listing = productListing();
        listing.rows[0]!.values = { ...productValues, weight: '100000.5' };
        return { ...listing, format: { decimal: ',', thousand: '.' } };
      });
      await h.open('Complete setup (3/4)');
      const weight = productInput(h, 101, 'weight');
      expect(weight.value).toBe('100.000,5');
      weight.dispatchEvent(new h.window.FocusEvent('focus'));
      await h.settle();
      expect(weight.value).toBe('100000,5');
      await editProduct(h, 101, 'weight', '2500,75');
      weight.dispatchEvent(new h.window.FocusEvent('blur'));
      await h.settle();
      expect(weight.value).toBe('2.500,75');
      await editProduct(h, 101, 'length', '1.200');
      h.button(h.data.i18n.finish).click();
      await h.settle();
      const save = h.requests.find(({ body }) => body.get('action') === 'kiriof_onboarding_save_products')!;
      expect(JSON.parse(save.body.get('rows')!)).toEqual([{ id: 101, values: { weight: '2500.75', length: '1200' } }]);
    } finally { await h.cleanup(); }
  });

  test('product search sits above the list and requests the first matching page', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond(() => ({ ...productListing(), pages: 3 }));
      await h.open('Complete setup (3/4)');
      const search = h.dialog()!.querySelector<HTMLInputElement>('input[id$="-search"]')!;
      expect(search.compareDocumentPosition(productInput(h, 101, 'weight')) & h.window.Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
      search.value = 'shirt';
      search.dispatchEvent(new h.window.Event('input', { bubbles: true }));
      await new Promise((resolve) => setTimeout(resolve, 300));
      await h.settle();
      expect(h.requests.at(-1)!.body.get('data[search]')).toBe('shirt');
      expect(h.requests.at(-1)!.body.get('page')).toBe('1');
    } finally { await h.cleanup(); }
  });

  test('inline product editor lists raw values with store units and preserves parent drafts across variation navigation', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond((body) => {
        expect(body.get('action')).toBe('kiriof_onboarding_products');
        expect(body.get('page')).toBe('1');
        return productListing(Number(body.get('parentId') || 0));
      });
      await h.open('Complete setup (3/4)');
      expect(h.dialog()!.textContent).toContain('Fixture shirt');
      for (const [field, value] of Object.entries(productValues)) {
        const input = productInput(h, 101, field);
        expect(input.value).toBe(value);
        expect(h.dialog()!.querySelector(`label[for="${input.id}"]`)?.textContent).toContain(
          h.data.products!.editorI18n![field],
        );
        expect(input.parentElement!.textContent).toContain(field === 'weight' ? 'kg' : 'cm');
      }
      await editProduct(h, 101, 'weight', '2.5');
      await editProduct(h, 101, 'length', '30');
      h.button('Edit variations').click();
      await h.settle();
      expect(h.dialog()!.textContent).toContain('Fixture shirt / Blue');
      expect(h.dialog()!.textContent).toContain('Optional variation');
      expect(h.dialog()!.textContent).toContain(h.data.products!.editorI18n!.inheritanceHint);
      for (const [field, value] of Object.entries({ ...productValues, weight: '2.5', length: '30' })) {
        const input = productInput(h, 102, field);
        expect(input.value).toBe('');
        expect(input.placeholder).toBe(value);
        expect(input.required).toBe(false);
        expect(input.getAttribute('aria-required')).not.toBe('true');
      }
      h.button('Back to products').click();
      await h.settle();
      expect(productInput(h, 101, 'weight').value).toBe('2.5');
      expect(productInput(h, 101, 'length').value).toBe('30');
      await editProduct(h, 101, 'weight', '3.75');
      h.button('Edit variations').click();
      await h.settle();
      expect(productInput(h, 102, 'weight').value).toBe('');
      expect(productInput(h, 102, 'weight').placeholder).toBe('3.75');
      expect(h.requests.map(({ body }) => body.get('parentId'))).toEqual([null, '101', null, '101']);
    } finally { await h.cleanup(); }
  });

  test('finish saves only changed product fields before completing, omitting untouched blank variations and reverted fields', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond((body) => {
        switch (body.get('action')) {
          case 'kiriof_onboarding_products': return productListing(Number(body.get('parentId') || 0));
          case 'kiriof_onboarding_save_products': return { saved: true };
          case 'kiriof_finish_onboarding': return { completed: true };
          default: throw new Error(`Unexpected action: ${body.get('action')}`);
        }
      });
      await h.open('Complete setup (3/4)');
      await editProduct(h, 101, 'weight', '2.5');
      await editProduct(h, 101, 'length', '30');
      await editProduct(h, 101, 'width', '15');
      await editProduct(h, 101, 'width', productValues.width);
      h.button('Edit variations').click();
      await h.settle();
      expect(productInput(h, 102, 'weight').value).toBe('');
      h.button(h.data.i18n.finish).click();
      await h.settle();
      expect(h.requests.map(({ body }) => body.get('action'))).toEqual([
        'kiriof_onboarding_products', 'kiriof_onboarding_products',
        'kiriof_onboarding_save_products', 'kiriof_finish_onboarding',
      ]);
      const save = h.requests[2];
      expect(JSON.parse(save.body.get('rows')!)).toEqual([{ id: 101, values: { weight: '2.5', length: '30' } }]);
      expect(save.body.get('data[rows]')).toBe(save.body.get('rows'));
      expect(save.body.get('nonce')).toBe(h.data.nonce);
      expect(save.body.get('data[nonce]')).toBe(h.data.nonce);
      expect(h.dialog()!.textContent).toContain("You're done");
    } finally { await h.cleanup(); }
  });

  test('finishing after viewing untouched blank variations does not save product rows', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond((body) => {
        if (body.get('action') === 'kiriof_onboarding_products') return productListing(Number(body.get('parentId') || 0));
        expect(body.get('action')).toBe('kiriof_finish_onboarding');
        return { completed: true };
      });
      await h.open('Complete setup (3/4)');
      h.button('Edit variations').click();
      await h.settle();
      for (const field of Object.keys(blankValues)) expect(productInput(h, 102, field).value).toBe('');
      h.button(h.data.i18n.finish).click();
      await h.settle();
      expect(h.requests.map(({ body }) => body.get('action'))).toEqual([
        'kiriof_onboarding_products', 'kiriof_onboarding_products', 'kiriof_finish_onboarding',
      ]);
      expect(h.dialog()!.textContent).toContain("You're done");
    } finally { await h.cleanup(); }
  });

  test('an explicit variation dimension override saves only that raw field, not inherited placeholders', async () => {
    const h = await fixture(productBootstrap());
    try {
      h.respond((body) => {
        switch (body.get('action')) {
          case 'kiriof_onboarding_products': return productListing(Number(body.get('parentId') || 0));
          case 'kiriof_onboarding_save_products': return { saved: true };
          case 'kiriof_finish_onboarding': return { completed: true };
          default: throw new Error(`Unexpected action: ${body.get('action')}`);
        }
      });
      await h.open('Complete setup (3/4)');
      h.button('Edit variations').click();
      await h.settle();
      await editProduct(h, 102, 'width', '7.5');
      h.button('Back to products').click();
      await h.settle();
      h.button('Edit variations').click();
      await h.settle();
      expect(productInput(h, 102, 'width').value).toBe('7.5');
      expect(productInput(h, 102, 'weight').value).toBe('');
      h.button(h.data.i18n.finish).click();
      await h.settle();
      expect(h.requests.slice(-2).map(({ body }) => body.get('action'))).toEqual([
        'kiriof_onboarding_save_products', 'kiriof_finish_onboarding',
      ]);
      expect(JSON.parse(h.requests.at(-2)!.body.get('rows')!)).toEqual([{ id: 102, values: { width: '7.5' } }]);
      expect(h.dialog()!.textContent).toContain("You're done");
    } finally { await h.cleanup(); }
  });

  test('failed product save keeps the wizard open with its draft and retries before finishing', async () => {
    const h = await fixture(productBootstrap());
    let saves = 0;
    try {
      h.respond((body) => {
        switch (body.get('action')) {
          case 'kiriof_onboarding_products': return productListing();
          case 'kiriof_onboarding_save_products':
            saves++;
            return saves === 1 ? { status: 422, message: 'Product save failed; please retry.' } : { saved: true };
          case 'kiriof_finish_onboarding': return { completed: true };
          default: throw new Error(`Unexpected action: ${body.get('action')}`);
        }
      });
      await h.open('Complete setup (3/4)');
      await editProduct(h, 101, 'height', '12.5');
      h.button(h.data.i18n.finish).click();
      await h.settle();
      expect(h.dialog()).not.toBeNull();
      expect(h.dialog()!.textContent).toContain('4 of 4');
      expect(h.dialog()!.textContent).toContain('Product save failed; please retry.');
      expect(productInput(h, 101, 'height').value).toBe('12.5');
      expect(h.button(h.data.i18n.finish).disabled).toBe(false);
      expect(h.requests.map(({ body }) => body.get('action'))).toEqual([
        'kiriof_onboarding_products', 'kiriof_onboarding_save_products',
      ]);
      h.button(h.data.i18n.finish).click();
      await h.settle();
      expect(h.requests.map(({ body }) => body.get('action'))).toEqual([
        'kiriof_onboarding_products', 'kiriof_onboarding_save_products',
        'kiriof_onboarding_save_products', 'kiriof_finish_onboarding',
      ]);
      expect(JSON.parse(h.requests[1].body.get('rows')!)).toEqual([{ id: 101, values: { height: '12.5' } }]);
      expect(h.requests[2].body.get('rows')).toBe(h.requests[1].body.get('rows'));
      expect(h.dialog()!.textContent).toContain("You're done");
      expect(h.dialog()!.textContent).not.toContain('Product save failed; please retry.');
    } finally { await h.cleanup(); }
  });
  test('workspace route keys own only the outlet, not the persistent onboarding dialog', () => {
    const layout = readFileSync(join(root, 'src/lib/workspace/AdminLayout.svelte'), 'utf8');
    const routeStart = layout.indexOf('{#each outlet ? [outlet] : [] as route (route.key)}');
    const routeEnd = layout.indexOf('{/each}', routeStart);
    expect(routeStart).toBeGreaterThan(-1);
    expect(routeEnd).toBeGreaterThan(routeStart);
    expect(layout.slice(0, routeStart)).toContain('<OnboardingDialog bootstrap={onboarding} narrow=');
    expect(layout.slice(routeStart, routeEnd)).not.toContain('OnboardingDialog');
  });
});
