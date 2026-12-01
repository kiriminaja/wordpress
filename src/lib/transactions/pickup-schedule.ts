export type PickupDate = {
  value: string;
  label: string;
  times: Array<{ value: string; label: string }>;
};

export const PICKUP_HOURS = [8, 11, 14, 17] as const;

const HOUR_MS = 60 * 60 * 1000;
const DAY_MS = 24 * HOUR_MS;
const WIB_OFFSET_MS = 7 * HOUR_MS;

/** Validate a canonical WIB wall-clock slot without using the browser's timezone. */
export function isValidPickupSchedule(value: string, now = new Date()): boolean {
  if (!/^\d{4}-\d{2}-\d{2} (?:[01]\d|2[0-3]):00:00$/.test(value)) return false;
  const slot = new Date(`${value.replace(' ', 'T')}+07:00`).getTime();
  if (!Number.isFinite(slot) || !Number.isFinite(now.getTime())) return false;
  // Date parsing can normalize impossible dates (for example February 30).
  if (new Date(slot + WIB_OFFSET_MS).toISOString().slice(0, 19).replace('T', ' ') !== value)
    return false;
  return slot >= now.getTime() + HOUR_MS && slot <= now.getTime() + 7 * DAY_MS;
}

export function createPickupDates(now = new Date()): PickupDate[] {
  const wib = new Date(now.getTime() + WIB_OFFSET_MS);
  const dates: PickupDate[] = [];
  const midnight = Date.UTC(wib.getUTCFullYear(), wib.getUTCMonth(), wib.getUTCDate());

  for (let offset = 0; offset <= 7; offset += 1) {
    const date = new Date(midnight + offset * DAY_MS);
    const value = date.toISOString().slice(0, 10);
    const times = PICKUP_HOURS.filter((hour) =>
      isValidPickupSchedule(`${value} ${String(hour).padStart(2, '0')}:00:00`, now),
    ).map((hour) => {
      const time = `${String(hour).padStart(2, '0')}:00`;
      return { value: time, label: time };
    });
    if (!times.length) continue;
    dates.push({
      value,
      label: new Intl.DateTimeFormat(undefined, {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
      }).format(new Date(date.getTime() - WIB_OFFSET_MS)),
      times,
    });
  }
  return dates;
}

export function pickupFlag(value: unknown): boolean {
  return (
    value === true ||
    value === 1 ||
    ['true', 'yes', '1'].includes(
      String(value ?? '')
        .trim()
        .toLowerCase(),
    )
  );
}

export function requiresPickupPayment(
  summary: { count_non_cod?: number | string; sum_fee_non_cod?: number | string },
  isTop: unknown,
): boolean {
  return (
    !pickupFlag(isTop) &&
    (Number(summary.count_non_cod ?? 0) > 0 || Number(summary.sum_fee_non_cod ?? 0) > 0)
  );
}
