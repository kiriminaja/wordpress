import { afterAll, describe, expect, setSystemTime, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog, escapeNativeDialog } from './helpers/native-dialog';

function actionButton(target: Element, primary = true): HTMLButtonElement {
  const labels = primary ? ['Continue to Payment', 'Confirm & Process', 'Processing…'] : ['Back to Summary', 'Close'];
  const button = [...target.querySelectorAll('button')].find(node => labels.includes(node.textContent?.trim() ?? ''));
  if (!button) throw new Error(`Missing pickup action: ${labels.join(', ')}`);
  return button as HTMLButtonElement;
}

const root = resolve(import.meta.dir, '..');
// Build once, but evaluate a fresh self-contained module for each Window. Svelte
// caches native DOM getters at module scope: reusing the imported runtime would
// leak the first Window into subsequent fixtures. Copying bytes does not.
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
let bundleBuildCount = 0;
afterAll(() => {
  if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true });
});

function compiledBundle(): Promise<Buffer> {
  return (bundlePromise ??= buildBundle());
}

async function buildBundle(): Promise<Buffer> {
  const directory = (buildDirectory = mkdtempSync(
    join(root, 'node_modules', '.pickup-dialog-build-'),
  ));
  bundleBuildCount++;
  const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
  put(
    'Container.svelte',
    `<script>let {children, ...rest} = $props();</script><div {...rest}>{@render children?.()}</div>`,
  );
  put(
    'field.ts',
    `export {default as Field, default as FieldGroup, default as FieldLabel, default as FieldDescription} from './Container.svelte';`,
  );
  let source = readFileSync(join(root, 'src/lib/transactions/RequestPickupDialog.svelte'), 'utf8');
  const replacements = {
    './pickup-schedule': join(root, 'src/lib/transactions/pickup-schedule.ts'),
  };
  for (const [from, to] of Object.entries(replacements))
    source = source.replace(`'${from}'`, `'${to}'`);
  put('Production.svelte', source);
  put(
    'Host.svelte',
    `<script>import Production from './Production.svelte'; let {props} = $props(); let open = $state(true); export function close() {open = false;}</script><Production {...props} bind:open />`,
  );
  put(
    'entry.ts',
    `export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte';`,
  );
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')],
    outdir: directory,
    naming: 'runtime.js',
    target: 'browser',
    conditions: ['browser'],
    plugins: [
      {
        name: 'svelte-runtime',
        setup(builder) {
          builder.onResolve({ filter: /^\$lib\/utils(?:\.js)?$/ }, () => ({
            path: join(root, 'src/lib/utils.ts'),
          }));
          builder.onResolve({ filter: /^\$lib\/payments\// }, ({ path }) => ({
            path:
              join(root, 'src/lib', path.slice('$lib/'.length)) +
              (path.endsWith('.svelte') ? '' : '.ts'),
          }));
          // Native Woopify scheduling controls and shared PIN components stay real.
          builder.onResolve({ filter: /^\$lib\/components\/ui\// }, ({ path }) => ({
            path: join(
              root,
              'src/lib',
              path.slice('$lib/'.length).replace(/\/index\.js$/, ''),
              'index.ts',
            ),
          }));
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
            contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js
              .code,
            loader: 'js',
          }));
        },
      },
    ],
  });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture({
  balance = 4000000000,
  fee = 50000,
  hasPin = true,
  top = false,
  status = 200,
  reject = false,
  pending = false,
  missing = false,
  i18n = {},
}: any = {}) {
  const directory = mkdtempSync(join(root, 'node_modules', '.pickup-dialog-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  // Shim drawing only: keep the native Spinner and its lifecycle real.
  window.HTMLCanvasElement.prototype.getContext = (() => Object.fromEntries(
    ['scale', 'clearRect', 'save', 'restore', 'beginPath', 'arc', 'fill', 'translate', 'rotate', 'moveTo', 'lineTo', 'closePath'].map(name => [name, () => {}]),
  )) as any;
  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const requests: URLSearchParams[] = [];
  let replyBalance!: () => void;
  const globals = {
    window,
    document: window.document,
    navigator: window.navigator,
    Node: window.Node,
    Element: window.Element,
    HTMLElement: window.HTMLElement,
    HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement,
    SVGElement: window.SVGElement,
    DocumentFragment: window.DocumentFragment,
    HTMLInputElement: window.HTMLInputElement,
    HTMLSelectElement: window.HTMLSelectElement,
    Text: window.Text,
    Comment: window.Comment,
    Event: window.Event,
    CustomEvent: window.CustomEvent,
    MutationObserver: window.MutationObserver,
    ResizeObserver: window.ResizeObserver,
    getComputedStyle: window.getComputedStyle.bind(window),
    requestAnimationFrame: window.requestAnimationFrame.bind(window),
    cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
    fetch: async (_url: string, options: any) => {
      const body = new URLSearchParams(options.body);
      requests.push(body);
      const action = body.get('action');
      let data: any = {};
      if (action === 'kiriof_request_pickup_summary')
        data = { transaction_summary: { count_non_cod: 1, sum_fee_non_cod: fee } };
      if (action === 'kiriof_get_payment_method_config')
        data = { is_top: top, ka_credit_enabled: true, has_pin: hasPin };
      if (action === 'kiriof_get_credit_balance') {
        if (pending)
          await new Promise<void>((resolve) => {
            replyBalance = resolve;
          });
        if (reject) throw new Error('Network failure');
        data = missing ? {} : { balance };
      }
      // Exercise submission without allowing the production redirect to navigate.
      if (action === 'kiriof_request_pickup_transaction') {
        await new Promise<void>((resolve) => {
          replyBalance = resolve;
        });
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: { status: 400, message: 'Invalid PIN', data },
          }),
        };
      }
      return {
        ok: true,
        json: async () => ({
          success: true,
          data: { status: action === 'kiriof_get_credit_balance' ? status : 200, data },
        }),
      };
    },
  };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  writeFileSync(join(directory, 'runtime.js'), await compiledBundle());
  const runtime = await import(join(directory, 'runtime.js'));
  const target = window.document.createElement('main');
  window.document.body.append(target);
  const host = runtime.mount(runtime.Host, {
    target,
    props: {
      props: { orderIds: ['1'], ajaxUrl: '/ajax', nonce: 'nonce', pickupUrl: '/pickup', i18n },
    },
  });
  async function settle() {
    for (let i = 0; i < 20; i++) {
      await Promise.resolve();
      runtime.flushSync();
    }
  }
  await settle();
  return {
    target,
    requests,
    settle,
    credit: () =>
      target.querySelector('input[type="radio"][value="credit"]') as HTMLInputElement,
    close: async () => {
      host.close();
      await settle();
    },
    reply: async () => {
      replyBalance();
      await settle();
    },
    cleanup: async () => {
      await runtime.unmount(host);
      window.happyDOM.abort();
      for (const [key, descriptor] of saved) {
        if (descriptor) Object.defineProperty(globalThis, key, descriptor);
        else delete (globalThis as any)[key];
      }
      rmSync(directory, { recursive: true, force: true });
    },
  };
}

