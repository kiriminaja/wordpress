import { describe, expect, test } from 'bun:test';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

const root = resolve(import.meta.dir, '..');
const source = (path: string) => readFileSync(join(root, 'src/lib', path), 'utf8');
function files(directory: string): string[] {
  return readdirSync(directory, { withFileTypes: true }).flatMap(entry => {
    const path = join(directory, entry.name);
    return entry.isDirectory() ? files(path) : /\.(svelte|ts|js)$/.test(path) ? [path] : [];
  });
}

describe('native Woopify field migration boundaries', () => {
  test('removed field wrappers and shadcn field families cannot return through imports', () => {
    const removed = ['input', 'input-group', 'select', 'command', 'textarea', 'range-calendar'];
    for (const name of removed) expect(existsSync(join(root, 'src/lib/components/ui', name))).toBe(false);
    for (const name of ['KiriofInput', 'KiriofSelect', 'KiriofCombobox']) {
      expect(existsSync(join(root, 'src/lib/ui', `${name}.svelte`))).toBe(false);
    }
    for (const path of files(join(root, 'src'))) {
      const text = readFileSync(path, 'utf8');
      expect(text).not.toMatch(/(?:from\s*|import\s*\()['"][^'"]*(?:KiriofInput|KiriofSelect|KiriofCombobox)\.svelte['"]/);
      expect(text).not.toMatch(/(?:from\s*|import\s*\()['"][^'"]*components\/ui\/(?:input|input-group|select|command|textarea|range-calendar)(?:\/index(?:\.js|\.ts)?)?['"]/);
    }
  });

  test('representative production surfaces import native fields, not compatibility substitutes', () => {
    for (const [path, component] of [
      ['payments/PaymentsList.svelte', 'SearchField'],
      ['transactions/TransactionsApp.svelte', 'SearchField'],
      ['transactions/RequestPickupDialog.svelte', 'Select'],
      ['transactions/TransactionActionDialogs.svelte', 'MoneyField'],
      ['ui/DateRangePanel.svelte', 'DateField'],
    ]) {
      const text = source(path);
      expect(text).toMatch(new RegExp(`import\\s*\\{[^}]*\\b${component}\\b[^}]*\\}\\s*from ['"]@yan-ad/woopify['"]`));
      expect(text).toContain(`<${component}`);
    }
    const panel = source('ui/DateRangePanel.svelte');
    expect(panel.match(/<DateField\b/g)).toHaveLength(2);
    expect(panel).not.toContain('RangeCalendar');
    expect(panel).toContain('bind:value={value.start}');
    expect(panel).toContain('bind:value={value.end}');
  });

  test('credit PIN uses the native masked six-digit numeric field in both payment flows', () => {
    expect(existsSync(join(root, 'src/lib/payments/CreditPinInput.svelte'))).toBe(false);
    expect(existsSync(join(root, 'src/lib/components/ui/input-otp'))).toBe(false);
    for (const path of ['transactions/RequestPickupDialog.svelte', 'transactions/InstantProcessDialog.svelte']) {
      const pin = source(path);
      expect(pin).toMatch(/import\s*\{[^}]*\bPinInput\b[^}]*\}\s*from ['"]@yan-ad\/woopify['"]/);
      expect(pin).toContain('<PinInput');
      expect(pin).toContain('length={6}');
      expect(pin).toContain('mode="pin"');
      expect(pin).toContain('masked');
      expect(pin).toContain('characterSet="numeric"');
      expect(pin).toContain('bind:value={pin}');
      expect(pin).toContain('error={');
      expect(pin).not.toMatch(/CreditPinInput|input-otp/);
    }
  });
});
