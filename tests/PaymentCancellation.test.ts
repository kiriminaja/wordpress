import { afterEach, expect, test } from 'bun:test';
import { CancelledPaymentError, requestPayment } from '../src/lib/payments/payment-request';
import { createPaymentSession, type PaymentState } from '../src/lib/payments/scan-to-pay';
import { paymentDeepLink } from '../src/lib/payments/payment-deep-link';
import type { PaymentRow } from '../src/lib/payments/types';

const originalFetch = globalThis.fetch;
afterEach(() => { globalThis.fetch = originalFetch; });

for (const wrapped of [true, false]) {
  for (const httpStatus of [200, 409]) {
    test(`cancelled service error is terminal (wrapped=${wrapped}, HTTP ${httpStatus})`, async () => {
      const result = { status: 409, message: 'Service error', data: { payment_status: 'cancelled' } };
      globalThis.fetch = (async () => new Response(JSON.stringify(wrapped ? { success: false, data: result } : result), { status: httpStatus })) as typeof fetch;
      await expect(requestPayment('/ajax', { action: 'payment' }, 'Failed', 'Payment cancelled')).rejects.toBeInstanceOf(CancelledPaymentError);
      await expect(requestPayment('/ajax', { action: 'reschedule' }, 'Failed', 'Payment cancelled')).rejects.toThrow('Payment cancelled');
    });
  }
}

test('ordinary service errors retain their message', async () => {
  globalThis.fetch = (async () => new Response(JSON.stringify({ success: true, data: { status: 400, message: 'Try again' } }))) as typeof fetch;
  await expect(requestPayment('/ajax', {}, 'Failed', 'Cancelled')).rejects.toThrow('Try again');
});

test('terminal error removes a stale QR and stops polling and refresh', async () => {
  let calls = 0;
  let state: PaymentState | undefined;
  let handled = 0;
  const session = createPaymentSession({
    request: async () => {
      if (++calls === 1) return { payment_data: { qr_content: 'stale QR' } };
      throw new CancelledPaymentError('Cancelled');
    },
    onUpdate: (next) => { state = next; },
    onPaid: () => { throw new Error('Must not complete as paid'); },
    onError: (cause) => { if (!(cause instanceof CancelledPaymentError)) return false; handled++; return true; },
    errorMessage: 'Failed',
    expiredMessage: 'Expired',
    schedule: () => 1 as unknown as ReturnType<typeof setTimeout>,
    cancel: () => {},
  });
  await session.start();
  expect(state?.payment?.payment_data?.qr_content).toBe('stale QR');
  await session.refresh();
  expect(state?.payment).toBeNull();
  expect(state?.checking).toBe(false);
  expect(handled).toBe(1);
  await session.refresh();
  expect(calls).toBe(2);
});

test('cancelled Express deep links cannot open even with stale pay actions', () => {
  const row = { deliveryType: 'express', pickupNumber: 'PAY-1', status: 'cancelled', actions: [{ type: 'pay' }] } as PaymentRow;
  expect(paymentDeepLink(new URLSearchParams('pickup_number=PAY-1&open_payment=1'), [row])).toBeUndefined();
});
