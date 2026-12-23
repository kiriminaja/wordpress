import { describe, expect, test } from 'bun:test';
import { periodPresets, storeToday } from '../src/lib/home/period-presets';

const i18n = Object.fromEntries(
  ['today', 'yesterday', 'last7Days', 'last30Days', 'thisMonth', 'lastMonth'].map((key) => [
    key,
    key,
  ]),
);
const ranges = (today: string) =>
  periodPresets(i18n, today).map(({ label, from, to }) => [label, from, to]);

describe('Home period presets', () => {
  test('today is the store day, not the browser or UTC day', () => {
    const now = new Date('2026-12-22T18:00:00Z');
    expect(storeToday('Asia/Jakarta', now)).toBe('2026-12-23');
    expect(storeToday('+07:00', now)).toBe('2026-12-23');
    expect(storeToday('America/Los_Angeles', now)).toBe('2026-12-22');
    expect(storeToday('-09:30', new Date('2026-01-01T09:00:00Z'))).toBe('2025-12-31');
  });

  test('ranges are calendar days across month, year and daylight saving edges', () => {
    expect(ranges('2026-01-01')).toEqual([
      ['today', '2026-01-01', '2026-01-01'],
      ['yesterday', '2025-12-31', '2025-12-31'],
      ['last7Days', '2025-12-26', '2026-01-01'],
      ['last30Days', '2025-12-03', '2026-01-01'],
      ['thisMonth', '2026-01-01', '2026-01-01'],
      ['lastMonth', '2025-12-01', '2025-12-31'],
    ]);
    expect(ranges('2026-03-09')[1]).toEqual(['yesterday', '2026-03-08', '2026-03-08']);
    expect(ranges('2028-03-31')[5]).toEqual(['lastMonth', '2028-02-01', '2028-02-29']);
  });
});
