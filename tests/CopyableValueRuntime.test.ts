import { afterAll, describe, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const source = readFileSync(join(root, 'src/lib/ui/CopyableValue.svelte'), 'utf8');
let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.copyable-build-'));
  writeFileSync(join(directory, 'entry.ts'), `export {mount, unmount, flushSync} from 'svelte'; export {default as CopyableValue} from '${join(root, 'src/lib/ui/CopyableValue.svelte')}';`);
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'copyable-real-controls', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code,
        loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture(props: { value?: string; copyable?: boolean } = {}) {
  const directory = mkdtempSync(join(root, 'node_modules', '.copyable-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { HTMLAnchorElement: window.HTMLAnchorElement, window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  const originalTimeout = globalThis.setTimeout;
  const originalClearTimeout = globalThis.clearTimeout;
  const timers = new Map<object, () => void>();
  let scheduled = 0;
  // Only the component's feedback timer is controlled; Svelte/Happy DOM keep real scheduling.
  globalThis.setTimeout = ((callback: () => void, delay?: number, ...args: any[]) => {
    if (delay !== 1600) return originalTimeout(callback, delay, ...args);
    const token = {};
    timers.set(token, callback);
    scheduled++;
    return token;
  }) as typeof setTimeout;
  globalThis.clearTimeout = ((token: any) => {
    if (!timers.delete(token)) originalClearTimeout(token);
  }) as typeof clearTimeout;
  let runtime: any;
  let host: any;
  const target = window.document.createElement('main');
  window.document.body.append(target);
  async function destroy() { if (host) { await runtime.unmount(host); host = undefined; } }
  async function cleanup() {
    await destroy();
    globalThis.setTimeout = originalTimeout;
    globalThis.clearTimeout = originalClearTimeout;
    window.happyDOM.abort();
    for (const [key, descriptor] of saved) {
      if (descriptor) Object.defineProperty(globalThis, key, descriptor);
      else delete (globalThis as any)[key];
    }
    rmSync(directory, { recursive: true, force: true });
  }
  try {
    writeFileSync(join(directory, 'runtime.js'), await (bundlePromise ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    host = runtime.mount(runtime.CopyableValue, { target, props: { label: 'Tracking', value: 'RAW-123', copyLabel: 'Copy tracking', copiedLabel: 'Tracking copied', ...props } });
    async function settle() { for (let i = 0; i < 12; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    const button = () => target.querySelector('button')!;
    const status = () => target.querySelector('[role="status"]')!;
    const clipboard = (writeText: (text: string) => Promise<void>) => Object.defineProperty(window.navigator, 'clipboard', { configurable: true, value: { writeText } });
    return { window, target, button, status, clipboard, settle, destroy, cleanup, timers, scheduled: () => scheduled,
      expire: async () => { const callbacks = [...timers.values()]; timers.clear(); callbacks.forEach((callback) => callback()); await settle(); },
    };
  } catch (error) { await cleanup(); throw error; }
}

function expectClipboard(h: Awaited<ReturnType<typeof fixture>>) {
  expect(h.button().classList.contains('woopify-button')).toBe(true);
  expect(h.button().type).toBe('button');
  expect(h.button().getAttribute('aria-label')).toBe('Copy tracking');
  expect(h.button().querySelector('svg.lucide-clipboard')).not.toBeNull();
  expect(h.button().querySelector('svg.lucide-check')).toBeNull();
  expect(h.status().textContent).toBe('');
}

function expectSuccess(h: Awaited<ReturnType<typeof fixture>>) {
  expect(h.button().getAttribute('aria-label')).toBe('Tracking copied');
  const icon = h.button().querySelector('svg.lucide-check');
  expect(icon).not.toBeNull();
  expect(h.button().getAttribute('data-icon-only')).toBe('true');
  expect(h.button().querySelector('svg.lucide-clipboard')).toBeNull();
  expect(h.status().textContent).toBe('Tracking copied');
}

describe('CopyableValue compiled with real Woopify Button, Icon and Lucide (Happy DOM, not layout E2E)', () => {
  test('copies the exact raw value, announces success, changes SVG and resets feedback on its timer', async () => {
    const raw = '  <tracking>& "123"\n\t🛵  ';
    const h = await fixture({ value: raw });
    try {
      const writes: string[] = [];
      h.clipboard(async (value) => { writes.push(value); });
      expect(h.target.querySelector('[data-copy-value]')?.textContent).toBe(raw);
      expectClipboard(h);
      h.button().click(); await h.settle();
      expect(writes).toEqual([raw]);
      expectSuccess(h);
      expect(h.timers.size).toBe(1);
      h.button().click(); await h.settle();
      expect(writes).toEqual([raw, raw]);
      expect(h.scheduled()).toBe(2);
      expect(h.timers.size).toBe(1);
      await h.expire();
      expectClipboard(h);
    } finally { await h.cleanup(); }
  });

  for (const outcome of ['success', 'false', 'throw'] as const) {
    test(`clipboard rejection falls back to execCommand (${outcome}), removes textarea and restores focus`, async () => {
      const raw = ' \nFallback & <raw>\t ';
      const h = await fixture({ value: raw });
      try {
        h.clipboard(async () => { throw new Error('Clipboard denied'); });
        const focus = h.window.document.createElement('input');
        h.window.document.body.append(focus); focus.focus();
        const calls: string[] = [];
        let temporary: HTMLTextAreaElement | null = null;
        (h.window.document as any).execCommand = (command: string) => {
          calls.push(command);
          temporary = h.window.document.querySelector('textarea');
          expect(temporary?.value).toBe(raw);
          expect(temporary?.isConnected).toBe(true);
          temporary?.focus();
          if (outcome === 'throw') throw new Error('Copy denied');
          return outcome === 'success';
        };
        h.button().click(); await h.settle();
        expect(calls).toEqual(['copy']);
        expect(temporary).not.toBeNull();
        expect((temporary as HTMLTextAreaElement | null)?.isConnected).toBe(false);
        expect(h.window.document.querySelector('textarea')).toBeNull();
        expect(h.window.document.activeElement).toBe(focus);
        if (outcome === 'success') { expectSuccess(h); expect(h.timers.size).toBe(1); }
        else { expectClipboard(h); expect(h.scheduled()).toBe(0); }
      } finally { await h.cleanup(); }
    });
  }

  for (const props of [{ value: '' }, { copyable: false }]) {
    test(`does not expose a copy action for ${JSON.stringify(props)}`, async () => {
      const h = await fixture(props);
      try {
        expect(h.target.querySelector('button')).toBeNull();
        expect(h.target.querySelector('[role="status"]')).toBeNull();
        expect(h.target.querySelector('[data-copy-value]')?.textContent).toBe(props.value === '' ? '—' : 'RAW-123');
        expect(h.scheduled()).toBe(0);
      } finally { await h.cleanup(); }
    });
  }

  test('destruction while clipboard is pending cannot mutate detached feedback or schedule a timer', async () => {
    const h = await fixture();
    try {
      let complete!: () => void;
      let calls = 0;
      h.clipboard(() => { calls++; return new Promise<void>((resolve) => { complete = resolve; }); });
      const button = h.button();
      const status = h.status();
      button.click(); await h.settle();
      expect(calls).toBe(1);
      expectClipboard(h);
      await h.destroy();
      complete(); await h.settle();
      expect(h.target.querySelector('button')).toBeNull();
      expect(button.getAttribute('aria-label')).toBe('Copy tracking');
      expect(status.textContent).toBe('');
      expect(h.scheduled()).toBe(0);
      expect(h.timers.size).toBe(0);
    } finally { await h.cleanup(); }
  });

  test('destruction clears an existing success reset timer', async () => {
    const h = await fixture();
    try {
      h.clipboard(async () => {});
      h.button().click(); await h.settle();
      expectSuccess(h);
      expect(h.timers.size).toBe(1);
      await h.destroy();
      expect(h.timers.size).toBe(0);
    } finally { await h.cleanup(); }
  });
});

describe('CopyableValue utility-only floating action contract', () => {
  test('keeps plain text, hover/focus/touch gradient wrapper and supported native control props', () => {
    const ast = parse(source, { modern: true });
    const nodes: any[] = [];
    function visit(node: any) {
      if (!node || typeof node !== 'object') return;
      nodes.push(node);
      for (const value of Object.values(node)) {
        if (Array.isArray(value)) value.forEach(visit);
        else if (value && typeof value === 'object') visit(value);
      }
    }
    visit(ast.fragment);
    const button = nodes.find((node) => node.type === 'Component' && node.name === 'Button');
    expect(button).toBeDefined();
    expect(button.attributes.map((attribute: any) => attribute.name)).not.toContain('class');
    expect(button.attributes.map((attribute: any) => attribute.name)).not.toContain('style');
    expect(button.attributes.map((attribute: any) => attribute.name)).not.toContain('tone');
    expect(source).toContain('icon={copied ? Check : Clipboard}');
    expect(button.fragment.nodes).toHaveLength(0);
    expect(source).toContain('data-copy-value class="whitespace-nowrap"');
    expect(nodes.some((node) => node.type === 'Component' && node.name === 'Tooltip')).toBe(false);
    expect(nodes.some((node) => node.type === 'RegularElement' && node.name === 'code')).toBe(false);
    const text = nodes.find((node) => node.type === 'RegularElement' && node.attributes?.some((attribute: any) => attribute.name === 'data-copy-value'));
    expect(text?.name).toBe('span');
    const classes = nodes.filter((node) => node.type === 'RegularElement').flatMap((node) => node.attributes ?? []).filter((attribute) => attribute.name === 'class').map((attribute) => attribute.value?.[0]?.data ?? '');
    expect(classes.some((value) => value.includes('group/copy') && value.includes('relative'))).toBe(true);
    const wrapper = classes.find((value) => value.includes('absolute')) ?? '';
    for (const token of ['absolute', 'inset-y-0', 'right-0', 'bg-linear-to-r', 'from-transparent', 'to-background', 'opacity-0', 'pointer-events-none', 'group-hover/copy:opacity-100', 'group-hover/copy:pointer-events-auto', 'group-focus-within/copy:opacity-100', 'group-focus-within/copy:pointer-events-auto', '[@media(hover:none)]:opacity-100', '[@media(hover:none)]:pointer-events-auto']) expect(wrapper.split(' ')).toContain(token);
    expect(source).not.toContain('<style');
    const css = readFileSync(join(root, 'src/styles/admin-list.css'), 'utf8');
    expect(css).not.toMatch(/copyable|copy-value|copy-action|copy-button/i);
  });
});
