import { afterAll, describe, expect, test } from 'bun:test';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
let directory: string | undefined;
let runtimePromise: Promise<any> | undefined;
afterAll(() => { if (directory) rmSync(directory, { recursive: true, force: true }); });

async function buildRuntime() {
  directory = mkdtempSync(join(root, 'node_modules', '.woopify-stepper-'));
  writeFileSync(join(directory, 'Host.svelte'), `<script>
    import { Stepper } from '@yan-ad/woopify';
    let { steps } = $props();
  </script>
  <Stepper {steps} accessibilityLabel="Shipment progress" />`);
  writeFileSync(join(directory, 'entry.ts'), `import { render } from 'svelte/server'; import Host from './Host.svelte'; export const renderSteps = (steps) => render(Host, {props: {steps}}).body;`);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'bun',
    plugins: [{ name: 'real-native-stepper-ssr', setup(builder) {
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'server' }).js.code, loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'server' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!result.success) throw new Error(result.logs.join('\n'));
  return import(join(directory, 'runtime.js'));
}

describe('real native Woopify Stepper', () => {
  test('detail imports the native Stepper and retains the separate embedded Instant map', () => {
    const source = readFileSync(join(root, 'src/lib/transaction-detail/TransactionDetail.svelte'), 'utf8');
    expect(source).toMatch(/import\s*\{[^}]*\bStepper\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
    expect(source).toMatch(/<Stepper\s+steps=\{progressSteps\}/);
    expect(source).toMatch(/<InstantRouteMap\s+embedded\s+data=\{transaction\.shipment\.routeMap\}/);
    expect(source).not.toMatch(/kiriof-detail-(?:progress|steps)|role=["']progressbar["']/);
  });

  for (const completed of [0, 1, 2, 3, 4]) test(`four shipment milestones with ${completed} completed`, async () => {
    const runtime = await (runtimePromise ??= buildRuntime());
    const steps = ['Created', 'Pickup', 'Shipped', 'Delivered'].map((label, index) => ({
      id: `shipment-${index}`, label,
      description: index < completed ? `02 Dec 2026, ${10 + index}:00` : 'Pending',
      status: index < completed ? 'complete' : index === completed ? 'current' : 'pending',
    }));
    const window = new happy.Window({ url: 'https://fixture.test/' });
    try {
      window.document.body.innerHTML = runtime.renderSteps(steps);
      const stepper = window.document.querySelector('.stepper.responsive')!;
      expect(stepper).not.toBeNull();
      const list = stepper.querySelector('ol[aria-label="Shipment progress"]')!;
      const items = [...list.querySelectorAll(':scope > li')];
      expect(items).toHaveLength(4);
      expect(items.map((item) => item.querySelector('.label')?.textContent)).toEqual(steps.map((step) => step.label));
      expect(items.map((item) => item.querySelector('.description')?.textContent)).toEqual(steps.map((step) => step.description));
      expect(items.map((item) => item.getAttribute('data-status'))).toEqual(steps.map((step) => step.status));
      expect(items.map((item) => item.getAttribute('aria-current'))).toEqual(steps.map((step) => step.status === 'current' ? 'step' : null));
      expect(items.map((item) => item.querySelector('.sr-only')?.textContent?.trim())).toEqual(steps.map((step) => step.status === 'complete' ? 'Completed' : step.status === 'current' ? 'Current step' : 'Pending'));
      for (const [index, item] of items.entries()) {
        expect(item.querySelector('.track')?.getAttribute('aria-hidden')).toBe('true');
        expect(item.querySelectorAll('.marker > svg')).toHaveLength(steps[index].status === 'complete' ? 1 : 0);
        expect(item.querySelectorAll('.current-dot')).toHaveLength(steps[index].status === 'current' ? 1 : 0);
        expect(item.querySelectorAll('.dots > span')).toHaveLength(steps[index].status === 'pending' ? 3 : 0);
      }
      expect(stepper.querySelectorAll('.connector')).toHaveLength(3);
      expect(stepper.querySelectorAll('.connector.complete')).toHaveLength(Math.max(0, completed - 1));
      expect(stepper.querySelectorAll('.connector.progressing')).toHaveLength(completed < 4 ? 1 : 0);
      expect(items.at(-1)?.querySelector('.connector')).toBeNull();
      expect(stepper.querySelector('button, [role="progressbar"]')).toBeNull();
    } finally { window.happyDOM.abort(); }
  });
});
