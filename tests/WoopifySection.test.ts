import { afterAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { compile, compileModule, parse } from 'svelte/compiler';
import { happy } from './helpers/ui-runtime';

const root = resolve(import.meta.dir, '..');
const consumers = [
  'SettingsRoot.svelte',
  'settings/AccountSection.svelte', 'settings/GoogleMapsIntegration.svelte',
  'settings/TechnicalSection.svelte', 'settings/TrackingSection.svelte',
  'onboarding/OnboardingApp.svelte', 'pickup-detail/PickupDetail.svelte',
  'transaction-detail/TransactionDetail.svelte',
];
function walk(node: any, callback: (node: any) => void) {
  if (!node || typeof node !== 'object') return;
  callback(node);
  for (const value of Object.values(node)) {
    if (Array.isArray(value)) value.forEach((child) => walk(child, callback));
    else if (value && typeof value === 'object') walk(value, callback);
  }
}

describe('Direct native Section migration boundaries', () => {
  test('removes legacy card adapters and presentation overrides throughout production', () => {
    expect(existsSync(join(root, 'src/lib/ui/KiriofCard.svelte'))).toBe(false);
    expect(existsSync(join(root, 'src/lib/components/ui/card'))).toBe(false);
    for (const file of readdirSync(join(root, 'src'), { recursive: true })) {
      if (typeof file !== 'string' || !/\.(?:svelte|ts|css)$/.test(file)) continue;
      const source = readFileSync(join(root, 'src', file), 'utf8');
      expect(source, file).not.toMatch(/KiriofCard|components\/ui\/card|<Card(?:\.|\s|>)|section-card/);
    }
    for (const file of consumers) {
      const source = readFileSync(join(root, 'src/lib', file), 'utf8');
      expect(source, file).toMatch(/import\s*\{[^}]*\bSection\b[^}]*\}\s*from\s*['"]@yan-ad\/woopify['"]/);
      let sections = 0;
      walk(parse(source, { modern: true }).fragment, (node) => {
        if (node.type !== 'Component' || node.name !== 'Section') return;
        sections++;
        for (const attribute of node.attributes) {
          expect(attribute.type, file).not.toBe('SpreadAttribute');
          expect(attribute.name ?? '', file).not.toMatch(/^(?:class|style)$/);
          if (attribute.name === 'padding') {
            expect(attribute.value?.[0]?.data, file).toBe('none');
          }
        }
        if (file === 'SettingsRoot.svelte') {
          expect(node.attributes.find((attribute: any) => attribute.name === 'padding')?.value?.[0]?.data).toBe('none');
        }
      });
      expect(sections, file).toBeGreaterThan(0);
      // Graphic slots use the native Icon rather than a styled card wrapper.
      walk(parse(source, { modern: true }).fragment, (node) => {
        if (node.type !== 'SnippetBlock' || node.expression?.name !== 'graphic') return;
        const icons: any[] = [];
        walk(node.body, (child) => { if (child.type === 'Component' && child.name === 'Icon') icons.push(child); });
        expect(icons.length, file).toBeGreaterThan(0);
        for (const icon of icons) {
          expect(icon.attributes.some((attribute: any) => ['class', 'style'].includes(attribute.name)), file).toBe(false);
        }
      });
    }
  });
});

test('GoogleMapsIntegration keeps the native header submit action associated with its real save form', () => {
  const source = readFileSync(join(root, 'src/lib/settings/GoogleMapsIntegration.svelte'), 'utf8');
  const forms: any[] = [];
  walk(parse(source, { modern: true }).fragment, (node) => {
    if (node.type === 'RegularElement' && node.name === 'form') forms.push(node);
  });
  expect(forms).toHaveLength(1);
  const form = forms[0];
  expect(form.attributes.some((attribute: any) => attribute.name === 'onsubmit')).toBe(true);
  expect(source).toContain("void update('save')");
  const actions: any[] = [];
  walk(form.fragment, (node) => {
    if (node.type === 'SnippetBlock' && node.expression?.name === 'primaryAction') actions.push(node);
  });
  expect(actions).toHaveLength(1);
  const buttons: any[] = [];
  walk(actions[0].body, (node) => {
    if (node.type === 'Component' && node.name === 'Button') buttons.push(node);
  });
  expect(buttons).toHaveLength(1);
  expect(buttons[0].attributes.find((attribute: any) => attribute.name === 'type')?.value[0].data).toBe('submit');
  expect(buttons[0].attributes.some((attribute: any) => attribute.name === 'onclick')).toBe(false);
});

let directory: string | undefined;
afterAll(() => { if (directory) rmSync(directory, { recursive: true, force: true }); });

test('real Section renders semantic nested headings, native Icon, Badge and ordered header actions inside its form', async () => {
  directory = mkdtempSync(join(root, 'node_modules', '.woopify-section-'));
  writeFileSync(join(directory, 'Host.svelte'), `<script>
    import { Section, Icon, Badge, Button } from '@yan-ad/woopify';
    import { MapPin } from '@lucide/svelte';
  </script>
  <form id="maps-form">
    <Section heading="Google Maps" subheading="Map configuration">
      {#snippet graphic()}<Icon type={MapPin} />{/snippet}
      {#snippet accessory()}<Badge tone="success">Connected</Badge>{/snippet}
      {#snippet supplemental()}<Badge tone="warning">Check configuration</Badge>{/snippet}
      {#snippet secondaryActions()}<Button type="button">Check again</Button>{/snippet}
      {#snippet primaryAction()}<Button type="submit" variant="primary">Save configuration</Button>{/snippet}
      <input name="key" aria-label="API key" />
      <Section heading="Browser check"><p>Nested contents</p></Section>
    </Section>
  </form>`);
  writeFileSync(join(directory, 'entry.ts'), `import { render } from 'svelte/server'; import Host from './Host.svelte'; export const html = render(Host).body;`);
  const result = await Bun.build({
    entrypoints: [join(directory, 'entry.ts')], outdir: directory, naming: 'runtime.js', target: 'bun',
    plugins: [{ name: 'real-native-section-ssr', setup(builder) {
      builder.onLoad({ filter: /\.svelte\.[jt]s$/ }, ({ path }) => ({
        contents: compileModule(path.endsWith('.ts') ? new Bun.Transpiler({ loader: 'ts' }).transformSync(readFileSync(path, 'utf8')) : readFileSync(path, 'utf8'), { filename: path, generate: 'server' }).js.code, loader: 'js',
      }));
      builder.onLoad({ filter: /\.svelte$/ }, ({ path }) => ({
        contents: compile(readFileSync(path, 'utf8'), { filename: path, generate: 'server' }).js.code, loader: 'js',
      }));
    } }],
  });
  if (!result.success) throw new Error(result.logs.join('\n'));
  const runtime = await import(join(directory, 'runtime.js'));
  const window = new happy.Window({ url: 'https://fixture.test/' });
  try {
    window.document.body.innerHTML = runtime.html;
    const form = window.document.querySelector('form')!;
    const section = form.querySelector('section')!;
    const header = section.querySelector(':scope > header')!;
    const heading = header.querySelector('h2')!;
    expect(heading.textContent).toBe('Google Maps');
    expect(section.getAttribute('aria-labelledby')).toBe(heading.id);
    expect(header.querySelector('p')?.textContent).toBe('Map configuration');
    expect(header.querySelector('[aria-hidden="true"] svg')).not.toBeNull();
    expect(header.querySelector('.title')?.textContent).toContain('Connected');
    const actions = header.querySelector('.actions')!;
    expect(actions.textContent).toContain('Check configuration');
    expect([...actions.querySelectorAll('button')].map((button) => button.textContent?.trim())).toEqual(['Check again', 'Save configuration']);
    const submit = actions.querySelector<HTMLButtonElement>('button[type="submit"]')!;
    expect(submit.form).toBe(form);
    expect(actions.querySelector('button[type="button"]')).not.toBeNull();
    const nested = section.querySelector('section')!;
    const nestedHeading = nested.querySelector('h3')!;
    expect(nestedHeading.textContent).toBe('Browser check');
    expect(nested.getAttribute('aria-labelledby')).toBe(nestedHeading.id);
    expect(nested.textContent).toContain('Nested contents');
    expect(section.querySelector('[data-slot="card-header"]')).toBeNull();
  } finally { window.happyDOM.abort(); }
});
