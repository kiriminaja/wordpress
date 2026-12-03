import { expect, test } from 'bun:test';
import { readFileSync } from 'node:fs';

test('settings defer outer widths to native Woopify Page sizing', () => {
  const css = readFileSync(new URL('../src/styles/settings-root.css', import.meta.url), 'utf8');
  expect(css).not.toMatch(/\.kiriof-settings-content\s*\{/);
  expect(css).not.toMatch(/(?:width|min|max-width):(?:min\()?[^;\n]*(?:920px|440px|520px)/);
  for (const file of ['SettingsRoot.svelte', 'settings/AccountSection.svelte', 'settings/CouriersSection.svelte', 'settings/TechnicalSection.svelte', 'settings/TrackingSection.svelte']) {
    const source = readFileSync(new URL(`../src/lib/${file}`, import.meta.url), 'utf8');
    expect(source).not.toContain('kiriof-settings-content');
    expect(source).not.toMatch(/maxInlineSize="(?:720|920|1200)px"/);
  }
});


test('other workspace pages retain native outer layout sizing', () => {
  const detail = readFileSync(new URL('../src/lib/transaction-detail/TransactionDetail.svelte', import.meta.url), 'utf8');
  expect(detail).toContain('<Page heading={bootstrap.toolbar.title} inlineSize="large">');
  expect(detail).toContain('<QueryContainer>');
  expect(detail).toContain('<Grid gridTemplateColumns=');
  expect(detail).not.toContain('{#snippet aside()}');
  expect(detail).not.toContain('22.5rem');
  expect(detail).not.toContain('class="kiriof-shadcn w-full"');
  const payments = readFileSync(new URL('../src/styles/payments-list.css', import.meta.url), 'utf8');
  expect(payments).not.toMatch(/body:has\(\[data-kiriof-payments-page\]\) #wp(?:content|body-content)\s*\{/);
});


test('detail responsive columns resolve to valid wide and narrow layouts through Woopify', async () => {
  const { layout } = await import('../node_modules/@yan-ad/woopify/dist/components/layout/layout.js');
  const source = readFileSync(new URL('../src/lib/transaction-detail/TransactionDetail.svelte', import.meta.url), 'utf8');
  const expression = source.match(/gridTemplateColumns="([^"]+)"/)![1];
  for (const [width, expected] of [[1400, '2fr 1fr'], [600, '1fr']] as const) {
    const styles = new Map<string, string>();
    const container = { getBoundingClientRect: () => ({ width }) };
    const node = { parentElement: { closest: () => container }, style: { setProperty: (key: string, value: string) => styles.set(key, value) } };
    const action = layout(node as any, { gridTemplateColumns: expression });
    expect(styles.get('grid-template-columns')).toBe(expected);
    action.destroy();
  }
});
