/**
 * Indonesian phone number in E.164 form (+62…), or '' when it cannot be read
 * as one. Mirrors PhoneNumberNormalizer::to_e164() on the server.
 */
export function toE164(input: string): string {
  const value = input.trim();
  if (!/^[0-9+ ()-]+$/.test(value) || value.lastIndexOf('+') > 0) return '';
  let digits = value.replace(/\D/g, '');
  if (value.startsWith('+') && !digits.startsWith('62')) return '';
  if (digits.startsWith('0')) digits = `62${digits.slice(1)}`;
  else if (digits.startsWith('8')) digits = `62${digits}`;
  digits = digits.replace(/^620/, '62');
  return /^62[1-9][0-9]{6,11}$/.test(digits) ? `+${digits}` : '';
}
