/** POST to admin-ajax and unwrap the `wp_send_json_success` envelope. */
export async function homeAjax<T>(
  url: string,
  action: string,
  values: Record<string, string>,
  signal: AbortSignal,
): Promise<T> {
  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    body: new URLSearchParams({ action, ...values }),
    signal,
  });
  const payload = (await response.json()) as { success?: boolean; data?: T };
  if (!response.ok || !payload.success || payload.data === undefined)
    throw new Error(`Request failed: ${action}`);
  return payload.data;
}
