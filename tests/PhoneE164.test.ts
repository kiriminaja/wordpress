import { expect, test } from 'bun:test';
import { toE164 } from '../src/lib/phone';

test('sender phones are normalized to E.164', () => {
  for (const input of ['081234567890', '81234567890', '6281234567890', '+62 812-3456-7890', '+62 0812 3456 7890']) {
    expect(toE164(input)).toBe('+6281234567890');
  }
  expect(toE164('(021) 555-1234')).toBe('+62215551234');
  for (const input of ['', '12345', '+1 415 555 0100', '0812abc4567', '08+1234567']) {
    expect(toE164(input)).toBe('');
  }
});
