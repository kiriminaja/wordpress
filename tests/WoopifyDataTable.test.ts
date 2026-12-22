import { afterAll, describe, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const read = (path: string) => readFileSync(join(root, path), 'utf8');
function visit(node: any, callback: (node: any) => void): void {
  if (!node || typeof node !== 'object') return;
  callback(node);
  for (const value of Object.values(node)) {
    if (Array.isArray(value)) value.forEach(child => visit(child, callback));
    else if (value && typeof value === 'object') visit(value, callback);
  }
}

describe('native Woopify table migration boundaries', () => {
  test('registers native column reorder and visibility icons', () => {
    const icons = read('src/lib/woopify-icons.ts');
    expect(icons).toContain("'drag-handle': GripVertical");
    expect(icons).toContain('view: Eye');
    expect(icons).toContain('hide: EyeOff');
  });
  for (const path of ['src/lib/transactions/TransactionsApp.svelte', 'src/lib/payments/PaymentsList.svelte', 'src/lib/pickup-detail/PickupDetail.svelte']) {
    test(`${path} uses the real DataTable without a custom selection column`, () => {
      const source = read(path);
      expect(source).toMatch(/import\s*\{[^}]*\bDataTable\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
      expect(source).not.toMatch(/(?:@tanstack\/|components\/ui\/(?:table|checkbox)|\bselectionCell\b|transaction_id\[\])/);
      const components: any[] = [];
      visit(parse(source, { modern: true }).fragment, node => {
        if (node.type === 'Component') components.push(node);
        if (node.type === 'RegularElement') expect(node.name).not.toBe('table');
      });
      expect(components.filter(node => node.name === 'DataTable')).toHaveLength(1);
      expect(components.filter(node => node.name === 'Checkbox')).toHaveLength(0);
      const table = components.find(node => node.name === 'DataTable');
      for (const prop of ['rowActionsCell', 'rowActionsLabel']) {
        expect(table.attributes.map((attribute: any) => attribute.name)).toContain(prop);
      }
      expect(source).not.toMatch(/id:\s*['"](?:actions|__actions)['"]/);
      expect(source).not.toMatch(/<style\b/);
      const groups = components.filter(node => node.name === 'ButtonGroup' && node.attributes.some((attribute: any) => attribute.name === 'accessibilityLabel'));
      expect(groups.length).toBeGreaterThan(0);
      for (const group of groups) {
        expect(group.attributes.find((attribute: any) => attribute.name === 'gap')?.value?.[0]?.data).toBe('none');
      }
    });
  }

  test('transactions delegate selection, page size and flat presentation to native components', () => {
    const source = read('src/lib/transactions/TransactionsApp.svelte');
    expect(source).toContain('selectable={!readOnly}');
    expect(source).toContain('bind:selectedIds={');
    expect(source).toContain('changeSelection}');
    expect(source).toContain("rowSelectionDisabled={(row) => readOnly || row.selection.disabled || row.deliveryType !== (isInstant ? 'instant' : 'express')}");
    const selection = source.slice(source.indexOf('function changeSelection('), source.indexOf('function openPrintPreview('));
    expect(selection).toContain('selectedIds.has(String(row.id))');
    expect(selection).not.toMatch(/row\.selection|row\.deliveryType|readOnly/);
    expect(source).toContain('showFilterBar={false}');
    expect(source).toContain('{#snippet toolbar()}');
    expect(source).not.toContain('class="grid gap-3"');
    expect(source).toContain('<FilterBar');
    const components: any[] = [];
    visit(parse(source, { modern: true }).fragment, node => {
      if (node.type === 'Component') components.push(node);
    });
    const filterBar = components.find(node => node.name === 'FilterBar');
    const attributes = filterBar.attributes.map((attribute: any) => attribute.name);
    for (const prop of ['viewOptions', 'columns', 'oncolumnschange', 'rowsPerPageLabel', 'rowsPerPageOptions', 'rowsPerPage', 'onrowsperpagechange']) {
      expect(attributes).toContain(prop);
    }
    expect(attributes).not.toContain('actions');
    expect(filterBar.fragment.nodes.filter((node: any) => node.type === 'SnippetBlock')).toHaveLength(0);
    expect(components.filter(node => node.name === 'Select')).toHaveLength(0);
    expect(source).toContain('rowsPerPageOptions={[25, 50, 100, 200]');
    expect(source).toContain("rowsPerPageLabel={bootstrap.i18n.rowsPerPage || 'Rows per page'}");
    expect(source).toContain('rowsPerPage={bootstrap.pagination.perPage}');
    expect(source).toContain('columns={visibleColumns}');
    expect(source).toContain('visible: !column.hidden');
    expect(source).not.toMatch(/courier\.(?:logo|logoUrl)|<img\b|id:\s*['"](?:select|selection|__select)['"]/);
    expect(read('src/lib/payments/PaymentsList.svelte')).toContain('selectable={false}');
  });

  test('transaction selection no longer renders custom native inputs or checkbox wrappers', () => {
    const source = read('src/lib/transactions/TransactionsApp.svelte');
    expect(source).not.toMatch(/<Checkbox\b|<input\b[^>]*type=["']checkbox["']|transaction_id\[\]/);
  });
});

let buildDirectory: string | undefined;
let bundlePromise: Promise<Buffer> | undefined;
afterAll(() => { if (buildDirectory) rmSync(buildDirectory, { recursive: true, force: true }); });
async function buildBundle(): Promise<Buffer> {
  const directory = buildDirectory = mkdtempSync(join(root, 'node_modules', '.woopify-table-build-'));
  writeFileSync(join(directory, 'Host.svelte'), `<script>
    import { DataTable } from '@yan-ad/woopify';
    let selectedIds = $state([]);
    let readOnly = $state(false);
    export function lockSelection() { selectedIds = []; readOnly = true; }
    const data = [{id: 'one', name: 'First'}, {id: 'two', name: 'Second'}, {id: 'disabled', name: 'Disabled'}];
    const columns = [{id: 'name', header: 'Name', sortable: false}];
  </script>
  <DataTable {data} {columns} getRowId={row => row.id} rowSelectionDisabled={row => readOnly || row.id === 'disabled'} bind:selectedIds accessibilityLabel="Native regression table" />
  <output>{JSON.stringify(selectedIds)}</output>`);
  writeFileSync(join(directory, 'entry.ts'), "export {mount, unmount, flushSync} from 'svelte'; export {default as Host} from './Host.svelte';");
  const build = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js',
    target: 'browser', conditions: ['browser'],
    plugins: [{ name: 'real-woopify-table', setup(builder) {
      builder.onResolve({ filter: /^svelte$/ }, () => ({ path: join(root, 'node_modules/svelte/src/index-client.js') }));
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'client' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!build.success) throw new Error(build.logs.join('\n'));
  return readFileSync(join(directory, 'runtime.js'));
}

async function fixture() {
  const directory = mkdtempSync(join(root, 'node_modules', '.woopify-table-runtime-'));
  const window = new happy.Window({ url: 'https://fixture.test' });
  const saved = new Map<string, PropertyDescriptor | undefined>();
  const globals = { window, document: window.document, navigator: window.navigator, Node: window.Node, Element: window.Element, HTMLElement: window.HTMLElement, HTMLButtonElement: window.HTMLButtonElement, HTMLInputElement: window.HTMLInputElement, HTMLSelectElement: window.HTMLSelectElement, HTMLMediaElement: window.HTMLMediaElement, SVGElement: window.SVGElement, DocumentFragment: window.DocumentFragment, Text: window.Text, Comment: window.Comment, Event: window.Event, CustomEvent: window.CustomEvent, KeyboardEvent: window.KeyboardEvent, MutationObserver: window.MutationObserver, ResizeObserver: window.ResizeObserver, getComputedStyle: window.getComputedStyle.bind(window), requestAnimationFrame: window.requestAnimationFrame.bind(window), cancelAnimationFrame: window.cancelAnimationFrame.bind(window) };
  for (const [key, value] of Object.entries(globals)) {
    saved.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
    Object.defineProperty(globalThis, key, { configurable: true, writable: true, value });
  }
  let runtime: any;
  let host: any;
  const target = window.document.createElement('main'); window.document.body.append(target);
  async function cleanup() {
    if (host) await runtime.unmount(host);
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
    host = runtime.mount(runtime.Host, { target });
    async function settle() { for (let i = 0; i < 20; i++) { await Promise.resolve(); runtime.flushSync(); } }
    await settle();
    return { target, settle, cleanup, lockSelection: async () => { host.lockSelection(); await settle(); } };
  } catch (error) { await cleanup(); throw error; }
}

test('real DataTable and FilterBar support native header, partial and cleared selection', async () => {
  const h = await fixture();
  try {
    expect(h.target.querySelector('.filter-bar [role="search"]')).not.toBeNull();
    expect(h.target.querySelector('table[aria-label="Native regression table"]')).not.toBeNull();
    expect(h.target.querySelectorAll('thead th')).toHaveLength(2);
    const header = h.target.querySelector<HTMLInputElement>('thead input[aria-label="Select all rows on this page"]')!;
    const rows = [...h.target.querySelectorAll<HTMLInputElement>('tbody input[type="checkbox"]')];
    expect(rows).toHaveLength(3);
    expect(rows.map(row => row.disabled)).toEqual([false, false, true]);
    rows[2].click(); await h.settle();
    expect(rows[2].checked).toBe(false);
    expect(JSON.parse(h.target.querySelector('output')!.textContent!)).toEqual([]);
    expect(header.checked).toBe(false);
    rows[0].click(); await h.settle();
    expect(header.indeterminate).toBe(true);
    expect(JSON.parse(h.target.querySelector('output')!.textContent!)).toEqual(['one']);
    header.click(); await h.settle();
    expect(header.checked).toBe(true);
    expect(header.indeterminate).toBe(false);
    expect(rows.map(row => row.checked)).toEqual([true, true, false]);
    expect(JSON.parse(h.target.querySelector('output')!.textContent!)).toEqual(['one', 'two']);
    header.click(); await h.settle();
    expect(rows.every(row => !row.checked)).toBe(true);
    expect(header.checked).toBe(false);
    expect(JSON.parse(h.target.querySelector('output')!.textContent!)).toEqual([]);
    await h.lockSelection();
    for (const row of rows) {
      expect(row.disabled).toBe(true);
      expect(row.checked).toBe(false);
      row.click(); await h.settle();
      expect(row.checked).toBe(false);
    }
    expect(JSON.parse(h.target.querySelector('output')!.textContent!)).toEqual([]);
  } finally { await h.cleanup(); }
});
