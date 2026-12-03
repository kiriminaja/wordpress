import { expect, test } from 'bun:test';
import { readFileSync } from 'node:fs';

const component = readFileSync(new URL('../src/lib/settings/TechnicalSection.svelte', import.meta.url), 'utf8').replaceAll('\"', "'").replace(/\s+/g, ' ');
const bootstrap = readFileSync(new URL('../inc/Services/SettingsPageData.php', import.meta.url), 'utf8');

test('Technical uses native base Page and consistent cache controls', () => {
  expect(component).toContain("<Page heading={bootstrap.toolbar.title} inlineSize='base'>");
  expect(component).toContain("cached: region.state === 'ready'");
  expect(component).toContain('row.cached ? bootstrap.i18n.cached : bootstrap.i18n.notCached');
  expect(component).toContain('<DataTable');
  expect(component).toContain('{#snippet rowActionsCell({ row })}');
  expect(component).toContain("heading={bootstrap.i18n.cacheTitle || 'Cache'}");
  expect(component).not.toContain('<dl class="kiriof-diagnostics">');
  expect(component).not.toContain('>{region.state}</Badge>');
  expect(component).not.toContain('regionBusy ? bootstrap.i18n.refreshing');
  expect(component).not.toContain('courierBusy ? bootstrap.i18n.flushing');
  expect(bootstrap).toMatch(/'refreshRegion'\s*=> __\( 'Re-Validate',/);
  expect(bootstrap).toMatch(/'flushCouriers'\s*=> __\( 'Re-Validate',/);
  expect(bootstrap).toMatch(/'cached'\s*=> __\( 'Cached',/);
  expect(bootstrap).toMatch(/'notCached'\s*=> __\( 'Expired',/);
});
