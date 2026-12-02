<script lang="ts">
  import { guardModalDismissal } from '$lib/ui/modal-dismissal';
  const guardedModalId = $props.id();
  guardModalDismissal(guardedModalId, () => submitting);
  import { isValidPickupSchedule } from '$lib/transactions/pickup-schedule';
  import { untrack } from 'svelte';
  import { Banner, Button, Modal } from '@yan-ad/woopify';
  import { CircleAlert } from '@lucide/svelte';
  import * as RadioGroup from '$lib/components/ui/radio-group';

  import { CancelledPaymentError, requestPayment } from './payment-request';

  type Schedule = { clock: string; label: string };
  type ScheduleData = {
    schedules?: Schedule[];
    transaction_summary?: {
      order_id?: string;
      sum_fee_cod?: number;
      sum_fee_non_cod?: number;
    };
  };

  let {
    open = $bindable(false),
    pickupNumber,
    ajaxUrl,
    nonce,
    i18n,
    onComplete,
    onCancelled,
  }: {
    open?: boolean;
    pickupNumber: string;
    ajaxUrl: string;
    nonce: string;
    i18n: Record<string, string>;
    onComplete?: () => void;
    onCancelled?: () => void;
  } = $props();

  let loading = $state(false);
  let submitting = $state(false);
  let error = $state('');
  let schedules = $state<Schedule[]>([]);
  let selectedSchedule = $state('');
  let orderId = $state('');
  let summary = $state({ cod: 0, nonCod: 0 });
  let requestId = 0;

  function money(value: number): string {
    return `Rp${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(value)}`;
  }

  async function post<T>(values: Record<string, string>): Promise<T> {
    return requestPayment<T>(
      ajaxUrl,
      values,
      i18n.error ?? 'Unable to load pickup schedule.',
      i18n.paymentCancelled ??
        'This payment has been cancelled. You can no longer pay or reschedule it.',
    );
  }

  async function load(id: string): Promise<void> {
    if (!id) return;
    const currentRequest = ++requestId;
    loading = true;
    error = '';
    try {
      const result = await post<ScheduleData>({
        action: 'kiriof_get_shipping_reschedule_pickup',
        'data[payment_id]': id,
        'data[nonce]': nonce,
      });
      if (currentRequest !== requestId) return;
      const now = new Date();
      schedules = (result.schedules ?? []).filter((schedule) =>
        isValidPickupSchedule(schedule.clock, now),
      );
      selectedSchedule = schedules[0]?.clock ?? '';
      orderId = result.transaction_summary?.order_id ?? '';
      summary = {
        cod: Number(result.transaction_summary?.sum_fee_cod ?? 0),
        nonCod: Number(result.transaction_summary?.sum_fee_non_cod ?? 0),
      };
    } catch (cause) {
      if (currentRequest !== requestId) return;
      if (cause instanceof CancelledPaymentError) {
        open = false;
        onCancelled?.();
        return;
      }
      error =
        cause instanceof Error ? cause.message : (i18n.error ?? 'Unable to load pickup schedule.');
    } finally {
      if (currentRequest === requestId) loading = false;
    }
  }

  async function submit(): Promise<void> {
    if (!orderId || !selectedSchedule || submitting) return;
    if (
      !isValidPickupSchedule(selectedSchedule) ||
      !schedules.some((schedule) => schedule.clock === selectedSchedule)
    ) {
      const now = new Date();
      schedules = schedules.filter((schedule) => isValidPickupSchedule(schedule.clock, now));
      selectedSchedule = schedules[0]?.clock ?? '';
      error =
        i18n.scheduleExpired ??
        'This pickup time is no longer available. Please select a new pickup time.';
      return;
    }
    submitting = true;
    error = '';
    try {
      await post({
        action: 'kiriof_request_pickup_transaction',
        'data[schedule]': selectedSchedule,
        'data[order_ids][0]': orderId,
        'data[nonce]': nonce,
      });
      open = false;
      onComplete?.();
    } catch (cause) {
      if (cause instanceof CancelledPaymentError) {
        open = false;
        onCancelled?.();
        return;
      }
      error =
        cause instanceof Error
          ? cause.message
          : (i18n.error ?? 'Unable to update pickup schedule.');
    } finally {
      submitting = false;
    }
  }

  $effect(() => {
    const activePickup = open ? pickupNumber : '';
    if (activePickup) untrack(() => void load(activePickup));
    else {
      requestId += 1;
      loading = false;
      schedules = [];
      selectedSchedule = '';
      orderId = '';
      error = '';
    }
  });
</script>

<Modal
  id={guardedModalId}
  bind:open={() => open, (next) => { if (!submitting) open = next; }}
  heading={i18n.schedule ?? 'Schedule for Pickup'}
  size="base"
>
  {#snippet secondaryActions()}
    <Button variant="secondary" onclick={() => { if (!submitting) open = false; }} disabled={submitting}>{i18n.cancel ?? 'Cancel'}</Button>
  {/snippet}
  {#snippet primaryAction()}
    <Button variant="primary" onclick={() => void submit()} disabled={loading || submitting || !selectedSchedule || !orderId} loading={submitting}>{submitting
    ? (i18n.processing ?? 'Processing…')
    : (i18n.confirmSchedule ?? 'Confirm schedule')}</Button>
  {/snippet}
  <div class="grid gap-3">
    <p class="m-0 text-sm text-muted-foreground">{i18n.scheduleDescription ?? 'Choose a new pickup time for this payment.'}</p>
    {#if loading}
      <div class="!grid min-h-32 place-items-center text-sm text-muted-foreground">
        {i18n.loading ?? 'Loading pickup schedules…'}
      </div>
    {:else}
      <div class="!grid gap-3 rounded-lg border border-border p-3 text-sm">
        <div class="!flex !items-center !justify-between gap-4">
          <span>{i18n.codCharges ?? 'COD Package Charges'}</span><strong>
            {money(summary.cod)}
          </strong>
        </div>
        <div class="!flex !items-center !justify-between gap-4">
          <span>{i18n.nonCodCharges ?? 'Non-COD Package Charges'}</span><strong>
            {money(summary.nonCod)}
          </strong>
        </div>
        <div class="!flex !items-center !justify-between gap-4 border-t border-border pt-2">
          <strong>{i18n.totalCharges ?? 'Total Charges'}</strong><strong>
            {money(summary.cod + summary.nonCod)}
          </strong>
        </div>
      </div>
      <RadioGroup.Root bind:value={selectedSchedule} class="!grid gap-2">
        {#each schedules as schedule (schedule.clock)}
          <label
            class="!flex cursor-pointer !items-center gap-3 rounded-lg border border-border p-3 has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:bg-primary/5"
          >
            <RadioGroup.Item value={schedule.clock} />
            <span class="text-sm font-medium text-foreground">
              {schedule.label}
            </span>
          </label>
        {:else}
          <p class="m-0 text-sm text-muted-foreground">
            {i18n.noSchedule ?? 'No pickup schedule is available.'}
          </p>
        {/each}
      </RadioGroup.Root>
    {/if}
    {#if error}<div class="!grid gap-2">
        <Banner tone="critical" icon={CircleAlert}>{error}</Banner>
        <Button variant="secondary" onclick={() => void load(pickupNumber)}>
          {i18n.retry ?? 'Retry'}
        </Button>
      </div>{/if}
  </div>
</Modal>
