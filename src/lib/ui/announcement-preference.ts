export const ANNOUNCEMENT_STORAGE_KEY = 'kiriof:revamp-announcement:seen-version';

// Storage can be unavailable in privacy modes or restricted admin frames.
// Keep dismissal working for this page lifetime even when persistence fails.
let seenVersion: string | undefined;

export function hasSeenAnnouncement(version: string): boolean {
  try {
    return window.localStorage.getItem(ANNOUNCEMENT_STORAGE_KEY) === version;
  } catch {
    return seenVersion === version;
  }
}

export function markAnnouncementSeen(version: string): void {
  seenVersion = version;
  try {
    window.localStorage.setItem(ANNOUNCEMENT_STORAGE_KEY, version);
  } catch {
    // Browser-local UI preferences must never block the workspace.
  }
}
