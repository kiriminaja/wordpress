export type PeriodPreset = { label: string; from: string; to: string };

const isoUtc = (date: Date) => date.toISOString().slice(0, 10);

/**
 * Calendar day of the store, which the server uses to read the chosen period.
 *
 * @param timeZone Value of wp_timezone_string(): a zone name, or an offset such as "+07:00".
 */
export function storeToday(timeZone: string, now = new Date()): string {
  const offset = /^([+-])(\d\d):(\d\d)$/.exec(timeZone);
  if (offset) {
    const minutes = (offset[1] === '-' ? -1 : 1) * (Number(offset[2]) * 60 + Number(offset[3]));
    return isoUtc(new Date(now.getTime() + minutes * 60_000));
  }
  // The Swedish locale writes dates as YYYY-MM-DD.
  return new Intl.DateTimeFormat('sv-SE', { timeZone }).format(now);
}

/** The shortcuts of the Shopify app. Ranges are inclusive and never reach past today. */
export function periodPresets(i18n: Record<string, string>, today: string): PeriodPreset[] {
  const [year, month, day] = today.split('-').map(Number);
  // UTC arithmetic keeps these calendar days clear of daylight saving changes.
  const on = (monthIndex: number, date: number) =>
    isoUtc(new Date(Date.UTC(year, monthIndex, date)));
  const ago = (days: number) => on(month - 1, day - days);
  return [
    { label: i18n.today, from: today, to: today },
    { label: i18n.yesterday, from: ago(1), to: ago(1) },
    { label: i18n.last7Days, from: ago(6), to: today },
    { label: i18n.last30Days, from: ago(29), to: today },
    { label: i18n.thisMonth, from: on(month - 1, 1), to: today },
    { label: i18n.lastMonth, from: on(month - 2, 1), to: on(month - 1, 0) },
  ];
}
