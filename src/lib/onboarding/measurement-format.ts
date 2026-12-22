/** WooCommerce number separators. Drafts and requests always use a plain dot decimal. */
export type NumberFormat = { decimal: string; thousand: string };

const escape = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/** Format a stored measurement for display; anything unexpected is left as typed. */
export function formatMeasurement(value: string, format: NumberFormat): string {
  const match = /^(\d*)(?:\.(\d*))?$/.exec(value);
  if (!match) return value;
  const [, whole, fraction] = match;
  const grouped = format.thousand
    ? whole!.replace(/\B(?=(\d{3})+$)/g, () => format.thousand)
    : whole!;
  return fraction === undefined ? grouped : `${grouped}${format.decimal}${fraction}`;
}

/** Read localized input back. Invalid text is kept so the server can reject it. */
export function parseMeasurement(text: string, format: NumberFormat): string {
  const value = text.trim();
  const decimal = `(?:${escape(format.decimal)}\\d*)?`;
  const grouped = format.thousand ? `\\d{1,3}(?:${escape(format.thousand)}\\d{3})+|` : '';
  if (!new RegExp(`^(?:${grouped}\\d*)${decimal}$`).test(value)) return value;
  const ungrouped = format.thousand ? value.split(format.thousand).join('') : value;
  return ungrouped.replace(format.decimal, '.');
}
