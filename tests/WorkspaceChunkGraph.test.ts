import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { gzipSync } from 'node:zlib';

type ManifestChunk = {
  file: string;
  imports?: string[];
  dynamicImports?: string[];
  css?: string[];
  assets?: string[];
  isEntry?: boolean;
  isDynamicEntry?: boolean;
};

type Manifest = Record<string, ManifestChunk>;

const root = resolve(import.meta.dir, '..');
const entry = 'src/entries/admin-workspace.ts';
const layout = 'src/lib/workspace/AdminLayout.svelte';
const calendar = 'src/lib/ui/DateRangePanel.svelte';
const routes = [
  {
    name: 'transactions',
    key: 'src/lib/transactions/TransactionsApp.svelte',
    gzipBudget: 170_000,
    dialogs: [
      'src/lib/transactions/InstantProcessDialog.svelte',
      'src/lib/transactions/RequestPickupDialog.svelte',
      'src/lib/transactions/TransactionActionDialogs.svelte',
      'src/lib/transactions/InstantOperationDialog.svelte',
      'src/lib/ui/PrintPreviewDialog.svelte',
    ],
  },
  {
    name: 'payments',
    key: 'src/lib/payments/PaymentsList.svelte',
    gzipBudget: 130_000,
    dialogs: [
      'src/lib/payments/PaymentScheduleDialog.svelte',
      'src/lib/payments/ScanToPayDialog.svelte',
      'src/lib/payments/InstantScanToPayDialog.svelte',
    ],
  },
  {
    name: 'transaction detail',
    key: 'src/lib/transaction-detail/TransactionDetail.svelte',
    gzipBudget: 125_000,
    dialogs: [
      'src/lib/transactions/TransactionActionDialogs.svelte',
      'src/lib/transactions/InstantOperationDialog.svelte',
      'src/lib/ui/PrintPreviewDialog.svelte',
    ],
  },
];

let outputDirectory: string;
let manifest: Manifest;

test('workspace statically owns its persistent layout rather than loading per-route chrome', () => {
  const workspace = readFileSync(resolve(root, entry), 'utf8');
  expect(workspace).toContain("import AdminLayout from '../lib/workspace/AdminLayout.svelte'");
  const source = readFileSync(resolve(root, layout), 'utf8');
  expect(source).toContain("from '@yan-ad/woopify'");
  expect(source.match(/<AppRoot\b/g) ?? []).toHaveLength(1);
  expect(source).not.toContain('{#key page.key}');
  expect(source).toContain('{#each outlet ? [outlet] : [] as route (route.key)}');
  expect(source).toContain('<PageComponent bind:this={pageInstance} {...route.props} />');
  expect(source).not.toContain('{...outlet.props}');
});

function chunk(key: string): ManifestChunk {
  const result = manifest[key];
  if (!result) {
    throw new Error(`Production manifest is missing chunk: ${key}`);
  }
  return result;
}

function graph(roots: string[], includeDynamic = false): Set<string> {
  const visited = new Set<string>();
  const pending = [...roots];
  while (pending.length > 0) {
    const key = pending.pop()!;
    if (visited.has(key)) continue;
    const current = chunk(key);
    visited.add(key);
    pending.push(...(current.imports ?? []));
    if (includeDynamic) pending.push(...(current.dynamicImports ?? []));
  }
  return visited;
}

beforeAll(() => {
  outputDirectory = mkdtempSync(resolve(root, 'node_modules/.workspace-chunk-test-'));
  // Use Node, not process.execPath: this suite runs under Bun.
  execFileSync(
    'node',
    [
      resolve(root, 'node_modules/vite/bin/vite.js'),
      'build',
      '--config',
      'vite.config.ts',
      '--outDir',
      outputDirectory,
      '--manifest',
      'workspace-manifest.json',
    ],
    {
      cwd: root,
      env: { ...process.env, NODE_ENV: 'production' },
      timeout: 60_000,
      maxBuffer: 10 * 1024 * 1024,
      stdio: 'pipe',
    },
  );
  manifest = JSON.parse(readFileSync(resolve(outputDirectory, 'workspace-manifest.json'), 'utf8'));
}, 60_000);

afterAll(() => {
  if (outputDirectory) rmSync(outputDirectory, { recursive: true, force: true });
});

test('no chunk imports an entry, which WordPress loads from a different ?ver= URL', () => {
  const entries = new Set(Object.keys(manifest).filter((key) => manifest[key].isEntry));
  expect(entries.has(entry)).toBe(true);
  for (const [key, current] of Object.entries(manifest)) {
    const imported = (current.imports ?? []).filter((dependency) => entries.has(dependency));
    expect({ key, imported }).toEqual({ key, imported: [] });
  }
});

test('only entry styles keep fixed names; chunk styles carry a content hash', () => {
  const entryStyles = new Set(
    Object.values(manifest).filter((current) => current.isEntry).flatMap((current) => [
      ...(current.css ?? []),
      ...(current.file.endsWith('.css') ? [current.file] : []),
    ]),
  );
  expect([...entryStyles].filter((file) => !file.startsWith('assets/')).sort()).toEqual([
    'kiriminaja-admin-workspace.css',
    'kiriminaja-kiriof-component.css',
    'kiriminaja-kiriof-var.css',
    'kiriminaja-onboarding-progress.css',
  ]);
  const chunkStyles = Object.values(manifest)
    .filter((current) => !current.isEntry)
    .flatMap((current) => current.css ?? []);
  expect(chunkStyles.length).toBeGreaterThan(0);
  for (const file of chunkStyles) expect(file).toMatch(/^assets\/[\w-]+-[\w-]{8}\.css$/);
});

