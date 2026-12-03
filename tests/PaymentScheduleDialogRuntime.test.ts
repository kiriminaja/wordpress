import { expect, setSystemTime, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { installNativeDialog, escapeNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');

test('rescheduling filters expired API slots and rechecks full-hour API selections at submit', async () => {
  const directory = mkdtempSync(join(root, 'node_modules', '.reschedule-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const requests: URLSearchParams[] = [];
  let runtime: any;
  let host: any;
  let finishSubmission!: () => void;
  setSystemTime(new Date('2026-09-30T09:00:00+07:00'));
  try {
    const globals = {
      window,
      document: window.document,
      navigator: window.navigator,
      Node: window.Node,
      Element: window.Element,
      HTMLElement: window.HTMLElement,
      HTMLButtonElement: window.HTMLButtonElement,
      HTMLInputElement: window.HTMLInputElement,
      HTMLSelectElement: window.HTMLSelectElement,
      HTMLMediaElement: window.HTMLMediaElement,
      SVGElement: window.SVGElement,
      DocumentFragment: window.DocumentFragment,
      CustomEvent: window.CustomEvent,
      MutationObserver: window.MutationObserver,
      ResizeObserver: window.ResizeObserver,
      getComputedStyle: window.getComputedStyle.bind(window),
      requestAnimationFrame: window.requestAnimationFrame.bind(window),
      cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
      Text: window.Text,
      Comment: window.Comment,
      Event: window.Event,
      fetch: async (_url: string, options: any) => {
        requests.push(new URLSearchParams(options.body));
        if (requests.length > 1) await new Promise<void>((resolve) => { finishSubmission = resolve; });
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: {
              status: 200,
              data: {
                schedules: [
                  '2026-09-30 08:00:00',
                  '2026-09-30 10:00:00',
                  '2026-09-30 21:00:00',
                  '2026-10-08 10:00:00',
                  '2026-09-30 11:30:00',
                ].map((clock) => ({ clock, label: clock })),
                transaction_summary: { order_id: '42' },
              },
            },
          }),
        };
      },
    };
    for (const [key, value] of Object.entries(globals)) {
      saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
      Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
    }
    const put = (name: string, source: string) => writeFileSync(join(directory, name), source);
    let source = readFileSync(join(root, 'src/lib/payments/PaymentScheduleDialog.svelte'), 'utf8');
    for (const [from, to] of Object.entries({
      '$lib/transactions/pickup-schedule': join(root, 'src/lib/transactions/pickup-schedule.ts'),
      './payment-request': join(root, 'src/lib/payments/payment-request.ts'),
    }))
      source = source.replace(`'${from}'`, `'${to}'`);
    put('Production.svelte', source);
    put(
      'entry.ts',
      `export {mount, unmount, flushSync} from 'svelte'; export {default as Component} from './Production.svelte';`,
    );
    const result = await Bun.build({
      entrypoints: [join(directory, 'entry.ts')],
      outdir: directory,
      naming: 'runtime.js',
      target: 'browser',
      conditions: ['browser'],
      plugins: [
        {
          name: 'svelte',
          setup(builder) {
            builder.onResolve({ filter: /^\$lib\/utils(?:\.js)?$/ }, () => ({ path: join(root, 'src/lib/utils.ts') }));
            builder.onResolve({ filter: /^svelte$/ }, () => ({
              path: join(root, 'node_modules/svelte/src/index-client.js'),
            }));
            builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
              contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code,
              loader: 'js',
            }));
            builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
              contents: compile(path.endsWith('/woopify/dist/components/feedback/Spinner.svelte') ? '<span aria-hidden="true"></span>' : readFileSync(path, 'utf8'), { filename: path, generate: 'client' })
                .js.code,
              loader: 'js',
            }));
          },
        },
      ],
    });
    if (!result.success) throw new Error(result.logs.join('\n'));
    runtime = await import(join(directory, 'runtime.js'));
    const target = window.document.createElement('main');
    window.document.body.append(target);
    host = runtime.mount(runtime.Component, {
      target,
      props: { open: true, pickupNumber: 'P1', ajaxUrl: '/ajax', nonce: 'nonce', i18n: {} },
    });
    async function settle() {
      for (let i = 0; i < 20; i++) {
        await Promise.resolve();
        runtime.flushSync();
      }
    }
    await settle();
    expect([...target.querySelectorAll('input')].map((input) => input.value)).toEqual([
      '2026-09-30 10:00:00',
      '2026-09-30 21:00:00',
    ]);
    const group = target.querySelector('fieldset[role="radiogroup"]')!;
    expect(group.getAttribute('data-variant')).toBe('card');
    const radios = [...group.querySelectorAll<HTMLInputElement>('input[type="radio"]')];
    expect(radios.every(radio => radio.required)).toBe(true);
    expect(radios[0].checked).toBe(true);
    expect(radios[0].closest('label')?.querySelector('.check-icon svg.lucide-circle-check')).not.toBeNull();
    expect(radios[1].closest('label')?.querySelector('.check-icon svg')).toBeNull();
    radios[1].click(); await settle();
    expect(radios[1].checked).toBe(true);
    expect(radios[1].closest('label')?.querySelector('.check-icon svg.lucide-circle-check')).not.toBeNull();
    expect(radios[0].closest('label')?.querySelector('.check-icon svg')).toBeNull();
    radios[0].click(); await settle();
    setSystemTime(new Date('2026-09-30T09:00:01+07:00'));
    (Array.from(target.querySelectorAll('button')).at(-1) as HTMLButtonElement).click();
    await settle();
    expect(requests).toHaveLength(1);
    expect(target.querySelector('[role="alert"]')?.textContent).toContain('no longer available');
    expect([...target.querySelectorAll('input')].map((input) => input.value)).toEqual([
      '2026-09-30 21:00:00',
    ]);
    (Array.from(target.querySelectorAll('button')).at(-1) as HTMLButtonElement).click();
    await settle();
    expect(requests).toHaveLength(2);
    expect(requests[1].get('data[schedule]')).toBe('2026-09-30 21:00:00');
    expect((target.querySelector('input[type="radio"]') as HTMLInputElement).disabled).toBe(true);
    const dialog = target.querySelector('dialog[open]')!;
    expect(dialog.querySelector('h1')?.textContent).toBe('Schedule for Pickup');
    (dialog.querySelector('header button') as HTMLButtonElement).click();
    await settle();
    expect(target.querySelector('dialog[open]') === dialog).toBe(true);
    escapeNativeDialog(dialog);
    await settle();
    expect(target.querySelector('dialog[open]') === dialog).toBe(true);
    finishSubmission();
    await settle();
  } finally {
    if (host) await runtime.unmount(host);
    window.happyDOM.abort();
    for (const [key, descriptor] of saved) {
      if (descriptor) Object.defineProperty(globalThis, key, descriptor);
      else delete (globalThis as any)[key];
    }
    setSystemTime();
    rmSync(directory, { recursive: true, force: true });
  }
});
