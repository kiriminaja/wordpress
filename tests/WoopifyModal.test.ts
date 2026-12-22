import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';
import { escapeNativeDialog, installNativeDialog } from './helpers/native-dialog';

const root = resolve(import.meta.dir, '..');
let buildDirectory: string | undefined;
let bundle: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });

async function buildBundle() {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-modal-build-'));
  writeFileSync(join(directory, 'Host.svelte'), `
<script lang="ts">
  import { Button, Modal } from '@yan-ad/woopify';
  let open = $state(false);
  let busy = $state(false);
  import { guardModalDismissal } from '../../src/lib/ui/modal-dismissal';
  guardModalDismissal('native-modal', () => busy);
  let saves = $state(0);
  export function setBusy(value: boolean) { busy = value; }
</script>
<Button commandFor="native-modal" command="--show">Open native modal</Button>
<Modal id="native-modal" bind:open={() => open, (next) => { if (!busy) open = next; }} heading="Native heading" size="small">
  <p>Native body</p>
  {#snippet secondaryActions()}<Button variant="secondary" disabled={busy} onclick={() => { open = false; }}>Cancel</Button>{/snippet}
  {#snippet primaryAction()}<Button variant="primary" disabled={busy} onclick={() => { saves++; }}>Save</Button>{/snippet}
</Modal>
<output>{saves}</output>
`);
  writeFileSync(join(directory, 'entry.ts'), "export {mount, unmount, flushSync} from 'svelte'; export {default as App} from './Host.svelte';");
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'real-native-modal', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({ contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({ contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js' }));
    } }],
  });
  if (!result.success) throw new Error(result.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture() {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-modal-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test/wp-admin/' });
  installNativeDialog(window);
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = {
    window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element,
    HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLMediaElement: window.HTMLMediaElement,
    SVGElement: window.SVGElement,
    DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event,
    CustomEvent: window.CustomEvent, MutationObserver: window.MutationObserver,
    getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window),
    cancelAnimationFrame: window.cancelAnimationFrame.bind(window),
  };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  let runtime: any;
  let app: any;
  async function cleanup() {
    try { if (app) await runtime.unmount(app); window.happyDOM.abort(); }
    finally {
      for (const [key, descriptor] of saved) {
        if (descriptor) Object.defineProperty(globalThis, key, descriptor);
        else delete (globalThis as any)[key];
      }
      rmSync(directory, { recursive: true, force: true });
    }
  }
  try {
    writeFileSync(join(directory, 'runtime.js'), await (bundle ??= buildBundle()));
    runtime = await import(join(directory, 'runtime.js'));
    const target = window.document.createElement('main');
    window.document.body.append(target);
    app = runtime.mount(runtime.App, { target });
    async function settle() { for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    const trigger = target.querySelector<HTMLButtonElement>('button[data-command-for]')!;
    const dialog = () => target.querySelector<HTMLDialogElement>('dialog[open]');
    async function open() { trigger.focus(); trigger.click(); await settle(); }
    return { window, target, app, settle, trigger, dialog, open, cleanup };
  } catch (error) { await cleanup(); throw error; }
}

describe('native Woopify Modal migration', () => {
  test('all production modal consumers import Modal directly without adapters or presentation overrides', () => {
    expect(existsSync(join(root, 'src/lib/ui/KiriofDialog.svelte'))).toBe(false);
    expect(existsSync(join(root, 'src/lib/ui/dialog'))).toBe(false);
    const consumers: string[] = [];
    for (const file of readdirSync(join(root, 'src'), { recursive: true })) {
      if (typeof file !== 'string' || !file.endsWith('.svelte')) continue;
      const source = readFileSync(join(root, 'src', file), 'utf8');
      expect(source).not.toMatch(/KiriofDialog|from\s+['"][^'"]*ui\/dialog/);
      const modals = [...source.matchAll(/<Modal\b([\s\S]*?)>/g)];
      if (!modals.length) continue;
      consumers.push(file);
      expect(source).toMatch(/import\s*\{[^}]*\bModal\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
      for (const [, props] of modals) expect(props).not.toMatch(/\b(?:class|style|className|contentClass|headerClass|footerClass)\s*=/);
    }
    expect(consumers.length).toBeGreaterThanOrEqual(11);
    const plugin = readFileSync(join(root, 'src/lib/ui/PluginUpdateDialog.svelte'), 'utf8');
    expect(plugin).toMatch(/<Button\b[\s\S]*?commandFor=\{modalId\}[\s\S]*?command="--show"[\s\S]*?>\s*<Badge\b/);
  });

  test('native command opening renders the labelled heading, real action buttons, and restores trigger focus', async () => {
    const h = await fixture();
    try {
      expect(h.dialog()).toBeNull();
      await h.open();
      const dialog = h.dialog()!;
      expect(dialog.id).toBe(h.trigger.getAttribute('data-command-for'));
      expect(dialog.getAttribute('data-size')).toBe('small');
      const heading = dialog.querySelector('header h1')!;
      expect(heading.textContent).toBe('Native heading');
      expect(dialog.getAttribute('aria-labelledby')).toBe(heading.id);
      expect(dialog.querySelector('.body')?.textContent).toBe('Native body');
      expect(dialog.contains(h.window.document.activeElement)).toBe(true);
      const actions = [...dialog.querySelectorAll<HTMLButtonElement>('footer button')];
      expect(actions.map((button) => button.textContent?.trim())).toEqual(['Cancel', 'Save']);
      expect(actions.map((button) => button.getAttribute('data-variant'))).toEqual(['secondary', 'primary']);
      actions[1].click(); await h.settle();
      expect(h.target.querySelector('output')?.textContent).toBe('1');
      expect(h.dialog()).not.toBeNull();
      actions[0].click(); await h.settle();
      expect(h.dialog()).toBeNull();
      expect(h.window.document.activeElement).toBe(h.trigger);
      await h.open();
      h.dialog()!.querySelector<HTMLButtonElement>('header button')!.click(); await h.settle();
      expect(h.dialog()).toBeNull();
      expect(h.window.document.activeElement).toBe(h.trigger);
    } finally { await h.cleanup(); }
  });

  test('native Escape cancellation closes the modal and restores focus', async () => {
    const h = await fixture();
    try {
      await h.open();
      escapeNativeDialog(h.dialog()!);
      await h.settle();
      expect(h.dialog()).toBeNull();
      expect(h.window.document.activeElement).toBe(h.trigger);
    } finally { await h.cleanup(); }
  });

  // Escape closes the native element before the guarded binding can reject it;
  // the header action, unlike Escape, goes through the binding before closing.
  for (const method of ['header', 'Escape']) {
    const check = test;
    check(`busy guarded binding must reject native ${method} close`, async () => {
      const h = await fixture();
      try {
        await h.open();
        h.app.setBusy(true); await h.settle();
        for (const action of h.dialog()!.querySelectorAll<HTMLButtonElement>('footer button')) {
          expect(action.disabled).toBe(true);
        }
        if (method === 'header') h.dialog()!.querySelector<HTMLButtonElement>('header button')!.click();
        else escapeNativeDialog(h.dialog()!);
        await h.settle();
        expect(h.dialog()).not.toBeNull();
      } finally { await h.cleanup(); }
    });
  }
});