test('small islands load the Svelte runtime without the workspace shell', () => {
  for (const island of ['src/entries/order-metabox.ts', 'src/entries/coupon-panels.ts']) {
    const files = [...graph([island])].map((key) => chunk(key).file);
    expect(files).toHaveLength(2);
    expect(files.some((file) => file.startsWith('assets/svelte-'))).toBe(true);
  }
});

test('onboarding defers step widgets and Google code outside its full static entry graph', () => {
  const initial = graph(['src/entries/onboarding-progress.ts']);
  const files = new Set([...initial].map((key) => chunk(key).file));
  for (const key of [
    'src/lib/couriers/CourierServicePicker.svelte',
    'src/lib/onboarding/SubdistrictCombobox.svelte',
    'src/buyer/map/providers.ts',
  ]) {
    expect(chunk(key).isDynamicEntry).toBe(true);
    expect(files.has(chunk(key).file)).toBe(false);
  }
  const gzipBytes = [...files].reduce(
    (total, file) =>
      total + gzipSync(readFileSync(resolve(outputDirectory, file)), { level: 9 }).length,
    0,
  );
  expect(gzipBytes).toBeLessThan(110_000);
  expect(files.size).toBeLessThanOrEqual(16);
});

describe('Settings production chunk graph', () => {
  test('keeps the root within its initial JavaScript budget', () => {
    const initial = graph([entry, 'src/lib/SettingsRoot.svelte']);
    const files = new Set([...initial].map((key) => chunk(key).file));
    const bytes = [...files].reduce(
      (total, file) => total + gzipSync(readFileSync(resolve(outputDirectory, file)), { level: 9 }).length,
      0,
    );
    // Measure the entire entry + route static closure, including persistent chrome.
    // Moving AppRoot to AdminLayout must not exempt its bytes from this budget.
    expect(files.size).toBeLessThanOrEqual(12);
    expect(bytes).toBeLessThan(81_500);
  });

  test('uses the shared Woopify connection button without the bits-ui button dependency', () => {
    const source = readFileSync(resolve(root, 'src/lib/settings/AccountSection.svelte'), 'utf8');
    const settingsRoot = readFileSync(resolve(root, 'src/lib/SettingsRoot.svelte'), 'utf8');
    expect(source).not.toContain("from 'bits-ui'");
    expect(source).toMatch(/import\s*\{[^}]*\bButton\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
    expect(source).toContain('<Button type="submit"');
    expect(source).toContain('void updateConnection()');
    expect(source).toContain('<PasswordField');
    expect(source).toContain('connected ? bootstrap.i18n.updateConnection : bootstrap.i18n.connect');
    expect(settingsRoot).not.toContain('<PasswordField');
    expect(settingsRoot).not.toContain('void connect()');
  });
});

test('keeps shared JavaScript chunks below the single-merger gzip budget', () => {
  const shared = Object.values(manifest).filter(
    (current) => !current.isEntry && !current.isDynamicEntry && current.file.endsWith('.js'),
  );
  expect(shared.length).toBeGreaterThan(0);
  for (const current of shared) {
    const bytes = gzipSync(readFileSync(resolve(outputDirectory, current.file)), { level: 9 }).length;
    // Native settings layout measured 35,334 gzip bytes in the largest shared chunk.
    expect(bytes).toBeLessThan(36_000);
  }
});

for (const route of routes) {
  describe(`${route.name} production chunk graph`, () => {
    test('keeps dialogs deferred and removes the legacy calendar chunk', () => {
      expect(chunk(entry).isEntry).toBe(true);
      expect(chunk(entry).dynamicImports).toContain(route.key);
      const initial = graph([entry, route.key]);
      const initialFiles = new Set([...initial].map((key) => chunk(key).file));
      expect(manifest[calendar]).toBeUndefined();
      const deferred = route.dialogs;
      for (const key of deferred) {
        expect(initial.has(key)).toBe(false);
        expect(initialFiles.has(chunk(key).file)).toBe(false);
      }
      const dynamicTargets = new Set(
        [...initial].flatMap((key) => chunk(key).dynamicImports ?? []),
      );
      for (const key of route.dialogs) {
        expect(dynamicTargets.has(key)).toBe(true);
      }
    });

    test('stays within the initial JavaScript gzip and request budgets', () => {
      const initial = graph([entry, route.key]);
      const files = new Set(
        [...initial].map((key) => chunk(key).file).filter((file) => file.endsWith('.js')),
      );
      const gzipBytes = [...files].reduce(
        (total, file) =>
          total + gzipSync(readFileSync(resolve(outputDirectory, file)), { level: 9 }).length,
        0,
      );
      expect(files.size).toBeGreaterThan(0);
      expect(files.size).toBeLessThanOrEqual(18);
      expect(gzipBytes).toBeLessThan(route.gzipBudget);
    });

    test('emits complete dynamic graphs with mapped dependencies and real files', () => {
      const requested = route.dialogs;
      for (const key of requested) {
        expect(chunk(key).isDynamicEntry).toBe(true);
      }
      const reachable = graph([entry, route.key, ...requested], true);
      for (const key of reachable) {
        const current = chunk(key);
        expect(existsSync(resolve(outputDirectory, current.file))).toBe(true);
        for (const dependency of [...(current.imports ?? []), ...(current.dynamicImports ?? [])]) {
          expect(manifest[dependency]).toBeDefined();
          expect(reachable.has(dependency)).toBe(true);
        }
        for (const asset of [...(current.css ?? []), ...(current.assets ?? [])]) {
          expect(existsSync(resolve(outputDirectory, asset))).toBe(true);
        }
      }
    });
  });
}
