import { afterAll, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function build() {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.native-pin-build-'));
  writeFileSync(join(directory, 'Host.svelte'), `<script>
    import { PinInput } from '@yan-ad/woopify';
    let value = $state(''), disabled = $state(false), error = $state('');
    let completions = [];
    export function setDisabled(next) { disabled = next; }
    export function setError(next) { error = next; }
    export function clear() { value = ''; }
    export function snapshot() { return { value, completions }; }
  </script>
  <form><PinInput id="native-pin" label="Payment PIN" details="Enter six digits"
    mode="pin" masked characterSet="numeric" length={6} bind:value {disabled} {error}
    oncomplete={(next) => completions.push(next)} /></form>`);
  writeFileSync(join(directory, 'entry.ts'), `export { mount, unmount, flushSync } from 'svelte'; export { default as Host } from './Host.svelte';`);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'], plugins: [{ name: 'native-pin', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!result.success) throw new Error(result.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture() {
  const bytes = await (bundle ??= build());
  const directory = mkdtempSync(join(root, 'node_modules', '.native-pin-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  let runtime: any, host: any;
  const globals = { window, document: window.document, navigator: window.navigator,
    Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement,
    HTMLInputElement: window.HTMLInputElement, HTMLFormElement: window.HTMLFormElement,
    HTMLMediaElement: window.HTMLMediaElement, HTMLButtonElement: window.HTMLButtonElement,
    SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment,
    Text: window.Text, Comment: window.Comment, Event: window.Event,
    CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver,
    getComputedStyle: window.getComputedStyle.bind(window),
  };
  async function settle() { for (let i = 0; i < 12; i++) { await Promise.resolve(); runtime?.flushSync(); } }
  async function cleanup() {
    try { if (host) { await runtime.unmount(host); host = undefined; await settle(); } }
    finally {
      await window.happyDOM.abort();
      for (const [key, descriptor] of saved) {
        if (descriptor) Object.defineProperty(globalThis, key, descriptor);
        else delete (globalThis as any)[key];
      }
      rmSync(directory, { recursive: true, force: true });
    }
  }
  try {
    for (const [key, value] of Object.entries(globals)) {
      saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
      Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
    }
    writeFileSync(join(directory, 'runtime.js'), bytes);
    runtime = await import(join(directory, 'runtime.js'));
    const target = window.document.createElement('main'); window.document.body.append(target);
    host = runtime.mount(runtime.Host, { target }); await settle();
    const input = target.querySelector('input') as HTMLInputElement;
    const slots = () => [...target.querySelectorAll('[data-pin-slot]')].map(node => node.querySelector('.masked-filled') ? '•' : (node.querySelector('.digit') ?? node).textContent?.trim());
    async function type(value: string, position = value.length) {
      input.value = value; input.setSelectionRange(position, position);
      input.dispatchEvent(new window.Event('input', { bubbles: true })); await settle();
    }
    async function paste(text: string) {
      const event = new window.Event('paste', { bubbles: true, cancelable: true });
      Object.defineProperty(event, 'clipboardData', { value: { getData: (format: string) => { expect(format).toBe('text'); return text; } } });
      input.dispatchEvent(event); await settle(); return event;
    }
    return { target, input, slots, type, paste, settle, cleanup, host, window };
  } catch (error) { await cleanup(); throw error; }
}

test('native PIN normalizes numeric input to six digits and renders CSS masks for occupied slots', async () => {
  const h = await fixture(); try {
    expect(h.slots()).toEqual(Array(6).fill(''));
    expect(h.input.type).toBe('password');
    expect(h.input.getAttribute('inputmode')).toBe('numeric');
    expect(h.input.getAttribute('pattern')).toBe('[0-9]{6}');
    expect(h.input.autocomplete).toBe('off');
    h.input.focus();
    for (let count = 1; count <= 6; count++) {
      await h.type('123456'.slice(0, count));
      expect(h.slots()).toEqual([...Array(count).fill('•'), ...Array(6 - count).fill('')]);
    }
    expect(h.host.snapshot().completions).toEqual(['123456']);
    await h.type('a1 2-3b4.5x6789');
    expect(h.input.value).toBe('123456');
    expect(h.host.snapshot().value).toBe('123456');
    expect(h.host.snapshot().completions).toEqual(['123456']);
    expect(h.target.textContent).not.toMatch(/[0-9]/);
    expect(h.slots()).toEqual(Array(6).fill('•'));
    await h.type('letters only');
    expect(h.input.value).toBe('');
    expect(h.slots()).toEqual(Array(6).fill(''));
  } finally { await h.cleanup(); }
});

test('native typing briefly reveals only the latest digit and conceals it on blur, paste or disable', async () => {
  const h = await fixture(); try {
    h.input.focus(); await h.settle();
    for (let count = 1; count <= 6; count++) {
      const value = '123456'.slice(0, count);
      h.input.value = value;
      h.input.setSelectionRange(count, count);
      h.input.dispatchEvent(new h.window.InputEvent('input', {
        bubbles: true, inputType: 'insertText', data: value.at(-1),
      }));
      await h.settle();
      expect(h.input.type).toBe('password');
      expect(h.input.value).toBe(value);
      expect(h.slots()).toEqual([
        ...Array(count - 1).fill('•'), value.at(-1), ...Array(6 - count).fill(''),
      ]);
      expect(h.target.querySelectorAll('[data-pin-slot] .masked-filled')).toHaveLength(count - 1);
      expect(h.target.textContent).not.toContain('123456');
    }
    h.input.blur(); await h.settle();
    expect(h.slots()).toEqual(Array(6).fill('•'));
    h.input.focus(); await h.settle();
    expect(h.slots()).toEqual(Array(6).fill('•'));
    h.input.setSelectionRange(0, 6);
    await h.paste('654321');
    expect(h.input.value).toBe('654321');
    expect(h.slots()).toEqual(Array(6).fill('•'));
    h.input.setSelectionRange(5, 6);
    h.input.value = '654329'; h.input.setSelectionRange(6, 6);
    h.input.dispatchEvent(new h.window.InputEvent('input', {
      bubbles: true, inputType: 'insertText', data: '9',
    }));
    await h.settle();
    expect(h.slots()).toEqual(['•', '•', '•', '•', '•', '9']);
    h.host.setDisabled(true); await h.settle();
    expect(h.input.disabled).toBe(true);
    expect(h.slots()).toEqual(Array(6).fill('•'));
    expect(h.target.textContent).not.toMatch(/[0-9]/);
  } finally { await h.cleanup(); }
});

test('native paste filters, truncates and replaces the selection without exposing digits on navigation or blur', async () => {
  const h = await fixture(); try {
    h.input.focus();
    expect((await h.paste('a12 34-56z789')).defaultPrevented).toBe(true);
    expect(h.input.value).toBe('123456');
    expect(h.host.snapshot().completions).toEqual(['123456']);
    expect(h.slots()).toEqual(Array(6).fill('•'));
    h.input.setSelectionRange(1, 4);
    h.input.dispatchEvent(new h.window.Event('select'));
    await h.settle();
    expect(h.target.querySelectorAll('[data-pin-slot].selected')).toHaveLength(3);
    await h.paste('x98');
    expect(h.input.value).toBe('19856');
    expect(h.input.selectionStart).toBe(3);
    expect(h.slots()).toEqual(['•', '•', '•', '•', '•', '']);
    h.input.setSelectionRange(2, 2);
    h.input.dispatchEvent(new h.window.KeyboardEvent('keyup', { key: 'ArrowLeft', bubbles: true }));
    await h.settle();
    expect(h.target.querySelectorAll('[data-pin-slot].active')).toHaveLength(1);
    expect(h.slots()).toEqual(['•', '•', '•', '•', '•', '']);
    h.input.blur(); await h.settle();
    expect(h.slots()).toEqual(['•', '•', '•', '•', '•', '']);
    expect(h.target.querySelectorAll('[data-pin-slot].active')).toHaveLength(0);
    h.host.clear(); await h.settle();
    expect(h.input.value).toBe(''); expect(h.slots()).toEqual(Array(6).fill(''));
  } finally { await h.cleanup(); }
});

test('native PIN exposes linked labels/details/errors and disabled control rejects paste and bound changes', async () => {
  const h = await fixture(); try {
    expect(h.target.querySelector('label[for="native-pin"]')?.textContent).toBe('Payment PIN');
    expect(h.input.getAttribute('aria-describedby')).toBe('native-pin-details');
    expect(h.target.querySelector('#native-pin-details')?.textContent).toBe('Enter six digits');
    expect(h.input.hasAttribute('aria-invalid')).toBe(false);
    await h.type('123');
    h.host.setDisabled(true); await h.settle();
    expect(h.input.disabled).toBe(true);
    expect(h.target.querySelector('.field.disabled')).not.toBeNull();
    expect((await h.paste('456789')).defaultPrevented).toBe(false);
    expect(h.host.snapshot().value).toBe('123');
    // Synthetic input is dispatched intentionally to verify the handler's own guard.
    await h.type('654321'); expect(h.host.snapshot().value).toBe('123');
    h.host.setDisabled(false); h.host.setError('PIN rejected'); await h.settle();
    expect(h.input.disabled).toBe(false);
    expect(h.input.getAttribute('aria-invalid')).toBe('true');
    expect(h.input.getAttribute('aria-describedby')).toBe('native-pin-error');
    expect(h.target.querySelector('#native-pin-error')?.textContent).toBe('PIN rejected');
    expect(h.target.querySelector('.details.is-error')?.getAttribute('aria-live')).toBe('polite');
    expect(h.target.querySelector('.pin-control.invalid')).not.toBeNull();
    h.host.setError(''); h.host.clear(); await h.settle();
    expect(h.input.hasAttribute('aria-invalid')).toBe(false);
    expect(h.input.getAttribute('aria-describedby')).toBe('native-pin-details');
    expect(h.input.value).toBe('');
  } finally { await h.cleanup(); }
});

test('legacy PIN and Alert adapters stay removed and production uses the native numeric masked PIN', () => {
  for (const path of ['src/lib/payments/CreditPinInput.svelte', 'src/lib/components/ui/input-otp', 'src/lib/components/ui/alert']) {
    expect(existsSync(join(root, path))).toBe(false);
  }
  const sources: string[] = [];
  function visit(directory: string) {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
      const path = join(directory, entry.name);
      if (entry.isDirectory()) visit(path);
      else if (/\.(svelte|ts|js)$/.test(entry.name)) sources.push(readFileSync(path, 'utf8'));
    }
  }
  visit(join(root, 'src'));
  for (const source of sources) {
    expect(source).not.toMatch(/CreditPinInput|components\/ui\/(?:input-otp|alert)|<Alert[.\s>]/);
  }
  for (const name of ['InstantProcessDialog', 'RequestPickupDialog']) {
    const source = readFileSync(join(root, `src/lib/transactions/${name}.svelte`), 'utf8');
    expect(source).toMatch(/import\s*\{[^}]*PinInput[^}]*\}\s*from\s*'@yan-ad\/woopify'/);
    const pin = source.match(/<PinInput\s[\s\S]*?\/>/)?.[0] ?? '';
    expect(pin).toContain('length={6}'); expect(pin).toContain('mode="pin"');
    expect(pin).toMatch(/\smasked\s/); expect(pin).toContain('characterSet="numeric"');
    expect(pin).toContain('bind:value={pin}');
  }
});
