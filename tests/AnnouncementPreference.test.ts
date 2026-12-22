import { afterEach, describe, expect, test } from 'bun:test';
import { readFileSync } from 'node:fs';
import {
  ANNOUNCEMENT_STORAGE_KEY,
  hasSeenAnnouncement,
  markAnnouncementSeen,
} from '../src/lib/ui/announcement-preference';

const originalWindow = Object.getOwnPropertyDescriptor(globalThis, 'window');
afterEach(() => {
  if (originalWindow) Object.defineProperty(globalThis, 'window', originalWindow);
  else Reflect.deleteProperty(globalThis, 'window');
});

function storage() {
  const values = new Map<string, string>();
  Object.defineProperty(globalThis, 'window', {
    configurable: true,
    value: {
      localStorage: {
        getItem: (key: string) => values.get(key) ?? null,
        setItem: (key: string, value: string) => values.set(key, value),
      },
    },
  });
  return values;
}

describe('browser-local announcement preference', () => {
  test('announcement artwork keeps its intrinsic ratio without cropping', () => {
    const source = readFileSync(
      new URL('../src/lib/ui/RevampAnnouncementDialog.svelte', import.meta.url),
      'utf8',
    );
    expect(source).toContain('aspect-[40/21]');
    expect(source).toContain('width="800"');
    expect(source).toContain('height="420"');
    expect(source).toContain('object-contain');
    expect(source).not.toContain('object-cover');
    expect(source).not.toContain('aspect-[16/8]');
    expect(source).toContain('flex-col gap-4');
    expect(source).toContain('{#if !imageFailed}');
  });
  test('shows unseen versions, persists dismissal, and allows UI simulation by deleting the key', () => {
    const values = storage();
    expect(hasSeenAnnouncement('2.4.0')).toBe(false);
    markAnnouncementSeen('2.4.0');
    expect(values.get(ANNOUNCEMENT_STORAGE_KEY)).toBe('2.4.0');
    expect(hasSeenAnnouncement('2.4.0')).toBe(true);
    expect(hasSeenAnnouncement('next')).toBe(false);
    values.delete(ANNOUNCEMENT_STORAGE_KEY);
    expect(hasSeenAnnouncement('2.4.0')).toBe(false);
  });

  test('restricted localStorage falls back to in-memory dismissal without throwing', () => {
    Object.defineProperty(globalThis, 'window', {
      configurable: true,
      value: {
        get localStorage() {
          throw new Error('Storage denied');
        },
      },
    });
    expect(hasSeenAnnouncement('restricted')).toBe(false);
    expect(() => markAnnouncementSeen('restricted')).not.toThrow();
    expect(hasSeenAnnouncement('restricted')).toBe(true);
  });

  test('rendering without a browser does not access storage unsafely', () => {
    Reflect.deleteProperty(globalThis, 'window');
    expect(hasSeenAnnouncement('ssr')).toBe(false);
  });
});
