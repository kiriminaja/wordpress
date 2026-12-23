export type PeriodPreset = { label: string; from: string; to: string };

/** Calendar day in the browser's clock; toISOString would shift it to UTC. */
export function isoDay(date: Date): string {
  const two = (value: number) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${two(date.getMonth() + 1)}-${two(date.getDate())}`;
}

/** The shortcuts of the Shopify app. Ranges are inclusive and never reach past today. */
export function periodPresets(i18n: Record<string, string>, now = new Date()): PeriodPreset[] {
  const year = now.getFullYear();
  const month = now.getMonth();
  const ago = (days: number) => isoDay(new Date(year, month, now.getDate() - days));
  const today = ago(0);
  return [
    { label: i18n.today, from: today, to: today },
    { label: i18n.yesterday, from: ago(1), to: ago(1) },
    { label: i18n.last7Days, from: ago(6), to: today },
    { label: i18n.last30Days, from: ago(29), to: today },
    { label: i18n.thisMonth, from: isoDay(new Date(year, month, 1)), to: today },
    {
      label: i18n.lastMonth,
      from: isoDay(new Date(year, month - 1, 1)),
      to: isoDay(new Date(year, month, 0)),
    },
  ];
}
