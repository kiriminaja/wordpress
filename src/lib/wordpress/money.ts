export type MoneyFormatSettings = {
  position: 'left' | 'right' | 'left_space' | 'right_space';
  thousandSeparator: string;
  decimalSeparator: string;
  decimals: number;
};

declare global {
  interface Window {
    kiriofMoneyFormat?: Partial<MoneyFormatSettings>;
  }
}

// Building a formatter costs far more than using it, and a list formats several amounts per row.
const formatters = new Map<number, Intl.NumberFormat>();

function decimalFormatter(decimals: number): Intl.NumberFormat {
  let formatter = formatters.get(decimals);
  if (!formatter) {
    formatter = new Intl.NumberFormat('en-US', {
      useGrouping: true,
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals,
    });
    formatters.set(decimals, formatter);
  }
  return formatter;
}

/** Format raw IDR amounts without currency conversion or locale-dependent separators. */
export function kiriof_money_format(
  value: number | string | null | undefined,
  settings: Partial<MoneyFormatSettings> = typeof window === 'undefined'
    ? {}
    : (window.kiriofMoneyFormat ?? {}),
  withCurrency = true,
): string {
  if (
    (typeof value !== 'number' && typeof value !== 'string') ||
    (typeof value === 'string' &&
      !/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/.test(value.trim()))
  ) {
    return '—';
  }

  const amount = Number(value);
  if (!Number.isFinite(amount)) return '—';

  const decimals = Number.isInteger(settings.decimals)
    ? Math.max(0, Math.min(20, settings.decimals!))
    : 0;
  const thousandSeparator =
    typeof settings.thousandSeparator === 'string' ? settings.thousandSeparator : '.';
  const decimalSeparator =
    typeof settings.decimalSeparator === 'string' ? settings.decimalSeparator : ',';

  // Decimal formatting uses Intl's default half-expand rounding (half-up on the
  // absolute amount), not binary toFixed/Math.round or Intl currency formatting.
  const parts = decimalFormatter(decimals).formatToParts(Math.abs(amount));
  const nonzero = parts.some(
    (part) => (part.type === 'integer' || part.type === 'fraction') && /[1-9]/.test(part.value),
  );
  const display = parts
    .map((part) => {
      if (part.type === 'group') return thousandSeparator;
      if (part.type === 'decimal') return decimalSeparator;
      return part.value;
    })
    .join('');
  const sign = amount < 0 && nonzero ? '-' : '';

  if (!withCurrency) return `${sign}${display}`;

  switch (settings.position) {
    case 'right':
      return `${sign}${display}Rp`;
    case 'right_space':
      return `${sign}${display} Rp`;
    case 'left_space':
      return `${sign}Rp ${display}`;
    default:
      return `${sign}Rp${display}`;
  }
}
