import { describe, expect, test } from 'bun:test';
import { spawnSync } from 'node:child_process';
import { kiriof_money_format, type MoneyFormatSettings } from '../src/lib/wordpress/money';

type Settings = MoneyFormatSettings;
const positions: Settings['position'][] = ['left', 'right', 'left_space', 'right_space'];
const values = [0, 1234567.895, -1234.5, 1.005, 2.675, -1.005, -2.675, -0.001,
  4000000000, '4000000000.125', ' 1234.50 ', '+1.2e3', '.5', 'invalid', '', ' ',
  '0x10', '1,000', 'NaN', 'Infinity', '1e999', null];
const settings = positions.flatMap((position) => [0, 2].flatMap((decimals) => [
  { position, decimals, thousandSeparator: '.', decimalSeparator: ',' },
  { position, decimals, thousandSeparator: ',', decimalSeparator: '.' },
  { position, decimals, thousandSeparator: '', decimalSeparator: '' },
  { position, decimals, thousandSeparator: ' ', decimalSeparator: ':' },
]));

describe('centralized IDR formatting', () => {
  test('credit balances omit currency while retaining configured separators and precision', () => {
    expect(kiriof_money_format(9907800, { position: 'right_space', thousandSeparator: ',', decimalSeparator: '.', decimals: 2 }, false)).toBe('9,907,800.00');
    expect(kiriof_money_format(-1234.5, { decimals: 2 }, false)).toBe('-1.234,50');
  });

  test('uses explicit Woo separators, precision and fixed Rp without conversion', () => {
    expect(kiriof_money_format(4000000000)).toBe('Rp4.000.000.000');
    expect(kiriof_money_format(-1234.5, { position: 'right_space', decimals: 2 })).toBe('-1.234,50 Rp');
    expect(kiriof_money_format(1234.5, { thousandSeparator: '', decimalSeparator: '', decimals: 2 })).toBe('Rp123450');
    for (const [value, expected] of [[1.005, 'Rp1,01'], [2.675, 'Rp2,68'], [-1.005, '-Rp1,01'], [-0.001, 'Rp0,00']] as const) {
      expect(kiriof_money_format(value, { decimals: 2 })).toBe(expected);
    }
  });

  test('matches the real standalone PHP service across the full settings/value matrix', () => {
    const cases = settings.flatMap((setting) => values.map((value) => ({ setting, value })));
    const probe = spawnSync(process.env.PHP_BINARY || 'php', [
      new URL('./fixtures/money-format-runtime.php', import.meta.url).pathname,
    ], {
      input: JSON.stringify(cases.map(({ setting, value }) => ({ value, options: {
        woocommerce_currency_pos: setting.position,
        woocommerce_price_num_decimals: setting.decimals,
        woocommerce_price_thousand_sep: setting.thousandSeparator,
        woocommerce_price_decimal_sep: setting.decimalSeparator,
        woocommerce_currency: 'USD',
      } }))), encoding: 'utf8', maxBuffer: 8 * 1024 * 1024,
    });
    expect(probe.error).toBeUndefined();
    expect(probe.status, probe.stderr).toBe(0);
    const results = JSON.parse(probe.stdout);
    expect(results).toHaveLength(cases.length);
    cases.forEach(({ setting, value }, index) => {
      expect(results[index].settings).toEqual(setting);
      expect(kiriof_money_format(value, setting), JSON.stringify({ setting, value })).toBe(results[index].formatted);
      expect(results[index].helper).toBe(results[index].formatted);
    });
  });

  test('rejects nonfinite, missing, blank, nonnumeric and coercible non-money values', () => {
    for (const value of [NaN, Infinity, -Infinity, undefined, null, '', '  ', '1e999', '0x10', '12px', true, [], {}]) {
      expect(kiriof_money_format(value as number)).toBe('—');
    }
  });

  test('reads the server settings object and falls back safely outside WordPress', () => {
    const previous = Object.getOwnPropertyDescriptor(globalThis, 'window');
    try {
      Object.defineProperty(globalThis, 'window', { configurable: true, value: {
        kiriofMoneyFormat: { position: 'left_space', decimals: 2, thousandSeparator: ' ', decimalSeparator: ':' },
      } });
      expect(kiriof_money_format('1234.5')).toBe('Rp 1 234:50');
      expect(kiriof_money_format('1234.5', { position: 'right', decimals: 0 })).toBe('1.235Rp');
      Object.defineProperty(globalThis, 'window', { configurable: true, value: {} });
      expect(kiriof_money_format(1234)).toBe('Rp1.234');
      Reflect.deleteProperty(globalThis, 'window');
      expect(kiriof_money_format(1234)).toBe('Rp1.234');
    } finally {
      if (previous) Object.defineProperty(globalThis, 'window', previous);
      else Reflect.deleteProperty(globalThis, 'window');
    }
  });
});