describe('Express pickup KA Credit (compiled Svelte with shared payment components)', () => {
  for (const dismissal of ['close button', 'escape']) test(`submitting pickup stays open after native ${dismissal}`, async () => {
    const h = await fixture(); try {
      const dialog = h.target.querySelector('dialog[open]')!;
      expect(dialog.querySelector('h1')?.textContent).toBe('Process Shipment');
      h.credit().click(); await h.settle();
      actionButton(h.target).click(); await h.settle();
      const input = h.target.querySelector<HTMLInputElement>('#kiriof-pickup-pin') ?? h.target.querySelector<HTMLInputElement>('input[type="password"]')!;
      input.value = '123456';
      input.dispatchEvent(new Event('input', { bubbles: true })); await h.settle();
      const submit = actionButton(h.target, true) as HTMLButtonElement;
      expect(submit.disabled).toBe(false);
      submit.click(); await h.settle();
      expect(submit.disabled).toBe(true);
      if (dismissal === 'escape') escapeNativeDialog(dialog);
      else (dialog.querySelector('header button') as HTMLButtonElement).click();
      await h.settle();
      expect(h.target.querySelector('dialog[open]') === dialog).toBe(true);
      await h.reply();
      expect(h.target.querySelector('[role="alert"]')?.textContent).toContain('Invalid PIN');
    } finally { await h.cleanup(); }
  });
  test('Process Shipment uses secondary Close and native informational no-payment feedback', async () => {
    const h = await fixture({ top: true });
    try {
      expect(h.target.querySelector('dialog h1')?.textContent).toBe('Process Shipment');
      expect(h.target.textContent).not.toContain('Choose a pickup date and time for the selected transactions.');
      const notice = [...h.target.querySelectorAll('.banner')].find(node => node.textContent?.includes('No payment method is required'))!;
      expect(notice).toBeDefined();
      expect(notice.getAttribute('data-tone')).toBe('info');
      expect(notice.querySelector('svg.lucide-info')).not.toBeNull();
      const close = [...h.target.querySelectorAll('footer button')].find(button => button.textContent?.trim() === 'Close')!;
      expect(close.getAttribute('data-variant')).toBe('secondary');
    } finally { await h.cleanup(); }
  });

  test('native pickup Select exposes labelled comboboxes and commits an option through its real popup', async () => {
    setSystemTime(new Date('2026-09-30T07:00:00+07:00'));
    const h = await fixture();
    try {
      const trigger = h.target.querySelector<HTMLButtonElement>('#kiriof-pickup-time')!;
      expect(trigger.getAttribute('role')).toBe('combobox');
      expect(trigger.getAttribute('aria-haspopup')).toBe('listbox');
      expect(h.target.querySelector('[for="kiriof-pickup-time"]')?.textContent).toContain('Pickup Time');
      const data = trigger.closest('.field')!.querySelector('select')!;
      expect(data.hidden).toBe(true);
      const nextIndex = [...data.options].findIndex(option => option.value !== data.value && !option.disabled);
      const next = data.options[nextIndex];
      const nextLabel = next.textContent!.trim();
      expect(next).toBeDefined();
      trigger.click(); await h.settle();
      expect(trigger.getAttribute('aria-expanded')).toBe('true');
      const option = h.target.ownerDocument.querySelector<HTMLElement>(`#kiriof-pickup-time-option-${nextIndex}`)!;
      expect(option).toBeDefined(); option.click(); await h.settle();
      expect(data.value).toBe(next.value);
      expect(trigger.textContent).toContain(nextLabel);
      expect(trigger.getAttribute('aria-expanded')).toBe('false');
      expect(h.requests.some(request => request.get('action') === 'kiriof_request_pickup_transaction')).toBe(false);
    } finally { await h.cleanup(); }
  });
  for (const phase of ['schedule', 'pin', 'qris']) {
    test(`expired ${phase} selection refreshes options without submitting`, async () => {
      setSystemTime(new Date('2026-09-30T07:00:00+07:00'));
      const h = await fixture({ hasPin: phase !== 'qris' });
      try {
        expect((h.target.querySelector('#kiriof-pickup-time')!.closest('.field')!.querySelector('select') as HTMLSelectElement).value).toBe(
          '08:00',
        );
        if (phase === 'pin') {
          (actionButton(h.target) as HTMLButtonElement).click();
          await h.settle();
          const input = h.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement;
          input.value = '123456';
          input.dispatchEvent(new Event('input', { bubbles: true }));
          await h.settle();
        }
        setSystemTime(new Date('2026-09-30T07:00:01+07:00'));
        (actionButton(h.target) as HTMLButtonElement).click();
        await h.settle();
        expect(
          h.requests.some(
            (request) => request.get('action') === 'kiriof_request_pickup_transaction',
          ),
        ).toBe(false);
        expect(h.target.querySelector('[role="alert"]')?.textContent).toContain(
          'no longer available',
        );
        expect(h.target.querySelector('#kiriof-pickup-pin')).toBeNull();
        const select = h.target.querySelector('#kiriof-pickup-time')!.closest('.field')!.querySelector('select') as HTMLSelectElement;
        expect(select.value).toBe('11:00');
        expect([...select.options].map((option) => option.value)).not.toContain('08:00');
        if (phase !== 'qris') {
          (actionButton(h.target) as HTMLButtonElement).click();
          await h.settle();
          expect((h.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement).value).toBe('');
        }
      } finally {
        await h.cleanup();
        setSystemTime();
      }
    });
  }
  test('slots expiring during summary loading are removed before showing scheduling', async () => {
    setSystemTime(new Date('2026-09-30T07:00:00+07:00'));
    const h = await fixture({ pending: true });
    try {
      setSystemTime(new Date('2026-09-30T07:00:01+07:00'));
      await h.reply();
      expect((h.target.querySelector('#kiriof-pickup-time')!.closest('.field')!.querySelector('select') as HTMLSelectElement).value).toBe(
        '11:00',
      );
    } finally {
      await h.cleanup();
      setSystemTime();
    }
  });
  test('PIN stays masked for bulk input, navigation, blur, paste and submission', async () => {
    const h = await fixture();
    try {
      (actionButton(h.target) as HTMLButtonElement).click();
      await h.settle();
      const input = h.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement;
      const win = input.ownerDocument.defaultView!;
      const characters = () =>
        [...h.target.querySelectorAll('[data-pin-slot]')].map((cell) =>
          cell.querySelector('.masked-filled') ? '•' : (cell.querySelector('.digit') ?? cell).textContent?.trim(),
        );
      async function type(value: string) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await h.settle();
      }
      input.focus();
      await h.settle();
      await type('1');
      expect(characters()).toEqual(['•', '', '', '', '', '']);
      await type('12');
      expect(characters()).toEqual(['•', '•', '', '', '', '']);
      input.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
      await h.settle();
      expect(characters()).toEqual(['•', '•', '', '', '', '']);
      await type('13');
      expect(characters()).toEqual(['•', '•', '', '', '', '']);
      input.blur();
      await h.settle();
      expect(characters()).toEqual(['•', '•', '', '', '', '']);
      input.focus();
      await h.settle();
      expect(characters()).toEqual(['•', '•', '', '', '', '']);
      await type('1');
      expect(characters()).toEqual(['•', '', '', '', '', '']);
      await type('11');
      expect(characters()).toEqual(['•', '•', '', '', '', '']);
      input.value = '111';
      input.setSelectionRange(1, 1);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      await h.settle();
      expect(characters()).toEqual(['•', '•', '•', '', '', '']);
      input.setSelectionRange(0, input.value.length);
      const paste = new win.Event('paste', { bubbles: true, cancelable: true });
      Object.defineProperty(paste, 'clipboardData', { value: { getData: () => 'a12 34-56z7' } });
      input.dispatchEvent(paste);
      await h.settle();
      expect(paste.defaultPrevented).toBe(true);
      expect(input.value).toBe('123456');
      expect(characters()).toEqual(Array(6).fill('•'));
      await type('123457');
      expect(characters()).toEqual(Array(6).fill('•'));
      input.dispatchEvent(new win.Event('pointerdown', { bubbles: true }));
      await h.settle();
      expect(characters()).toEqual(Array(6).fill('•'));
      await type('123458');
      expect(characters()).toEqual(Array(6).fill('•'));
      (actionButton(h.target) as HTMLButtonElement).click();
      await h.settle();
      expect(characters()).toEqual(Array(6).fill('•'));
      await h.reply();
    } finally {
      await h.cleanup();
    }
  });
  test('compiles once while each fixture receives isolated module, DOM, state and requests', async () => {
    const first = await fixture({ balance: 70000 });
    let firstDocument: Document;
    try {
      firstDocument = first.target.ownerDocument;
      expect(first.target.textContent).toContain('Remaining Credit 70.000');
      (actionButton(first.target) as HTMLButtonElement).click();
      await first.settle();
      const input = first.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement;
      input.value = '654321';
      input.dispatchEvent(new Event('input', { bubbles: true }));
      await first.settle();
      expect(first.target.querySelectorAll('[data-pin-slot]')).toHaveLength(6);
    } finally {
      await first.cleanup();
    }
    const second = await fixture({ balance: 90000 });
    try {
      expect(second.target.ownerDocument).not.toBe(firstDocument!);
      expect(second.target.querySelector('#kiriof-pickup-pin')).toBeNull();
      expect(second.target.querySelector('[data-loading-layout]')).toBeNull();
      expect(second.target.textContent).toContain('Remaining Credit 90.000');
      expect(second.target.textContent).not.toContain('Remaining Credit 70.000');
      expect(second.requests).toHaveLength(3);
      expect(bundleBuildCount).toBe(1);
      (actionButton(second.target) as HTMLButtonElement).click();
      await second.settle();
      expect((second.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement).value).toBe('');
    } finally {
      await second.cleanup();
    }
  });
  test('Back to Summary retains reviewed Express values and clears the PIN without submitting', async () => {
    const h = await fixture();
    try {
      const before = h.requests.length;
      (actionButton(h.target) as HTMLButtonElement).click();
      await h.settle();
      const input = h.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement;
      input.value = '123456';
      input.dispatchEvent(new Event('input', { bubbles: true }));
      await h.settle();
      (actionButton(h.target, false) as HTMLButtonElement).click();
      await h.settle();
      expect(h.target.querySelector('#kiriof-pickup-pin')).toBeNull();
      expect(h.target.querySelector('.kiriof-pickup-summary')?.textContent).toContain('Rp50.000');
      expect(h.credit().checked).toBe(true);
      expect(actionButton(h.target, false)?.textContent?.trim()).toBe('Close');
      expect(h.requests).toHaveLength(before);
      (actionButton(h.target) as HTMLButtonElement).click();
      await h.settle();
      expect((h.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement).value).toBe('');
      expect((actionButton(h.target) as HTMLButtonElement).disabled).toBe(
        true,
      );
    } finally {
      await h.cleanup();
    }
  });
  test('pending summary renders the Express skeleton shape without premature amounts or payment controls', async () => {
    const h = await fixture({ pending: true, i18n: { loading: 'Menyiapkan ringkasan' } });
    try {
      expect(h.requests).toHaveLength(3);
      const skeleton = h.target.querySelector('[data-loading-layout="express"]')!;
      expect(skeleton.getAttribute('aria-busy')).toBe('true');
      expect(skeleton.getAttribute('role')).toBe('status');
      expect(skeleton.getAttribute('aria-label')).toBe('Menyiapkan ringkasan');
      expect(skeleton.querySelector('[aria-hidden="true"]')).not.toBeNull();
      const totals = skeleton.querySelector('[data-loading-section="totals"]')!;
      expect(totals.children).toHaveLength(3);
      expect(totals.querySelectorAll('[data-slot="skeleton"]')).toHaveLength(6);
      const schedule = skeleton.querySelector('[data-loading-section="schedule"]')!;
      expect(schedule.children).toHaveLength(2);
      expect(schedule.querySelectorAll('[data-slot="skeleton"]')).toHaveLength(4);
      const methods = skeleton.querySelector('[data-loading-section="payment-methods"]')!;
      expect(
        [...methods.children].filter((card) => card.classList.contains('border')),
      ).toHaveLength(2);
      expect(methods.querySelectorAll('[data-slot="skeleton"]')).toHaveLength(9);
      expect(skeleton.querySelector('[data-loading-section="notice"]')).toBeNull();
      expect(skeleton.querySelector('[data-loading-section="order-trigger"]')).toBeNull();
      expect(h.target.querySelector('.kiriof-pickup-summary')).toBeNull();
      expect(h.target.querySelector('[role="radiogroup"]')).toBeNull();
      expect(h.target.querySelector('select')).toBeNull();
      expect(h.target.textContent).not.toContain('Rp');
      expect([...h.target.querySelectorAll('button')].some(button => button.textContent?.trim() === 'Continue to Payment')).toBe(false);
      await h.reply();
      expect(h.target.querySelector('[data-loading-layout]')).toBeNull();
      expect(h.target.querySelectorAll('.kiriof-pickup-summary > div')).toHaveLength(3);
      expect(h.target.querySelectorAll('select')).toHaveLength(2);
      expect(
        [...h.target.querySelectorAll<HTMLInputElement>('input[type="radio"]')].map((radio) =>
          radio.value,
        ),
      ).toEqual(['credit', 'qris']);
      expect(h.target.textContent).toContain('Rp50.000');
      expect(h.credit().checked).toBe(true);
    } finally {
      await h.cleanup();
    }
  });
  test('Continue opens six masked numeric PIN cells with shared labels and submits the bound PIN', async () => {
    const h = await fixture({
      i18n: {
        enterPin: 'PIN Rahasia',
        pinDescription: 'Enam angka profil',
        paymentMethod: 'Metode pembayaran',
      },
    });
    try {
      const group = h.target.querySelector('[role="radiogroup"]')!;
      expect(
        h.target.querySelector(`#${group.getAttribute('aria-labelledby')}`)?.textContent,
      ).toContain('Metode pembayaran');
      for (const radio of h.target.querySelectorAll<HTMLInputElement>('input[type="radio"]')) {
        expect(h.target.querySelector(`label[for="${radio.id}"]`)).not.toBeNull();
      }
      (actionButton(h.target) as HTMLButtonElement).click();
      await h.settle();
      const input = h.target.querySelector('#kiriof-pickup-pin') as HTMLInputElement;
      expect(input.id).toBe('kiriof-pickup-pin');
      expect(input.type).toBe('password');
      expect(input.getAttribute('pattern')).toBe('[0-9]{6}');
      expect(input.getAttribute('inputmode')).toBe('numeric');
      expect(input.autocomplete).toBe('off');
      expect(input.getAttribute('aria-label')).toBeNull();
      expect(h.target.querySelector(`label[for="${input.id}"]`)?.textContent).toBe('PIN Rahasia');
      expect(
        h.target.querySelector(`#${input.getAttribute('aria-describedby')}`)?.textContent,
      ).toBe('Enam angka profil');
      expect(h.target.querySelectorAll('[data-pin-slot]')).toHaveLength(6);
      expect(h.target.querySelectorAll('[data-slot="input-otp-group"]')).toHaveLength(0);
      expect(
        h.target.querySelector(`label[for="${input.id}"]`)?.classList.contains('exclusive'),
      ).toBe(false);
      expect(
        h.target
          .querySelector(`#${input.getAttribute('aria-describedby')}`)
          ?.classList.contains('exclusive'),
      ).toBe(false);
      expect(h.target.querySelectorAll('[data-slot="input-otp-separator"]')).toHaveLength(0);
      expect(input.closest('.pin-control')).not.toBeNull();
      expect(actionButton(h.target, false)?.textContent?.trim()).toBe(
        'Back to Summary',
      );
      const submit = actionButton(h.target) as HTMLButtonElement;
      expect(submit.disabled).toBe(true);
      const requestsBeforePin = h.requests.length;
      for (const value of ['', '12345', '12a456']) {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await h.settle();
        expect(submit.disabled).toBe(true);
        expect(h.requests).toHaveLength(requestsBeforePin);
        expect(input.value).toMatch(/^[0-9]{0,5}$/);
      }
      input.value = '123456';
      input.dispatchEvent(new Event('input', { bubbles: true }));
      await h.settle();
      expect(submit.disabled).toBe(false);
      expect(
        [...h.target.querySelectorAll('[data-pin-slot]')].map((cell) =>
          cell.querySelector('.masked-filled') ? '•' : (cell.querySelector('.digit') ?? cell).textContent?.trim(),
        ),
      ).toEqual(Array(6).fill('•'));
      submit.click();
      await h.settle();
      expect(input.disabled).toBe(true);
      expect(h.target.querySelector('.field.disabled')).not.toBeNull();
      const progress = h.target.querySelector('.banner[data-tone="info"]')!;
      expect(progress.getAttribute('data-tone')).toBe('info');
      expect(progress.getAttribute('role')).toBe('status');
      expect(progress.getAttribute('role')).toBe('status');
      expect(h.target.querySelector('[aria-busy="true"]')).not.toBeNull();
      expect(progress.textContent).toContain('Processing');
      expect(progress.querySelector('[aria-hidden="true"] svg')).not.toBeNull();
      expect(submit.getAttribute('aria-busy')).toBe('true');
      expect(submit.hasAttribute('loading')).toBe(false);
      expect(submit.disabled).toBe(true);
      expect(
        (actionButton(h.target, false) as HTMLButtonElement).disabled,
      ).toBe(true);
      expect(h.target.querySelectorAll('[data-pin-slot]')).toHaveLength(6);
      expect(
        [...h.target.querySelectorAll('[data-pin-slot]')].map((cell) =>
          cell.querySelector('.masked-filled') ? '•' : (cell.querySelector('.digit') ?? cell).textContent?.trim(),
        ),
      ).toEqual(Array(6).fill('•'));
      expect(h.target.querySelector('[data-loading-layout]')).toBeNull();
      await h.reply();
      const request = h.requests.at(-1)!;
      expect(request.get('action')).toBe('kiriof_request_pickup_transaction');
      expect(request.get('data[pin]')).toBe('123456');
      expect(request.get('data[payment_method]')).toBe('credit');
      expect(request.getAll('data[order_ids][]')).toEqual(['1']);
      expect(request.get('data[nonce]')).toBe('nonce');
      expect(request.get('data[schedule]')).toMatch(/^\d{4}-\d{2}-\d{2} \d{2}:00:00$/);
      expect(input.getAttribute('aria-invalid')).toBe('true');
      expect(
        h.target.querySelectorAll('.pin-control.invalid [data-pin-slot]'),
      ).toHaveLength(6);
      expect(h.target.querySelector('[role="alert"]')?.textContent?.trim()).toBe('Invalid PIN');
      expect(h.target.querySelector('.banner[data-tone="info"]')).toBeNull();
      expect(submit.querySelector('svg.animate-spin')).toBeNull();
      expect(input.disabled).toBe(false);
      expect(submit.disabled).toBe(false);
      expect(
        (actionButton(h.target, false) as HTMLButtonElement).disabled,
      ).toBe(false);
    } finally {
      await h.cleanup();
    }
  });
  test('WordPress/service envelopes retain a four-billion balance and default to credit', async () => {
    const h = await fixture({ i18n: { creditDescription: 'Sisa Saldo' } });
    try {
      expect(h.target.textContent).toContain('Sisa Saldo 4.000.000.000');
      expect(h.credit().disabled).toBe(false);
      expect(h.credit().checked).toBe(true);
      expect(h.requests[2].get('nonce')).toBe('nonce');
      expect(h.requests[2].has('data[nonce]')).toBe(false);
    } finally {
      await h.cleanup();
    }
  });
  test('known insufficient and no-PIN balances remain visible on disabled cards', async () => {
    for (const options of [{ balance: 40000 }, { balance: 4000000000, hasPin: false }]) {
      const h = await fixture(options);
      try {
        expect(h.credit().disabled).toBe(true);
        expect(
          h.target
            .querySelector(`label[for="${h.credit().id}"]`)
            ?.classList.contains('disabled'),
        ).toBe(true);
        expect(h.target.textContent).toContain(
          `Remaining Credit ${options.balance === 40000 ? '40.000' : '4.000.000.000'}`,
        );
        expect(h.target.textContent).toContain(
          options.hasPin === false ? 'Set a PIN' : 'Insufficient credit',
        );
        const describedBy = h.credit().getAttribute('aria-describedby')!;
        expect(describedBy).toBeTruthy();
        for (const id of describedBy.split(/\s+/)) {
          expect(h.target.ownerDocument.getElementById(id)?.textContent).toContain('Remaining Credit');
        }
        h.credit().click(); await h.settle();
        expect(h.credit().checked).toBe(false);
      } finally {
        await h.cleanup();
      }
    }
  });
  for (const [scenario, options] of Object.entries({
    missing: { missing: true },
    null: { balance: null },
    empty: { balance: '' },
    boolean: { balance: false },
    malformed: { balance: 'not money' },
    infinite: { balance: Infinity },
    negative: { balance: -1 },
    failed: { status: 400 },
    rejected: { reject: true },
  })) {
    test(`unknown balance ${scenario} never becomes zero or eligible even for free pickup`, async () => {
      const h = await fixture({ ...options, fee: 0 });
      try {
        expect(h.credit().disabled).toBe(true);
        expect(h.target.textContent).toContain('Unable to verify credit balance.');
        expect(h.target.textContent).not.toContain('Remaining Credit');
        expect(h.target.querySelector<HTMLInputElement>('input[type="radio"][value="qris"]')?.checked).toBe(
          true,
        );
        h.credit().click(); await h.settle();
        expect(h.credit().checked).toBe(false);
        expect(h.target.querySelector<HTMLInputElement>('input[type="radio"][value="qris"]')?.checked).toBe(true);
        expect(h.requests.some(request => request.get('action') === 'kiriof_request_pickup_transaction')).toBe(false);
      } finally {
        await h.cleanup();
      }
    });
  }
  test('confirmed zero and numeric strings are valid balances', async () => {
    for (const balance of [0, '4000000000.50']) {
      const h = await fixture({ balance, fee: 0 });
      try {
        expect(h.credit().disabled).toBe(false);
        expect(h.target.textContent).toContain('Remaining Credit');
      } finally {
        await h.cleanup();
      }
    }
  });
  test('closing while a balance request is pending ignores the late response', async () => {
    const h = await fixture({ pending: true });
    try {
      expect(h.requests).toHaveLength(3);
      await h.close();
      await h.reply();
      expect(h.target.querySelector('dialog[open]')).toBeNull();
    } finally {
      await h.cleanup();
    }
  });
});
