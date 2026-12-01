type PaymentServiceResponse<T> = {
  status?: number | string;
  message?: string;
  data?: T;
};

export class CancelledPaymentError extends Error {}

/** Keep terminal payment status on service errors instead of discarding its data. */
export async function requestPayment<T>(
  ajaxUrl: string,
  values: Record<string, string>,
  errorMessage: string,
  cancelledMessage: string,
  signal?: AbortSignal,
): Promise<T> {
  const response = await fetch(ajaxUrl, {
    method: 'POST',
    credentials: 'same-origin',
    signal,
    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
    body: new URLSearchParams(values),
  });
  const payload = await response.json();
  const wrapped = typeof payload?.success === 'boolean';
  const result = (wrapped ? payload.data : payload) as
    | PaymentServiceResponse<T & { payment_status?: string }>
    | undefined;
  if (result?.data?.payment_status === 'cancelled') {
    throw new CancelledPaymentError(cancelledMessage);
  }
  if (!response.ok || (wrapped && !payload.success) || Number(result?.status ?? 0) !== 200) {
    throw new Error(result?.message || errorMessage);
  }
  return result?.data as T;
}
